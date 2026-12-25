<?php
// Login of the members. Same answer for an unknown address and a wrong password (membres::connexion()).
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$retour = porte::retour(porte::param('retour'));
if (porte::membre() !== null) {
    porte::aller($retour);
}
$erreur = '';
$email = session::post('email');
if (porte::envoi()) {
    try {
        porte::connecter($resa->membres->connexion($email, session::post('mot_de_passe'), porte::ip(), session::appareil()));
        porte::aller($retour);
    } catch (resa_exception $e) {
        $erreur = $e->getMessage();
    }
}
if ($erreur === '' && porte::param('expiree') !== '') {
    $erreur = 'Votre session a expiré : reconnectez-vous, puis recommencez.';
}
membre_debut('Se connecter', 'connexion.php');
echo $erreur === '' ? '' : note($erreur, true); ?>
<form class="formulaire" method="post" action="connexion.php?retour=<?= e(rawurlencode($retour)) ?>">
  <?= jeton_champ() ?>
  <?= champ('email', 'Adresse e-mail', mb_substr($email, 0, 160), ['type' => 'email', 'autocomplete' => 'username', 'required' => true]) ?>
  <?= champ('mot_de_passe', 'Mot de passe', '', ['type' => 'password', 'autocomplete' => 'current-password', 'maxlength' => 200, 'required' => true]) ?>
  <button class="btn">Se connecter</button>
</form>
<p class="suite"><a href="oubli.php">Mot de passe oublié</a> · <a href="inscription.php<?= $retour === 'compte.php' ? '' : '?retour=' . e(rawurlencode($retour)) ?>">Créer un compte</a></p>
<?php
membre_fin();
