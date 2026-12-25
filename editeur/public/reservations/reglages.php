<?php
// Everything around the machines, on one page: spaces, trainings, prices, opening hours, closures and general rules.
// Each form is named after what it changes (« tarifs-laser », « tarifs- » to add one): its fields, its place on the page
// (?ici=tarifs-laser#tarifs-laser) and the message that answers it all follow from that name.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

const SECTIONS = ['espaces' => 'Espaces', 'formations' => 'Formations', 'tarifs' => 'Tarifs', 'horaires' => 'Horaires',
    'fermetures' => 'Fermetures', 'regles' => 'Règles'];

[$resa, $compte] = equipe_ouvrir();
$catalogue = $resa->catalogue;
$param = static fn(string $nom): string => is_string($_GET[$nom] ?? null) ? $_GET[$nom] : '';

/** « mardi », « le 3e samedi du mois ». */
function jour_du_mois(int $jour, ?int $rang): string {
    return $rang === null ? RESA_JOURS[$jour] : 'le ' . ($rang === 1 ? '1er' : $rang . 'e') . ' ' . RESA_JOURS[$jour] . ' du mois';
}

/** The sessions of the agenda that a closure of the whole FabLab covers, '' when there is none: it cancels none of them. */
function dire_seances(array $seances): string {
    return $seances === [] ? '' : ' ' . (count($seances) > 1 ? count($seances) . ' séances de l’agenda ont lieu' : 'Une séance de l’agenda a lieu')
        . ' pendant ce temps : ' . implode(' ; ', array_map(static fn(array $s): string => "« $s[titre] », " . resa_jour($s['debut']) . ', '
            . combien($s['inscrits'], 'inscrit'), $seances)) . '. La fermeture n’annule aucune séance : c’est à changer dans l’agenda, les liens sont ci-dessous.';
}

/** A setting as the base has it, for resa_empreinte(); null for a new one, and for hours and closures, only added or removed. */
function reglage(resa $resa, string $section, string $id): ?array {
    return match (true) {
        $section === 'regles' => $resa->catalogue->regles(),
        $id !== '' && in_array($section, ['espaces', 'formations', 'tarifs'], true) => $resa->base->ligne("SELECT * FROM $section WHERE id = ?", [$id]),
        default => null,
    };
}

/** Whether a space has opening hours of its own: it then leaves the general ones. */
function horaires_propres(resa $resa, ?string $espace): bool {
    return $espace !== null && $resa->base->valeur('SELECT count(*) FROM ouvertures WHERE espace_id = ?', [$espace]) > 0;
}

