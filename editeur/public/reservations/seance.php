<?php
// One session: who is registered, who waits, and after it who came and whose training is validated. The first table is
// also the sheet to print.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$seance = $resa->seances->une((string) filter_input(INPUT_GET, 'id'));
if ($seance === null) {
    dire('Cette séance n’est pas, ou plus, dans les réservations.', true);
    equipe_aller('seances.php');
}
$id = $seance['id'];
$ici = 'seance.php?id=' . $id;

if (equipe_envoi()) {
    $membre = (int) session::post('membre');
    // The rules speak to the member: quoted as they are, as on the planning.
    $citer = static function (string $quoi, \Closure $faire): string {
        try {
            return $faire();
        } catch (resa_exception $e) {
            throw new resa_exception("$quoi : « " . $e->getMessage() . ' »');
        }
    };
    equipe_faire(static function () use ($resa, $compte, $id, $membre, $citer): string {
        switch (session::post('action')) {
            case 'inscrire':
                return $citer('Inscription refusée', static fn(): string => $resa->seances->inscrire($membre, $id, session::post('attendre') === '1')) === 'inscrit'
                    ? 'Le membre est inscrit. La confirmation part par e-mail.'
                    : 'Le membre est sur la liste d’attente. Il est prévenu par e-mail.';
            case 'retirer':
                return $citer('Retrait refusé', static function () use ($resa, $membre, $id): string {
                    $resa->seances->desinscrire($membre, $id, true);
                    return 'Le membre est retiré de la séance et prévenu par e-mail.';
                });
            case 'emarger':
                $coches = static fn(string $nom): array => array_map(intval(...), array_filter((array) ($_POST[$nom] ?? []), is_string(...)));
                // Whoever has their training validated was there, even with the first box forgotten.
                $resa->seances->emarger($id, [...$coches('presents'), ...$coches('valides')], $coches('valides'), $compte['nom']);
                return 'Présences enregistrées. Les formations validées ouvrent la réservation de leurs machines.';
        }
        throw new resa_exception('Action inconnue.');
    });
    equipe_aller($ici);
}

$inscrits = $resa->seances->inscrits($id, 'inscrit');
$attente = $resa->seances->inscrits($id, 'attente');
$formations = $resa->seances->formations($seance);
/** Those who already have every training of this session: member => day of the last one. */
$valides = [];
foreach ($formations === [] ? [] : [...$inscrits, ...$attente] as $i) {
    $dates = array_intersect_key(array_column($resa->membres->habilitations($i['membre_id']), 'date', 'id'), array_column($formations, 'nom', 'id'));
    if (count($dates) === count($formations)) {
        $valides[$i['membre_id']] = max($dates);
    }
}

if (filter_input(INPUT_GET, 'export') !== null) {
    equipe_csv("inscrits-$id.csv", ['Nom', 'Prénom', 'E-mail', 'Téléphone', 'Inscription', 'Présence', 'Formation validée le'],
        array_map(static fn(array $i): array => [$i['nom'], $i['prenom'], $i['email'], $i['telephone'], $i['etat'] === 'inscrit' ? 'Inscrit' : 'Liste d’attente',
            $i['presence'] === null ? '' : ($i['presence'] ? 'Présent' : 'Absent'), resa_date($valides[$i['membre_id']] ?? null)], [...$inscrits, ...$attente]));
}

$maintenant = $resa->base->maintenant();
$venir = $seance['fin'] > $maintenant;
$tenue = in_array($seance['statut'], ['confirme', 'a-confirmer'], true);
$emarge = $tenue && substr($seance['debut'], 0, 10) <= $resa->base->aujourdhui();
$nomDe = static fn(array $i): string => "$i[prenom] $i[nom]";
$retirer = static fn(array $i, string $texte): string => bouton_confirme($ici, $texte, 'Un e-mail le lui dira.', 'Retirer de la séance',
    ['action' => 'retirer', 'membre' => $i['membre_id']], $nomDe($i));

equipe_debut($seance['titre'], 'seances.php', '', 'Séance');
?>
<dl class="plaque plaque--large">
  <div><dt>Quand</dt><dd><?= quand_seance($seance) ?></dd></div>
  <div><dt>Inscrits</dt><dd><?= $seance['inscrits'] . ($seance['places'] === null ? '' : ' sur ' . $seance['places']) ?><?= match (true) {
      $seance['statut'] === 'annule' => ' <span class="tampon">Annulée</span>',
      $seance['statut'] === 'reporte' => ' <span class="tampon">Reportée</span>',
      (bool) $seance['retiree'] => ' <span class="tampon">Retirée de l’agenda</span>',
      $seance['pleine'] => ' <span class="tampon">Complet</span>',
      default => '',
  } ?><?= $seance['attente'] ? '<small>' . $seance['attente'] . ' en liste d’attente</small>' : '' ?></dd></div>
<?php if ($formations !== []) { ?>
  <div><dt>Formation</dt><dd><?= e(implode(', ', array_column($formations, 'nom'))) ?></dd></div>
<?php } ?>
<?php if (!$seance['retiree']) { ?>
  <div class="hors-papier"><dt>Agenda</dt><dd><?= comptes::peut($compte, 'site')
      ? '<a href="../fiches.php#/collections/evenements/entries/' . e($id) . '">Modifier la séance</a><small>date, places, « Complet », annulation</small>'
      : '<a href="/agenda/' . e($id) . '/">Voir sur le site</a>' ?></dd></div>
<?php } ?>
</dl>
<section class="bloc" aria-labelledby="titre-inscrits">
  <h2 id="titre-inscrits">Inscrits et présences</h2>
