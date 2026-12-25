<?php
// « Membres »: find somebody, add somebody, and bring the memberships over from HelloAsso.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

const IMPORT_MAX = 2 * 1024 * 1024;

[$resa, $compte] = equipe_ouvrir();
if (equipe_envoi()) {
    try {
        if (session::post('action') === 'inviter') {
            $id = $resa->membres->inviter(session::post('prenom'), session::post('nom'), session::post('email'), session::post('telephone'));
            dire('Compte créé. La personne reçoit par e-mail un lien pour choisir son mot de passe.');
            equipe_aller("membre.php?id=$id&lien=1");
        }
        $fichier = $_FILES['fichier'] ?? [];
        if (($fichier['error'] ?? null) !== UPLOAD_ERR_OK || $fichier['size'] > IMPORT_MAX) {
            throw new resa_exception('Fichier non reçu : choisissez l’export CSV de HelloAsso, 2 Mo au plus.');
        }
        $b = $resa->membres->importerAdhesions((string) file_get_contents($fichier['tmp_name']));
        dire("Import terminé. Lignes lues : $b[lignes]. Adhésions notées sur un compte : $b[membres]. Gardées en attendant un compte à ce nom : "
            . "$b[attente]. Laissées de côté (remboursées, annulées, illisibles ou datées dans le futur) : $b[ignorees].");
        $_SESSION['autres'] = $b['autres'];  // until the next import: the team comes back to them after each sheet
        equipe_aller('membres.php?import=1');
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
    }
    // A refused person: the page comes back with what was typed.
    if (session::post('action') !== 'inviter') {
        equipe_aller('membres.php');
    }
}

$q = resa_ligne((string) filter_input(INPUT_GET, 'q'), 120);
$filtres = ['' => 'Tous', 'ajour' => 'Adhésion à jour', 'expiree' => 'Adhésion pas à jour'];
$filtre = (string) filter_input(INPUT_GET, 'adhesion');
$filtre = isset($filtres[$filtre]) ? $filtre : '';
$membres = $resa->membres->liste($q, $filtre);

if (filter_input(INPUT_GET, 'export') !== null) {
    equipe_csv('membres-' . $resa->base->aujourdhui() . '.csv', ['Nom', 'Prénom', 'E-mail', 'Téléphone', 'Fin d’adhésion', 'Formations', 'Structure', 'Machines gratuites', 'Suspendu'],
        array_map(static fn(array $m): array => [$m['nom'], $m['prenom'], $m['email'], $m['telephone'], resa_date($m['adhesion_fin']), $m['formations'],
            $m['structure'], $m['gratuit'] ? 'oui' : '', $m['suspendu'] ? 'oui' : ''], $membres));
}

equipe_debut('Membres', 'membres.php');
// A sheet that took the name of the file leaves the list: its membership is noted.
$autres = filter_input(INPUT_GET, 'import') === null ? [] : array_filter($_SESSION['autres'] ?? [], static fn(array $a): bool =>
    ($m = $resa->membres->trouver($a['id'])) !== null && "$m[prenom] $m[nom]" === $a['compte']);
if ($autres !== []) { ?>
<section class="bloc a-verifier" aria-labelledby="titre-autres">
  <h2 id="titre-autres">Le nom n’est pas celui du compte</h2>
  <p>L’adresse e-mail de <?= count($autres) > 1 ? 'ces adhésions a déjà un compte, mais à un autre nom : elles ne sont pas encore notées' : 'cette adhésion a déjà un compte, mais à un autre nom : elle n’est pas encore notée' ?>.</p>
  <ul class="lignes">
<?php foreach ($autres as $a) { ?>
    <li class="ligne"><div><h3><?= e($a['fichier']) ?></h3><p>Adhésion jusqu’au <?= resa_date($a['fin']) ?></p></div>
      <p><a class="lien-fleche" href="membre.php?id=<?= $a['id'] ?>#fiche">Compte de <?= e($a['compte']) ?></a></p></li>
<?php } ?>
  </ul>
  <p><strong>C’est la même personne ?</strong> Écrivez sur sa fiche le nom du fichier : l’adhésion s’y note toute seule. Ou notez-y la date vous-même.</p>
  <p><strong>Ce sont deux personnes ?</strong> <a href="#ajouter">Ajoutez l’autre</a> avec sa propre adresse, puis notez la date sur sa fiche.</p>
</section>
<?php } ?>
<form class="filtre" action="membres.php" role="search">
  <div class="champ"><label for="q">Chercher</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, e-mail, structure ou formation"></div>
  <div class="champ"><label for="adhesion">Adhésion</label>
    <select id="adhesion" name="adhesion"><?= options($filtres, $filtre) ?></select></div>
  <button class="btn">Chercher</button>
