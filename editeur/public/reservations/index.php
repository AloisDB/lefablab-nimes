<?php
// « Planning »: one day of the FabLab, a line for each machine with its bookings and the sessions that use it, then the
// same bookings as a list with what the team does with them (came or not, settle, cancel), and the form that books for a
// member.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$planning = $resa->planning;
$aujourdhui = $resa->base->aujourdhui();
$maintenant = $resa->base->maintenant();
$param = static fn(string $nom): string => (string) filter_input(INPUT_GET, $nom);
$jour = resa_jour_valide($param('jour')) ? $param('jour') : $aujourdhui;

if (equipe_envoi()) {
    $id = (int) session::post('reservation');
    switch (session::post('action')) {
        case 'presence':
            try {
                $planning->noterPresence($id, session::post('presence') === '1');
            } catch (resa_exception $e) {
                dire($e->getMessage(), true);
                break;
            }
            equipe_aller("./?jour=$jour#r$id");
        case 'annuler':
            equipe_faire(static function () use ($planning, $id): string {
                $planning->annuler($id, null, resa_ligne(session::post('motif'), 200));
                return 'Réservation annulée. Le membre est prévenu par e-mail.'
                    . (a_rembourser($planning->une($id)) ? ' Elle était déjà réglée : le montant est à rembourser, voyez les règlements.' : '');
            });
            break;
        case 'reserver':
            $debut = session::post('jour') . ' ' . session::post('de');
            $fin = (session::post('jour_fin') ?: session::post('jour')) . ' ' . session::post('a');
            try {
                $planning->reserver((int) session::post('membre'), session::post('machine'), $debut, $fin, $compte['nom']);
                dire('C’est réservé, ' . resa_creneau($debut, $fin) . '. La confirmation part par e-mail au membre.');
                equipe_aller('./?jour=' . substr($debut, 0, 10));
            } catch (resa_exception $e) {
                // The rules speak to the member: quoted as they are, and the form comes back as it was filled in.
                dire('Réservation refusée : « ' . $e->getMessage() . ' »', true);
                $champs = ['jour', 'membre', 'machine', 'de', 'a', 'jour_fin'];
                equipe_aller('./?' . http_build_query(array_combine($champs, array_map(session::post(...), $champs))));
            }
    }
    equipe_aller("./?jour=$jour");
}

/** Seconds an e-mail has to leave before it is told as a failure. */
const DELAI_ENVOI = 300;

/** Place of a time among the 48 half hours of $jour, read on the wall clock: 0 when it is before, 48 after. */
function demi_heure(string $quand, string $jour, bool $suivante = false): int {
    if (!str_starts_with($quand, $jour)) {
        return $quand < $jour ? 0 : 48;
    }
    [$h, $m] = array_map(intval(...), explode(':', substr($quand, -5)));
    return 2 * $h + ($suivante ? (int) ceil($m / 30) : intdiv($m, 30));
}

$reservations = $planning->duJour($jour);
// A session uses the machines that require one of its trainings, as in planning::plages(); without a published time, none.
$seances = array_map(static fn(array $s): array => $s + ['formations' => $s['heure'] ? array_column($resa->seances->formations($s), 'id') : []],
    $resa->seances->entre($jour, $jour));
