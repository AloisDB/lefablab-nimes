<?php
// Contact form and workshop registration (PHP-FPM behind Caddy/nginx on the association's servers, docs/conception.md
// §3.7). Validates input, filters bots, sends one e-mail to the site's « E-mail de contact », then redirects with
// ?envoi=ok|erreur. No message is stored.
//
// Fields (POST, application/x-www-form-urlencoded), the contract with the site's forms:
//   formulaire    "contact" (default) or "inscription"
//   prenom        first name: required for "inscription", optional for "contact"
//   nom           last name (or full name on the contact form): required
//   email         required, valid address (becomes Reply-To)
//   telephone     optional
//   message       "contact": required, 10 characters at least; "inscription": optional
//   sujet         "contact" only, optional (default subject below)
//   atelier       "inscription" only: id of the event, its file name in contenu/evenements/ (EVENT_ID, the names
//                 the editor accepts, editeur/lib/depot.php)
//   attente       "inscription" only, "oui": the session is full, the person asks for the waiting list
//   atelierTitre  "inscription" only: title of the event, shown in the e-mail
//   atelierDate   "inscription" only: date of the event as shown on the page, shown in the e-mail
//   site_web      honeypot, must stay empty (hidden from people)
//   t             time trap: seconds spent on the page, written by the page's script when it sends; empty without
//                 JavaScript, and then only the honeypot and the hourly caps filter
// Redirects: /contact/?envoi=ok|erreur and /agenda/<atelier>/?envoi=ok|erreur, with &motif=<reason> when a check
// refused the send and the message to show as #target (#envoi-ok, #envoi-erreur, #envoi-<motif>), so that it shows
// even without JavaScript (src/components/sections/MessagesEnvoi.astro); /agenda/?envoi=erreur when the event id
// itself is invalid.
//
// mail() goes through the server's mail transport (msmtp or the local MTA): the sender is the mailbox itself, so that
// SPF/DMARC accept the message.
declare(strict_types=1);

// Used when the published site gives no valid « E-mail de contact » (recipient()).
const RECIPIENT = 'maker@lefablab.fr';
const FROM = 'maker@lefablab.fr';
const DEFAULT_SUBJECT = 'Message depuis le site';
const MIN_SECONDS = 3;          // faster submissions are bots
// The time trap above is client-supplied, so a bot can fake it: cap sends per hour, per visitor and overall,
// to keep the mailbox under its sending limits.
const LIMIT_PER_IP = 5;
const LIMIT_TOTAL = 40;
const WINDOW_SECONDS = 3600;
const EVENT_ID = '~^[a-z0-9][a-z0-9_-]{0,199}\z~';

function inscription(): bool {
    return ($_POST['formulaire'] ?? '') === 'inscription';
}

function attente(): bool {
    return inscription() && ($_POST['attente'] ?? '') === 'oui';
}

/** $motif: why a check refused the send, for the page to say what to correct (MessagesEnvoi.astro). */
function back(string $status, string $motif = ''): never {
    // Fixed destinations; the event id enters the path only once it matches EVENT_ID.
    $atelier = $_POST['atelier'] ?? '';
    $suite = '?envoi=' . $status . ($motif !== '' ? '&motif=' . $motif : '') . '#envoi-' . ($motif !== '' ? $motif : $status);
    if (!inscription()) {
        $page = '/contact/' . $suite;
    } elseif (is_string($atelier) && preg_match(EVENT_ID, $atelier)) {
        $page = '/agenda/' . $atelier . '/' . $suite;
    } else {
        $page = '/agenda/?envoi=erreur';
    }
    header('Location: ' . $page, true, 303);
    exit;
}

/**
 * Secret key of the counters' file names, made at first use: random, never shown, not a password. Its leading dot
 * keeps it out of the purge (glob "*" skips dot files). Null when it cannot be kept.
 */
function counter_secret(string $dir): ?string {
    $path = $dir . '/.cle';
    $secret = @file_get_contents($path);
    if (is_string($secret) && strlen($secret) === 32) {
        return $secret;
    }
    $secret = random_bytes(32);
    // Written aside, then renamed: a concurrent send reads a whole key or none.
    $tmp = $path . '.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $secret) !== 32 || !@chmod($tmp, 0600) || !@rename($tmp, $path)) {
        @unlink($tmp);
        return null;
    }
    return $secret;
}

