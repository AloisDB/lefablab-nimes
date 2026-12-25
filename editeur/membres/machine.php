<?php
// One machine: choose a day, a start, then an end with its price, and book. Three plain links and one form.
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$membre = porte::membre();
$planning = $resa->planning;
$machine = $planning->machine(porte::param('id'));
if ($machine === null || $machine['etat'] === 'retiree') {
    porte::erreur(404, 'Cette machine n’est pas, ou plus, au FabLab.');
}
$ici = 'machine.php?id=' . $machine['id'];

if (porte::envoi()) {
    $membre = porte::exiger();
    $debut = session::post('debut');
    $retour = resa_jour_valide(substr($debut, 0, 10)) ? $ici . '&jour=' . substr($debut, 0, 10) : $ici;
    try {
        $resa->membres->freiner($membre['id']);
        if (session::post('action') === 'prevenir') {
            $planning->prevenir($membre['id'], $machine['id'], $debut);
            dire('C’est noté : si ce créneau se libère, vous recevez un e-mail.');
            porte::aller($retour);
        }
        $fin = session::post('fin');
        $planning->reserver($membre['id'], $machine['id'], $debut, $fin);
        dire("C’est réservé : $machine[nom], " . resa_creneau($debut, $fin) . '. La confirmation part par e-mail.');
        porte::aller('compte.php');
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
        porte::aller($retour);
    }
}

$aujourdhui = $resa->base->aujourdhui();
$jours = $planning->jours($machine);
$ouverts = array_keys(array_filter($jours));
$jour = porte::param('jour');
if (!isset($jours[$jour])) {
    $jour = substr((string) $planning->prochain($machine, 14, $membre), 0, 10) ?: ($ouverts[0] ?? $aujourdhui);
}
$debut = resa_heure_valide(porte::param('debut')) ? "$jour " . porte::param('debut') : '';
$refus = $membre === null ? null : $planning->refusMembre($membre, $machine);
// Nothing against them today, but their membership ends before the day chosen.
$refusJour = $membre === null || $refus !== null ? null : $planning->refusMembre($membre, $machine, $jour);
$formes = $membre === null ? [] : array_column($resa->membres->habilitations($membre['id']), 'id');
$manque = $membre === null ? [] : array_filter($machine['formations'], static fn(array $f): bool => !in_array($f['id'], $formes, true));
$adherer = '<p><a class="lien-fleche" href="' . LIEN_ADHESION . '">Adhérer ou renouveler</a></p>';
/** What a half hour says, and a day: the first of these that one of its half hours has. */
$etats = ['libre' => 'libre', 'complet' => 'complet', 'moi' => 'à vous', 'tard' => 'trop tard', 'passe' => 'passé'];

membre_debut($machine['nom'], './', '', $machine['espace']);
if ($machine['etat'] !== 'ouverte') { ?>
<p class="note note--alerte"><?= $machine['etat'] === 'panne' ? 'Cette machine est en panne : elle reviendra à la réservation une fois réparée.' : 'Cette machine n’est pas ouverte à la réservation pour le moment.' ?></p>
<?php }
if ($refus !== null) { ?>
<div class="note">
  <p><?= e($refus) ?></p>
<?php foreach ($manque as $f) {
        $prevues = array_slice($resa->seances->pourFormation($f), 0, 3);
        foreach ($prevues as $s) { ?>
  <p><a class="lien-fleche" href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?>, <?= e(resa_jour($s['debut'])) ?><?= $s['pleine'] ? ' (complet, liste d’attente)' : '' ?></a></p>
<?php }
        if ($prevues === []) { ?>
  <p><?= count($manque) > 1 ? e($f['nom']) . '. ' : '' ?>Aucune séance n’est prévue pour le moment : <a href="/contact/">écrivez au FabLab</a>.</p>
<?php }
    }
    echo membres::aJour($membre, $aujourdhui) ? '' : $adherer; ?>
</div>
<?php } ?>
<div class="fiche">
  <dl class="plaque">
    <div><dt>Tarif</dt><dd><?= $machine['heure'] === null ? 'À voir à l’atelier' : resa_euros($machine['heure']) . ' de l’heure' ?><?= $machine['tarif_note'] ? '<small>' . e($machine['tarif_note']) . '</small>' : '' ?><?= $membre !== null && $membre['gratuit'] ? '<small>Gratuit pour vous.</small>' : '' ?></dd></div>
    <div><dt>Formation</dt><dd><?= $machine['formations'] === [] ? 'Aucune formation demandée' : e(implode(', ', array_column($machine['formations'], 'nom'))) ?></dd></div>
    <div><dt>Places</dt><dd><?= $machine['places'] === 1 ? 'Une personne à la fois' : $machine['places'] . ' personnes à la fois' ?><?= $machine['personnes'] !== null ? '<small>' . $machine['personnes'] . ' au plus dans tout l’espace</small>' : '' ?></dd></div>