$espaces = $planning->espaces(true);
$de = 48;
$a = 0;
foreach ($espaces as &$espace) {
    foreach ($espace['machines'] as $i => &$m) {
        $m['lignes'] = [[]];
        $occupee = [...array_filter($reservations, static fn(array $r): bool => $r['machine_id'] === $m['id']),
            ...array_filter($seances, static fn(array $s): bool => $m['etat'] !== 'retiree'
                && array_intersect($s['formations'], array_column($m['formations'], 'id')) !== [])];
        usort($occupee, static fn(array $x, array $y): int => $x['debut'] <=> $y['debut']);
        foreach ($occupee as $r) {
            $case = ['de' => demi_heure($r['debut'], $jour), 'a' => demi_heure($r['fin'], $jour, true)] + $r;
            [$de, $a] = [min($de, $case['de']), max($a, $case['a'])];
            // Several people at once on the same machine, or a session set over a booking: each on the first line that is free.
            foreach ([...array_keys($m['lignes']), count($m['lignes'])] as $n) {
                if (($m['lignes'][$n] ?? []) === [] || end($m['lignes'][$n])['a'] <= $case['de']) {
                    $m['lignes'][$n][$case['de']] = $case;
                    break;
                }
            }
        }
        $m['ouvert'] = [];
        foreach ($m['etat'] === 'ouverte' ? $planning->plages($m, $jour) : [] as [$debut, $fin]) {
            [$x, $y] = [demi_heure($debut, $jour, true), demi_heure($fin, $jour)];
            [$de, $a] = [min($de, $x), max($a, $y)];
            $m['ouvert'] += array_fill($x, max(0, $y - $x), true);
        }
        if ($m['etat'] === 'retiree' && $m['lignes'] === [[]]) {
            unset($espace['machines'][$i]);
        }
    }
    unset($m);
}
unset($espace);
// Whole hours: each heads two columns.
[$de, $a] = [$de - $de % 2, $a + $a % 2];

$dus = $resa->reglements->dus('', $aujourdhui);
// A closure or a session that comes from the site cancels nothing, nor does registering for one: the bookings hit are told here, and in the day's list.
$fermetures = $resa->catalogue->fermetures();
$aAnnuler = array_column(array_merge([], ...array_map(static fn(array $f): array =>
    $planning->concernees($f['espace_id'], $f['machine_id'], $f['du'], $f['au']), $fermetures)), 'debut', 'id')
    + ($prises = $planning->prisesParSeance()) + ($trop = $planning->prisesEnTrop());
asort($aAnnuler);
/** What keeps a booking that is not over from its machine, or null. */
$ferme = static function (array $r) use ($fermetures, $prises, $trop, $maintenant): ?string {
    if (isset($prises[$r['id']])) {
        return 'la machine sert à une séance';
    }
    if (isset($trop[$r['id']])) {
        return 'l’espace dépasse sa limite avec les inscrits d’une séance';
    }
    foreach ($r['fin'] > $maintenant ? $fermetures : [] as $f) {
        if ($f['du'] < $r['fin'] && $f['au'] > $r['debut'] && in_array($f['espace_id'], [null, $r['espace_id']], true)
            && in_array($f['machine_id'], [null, $r['machine_id']], true)) {
            return $f['machine_id'] !== null ? 'cette machine est fermée' : ($f['espace_id'] !== null ? 'cet espace est fermé' : 'le FabLab est fermé');
        }
    }
    return null;
};
$local = courriers::local(RESERVER_URL);
// A try is counted before the mail server answers: an e-mail that is leaving has not failed.
$courriers = $local ? $resa->base->valeur('SELECT count(*) FROM courriers')
    : $resa->base->valeur('SELECT count(*) FROM courriers WHERE essais > 0 AND cree < ?', [date('Y-m-d H:i', $resa->base->heure() - DELAI_ENVOI)]);
$bloquees = $resa->membres->demandesBloquees();

$titre = resa_jour($jour, true);
equipe_debut(mb_strtoupper(mb_substr($titre, 0, 1)) . mb_substr($titre, 1), './', '', $jour === $aujourdhui ? 'Planning d’aujourd’hui' : 'Planning');
if ($seances !== [] || $aAnnuler !== [] || $dus !== [] || $courriers > 0 || $bloquees) { ?>
<section class="avoir hors-papier" aria-labelledby="titre-avoir">
  <h2 id="titre-avoir">À voir</h2>
  <ul>
<?php foreach ($seances as $s) { ?>
    <li><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a> <?= $jour === $aujourdhui ? 'aujourd’hui' : 'ce jour-là' ?><?= $s['heure'] ? ' à ' . resa_heure($s['debut']) : ', horaire à confirmer' ?>, <?= combien($s['inscrits'], 'inscrit') ?></li>
<?php }
    if ($aAnnuler !== []) { ?>
    <li><a href="./?jour=<?= substr((string) reset($aAnnuler), 0, 10) ?>#r<?= array_key_first($aAnnuler) ?>"><?= count($aAnnuler) > 1 ? count($aAnnuler) . ' réservations prises' : 'Une réservation prise' ?></a> sur un temps de fermeture ou de séance</li>
<?php }
    if ($dus !== []) { ?>
    <li><a href="reglements.php?du=<?= substr($dus[0]['debut'], 0, 10) ?>&amp;au=<?= $aujourdhui ?>&amp;etat=a-regler"><?= count($dus) > 1 ? count($dus) . ' passages à régler' : 'Un passage à régler' ?></a>, <?= resa_euros(array_sum(array_column($dus, 'prix'))) ?></li>
<?php }
    if ($courriers > 0) { ?>
    <li><a href="courriers.php"><?= combien($courriers, 'e-mail') ?></a> <?= $local ? 'à lire : aucun ne part de cet ordinateur' : 'en échec' ?></li>
<?php }
    if ($bloquees) { ?>
    <li>Trop de demandes de compte depuis une heure : la création de compte et « mot de passe oublié » sont refusés à tous pour le moment. Pour un membre qui attend, envoyez-lui un lien depuis sa fiche.</li>
<?php } ?>
  </ul>
</section>
<?php } ?>
<nav class="journee hors-papier" aria-label="Choisir le jour">
  <p class="journee__pas"><a href="./?jour=<?= date('Y-m-d', (int) strtotime("$jour -1 day")) ?>">← Veille</a>
