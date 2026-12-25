<?php
// One machine of the bookings: to add (?espace=), to add from another one (?copie=) or to change (?id=), a removed one
// included: its space, training or price may have to go. What is typed waits in the session when the form is refused, or
// while a missing space, training or price is made on reglages.php.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$catalogue = $resa->catalogue;
$param = static fn(string $nom): string => is_string($_GET[$nom] ?? null) ? $_GET[$nom] : '';

$id = $param('id');
$source = $resa->planning->machine($id !== '' ? $id : $param('copie'));
$retiree = ($source['etat'] ?? '') === 'retiree';
if (($id !== '' || $param('copie') !== '') && ($source === null || ($retiree && $id === ''))) {
    dire('Cette machine n’est plus dans la liste.', true);
    equipe_aller('machines.php');
}
$ici = 'machine.php' . ($id !== '' ? '?id=' . rawurlencode($id) : '');
$aVenir = $id === '' ? 0 : count($resa->planning->concernees(null, $id, $resa->base->maintenant(), '9999'));
$espaces = array_column($resa->planning->espaces(true), null, 'id');

/** Machine sheets of the site: end of their address => name. */
$fiches = [];
foreach (glob(CONTENT_DIR . '/machines/*.json') ?: [] as $fichier) {
    $nom = json_decode((string) @file_get_contents($fichier), true)['nom'] ?? null;
    $fiches[basename($fichier, '.json')] = is_string($nom) ? $nom : basename($fichier, '.json');
}

if (equipe_envoi()) {
    $action = session::post('action');
    if ($action === 'supprimer') {
        equipe_faire(static function () use ($catalogue, $id, $source): string {
            return "« $source[nom] » est retirée." . dire_annulees($catalogue->supprimerMachine($id));
        });
        equipe_aller('machines.php');
    }
    $champs = ['formations' => array_values(array_filter(is_array($_POST['formations'] ?? null) ? $_POST['formations'] : [], is_string(...)))];
    foreach (['nom', 'espace_id', 'places', 'etat', 'libre', 'tarif_id', 'note', 'fiche', 'ordre'] as $c) {
        $champs[$c] = session::post($c);
    }
    $lu = session::post('lu');
    $_SESSION['machine'] = ['id' => $id, 'champs' => $champs, 'lu' => $lu];
    if (in_array($action, ['espaces', 'formations', 'tarifs'], true)) {
        equipe_aller("reglages.php?machine=1&ici=$action-#$action-");
    }
    try {
        if ($champs['fiche'] !== '' && !isset($fiches[$champs['fiche']])) {
            throw new resa_exception('Cette page n’est plus sur le site : choisissez-en une autre, ou « Aucune ».');
        }
        if ($champs['etat'] === 'ouverte' && $champs['formations'] === [] && $champs['libre'] !== '1') {
            throw new resa_exception('Aucune formation n’est cochée : cochez « Accès libre » pour ouvrir cette machine à tout adhérent à jour, ou laissez-la « Pas à la réservation ».');
        }
        if (trim($champs['ordre']) === '') {
            $champs['ordre'] = max([0, ...array_column($espaces[$champs['espace_id']]['machines'] ?? [], 'ordre')]) + 10;
        }
        $enregistree = $catalogue->machine($id, $champs, $lu);
    } catch (resa_exception $e) {
        equipe_refus('machine', $id, $champs, $id === '' ? null : $source, $lu, $e->getMessage());
        equipe_aller($ici . ($id !== '' ? '&' : '?') . 'reprise=1');
    }
    unset($_SESSION['machine']);
    $nom = $resa->planning->machine($enregistree)['nom'];
    dire(($id !== '' ? "« $nom » est enregistrée." : "« $nom » est ajoutée." . ($champs['etat'] === 'fermee' ? ' Elle n’est pas encore à la réservation : ouvrez-la quand elle est prête.' : ''))
        . dire_depassements($resa, $champs['espace_id'])
        . dire_hors_conditions($resa, $resa->base->lire(planning::LISTE . ' WHERE r.machine_id = ? AND r.annulee IS NULL AND r.fin > ? ORDER BY r.debut', [$enregistree, $resa->base->maintenant()])));
    equipe_aller($id !== '' ? "machines.php?ici=$id#machine-$id" : "machine.php?id=$enregistree&nouvelle=1");
}

