<?php
// One member, as the team sees them: membership, trainings, bookings, sessions, bought hours, and their data (change,
// download, erase).
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$membre = $resa->membres->trouver((int) filter_input(INPUT_GET, 'id'));
if ($membre === null) {
    dire('Ce membre n’existe pas, ou plus.', true);
    equipe_aller('membres.php');
}
$id = $membre['id'];
$ici = 'membre.php?id=' . $id;
$aujourdhui = $resa->base->aujourdhui();
$unAn = membres::finAdhesion($aujourdhui);
$noms = ['prenom', 'nom', 'email', 'telephone', 'adhesion_fin', 'structure', 'gratuit', 'suspendu'];

if (equipe_envoi()) {
    $action = session::post('action');
    if ($action === 'exporter') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="reservations-membre-' . $id . '.json"');
        echo json_encode($resa->membres->exporter($id), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($action === 'supprimer') {
        equipe_faire(static function () use ($resa, $id): string {
            $resa->supprimerMembre($id, true);
            return 'Le compte est effacé. Ce qui a été payé reste compté dans les règlements, sans nom.';
        });
        equipe_aller('membres.php');
    }
    $lu = session::post('lu');
    if ($action === 'enregistrer') {
        $champs = array_combine($noms, array_map(session::post(...), $noms));
        try {
            $autreAdresse = $resa->membres->enregistrer($id, $champs, $lu);
            unset($_SESSION['fiche']);
            dire('Fiche enregistrée.' . ($autreAdresse ? ' L’adresse a changé : l’ancien accès est coupé, et un lien part à la nouvelle pour choisir un mot de passe.' : '')
                . dire_hors_conditions($resa, $resa->planning->deMembre($id)));
            equipe_aller($ici . ($autreAdresse ? '&lien=1' : ''));
        } catch (resa_exception $e) {
            equipe_refus('fiche', $id, $champs, $membre, $lu, $e->getMessage());
            equipe_aller("$ici&reprise=1#fiche");
        }
    }
    equipe_faire(static function () use ($resa, $compte, $membre, $id, $action, $lu, $unAn): string {
        switch ($action) {
            case 'un-an':
                $resa->membres->enregistrer($id, ['adhesion_fin' => $unAn, 'structure' => (string) $membre['structure']] + $membre, $lu);
                return 'Adhésion notée jusqu’au ' . resa_date($unAn) . '.';
            case 'formations':
                $listes = array_map(static fn(string $nom): array => array_filter((array) ($_POST[$nom] ?? []), is_string(...)), ['formations', 'affichees']);
                $resa->membres->habiliter($id, $listes[0], $compte['nom'], true, $listes[1]);
                return 'Formations enregistrées.' . dire_hors_conditions($resa, $resa->planning->deMembre($id));
            case 'forfait':
                $resa->reglements->ajouterForfait($membre, session::post('tarif'), (float) str_replace(',', '.', session::post('heures')),
                    session::post('du'), session::post('au'), session::post('partage') === '1', $compte['nom']);
                return 'Forfait ajouté.';
            case 'retirer-forfait':
                $resa->reglements->retirerForfait((int) session::post('forfait'));
                return 'Forfait retiré.';
            case 'lien':
                $resa->membres->renvoyerLien($id);
                return 'Un nouveau lien part par e-mail. Il sert une fois, pendant 7 jours.';
        }
        throw new resa_exception('Action inconnue.');
    });
    equipe_aller($ici . ($action === 'lien' ? '&lien=1' : ''));
}

$aJour = membres::aJour($membre, $aujourdhui);
$validees = array_column($resa->membres->habilitations($id), null, 'id');
$aVenir = $resa->planning->deMembre($id);
$hors = array_column(hors_conditions($resa, $aVenir), 'id');
$passees = $resa->planning->deMembre($id, true);
$seances = [...$resa->seances->deMembre($id), ...$resa->seances->deMembre($id, true)];
$forfaits = $resa->reglements->forfaits($id, $membre['structure_id']);
$servis = array_column($resa->base->lire('SELECT DISTINCT forfait_id FROM reservations WHERE forfait_id IS NOT NULL'), 'forfait_id');
$du = $resa->reglements->du($id);
$maintenant = $resa->base->maintenant();
$lu = resa_empreinte($membre);
$v = ['adhesion_fin' => (string) $membre['adhesion_fin'], 'structure' => (string) $membre['structure']] + $membre;
$reprise = filter_input(INPUT_GET, 'reprise') !== null && ($_SESSION['fiche']['id'] ?? null) === $id;
if ($reprise) {
    ['champs' => $v, 'lu' => $lu] = $_SESSION['fiche'];
}
// Why the sheet was refused is read beside its form, where the page comes back.
$refus = $reprise ? equipe_message() : null;

equipe_debut("$membre[prenom] $membre[nom]", 'membres.php', '', 'Membre');
echo filter_input(INPUT_GET, 'lien') === '1' ? courrier_local($resa, $membre['email']) : '';
?>
<div class="fiche">
  <dl class="plaque">
    <div><dt>Adhésion</dt><dd><?= $aJour ? 'À jour jusqu’au ' . resa_date($membre['adhesion_fin'])
        : '<span class="tampon">' . ($membre['adhesion_fin'] === null ? 'Aucune' : 'Finie le ' . resa_date($membre['adhesion_fin'])) . '</span>' ?>
      <?= bouton($ici, 'Noter un an à partir d’aujourd’hui', ['action' => 'un-an', 'lu' => resa_empreinte($membre)], 'lien') ?></dd></div>
<?php if ($membre['suspendu']) { ?>
    <div><dt>Compte</dt><dd><span class="tampon">Suspendu</span><small>ne peut ni réserver ni s’inscrire</small></dd></div>
<?php }
if ($du > 0) { ?>
    <div><dt>À régler</dt><dd><?= resa_euros($du) ?></dd></div>
<?php } ?>
    <div><dt>Joindre</dt><dd><a href="mailto:<?= e($membre['email']) ?>"><?= e($membre['email']) ?></a><?= $membre['telephone'] === '' ? '' : '<br>' . telephone($membre['telephone']) ?></dd></div>
<?php if ($membre['structure'] !== null) { ?>
    <div><dt>Structure</dt><dd><a href="membres.php?q=<?= e(rawurlencode($membre['structure'])) ?>"><?= e($membre['structure']) ?></a></dd></div>
<?php } ?>
    <div><dt>Connexion</dt><dd><?= $resa->membres->sansMotDePasse($membre) ? 'Mot de passe pas encore choisi' : 'Dernière le ' . resa_date($membre['vu'] ?? $membre['cree']) ?><small>compte ouvert le <?= resa_date($membre['cree']) ?></small></dd></div>
  </dl>
  <div class="choix">
    <section aria-labelledby="titre-formations">
      <h2 id="titre-formations">Formations validées</h2>
      <form method="post" action="<?= $ici ?>">
        <?= jeton_champ() ?><input type="hidden" name="action" value="formations">
        <fieldset class="cases"><legend>Chaque formation cochée ouvre la réservation de ses machines.</legend>
<?php foreach ($resa->catalogue->formations() as $f) {
    $validee = $validees[$f['id']] ?? null; ?>
          <label class="case"><input type="checkbox" name="formations[]" value="<?= e($f['id']) ?>"<?= $validee ? ' checked' : '' ?>> <span><?= e($f['nom']) ?><?= $validee ? '<small>validée le ' . resa_date($validee['date']) . ' par ' . e($validee['par']) . '</small>' : '' ?></span></label>
<?php   // Only what this form changes is changed: what a colleague validates in between stays.
    echo $validee ? '<input type="hidden" name="affichees[]" value="' . e($f['id']) . '">' : '';
} ?>
        </fieldset>
        <button class="btn">Enregistrer les formations</button>
      </form>
    </section>
    <section aria-labelledby="titre-reservations">
      <h2 id="titre-reservations">Réservations à venir</h2>
<?php if ($aVenir === []) { ?>
      <p>Rien de réservé.</p>
<?php } else { ?>
      <ul class="lignes">
<?php foreach ($aVenir as $r) {
        $prix = $resa->reglements->montant($r); ?>
        <li class="ligne"><div><h3><?= e($r['machine']) ?></h3>
          <p><?= e(resa_creneau($r['debut'], $r['fin'])) ?> · <small class="prix"><?= $prix === null ? 'tarif à l’atelier' : ($prix > 0 ? resa_euros($prix) : ($resa->reglements->compris($r) ? 'compris dans une autre' : 'gratuit')) ?></small></p>
          <?= in_array($r['id'], $hors, true) ? '<p><span class="tampon">Conditions non remplies</span></p>' : '' ?></div>
          <a class="passage__lien" href="./?jour=<?= substr($r['debut'], 0, 10) ?>#r<?= $r['id'] ?>">Voir au planning<span class="invisible">, <?= e($r['machine']) ?></span></a></li>
<?php } ?>
      </ul>
<?php } ?>
      <p><a class="btn btn--secondaire" href="./?membre=<?= $id ?>#reserver">Réserver pour ce membre</a></p>
    </section>
<?php if ($passees !== []) { ?>
    <section aria-labelledby="titre-passees">
      <h2 id="titre-passees">Passages</h2>
      <div class="tableau" tabindex="0" role="region" aria-label="Tableau des passages"><table>
        <thead><tr><th scope="col">Date</th><th scope="col">Machine</th><th scope="col">Durée</th><th scope="col">Présence</th><th scope="col">Prix</th><th scope="col">Règlement</th></tr></thead>
        <tbody>
<?php foreach ($passees as $r) {
        $annulee = $r['annulee'] !== null && !a_rembourser($r);
        $prix = $annulee || $r['reglement'] === 'forfait' ? null : ($r['montant'] ?? $resa->reglements->montant($r)); ?>
          <tr><td><?= resa_date($r['debut']) ?></td><th scope="row"><?= e($r['machine']) ?></th><td><?= resa_duree(resa_minutes($r['debut'], $r['fin'])) ?></td>
            <td><?= $r['annulee'] !== null ? '–' : match ($r['presence']) { 1 => 'Présent', 0 => 'Absent', default => 'À noter' } ?></td><td><?= $prix === null ? '–' : resa_euros($prix) ?></td>
            <td><?php if ($annulee) { ?>Annulée<?php } else { $j = substr($r['debut'], 0, 10); ?><a href="reglements.php?du=<?= $j ?>&amp;au=<?= $j ?>#r<?= $r['id'] ?>"><?= a_rembourser($r) ? 'Annulée, à rembourser' : reglements::MODES[$r['reglement']] ?><span class="invisible">, <?= e($r['machine']) ?> le <?= resa_date($j) ?></span></a><?php } ?></td></tr>
<?php } ?>
        </tbody>
      </table></div>
    </section>
<?php }
if ($seances !== []) { ?>
    <section aria-labelledby="titre-seances">
      <h2 id="titre-seances">Formations et ateliers</h2>
      <ul class="lignes">
<?php foreach ($seances as $s) { ?>
        <li class="ligne ligne--etat"><div><h3><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a></h3><p><?= e(resa_jour($s['debut'], true)) ?></p></div>
          <p><?= match (true) {
              in_array($s['statut'], ['annule', 'reporte'], true) => '<span class="tampon">' . ($s['statut'] === 'annule' ? 'Annulée' : 'Reportée') . '</span>',
              // Every past session leaves the agenda sooner or later: said while it is still to come.
              $s['retiree'] && $s['fin'] > $maintenant => '<span class="tampon">Retirée de l’agenda</span>',
              $s['etat'] === 'attente' => 'Liste d’attente',
              $s['presence'] !== null => $s['presence'] ? '<span class="ok">Présent</span>' : 'Absent',
              default => 'Inscrit',
          } ?></p></li>
<?php } ?>
      </ul>
    </section>
<?php } ?>
    <section aria-labelledby="titre-forfaits">
      <h2 id="titre-forfaits">Heures achetées d’avance</h2>
<?php if ($forfaits !== []) { ?>
      <ul class="lignes">
<?php foreach ($forfaits as $f) { ?>
        <li class="ligne"><div><h3><?= e($f['tarif']) ?>, <?= resa_duree($f['minutes']) ?></h3>
          <p>Reste <strong><?= resa_duree(max(0, $f['reste'])) ?></strong>. Du <?= resa_date($f['du']) ?><?= $f['au'] !== null ? ' au ' . resa_date($f['au']) : ', sans limite' ?><?= $f['structure'] !== null ? ', partagé avec ' . e($f['structure']) : '' ?>. Noté par <?= e($f['par']) ?>.</p></div>
<?php if (!in_array($f['id'], $servis, true)) {
            echo bouton_confirme($ici, 'Retirer', 'Ce forfait n’a pas encore servi : il disparaît.', 'Retirer ce forfait', ['action' => 'retirer-forfait', 'forfait' => $f['id']], $f['tarif']);
        } ?></li>
<?php } ?>
      </ul>
<?php } ?>
      <details class="deroule"><summary>Ajouter un forfait</summary>
        <form class="formulaire" method="post" action="<?= $ici ?>">
          <?= jeton_champ() ?><input type="hidden" name="action" value="forfait">
          <div class="champ"><label for="tarif">Pour les machines au tarif</label>
            <select id="tarif" name="tarif"><?= options(array_column($resa->catalogue->tarifs(), 'nom', 'id')) ?></select></div>
          <?= champ('heures', 'Nombre d’heures', '', ['inputmode' => 'decimal', 'maxlength' => 6, 'required' => true]) ?>
          <div class="paire">
            <?= champ('du', 'Premier jour', $aujourdhui, ['type' => 'date', 'required' => true]) ?>
            <?= champ('au', 'Dernier jour (facultatif)', '', ['type' => 'date']) ?>
          </div>
<?php if ($membre['structure'] !== null) { ?>
          <label class="case"><input type="checkbox" name="partage" value="1"> <span>Partagé avec tous les membres de <?= e($membre['structure']) ?></span></label>
<?php } ?>
          <button class="btn btn--secondaire">Ajouter le forfait</button>
        </form>
      </details>
    </section>
    <section id="fiche" aria-labelledby="titre-fiche">
      <h2 id="titre-fiche">Fiche</h2>
<?php if ($reprise) { ?>
      <?= $refus === null ? '' : note(...$refus) ?>
      <p><a class="lien-fleche" href="<?= $ici ?>">Voir la fiche enregistrée</a></p>
<?php } ?>
      <form class="formulaire" method="post" action="<?= $ici ?>">
        <?= jeton_champ() ?><input type="hidden" name="action" value="enregistrer"><input type="hidden" name="lu" value="<?= e($lu) ?>">
        <?= champ('prenom', 'Prénom', $v['prenom'], ['maxlength' => membres::MAX_PRENOM, 'autocomplete' => 'off', 'required' => true]) ?>
        <?= champ('nom', 'Nom', $v['nom'], ['maxlength' => membres::MAX_NOM, 'autocomplete' => 'off', 'required' => true]) ?>
        <?= champ('email', 'Adresse e-mail', $v['email'], ['type' => 'email', 'maxlength' => 160, 'autocomplete' => 'off', 'required' => true], 'C’est aussi son identifiant de connexion : la changer coupe l’ancien accès et envoie un lien à la nouvelle.') ?>
        <?= champ('telephone', 'Téléphone', $v['telephone'], ['type' => 'tel', 'maxlength' => 30, 'autocomplete' => 'off']) ?>
        <?= champ('adhesion_fin', 'Dernier jour de l’adhésion', $v['adhesion_fin'], ['type' => 'date']) ?>
        <?= champ('structure', 'Structure (facultatif)', $v['structure'], ['maxlength' => 120, 'list' => 'structures', 'autocomplete' => 'off'], 'Entreprise ou organisme : ses membres partagent les forfaits de la structure.') ?>
        <datalist id="structures">
<?php foreach ($resa->catalogue->structures() as $s) { ?>
          <option value="<?= e($s) ?>"></option>
<?php } ?>
        </datalist>
        <label class="case"><input type="checkbox" name="gratuit" value="1"<?= $v['gratuit'] ? ' checked' : '' ?>> <span>Machines gratuites<small>par exemple dans le cadre d’une convention</small></span></label>
        <label class="case"><input type="checkbox" name="suspendu" value="1"<?= $v['suspendu'] ? ' checked' : '' ?>> <span>Compte suspendu<small>ne peut plus réserver ni s’inscrire ; ses réservations déjà prises restent</small></span></label>
        <button class="btn">Enregistrer la fiche</button>
      </form>
    </section>
    <section aria-labelledby="titre-compte">
      <h2 id="titre-compte">Compte et données</h2>
      <div class="actions">
        <?= bouton($ici, 'Envoyer un lien pour choisir le mot de passe', ['action' => 'lien'], 'lien') ?>
        <?= bouton($ici, 'Télécharger ses données', ['action' => 'exporter'], 'lien') ?>
        <?= bouton_confirme($ici, 'Effacer ce membre', 'Ses réservations et inscriptions à venir sont annulées, son historique est effacé'
            . ($du > 0 ? ', y compris ' . resa_euros($du) . ' à régler' : '') . '. Ce qui a été payé reste compté, sans son nom. C’est définitif.', 'Effacer définitivement', ['action' => 'supprimer']) ?>
      </div>
    </section>
  </div>
</div>
<?php
equipe_fin();
