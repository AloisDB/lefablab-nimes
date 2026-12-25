<?php
// The demonstration's own pages, in the dress of the booking tool: php demo/pages.php <page> <version of
// php-wasm> prints one (construire.mjs).
putenv('EDITEUR_URL=http://localhost/admin/');
require_once __DIR__ . '/../editeur/lib/resa/porte.php';

[, $page, $version] = $argv + ['', '', ''];
$menu = ['/demo/' => 'La démonstration', '/' => 'Le site'];
$debut = static function (string $titre, string $chapo, string $actif = '') use ($menu): void {
    $_SESSION = [];
    cadre_debut($titre, 'Réservations, démonstration', $chapo, $menu, $actif, '', 'Le nouvel outil<br>de réservation');
};
$fin = static fn() => cadre_fin('<p><a href="/">Retour au site</a></p>');
ob_start(static fn(string $html): string => str_replace('</head>', '<link rel="stylesheet" href="/demo/demo.css"></head>', $html));
switch ($page) {
    case 'accueil':
    case 'fait':
        $debut('Essayer la réservation', 'Le vrai outil, avec des membres inventés. Rien n’est réservé pour de vrai : tout reste dans votre navigateur.', '/demo/');
        if ($page === 'fait') { ?>
<p class="note note--ok" role="status">C’est fait : la démonstration est comme au premier jour.</p>
<?php } ?>
<div class="portes">
  <section aria-labelledby="equipe">
    <h2 id="equipe">Côté équipe</h2>
    <p>Le planning, les membres et leurs formations, les règlements. Ajouter, modifier ou retirer une machine, un tarif, une fermeture.</p>
    <p><a class="btn" href="/demo/entrer.php?qui=equipe">Entrer comme l’équipe</a></p>
  </section>
  <section aria-labelledby="membre">
    <h2 id="membre">Côté membre</h2>
    <p>Réserver une machine, s’inscrire à une formation, gérer son compte, avec Camille, déjà formée au laser et à l’impression 3D.</p>
    <p><a class="btn" href="/demo/entrer.php?qui=membre">Entrer comme Camille</a></p>
  </section>
</div>
<p>Aucun mot de passe à taper. La première ouverture charge l’outil (8 Mo environ) : comptez quelques secondes.</p>
<ul class="demo-liste">
  <li>Vos essais ne se voient que sur cet appareil : ce que vous réservez ici, personne d’autre ne le voit.</li>
  <li>Aucun e-mail ne part : ceux que les membres recevraient se lisent côté équipe, depuis le planning.</li>
  <li>Vous pouvez aussi <a href="/demo/entrer.php?qui=visiteur">commencer sans compte</a>, puis créer le vôtre.</li>
  <li>L’émargement d’une séance s’ouvre le jour même : il ne se voit pas avant la première séance de l’agenda.</li>
  <li>L’éditeur du site n’est pas dans la démonstration : il a besoin du serveur.</li>
</ul>
<details class="confirme"><summary>Tout remettre à zéro</summary><p>Vos essais seront effacés de ce navigateur, et les exemples remis.</p>
  <a class="btn btn--rouge" href="/demo/zero">Tout effacer</a></details>
<p class="demo-licence">PHP tourne dans votre navigateur grâce à php-wasm <?= e($version) ?> (WordPress Playground), logiciel libre :
  <a href="/demo/php-wasm-LICENSE.txt">licence GPL-2.0-or-later</a>, <a href="https://github.com/WordPress/wordpress-playground/tree/v<?= e($version) ?>">code source</a>.</p>
<?php
        break;
    case 'ouverture':
        $debut('Ouverture de la réservation', ''); ?>
<p class="note" role="status" data-etat>Chargement de l’outil : quelques secondes la première fois…</p>
<noscript><p class="note note--alerte">La démonstration a besoin de JavaScript. L’outil installé sur le serveur, lui, s’en passe.</p></noscript>
<script type="module" src="/demo/demarrage.js"></script>
<?php
        break;
    case 'editeur':
        $debut('L’éditeur du site', 'Il n’est pas dans la démonstration : il a besoin du serveur pour refaire les pages.'); ?>
<p><a class="btn" href="/admin/reservations/">Revenir au planning</a></p>
<?php
        break;
    case 'coupe':
        $debut('Lien coupé dans l’aperçu', 'L’adhésion, les paiements, les dons et la newsletter sont réels : l’aperçu ne les ouvre pas.'); ?>
<p>Votre compte d’essai a besoin d’une adhésion ? <a href="/demo/entrer.php?qui=equipe">Entrez comme l’équipe</a>, ouvrez sa fiche dans « Membres » et notez-lui un an.</p>
<p><a class="btn" href="/demo/">Revenir à la démonstration</a></p>
<?php
        break;
    case 'panne':
        $debut('Un souci', 'La démonstration s’est arrêtée. Rechargez la page, ou repartez de zéro.'); ?>
<p><a class="btn" href="/demo/zero">Tout remettre à zéro</a></p>
<?php
        break;
    default:
        fwrite(STDERR, "Page inconnue : $page\n");
        exit(1);
}
$fin();
