<?php
// Pieces shared by the members' pages (vue_membre.php) and the team's (vue_equipe.php): the frame in the site's own
// dress (membres/charte/, copied from the site by scripts/vendor-editeur.sh), forms, messages. No script, no inline style.
require_once __DIR__ . '/../vue.php';

/** Content policy of all these pages: they carry no script and no inline style. */
const POLITIQUE = "Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; "
    . "form-action 'self'; frame-ancestors 'none'; base-uri 'none'";

/**
 * @param array<string, string> $menu Address => name, both written in the code.
 * @param string $droite What follows the menu, already in HTML (the way out).
 * @param string $outil Two lines at the right of the logo, already in HTML.
 * @param string[] $feuilles Stylesheets besides the common ones: address => file on the disk.
 */
function cadre_debut(string $titre, string $surtitre, string $chapo, array $menu, string $actif, string $droite, string $outil, array $feuilles = []): void {
    $racine = e((string) parse_url(RESERVER_URL, PHP_URL_PATH));
    $dossier = __DIR__ . '/../../membres/';
    // The page is read whole once it is ready: a refusal it shows is said in its title too, the first thing read aloud.
    ob_start(static fn(string $html): string => typographie(str_contains($html, '<p class="note note--alerte" role="alert"')
        ? str_replace('<title>', '<title>Erreur : ', $html) : $html));
    $feuilles = [$racine . 'charte/tokens.css' => $dossier . 'charte/tokens.css', $racine . 'cadre.css' => $dossier . 'cadre.css',
        $racine . 'resa.css' => $dossier . 'resa.css'] + $feuilles;
    ?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titre) ?> · Réservations du FabLab de Nîmes</title>
<link rel="icon" type="image/png" href="/favicon.png">
<link rel="preload" href="<?= $racine ?>charte/jost.woff2" as="font" type="font/woff2" crossorigin>
<?php foreach ($feuilles as $adresse => $fichier) { ?>
<link rel="stylesheet" href="<?= $adresse ?>?v=<?= @filemtime($fichier) ?: 0 ?>">
<?php } ?>
</head>
<body>
<a class="evitement" href="#contenu">Aller au contenu</a>
<header class="entete">
  <div class="barre">
    <div class="wrap barre__ligne">
      <a class="barre__logo" href="/"><img src="<?= $racine ?>charte/logo-fablab.svg" width="272" height="76" alt="Le FabLab de Nîmes, retour au site"></a>
      <p class="barre__outil"><?= $outil ?></p>
    </div>
  </div>
  <nav class="navigation" aria-label="Réservations">
    <ul class="wrap">
<?php foreach ($menu as $lien => $nom) { ?>
      <li><a href="<?= $lien ?>"<?= $lien === $actif ? ' aria-current="page"' : '' ?>><?= $nom ?></a></li>
<?php }
if ($droite !== '') { ?>
      <li class="navigation__sortie"><?= $droite ?></li>
<?php } ?>
    </ul>
  </nav>
</header>
<main id="contenu">
<div class="wrap tete">
  <p class="surtitre"><?= e($surtitre) ?></p>
  <h1><?= e($titre) ?></h1>
<?php if ($chapo !== '') { ?>
  <p class="chapo"><?= e($chapo) ?></p>
<?php } ?>
</div>
<div class="wrap corps">
<?php
    $message = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);
    if (is_array($message)) {
        echo note(...$message), "\n";
    }
}

/** @param string $pied Content of the foot, already in HTML. */
function cadre_fin(string $pied): void {
    echo "</div>\n</main>\n<footer class=\"pied\"><div class=\"wrap pied__ligne\">", $pied, "</div></footer>\n</body>\n</html>\n";
}

/** A message for the next page: reloading it never sends the form again. */
function dire(string $message, bool $erreur = false): void {
    $_SESSION['message'] = [$message, $erreur];
}

/** What a change gave, or why it was refused: the page opens on it, so that it is read first, on a small screen or aloud. */
function note(string $message, bool $erreur = false): string {
    return '<div class="annonce" tabindex="-1" autofocus><p class="note ' . ($erreur ? 'note--alerte" role="alert' : 'note--ok" role="status') . '">' . e($message) . '</p></div>';
}