/** Saves one form. @return array{0: string, 1: string} The id of what was saved ('' for the section) and what to say. */
function enregistrer(resa $resa, string $section, string $id, array $c): array {
    $catalogue = $resa->catalogue;
    $nom = '« ' . resa_ligne($c['nom'] ?? '', 120) . ' »' . ($id === '' ? ' : c’est ajouté.' : ' : c’est enregistré.');
    switch ($section) {
        case 'espaces':
            if (trim($c['ordre'] ?? '') === '') {
                $c['ordre'] = max([0, ...array_column($resa->planning->espaces(), 'ordre')]) + 10;
            }
            $espace = $catalogue->espace($id, $c);
            return [$espace, $nom . dire_depassements($resa, $espace)];
        case 'formations':
            return [$catalogue->formation($id, $c), $nom];
        case 'tarifs':
            return [$catalogue->tarif($id, $c), $nom];
        case 'horaires':
            $jours = array_map(intval(...), $c['jours'] ?? []);
            if ($jours === []) {
                throw new resa_exception('Cochez au moins un jour.');
            }
            $rang = ($c['rang'] ?? '') === '' ? null : (int) $c['rang'];
            $espace = ($c['espace'] ?? '') ?: null;
            $premier = $espace !== null && !horaires_propres($resa, $espace);
            $resa->base->transaction(static function () use ($catalogue, $c, $espace, $jours, $rang): void {
                foreach ($jours as $jour) {
                    $catalogue->ouvrir($espace, $jour, $rang, $c['de'] ?? '', $c['a'] ?? '');
                }
            });
            return ['', 'Horaire ajouté : ' . implode(', ', array_map(static fn(int $j): string => jour_du_mois($j, $rang), $jours))
                . ', de ' . resa_heure($c['de']) . ' à ' . resa_heure($c['a']) . '.' . ($premier ? ' Attention, « '
                . array_column($resa->planning->espaces(true), 'nom', 'id')[$espace] . ' » ne suit plus les horaires généraux : il n’ouvre plus qu’à ses propres horaires. Ajoutez-lui aussi les autres jours où il doit ouvrir.' : '')];
        case 'fermetures':
            $cible = $c['cible'] ?? '';
            [$du, $au] = [($c['du'] ?? '') . ' ' . ($c['du_heure'] ?? ''), ($c['au'] ?? '') . ' ' . ($c['au_heure'] ?? '')];
            $annulees = $catalogue->fermer($cible, $du, $au, $c['motif'] ?? '', !empty($c['annuler']));
            return ['', 'Fermeture ajoutée.' . dire_annulees($annulees) . dire_seances($cible === '' ? $resa->seances->entre($du, $au) : [])];
        case 'regles':
            $catalogue->regler($c);
            return ['', 'Les règles sont enregistrées : elles valent pour les prochaines réservations.'];
    }
    throw new resa_exception('Réglage inconnu.');
}

/** Removes one thing. @return string What to say. */
function supprimer(resa $resa, string $section, string $id): string {
    $catalogue = $resa->catalogue;
    $espace = $section !== 'horaires' ? null
        : $resa->base->ligne('SELECT e.id, e.nom FROM ouvertures o JOIN espaces e ON e.id = o.espace_id WHERE o.id = ?', [(int) $id]);
    match ($section) {
        'espaces' => $catalogue->supprimerEspace($id),
        'formations' => $catalogue->supprimerFormation($id),
        'tarifs' => $catalogue->supprimerTarif($id),
        'horaires' => $catalogue->supprimerOuverture((int) $id),
        'fermetures' => $catalogue->supprimerFermeture((int) $id),
        default => throw new resa_exception('Les règles se modifient, elles ne se suppriment pas.'),
    };
    return ['espaces' => 'L’espace est supprimé.', 'formations' => 'La formation est supprimée.', 'tarifs' => 'Le tarif est supprimé.',
        'horaires' => 'L’horaire est supprimé. Les réservations déjà prises restent.', 'fermetures' => 'La fermeture est supprimée.'][$section]
        . ($espace !== null && !horaires_propres($resa, $espace['id']) ? " « $espace[nom] » suit de nouveau les horaires généraux." : '');
}

