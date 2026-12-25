<?php
// A new link to choose a password. The answer is the same when the address has no account.
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$email = session::post('email');
$erreur = '';
$envoye = false;
if (porte::envoi()) {
    try {
        $resa->membres->oublie($email, porte::ip(), session::appareil());
        $envoye = true;
    } catch (resa_exception $e) {
        $erreur = $e->getMessage();
    }
}
membre_debut($envoye ? 'Regardez vos e-mails' : 'Mot de passe oublié', 'connexion.php');
if ($envoye) { ?>
<p class="chapo">Si <strong><?= e($email) ?></strong> a un compte, un lien vient de partir. Il reste valable 7 jours.</p>
<p>Rien reçu ? Regardez dans les indésirables, ou <a href="inscription.php">créez un compte</a>.</p>
<?= courrier_local($resa, trim($email)) ?>
<?php } else {
    echo $erreur === '' ? '' : note($erreur, true); ?>
<form class="formulaire" method="post" action="oubli.php">
  <?= jeton_champ() ?>
  <?= champ('email', 'Adresse e-mail', mb_substr($email, 0, 160), ['type' => 'email', 'autocomplete' => 'email', 'maxlength' => 160, 'required' => true]) ?>
  <button class="btn">Recevoir un nouveau lien</button>
</form>
<?php }
membre_fin();
