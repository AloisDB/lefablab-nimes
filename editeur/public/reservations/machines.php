<?php
// Machines of the bookings, space by space: their state changes here in one click, everything else on machine.php.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa] = equipe_ouvrir();
$planning = $resa->planning;
$fermetures = $resa->catalogue->fermetures();

if (equipe_envoi()) {
    $m = $planning->machine(session::post('machine'));
    equipe_faire(static function () use ($resa, $m, $fermetures): string {
        $remettre = session::post('action') === 'remettre';
        if ($m === null || ($m['etat'] === 'retiree') !== $remettre) {
            throw new resa_exception('Cette machine a changé entre-temps : voici la liste à jour.');
        }
        if ($remettre) {
            $resa->catalogue->remettreMachine($m['id']);
            return "« $m[nom] » est de retour, mais pas encore à la réservation : vérifiez ses formations, puis ouvrez-la.";
        }
        $etat = session::post('etat');
        $libre = $etat === 'ouverte' && $m['formations'] === [];
        if ($libre && session::post('libre') !== '1') {
            throw new resa_exception("« $m[nom] » ne demande aucune formation : cochez-la dans sa fiche, ou choisissez « Ouvrir sans formation ».");
        }
        $resa->catalogue->machine($m['id'], ['etat' => $etat, 'formations' => array_column($m['formations'], 'id')] + $m);
        $tenues = array_filter($etat === 'ouverte' ? $fermetures : [], static fn(array $f): bool =>
            in_array($f['espace_id'], [null, $m['espace_id']], true) && in_array($f['machine_id'], [null, $m['id']], true));
        return "« $m[nom] » : " . ['ouverte' => $libre ? 'ouverte à la réservation sans formation, tout adhérent à jour peut la réserver.' : 'ouverte à la réservation.',
            'panne' => 'en panne, plus personne ne peut la réserver.', 'fermee' => 'plus proposée à la réservation.'][$etat]
            . ($tenues === [] ? '' : ' Attention, elle reste fermée ' . implode(' ; ', array_map(quand_fermeture(...), $tenues))
                . (array_diff(array_column($tenues, 'origine'), ['site']) === [] ? '. Les fermetures du site se changent dans ses réglages.'
                    : ' : supprimez dans « Horaires et règles » la fermeture qui n’a plus lieu d’être.'));
    });
    equipe_aller('machines.php' . ($m === null ? '' : "?ici=$m[id]#machine-$m[id]"));
}

$espaces = $planning->espaces(true);
$machines = array_merge([], ...array_column($espaces, 'machines'));
$retirees = array_filter($machines, static fn(array $m): bool => $m['etat'] === 'retiree');
// What was just done is read beside its machine, where the page comes back, and not at the top.
$ici = is_string($_GET['ici'] ?? null) && in_array($_GET['ici'], array_column($machines, 'id'), true) ? $_GET['ici'] : null;
$message = $ici === null ? null : equipe_message();
$note = static fn(string $id): string => $id !== $ici || $message === null ? '' : note(...$message);
/** The closures, current or to come, of the whole FabLab, of a space or of a machine. */
$fermee = static function (?string $espace, ?string $machine) use ($fermetures): void {
    foreach ($fermetures as $f) {
        if ($f['espace_id'] === $espace && $f['machine_id'] === $machine) { ?>
<p class="fermeture"><span><strong>Fermeture</strong> <?= e(quand_fermeture($f)) ?><?= $f['motif'] !== '' ? ' : ' . e($f['motif']) : '' ?></span>
  <a href="reglages.php?ici=fermetures#fermetures">Voir les fermetures</a></p>
<?php }
    }
};

equipe_debut('Machines', 'machines.php', 'Ajoutez, modifiez ou retirez une machine : les membres voient le changement tout de suite.');
?>
<p class="actions"><a class="btn btn--grand" href="machine.php">Ajouter une machine</a>
  <a href="reglages.php">Espaces, formations, tarifs et horaires</a></p>
