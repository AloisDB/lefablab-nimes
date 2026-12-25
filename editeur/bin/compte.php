<?php
// Accounts of the online editor from the server's command line, run as the site's PHP user (owner of the accounts):
//   sudo -u lefablab-web php /srv/lefablab/editeur/bin/compte.php inviter <id> "<Prénom Nom>" [admin|equipe|editeur|accueil]
//   sudo -u lefablab-web php /srv/lefablab/editeur/bin/compte.php retirer <id>
//   sudo -u lefablab-web php /srv/lefablab/editeur/bin/compte.php liste
// "inviter" prints a one-time link (7 days) where the member chooses the password. On an existing account it prints
// a new link instead: the way back in when the last administrator has lost the password.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/comptes.php';

if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "✗ Lancer avec le compte PHP du site, pas root : sudo -u lefablab-web php " . $argv[0] . " …\n");
    exit(1);
}
$comptes = new comptes(DATA_DIR);
$args = array_slice($argv, 2);
try {
    switch ($argv[1] ?? '') {
        case 'inviter':
            $id = comptes::identifiant($args[0] ?? '');
            $existant = $comptes->trouver($id);
            $jeton = $existant === null ? $comptes->inviter($id, $args[1] ?? '', $args[2] ?? 'editeur') : $comptes->nouveauLien($id);
            echo $existant === null ? "Compte « $id » créé." : "Compte « $id » déjà existant : nouveau lien.",
                " Lien d'invitation, à usage unique, valable 7 jours :\n", EDITEUR_URL, 'invitation.php?jeton=', $jeton, "\n";
            break;
        case 'retirer':
            $comptes->retirer(comptes::identifiant($args[0] ?? ''));
            echo "Compte retiré : son accès à l'éditeur est coupé.\n";
            break;
        case 'liste':
            foreach ($comptes->liste() as $compte) {
                echo $compte['id'], "\t", $compte['role'], "\t", $compte['nom'], "\t", $comptes->etat($compte), "\n";
            }
            break;
        default:
            fwrite(STDERR, "Usage : php compte.php inviter <identifiant> \"<Prénom Nom>\" [admin|equipe|editeur|accueil]\n"
                . "        php compte.php retirer <identifiant>\n        php compte.php liste\n");
            exit(2);
    }
} catch (comptes_exception $e) {
    fwrite(STDERR, '✗ ' . $e->getMessage() . "\n");
    exit(1);
}
