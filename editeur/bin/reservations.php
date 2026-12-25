<?php
// Upkeep of the bookings from the server's command line, run as the site's PHP user (owner of the database):
//   sudo -u lefablab-web php /srv/lefablab/editeur/bin/reservations.php entretien
//   sudo -u lefablab-web php /srv/lefablab/editeur/bin/reservations.php copier <fichier>
// "entretien" runs every two minutes (/etc/cron.d/lefablab-reservations, written by installer.sh): the agenda's
// sessions, the data past its time, the free places and hours somebody waits for, the waiting e-mails. It says nothing
// when all is well. "copier" writes one consistent copy of the database, readable by its owner only, for the nightly
// backup (outils/sauvegarde.sh).
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/resa/porte.php';

if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "✗ Lancer avec le compte PHP du site, pas root : sudo -u lefablab-web php " . $argv[0] . " …\n");
    exit(1);
}
umask(0077);
try {
    if (($argv[1] ?? '') === 'entretien') {
        $resa = resa::ouvrir();  // copies the agenda's sessions when the site was published again
        $resa->purger();
        porte::nettoyer();
        session::nettoyer();  // the editor's, in /admin/
        $resa->seances->rattraper();
        $resa->planning->alerterEspace();
        $resa->courriers->envoyer();  // last: a mail server that does not answer holds nothing else up
    } elseif (($argv[1] ?? '') === 'copier' && ($argv[2] ?? '') !== '') {
        (new base(DATA_DIR))->copier($argv[2]);
    } else {
        fwrite(STDERR, "Usage : php reservations.php entretien\n        php reservations.php copier <fichier qui n'existe pas encore>\n");
        exit(2);
    }
} catch (\RuntimeException $e) {  // resa_exception, or the database's own (PDOException)
    fwrite(STDERR, '✗ Réservations : ' . $e->getMessage() . "\n");
    exit(1);
}
