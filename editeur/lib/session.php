<?php
// Login session of the online editor: its own cookie, limited to /admin/ (HttpOnly, SameSite=Strict, Secure but on
// this computer), strict mode, new id at login, closed after 2 hours without activity or as soon as the account is
// removed or its password changes. Every form and API call that changes something carries the session's token and
// must come from the editor's own pages (Origin header). Pages answer noindex and no-store. A stranger only gets a
// session on the pages with a form for them: each one is a file on the server, and robots read a lot.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/comptes.php';

final class session {
    public const NOM = 'lefablab_editeur';
    public const INACTIVITE = 7200;
    /** Life of a session nobody has logged in to: the time to fill a form. */
    private const ANONYME = 3600;
    /** Pages whose form is for somebody who is not logged in: these open a session for everybody. */
    private const FORMULAIRES = ['connexion.php', 'invitation.php'];
    /** Pages a login may lead back to, with the page being edited, the sheet or the day of the bookings. */
    private const RETOUR = '~^(?:(?:index|pages|fiches|comptes)\.php(?:\?page=[a-z0-9-]{1,60})?'
        . '|reservations/(?:[a-z]{1,30}\.php)?(?:\?(?:id=[a-z0-9_-]{1,200}|jour=\d{4}-\d\d-\d\d))?)\z~';

    /** Logged-in account of this request, read again from the accounts file. */
    private static ?array $compte = null;

    /**
     * Starts the session of this request and sends the editor's headers.
     *
     * @param bool $activite False for the status polls running in the background: they must not keep an
     *                       unattended session open.
     */
    public static function demarrer(bool $activite = true): void {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
        header('Referrer-Policy: strict-origin');  // an address may hold a token or a name: not even the server's log reads it
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: ' . self::csp(SITE_URL));
        $page = basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
        if ((self::connue(self::NOM, 'sessions') || in_array($page, self::FORMULAIRES, true))
            && !self::ouvrir(self::NOM, 'sessions', self::INACTIVITE, self::cookie(EDITEUR_URL))) {
            self::erreur(500, "L'éditeur ne peut pas ouvrir de session : prévenir l'administrateur du serveur.");
        }
        $_SESSION ??= [];
        try {
            self::$compte = self::compteDe($_SESSION, new comptes(DATA_DIR), time());
        } catch (comptes_exception $e) {
            self::erreur(500, $e->getMessage());
        }
        if (self::$compte === null && isset($_SESSION['id'])) {
            // Expired, removed or password changed: back to an anonymous session, with a new id and a new token.
            $_SESSION = [];
            session_regenerate_id(true);
        }
        if ($activite) {
            self::actif();
        }
        // Without a session it is kept nowhere: a form sent then never has the right one.
        $_SESSION['jeton'] ??= bin2hex(random_bytes(32));
    }

    /** Somebody is at work: the two hours start again. */
    public static function actif(): void {
        if (self::$compte !== null) {
            $_SESSION['derniere'] = time();
        }
    }

    /** Whether the visitor's cookie names a session kept in this folder: an invented one opens none. */
    public static function connue(string $nom, string $sousDossier): bool {
        $id = $_COOKIE[$nom] ?? null;
        return is_string($id) && preg_match('~^[a-zA-Z0-9,-]{1,128}\z~', $id) && is_file(DATA_DIR . "/$sousDossier/sess_$id");
    }

    /** Erases the sessions left behind (bin/reservations.php): idle for too long, or never logged in and an hour old. */
    public static function nettoyer(): void {
        foreach (glob(DATA_DIR . '/sessions/sess_*') ?: [] as $fichier) {
            $age = time() - (int) @filemtime($fichier);
            if ($age > self::INACTIVITE || ($age > self::ANONYME && !str_contains((string) @file_get_contents($fichier), 'empreinte|'))) {
                @unlink($fichier);
            }
        }
    }

    /**
     * Starts a PHP session in a folder of its own, with its own clean-up (the system's would close sessions after 24
     * minutes): the editor's, and the members' one (lib/resa/porte.php).
     */
    public static function ouvrir(string $nom, string $sousDossier, int $inactivite, array $cookie): bool {
        $dossier = DATA_DIR . '/' . $sousDossier;
        if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            return false;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.serialize_handler', 'php');  // the clean-ups read « empreinte| » and « membre| » in the files
        ini_set('session.gc_maxlifetime', (string) $inactivite);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        session_save_path($dossier);
        session_name($nom);
        session_set_cookie_params($cookie);
        session_cache_limiter('');  // keeps the Cache-Control of the page
        return session_start();
    }

