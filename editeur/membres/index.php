<?php
// Home of the members' pages: every space and its machines, what each asks for, and the next free time. Readable by
// anybody; the site links straight to a space (/reserver/#decoupe-laser).
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$membre = porte::membre();
$validees = $membre === null ? [] : array_column($resa->membres->habilitations($membre['id']), 'nom', 'id');
$aJour = $membre !== null && membres::aJour($membre, $resa->base->aujourdhui());

membre_debut('Réserver une machine', './', 'Choisissez un espace, puis une machine, puis votre créneau. Les disponibilités sont celles de maintenant.');
echo suspendu($membre); ?>
<ol class="etapes" aria-label="Avant de réserver">
  <li<?= $aJour ? ' class="fait"' : '' ?>><strong>Adhérer</strong> <?= match (true) {
      $aJour => 'Votre adhésion est à jour jusqu’au ' . e(resa_jour($membre['adhesion_fin'], true)) . '.',
      default => '<a href="' . LIEN_ADHESION . '">L’adhésion</a> ouvre l’atelier partagé pendant un an.',
  } ?></li>
  <li<?= $validees !== [] ? ' class="fait"' : '' ?>><strong>Se former</strong> <?= $validees !== [] ? 'Vos formations validées : ' . e(implode(', ', $validees)) . '.'
      : 'Chaque machine demande sa formation.' ?> <a href="seances.php">Voir les prochaines</a>.</li>
  <li><strong>Réserver</strong> <?= $membre === null ? '<a href="connexion.php">Connectez-vous</a> ou <a href="inscription.php">créez votre compte</a>.'
      : 'Vos réservations sont dans <a href="compte.php">votre compte</a>.' ?></li>
</ol>
<?php foreach ($resa->planning->espaces() as $espace) {
    if ($espace['machines'] === []) {
        continue;
    } ?>
<section class="espace" id="<?= e($espace['id']) ?>" aria-labelledby="titre-<?= e($espace['id']) ?>">
  <header class="espace__tete">
    <h2 id="titre-<?= e($espace['id']) ?>"><?= e($espace['nom']) ?></h2>
<?php if ($espace['personnes'] !== null) { ?>
    <p class="donnee"><?= $espace['personnes'] === 1 ? 'Une seule personne' : $espace['personnes'] . ' personnes au plus' ?> en même temps</p>
<?php }
    if ($espace['nettoyage']) { ?>
    <p class="donnee"><?= resa_duree($espace['nettoyage']) ?> de nettoyage après chaque passage</p>
<?php } ?>
  </header>
  <ul class="machines">
<?php foreach ($espace['machines'] as $m) {
        $prochain = $resa->planning->prochain($m, 14, $membre);
        $manque = array_filter($m['formations'], static fn(array $f): bool => !isset($validees[$f['id']])); ?>
    <li class="machine<?= $m['etat'] === 'ouverte' ? '' : ' machine--arret' ?>">
      <h3><?php if ($m['etat'] === 'ouverte') { ?><a href="machine.php?id=<?= e($m['id']) ?>"><?= e($m['nom']) ?></a><?php } else { echo e($m['nom']); } ?></h3>
      <p class="machine__infos"><?= match (true) {
          $membre !== null && $membre['gratuit'] => '<strong class="ok">Gratuit pour vous</strong>',
          $m['heure'] === null => 'Tarif à l’atelier',
          default => '<strong>' . resa_euros($m['heure']) . '</strong> de l’heure',
      } ?>
<?php if ($m['formations'] !== []) { ?>
        · <?= $membre !== null && $manque === [] ? '<span class="ok">Formation validée</span>' : 'Formation : ' . e(implode(', ', array_column($m['formations'], 'nom'))) ?>
<?php }
        if ($m['note'] !== '') { ?>
        · <?= e($m['note']) ?>
<?php }
        if ($m['etat'] === 'fermee') { ?>
        · Pas encore réservable en ligne : <a href="/contact/?sujet=machine">écrivez au FabLab</a>.
<?php } ?></p>
      <p class="machine__etat"><?= match (true) {
          $m['etat'] === 'panne' => '<span class="tampon">En panne</span>',
          $m['etat'] !== 'ouverte' => '<span class="tampon">Pas à la réservation</span>',
          $prochain === null => '<span class="tampon">Complet pour deux semaines</span>',
          default => 'Libre <strong>' . e(resa_bientot($prochain, $resa->base->aujourdhui())) . '</strong> à <strong>' . resa_heure($prochain) . '</strong>',
      } ?></p>
    </li>
<?php } ?>
  </ul>
</section>
<?php }
membre_fin();