$v = ['nom' => '', 'espace_id' => $param('espace'), 'places' => 1, 'etat' => 'fermee', 'tarif_id' => '', 'note' => '', 'fiche' => '', 'ordre' => '', 'formations' => []];
if ($source !== null) {
    $v = ['formations' => array_column($source['formations'], 'id')] + $source;
}
// Open to everybody is never the answer by itself: ticked only for a machine that already is.
$v['libre'] = $v['etat'] === 'ouverte' && $v['formations'] === [] ? '1' : '';
if ($param('copie') !== '') {
    // « Bambu Lab A1 n° 3 » → « n° 4 », « Scie à ruban » → « Scie à ruban n° 2 »: the first number nobody has.
    $noms = array_column(array_merge([], ...array_column($espaces, 'machines')), 'nom');
    $base = (string) preg_replace('~ n° \d+\z~u', '', $source['nom']);
    for ($n = 2; in_array("$base n° $n", $noms, true); $n++);
    $v = ['nom' => "$base n° $n", 'etat' => $source['etat'] === 'panne' ? 'ouverte' : $source['etat']] + $v;
}
$reprise = $param('reprise') !== '' && ($_SESSION['machine']['id'] ?? null) === $id;
if ($reprise) {
    $v = $_SESSION['machine']['champs'] + $v;
}
$tarifs = array_map(static fn(array $t): string => "$t[nom], " . resa_euros($t['heure']) . ' de l’heure', array_column($catalogue->tarifs(), null, 'id'));

equipe_debut($id !== '' ? $source['nom'] : 'Ajouter une machine', 'machines.php', match (true) {
    $id !== '' => $retiree ? 'Machine retirée : les membres ne la voient plus. Ses réservations passées sont gardées.' : '',
    $source !== null => "Tout est repris de « $source[nom] » : vérifiez le nom, puis enregistrez.",
    default => 'Un nom et un espace suffisent : la machine est ajoutée sans être encore à la réservation.',
}, $id !== '' ? $source['espace'] : 'Réservations, équipe');

if ($param('nouvelle') !== '' && $id !== '') { ?>
<section class="suite" aria-labelledby="titre-suite">
  <h2 id="titre-suite">Et maintenant ?</h2>
  <ul>
    <li><a class="lien-fleche" href="<?= e(RESERVER_URL) ?>machine.php?id=<?= e($id) ?>">Voir ce que voient les membres</a></li>
<?php if ($source['fiche'] === '' && comptes::peut($compte, 'site')) { ?>
    <li><a class="lien-fleche" href="<?= e(session::chemin()) ?>fiches.php#/collections/machines/new">Écrire sa page sur le site</a>
      <p class="aide">Photo, caractéristiques, fonctionnement. Une fois la page publiée, revenez la choisir ci-dessous.</p></li>
<?php } ?>
    <li><a class="lien-fleche" href="machine.php?copie=<?= e($id) ?>">En ajouter une pareille</a></li>
    <li><a class="lien-fleche" href="machines.php?ici=<?= e($id) ?>#machine-<?= e($id) ?>">Revenir à la liste</a></li>
  </ul>
</section>
<?php }
if ($reprise && $id !== '') { ?>
<p><a class="lien-fleche" href="<?= e($ici) ?>">Voir la fiche enregistrée</a></p>
<?php } ?>
<form class="saisie" method="post" action="<?= e($ici) ?>">
  <?= jeton_champ() ?><input type="hidden" name="lu" value="<?= $id === '' ? '' : e($reprise ? $_SESSION['machine']['lu'] : resa_empreinte($source)) ?>">
  <?php // The Enter key presses the first button of a form: it must save, not leave for another page. ?>
  <button class="invisible" tabindex="-1" aria-hidden="true">Enregistrer</button>
  <section class="espace" aria-labelledby="titre-quoi">
    <header class="espace__tete"><h2 id="titre-quoi"><span class="numero">1</span> La machine</h2></header>
    <div class="saisie__champs">
      <?= champ('nom', 'Nom', (string) $v['nom'], ['required' => true, 'maxlength' => 120, 'autofocus' => $id === '' && !$reprise], 'Comme on l’appelle à l’atelier.') ?>
      <div class="champ"><label for="espace_id">Espace</label>
        <select id="espace_id" name="espace_id" required><?= options(['' => 'Choisir…'] + array_column($espaces, 'nom', 'id'), $v['espace_id']) ?></select>
        <button class="lien" name="action" value="espaces" formnovalidate>Créer un espace</button></div>
      <?= champ('places', 'Personnes à la fois sur cette machine', (string) $v['places'], ['type' => 'number', 'min' => 1, 'max' => 100, 'required' => true], '1 pour une machine, davantage pour un établi partagé.') ?>
    </div>
  </section>
  <section class="espace" aria-labelledby="titre-qui">
    <header class="espace__tete"><h2 id="titre-qui"><span class="numero">2</span> Qui peut la réserver</h2>
      <p class="aide">Les adhérents à jour qui ont suivi toutes les formations cochées.</p></header>
    <div class="saisie__champs">
      <fieldset class="cases"><legend>Formations demandées</legend>