<nav class="sommaire" aria-label="Espaces"><ul>
<?php foreach ($espaces as $espace) { ?>
  <li><a href="#espace-<?= e($espace['id']) ?>"><?= e($espace['nom']) ?></a></li>
<?php }
if ($retirees !== []) { ?>
  <li><a href="#retirees">Machines retirées</a></li>
<?php } ?>
</ul></nav>
<?php $fermee(null, null);
foreach ($espaces as $espace) {
    $presentes = array_filter($espace['machines'], static fn(array $m): bool => $m['etat'] !== 'retiree'); ?>
<section class="espace" id="espace-<?= e($espace['id']) ?>" aria-labelledby="titre-<?= e($espace['id']) ?>">
  <header class="espace__tete">
    <h2 id="titre-<?= e($espace['id']) ?>"><?= e($espace['nom']) ?></h2>
    <p class="donnee"><?= $espace['personnes'] === null ? 'Pas de limite de personnes'
        : ($espace['personnes'] === 1 ? 'Une seule personne' : $espace['personnes'] . ' personnes au plus') . ' en même temps' ?></p>
<?php if ($espace['nettoyage']) { ?>
    <p class="donnee"><?= resa_duree($espace['nettoyage']) ?> de nettoyage après chaque passage</p>
<?php } ?>
    <p><a class="lien-fleche" href="machine.php?espace=<?= e($espace['id']) ?>">Ajouter une machine<span class="invisible"> dans l’espace <?= e($espace['nom']) ?></span></a><br>
      <a href="reglages.php?ici=espaces-<?= e($espace['id']) ?>#espaces-<?= e($espace['id']) ?>">Modifier l’espace<span class="invisible"> <?= e($espace['nom']) ?></span></a></p>
    <?php $fermee($espace['id'], null); ?>
  </header>
  <ul class="machines">
<?php if ($presentes === []) { ?>
    <li class="parc"><p>Aucune machine dans cet espace : les membres ne le voient pas.</p></li>
<?php }
    foreach ($presentes as $m) {
        $aVenir = $m['etat'] === 'ouverte' ? 0 : count($planning->concernees(null, $m['id'], $resa->base->maintenant(), '9999')); ?>
    <li class="parc" id="machine-<?= e($m['id']) ?>">
      <?= $note($m['id']) ?>
      <div class="parc__texte">
        <h3><?= e($m['nom']) ?></h3>
        <p><?= $m['heure'] === null ? 'Sans prix (« Tarif à l’atelier »)' : '<strong>' . resa_euros($m['heure']) . '</strong> de l’heure' ?>
          · <?= $m['places'] === 1 ? 'Une personne à la fois' : $m['places'] . ' personnes à la fois' ?><br>
          <?= $m['formations'] === [] ? 'Sans formation' . ($m['etat'] === 'ouverte' ? ' : <strong>tout adhérent à jour peut la réserver</strong>' : '') : 'Formation : ' . e(implode(' + ', array_column($m['formations'], 'nom'))) ?></p>
<?php if ($m['note'] !== '') { ?>
        <p class="aide"><?= e($m['note']) ?></p>
<?php }
        $fermee(null, $m['id']); ?>
        <p class="parc__liens"><a href="machine.php?id=<?= e($m['id']) ?>">Modifier<span class="invisible"> <?= e($m['nom']) ?></span></a>
          <a href="machine.php?copie=<?= e($m['id']) ?>">Dupliquer<span class="invisible"> <?= e($m['nom']) ?></span></a>
          <a href="machine.php?id=<?= e($m['id']) ?>#retirer">Retirer<span class="invisible"> <?= e($m['nom']) ?></span></a></p>
      </div>
      <div class="parc__etat">
        <form class="etats" method="post" action="machines.php" aria-label="État de <?= e($m['nom']) ?>">
          <?= jeton_champ() ?><input type="hidden" name="machine" value="<?= e($m['id']) ?>">
<?php foreach (['ouverte' => 'Ouverte', 'panne' => 'En panne', 'fermee' => 'Pas à la réservation'] as $etat => $nom) { ?>
<?php if ($etat === $m['etat']) { ?>
          <span class="etat etat--<?= $etat ?>" aria-current="true"><?= $nom ?></span>
<?php } elseif ($etat === 'ouverte' && $m['formations'] === []) { ?>
          <details class="confirme etat__confirme"><summary class="etat"><?= $nom ?><span class="invisible"> : <?= e($m['nom']) ?></span></summary>
            <p>Aucune formation demandée : tout adhérent à jour pourra la réserver, même sans savoir s’en servir.</p>
            <input type="hidden" name="libre" value="1"><button class="btn btn--rouge" name="etat" value="ouverte">Ouvrir sans formation<span class="invisible"> : <?= e($m['nom']) ?></span></button></details>
<?php } else { ?>
          <button class="etat" name="etat" value="<?= $etat ?>"><?= $nom ?><span class="invisible"> : <?= e($m['nom']) ?></span></button>
<?php }
        } ?>
        </form>
<?php if ($aVenir > 0) { ?>
        <p><?= $aVenir === 1 ? 'Une réservation à venir tient' : "$aVenir réservations à venir tiennent" ?> toujours.
          <a href="reglages.php?ici=fermetures-&amp;cible=machine:<?= e($m['id']) ?>&amp;annuler=1#fermetures-">Annuler et prévenir<span class="invisible"> : <?= e($m['nom']) ?></span></a></p>
<?php } ?>
      </div>
    </li>
<?php } ?>
  </ul>
</section>
<?php }
if ($espaces === []) { ?>
<p>Aucun espace pour le moment. <a class="lien-fleche" href="reglages.php?ici=espaces-#espaces-">Créer le premier</a></p>
<?php }
if ($retirees !== []) { ?>
<section class="espace" id="retirees" aria-labelledby="titre-retirees">
  <header class="espace__tete">
    <h2 id="titre-retirees">Machines retirées</h2>
    <p class="aide">Les membres ne les voient plus. Leurs réservations passées sont gardées.</p>
  </header>
  <ul class="machines">
<?php foreach ($retirees as $m) { ?>
    <li class="parc" id="machine-<?= e($m['id']) ?>">
      <?= $note($m['id']) ?>
      <div class="parc__texte"><h3><?= e($m['nom']) ?></h3><p><?= e($m['espace']) ?></p>
        <p class="parc__liens"><a href="machine.php?id=<?= e($m['id']) ?>">Modifier<span class="invisible"> <?= e($m['nom']) ?></span></a></p></div>
      <div class="parc__etat"><?= bouton('machines.php', 'Remettre', ['action' => 'remettre', 'machine' => $m['id']], 'btn btn--secondaire', $m['nom']) ?></div>
    </li>
<?php } ?>
  </ul>
</section>
<?php }
equipe_fin();