if (equipe_envoi()) {
    $section = isset(SECTIONS[session::post('section')]) ? session::post('section') : 'espaces';
    $id = session::post('id');
    $forme = "$section-$id";
    // Texts only, except the days ticked for an opening time.
    $c = array_filter(is_array($_POST[$forme] ?? null) ? $_POST[$forme] : [],
        static fn(mixed $v, string|int $nom): bool => $nom === 'jours' ? is_array($v) : is_string($v), ARRAY_FILTER_USE_BOTH);
    $supprimer = session::post('action') === 'supprimer';
    $lu = session::post('lu');
    $ici = $forme;  // a refusal is read in the form itself
    try {
        if ($supprimer) {
            $message = supprimer($resa, $section, $id);
            $ici = $section;
        } else {
            [$nouveau, $message] = $resa->base->transaction(static function () use ($resa, $section, $id, $c, $lu): array {
                $avant = reglage($resa, $section, $id);
                if ($avant !== null && $lu !== '' && $lu !== resa_empreinte($avant)) {
                    throw new resa_exception('Ce réglage a changé entre-temps.');  // equipe_refus() says the rest
                }
                return enregistrer($resa, $section, $id, $c);
            });
            $ici = $nouveau !== '' ? "$section-$nouveau" : $section;
            if ($id === '' && $nouveau !== '' && session::post('machine') !== '' && isset($_SESSION['machine'])) {
                // The machine left half filled in on machine.php gets what was just made for it.
                $m = $_SESSION['machine'];
                $m['champs'] = match ($section) {
                    'espaces' => ['espace_id' => $nouveau],
                    'tarifs' => ['tarif_id' => $nouveau],
                    'formations' => ['formations' => [...$m['champs']['formations'], $nouveau]],
                } + $m['champs'];
                $_SESSION['machine'] = $m;
                dire("$message Votre machine l’utilise : il reste à l’enregistrer.");
                equipe_aller('machine.php?' . ($m['id'] !== '' ? 'id=' . rawurlencode($m['id']) . '&' : '') . 'reprise=1');
            }
        }
        dire($message);
    } catch (resa_exception $e) {
        if ($supprimer) {
            dire($e->getMessage(), true);
        } else {
            equipe_refus('reglages', $forme, $c, reglage($resa, $section, $id), $lu, $e->getMessage(),
                'Ce réglage a changé entre-temps. Votre saisie est gardée : comparez-la avec ce qui est enregistré, puis enregistrez de nouveau.');
        }
    }
    equipe_aller('reglages.php?' . (session::post('machine') !== '' ? 'machine=1&' : '') . 'ici=' . rawurlencode($ici) . '#' . rawurlencode($ici));
}

// ---------- What the page shows ----------

$espaces = $resa->planning->espaces(true);
$formations = $catalogue->formations();
$tarifs = $catalogue->tarifs();
$machines = array_merge([], ...array_column($espaces, 'machines'));
$presentes = array_filter($machines, static fn(array $m): bool => $m['etat'] !== 'retiree');
$valides = array_column($resa->base->lire('SELECT formation_id, count(*) AS n FROM habilitations GROUP BY formation_id'), 'n', 'formation_id');

$lieux = array_keys(SECTIONS);
foreach (['espaces' => $espaces, 'formations' => $formations, 'tarifs' => $tarifs, 'fermetures' => [], 'horaires' => [], 'regles' => []] as $section => $lignes) {
    array_push($lieux, "$section-", ...array_map(static fn(array $l): string => "$section-$l[id]", $lignes));
}
// The answer to a form is read where the page comes back, not at the top.
$ici = in_array($param('ici'), $lieux, true) ? $param('ici') : '';
$message = $ici === '' ? null : equipe_message();
$note = static fn(string $lieu): string => $lieu !== $ici || $message === null ? '' : note(...$message);
$saisie = $_SESSION['reglages'] ?? ['id' => null, 'champs' => [], 'lu' => ''];
unset($_SESSION['reglages']);
$machine = $param('machine') !== '' && isset($_SESSION['machine']);

/** What a form shows: what was typed if it was just refused, else what is saved. */
$valeurs = static fn(string $forme, array $enregistre): array =>
    $saisie['id'] === $forme ? $saisie['champs'] + array_fill_keys(array_keys($enregistre), '') : $enregistre;
/** The help of a field; when its form comes back, also what is saved, if that is something else. */
$aide = static function (string $forme, array $enregistre, string $cle, string $aide = '') use ($saisie): string {
    $lire = static fn(array $champs): string => in_array($cle, ['commun', 'feries'], true) ? (empty($champs[$cle]) ? 'non' : 'oui') : trim((string) ($champs[$cle] ?? ''));
    return $saisie['id'] !== $forme || $saisie['lu'] === '' || $lire($saisie['champs']) === $lire($enregistre) ? $aide
        : trim("$aide Enregistré : " . ($lire($enregistre) === '' ? 'rien' : rtrim($lire($enregistre), '.')) . '.');
};

