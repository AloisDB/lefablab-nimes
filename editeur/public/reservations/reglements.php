<?php
// « Règlements »: the bookings of a period, what each costs and how it was settled. The payment itself is taken at the
// FabLab, never here. What was paid stays in the list when the booking is cancelled or the account erased.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$aujourdhui = $resa->base->aujourdhui();
$param = static fn(string $nom): string => (string) filter_input(INPUT_GET, $nom);
$du = resa_jour_valide($param('du')) ? $param('du') : substr($aujourdhui, 0, 8) . '01';
$au = resa_jour_valide($param('au')) ? $param('au') : max($du, min($aujourdhui, date('Y-m-t', (int) strtotime($du))));
$etat = isset(reglements::MODES[$param('etat')]) ? $param('etat') : '';
$adresse = static fn(string $du, string $au): string => 'reglements.php?' . http_build_query(['du' => $du, 'au' => $au, 'etat' => $etat]);
$ici = $adresse($du, $au);

if (equipe_envoi()) {
    $id = (int) session::post('reservation');
    $mode = session::post('mode');
    $rembourse = ($resa->planning->une($id)['annulee'] ?? null) !== null;
    try {
        $resa->reglements->regler($id, $mode, $mode === 'regle' ? catalogue::centimes(session::post('montant')) : null, (int) session::post('forfait') ?: null);
        dire($rembourse ? 'Remboursement noté : cette réservation annulée quitte la liste.' : 'Règlement noté : ' . mb_strtolower(reglements::MODES[$mode]) . '.');
        equipe_aller($rembourse ? $ici : "$ici#r$id");
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
        equipe_aller($ici);
    }
}

$maintenant = $resa->base->maintenant();
$tout = $resa->reglements->liste($du, $au);
$liste = $etat === '' ? $tout : array_filter($tout, static fn(array $r): bool => $r['reglement'] === $etat);
$dus = $resa->reglements->dus($du, $au);
$regles = array_filter($tout, static fn(array $r): bool => $r['reglement'] === 'regle');
$aRembourser = array_filter($regles, a_rembourser(...));
$tarifs = array_column($resa->catalogue->tarifs(), null, 'id');

if (filter_input(INPUT_GET, 'export') !== null) {
    equipe_csv("reglements-$du-$au.csv", ['Date', 'Début', 'Fin', 'Heures', 'Machine', 'Tarif', 'Nom', 'Prénom', 'E-mail', 'Structure', 'Présence', 'Règlement', 'Montant (€)'],
        array_map(static fn(array $r): array => [resa_date($r['debut']), substr($r['debut'], -5), substr($r['fin'], -5),
            number_format(resa_minutes($r['debut'], $r['fin']) / 60, 2, ',', ''), $r['machine'], $tarifs[$r['tarif_id'] ?? '']['nom'] ?? '',
            ...($r['membre_id'] === null ? ['Compte effacé', ''] : [$r['nom'], $r['prenom']]), $r['email'], $r['structure'],
            $r['presence'] === null ? '' : ($r['presence'] ? 'Présent' : 'Absent'), a_rembourser($r) ? 'Annulée, à rembourser' : reglements::MODES[$r['reglement']],
            $r['prix'] === null ? '' : number_format($r['prix'] / 100, 2, ',', '')], $liste));
}

$notes = array_filter(array_intersect_key($tarifs, array_flip(array_filter(array_column($liste, 'tarif_id')))), static fn(array $t): bool => $t['note'] !== '');
$mois = static function (string $ecart) use ($du, $adresse): array {
    $premier = date('Y-m-01', (int) strtotime(substr($du, 0, 8) . "01 $ecart month"));
    return [$adresse($premier, date('Y-m-t', (int) strtotime($premier))), RESA_MOIS[(int) substr($premier, 5, 2)] . ' ' . substr($premier, 0, 4)];
};
[$avant, $moisAvant] = $mois('-1');
[$apres, $moisApres] = $mois('+1');

equipe_debut('Règlements', 'reglements.php', 'Le paiement se prend au FabLab ; ici, vous notez comment chaque passage est réglé.');
?>
<form class="filtre" action="reglements.php">
  <?= champ('du', 'Du', $du, ['type' => 'date', 'required' => true]) ?>
  <?= champ('au', 'Au', $au, ['type' => 'date', 'required' => true]) ?>
  <div class="champ"><label for="etat">Règlement</label>
    <select id="etat" name="etat"><?= options(['' => 'Tous'] + reglements::MODES, $etat) ?></select></div>
  <button class="btn">Afficher</button>
</form>
<p class="pages"><a href="<?= e($avant) ?>">← <?= $moisAvant ?></a><?php if (substr($du, 0, 7) < substr($aujourdhui, 0, 7)) { ?> <a href="<?= e($apres) ?>"><?= $moisApres ?> →</a><?php } ?></p>
<dl class="plaque plaque--large">
  <div><dt>À régler</dt><dd class="somme"><?= resa_euros(array_sum(array_column($dus, 'prix'))) ?><small><?= $dus === [] ? 'aucun passage' : (count($dus) > 1 ? count($dus) . ' passages terminés' : 'un passage terminé') ?>, sans compter les absents</small></dd></div>
  <div><dt>Réglé</dt><dd class="somme"><?= resa_euros(array_sum(array_column($regles, 'prix'))) ?><?= $aRembourser === [] ? ''
      : '<small>dont ' . resa_euros(array_sum(array_column($aRembourser, 'prix'))) . ' à rembourser</small>' ?></dd></div>
