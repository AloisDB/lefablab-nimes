<?php
// Page editor (Puck): one page of the site (contenu/pages/<page>.json), edited block by block on the page itself.
// The bundle (pages/editeur.js, built from src/editeur-pages by scripts/vendor-editeur.sh) reads its settings in
// #editeur-reglages: {api, site, page, liens: {accueil, fiches}} (docs/conception.md §3.2) and mounts in #editeur.
require_once __DIR__ . '/../lib/vue.php';

session::demarrer();
session::exiger('site');
$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : 'accueil';
if (!preg_match('~^[a-z0-9-]{1,60}\z~', $page) || !is_file(CONTENT_DIR . '/pages/' . $page . '.json')) {
    session::erreur(404, "Cette page du site n'existe pas : choisissez-la dans la liste de l'accueil de l'éditeur.");
}
$titre = pages_du_site(CONTENT_DIR)[$page] ?? $page;
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$reglages = json_encode(['api' => 'api.php?jeton=' . session::jeton(), 'site' => SITE_URL, 'page' => $page,
    'liens' => ['accueil' => './', 'fiches' => 'fiches.php']], $flags);
$complet = is_file(__DIR__ . '/pages/editeur.js') && is_file(__DIR__ . '/pages/editeur.css');
$version = $complet ? substr(hash_file('sha256', __DIR__ . '/pages/editeur.js'), 0, 12) : '';
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Page « <?= e($titre) ?> » · Éditeur du site du FabLab de Nîmes</title>
<?php if ($complet) { ?>
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="stylesheet" href="pages/editeur.css?v=<?= $version ?>">
<?php } else {
    page_feuilles();
} ?>
</head>
<body>
<?php if (!$complet) { ?>
<main id="contenu">
<p class="alerte" role="alert">L'éditeur de pages n'est pas complet sur ce serveur : le dossier <code>pages/</code> de
  l'éditeur manque. Réinstallez à partir du ZIP de livraison (en local : <code>npm run editeur</code>).</p>
<p><a href="./">Retour à l'accueil de l'éditeur</a></p>
</main>
<?php } else { ?>
<div id="editeur"></div>
<script type="module" src="pages/editeur.js?v=<?= $version ?>"></script>
<?php } ?>
<script type="application/json" id="editeur-reglages"><?= $reglages ?></script>
</body>
</html>