/** Hidden field that proves a form comes from these pages (session::jeton() reads the session open here, whichever it is). */
function jeton_champ(): string {
    return '<input type="hidden" name="jeton" value="' . e(session::jeton()) . '">';
}

/** A one-button form. @param array<string, string|int> $champs */
function bouton(string $action, string $texte, array $champs, string $classe = 'btn', string $precision = ''): string {
    $html = '<form method="post" action="' . e($action) . '" class="en-ligne">' . jeton_champ();
    foreach ($champs as $nom => $valeur) {
        $html .= '<input type="hidden" name="' . e($nom) . '" value="' . e((string) $valeur) . '">';
    }
    return $html . '<button class="' . e($classe) . '">' . e($texte)
        . ($precision !== '' ? '<span class="invisible"> ' . e($precision) . '</span>' : '') . '</button></form>';
}

/** A dangerous action behind a second click, without any script. */
function bouton_confirme(string $action, string $texte, string $question, string $oui, array $champs, string $precision = ''): string {
    return '<details class="confirme"><summary>' . e($texte) . ($precision !== '' ? '<span class="invisible"> ' . e($precision) . '</span>' : '')
        . '</summary><p>' . e($question) . '</p>' . bouton($action, $oui, $champs, 'btn btn--rouge', $precision) . '</details>';
}

/** A labelled field. @param array<string, string|int|bool> $attributs */
function champ(string $nom, string $libelle, string $valeur = '', array $attributs = [], string $aide = ''): string {
    $attributs += ['type' => 'text'];
    $html = '<div class="champ"><label for="' . e($nom) . '">' . e($libelle) . '</label>';
    if ($aide !== '') {
        $html .= '<p class="aide" id="aide-' . e($nom) . '">' . e($aide) . '</p>';
        $attributs['aria-describedby'] = 'aide-' . $nom;
    }
    $html .= '<input id="' . e($nom) . '" name="' . e($nom) . '" value="' . e($valeur) . '"';
    foreach ($attributs as $a => $v) {
        $html .= $v === true ? ' ' . $a : ($v === false ? '' : ' ' . $a . '="' . e((string) $v) . '"');
    }
    return $html . '></div>';
}

/** Options of a list. @param array<string, string> $choix Value => label. */
function options(array $choix, string $actuel = ''): string {
    $html = '';
    foreach ($choix as $valeur => $texte) {
        $html .= '<option value="' . e((string) $valeur) . '"' . ((string) $valeur === $actuel ? ' selected' : '') . '>' . e($texte) . '</option>';
    }
    return $html;
}

/** A number to call with one touch, '' when there is none. In « +33 (0)6… » or « 0033 (0)6… » the zero is for calls from France only. */
function telephone(string $numero): string {
    $compose = preg_match('~^(?:\+|00)~', $numero) ? str_replace('(0)', '', $numero) : $numero;
    return $numero === '' ? '' : '<a href="tel:' . e((string) preg_replace('~[^+0-9]~', '', $compose)) . '">' . e($numero) . '</a>';
}

/** Day and time of a session; one without a published end stops at 23:59 (seances::ligne()). */
function quand_seance(array $seance): string {
    return e(resa_jour($seance['debut'], true)) . '<small>' . match (true) {
        !$seance['heure'] => 'Horaire à confirmer',
        str_ends_with($seance['fin'], '23:59') => 'à ' . resa_heure($seance['debut']),
        default => 'de ' . resa_heure($seance['debut']) . ' à ' . resa_heure($seance['fin']),
    } . '</small>';
}

/** On somebody's own computer no e-mail leaves: the page shows the one it would have sent. */
function courrier_local(resa $resa, string $email): string {
    if (!courriers::local(RESERVER_URL)) {
        return '';
    }
    foreach ($resa->courriers->attente() as $c) {
        if (strcasecmp($c['destinataire'], $email) === 0) {
            $corps = (string) preg_replace('~https?://\S+~', '<a href="$0">$0</a>', e($c['corps']));
            return '<section class="courrier"><p class="etiquette">Essai sur cet ordinateur : aucun e-mail ne part. Voici celui que la personne recevrait.</p>'
                . '<h2>' . e($c['sujet']) . '</h2><p class="courrier__corps">' . nl2br($corps) . '</p></section>';
        }
    }
    return '';
}
