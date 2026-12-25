<?php
// The doors of the online demonstration (demo/service.js): opens the team's session, or a member's, without a password,
// or closes the member's (?qui=visiteur). A session already open is kept, with the forms open in another tab. Only in the visitor's own browser, on invented people: never part of what the server receives.
require_once __DIR__ . '/../lib/resa/porte.php';

$equipe = ($_GET['qui'] ?? '') === 'equipe';
// Only the pages with a login form open a session.
$_SERVER['REQUEST_URI'] = parse_url($equipe ? EDITEUR_URL : RESERVER_URL, PHP_URL_PATH) . 'connexion.php';
if ($equipe) {
    session::demarrer();
    if (session::compte() === null) {
        session::connecter((new comptes(DATA_DIR))->trouver('equipe'));
    }
    // The planning, on the first day that has something to show: the FabLab may be closed today.
    $jour = (new base(DATA_DIR))->valeur('SELECT min(substr(debut, 1, 10)) FROM reservations WHERE annulee IS NULL AND debut >= ?', [date('Y-m-d')]);
    header('Location: ' . session::chemin() . 'reservations/' . ($jour === null ? '' : '?jour=' . $jour), true, 303);
    exit;
}
$membre = porte::ouvrir()->membres->parEmail('camille@example.org');
if (($_GET['qui'] ?? '') === 'visiteur') {
    porte::deconnecter();
    porte::aller('./');
}
if ($membre === null) {
    dire('Camille Exemple n’existe plus : son compte ou son adresse a changé. « Tout remettre à zéro » le recrée.', true);
    porte::aller('connexion.php');
}
if ((porte::membre()['id'] ?? null) !== $membre['id']) {
    porte::connecter($membre);
}
porte::aller('compte.php');
