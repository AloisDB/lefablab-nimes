<?php
// Page of the link sent by e-mail: the member chooses the password, is logged in, and goes on with what they had chosen.
require_once __DIR__ . '/../lib/resa/porte.php';

$resa = porte::ouvrir();
$jeton = porte::param('jeton');
$retour = porte::retour(porte::param('retour'), '');
$erreur = '';
// A link that has served is only said so, below: a double click sends the form twice, and the first one did the work.
if ($resa->membres->duLien($jeton) !== null && porte::envoi()) {
    try {
        porte::connecter($resa->membres->choisirMotDePasse($jeton, session::post('mot_de_passe'), session::post('confirmation')));
        dire('Votre mot de passe est enregistré : vous êtes connecté.');
        porte::aller($retour ?: './');
    } catch (resa_exception $e) {
        $erreur = $e->getMessage();
    }
}
$membre = $resa->membres->duLien($jeton);
membre_debut('Choisir votre mot de passe', 'connexion.php');
echo $erreur === '' ? '' : note($erreur, true);
if ($membre === null) { ?>
<p class="chapo">Ce lien n’est plus valable : il a déjà servi, ou il a plus de 7 jours. Si vous venez de choisir votre mot de passe, connectez-vous.</p>
<p class="actions"><a class="btn" href="connexion.php<?= $retour === '' ? '' : '?retour=' . e(rawurlencode($retour)) ?>">Se connecter</a>
  <a class="btn btn--secondaire" href="oubli.php">Recevoir un nouveau lien</a></p>
<?php } else { ?>
<form class="formulaire" method="post" action="motdepasse.php?jeton=<?= e(rawurlencode($jeton) . ($retour === '' ? '' : '&retour=' . rawurlencode($retour))) ?>">
  <?= jeton_champ() ?>
  <p>Bonjour <?= e($membre['prenom']) ?>. Une phrase facile à retenir vaut mieux qu’un mot compliqué.</p>
  <input type="hidden" name="email" value="<?= e($membre['email']) ?>" autocomplete="username">
  <?= champ('mot_de_passe', 'Mot de passe', '', ['type' => 'password', 'autocomplete' => 'new-password', 'minlength' => comptes::MIN_MOT_DE_PASSE, 'maxlength' => 200, 'required' => true],
      comptes::MIN_MOT_DE_PASSE . ' caractères au moins.') ?>
  <?= champ('confirmation', 'Le même mot de passe, une seconde fois', '', ['type' => 'password', 'autocomplete' => 'new-password', 'maxlength' => 200, 'required' => true]) ?>
  <button class="btn">Enregistrer</button>
</form>
<?php }
membre_fin();