</form>
<div class="actions">
  <p role="status"><strong><?= count($membres) ?></strong> <?= count($membres) > 1 ? 'membres' : 'membre' ?></p>
<?php if ($q . $filtre !== '') { ?>
  <a href="membres.php">Voir tout le monde</a>
<?php }
if ($membres !== []) { ?>
  <a href="membres.php?<?= e(http_build_query(['q' => $q, 'adhesion' => $filtre])) ?>&amp;export">Télécharger cette liste (CSV)</a>
<?php } ?>
  <a href="#ajouter">Ajouter un membre</a>
  <a href="#importer">Importer les adhésions</a>
</div>
<?php if ($membres !== []) { ?>
<div class="tableau" tabindex="0" role="region" aria-label="Liste des membres"><table class="feuille">
  <thead><tr><th scope="col">Nom</th><th scope="col">Adhésion jusqu’au</th><th scope="col">Formations validées</th><th scope="col">Structure</th></tr></thead>
  <tbody>
<?php foreach ($membres as $m) { ?>
    <tr><th scope="row"><a href="membre.php?id=<?= $m['id'] ?>"><?= e("$m[nom] $m[prenom]") ?></a><?= $m['suspendu'] ? ' <span class="tampon">Suspendu</span>' : '' ?></th>
      <td><?= membres::aJour($m, $resa->base->aujourdhui()) ? resa_date($m['adhesion_fin'])
          : '<span class="tampon">' . ($m['adhesion_fin'] === null ? 'Aucune' : 'Finie le ' . resa_date($m['adhesion_fin'])) . '</span>' ?></td>
      <td><?= $m['formations'] === null ? '–' : e($m['formations']) ?></td><td><?= $m['structure'] === null ? '–' : e($m['structure']) ?></td></tr>
<?php } ?>
  </tbody>
</table></div>
<?php } ?>
<div class="cote-a-cote">
<section class="bloc" id="ajouter" aria-labelledby="titre-ajouter">
  <h2 id="titre-ajouter">Ajouter un membre</h2>
  <p>La personne reçoit un lien pour choisir elle-même son mot de passe. Vous notez ensuite son adhésion et ses formations sur sa fiche.</p>
  <form class="formulaire" method="post" action="membres.php">
    <?= jeton_champ() ?><input type="hidden" name="action" value="inviter">
    <?= champ('prenom', 'Prénom', session::post('prenom'), ['maxlength' => membres::MAX_PRENOM, 'autocomplete' => 'off', 'required' => true]) ?>
    <?= champ('nom', 'Nom', session::post('nom'), ['maxlength' => membres::MAX_NOM, 'autocomplete' => 'off', 'required' => true]) ?>
    <?= champ('email', 'Adresse e-mail', session::post('email'), ['type' => 'email', 'maxlength' => 160, 'autocomplete' => 'off', 'required' => true]) ?>
    <?= champ('telephone', 'Téléphone (facultatif)', session::post('telephone'), ['type' => 'tel', 'maxlength' => 30, 'autocomplete' => 'off']) ?>
    <button class="btn">Créer le compte</button>
  </form>
</section>
<section class="bloc" id="importer" aria-labelledby="titre-importer">
  <h2 id="titre-importer">Importer les adhésions de HelloAsso</h2>
  <ol class="puces">
    <li>Dans HelloAsso, ouvrez la campagne d’adhésion et exportez la liste de ses adhérents au format CSV (pas Excel).</li>
    <li>Ne modifiez pas le fichier. Il doit contenir l’e-mail, le prénom, le nom et la date.</li>
    <li>Choisissez-le ici. Chaque adhésion vaut un an à partir de sa date.</li>
  </ol>
  <p>Vous pouvez importer le même fichier plusieurs fois : une adhésion n’est jamais raccourcie.</p>
  <form class="formulaire" method="post" action="membres.php" enctype="multipart/form-data">
    <?= jeton_champ() ?><input type="hidden" name="action" value="importer">
    <?= champ('fichier', 'Fichier CSV, 2 Mo au plus', '', ['type' => 'file', 'accept' => '.csv,text/csv', 'required' => true]) ?>
    <button class="btn">Importer</button>
  </form>
</section>
</div>
<?php
equipe_fin();
