<?php
// Shared frame of the editor's own pages (home, login, invitation, accounts, errors): one stylesheet
// (public/editeur.css) on the charte's tokens, fonts and logo, no script. The bookings' pages use its pieces too.
require_once __DIR__ . '/session.php';

/** Pages built from blocks (contenu/pages/<id>.json) and their usual titles, in the order of PAGES in
 *  src/data/pages.ts, which VueTest keeps this list in step with. */
const PAGES_DU_SITE = ['accueil' => 'Accueil', 'centre-d-apprentissage' => 'Centre d\'apprentissage',
    'machines' => 'Notre atelier partagé', 'agenda' => 'Agenda des ateliers', 'adherer' => 'Adhérer',
    'entreprises' => 'Notre entreprise', 'reseau-de-faiseurs' => 'Réseau de faiseurs', 'laboratoire' => 'Laboratoire',
    'club-fabriquer-demain' => 'Club Fabriquer demain', 'le-blog' => 'Actualités',
    'actions-et-projets' => 'Actions et projets', 'le-lieu' => 'Notre histoire',
    'la-charte-d-un-fablab' => 'La charte d\'un fablab', 'contact' => 'Contact', 'documents' => 'Documents'];

function e(string $texte): string {
    return htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Pages the page editor can open: every contenu/pages/<id>.json, titled by its own title when it has one.
 *
 * @return array<string, string> id → title.
 */
function pages_du_site(string $contenu): array {
    $pages = [];
    foreach (glob($contenu . '/pages/*.json') ?: [] as $fichier) {
        $id = basename($fichier, '.json');
        if (!preg_match('~^[a-z0-9-]{1,60}\z~', $id)) {
            continue;
        }
        $titre = json_decode((string) @file_get_contents($fichier), true)['root']['props']['titre'] ?? null;
        $pages[$id] = is_string($titre) && trim($titre) !== '' ? trim($titre) : (PAGES_DU_SITE[$id] ?? $id);
    }
    // Menu order first, then any other page by name.
    $ordre = array_flip(array_keys(PAGES_DU_SITE));
    uksort($pages, static fn(string $a, string $b): int => [$ordre[$a] ?? PHP_INT_MAX, $a] <=> [$ordre[$b] ?? PHP_INT_MAX, $b]);
    return $pages;
}

/** Date of the accounts file or of a publication, as people read it. */
function date_lisible(?string $iso): string {
    $temps = $iso === null ? false : strtotime($iso);
    return $temps === false ? '' : date('d/m/Y à H:i', $temps);
}

/** Address of a file of the charte: the site's tokens, fonts and logo, copied for /reserver/ (scripts/vendor-editeur.sh). */
function charte(string $fichier): string {
    return e(parse_url(RESERVER_URL, PHP_URL_PATH) . "charte/$fichier");
}

/** Tab icon and stylesheets of the editor's own pages: the tokens first, editeur.css reads them. */
function page_feuilles(): void {
    ?>
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="stylesheet" href="<?= charte('tokens.css') ?>?v=<?= @filemtime(__DIR__ . '/../membres/charte/tokens.css') ?: 0 ?>">
<link rel="stylesheet" href="<?= e(session::chemin()) ?>editeur.css?v=<?= @filemtime(__DIR__ . '/../public/editeur.css') ?: 0 ?>">
<?php
}

/**
 * French spacing, as the site's (src/lib/typo.mjs): no line starts with « ? », « ! », « : », « ; » or « » », a figure
 * stays with its unit, and « T-shirt » whole. Texts of the page only: never an attribute, nor what somebody is writing in
 * a text area.
 */
function typographie(string $html): string {
    return (string) preg_replace_callback('~<textarea\b.*?</textarea>(*SKIP)(*FAIL)|>[^<]+~su', static fn(array $m): string =>
        (string) preg_replace(['~ (?=[?!:;»])~u', '~« ~u', '~n° (?=\d)~u', '~(?<!\p{L})([Tt])-(?=shirts?\b)~u',
            '~(?<=\d) (?=(?:heures?|minutes?|min|h|ans?|mm|cm|km|m|kg|g|kW|W|Ko|Mo|Go)(?![\p{L}\d])|[€%])~u'],
            ["\u{a0}", "«\u{a0}", "n°\u{a0}", "$1-\u{2060}", "\u{a0}"], $m[0]), $html);
}

function page_debut(string $titre, ?array $compte = null): void {
    ob_start(typographie(...));
    $racine = e(session::chemin());
    ?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titre) ?> · Éditeur du site du FabLab de Nîmes</title>
<?php page_feuilles(); ?>
</head>
<body>
<a class="evitement" href="#contenu">Aller au contenu</a>
<header class="barre">
  <p class="marque"><a href="<?= $racine ?>"><img src="<?= charte('logo-fablab.svg') ?>" width="272" height="76" alt="Le FabLab de Nîmes"> <span>éditeur du site</span></a></p>
<?php if ($compte !== null) { ?>
  <form class="sortie" method="post" action="<?= $racine ?>deconnexion.php">
    <span><?= e($compte['nom']) ?> · <?= e(comptes::ROLES[$compte['role']] ?? $compte['role']) ?></span>
    <input type="hidden" name="jeton" value="<?= e(session::jeton()) ?>">
    <button type="submit" class="discret">Se déconnecter</button>
  </form>
<?php } ?>
</header>
<main id="contenu">
<h1><?= e($titre) ?></h1>
<?php
}

function page_fin(): void {
    echo "</main>\n</body>\n</html>\n";
}