/** This account's own folder: in the shared /tmp, another account of the server may have put its own, or a link. */
function dossier_a_nous(string $dossier): bool {
    return (is_dir($dossier) || @mkdir($dossier, 0700) || is_dir($dossier))
        && !is_link($dossier) && fileowner($dossier) === posix_geteuid();
}

/**
 * Records one attempt for $key, unless the hourly $max is already reached, and tells whether it is. Fails open if the
 * disk is unusable.
 * Files are named by a keyed hash (HMAC): without the key, which stays in this folder outside the web root, an
 * address cannot be found back by trying them all. A file untouched for the window only holds times the count no
 * longer uses: each call deletes those (/confidentialite/).
 */
function throttled(string $key, int $max): bool {
    $dir = sys_get_temp_dir() . '/lefablab-contact';
    if (!dossier_a_nous($dir)) {
        error_log('contact.php: throttle directory unavailable');
        return false;
    }
    $now = time();
    foreach (glob($dir . '/*') ?: [] as $old) {
        if (@filemtime($old) < $now - WINDOW_SECONDS) {
            @unlink($old);
        }
    }
    $secret = counter_secret($dir);
    $fh = $secret === null ? false : @fopen($dir . '/' . hash_hmac('sha256', $key, $secret), 'c+');
    if ($fh === false || !flock($fh, LOCK_EX)) {
        // Fail open on purpose: a broken temp disk must not close the form to everyone; the log flags it.
        error_log('contact.php: throttle file unavailable');
        return false;
    }
    $recent = array_filter(
        array_map('intval', explode("\n", (string)stream_get_contents($fh))),
        static fn (int $t): bool => $t > $now - WINDOW_SECONDS
    );
    $depasse = count($recent) >= $max;
    // A refused attempt is not written: a flood never makes the file grow past $max lines.
    if (!$depasse) {
        $recent[] = $now;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, implode("\n", $recent));
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $depasse;
}

/** The visitor, as the caps count them: an IPv6 subscriber has a whole /64 of addresses, counted as one. */
function visiteur(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $octets = @inet_pton($ip);
    // ::ffff:192.0.2.1 is an IPv4 address: its /64 would be everybody's.
    $ipv6 = is_string($octets) && strlen($octets) === 16 && !str_starts_with($octets, str_repeat("\0", 10) . "\xff\xff");
    return $ipv6 ? inet_ntop(substr($octets, 0, 8) . str_repeat("\0", 8)) . '/64' : $ip;
}

function field(string $name, int $max): string {
    $value = $_POST[$name] ?? '';
    $value = trim(is_string($value) ? $value : '');
    $value = str_replace(["\r", "\0"], '', $value);
    return mb_substr($value, 0, $max);
}

/** The « E-mail de contact » of the published site (reglages/site.json, editable at /admin/), from its public data
 *  in the web root; RECIPIENT when that file is missing or the address is not valid. Only an address of the
 *  association's domain is followed: a stolen editor account must not divert the visitors' messages elsewhere. */
function recipient(): string {
    $donnees = json_decode((string)@file_get_contents(($_SERVER['DOCUMENT_ROOT'] ?? '') . '/donnees-editeur.json'), true);
    $email = $donnees['contact']['email'] ?? '';
    return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) && str_ends_with(strtolower($email), '@lefablab.fr')
        ? $email : RECIPIENT;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

// Only this site's pages may post here, so that no other site can make its visitors' browsers spend the hourly caps
// below. Browsers send Origin with a POST (an old one, Referer); a script that sends neither stays capped per address.
$source = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
if ($source !== '') {
    $o = parse_url($source);
    $hote = ($o['host'] ?? '') . (isset($o['port']) ? ':' . $o['port'] : '');
    if (strcasecmp($hote, (string)($_SERVER['HTTP_HOST'] ?? '')) !== 0) {
        back('erreur');
    }
}