$formulaire = static function (string $forme, string $champs, string $bouton) use ($resa, $saisie, $machine): string {
    [$section, $id] = explode('-', $forme, 2);
    $enregistre = reglage($resa, $section, $id);
    $lu = $saisie['id'] === $forme ? $saisie['lu'] : ($enregistre === null ? '' : resa_empreinte($enregistre));
    return '<form class="reglage__champs" method="post" action="reglages.php">' . jeton_champ() . '<input type="hidden" name="section" value="' . $section
        . '"><input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="lu" value="' . e($lu) . '">' . ($machine && $id === '' ? '<input type="hidden" name="machine" value="1">' : '')
        . $champs . '<div><button class="btn">' . e($bouton) . '</button></div></form>';
};
/** A saved thing: its line opens on its form, and on the way to delete it. */
$ligne = static function (string $forme, string $nom, string $resume, string $champs, string $question) use ($note, $formulaire, $ici, $message): void {
    [$section, $id] = explode('-', $forme, 2);
    // After a save the line closes again; it opens after a refusal, or when another page asks for it.
    $ouverte = $forme === $ici && ($message === null || $message[1]); ?>
    <li class="reglage" id="<?= e($forme) ?>">
      <?= $note($forme) ?>
      <details<?= $ouverte ? ' open' : '' ?>>
        <summary><span class="reglage__nom"><?= e($nom) ?></span> <span class="reglage__resume"><?= e($resume) ?></span> <span class="reglage__geste">Modifier</span></summary>
        <?= $formulaire($forme, $champs, 'Enregistrer') ?>
        <?= bouton_confirme('reglages.php', 'Supprimer', $question, 'Supprimer', ['section' => $section, 'id' => $id, 'action' => 'supprimer'], $nom) ?>
      </details>
    </li>
<?php };
/** The form that adds one more, folded behind its button. */
$ajout = static function (string $forme, string $bouton, string $champs) use ($note, $formulaire, $ici): void { ?>
    <details class="ajout" id="<?= $forme ?>"<?= $forme === $ici ? ' open' : '' ?>>
      <summary class="btn btn--secondaire"><?= e($bouton) ?></summary>
      <?= $note($forme) . $formulaire($forme, $champs, $bouton) ?>
    </details>
<?php };
/** A labelled list. @param array<string, string|array<string, string>> $options Value => text, or group => options. */
$liste = static function (string $nom, string $libelle, array $options, string $choix): string {
    $html = '<div class="champ"><label for="' . e($nom) . '">' . e($libelle) . '</label><select id="' . e($nom) . '" name="' . e($nom) . '">';
    foreach ($options as $valeur => $texte) {
        $html .= is_string($texte) ? options([$valeur => $texte], $choix) : '<optgroup label="' . e($valeur) . '">' . options($texte, $choix) . '</optgroup>';
    }
    return $html . '</select></div>';
};
$coche = static fn(string $nom, string $libelle, bool $cochee, string $aide, string $valeur = '1'): string =>
    '<label class="case"><input type="checkbox" name="' . e($nom) . '" value="' . e($valeur) . '"' . ($cochee ? ' checked' : '') . '><span>' . e($libelle)
    . ($aide !== '' ? ' <small>' . e($aide) . '</small>' : '') . '</span></label>';
$nombre = static fn(int $min, int $max): array => ['type' => 'number', 'min' => $min, 'max' => $max];
$heures = [];
for ($t = 0; $t < 1440; $t += planning::PAS) {
    $heures[$h = sprintf('%02d:%02d', intdiv($t, 60), $t % 60)] = resa_heure($h);
}
$tete = static function (string $section, string $texte) : void { ?>
<section class="espace" id="<?= $section ?>" aria-labelledby="titre-<?= $section ?>">
  <header class="espace__tete">
    <h2 id="titre-<?= $section ?>"><?= SECTIONS[$section] ?></h2>
    <p class="aide"><?= e($texte) ?></p>
  </header>
  <div class="reglages">
<?php };

