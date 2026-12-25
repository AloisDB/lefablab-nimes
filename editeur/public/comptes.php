<?php
// Accounts of the editor, for administrators: invite a member (a one-time link, shown once), send a new link
// (forgotten password), change a role, remove an account. The last administrator can be neither removed nor demoted.
require_once __DIR__ . '/../lib/vue.php';

session::demarrer();
$moi = session::exiger('admin');
$comptes = new comptes(DATA_DIR);
$message = '';
$erreur = '';
$lien = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    session::verifierPost();
    $id = session::post('id');
    try {
        switch (session::post('action')) {
            case 'inviter':
                $id = comptes::identifiant($id);
                $lien = [$id, $comptes->inviter($id, session::post('nom'), session::post('role'))];
                $message = "Compte « $id » créé.";
                break;
            case 'lien':
                $lien = [$id, $comptes->nouveauLien($id)];
                $message = "Nouveau lien pour « $id ». Son mot de passe actuel reste valable jusqu’à ce que le lien serve.";
                break;
            case 'role':
                $comptes->changerRole($id, session::post('role'));
                $message = "Rôle de « $id » changé.";
                break;
            case 'retirer':
                $comptes->retirer($id);
                $message = "Compte « $id » retiré : son accès à l’éditeur est coupé.";
                break;
            default:
                throw new comptes_exception('Action inconnue.');
        }
    } catch (comptes_exception $e) {
        $erreur = $e->getMessage();
    }
    $moi = $comptes->trouver($moi['id']);
    if ($moi === null || $moi['role'] !== 'admin') {
        header('Location: ./', true, 303);  // removed or demoted oneself
        exit;
    }
    // Shown once by the GET that follows: reloading the page never sends the form again, which would make a new
    // link and cancel the one already handed over.
    $_SESSION['comptes'] = [$message, $erreur, $lien];
    header('Location: comptes.php', true, 303);
    exit;
}
[$message, $erreur, $lien] = $_SESSION['comptes'] ?? ['', '', null];
unset($_SESSION['comptes']);
$jeton = e(session::jeton());

page_debut('Comptes de l’éditeur', $moi);
if ($erreur !== '') { ?>
<p class="alerte" role="alert" tabindex="-1" autofocus><?= e($erreur) ?></p>
<?php }
if ($message !== '') { ?>
<div class="info" role="status">
  <p><?= e($message) ?></p>
<?php if ($lien !== null) { ?>
  <p>Transmettez ce lien à la personne (par e-mail ou par message). Il sert une seule fois, pendant 7 jours, et ne sera
    plus affiché ici : s’il se perd, envoyez un nouveau lien.</p>
  <p class="lien"><?= e(EDITEUR_URL . 'invitation.php?jeton=' . $lien[1]) ?></p>
<?php } ?>
</div>
<?php } ?>

<section aria-labelledby="liste-titre">
  <h2 id="liste-titre">Comptes</h2>
  <div class="tableau">
  <table>
    <thead><tr><th scope="col">Nom</th><th scope="col">Identifiant</th><th scope="col">Rôle</th><th scope="col">État</th><th scope="col">Actions</th></tr></thead>
    <tbody>
<?php foreach ($comptes->liste() as $c) {
    $id = e($c['id']);
    $nom = e($c['nom']); ?>
      <tr>
        <th scope="row"><?= $nom ?></th>
        <td><code><?= $id ?></code></td>
        <td><?= e(comptes::ROLES[$c['role']] ?? $c['role']) ?></td>
        <td><?= e($comptes->etat($c)) ?></td>
        <td class="actions">
          <form method="post" action="comptes.php">
            <input type="hidden" name="jeton" value="<?= $jeton ?>"><input type="hidden" name="id" value="<?= $id ?>">
            <button type="submit" name="action" value="lien" class="discret">Nouveau lien<span class="invisible"> pour <?= $nom ?></span></button>
          </form>
          <form method="post" action="comptes.php">
            <input type="hidden" name="jeton" value="<?= $jeton ?>"><input type="hidden" name="id" value="<?= $id ?>">
            <label class="invisible" for="role-<?= $id ?>">Rôle de <?= $nom ?></label>
            <select id="role-<?= $id ?>" name="role">
<?php foreach (comptes::ROLES as $valeur => $libelle) { ?>
              <option value="<?= $valeur ?>"<?= $valeur === $c['role'] ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php } ?>
            </select>
            <button type="submit" name="action" value="role" class="discret">Changer<span class="invisible"> le rôle de <?= $nom ?></span></button>
          </form>
          <details>
            <summary>Retirer<span class="invisible"> le compte de <?= $nom ?></span>…</summary>
            <form method="post" action="comptes.php">
              <input type="hidden" name="jeton" value="<?= $jeton ?>"><input type="hidden" name="id" value="<?= $id ?>">
              <button type="submit" name="action" value="retirer" class="danger">Retirer l’accès de <?= $nom ?></button>
            </form>
          </details>
        </td>
      </tr>
<?php } ?>
    </tbody>
  </table>
  </div>
</section>

<section aria-labelledby="inviter-titre">
  <h2 id="inviter-titre">Inviter un membre</h2>
  <p>Le compte est créé avec un lien d’invitation ; la personne choisit elle-même son mot de passe.</p>
  <ul>
    <li><strong>Éditeur du site</strong> : les pages, les fiches et les réglages du site.</li>
    <li><strong>Réservations</strong> : le planning, les membres, les formations validées, les règlements et les machines.</li>
    <li><strong>Site et réservations</strong> : les deux.</li>
    <li><strong>Administrateur</strong> : les deux, et les comptes de l’équipe.</li>
  </ul>
  <form class="formulaire" method="post" action="comptes.php">
    <input type="hidden" name="jeton" value="<?= $jeton ?>">
    <label for="nom">Prénom et nom</label>
    <input id="nom" name="nom" maxlength="80" required>
    <label for="nouvel-id">Identifiant de connexion</label>
    <p class="aide" id="aide-id">Lettres minuscules sans accent, chiffres, points et tirets, par exemple marie.dupont.</p>
    <input id="nouvel-id" name="id" maxlength="40" pattern="[a-z0-9][a-z0-9._\-]{0,39}" autocapitalize="none"
      spellcheck="false" aria-describedby="aide-id" required>
    <label for="nouveau-role">Rôle</label>
    <select id="nouveau-role" name="role">
<?php foreach (array_reverse(comptes::ROLES) as $valeur => $libelle) { ?>
      <option value="<?= $valeur ?>"<?= $valeur === 'accueil' ? ' selected' : '' ?>><?= e($libelle) ?></option>
<?php } ?>
    </select>
    <button type="submit" name="action" value="inviter" class="bouton">Créer le compte et le lien</button>
  </form>
</section>
<?php
page_fin();