<?php if ($machine['nettoyage']) { ?>
    <div><dt>Nettoyage</dt><dd><?= resa_duree($machine['nettoyage']) ?> après votre créneau, non facturées</dd></div>
<?php }
if ($machine['note'] !== '') { ?>
    <div><dt>À savoir</dt><dd><?= e($machine['note']) ?></dd></div>
<?php }
if ($machine['fiche'] !== '') { ?>
    <div><dt>Fiche</dt><dd><a href="/machines/<?= e($machine['fiche']) ?>/">Caractéristiques et fonctionnement</a></dd></div>
<?php } ?>
  </dl>
<?php if ($machine['etat'] === 'ouverte') {
    // Two weeks from the Monday of the chosen day.
    $lundi = date('Y-m-d', (int) strtotime($jour . ' -' . ((int) date('N', (int) strtotime($jour)) - 1) . ' days'));
    $avant = date('Y-m-d', (int) strtotime("$lundi -14 days"));
    $apres = date('Y-m-d', (int) strtotime("$lundi +14 days")); ?>
  <div class="choix">
    <section aria-labelledby="titre-jour">
      <h2 id="titre-jour"><span class="numero">1</span> Le jour</h2>
<?php if (($preavis = $planning->preavis($membre)) > 0) { ?>
      <p class="aide">Réservation au moins <?= $preavis ?> h à l’avance.</p>
<?php } ?>
      <ul class="jours">
<?php for ($i = 0; $i < 14; $i++) {
        $j = date('Y-m-d', (int) strtotime("$lundi +$i days"));
        $t = (int) strtotime($j);
        $nom = '<span>' . mb_substr(RESA_JOURS[(int) date('N', $t)], 0, 3) . '.</span> <strong>' . date('j', $t) . '</strong> <span>' . e(RESA_MOIS[(int) date('n', $t)]) . '</span>';
        $etat = ($jours[$j] ?? false) ? key(array_intersect_key($etats, array_column($planning->demiHeures($machine, $j, 0, $membre), 'etat', 'etat'))) : null;
        if ($etat === null) { ?>
        <li class="jour jour--ferme"><?= $nom ?> <small><?= isset($jours[$j]) ? 'fermé' : ($j < $aujourdhui ? 'passé' : 'plus tard') ?></small></li>
<?php } else { ?>
        <li class="jour jour--<?= $etat ?>"><a href="<?= e("$ici&jour=$j") ?>#titre-heure"<?= $j === $jour ? ' aria-current="date"' : '' ?>><?= $nom ?> <small><?= $etats[$etat] ?></small></a></li>
<?php }
    } ?>
      </ul>
      <p class="pages"><?php if ($lundi > $aujourdhui) { ?><a href="<?= e("$ici&jour=" . max($avant, $aujourdhui)) ?>">← Semaines précédentes</a><?php }
    if (isset($jours[$apres])) { ?> <a href="<?= e("$ici&jour=$apres") ?>">Semaines suivantes →</a><?php } ?></p>
    </section>
    <section aria-labelledby="titre-heure">
      <h2 id="titre-heure"><span class="numero">2</span> Le début, <?= e(resa_jour($jour)) ?></h2>
<?php $cases = $planning->demiHeures($machine, $jour, 0, $membre);
    if ($cases === []) { ?>
      <p>Le FabLab est fermé ce jour-là, ou la machine n’est pas disponible. Choisissez un autre jour.</p>
<?php } else {
        if ($refusJour !== null) { ?>
      <div class="note"><p><?= e($refusJour) ?></p><?= $adherer ?></div>
<?php } ?>
      <ul class="heures">
<?php foreach ($cases as $c) {
            $h = resa_heure($c['debut']);
            // Somebody is already there, and there is room left: only on a machine for several people.
            $restantes = $c['restantes'];
            $reste = $restantes < $machine['places'] ? ' <small>' . ($restantes === 1 ? '1 place' : "$restantes places") . '</small>' : ''; ?>
        <li class="heure heure--<?= $c['etat'] ?>"><?= $c['etat'] === 'libre'
            ? '<a href="' . e("$ici&jour=$jour&debut=" . substr($c['debut'], -5)) . '#titre-fin"' . ($c['debut'] === $debut ? ' aria-current="true"' : '') . '>' . $h . $reste . '</a>'
            : '<span>' . $h . ' <small>' . $etats[$c['etat']] . '</small></span>' ?></li>
<?php } ?>
      </ul>
<?php $complets = array_column(array_filter($cases, static fn(array $c): bool => $c['etat'] === 'complet'), 'debut', 'debut');
        if ($complets !== [] && $membre !== null && $refus === null && $refusJour === null) { ?>
      <form class="prevenir" method="post" action="<?= e("$ici&jour=$jour") ?>">
        <?= jeton_champ() ?><input type="hidden" name="action" value="prevenir">
        <label for="prevenir">Un créneau complet vous intéresse ?</label>
        <select id="prevenir" name="debut"><?= options(array_map(resa_heure(...), $complets)) ?></select>
        <button class="btn btn--secondaire">Prévenez-moi s’il se libère</button>
      </form>
<?php }
    } ?>
    </section>
<?php if ($debut !== '') { ?>
    <section aria-labelledby="titre-fin" class="choix__fin">
      <h2 id="titre-fin"><span class="numero">3</span> La fin</h2>
<?php $choisi = "$ici&jour=$jour&debut=" . substr($debut, -5);  // also where the form goes: a login on the way keeps the choice
    if ($membre === null) { ?>
      <p>Vous avez choisi <strong><?= e(resa_jour($debut)) ?> à <?= resa_heure($debut) ?></strong>. Connectez-vous pour finir : votre choix est gardé.</p>
      <p class="actions"><a class="btn" href="connexion.php?retour=<?= e(rawurlencode($choisi)) ?>">Se connecter</a>
        <a class="btn btn--secondaire" href="inscription.php?retour=<?= e(rawurlencode($choisi)) ?>">Créer un compte</a></p>
<?php } elseif (($fins = $planning->fins($membre, $machine, $debut)) === []) { ?>
      <p class="note note--alerte"><?= e($planning->refus($membre, $machine, $debut, resa_plus($debut, planning::PAS)) ?? 'Ce créneau n’est plus libre.') ?></p>
      <?= $membre['suspendu'] || $manque !== [] || membres::aJour($membre, $jour) ? '' : $adherer ?>
<?php } else { ?>
      <form method="post" action="<?= e($choisi) ?>">
        <?= jeton_champ() ?><input type="hidden" name="debut" value="<?= e($debut) ?>">
        <fieldset class="fins"><legend>De <?= resa_heure($debut) ?> jusqu’à</legend>
<?php $prise = ['debut' => $debut, 'fin' => $fins[0], 'tarif_id' => $machine['tarif_id'], 'membre_id' => $membre['id'], 'gratuit' => $membre['gratuit']];
    $forfait = forfait_pour($resa->reglements->forfaits($membre['id'], $membre['structure_id']), $prise);
    foreach ($fins as $i => $fin) { ?>
          <label class="fin"><input type="radio" name="fin" value="<?= e($fin) ?>"<?= $i === min(1, count($fins) - 1) ? ' checked' : '' ?>>
            <span><strong><?= resa_heure($fin) ?></strong> <small><?= resa_duree(resa_minutes($debut, $fin)) ?></small><small class="invisible">,</small> <small class="prix"><?= prix($resa, ['fin' => $fin] + $prise) ?></small></span></label>
<?php } ?>
        </fieldset>
        <p class="aide"><?= match (true) {
            (bool) $membre['gratuit'] => '',
            $forfait !== null => 'À régler à l’atelier, après votre passage, ou décompté de votre forfait (il reste ' . resa_duree($forfait['reste']) . '). ',
            default => 'Vous réglez à l’atelier, après votre passage. ',
        } ?>Un empêchement ? Annulez depuis votre compte.</p>
        <button class="btn">Réserver</button>
      </form>
<?php } ?>
    </section>
<?php } ?>
  </div>
<?php } ?>
</div>
<?php
membre_fin();