equipe_debut('Horaires et règles', 'reglages.php', 'Ce qui vaut pour toutes les machines. Chaque réglage s’enregistre à part et s’applique tout de suite.');
?>
<nav class="sommaire" aria-label="Sur cette page"><ul>
<?php foreach (SECTIONS as $section => $nom) { ?>
  <li><a href="#<?= $section ?>"><?= $nom ?></a></li>
<?php } ?>
</ul></nav>
<?php if ($machine) { ?>
<p class="note">Votre machine est gardée de côté.
  <a href="machine.php?<?= $_SESSION['machine']['id'] !== '' ? 'id=' . e(rawurlencode($_SESSION['machine']['id'])) . '&amp;' : '' ?>reprise=1">Revenir à sa fiche sans rien ajouter</a></p>
<?php }

$tete('espaces', 'Un espace regroupe des machines. Il limite le nombre de personnes présentes en même temps, toutes ses machines comprises.');
echo $note('espaces');
$champs = static function (string $forme, array $enregistre) use ($valeurs, $aide, $nombre): string {
    $v = $valeurs($forme, $enregistre);
    return champ($forme . '[nom]', 'Nom', $v['nom'], ['required' => true, 'maxlength' => 120], $aide($forme, $enregistre, 'nom'))
        . champ($forme . '[personnes]', 'Personnes en même temps, au plus', (string) $v['personnes'], $nombre(1, 500), $aide($forme, $enregistre, 'personnes', 'Vide : pas de limite.'))
        . champ($forme . '[nettoyage]', 'Minutes de nettoyage après chaque réservation', (string) $v['nettoyage'], $nombre(0, 240) + ['required' => true], $aide($forme, $enregistre, 'nettoyage', 'Gardées libres dans le planning, non facturées.'))
        . champ($forme . '[ordre]', 'Place dans la liste', (string) $v['ordre'], $nombre(0, 9999), $aide($forme, $enregistre, 'ordre', 'Les plus petits nombres en premier. Vide : à la fin.'));
}; ?>
    <ul class="lignes">
<?php foreach ($espaces as $e) {
    $n = count(array_filter($e['machines'], static fn(array $m): bool => $m['etat'] !== 'retiree'));
    $ligne("espaces-$e[id]", $e['nom'], ($e['personnes'] === null ? 'Pas de limite de personnes' : combien($e['personnes'], 'personne') . ' au plus')
        . ($e['nettoyage'] ? ' · ' . resa_duree($e['nettoyage']) . ' de nettoyage' : '') . ' · ' . ($n === 0 ? 'aucune machine' : combien($n, 'machine')),
        $champs("espaces-$e[id]", $e), 'L’espace disparaît, avec ses horaires et ses fermetures. Il doit d’abord être vide de machines.');
} ?>
    </ul>
<?php $ajout('espaces-', 'Ajouter un espace', $champs('espaces-', ['nom' => '', 'personnes' => '', 'nettoyage' => '0', 'ordre' => ''])); ?>
  </div>
</section>
<?php
$tete('formations', 'Une machine ne se réserve qu’après ses formations. L’équipe les valide sur la fiche de chaque membre, ou après une séance.');
echo $note('formations');
$champs = static function (string $forme, array $enregistre) use ($valeurs, $aide): string {
    $v = $valeurs($forme, $enregistre);
    return champ($forme . '[nom]', 'Nom', $v['nom'], ['required' => true, 'maxlength' => 120], $aide($forme, $enregistre, 'nom'))
        . champ($forme . '[code]', 'Code de ses séances dans l’agenda (facultatif)', $v['code'], ['maxlength' => 21, 'autocapitalize' => 'characters', 'autocomplete' => 'off'],
            $aide($forme, $enregistre, 'code', 'Le début du code, sans l’année. Exemple : les séances de découpe laser portent #LAS2025 dans l’agenda, le code est LAS. Les membres à former voient alors ces séances.'));
}; ?>
    <ul class="lignes">
