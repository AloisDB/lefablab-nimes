<?php
// « Fiches et réglages »: Decap CMS (interface/, copied from node_modules by scripts/vendor-editeur.sh) for the agenda,
// machines, news, projects, documents, partners and settings. Its forms come from lib/configuration.php; fiches.js
// starts it and shows the state of the publication.
require_once __DIR__ . '/../lib/vue.php';
require_once __DIR__ . '/../lib/configuration.php';

session::demarrer();
session::exiger('site');
// The spaces as the bureau last wrote them (« L'atelier partagé »): a machine's sheet names one.
$espaces = json_decode((string) @file_get_contents(CONTENT_DIR . '/reglages/espaces.json'), true)['espaces'] ?? null;
$espaces = array_filter(is_array($espaces) ? $espaces : [], static fn(mixed $e): bool => is_string($e['id'] ?? null) && is_string($e['nom'] ?? null));
$espaces = array_values(array_map(static fn(array $e): array => ['label' => $e['nom'], 'value' => $e['id']], $espaces));
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
$config = json_encode(configuration::get(EDITEUR_URL . 'api.php?jeton=' . session::jeton(), SITE_URL, $espaces), $flags);
$complet = is_file(__DIR__ . '/interface/decap-cms.js');
$version = static fn(string $fichier): int => @filemtime(__DIR__ . '/' . $fichier) ?: 0;
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Fiches et réglages · Éditeur du site du FabLab de Nîmes</title>
<?php if ($complet) { ?>
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="stylesheet" href="fiches.css?v=<?= $version('fiches.css') ?>">
<?php } else {
    page_feuilles();
} ?>
</head>
<body class="fiches">
<?php if (!$complet) { ?>
<main id="contenu">
<p class="alerte" role="alert">L'éditeur n'est pas complet sur ce serveur : le fichier <code>interface/decap-cms.js</code>
  manque. Réinstallez à partir du ZIP de livraison (en local : <code>npm run editeur</code>).</p>
<p><a href="./">Retour à l'accueil de l'éditeur</a></p>
</main>
<?php } else { ?>
<nav id="editeur-etat" class="etat-flottant" data-etat="inconnu" aria-label="Éditeur du site">
  <p id="editeur-etat-texte" role="status">Publication : état en cours de lecture…</p>
  <a href="./">Accueil de l'éditeur</a>
  <a href="<?= e(SITE_URL) ?>/" target="_blank" rel="noopener">Voir le site</a>
</nav>
<script type="application/json" id="editeur-fiches"><?= $config ?></script>
<script src="fiches.js?v=<?= $version('fiches.js') ?>"></script>
<script src="interface/decap-cms.js?v=<?= $version('interface/decap-cms.js') ?>"></script>
<?php } ?>
</body>
</html>