<?php if ($inscrits === []) { ?>
  <p>Personne n’est inscrit.</p>
<?php } else { ?>
  <div class="tableau" tabindex="0" role="region" aria-label="Liste des inscrits"><table class="feuille">
    <thead><tr><th scope="col">Nom</th><th scope="col">Présent</th><?php if ($formations !== []) { ?><th scope="col">Formation validée</th><?php } ?><th scope="col" class="hors-papier">Téléphone</th><th scope="col" class="hors-papier">E-mail</th><th scope="col" class="papier">Signature</th><?php if ($venir) { ?><th scope="col" class="hors-papier">Inscription</th><?php } ?></tr></thead>
    <tbody>
<?php foreach ($inscrits as $i) {
        $coche = static fn(string $nom, string $quoi, bool $oui): string => '<label class="pointage"><input type="checkbox" form="emargement" name="' . $nom . '[]" value="' . $i['membre_id'] . '"'
            . ($oui ? ' checked' : '') . ($emarge ? '' : ' disabled') . '><span class="invisible">' . e($nomDe($i) . " : $quoi") . '</span></label>'; ?>
      <tr><th scope="row"><a href="membre.php?id=<?= $i['membre_id'] ?>"><?= e($nomDe($i)) ?></a></th><td><?= $coche('presents', 'présent', $i['presence'] === 1) ?></td><?php if ($formations !== []) { ?><td><?= isset($valides[$i['membre_id']]) ? '<span class="ok">Déjà validée</span> le ' . resa_date($valides[$i['membre_id']]) : $coche('valides', 'formation validée', false) ?></td><?php } ?>
        <td class="hors-papier"><?= telephone($i['telephone']) ?: '–' ?></td><td class="hors-papier"><a href="mailto:<?= e($i['email']) ?>"><?= e($i['email']) ?></a></td><td class="papier"></td><?php
        if ($venir) { ?><td class="hors-papier"><?= $retirer($i, 'Retirer') ?></td><?php } ?></tr>
<?php } ?>
    </tbody>
  </table></div>
  <form id="emargement" class="bloc hors-papier" method="post" action="<?= e($ici) ?>">
    <?= jeton_champ() ?><input type="hidden" name="action" value="emarger">
<?php if ($emarge) { ?>
    <p>Une case « Présent » laissée vide note la personne absente.<?= $formations === [] ? '' : ' Une formation validée se retire sur la fiche du membre.' ?></p>
    <button class="btn">Enregistrer les présences</button>
<?php } elseif (!$tenue) { ?>
    <p>Cette séance est annulée ou reportée : aucune présence à noter.</p>
<?php } else { ?>
    <p>Les cases s’ouvrent le jour de la séance. Pour une feuille à signer, imprimez cette page.</p>
<?php } ?>
  </form>
<?php }
if ($seance['inscrits'] + $seance['attente'] > 0) { ?>
  <p class="hors-papier"><a href="<?= e($ici) ?>&amp;export">Télécharger la liste (CSV, pour un tableur)</a></p>
<?php } ?>
</section>
<?php if ($attente !== []) { ?>
<section class="bloc hors-papier" aria-labelledby="titre-attente">
  <h2 id="titre-attente">Liste d’attente</h2>
  <p>Dès qu’une place se libère, la première personne est inscrite d’office et prévenue par e-mail.</p>
  <ol class="lignes attente">
<?php foreach ($attente as $i) { ?>
    <li class="ligne"><div><h3><a href="membre.php?id=<?= $i['membre_id'] ?>"><?= e($nomDe($i)) ?></a></h3>
      <p><?= $i['telephone'] === '' ? '' : telephone($i['telephone']) . ' · ' ?><a href="mailto:<?= e($i['email']) ?>"><?= e($i['email']) ?></a></p></div>
      <?= $retirer($i, 'Retirer') ?></li>
<?php } ?>
  </ol>
</section>
<?php }
if ($venir && !$seance['retiree'] && $tenue) {
    $deja = array_column([...$inscrits, ...$attente], 'membre_id'); ?>
<section class="bloc hors-papier" aria-labelledby="titre-inscrire">
  <h2 id="titre-inscrire"><?= $seance['pleine'] ? 'Ajouter à la liste d’attente' : 'Inscrire un membre' ?></h2>
<?php if ($seance['pleine']) { ?>
  <p>La séance est complète : plus aucune inscription, l’équipe non plus. Pour ouvrir des places, changez leur nombre dans l’agenda.</p>
<?php } ?>
  <form class="formulaire" method="post" action="<?= e($ici) ?>">
    <?= jeton_champ() ?><input type="hidden" name="action" value="inscrire"><input type="hidden" name="attendre" value="<?= (int) $seance['pleine'] ?>">
    <div class="champ"><label for="membre">Membre</label>
      <select id="membre" name="membre" required><option value="">Choisir</option><?php foreach ($resa->membres->liste() as $m) {
        echo in_array($m['id'], $deja, true) ? '' : options([$m['id'] => "$m[nom] $m[prenom]" . ($seance['membres'] && !membres::aJour($m, $seance['debut']) ? ' (adhésion pas à jour)' : '')]);
    } ?></select></div>
    <button class="btn"><?= $seance['pleine'] ? 'Mettre en attente' : 'Inscrire' ?></button>
  </form>
</section>
<?php }
equipe_fin();