<?php foreach ($formations as $f) {
    $noms = array_column(array_filter($presentes, static fn(array $m): bool => in_array($f['id'], array_column($m['formations'], 'id'), true)), 'nom');
    $n = $valides[$f['id']] ?? 0;
    $ligne("formations-$f[id]", $f['nom'], ($f['code'] === '' ? 'Sans code' : "Code $f[code]") . ' · ' . ($noms === [] ? 'aucune machine ne la demande' : 'ouvre : ' . implode(', ', $noms)),
        $champs("formations-$f[id]", $f), match ($n) {
            0 => 'Aucun membre ne l’a encore validée.',
            1 => 'Un membre l’a validée : cette validation sera effacée pour de bon.',
            default => "$n membres l’ont validée : ces validations seront effacées pour de bon.",
        });
} ?>
    </ul>
<?php $ajout('formations-', 'Ajouter une formation', $champs('formations-', ['nom' => '', 'code' => ''])); ?>
  </div>
</section>
<?php
$tete('tarifs', 'Le prix de l’heure, que les membres voient avant de réserver. Ils règlent à l’atelier.');
echo $note('tarifs');
$champs = static function (string $forme, array $enregistre) use ($valeurs, $aide, $coche): string {
    $v = $valeurs($forme, $enregistre);
    return champ($forme . '[nom]', 'Nom', $v['nom'], ['required' => true, 'maxlength' => 120], $aide($forme, $enregistre, 'nom'))
        . champ($forme . '[heure]', 'Euros de l’heure', $v['heure'], ['required' => true, 'inputmode' => 'decimal', 'maxlength' => 12], $aide($forme, $enregistre, 'heure', 'Par exemple 7 ou 7,50.'))
        . champ_long($forme . '[note]', 'Précision (facultatif)', $v['note'], 300, $aide($forme, $enregistre, 'note', 'Forfait, minimum facturé, matière comprise…'))
        . $coche($forme . '[commun]', 'Tarif commun à tout un atelier', !empty($v['commun']),
            $aide($forme, $enregistre, 'commun', 'Deux machines prises en même temps ne se paient qu’une fois. Exemple : la scie et l’établi de 10 h à 12 h font 2 heures à payer, pas 4.'));
}; ?>
    <ul class="lignes">
<?php foreach ($tarifs as $t) {
    $noms = array_column(array_filter($presentes, static fn(array $m): bool => $m['tarif_id'] === $t['id']), 'nom');
    $ligne("tarifs-$t[id]", $t['nom'], resa_euros($t['heure']) . ' de l’heure' . ($t['commun'] ? ', tarif commun' : '') . ' · '
        . ($noms === [] ? 'aucune machine' : implode(', ', $noms)),
        $champs("tarifs-$t[id]", ['heure' => str_replace('.', ',', (string) ($t['heure'] / 100))] + $t),
        'Un tarif qui sert encore à une machine ou à un forfait vendu ne se supprime pas.');
} ?>
    </ul>
<?php $ajout('tarifs-', 'Ajouter un tarif', $champs('tarifs-', ['nom' => '', 'heure' => '', 'note' => '', 'commun' => ''])); ?>
  </div>
