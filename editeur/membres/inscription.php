<?php
// New account: a name and an address; the password is chosen from the link sent to that address, which then leads back to
// the session or the time chosen before (« retour »).
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$retour = porte::retour(porte::param('retour'), '');
if (porte::membre() !== null) {
    porte::aller($retour ?: 'compte.php');
}
$suite = $retour === '' ? '' : '?retour=' . rawurlencode($retour);
$f = array_map(session::post(...), ['prenom' => 'prenom', 'nom' => 'nom', 'email' => 'email', 'telephone' => 'telephone']);
$erreur = '';
$envoye = false;
if (porte::envoi()) {
    try {
        $resa->membres->demander($f['prenom'], $f['nom'], $f['email'], $f['telephone'], porte::ip(), $retour);
        $envoye = true;
    } catch (resa_exception $e) {
        $erreur = $e->getMessage();
    }
}
membre_debut($envoye ? 'Regardez vos e-mails' : 'Créer un compte', 'inscription.php');
if ($envoye) { ?>
<p class="chapo">Un lien vient de partir vers <strong><?= e($f['email']) ?></strong>. Il sert à choisir votre mot de passe et reste valable 7 jours.</p>
<p>Rien reçu ? Regardez dans les indésirables, puis <a href="oubli.php">demandez un nouveau lien</a>.</p>
<?= courrier_local($resa, trim($f['email'])) ?>
<?php } else {
    echo $erreur === '' ? '' : note($erreur, true); ?>
<form class="formulaire" method="post" action="inscription.php<?= e($suite) ?>">
  <?= jeton_champ() ?>
  <?= champ('prenom', 'Prénom', mb_substr($f['prenom'], 0, 80), ['autocomplete' => 'given-name', 'maxlength' => membres::MAX_PRENOM, 'required' => true]) ?>
  <?= champ('nom', 'Nom', mb_substr($f['nom'], 0, 80), ['autocomplete' => 'family-name', 'maxlength' => membres::MAX_NOM, 'required' => true]) ?>
  <?= champ('email', 'Adresse e-mail', mb_substr($f['email'], 0, 160), ['type' => 'email', 'autocomplete' => 'email', 'maxlength' => 160, 'required' => true],
      'Celle de votre adhésion, si vous êtes déjà adhérent : nous la retrouvons ainsi.') ?>
  <?= champ('telephone', 'Téléphone (facultatif)', mb_substr($f['telephone'], 0, 30), ['type' => 'tel', 'autocomplete' => 'tel', 'maxlength' => 30],
      'Pour vous joindre si une machine tombe en panne le jour même.') ?>
  <button class="btn">Recevoir mon lien</button>
  <p class="aide">Ces informations servent à gérer vos réservations. <a href="/confidentialite/">Vos données et vos droits</a>.</p>
</form>
<p class="suite">Déjà un compte ? <a href="connexion.php<?= e($suite) ?>">Se connecter</a></p>
<?php }
membre_fin();
