<?php
// Router of PHP's built-in server on this computer (scripts/editeur-local.sh, npm run editeur), doing what the
// server's nginx does: /admin/ from editeur/public, /reserver/ from editeur/membres (PHP pages and files, hidden files
// refused) and /documents/<name>.pdf from contenu/medias, as the site build serves them. The rest is the site: its last
// build (SITE_DIR) when EDITEUR_SITE_DIR names it, so that everything runs at one address, else the site preview's
// address. The contact form (/contact.php) needs the server's mail: here a page says so. There is no publication job
// here: a save counts as published at once.
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/publication.php';

/** Answers the request, or names the editor's PHP page to run. */
function routeur_local(): ?string {
    $demande = CONTENT_DIR . '/' . publication::REQUEST;
    if (is_file($demande) && @unlink($demande)) {
        file_put_contents(CONTENT_DIR . '/' . publication::RESULT,
            json_encode(['etat' => 'ok', 'date' => date('c'), 'message' => '']) . "\n");
    }
    $chemin = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (in_array($chemin, ['/admin', '/reserver', '/admin/reservations'], true)) {
        header('Location: ' . $chemin . '/', true, 302);
        return null;
    }
    if (preg_match('~^/documents/([A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf)\z~', $chemin, $m) && is_file(CONTENT_DIR . '/medias/' . $m[1])) {
        header('Content-Type: application/pdf');
        readfile(CONTENT_DIR . '/medias/' . $m[1]);
        return null;
    }
    foreach (['/admin/' => 'public', '/reserver/' => 'membres'] as $prefixe => $dossier) {
        if (str_starts_with($chemin, $prefixe)) {
            return routeur_fichier((string) realpath(__DIR__ . '/../' . $dossier), substr($chemin, strlen($prefixe)), 'index.php');
        }
    }
    if (getenv('EDITEUR_SITE_DIR')) {
        return routeur_fichier((string) realpath(SITE_DIR), ltrim($chemin, '/'), 'index.html');
    }
    if ($chemin === '/') {
        header('Location: /admin/', true, 302);
        return null;
    }
    // The site's own files (/_astro/, /_image): on the server they share the editor's address, here they live on the
    // site preview. The page editor's images come through this.
    header('Location: ' . SITE_URL . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
    return null;
}

/** Sends a file of $racine, or names the PHP page to run; a folder answers with its $accueil. */
function routeur_fichier(string $racine, string $chemin, string $accueil): ?string {
    $fichier = $chemin === '' || str_ends_with($chemin, '/') ? $chemin . $accueil : $chemin;
    // A null byte: realpath() would stop on an error.
    $fichier = str_starts_with($chemin, '.') || str_contains($chemin, '/.') || str_contains($chemin, "\0")
        ? false : realpath($racine . '/' . $fichier);
    if ($fichier === false || !is_file($fichier) || !str_starts_with($fichier, $racine . DIRECTORY_SEPARATOR)) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo is_file($racine . '/404.html') ? file_get_contents($racine . '/404.html') : 'Introuvable.';
        return null;
    }
    if (strtolower(pathinfo($fichier, PATHINFO_EXTENSION)) === 'php') {
        if ($accueil === 'index.php') {
            return $fichier;
        }
        // The site's folder: its source is never sent.
        http_response_code(501);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Formulaire de contact</title>'
            . '<h1>Le formulaire de contact ne marche que sur le serveur</h1><p>Sur cet ordinateur, aucun message ne part.</p>'
            . '<p><a href="/">Revenir au site</a></p></html>';
        return null;
    }
    $types = ['html' => 'text/html; charset=utf-8', 'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css',
        'json' => 'application/json', 'map' => 'application/json', 'woff2' => 'font/woff2', 'woff' => 'font/woff',
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml',
        'xml' => 'application/xml', 'ics' => 'text/calendar', 'pdf' => 'application/pdf', 'txt' => 'text/plain'];
    header('Content-Type: ' . ($types[strtolower(pathinfo($fichier, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Cache-Control: no-cache');
    readfile($fichier);
    return null;
}

$routeur_page = routeur_local();
if ($routeur_page !== null) {
    require $routeur_page;
}
return true;
