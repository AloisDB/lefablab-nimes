<?php
// Login page of the online editor. Same message for an unknown name and a wrong password; within a quarter of an
// hour, five failures per name (per device on a device the account already used) or thirty per address block the
// next attempts (lib/comptes.php).
require_once __DIR__ . '/../lib/vue.php';

session::demarrer();
$retour = session::retour($_GET['retour'] ?? null);
if (session::compte() !== null) {
    header('Location: ' . $retour, true, 303);
    exit;
}
// A form sent after the session closed (session::exiger()).
$message = isset($_GET['expiree'])
    ? "Votre session s’est fermée : ce que vous veniez d’envoyer n’a pas été enregistré. Connectez-vous, puis recommencez." : '';
$id = session::post('id');
if (session::envoi($message)) {
    try {
        session::connecter((new comptes(DATA_DIR))->connexion($id, session::post('mot_de_passe'), session::ip(), session::appareil()));
        header('Location: ' . $retour, true, 303);
        exit;
    } catch (comptes_exception $e) {
        $message = $e->getMessage();
    }
}

page_debut('Connexion');
if (isset($_GET['sortie'])) { ?>
<p class="info" role="status">Vous êtes déconnecté.</p>
<?php }
if ($message !== '') { ?>
<p class="alerte" role="alert" tabindex="-1" autofocus><?= e($message) ?></p>
<?php } ?>
<form class="formulaire" method="post" action="connexion.php<?= $retour === './' ? '' : '?retour=' . e(rawurlencode($retour)) ?>">
  <input type="hidden" name="jeton" value="<?= e(session::jeton()) ?>">
  <label for="id">Identifiant</label>
  <input id="id" name="id" value="<?= e(mb_substr($id, 0, 40)) ?>" autocomplete="username" autocapitalize="none"
    spellcheck="false" maxlength="40" required>
  <label for="mot_de_passe">Mot de passe</label>
  <input id="mot_de_passe" name="mot_de_passe" type="password" autocomplete="current-password" maxlength="200" required>
  <button type="submit" class="bouton">Se connecter</button>
</form>
<p class="aide">Pas encore de compte, ou mot de passe oublié ? Demandez un lien à un administrateur de l’éditeur.</p>
<?php
page_fin();