</dl>
<?php if ($notes !== []) { ?>
<ul class="note">
<?php foreach ($notes as $t) { ?>
  <li><strong><?= e($t['nom']) ?></strong> : <?= e($t['note']) ?></li>
<?php } ?>
</ul>
<?php }
?>
<h2 class="invisible">Passages</h2>
<?php if ($liste === []) { ?>
<p>Aucune réservation sur cette période<?= $etat === '' ? '' : ' avec ce règlement' ?>.</p>
<?php } else { ?>
<p><a href="<?= e($ici) ?>&amp;export">Télécharger cette liste (CSV, pour un tableur)</a></p>
<ul class="passages">
<?php foreach ($liste as $r) {
        $qui = "$r[prenom] $r[nom]";
        $quand = resa_creneau($r['debut'], $r['fin']);
        $forfaits = $r['reglement'] !== 'a-regler' ? [] : array_filter($resa->reglements->forfaits($r['membre_id'], $r['structure_id']),
            static fn(array $f): bool => $f['tarif_id'] === $r['tarif_id'] && $f['reste'] > 0
                && $f['du'] <= substr($r['debut'], 0, 10) && ($f['au'] === null || $f['au'] >= substr($r['debut'], 0, 10))); ?>
  <li class="passage" id="r<?= $r['id'] ?>">
    <p class="passage__quand"><?= resa_date($r['debut']) ?><small><?= substr($r['debut'], 0, 10) === substr($r['fin'], 0, 10) ? resa_heure($r['debut']) . ' à ' . resa_heure($r['fin']) : e($quand) ?></small></p>
    <div>
      <h3><?= lien_membre($r) ?></h3>
      <p><?= e($r['machine']) ?>, <?= resa_duree(resa_minutes($r['debut'], $r['fin'])) ?><?= $r['structure'] !== null ? ' · ' . e($r['structure']) : '' ?></p>
<?php if ($r['annulee'] !== null) { ?>
      <p><span class="tampon">Annulée, à rembourser</span></p>
<?php } elseif ($r['presence'] === 0) { ?>
      <p><span class="tampon">Absent</span></p>
<?php } elseif ($r['fin'] > $maintenant) { ?>
      <p class="donnee"><?= $r['debut'] > $maintenant ? 'à venir' : 'en cours' ?></p>
<?php } ?>
    </div>
    <div class="passage__gestes">
<?php if ($r['reglement'] !== 'a-regler') { ?>
      <p><span class="ok"><?= reglements::MODES[$r['reglement']] ?></span><?= $r['reglement'] === 'regle' ? ' ' . resa_euros((int) $r['prix']) : '' ?></p>
      <?= $r['membre_id'] === null && $r['annulee'] === null ? '' : bouton($ici, $r['annulee'] === null ? 'Remettre à régler' : 'Noter remboursé',
          ['reservation' => $r['id'], 'mode' => 'a-regler'], 'lien', "$qui, $quand") ?>
<?php } else { ?>
      <form class="encaisser" method="post" action="<?= e($ici) ?>">
        <?= jeton_champ() ?><input type="hidden" name="reservation" value="<?= $r['id'] ?>">
        <div class="champ"><label for="montant-<?= $r['id'] ?>">Montant<span class="invisible"> de <?= e("$qui, $quand") ?></span>, en €</label><input id="montant-<?= $r['id'] ?>" name="montant" inputmode="decimal" maxlength="8" required value="<?= $r['prix'] === null ? '' : number_format($r['prix'] / 100, $r['prix'] % 100 ? 2 : 0, ',', '') ?>"></div>
        <button class="btn btn--nu" name="mode" value="regle">Réglé</button>
      </form>
<?php if ($forfaits !== []) { ?>
      <form class="encaisser" method="post" action="<?= e($ici) ?>">
        <?= jeton_champ() ?><input type="hidden" name="reservation" value="<?= $r['id'] ?>">
        <div class="champ"><label for="forfait-<?= $r['id'] ?>">Forfait<span class="invisible"> pour <?= e("$qui, $quand") ?></span></label>
          <select id="forfait-<?= $r['id'] ?>" name="forfait"><?php foreach ($forfaits as $f) {
                echo options([$f['id'] => 'reste ' . resa_duree($f['reste']) . ', du ' . resa_date($f['du']) . ($f['au'] !== null ? ' au ' . resa_date($f['au']) : '') . ($f['structure'] !== null ? ", $f[structure]" : '')]);
            } ?></select></div>
        <button class="btn btn--secondaire btn--nu" name="mode" value="forfait">Décompter</button>
      </form>
<?php }
            echo bouton($ici, 'Gratuit', ['reservation' => $r['id'], 'mode' => 'gratuit'], 'lien', "$qui, $quand");
        } ?>
    </div>
  </li>
<?php } ?>
</ul>
<?php }
equipe_fin();
