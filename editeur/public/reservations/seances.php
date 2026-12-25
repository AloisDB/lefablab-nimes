<?php
// « Séances »: the sessions to come with their registrants, then the past ones whose attendance is still to be noted.
// They are written in the site's agenda, not here.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
// One that did not take place has nobody to note.
$passees = array_filter($resa->seances->passees(), static fn(array $s): bool => in_array($s['statut'], ['confirme', 'a-confirmer'], true));
$aNoter = array_column($resa->base->lire('SELECT DISTINCT seance_id FROM inscriptions WHERE etat = \'inscrit\' AND presence IS NULL'), 'seance_id');
$aEmarger = array_filter($passees, static fn(array $s): bool => in_array($s['id'], $aNoter, true));
$emargees = array_filter($passees, static fn(array $s): bool => $s['inscrits'] > 0 && !in_array($s['id'], $aNoter, true));

$liste = static function (array $seances, bool $venir = false): void {
    echo '<ul class="seances">';
    foreach ($seances as $s) {
        $t = (int) strtotime($s['debut']); ?>
  <li class="seance">
    <p class="date"><span><?= mb_substr(RESA_JOURS[(int) date('N', $t)], 0, 3) ?>.</span> <strong><?= date('j', $t) ?></strong></p>
    <div>
      <h3><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a></h3>
      <p class="donnee"><?= e(resa_jour($s['debut'], true)) ?>, <?= $s['heure'] ? 'à ' . resa_heure($s['debut']) : 'horaire à confirmer' ?></p>
    </div>
    <p class="seance__etat"><?= match (true) {
        !$venir => '',
        $s['statut'] === 'annule' => '<span class="tampon">Annulée</span> ',
        $s['statut'] === 'reporte' => '<span class="tampon">Reportée</span> ',
        (bool) $s['retiree'] => '<span class="tampon">Retirée de l’agenda</span> ',
        $s['pleine'] => '<span class="tampon">Complet</span> ',
        default => '',
    } ?><strong><?= $s['inscrits'] ?></strong><?= $s['places'] === null ? ($s['inscrits'] > 1 ? "\u{a0}inscrits" : "\u{a0}inscrit") : "\u{a0}sur\u{a0}" . $s['places'] ?><?= $s['attente'] && $venir ? '<small>' . $s['attente'] . ' en attente</small>' : '' ?></p>
  </li>
<?php }
    echo "</ul>\n";
};

equipe_debut('Séances', 'seances.php', 'Formations, ateliers et clubs réservés avec un compte membre : inscrits, liste d’attente, émargement.');
?>
<div class="note">
  <p>Une séance s’écrit une seule fois, dans l’agenda du site. Elle arrive ici dès que le site est publié.</p>
<?php if (comptes::peut($compte, 'site')) { ?>
  <p><a class="lien-fleche" href="../fiches.php#/collections/evenements/new">Créer une séance dans l’agenda</a></p>
<?php } else { ?>
  <p>Votre compte n’ouvre pas l’agenda : demandez à une personne qui tient le site.</p>
<?php } ?>
</div>
<?php if ($aEmarger !== []) { ?>
<section class="bloc" aria-labelledby="titre-emarger">
  <h2 id="titre-emarger">Présences à noter</h2>
  <?php $liste($aEmarger); ?>
</section>
<?php } ?>
<section class="bloc" aria-labelledby="titre-venir">
  <h2 id="titre-venir">À venir</h2>
<?php $aVenir = $resa->seances->aVenir(true);
if ($aVenir === []) { ?>
  <p>Aucune séance à venir dans l’agenda publié.</p>
<?php } else {
    $liste($aVenir, true);
} ?>
</section>
<?php if ($emargees !== []) { ?>
<details class="bloc deroule"><summary>Séances passées, présences notées</summary>
  <?php $liste($emargees); ?>
</details>
<?php }
equipe_fin();