    public static function compte(): ?array {
        return self::$compte;
    }

    /** Token of this session: hidden field of every form, ?jeton= of the API address. */
    public static function jeton(): string {
        return (string) ($_SESSION['jeton'] ?? '');
    }

    /**
     * Opens the session of an account that just proved who it is, and marks this browser as one of the account's
     * devices: its login attempts no longer count against the account name (comptes::connexion()).
     */
    public static function connecter(array $compte): void {
        session_regenerate_id(true);
        $_SESSION = ['id' => $compte['id'], 'empreinte' => self::empreinte($compte), 'derniere' => time(),
            'jeton' => bin2hex(random_bytes(32))];
        self::$compte = $compte;
        $appareil = (new comptes(DATA_DIR))->appareil($compte['id']);
        if ($appareil !== null) {
            self::marquer($appareil, EDITEUR_URL);
        }
    }

    /** Leaves its device cookie in this browser, for the pages under $url only: the editor's, or the members'. */
    public static function marquer(string $appareil, string $url): void {
        $cookie = self::cookie($url);
        unset($cookie['lifetime']);
        setcookie(comptes::COOKIE_APPAREIL, $appareil, ['expires' => time() + comptes::APPAREIL_SECONDES] + $cookie);
    }

    /** Device cookie of this request, '' when there is none. */
    public static function appareil(): string {
        return is_string($_COOKIE[comptes::COOKIE_APPAREIL] ?? null) ? $_COOKIE[comptes::COOKIE_APPAREIL] : '';
    }

