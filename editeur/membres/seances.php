<?php
// Trainings, workshops and clubs that take their registrations here.
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$membre = porte::membre();
$miennes = $membre === null ? [] : array_column($resa->seances->deMembre($membre['id']), 'etat', 'id');
$mois = '';

membre_debut('Formations et ateliers', 'seances.php', 'Une formation validée par un référent ouvre la réservation de ses machines.');
$seances = $resa->seances->aVenir();
if ($seances === []) { ?>
<p>Aucune séance à réserver pour le moment. <a href="/agenda/">L’agenda du site</a> annonce les prochaines.</p>
<?php }
foreach ($seances as $s) {
    $t = (int) strtotime($s['debut']);
    $ceMois = RESA_MOIS[(int) date('n', $t)] . ' ' . date('Y', $t);
    if ($ceMois !== $mois) {
        echo $mois === '' ? '' : "</ul>\n", '<h2 class="mois">', e(mb_strtoupper(mb_substr($ceMois, 0, 1)) . mb_substr($ceMois, 1)), "</h2>\n<ul class=\"seances\">\n";
        $mois = $ceMois;
    } ?>
  <li class="seance">
    <p class="date"><span><?= mb_substr(RESA_JOURS[(int) date('N', $t)], 0, 3) ?>.</span> <strong><?= date('j', $t) ?></strong></p>
    <div>
      <h3><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a></h3>
      <p class="donnee"><?= $s['heure'] ? 'à ' . resa_heure($s['debut']) : 'horaire à confirmer' ?><?= $s['statut'] === 'a-confirmer' ? ' · date à confirmer' : '' ?><?= $s['membres'] ? ' · adhérents' : ' · ouvert à tous' ?></p>
    </div>
    <p class="seance__etat"><?= match (true) {
        ($miennes[$s['id']] ?? '') === 'inscrit' => '<span class="ok">Vous êtes inscrit</span>',
        ($miennes[$s['id']] ?? '') === 'attente' => 'En liste d’attente',
        $s['pleine'] => '<span class="tampon">Complet</span> <small>liste d’attente ouverte</small>',
        $s['restantes'] === null => 'Places disponibles',
        default => $s['restantes'] === 1 ? 'Dernière place' : $s['restantes'] . ' places',
    } ?></p>
  </li>
<?php }
echo $mois === '' ? '' : "</ul>\n";
membre_fin();
