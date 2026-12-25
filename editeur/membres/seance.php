<?php
// One session: register, join the waiting list when it is full, or give the place back.
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$membre = porte::membre();
$seance = $resa->seances->une(porte::param('id')) ?? porte::erreur(404, 'Cette séance n’est pas, ou plus, à la réservation.');
$ici = 'seance.php?id=' . $seance['id'];

if (porte::envoi()) {
    $membre = porte::exiger();
    try {
        if (session::post('action') === 'annuler') {
            $resa->seances->desinscrire($membre['id'], $seance['id']);
            dire('Votre place est rendue. Merci d’avoir prévenu.');
        } else {
            $resa->membres->freiner($membre['id']);
            dire($resa->seances->inscrire($membre['id'], $seance['id'], session::post('action') === 'attendre') === 'inscrit'
                ? 'Vous êtes inscrit. La confirmation part par e-mail.'
                : 'Vous êtes sur la liste d’attente. Si une place se libère, vous êtes inscrit d’office et prévenu par e-mail.');
        }
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
    }
    porte::aller($ici);
}

$mienne = $membre === null ? null : $resa->seances->inscription($seance['id'], $membre['id']);
$refus = $membre === null ? null : $resa->seances->refus($membre, $seance);
// A place is given back until the session starts, whatever keeps from registering (seances::desinscrire()).
$commencee = ($seance['heure'] ? $seance['debut'] : $seance['fin']) <= $resa->base->maintenant();
$formations = $resa->seances->formations($seance);
// A session taken out of the agenda writes to nobody: this page and the account are where its people learn it. After the
// session it means nothing any more, since the site only publishes the recent ones.
$retiree = $seance['retiree'] && $seance['fin'] > $resa->base->maintenant();
$arret = ['annule' => 'Séance annulée', 'reporte' => 'Séance reportée'][$seance['statut']] ?? ($retiree ? 'Retirée de l’agenda' : null);
$tampon = $arret ?? ($seance['statut'] === 'a-confirmer' ? 'Date à confirmer' : null);
$ouverte = seances::ouverte($seance);
// Why nobody can register, whoever they are: then no button leads to an account nor to a membership.
$fermee = match (true) {
    !$ouverte => 'Cette séance n’est plus ouverte aux inscriptions.',
    $commencee => 'Cette séance est passée.',
    default => null,
};
$inscrire = '<p>' . ($seance['restantes'] === null ? 'Il reste des places.' : ($seance['restantes'] === 1 ? 'Il reste une place.' : "Il reste $seance[restantes] places.")) . '</p>'
    . bouton($ici, 'M’inscrire', ['action' => 'inscrire']);
membre_debut($seance['titre'], 'seances.php', '', 'Formations et ateliers');
?>
<div class="fiche">
  <dl class="plaque">
    <div><dt>Quand</dt><dd><?= $tampon === null ? '' : '<span class="tampon">' . $tampon . '</span> ' ?><?= quand_seance($seance) ?></dd></div>
<?php if ($ouverte) { ?>
    <div><dt>Places</dt><dd><?= match (true) {
        $seance['pleine'] => '<span class="tampon">Complet</span>',
        $seance['places'] === null => 'Places disponibles',
        default => ($seance['restantes'] === 1 ? '1 place libre' : $seance['restantes'] . ' places libres') . ' sur ' . $seance['places'],
    } ?><?= $seance['attente'] ? '<small>' . $seance['attente'] . ' en liste d’attente</small>' : '' ?></dd></div>
<?php } ?>
    <div><dt>Pour qui</dt><dd><?= $seance['membres'] ? 'Les adhérents à jour' : 'Tout le monde' ?></dd></div>
<?php if ($formations !== []) { ?>
    <div><dt>Elle ouvre</dt><dd><?= e(implode(', ', array_column($formations, 'nom'))) ?><small>une fois la formation validée par un référent</small></dd></div>
<?php } ?>
    <div><dt>Détail</dt><dd><?= $seance['retiree'] ? '<a href="/agenda/">L’agenda du site</a>' : '<a href="/agenda/' . e($seance['id']) . '/">Programme et conditions</a>' ?></dd></div>
  </dl>
  <div class="choix">
    <section aria-labelledby="titre-place">
      <h2 id="titre-place">Votre place</h2>
<?php if ($mienne !== null && $seance['statut'] === 'annule') { ?>
      <p class="note">Cette séance est annulée : vous n’avez rien à faire.</p>
<?php } elseif ($mienne !== null) { ?>
      <p class="note<?= $arret === null ? ' note--ok' : '' ?>"><?= $mienne['etat'] === 'inscrit' ? 'Vous êtes inscrit à cette séance.'
        : 'Vous êtes sur la liste d’attente, en position ' . $resa->seances->rang($seance['id'], $membre['id']) . '.' ?></p>
<?php if ($retiree) { ?>
      <p>Cette séance n’est plus à l’agenda du site : <a href="/contact/">écrivez au FabLab</a> pour savoir si elle a lieu.</p>
<?php } ?>
      <?= $mienne['etat'] === 'attente' && $refus === null && !$seance['pleine'] ? $inscrire : '' ?>
      <?= $commencee ? '' : rendre_place($seance, $mienne['etat']) ?>
<?php } elseif (($refus ?? $fermee) !== null) { ?>
      <p class="note"><?= e($refus ?? $fermee) ?></p>
<?php if ($fermee === null && !$membre['suspendu'] && $seance['membres'] && !membres::aJour($membre, $seance['debut'])) { ?>
      <p><a class="btn" href="<?= LIEN_ADHESION ?>">Adhérer</a></p>
<?php }
} elseif ($membre === null) { ?>
      <p><?= $seance['pleine'] ? 'La séance est complète. Connectez-vous pour rejoindre la liste d’attente.' : 'L’inscription se fait avec votre compte de réservation.' ?></p>
      <p class="actions"><a class="btn" href="connexion.php?retour=<?= e(rawurlencode($ici)) ?>">Se connecter</a>
        <a class="btn btn--secondaire" href="inscription.php?retour=<?= e(rawurlencode($ici)) ?>">Créer un compte</a></p>
<?php } elseif ($seance['pleine']) { ?>
      <p>La séance est complète : plus aucune inscription n’est possible. Sur la liste d’attente, vous êtes inscrit d’office dès qu’une place se libère, dans l’ordre d’arrivée.</p>
      <?= bouton($ici, 'Rejoindre la liste d’attente', ['action' => 'attendre']) ?>
<?php } else { ?>
      <?= $inscrire ?>
<?php } ?>
    </section>
  </div>
</div>
<?php
membre_fin();
