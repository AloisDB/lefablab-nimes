<?php
// Door of the members' pages (/reserver/): their own session, apart from the team's (another cookie, limited to
// /reserver/, another folder), the headers of every page and the check of every form. The pages carry no script at all,
// and the content policy says so. The cookie is « Lax »: a member who follows a link of an e-mail stays logged in;
// nothing changes without a POST that carries the session's token and comes from these pages. Somebody who only reads
// gets no session: each one is a file on the server, and robots read a lot.
require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/outils.php';
require_once __DIR__ . '/vue_membre.php';

final class porte {
    private const NOM = 'lefablab_membre';
    private const INACTIVITE = 12 * 3600;
    /** Life of a session nobody has logged in to: the time to fill a form. */
    private const ANONYME = 3600;
    /** Pages whose form is for somebody who is not logged in: these open a session for everybody. */
    private const FORMULAIRES = ['connexion.php', 'inscription.php', 'motdepasse.php', 'oubli.php'];
    /** Pages a login leads back to: a machine's day and time, a session, the account. */
    private const RETOUR = '~^(?:machine\.php\?id=[a-z0-9-]{1,80}(?:&jour=\d{4}-\d\d-\d\d(?:&debut=\d\d:\d\d)?)?|seance\.php\?id=[a-z0-9_-]{1,200}|seances\.php|compte\.php)\z~';

    private const MESSAGE = 'Les réservations sont inaccessibles pour le moment : réessayez dans quelques minutes.';

    private static ?resa $resa = null;
    private static ?array $membre = null;

    /** Opens the session and the bookings, and sends the headers. */
    public static function ouvrir(): resa {
        set_exception_handler(self::panne(...));
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin');  // the link of the e-mails holds a token: not even the server's log reads it
        header('X-Content-Type-Options: nosniff');
        header(POLITIQUE);
        try {
            self::$resa = resa::ouvrir();
        } catch (resa_exception $e) {
            self::erreur(503, $e->getMessage());
        }
        if ((session::connue(self::NOM, 'sessions-membres') || in_array(self::page(), self::FORMULAIRES, true))
            && !session::ouvrir(self::NOM, 'sessions-membres', self::INACTIVITE, ['samesite' => 'Lax'] + session::cookie(RESERVER_URL))) {
            self::erreur(503, self::MESSAGE);
        }
        $_SESSION ??= [];
        self::$membre = self::membreDe($_SESSION);
        if (self::$membre === null && isset($_SESSION['membre'])) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        if (self::$membre !== null) {
            $_SESSION['derniere'] = time();
        }
        // Without a session it is kept nowhere: a form sent then never has the right one.
        $_SESSION['jeton'] ??= bin2hex(random_bytes(32));
        return self::$resa;
    }

    /** What nobody caught, the database gone in the middle of a page for one: the log says it, the page stays polite. */
    private static function panne(\Throwable $e): void {
        $partie = headers_sent();  // after the answer: the e-mails being sent
        if ($partie || !$e instanceof resa_exception) {  // else base::panne() has already written it
            error_log('reservations: ' . $e::class . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
        }
        if ($partie) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();  // the page begun
        }
        self::erreur(503, self::MESSAGE);
    }

    /** Erases the sessions left behind (bin/reservations.php): idle for too long, or never logged in and an hour old. */
    public static function nettoyer(): void {
        foreach (glob(DATA_DIR . '/sessions-membres/sess_*') ?: [] as $fichier) {
            $age = time() - (int) @filemtime($fichier);
            if ($age > self::INACTIVITE || ($age > self::ANONYME && !str_contains((string) @file_get_contents($fichier), 'membre|'))) {
                @unlink($fichier);
            }
        }
    }

    /** Name of the page asked for. */
    private static function page(): string {
        return basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    }

    /** Member of a session, or null: idle too long, account erased, or password changed since. */
    private static function membreDe(array $s): ?array {
        if (!is_int($s['membre'] ?? null) || !is_int($s['derniere'] ?? null) || time() - $s['derniere'] > self::INACTIVITE) {
            return null;
        }
        $membre = self::$resa->membres->trouver($s['membre']);
        return $membre !== null && hash_equals(self::empreinte($membre), (string) ($s['empreinte'] ?? '')) ? $membre : null;
    }

    public static function membre(): ?array {
        return self::$membre;
    }

    /** The logged-in member, or the way to the login page and back to this address. */
    public static function exiger(): array {
        if (self::$membre === null) {
            $question = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
            // A form that only members see, sent by nobody: the session ended while the page stayed open.
            self::aller('connexion.php?' . (self::poste() ? 'expiree=1&' : '')
                . 'retour=' . rawurlencode(self::page() . ($question === '' ? '' : '?' . rawurldecode($question))));
        }
        return self::$membre;
    }

    public static function connecter(array $membre): void {
        session_regenerate_id(true);
        $_SESSION = ['membre' => $membre['id'], 'empreinte' => self::empreinte($membre), 'derniere' => time(),
            'jeton' => bin2hex(random_bytes(32))];
        self::$membre = $membre;
        session::marquer(self::$resa->membres->appareil($membre['email']), RESERVER_URL);
    }

    public static function deconnecter(): void {
        $_SESSION = ['jeton' => bin2hex(random_bytes(32))];
        session_regenerate_id(true);
        self::$membre = null;
    }

    public static function jeton(): string {
        return (string) ($_SESSION['jeton'] ?? '');
    }

    private static function poste(): bool {
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    }

    /**
     * Whether this request sends a form that is to be treated. One that comes from elsewhere is refused. One whose token is
     * no longer the session's does nothing: the page shows again, says so, and the form is ready to be sent once more (or,
     * when only a member can send it, the login comes first).
     */
    public static function envoi(): bool {
        if (!self::poste()) {
            return false;
        }
        if (!session::origineOk($_SERVER['HTTP_ORIGIN'] ?? null, $_SERVER['HTTP_REFERER'] ?? null, RESERVER_URL)) {
            self::erreur(403, 'Ce formulaire a expiré : revenez à la page précédente, rechargez-la, puis recommencez.');
        }
        if (hash_equals(self::jeton(), session::post('jeton'))) {
            return true;
        }
        if (!in_array(self::page(), self::FORMULAIRES, true)) {
            self::exiger();
        }
        dire('Cette page est restée ouverte trop longtemps : rien n’a été envoyé. Vérifiez, puis renvoyez.', true);
        return false;
    }

    /** A parameter of the address, '' when absent or not text. */
    public static function param(string $nom): string {
        return is_string($_GET[$nom] ?? null) ? $_GET[$nom] : '';
    }

    /** Page a login or a new account leads back to: one of these pages, or $defaut. */
    public static function retour(string $retour, string $defaut = 'compte.php'): string {
        return preg_match(self::RETOUR, $retour) ? $retour : $defaut;
    }

    /** @param string $page One of these pages; never an address taken as is from the request. */
    public static function aller(string $page): never {
        header('Location: ' . parse_url(RESERVER_URL, PHP_URL_PATH) . $page, true, 303);
        exit;
    }

    public static function ip(): string {
        return session::ip();
    }

    public static function erreur(int $code, string $message): never {
        http_response_code($code);
        membre_debut('Un souci');
        echo note($message, true), '<p><a class="btn" href="./">Revenir aux machines</a></p>';
        membre_fin();
        exit;
    }

    private static function empreinte(array $membre): string {
        return hash('sha256', (string) $membre['hash']);
    }
}