<?php if ($jour !== $aujourdhui) { ?>
    <a href="./">Aujourd’hui</a>
<?php } ?>
    <a href="./?jour=<?= date('Y-m-d', (int) strtotime("$jour +1 day")) ?>">Lendemain →</a></p>
  <form class="filtre" action="./"><label for="aller">Aller au</label> <input id="aller" type="date" name="jour" value="<?= $jour ?>" required> <button class="btn btn--secondaire">Afficher</button></form>
  <a class="btn" href="#reserver">Réserver pour un membre</a>
</nav>
<?php if ($a === 0) { ?>
<p class="note">Le FabLab est fermé ce jour-là, et rien n’est réservé.</p>
<?php } else { ?>
<div class="tableau" tabindex="0" role="region" aria-label="Planning des machines">
<table class="planning">
  <caption class="invisible">Machines réservées, par demi-heure</caption>
  <thead><tr><th scope="col">Machine</th><?php for ($h = $de; $h < $a; $h += 2) { ?><th scope="col" colspan="2"<?= $jour === $aujourdhui && (int) substr($maintenant, 11, 2) === $h / 2 ? ' aria-current="time"' : '' ?>><?= $h / 2 ?>&nbsp;h</th><?php } ?></tr></thead>
<?php foreach ($espaces as $espace) {
        if ($espace['machines'] === []) {
            continue;
        }
        $nettoyage = (int) ceil($espace['nettoyage'] / planning::PAS); ?>
  <tbody>
    <tr class="planning__espace"><th scope="rowgroup" colspan="<?= $a - $de + 1 ?>"><span><?= e($espace['nom']) ?></span></th></tr>
<?php if ($espace['personnes'] !== null) {
            $heure = static fn(int $i): string => sprintf('%s %02d:%02d', $jour, intdiv($i, 2), $i % 2 * 30); ?>
    <tr class="planning__presents"><th scope="row">Personnes, <?= $espace['personnes'] ?> au plus</th><?php for ($i = $de; $i < $a; $i++) {
                $n = $planning->personnes($espace['id'], $heure($i), $heure($i + 1)); ?><td<?= $n >= $espace['personnes'] ? ' class="plein"' : '' ?>><?= $n . '/' . $espace['personnes'] ?></td><?php } ?></tr>
<?php }
        foreach ($espace['machines'] as $m) {
            foreach ($m['lignes'] as $n => $ligne) { ?>
    <tr><?php if ($n === 0) { ?><th scope="row"<?= count($m['lignes']) > 1 ? ' rowspan="' . count($m['lignes']) . '"' : '' ?>><?= e($m['nom']) ?><?= $m['etat'] === 'ouverte' ? '' : ' <small>' . e(mb_strtolower(catalogue::ETATS[$m['etat']] ?? 'Retirée')) . '</small>' ?></th><?php }
                $propre = 0;
                $etat = static function (int $i) use (&$propre, $m): string {
                    return $i < $propre ? 'nettoyage' : (isset($m['ouvert'][$i]) ? 'libre' : 'fermé');
                };
                for ($i = $de; $i < $a; $i += $large) {
                    $r = $ligne[$i] ?? null;
                    if ($r !== null) {
                        $large = $r['a'] - $i;
                        if (isset($r['formations'])) { ?><td class="planning__seance" colspan="<?= $large ?>"><a href="seance.php?id=<?= e($r['id']) ?>">Séance<span class="invisible"> « <?= e($r['titre']) ?> », <?= e(resa_creneau($r['debut'], $r['fin'])) ?></span></a></td><?php
                            continue;
                        }
                        $propre = $r['a'] + $nettoyage;
                        [$ouvre, $clot] = $r['membre_id'] === null ? ['<span>', '</span>'] : ['<a href="membre.php?id=' . $r['membre_id'] . '">', '</a>']; ?><td class="planning__resa" colspan="<?= $large ?>"><?= $ouvre . ($large > 1 ? e("$r[prenom] $r[nom]")
                            // Half an hour is too narrow for a name.
                            : '<span aria-hidden="true">' . e(mb_substr($r['prenom'], 0, 1) . ".\u{a0}" . mb_substr($r['nom'], 0, 1) . '.') . '</span><span class="invisible">' . e("$r[prenom] $r[nom]") . '</span>') ?><span class="invisible">, <?= e(resa_creneau($r['debut'], $r['fin'])) ?></span><?= $clot ?></td><?php
                        continue;
                    }
                    // The free half hours stay apart, to read the hours; the others make one block.
                    for ($large = 1; $etat($i) !== 'libre' && $i + $large < $a && !isset($ligne[$i + $large]) && $etat($i + $large) === $etat($i); $large++);
                    echo $etat($i) === 'libre' ? '<td' . ($i % 2 ? '' : ' class="planning__heure"') . '><span class="invisible">libre</span></td>'
                        : '<td class="planning__' . ($etat($i) === 'fermé' ? 'ferme' : 'nettoyage') . '" colspan="' . $large . '"><span class="invisible">' . $etat($i) . '</span></td>';
                } ?></tr>
<?php }
        } ?>
  </tbody>
<?php } ?>
</table>
</div>
<ul class="legende"><li><i class="planning__resa"></i> Réservé</li><?php if (array_merge([], ...array_column($seances, 'formations')) !== []) { ?><li><i class="planning__seance"></i> Séance</li><?php } ?><li><i class="planning__nettoyage"></i> Nettoyage</li><li><i class="planning__ferme"></i> Fermé</li><li><i></i> Libre</li></ul>
<?php }
if ($reservations !== []) { ?>
<section aria-labelledby="titre-passages">
  <h2 id="titre-passages"><?= count($reservations) > 1 ? count($reservations) . ' réservations' : 'Une réservation' ?></h2>
  <ul class="passages">
<?php foreach ($reservations as $r) {
        $prix = $r['montant'] ?? ($r['reglement'] === 'forfait' ? null : $resa->reglements->montant($r));
        $qui = "$r[prenom] $r[nom]"; ?>
    <li class="passage" id="r<?= $r['id'] ?>">
      <p class="passage__quand"><?= substr($r['debut'], 0, 10) === substr($r['fin'], 0, 10) ? resa_heure($r['debut']) . ' à ' . resa_heure($r['fin']) : e(resa_creneau($r['debut'], $r['fin'])) ?></p>
      <div>
        <h3><?= lien_membre($r) ?></h3>
        <p><?= e($r['machine']) ?><?= $r['telephone'] !== '' ? ' · ' . telephone($r['telephone']) : '' ?></p>
        <p class="donnee"><?= reglements::MODES[$r['reglement']] ?><?= $prix ? ' : ' . resa_euros($prix) : ($r['reglement'] === 'a-regler' && $prix === null ? ' : tarif à l’atelier' : '') ?><?= $r['par'] !== '' ? ' · réservé par ' . e($r['par']) : '' ?></p>
<?php if (($quoi = $ferme($r)) !== null) { ?>
        <p><span class="tampon">Réservée alors que <?= $quoi ?></span></p>
<?php } ?>
      </div>
      <div class="passage__gestes hors-papier">
<?php if ($r['debut'] <= $maintenant) {
            if ($r['presence'] === null) {
                echo bouton("./?jour=$jour", 'Présent', ['action' => 'presence', 'reservation' => $r['id'], 'presence' => 1], 'btn btn--secondaire btn--nu', $qui),
                    bouton("./?jour=$jour", 'Absent', ['action' => 'presence', 'reservation' => $r['id'], 'presence' => 0], 'btn btn--secondaire btn--nu', $qui);
            } else {
                echo $r['presence'] ? '<span class="ok">Présent</span>' : '<span class="tampon">Absent</span>',
                    bouton("./?jour=$jour", $r['presence'] ? 'Noter absent' : 'Noter présent', ['action' => 'presence', 'reservation' => $r['id'], 'presence' => 1 - $r['presence']], 'lien', $qui);
            } ?>
        <a class="passage__lien" href="reglements.php?du=<?= substr($r['debut'], 0, 10) ?>&amp;au=<?= substr($r['debut'], 0, 10) ?>#r<?= $r['id'] ?>">Règlement<span class="invisible"> de <?= e($qui) ?></span></a>
<?php }
        if ($r['fin'] > $maintenant) { ?>
        <details class="confirme"><summary>Annuler<span class="invisible"> la réservation de <?= e($qui) ?></span></summary>
          <form method="post" action="./?jour=<?= $jour ?>">
            <?= jeton_champ() ?><input type="hidden" name="action" value="annuler"><input type="hidden" name="reservation" value="<?= $r['id'] ?>">
            <div class="champ"><label for="motif-<?= $r['id'] ?>">Raison, écrite dans l’e-mail au membre</label><input id="motif-<?= $r['id'] ?>" name="motif" maxlength="200"></div>
            <button class="btn btn--rouge">Annuler et prévenir</button>
          </form>
        </details>
<?php } ?>
      </div>
    </li>
<?php } ?>
  </ul>
</section>
<?php } ?>
<section class="bloc hors-papier" id="reserver" aria-labelledby="titre-reserver">
  <h2 id="titre-reserver">Réserver pour un membre</h2>
  <p>Vous pouvez réserver en dehors des heures d’ouverture et sans délai. La formation, l’adhésion et le nombre de places restent vérifiés.</p>
  <form class="formulaire" method="post" action="./?jour=<?= $jour ?>">
    <?= jeton_champ() ?><input type="hidden" name="action" value="reserver">
