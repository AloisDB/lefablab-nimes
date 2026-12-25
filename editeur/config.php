<?php
// Settings of the online editor (/admin/). On the server, deploy/installer.sh writes config.local.php next to this
// file (it returns an array of the settings below); without it (npm run editeur) the defaults point to this
// repository. The EDITEUR_* environment variables serve the tests and the local run only: PHP-FPM does not pass
// them on, and sudo clears them for bin/compte.php.

(static function (): void {
    $local = is_file(__DIR__ . '/config.local.php') ? (array) require __DIR__ . '/config.local.php' : [];
    $valeur = static fn(string $nom, string $variable, string $defaut): string =>
        (string) (getenv($variable) ?: ($local[$nom] ?? $defaut));
    /** Content of the site: what the editor reads and writes (contenu/ of the sources). */
    define('CONTENT_DIR', $valeur('CONTENT_DIR', 'EDITEUR_CONTENU', dirname(__DIR__) . '/contenu'));
    /** Accounts, sessions and login attempts: outside the web root, never in the content. */
    define('DATA_DIR', $valeur('DATA_DIR', 'EDITEUR_DONNEES', __DIR__ . '/.local'));
    /** Public site, without trailing slash: « Voir le site » and the page editor's preview data. */
    define('SITE_URL', rtrim($valeur('SITE_URL', 'EDITEUR_SITE', 'http://localhost:4321'), '/'));
    /** The editor itself, with its trailing slash: invitation links, origin check, session cookie. */
    define('EDITEUR_URL', rtrim($valeur('EDITEUR_URL', 'EDITEUR_URL', 'http://localhost:8081/admin/'), '/') . '/');
    /** Members' booking pages, next to the editor at the same address. */
    define('RESERVER_URL', (string) preg_replace('~/admin/\z~', '/reserver/', EDITEUR_URL));
    /** Published site: its reservations.json (src/pages/reservations.json.ts) gives the bookings the sessions of the
     *  agenda and the closures. */
    define('SITE_DIR', $valeur('SITE_DIR', 'EDITEUR_SITE_DIR', dirname(__DIR__) . '/dist'));
    define('DONNEES_SITE', SITE_DIR . '/reservations.json');
})();
date_default_timezone_set('Europe/Paris');
