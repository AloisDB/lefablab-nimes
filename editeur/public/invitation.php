<?php
// Invitation link (invitation.php?jeton=…): the member chooses a password, then is logged in. The link works once,
// for 7 days; the accounts file only keeps its sha256.
require_once __DIR__ . '/../lib/vue.php';

session::demarrer();
$comptes = new comptes(DATA_DIR);
$jeton = session::post('invitation') ?: (is_string($_GET['jeton'] ?? null) ? $_GET['jeton'] : '');
$message = '';
if (session::envoi($message)) {
    try {
        session::connecter($comptes->accepter($jeton, session::post('mot_de_passe'), session::post('confirmation')));
        header('Location: ./', true, 303);
        exit;
    } catch (comptes_exception $e) {
        $message = $e->getMessage();
    }
}
try {
    $compte = $comptes->invite($jeton);
} catch (comptes_exception $e) {
    session::erreur(500, $e->getMessage());
}

page_debut('Choisir votre mot de passe');
if ($compte === null) { ?>
<p class="alerte" role="alert">Ce lien d’invitation n’est plus valable : il a déjà servi, ou il a plus de 7 jours.
  Demandez un nouveau lien à un administrateur de l’éditeur.</p>
<p><a href="connexion.php">Page de connexion</a></p>
<?php
    page_fin();
    exit;
}
if ($message !== '') { ?>
<p class="alerte" role="alert" tabindex="-1" autofocus><?= e($message) ?></p>
<?php } ?>
<p class="chapo">Bienvenue, <?= e($compte['nom']) ?>. Choisissez le mot de passe de votre compte.</p>
<form class="formulaire" method="post" action="invitation.php">
  <input type="hidden" name="jeton" value="<?= e(session::jeton()) ?>">
  <input type="hidden" name="invitation" value="<?= e($jeton) ?>">
  <label for="id">Votre identifiant</label>
  <input id="id" name="id" value="<?= e($compte['id']) ?>" autocomplete="username" readonly>
  <label for="mot_de_passe">Mot de passe</label>
  <p class="aide" id="regle"><?= comptes::MIN_MOT_DE_PASSE ?> caractères au moins. Une phrase de quelques mots est facile
    à retenir et difficile à deviner.</p>
  <input id="mot_de_passe" name="mot_de_passe" type="password" autocomplete="new-password"
    minlength="<?= comptes::MIN_MOT_DE_PASSE ?>" maxlength="200" aria-describedby="regle" required>
  <label for="confirmation">Le même mot de passe, une seconde fois</label>
  <input id="confirmation" name="confirmation" type="password" autocomplete="new-password"
    minlength="<?= comptes::MIN_MOT_DE_PASSE ?>" maxlength="200" required>
  <button type="submit" class="bouton">Enregistrer mon mot de passe</button>
</form>
<?php
page_fin();