</section>
<?php
$tete('horaires', 'Les heures où les membres peuvent réserver. Un espace qui a ses propres horaires ne suit plus les horaires généraux.');
echo $note('horaires');
$groupes = [];
foreach ($catalogue->ouvertures() as $o) {
    $groupes[$o['espace'] ?? 'Tout le FabLab'][jour_du_mois($o['jour'], $o['rang'])][] = $o;
}
if ($groupes === []) { ?>
    <p>Aucun horaire : personne ne peut réserver.</p>
<?php }
foreach ($groupes as $groupe => $jours) { ?>
    <div>
      <h3><?= e($groupe) ?></h3>
      <?= $groupe === 'Tout le FabLab' ? '' : '<p class="aide">Ne suit pas les horaires généraux.</p>' ?>
      <ul class="lignes">
<?php foreach ($jours as $jour => $plages) { ?>
        <li class="horaire"><strong><?= e($jour) ?></strong>
          <ul>
<?php foreach ($plages as $o) { ?>
            <li><?= resa_heure($o['de']) ?> à <?= resa_heure($o['a']) ?> <?= bouton_confirme('reglages.php', 'Supprimer', 'Les membres ne pourront plus réserver sur ces heures. Les réservations déjà prises restent.', 'Supprimer',
                ['section' => 'horaires', 'id' => $o['id'], 'action' => 'supprimer'], "$jour, $groupe") ?></li>
<?php } ?>
          </ul></li>
<?php } ?>
      </ul>
    </div>
<?php }
$v = $valeurs('horaires-', ['espace' => '', 'jours' => [], 'rang' => '', 'de' => '10:00', 'a' => '13:00']);
$jours = '';
foreach (RESA_JOURS as $j => $nom) {
    $jours .= $coche('horaires-[jours][]', $nom, in_array((string) $j, $v['jours'] ?: [], true), '', (string) $j);
}
$ajout('horaires-', 'Ajouter un horaire', $liste('horaires-[espace]', 'Pour', ['' => 'Tout le FabLab (horaires généraux)', 'Un seul espace' => array_column($espaces, 'nom', 'id')], $v['espace'])
    . '<fieldset class="cases cases--jours"><legend>Jours</legend>' . $jours . '</fieldset>'
    . '<div class="paire">' . $liste('horaires-[de]', 'De', $heures, $v['de']) . $liste('horaires-[a]', 'À', $heures, $v['a']) . '</div>'
    . $liste('horaires-[rang]', 'Quelles semaines', ['' => 'Toutes les semaines', '1' => 'Seulement le 1er du mois (1er mardi, 1er samedi…)', '2' => 'Seulement le 2e du mois',
        '3' => 'Seulement le 3e du mois', '4' => 'Seulement le 4e du mois', '5' => 'Seulement le 5e du mois, quand il y en a un'], $v['rang'])); ?>
    <p class="aide">Les horaires affichés sur le site se changent à part<?= comptes::peut($compte, 'site')
        ? ', dans <a href="' . e(session::chemin()) . 'fiches.php#/collections/reglages/entries/site">les réglages du site</a>' : '' ?>.</p>
  </div>
</section>
<?php
$tete('fermetures', 'Congés, panne, événement : rien ne se réserve pendant ce temps.');
echo $note('fermetures');
$fermetures = $catalogue->fermetures();
if ($fermetures === []) { ?>
    <p>Aucune fermeture en cours ou à venir.</p>
<?php } else { ?>
    <ul class="lignes">
<?php foreach ($fermetures as $f) {
        $qui = $f['machine'] ?? $f['espace'] ?? 'Tout le FabLab';
        $seances = $f['espace_id'] === null && $f['machine_id'] === null ? $resa->seances->entre($f['du'], $f['au']) : []; ?>
      <li class="ligne">
        <div><h3><?= e($qui) ?><?= $f['du'] <= $resa->base->maintenant() ? ' <span class="tampon">En cours</span>' : '' ?></h3>
          <p><?= e(ucfirst(quand_fermeture($f))) ?></p>
          <?= $f['motif'] !== '' ? '<p class="aide">' . e($f['motif']) . '</p>' : '' ?>
<?php if ($seances !== []) { ?>
          <p><strong>Séances de l’agenda pendant ce temps :</strong></p>
          <ul class="pendant">
<?php foreach ($seances as $s) { ?>
            <li><a href="seance.php?id=<?= e($s['id']) ?>"><?= e($s['titre']) ?></a> <?= e(resa_jour($s['debut'])) ?>, <?= combien($s['inscrits'], 'inscrit') ?>
<?php if (comptes::peut($compte, 'site')) { ?>
              · <a href="../fiches.php#/collections/evenements/entries/<?= e($s['id']) ?>">Modifier la séance<span class="invisible"> <?= e($s['titre']) ?></span></a>
<?php } ?></li>
<?php } ?>
          </ul>
<?php } ?></div>
<?php if ($f['origine'] === 'site') { ?>
        <p class="aide">Vient du site : <?= comptes::peut($compte, 'site') ? '<a href="' . e(session::chemin()) . 'fiches.php#/collections/reglages/entries/site">à changer dans ses réglages</a>' : 'à changer dans ses réglages' ?></p>
<?php } else {
            echo bouton_confirme('reglages.php', 'Supprimer', 'Ces créneaux se réservent de nouveau. Les réservations déjà annulées ne reviennent pas.', 'Supprimer',
                ['section' => 'fermetures', 'id' => $f['id'], 'action' => 'supprimer'], $qui . ', ' . quand_fermeture($f));
        } ?>
      </li>
<?php } ?>
    </ul>
<?php }
$cibles = ['' => 'Tout le FabLab'];
foreach (['Un espace' => ['espace', $espaces], 'Une machine' => ['machine', $presentes]] as $groupe => [$genre, $choses]) {
    foreach ($choses as $chose) {
        $cibles[$groupe]["$genre:$chose[id]"] = $chose['nom'];
    }
}
$v = $valeurs('fermetures-', ['cible' => $param('cible'), 'du' => $param('cible') !== '' ? $resa->base->aujourdhui() : '', 'du_heure' => '00:00',
    'au' => '', 'au_heure' => '24:00', 'motif' => '', 'annuler' => $param('cible') !== '' ? $param('annuler') : '']);