// Honeypot and time trap. The time is measured by the browser alone (a wrong clock does not matter); without
// JavaScript it is empty and not required.
if (field('site_web', 200) !== '') {
    back('ok'); // pretend success to bots
}
$t = $_POST['t'] ?? '';
if (is_string($t) && preg_match('/^\d{1,9}\z/', $t) && (int)$t < MIN_SECONDS) {
    back('erreur', 'delai');
}

$prenom = field('prenom', 80);
$nom = field('nom', 120);
$email = field('email', 160);
$telephone = field('telephone', 30);
$message = $_POST['message'] ?? '';
// A textarea sends CRLF line breaks: one kind of break only, the body is encoded below.
$message = mb_substr(trim(str_replace(["\0", "\r\n", "\r"], ['', "\n", "\n"], is_string($message) ? $message : '')), 0, 4000);

$atelier = [];
if (inscription()) {
    $id = field('atelier', 201);
    if (!preg_match(EVENT_ID, $id)) {
        back('erreur');
    }
    $atelier = ['Atelier' => field('atelierTitre', 200), 'Date' => field('atelierDate', 40), 'Référence' => $id];
    if ($atelier['Atelier'] === '') {
        back('erreur');
    }
    $sujet = (attente() ? 'Liste d’attente : ' : 'Inscription : ') . $atelier['Atelier'];
} else {
    $sujet = field('sujet', 80);
    $sujet = $sujet !== '' ? $sujet : DEFAULT_SUBJECT;
}

// Single-line fields must not carry header injections
foreach (array_merge([$prenom, $nom, $email, $telephone, $sujet], array_values($atelier)) as $v) {
    if (preg_match('/[\n\r]|%0a|%0d/i', $v)) {
        back('erreur');
    }
}
// In the order of the form, so that the page points to the first field to correct.
if (inscription() && $prenom === '') {
    back('erreur', 'prenom');
}
if ($nom === '') {
    back('erreur', 'nom');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    back('erreur', 'email');
}
if (!inscription() && mb_strlen($message) < 10) {
    back('erreur', 'message');
}
if (throttled('ip:' . visiteur(), LIMIT_PER_IP) || throttled('all', LIMIT_TOTAL)) {
    error_log('contact.php: rate limit reached');
    back('erreur', 'limite');
}

$personne = trim($prenom . ' ' . $nom);
$body = (attente() ? "Séance complète : demande de liste d’attente depuis lefablab.fr\n\n"
    : ($atelier ? "Nouvelle inscription depuis lefablab.fr\n\n" : "Nouveau message depuis lefablab.fr\n\n"));
foreach ($atelier as $label => $value) {
    $body .= $label . ' : ' . ($value !== '' ? $value : '—') . "\n";
}
$body .= ($atelier ? "\n" : '')
    . "Nom : {$personne}\n"
    . "E-mail : {$email}\n"
    . "Téléphone : " . ($telephone !== '' ? $telephone : '—') . "\n"
    . ($atelier ? '' : "Sujet : {$sujet}\n")
    . "\n" . ($message !== '' ? $message : '(pas de message)') . "\n";

$headers = [
    'From' => '=?UTF-8?B?' . base64_encode('Le FabLab de Nîmes (site)') . '?= <' . FROM . '>',  // non-ASCII name: encoded
    'Reply-To' => $email,
    'Date' => date(DATE_RFC2822),
    'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@lefablab.fr>',
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
    // 7-bit lines of 76 characters at most, whatever was typed: no server cuts or refuses a long paragraph.
    'Content-Transfer-Encoding' => 'quoted-printable',
    'X-Mailer' => 'lefablab-site',
];
// Encoded words of 75 characters at most, folded (RFC 2047).
$subjectLine = mb_encode_mimeheader('[Site] ' . $sujet . ' — ' . $personne, 'UTF-8', 'B', "\r\n", strlen('Subject: '));

$sent = mail(recipient(), $subjectLine, quoted_printable_encode(str_replace("\n", "\r\n", $body)), $headers);
if (!$sent) {
    // Without the subject, which the visitor typed: the logs hold no such data (/confidentialite/).
    error_log('contact.php: mail() failed for a ' . (attente() ? 'waiting list request' : (inscription() ? 'registration' : 'message')));
}
back($sent ? 'ok' : 'erreur');
