<?php
// Home of the online editor (/admin/): the state of the last publication, then the bookings, the forms (« Fiches et
// réglages »), the accounts and the pages of the site, each for the accounts that have the right (comptes::peut()).
require_once __DIR__ . '/../lib/vue.php';
require_once __DIR__ . '/../lib/publication.php';

session::demarrer();
$compte = session::exiger();
try {
    $etat = (new publication(CONTENT_DIR))->status();
} catch (depot_exception $e) {
    $etat = ['etat' => 'erreur', 'date' => null, 'message' => $e->getMessage()];
}
$quand = date_lisible($etat['date']);
$textes = [
    'attente' => 'Publication en cours : le site sera à jour dans une minute environ.',
    'ok' => "Site à jour (publié le $quand).",
    'erreur' => $quand === '' ? 'L’éditeur ne peut pas publier :'
        : "La dernière publication a échoué (le $quand) : le site en ligne n’a pas changé. Corrigez, puis enregistrez de nouveau.",
    'inconnu' => 'Aucune publication depuis l’installation de l’éditeur.',
];

page_debut('Espace de l’équipe', $compte);
?>
<p class="chapo">Bonjour <?= e($compte['nom']) ?>. Que voulez-vous faire ?</p>

<?php if (comptes::peut($compte, 'site')) { ?>
<section class="etat" data-etat="<?= e($etat['etat']) ?>" aria-labelledby="etat-titre">
  <h2 id="etat-titre">Publication</h2>
  <p><?= e($textes[$etat['etat']] ?? $textes['inconnu']) ?> <a href="./">Actualiser</a></p>
<?php if ($etat['etat'] === 'erreur' && $etat['message'] !== '') { ?>
  <pre><?= e($etat['message']) ?></pre>
<?php } ?>
</section>
<?php } ?>

<div class="choix">
<?php if (comptes::peut($compte, 'reservations')) { ?>
  <section class="carte" aria-labelledby="reservations-titre">
    <h2 id="reservations-titre">Réservations</h2>
    <p>Le planning du jour, les membres et leurs formations, les séances et leurs inscrits, les règlements. Et l’éditeur des
      machines : en ajouter, en retirer, changer un tarif, un horaire ou une règle.</p>
    <p><a class="bouton" href="reservations/">Ouvrir les réservations</a></p>
    <p><a href="reservations/machines.php">Ajouter ou modifier une machine</a></p>
  </section>
<?php }
if (comptes::peut($compte, 'site')) { ?>
  <section class="carte" aria-labelledby="fiches-titre">
    <h2 id="fiches-titre">Fiches et réglages</h2>
    <p>L’agenda, les machines et les espaces de l’atelier, les actualités, les projets, les documents PDF, les partenaires,
      l’adhésion, l’association, et les réglages du site : coordonnées, horaires, menu, pied de page, bande d’annonce.</p>
    <p><a class="bouton" href="fiches.php">Ouvrir les fiches et réglages</a></p>
  </section>
<?php }
if (comptes::peut($compte, 'admin')) { ?>
  <section class="carte" aria-labelledby="comptes-titre">
    <h2 id="comptes-titre">Comptes</h2>
    <p>Inviter un membre du bureau, lui envoyer un nouveau lien, changer son rôle ou retirer son accès.</p>
    <p><a class="bouton secondaire" href="comptes.php">Gérer les comptes</a></p>
  </section>
<?php }
if (comptes::peut($compte, 'site')) { ?>
  <section class="carte carte--large" aria-labelledby="pages-titre">
    <h2 id="pages-titre">Pages du site</h2>
    <p>Textes, photos, boutons et blocs de chaque page, modifiés sur la page telle qu’elle s’affiche.</p>
    <ul class="pages">
<?php foreach (pages_du_site(CONTENT_DIR) as $id => $titre) { ?>
      <li><a href="pages.php?page=<?= e(rawurlencode((string) $id)) ?>"><?= e(str_replace("'", '’', $titre)) ?></a></li>
<?php } ?>
    </ul>
  </section>
<?php } ?>
</div>

<p><a href="<?= e(SITE_URL) ?>/">Voir le site</a></p>
<?php
page_fin();