<?php $membres = $machines = '';
foreach ($resa->membres->liste() as $m) {
    $membres .= options([$m['id'] => "$m[nom] $m[prenom]" . (membres::aJour($m, $jour) ? '' : ' (adhésion pas à jour)')], $param('membre'));
}
foreach ($planning->espaces() as $espace) {
    if (($ouvertes = array_filter($espace['machines'], static fn(array $m): bool => $m['etat'] === 'ouverte')) !== []) {
        $machines .= '<optgroup label="' . e($espace['nom']) . '">' . options(array_column($ouvertes, 'nom', 'id'), $param('machine')) . '</optgroup>';
    }
} ?>
    <div class="champ"><label for="membre">Membre</label>
      <select id="membre" name="membre" required><option value="">Choisir</option><?= $membres ?></select></div>
    <div class="champ"><label for="machine">Machine</label>
      <select id="machine" name="machine" required><option value="">Choisir</option><?= $machines ?></select></div>
    <?= champ('jour', 'Jour', $jour, ['type' => 'date', 'required' => true]) ?>
    <div class="paire">
      <?= champ('de', 'Début', $param('de'), ['type' => 'time', 'step' => 1800, 'required' => true, 'aria-describedby' => 'aide-heures']) ?>
      <?= champ('a', 'Fin', $param('a'), ['type' => 'time', 'step' => 1800, 'required' => true, 'aria-describedby' => 'aide-heures']) ?>
    </div>
    <p class="aide" id="aide-heures">À l’heure ou à la demi-heure.</p>
    <?= champ('jour_fin', 'Jour de fin, si ce n’est pas le même', $param('jour_fin'), ['type' => 'date']) ?>
    <button class="btn">Réserver</button>
  </form>
</section>
<?php
equipe_fin();