    /** Address the tries of this request count against. */
    public static function ip(): string {
        return self::reseau((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    /** An IPv4 address as it is; in IPv6 its /64, since one subscriber has billions of addresses there. */
    public static function reseau(string $ip): string {
        $octets = (string) @inet_pton($ip);
        if (strlen($octets) !== 16) {
            return $ip;
        }
        // IPv4 written in IPv6 (::ffff:192.0.2.1): these would all share one /64.
        return str_starts_with($octets, str_repeat("\0", 10) . "\xff\xff") ? (string) inet_ntop(substr($octets, 12))
            : inet_ntop(substr($octets, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    public static function deconnecter(): void {
        $_SESSION = [];
        session_destroy();
        $cookie = self::cookie(EDITEUR_URL);
        unset($cookie['lifetime']);
        setcookie(self::NOM, '', ['expires' => 1] + $cookie);
        self::$compte = null;
    }

    /**
     * For the pages: the logged-in account, or the way to the login page, which says so when a form was lost.
     *
     * @param ?string $droit Right the page needs (comptes::peut()); null: any account.
     * @return array The account.
     */
    public static function exiger(?string $droit = null): array {
        if (self::$compte === null) {
            $chemin = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
            $page = str_starts_with($chemin, self::chemin()) ? substr($chemin, strlen(self::chemin())) : '';
            $retour = $page;
            foreach (['page', 'id', 'jour'] as $nom) {
                if (is_string($_GET[$nom] ?? null)) {
                    $retour .= "?$nom=" . $_GET[$nom];
                    break;
                }
            }
            $suite = (preg_match(self::RETOUR, $retour) && $page !== 'index.php' ? ['retour' => $retour] : [])
                + (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? ['expiree' => 1] : []);
            $suite = http_build_query($suite, '', '&', PHP_QUERY_RFC3986);
            header('Location: ' . self::chemin() . 'connexion.php' . ($suite === '' ? '' : "?$suite"), true, 303);
            exit;
        }
        if ($droit !== null && !comptes::peut(self::$compte, $droit)) {
            self::erreur(403, 'Votre compte n\'ouvre pas cette page : demandez ce droit à un administrateur.');
        }
        return self::$compte;
    }

    /** Path of the editor (/admin/): its pages also live one folder down (/admin/reservations/). */
    public static function chemin(): string {
        return (string) (parse_url(EDITEUR_URL, PHP_URL_PATH) ?: '/admin/');
    }

    /** For the forms: refuses a POST that does not come from the editor's own pages with this session's token. */
    public static function verifierPost(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            self::erreur(405, 'Cette adresse ne sert qu\'à envoyer un formulaire.');
        }
        if (!self::origineOk($_SERVER['HTTP_ORIGIN'] ?? null, $_SERVER['HTTP_REFERER'] ?? null)
            || !hash_equals(self::jeton(), self::post('jeton'))) {
            self::erreur(403, 'Formulaire expiré : rechargez la page, puis recommencez.');
        }
    }

    /**
     * For the pages whose form is for a stranger (FORMULAIRES), as porte::envoi() for the members: whether this request
     * sends one that is to be treated. From elsewhere, it is refused. With a token that is no longer the session's,
     * nothing is done: the page shows its form again, with $message.
     */
    public static function envoi(string &$message): bool {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return false;
        }
        if (!self::origineOk($_SERVER['HTTP_ORIGIN'] ?? null, $_SERVER['HTTP_REFERER'] ?? null)) {
            self::erreur(403, 'Ce formulaire ne vient pas de l\'éditeur : ouvrez la page de nouveau, puis recommencez.');
        }
        if (hash_equals(self::jeton(), self::post('jeton'))) {
            return true;
        }
        $message = 'Cette page est restée ouverte trop longtemps : rien n\'a été envoyé. Vérifiez, puis renvoyez.';
        return false;
    }

    /** A text field of the posted form ('' when absent or not text). */
    public static function post(string $nom): string {
        return is_string($_POST[$nom] ?? null) ? $_POST[$nom] : '';
    }

    /** Where to go after logging in: one of the editor's pages, never an address taken as is from the request. */
    public static function retour(mixed $retour): string {
        return is_string($retour) && preg_match(self::RETOUR, $retour) ? $retour : './';
    }

    /** Error page of the editor; ends the request. */
    public static function erreur(int $code, string $message): never {
        http_response_code($code);
        require_once __DIR__ . '/vue.php';
        page_debut('Éditeur du site');
        echo '<p class="alerte" role="alert">', e($message), '</p>', "\n",
            '<p><a href="', e(self::chemin()), '">Retour à l’accueil de l’éditeur</a></p>', "\n";
        page_fin();
        exit;
    }

    /** Cookie settings for an editor served at $url: Secure everywhere but on this computer, where there is no TLS. */
    public static function cookie(string $url): array {
        $hote = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        return ['lifetime' => 0, 'path' => (string) (parse_url($url, PHP_URL_PATH) ?: '/admin/'),
            'secure' => !in_array($hote, ['localhost', '127.0.0.1', '::1'], true), 'httponly' => true, 'samesite' => 'Strict'];
    }

    /** Origin of an address (scheme://host[:port]), '' when it has none. */
    public static function origine(string $url): string {
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['scheme'], $p['host'])) {
            return '';
        }
        return strtolower($p['scheme'] . '://' . $p['host']) . (isset($p['port']) ? ':' . $p['port'] : '');
    }

    /** Whether a POST comes from the editor's own pages: its Origin header, or failing that its Referer. */
    public static function origineOk(?string $origin, ?string $referer, string $editeur = EDITEUR_URL): bool {
        $vue = $origin !== null && $origin !== '' ? strtolower(rtrim($origin, '/')) : self::origine((string) $referer);
        return $vue !== '' && $vue === self::origine($editeur);
    }

    /**
     * Account of a session, or null: never logged in, idle too long, account removed, or password changed since.
     *
     * @param array $donnees Session data.
     */
    public static function compteDe(array $donnees, comptes $comptes, int $maintenant): ?array {
        if (!is_string($donnees['id'] ?? null) || !is_int($donnees['derniere'] ?? null) || !is_string($donnees['empreinte'] ?? null)) {
            return null;
        }
        if ($maintenant - $donnees['derniere'] > self::INACTIVITE) {
            return null;
        }
        $compte = $comptes->trouver($donnees['id']);
        return $compte !== null && hash_equals(self::empreinte($compte), $donnees['empreinte']) ? $compte : null;
    }

    /**
     * Content policy of the editor's pages. Decap CMS runs without eval (it then skips its own check of the forms'
     * settings), but puts its styles inline and previews images as blob: or data: addresses. On this computer the
     * public site (preview data, images) has its own address.
     */
    public static function csp(string $site): string {
        $site = self::origine($site);
        return "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: $site; "
            . "font-src 'self' data:; connect-src 'self' blob: data: $site; frame-src 'self'; worker-src 'self' blob:; "
            . "form-action 'self'; frame-ancestors 'self'; base-uri 'self'; object-src 'none'";
    }

    private static function empreinte(array $compte): string {
        return hash('sha256', (string) ($compte['hash'] ?? ''));
    }
}
