<?php
// Frame of the team's booking pages (/admin/reservations/): the members' dress, the editor's login (lib/session.php),
// for the accounts that have the right « reservations » (comptes::peut()). A page starts with
//   [$resa, $compte] = equipe_ouvrir();
// treats its form if equipe_envoi(), always ending it with equipe_aller(), then prints between equipe_debut() and
// equipe_fin().
require_once __DIR__ . '/../session.php';
require_once __DIR__ . '/outils.php';
require_once __DIR__ . '/composants.php';

/** @return array{0: resa, 1: array<string, mixed>} The bookings and the team account. */
function equipe_ouvrir(): array {
    session::demarrer();
    $compte = session::exiger('reservations');
    header(POLITIQUE);  // in place of the editor's, which is less strict
    set_exception_handler(equipe_panne(...));
    try {
        return [resa::ouvrir(), $compte];
    } catch (resa_exception $e) {
        session::erreur(503, $e->getMessage());
    }
}

/** What nobody caught, as porte::panne() for the members: the log says it, the page is a whole one, in place of what was begun. */
function equipe_panne(\Throwable $e): void {
    $partie = headers_sent();  // after the answer: the e-mails being sent
    if ($partie || !$e instanceof resa_exception) {  // else base::panne() has already written it
        error_log('reservations: ' . $e::class . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    }
    if ($partie) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header_remove('Content-Disposition');  // an export
    header('Content-Type: text/html; charset=utf-8');
    session::erreur(503, 'Les réservations sont inaccessibles pour le moment : réessayez dans quelques minutes.');
}

/** Whether this request sends a form; refuses one that does not come from these pages. */
function equipe_envoi(): bool {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    session::verifierPost();
    return true;
}

/** @param string $page One of these pages, written in the code (values through rawurlencode()). */
function equipe_aller(string $page): never {
    header('Location: ' . session::chemin() . 'reservations/' . $page, true, 303);
    exit;
}

/** Runs a change and says how it went: $faire returns the message of success, a refusal becomes the message. */
function equipe_faire(\Closure $faire): void {
    try {
        dire($faire());
    } catch (resa_exception $e) {
        dire($e->getMessage(), true);
    }
}

/** The message to show, taken out of the session: for the pages that say it beside what was changed, not at the top. */
function equipe_message(): ?array {
    $message = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);
    return $message;
}

/**
 * After a refusal: what was typed waits in $_SESSION[$cle] for the form to come back with it. A sheet that somebody
 * changed in between is told before anything else, and once: the form then carries the sheet as it is now, and the next
 * try goes through.
 *
 * @param ?array $ligne The sheet as it is now, null for a new one. @param string $lu Its resa_empreinte() when the form was shown.
 * @param string $change What to say when somebody changed it.
 */
function equipe_refus(string $cle, string|int $id, array $champs, ?array $ligne, string $lu, string $message,
    string $change = 'Cette fiche a changé entre-temps. Votre saisie est gardée : comparez-la avec la fiche enregistrée, puis enregistrez de nouveau.'): void {
    $perimee = $ligne !== null && $lu !== '' && $lu !== resa_empreinte($ligne);
    $_SESSION[$cle] = ['id' => $id, 'champs' => $champs, 'lu' => $perimee ? resa_empreinte($ligne) : $lu];
    dire($perimee ? $change : $message, true);
}

/** « 1 réservation », « 3 réservations ». */
function combien(int $n, string $mot): string {
    return "$n $mot" . ($n > 1 ? 's' : '');
}

/** The bookings a closure or a removal cancelled, '' when there was none. */
function dire_annulees(int $n): string {
    return match ($n) {
        0 => '',
        1 => ' Une réservation est annulée, le membre est prévenu par e-mail.',
        default => " $n réservations sont annulées, les membres sont prévenus par e-mail.",
    };
}

/** The coming moments when a space, or one of its machines, has more people than it takes, '' when there is none. */
function dire_depassements(resa $resa, string $espace): string {
    $trop = $resa->planning->depassements($espace);
    $reste = count($trop) - 5;
    return $trop === [] ? '' : ' Attention, des réservations déjà prises dépassent la limite : '
        . implode(' ; ', array_map(static fn(array $d): string => resa_jour($d['jour']) . ' à ' . resa_heure($d['heure'])
            . ", « $d[nom] », $d[personnes] personnes au lieu de $d[limite]", array_slice($trop, 0, 5)))
        . ($reste > 0 ? ' ; et ' . ($reste > 1 ? "$reste autres moments" : 'un autre moment') : '') . '. Elles tiennent toujours : annulez-en depuis le planning.';
}

/**
 * Bookings to come whose member may no longer use the machine: a training, the membership or the account has changed since.
 *
 * @param array $reservations Rows of planning::LISTE.
 */