<?php foreach ($catalogue->formations() as $f) { ?>
        <label class="case"><input type="checkbox" name="formations[]" value="<?= e($f['id']) ?>"<?= in_array($f['id'], $v['formations'], true) ? ' checked' : '' ?>> <?= e($f['nom']) ?></label>
<?php }
if (!$retiree) { ?>
        <label class="case case--libre"><input type="checkbox" name="libre" value="1"<?= $v['libre'] === '1' ? ' checked' : '' ?>>
          <span>Accès libre <small>Sans formation cochée : tout adhérent à jour pourra réserver cette machine, même sans savoir s’en servir.</small></span></label>
<?php } ?>
      </fieldset>
      <button class="lien" name="action" value="formations" formnovalidate>Créer une formation</button>
    </div>
  </section>
  <section class="espace" aria-labelledby="titre-prix">
    <header class="espace__tete"><h2 id="titre-prix"><span class="numero">3</span> Son prix</h2></header>
    <div class="saisie__champs">
      <div class="champ"><label for="tarif_id">Tarif</label>
        <p class="aide" id="aide-tarif_id">Sans prix, les membres lisent « Tarif à l’atelier ».</p>
        <select id="tarif_id" name="tarif_id" aria-describedby="aide-tarif_id"><?= options(['' => 'Sans prix'] + $tarifs, (string) $v['tarif_id']) ?></select>
        <button class="lien" name="action" value="tarifs" formnovalidate>Créer un tarif</button></div>
    </div>
  </section>
  <section class="espace" aria-labelledby="titre-vue">
    <header class="espace__tete"><h2 id="titre-vue"><span class="numero">4</span> Ce que voient les membres</h2></header>
    <div class="saisie__champs">
<?php if (!$retiree) { ?>
      <fieldset class="cases"><legend>État</legend>
<?php foreach (['ouverte' => 'Elle se réserve dès l’enregistrement.', 'panne' => 'Affichée « En panne », sans créneau.',
    'fermee' => 'Affichée sans créneau, par exemple le temps de choisir sa formation.'] as $etat => $aide) { ?>
        <label class="case"><input type="radio" name="etat" value="<?= $etat ?>"<?= $v['etat'] === $etat ? ' checked' : '' ?>>
          <span><?= catalogue::ETATS[$etat] ?> <small><?= $aide ?></small></span></label>
<?php } ?>
      </fieldset>
<?php } ?>
      <?= champ_long('note', 'Mot pour les membres (facultatif)', $v['note'], 300, 'Affiché sous le nom de la machine : âge minimum, matériel à apporter…') ?>
      <div class="champ"><label for="fiche">Sa page sur le site</label>
        <p class="aide" id="aide-fiche">Les membres y trouvent photo et caractéristiques.</p>
        <select id="fiche" name="fiche" aria-describedby="aide-fiche"><?= options(['' => 'Aucune'] + $fiches, $v['fiche']) ?></select>
<?php if (isset($fiches[$v['fiche']])) { ?>
        <p class="actions"><a href="/machines/<?= e($v['fiche']) ?>/">Voir cette page</a>
<?php if (comptes::peut($compte, 'site')) { ?>
          <a href="<?= e(session::chemin()) ?>fiches.php#/collections/machines/entries/<?= e($v['fiche']) ?>">La modifier</a>
<?php } ?></p>
<?php } ?></div>
      <?= champ('ordre', 'Place dans la liste de l’espace', (string) $v['ordre'], ['type' => 'number', 'min' => 0, 'max' => 9999], 'Les plus petits nombres en premier. Vide : à la fin.') ?>
    </div>
  </section>
  <p class="actions saisie__fin"><button class="btn btn--grand"><?= $id !== '' ? 'Enregistrer' : 'Ajouter la machine' ?></button>
    <a href="machines.php">Revenir sans enregistrer</a></p>
</form>
<?php if ($retiree) { ?>
<section class="espace" aria-labelledby="titre-remettre">
  <header class="espace__tete"><h2 id="titre-remettre">Remettre la machine</h2></header>
  <div class="saisie__champs">
    <p>Elle revient dans la liste sans être encore à la réservation : vérifiez ses formations, puis ouvrez-la.</p>
    <?= bouton('machines.php', 'Remettre', ['action' => 'remettre', 'machine' => $id], 'btn btn--secondaire', $source['nom']) ?>
  </div>
</section>
<?php } elseif ($id !== '') {
    $servie = $resa->base->valeur('SELECT count(*) FROM reservations WHERE machine_id = ?', [$id]) > 0;
    $question = match ($aVenir) {
        0 => 'Aucune réservation à venir.',
        1 => 'Une réservation à venir sera annulée et le membre prévenu par e-mail.',
        default => "$aVenir réservations à venir seront annulées et les membres prévenus par e-mail.",
    } . ($servie ? ' L’historique et les règlements sont gardés, et vous pourrez remettre la machine depuis la liste.'
        : ' Elle n’a jamais été réservée : elle sera effacée pour de bon.'); ?>
<section class="espace" id="retirer" aria-labelledby="titre-retirer">
  <header class="espace__tete"><h2 id="titre-retirer">Retirer la machine</h2></header>
  <div class="saisie__champs">
    <p>Pour quelques jours, mettez-la plutôt « En panne » ou <a href="reglages.php?ici=fermetures-&amp;cible=machine:<?= e($id) ?>#fermetures-">ajoutez une fermeture</a>.</p>
    <?= bouton_confirme($ici, 'Retirer cette machine', $question, 'Retirer', ['action' => 'supprimer'], $source['nom']) ?>
  </div>
</section>
<?php }
equipe_fin();
