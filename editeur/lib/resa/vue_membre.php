<?php
// Frame of the members' pages (/reserver/), and their prices in words.
require_once __DIR__ . '/composants.php';

/** Where to join or renew: the site's own page, whose button leads to HelloAsso. */
const LIEN_ADHESION = '/adherer/';

/** @param string $actif Page of the menu this one belongs to. */
function membre_debut(string $titre, string $actif = '', string $chapo = '', string $surtitre = 'Réservations'): void {
    $connecte = porte::membre() !== null;
    $menu = ['./' => 'Machines', 'seances.php' => 'Formations et ateliers'] + ($connecte ? ['compte.php' => 'Mon compte']
        : ['connexion.php' => 'Se connecter', 'inscription.php' => 'Créer un compte']);
    cadre_debut($titre, $surtitre, $chapo, $menu, $actif, $connecte ? bouton('deconnexion.php', 'Se déconnecter', [], 'lien') : '',
        'Réserver une machine,<br>une formation, un atelier');
}

function membre_fin(): void {
    cadre_fin('<p>Une question sur une réservation ? <a href="/contact/">Écrivez au FabLab</a>.</p>'
        . '<p><a href="/confidentialite/">Vos données</a> · <a href="/">Retour au site</a></p>');
}

/** On the pages where nothing else says it: a suspended member learns it before choosing a time. */
function suspendu(?array $membre): string {
    return empty($membre['suspendu']) ? '' : '<p class="note note--alerte">Votre compte est suspendu : <a href="/contact/">contactez l’équipe du FabLab</a>.</p>';
}

/** The way out of a session, on its page and in the account: what its e-mails say to do. @param string $etat 'inscrit' or 'attente'. */
function rendre_place(array $seance, string $etat, string $precision = ''): string {
    return bouton_confirme('seance.php?id=' . $seance['id'], $etat === 'inscrit' ? 'Je ne peux plus venir' : 'Quitter la liste d’attente',
        'Votre place ira à une autre personne.', 'Rendre ma place', ['action' => 'annuler'], $precision);
}

/** Where a member stands with a session of theirs (seances::deMembre()), coming or past. @param array $formes Their trainings. */
function etat_seance(resa $resa, array $s, array $formes): string {
    $passee = $s['fin'] <= $resa->base->maintenant();
    $apprises = array_column($resa->seances->formations($s), 'id');
    return match (true) {
        $s['statut'] === 'annule' => '<span class="tampon">Annulée</span>',
        $s['statut'] === 'reporte' => '<span class="tampon">Reportée</span>',
        // Once past, a session leaves the agenda by itself: said of the coming ones only.
        !$passee && $s['retiree'] => '<span class="tampon">Retirée de l’agenda</span>',
        !$passee => $s['etat'] === 'inscrit' ? '<span class="ok">Inscrit</span>' : 'Liste d’attente',
        $s['presence'] === 0 => 'Absent',
        $apprises === [] => '',
        array_diff($apprises, array_column($formes, 'id')) !== [] => 'En attente de validation par un référent',
        default => '<span class="ok">Formation validée</span>',
    };
}

/** Price of a booking, made or to come, as its member reads it. @param array $forfaits Their packages (reglements::forfaits()). */
function prix(resa $resa, array $r, array $forfaits = []): string {
    $mode = $r['reglement'] ?? 'a-regler';
    $prix = $r['montant'] ?? $resa->reglements->montant($r);
    return match (true) {
        $mode === 'forfait' => 'décompté de votre forfait',
        $prix === null => 'tarif à l’atelier',
        $prix === 0 => $resa->reglements->compris($r) ? 'compris' : 'gratuit',
        default => resa_euros($prix) . ($mode === 'a-regler' && forfait_pour($forfaits, $r) !== null ? ' ou décompté de votre forfait' : ''),
    };
}

/** Package with enough hours left for this booking, by the rule of reglements::regler(), or null. */
function forfait_pour(array $forfaits, array $r): ?array {
    $jour = substr($r['debut'], 0, 10);
    foreach ($forfaits as $f) {
        if ($f['tarif_id'] === $r['tarif_id'] && $f['du'] <= $jour && ($f['au'] === null || $jour <= $f['au'])
            && $f['reste'] >= resa_minutes($r['debut'], $r['fin'])) {
            return $f;
        }
    }
    return null;
}