function hors_conditions(resa $resa, array $reservations): array {
    return array_values(array_filter($reservations, static function (array $r) use ($resa): bool {
        $membre = $r['membre_id'] === null ? null : $resa->membres->trouver($r['membre_id']);
        return $membre !== null && $resa->planning->refusMembre($membre, $resa->planning->machine($r['machine_id']), substr($r['debut'], 0, 10)) !== null;
    }));
}

/** Those bookings, after a change that may be the reason, '' when there is none. Nothing cancels them: the team decides. */
function dire_hors_conditions(resa $resa, array $reservations): string {
    $hors = hors_conditions($resa, $reservations);
    $n = count($hors);
    $reste = $n - 5;
    return $n === 0 ? '' : ' Attention, ' . ($n > 1 ? "$n réservations à venir ne remplissent" : 'une réservation à venir ne remplit')
        . ' plus les conditions (formation, adhésion ou compte suspendu) : '
        . implode(' ; ', array_map(static fn(array $r): string => "$r[machine], $r[prenom] $r[nom], " . resa_jour($r['debut']), array_slice($hors, 0, 5)))
        . ($reste > 0 ? ' ; et ' . ($reste > 1 ? "$reste autres" : 'une autre') : '')
        . ($n > 1 ? '. Elles tiennent toujours : annulez depuis le planning celles qui ne doivent pas avoir lieu.'
            : '. Elle tient toujours : annulez-la depuis le planning si elle ne doit pas avoir lieu.');
}

/** When a closure is: « mardi 5 janvier, toute la journée », « du lundi 4 janvier au mercredi 6 janvier inclus », or its times. */
function quand_fermeture(array $f): string {
    return str_ends_with($f['du'], ' 00:00') && str_ends_with($f['au'], ' 24:00')
        ? (substr($f['du'], 0, 10) === substr($f['au'], 0, 10) ? resa_jour($f['du']) . ', toute la journée' : 'du ' . resa_jour($f['du']) . ' au ' . resa_jour($f['au']) . ' inclus')
        : str_replace("à 24\u{a0}h", 'jusqu’à la fin de la journée', resa_creneau($f['du'], $f['au']));
}

/** The free text of a machine or of a price, in full view: kept on one line (resa_ligne()). */
function champ_long(string $nom, string $libelle, string $valeur, int $max, string $aide): string {
    return '<div class="champ"><label for="' . e($nom) . '">' . e($libelle) . '</label><p class="aide" id="aide-' . e($nom) . '">' . e($aide)
        . '</p><textarea id="' . e($nom) . '" name="' . e($nom) . '" rows="3" maxlength="' . $max . '" aria-describedby="aide-' . e($nom) . '">' . e($valeur) . '</textarea></div>';
}

/** Who booked, with the way to their sheet; nobody's name once the account is erased. */
function lien_membre(array $r): string {
    return $r['membre_id'] === null ? 'Compte effacé' : '<a href="membre.php?id=' . $r['membre_id'] . '">' . e("$r[prenom] $r[nom]") . '</a>';
}

/** Whether a booking was paid, then cancelled: its amount is to give back. */
function a_rembourser(array $r): bool {
    return $r['annulee'] !== null && $r['reglement'] === 'regle' && $r['montant'] > 0;
}

function equipe_debut(string $titre, string $actif = '', string $chapo = '', string $surtitre = 'Réservations, équipe'): void {
    $racine = e(session::chemin());
    cadre_debut($titre, $surtitre, $chapo, ['./' => 'Planning', 'seances.php' => 'Séances', 'membres.php' => 'Membres',
        'reglements.php' => 'Règlements', 'machines.php' => 'Machines', 'reglages.php' => 'Horaires et règles'], $actif,
        bouton($racine . 'deconnexion.php', 'Se déconnecter', [], 'lien'),
        'Espace de l’équipe<br><a href="' . $racine . '">Tout l’éditeur</a>',
        [$racine . 'reservations/equipe.css' => __DIR__ . '/../../public/reservations/equipe.css',
            $racine . 'reservations/machines.css' => __DIR__ . '/../../public/reservations/machines.css']);
}

function equipe_fin(): void {
    // The editor is also in the top line, which a phone hides.
    cadre_fin('<p><a href="' . e(session::chemin()) . '">Tout l’éditeur</a></p><p><a href="' . e((string) parse_url(RESERVER_URL, PHP_URL_PATH)) . '">Ce que voient les membres</a></p><p><a href="/">Voir le site</a></p>');
}

/** A CSV file for a spreadsheet: separated by « ; », with the mark Excel needs, and no cell it could run as a formula. */
function equipe_csv(string $nom, array $entetes, array $lignes): never {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    $flux = fopen('php://output', 'w');
    fwrite($flux, "\u{feff}");
    foreach ([$entetes, ...$lignes] as $ligne) {
        fputcsv($flux, array_map(static fn(mixed $v): string => preg_match('~^[=+\-@\t\r]~', (string) $v) ? "'" . $v : (string) $v, $ligne), ';', '"', '');
    }
    exit;
}