$jour = ['type' => 'date', 'required' => true, 'min' => $resa->base->aujourdhui()];
$ajout('fermetures-', 'Ajouter une fermeture', $liste('fermetures-[cible]', 'Ce qui ferme', $cibles, $v['cible'])
    . '<div class="paire">' . champ('fermetures-[du]', 'Du', $v['du'], $jour) . $liste('fermetures-[du_heure]', 'À partir de', ['00:00' => 'début de journée'] + $heures, $v['du_heure']) . '</div>'
    . '<div class="paire">' . champ('fermetures-[au]', 'Au', $v['au'], $jour) . $liste('fermetures-[au_heure]', 'Jusqu’à', ['24:00' => 'fin de journée'] + array_slice($heures, 1), $v['au_heure']) . '</div>'
    . champ('fermetures-[motif]', 'Raison (facultatif)', $v['motif'], ['maxlength' => 200], 'Les membres dont la réservation est annulée la lisent dans leur e-mail.')
    . $coche('fermetures-[annuler]', 'Annuler ces réservations et prévenir les membres', !empty($v['annuler']),
        'Celles qui tombent pendant la fermeture, s’il y en a. Un e-mail part à chaque membre.')); ?>
  </div>
</section>
<?php
$tete('regles', 'Elles valent quand un membre réserve lui-même. L’équipe, elle, peut réserver pour lui en dehors.');
$regles = array_map(strval(...), $catalogue->regles());
$v = $valeurs('regles-', $regles);
$regle = static fn(string $cle, string $libelle, string $quoi): string => champ("regles-[$cle]", $libelle, $v[$cle],
    $nombre(catalogue::REGLES[$cle][1], catalogue::REGLES[$cle][2]) + ['required' => true], $aide('regles-', $regles, $cle, $quoi));
echo '<div class="regles" id="regles-">', $note('regles-') . $note('regles'), $formulaire('regles-',
    $regle('horizon', 'Jours ouverts à la réservation', 'Combien de jours à l’avance un membre peut réserver.')
    . $regle('preavis', 'Délai avant le début, en heures', '0 : on peut réserver jusqu’au dernier moment.')
    . $regle('preavis_club', 'Délai pour les entreprises du club, en heures', 'Pour les membres rattachés à une structure.')
    . $regle('max_a_venir', 'Réservations à venir par membre, au plus', '0 : pas de maximum.')
    . '<input type="hidden" name="regles-[feries]" value="0">'
    . $coche('regles-[feries]', 'Fermé les jours fériés', $v['feries'] === '1', $aide('regles-', $regles, 'feries', 'Sinon, un jour férié suit les horaires habituels.')), 'Enregistrer les règles'), '</div>'; ?>
  </div>
</section>
<?php
equipe_fin();
