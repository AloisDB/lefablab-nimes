<?php
// The member's account: what is booked, what was, the trainings and the membership, and their own data (read, change,
// download, erase).
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$membre = porte::exiger();
$id = $membre['id'];
$modifier = session::post('action') === 'modifier';
// Refused, or sent from a page left open too long, what was typed shows again.
$saisie = $modifier ? array_map(session::post(...), ['prenom' => 'prenom', 'nom' => 'nom', 'telephone' => 'telephone']) : $membre;

if (porte::envoi()) {
    $refuse = false;
    try {
        switch (session::post('action')) {
            case 'annuler':
                $resa->planning->annuler((int) session::post('reservation'), $id);
                dire('Réservation annulée : le créneau est de nouveau libre.');
                break;
            case 'oublier':
                $resa->planning->oublierAlerte($id, session::post('machine'), session::post('debut'));
                dire('Vous ne serez pas prévenu pour ce créneau.');
                break;
            case 'modifier':
                $resa->membres->freiner($id);
                $resa->membres->modifier($id, session::post('prenom'), session::post('nom'), session::post('telephone'));
                dire('Vos coordonnées sont à jour.');
                break;
            case 'exporter':
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="mes-reservations-fablab.json"');
                echo json_encode($resa->membres->exporter($id), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                exit;
            case 'supprimer':
                // An account left open on a shared computer is not enough to erase it for good.
                try {
                    $resa->membres->connexion($membre['email'], session::post('mot_de_passe'), porte::ip(), session::appareil());
                } catch (resa_exception $e) {
                    throw $e->getMessage() === membres::MESSAGE_ECHEC ? new resa_exception('Mot de passe incorrect : votre compte n’est pas supprimé.') : $e;
                }
                $resa->supprimerMembre($id);
                porte::deconnecter();
                dire('Votre compte et vos données de réservation sont effacés.');
                porte::aller('./');
        }
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
        $refuse = true;
    }
    if (!$refuse || !$modifier) {
        porte::aller('compte.php');
    }
}

$reservations = $resa->planning->deMembre($id);
$passees = $resa->planning->deMembre($id, true);
$seances = $resa->seances->deMembre($id);
$suivies = array_slice(array_filter($resa->seances->deMembre($id, true), static fn(array $s): bool => $s['etat'] === 'inscrit'), 0, 10);
$alertes = $resa->planning->alertes($id);
$forfaits = $resa->reglements->forfaits($id, $membre['structure_id']);
$formes = $resa->membres->habilitations($id);
$aJour = membres::aJour($membre, $resa->base->aujourdhui());
$du = $resa->reglements->du($id);
$maintenant = $resa->base->maintenant();
$perdu = array_filter($forfaits, static fn(array $f): bool => $f['structure'] === null && $f['reste'] > 0
    && ($f['au'] === null || $f['au'] >= $resa->base->aujourdhui())) !== [];

membre_debut('Bonjour ' . $membre['prenom'], 'compte.php', '', 'Mon compte');
echo suspendu($membre); ?>
<div class="fiche">
  <dl class="plaque">
    <div><dt>Adhésion</dt><dd><?= $aJour ? 'À jour jusqu’au ' . resa_date($membre['adhesion_fin'])
        : '<span class="tampon">Pas à jour</span><small><a href="' . LIEN_ADHESION . '">Adhérer ou renouveler</a>. Déjà fait ? L’équipe la valide sous peu.</small>' ?></dd></div>
    <div><dt>Formations</dt><dd><?= $formes === [] ? 'Aucune pour le moment<small><a href="seances.php">Voir les prochaines</a></small>'
        : implode('<br>', array_map(static fn(array $f): string => e($f['nom']), $formes)) ?></dd></div>
<?php if ($membre['structure'] !== null) { ?>
    <div><dt>Structure</dt><dd><?= e($membre['structure']) ?></dd></div>
<?php }
foreach ($forfaits as $f) { ?>
    <div><dt>Forfait</dt><dd><?= e($f['tarif']) ?> : reste <?= resa_duree(max(0, $f['reste'])) ?><small><?= $f['structure'] !== null ? 'partagé avec votre structure' : '' ?><?= $f['au'] !== null ? ($f['structure'] !== null ? ', ' : '') . 'jusqu’au ' . resa_date($f['au']) : '' ?></small></dd></div>
<?php }
if ($du > 0) { ?>
    <div><dt>À régler</dt><dd><?= resa_euros($du) ?><small>à l’atelier, lors de votre prochain passage</small></dd></div>
<?php } ?>
  </dl>
  <div class="choix">
    <section aria-labelledby="titre-machines">
      <h2 id="titre-machines">Vos machines</h2>
<?php if ($reservations === []) { ?>
      <p>Rien de réservé. <a class="lien-fleche" href="./">Réserver une machine</a></p>
<?php } else { ?>
      <ul class="lignes">
<?php foreach ($reservations as $r) { ?>
        <li class="ligne">
          <div><h3><?= e($r['machine']) ?></h3>
            <p><?= e(resa_creneau($r['debut'], $r['fin'])) ?></p>
            <p class="prix"><?= prix($resa, $r, $forfaits) ?></p>
<?php if ($r['etat_machine'] === 'panne') { ?>
            <p class="tampon">En panne : l’équipe vous recontacte</p>
<?php } ?></div>
          <?= $r['debut'] > $maintenant ? bouton_confirme('compte.php', 'Annuler', 'Le créneau servira à quelqu’un d’autre.', 'Annuler cette réservation',
              ['action' => 'annuler', 'reservation' => $r['id']], $r['machine'] . ', ' . resa_jour($r['debut'])) : '<p class="ok">En ce moment</p>' ?>
        </li>
<?php } ?>
      </ul>
<?php }
if ($alertes !== []) { ?>
      <h3 class="intertitre">Créneaux surveillés</h3>
      <ul class="lignes">
<?php foreach ($alertes as $a) { ?>
        <li class="ligne"><p><?= e($a['machine']) ?>, <?= e(resa_jour($a['debut'])) ?> à <?= resa_heure($a['debut']) ?></p>
          <?= bouton('compte.php', 'Ne plus me prévenir', ['action' => 'oublier', 'machine' => $a['machine_id'], 'debut' => $a['debut']], 'lien') ?></li>
<?php } ?>
      </ul>
<?php } ?>
    </section>
    <section aria-labelledby="titre-seances">
      <h2 id="titre-seances">Vos formations et ateliers</h2>
<?php if ($seances === [] && $suivies === []) { ?>
      <p>Aucune inscription en cours. <a class="lien-fleche" href="seances.php">Voir les prochaines séances</a></p>
<?php }
if ($seances !== []) { ?>
      <ul class="lignes">
<?php foreach ($seances as $s) { ?>
        <li class="ligne"><div><h3><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a></h3>
          <p><?= e(resa_jour($s['debut'])) ?><?= $s['heure'] ? ' à ' . resa_heure($s['debut']) : '' ?><?= $s['statut'] === 'a-confirmer' ? ' · date à confirmer' : '' ?></p>
          <p><?= etat_seance($resa, $s, $formes) ?></p></div>
          <?= $s['statut'] === 'annule' || ($s['heure'] ? $s['debut'] : $s['fin']) <= $maintenant ? '' : rendre_place($s, $s['etat'], $s['titre']) ?></li>
<?php } ?>
      </ul>
<?php }
if ($suivies !== []) { ?>
      <h3 class="intertitre">Séances passées</h3>
      <ul class="lignes">
<?php foreach ($suivies as $s) {
        $etat = etat_seance($resa, $s, $formes); ?>
        <li class="ligne ligne--etat"><p><?= e($s['titre']) ?>, <?= e(resa_jour($s['debut'])) ?></p><?= $etat === '' ? '' : " <p>$etat</p>" ?></li>
<?php } ?>
      </ul>
<?php } ?>
    </section>
<?php if ($passees !== []) { ?>
    <section aria-labelledby="titre-passees">
      <h2 id="titre-passees">Vos passages</h2>
      <div class="tableau" tabindex="0" role="region" aria-label="Tableau de vos passages"><table>
        <thead><tr><th scope="col">Date</th><th scope="col">Machine</th><th scope="col">Durée</th><th scope="col">Prix</th><th scope="col">Règlement</th></tr></thead>
        <tbody>
<?php foreach ($passees as $r) {
        $absent = $r['presence'] === 0 && $r['reglement'] === 'a-regler';
        $rien = $r['reglement'] === 'a-regler' && $resa->reglements->compris($r); ?>
          <tr><td><?= resa_date($r['debut']) ?></td><th scope="row"><?= e($r['machine']) ?></th><td><?= resa_duree(resa_minutes($r['debut'], $r['fin'])) ?></td>
            <td><?= $r['annulee'] !== null || $absent || $r['reglement'] === 'forfait' ? '–' : prix($resa, $r) ?></td>
            <td><?= $r['annulee'] !== null ? 'Annulée' : ($absent ? 'Absent' : ($rien ? '–' : reglements::MODES[$r['reglement']])) ?></td></tr>
<?php } ?>
        </tbody>
      </table></div>
    </section>
<?php } ?>
    <section aria-labelledby="titre-donnees">
      <h2 id="titre-donnees">Vos coordonnées</h2>
      <form class="formulaire" method="post" action="compte.php">
        <?= jeton_champ() ?><input type="hidden" name="action" value="modifier">
        <?= champ('prenom', 'Prénom', mb_substr($saisie['prenom'], 0, 80), ['autocomplete' => 'given-name', 'maxlength' => membres::MAX_PRENOM, 'required' => true]) ?>
        <?= champ('nom', 'Nom', mb_substr($saisie['nom'], 0, 80), ['autocomplete' => 'family-name', 'maxlength' => membres::MAX_NOM, 'required' => true]) ?>
        <?= champ('telephone', 'Téléphone (facultatif)', mb_substr($saisie['telephone'], 0, 30), ['type' => 'tel', 'autocomplete' => 'tel', 'maxlength' => 30]) ?>
        <p class="aide">Adresse e-mail : <?= e($membre['email']) ?>. Pour en changer, demandez à l’équipe. Pour changer de mot de passe, vous recevez un lien par e-mail.</p>
        <button class="btn btn--secondaire">Enregistrer</button>
      </form>
      <div class="actions">
        <?= bouton('compte.php', 'Télécharger mes données', ['action' => 'exporter'], 'lien') ?>
        <?= bouton('oubli.php', 'Changer de mot de passe', ['email' => $membre['email']], 'lien') ?>
        <details class="confirme"><summary>Supprimer mon compte</summary>
          <p>Vos réservations et vos inscriptions à venir seront annulées ; votre historique et vos formations validées seront effacés.<?= $perdu ? ' Les heures restantes de votre forfait seront perdues.' : '' ?> Les montants déjà réglés restent comptés, sans votre nom. C’est définitif.</p>
          <form method="post" action="compte.php">
            <?= jeton_champ() ?><input type="hidden" name="action" value="supprimer">
            <?= champ('mot_de_passe', 'Votre mot de passe', '', ['type' => 'password', 'autocomplete' => 'current-password', 'maxlength' => 200, 'required' => true]) ?>
            <button class="btn btn--rouge">Supprimer définitivement</button>
          </form></details>
      </div>
    </section>
  </div>
</div>
<?php
membre_fin();
