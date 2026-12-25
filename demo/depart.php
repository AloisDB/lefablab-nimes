<?php
// Example data of the online demonstration (demo/service.js), made once in each visitor's browser with the tool's own
// rules. Everybody is invented and named « Exemple »; machines, prices, trainings and hours are the tool's own start.
require_once __DIR__ . '/../lib/comptes.php';
require_once __DIR__ . '/../lib/resa/outils.php';
require_once __DIR__ . '/../config.php';

const EQUIPE = 'Équipe';
$ouvrir = static fn(int $jours = 0): resa => new resa(new base(DATA_DIR, static fn(): int => time() + $jours * 86400),
    ['reserver' => RESERVER_URL, 'donnees' => DONNEES_SITE]);

// Nobody knows these passwords, not even this browser: /demo/entrer.php opens the doors.
$secret = bin2hex(random_bytes(16));
$comptes = new comptes(DATA_DIR);
$comptes->accepter($comptes->inviter('equipe', 'Équipe (démonstration)', 'admin'), $secret, $secret);

$resa = $ouvrir();
$hash = password_hash($secret, PASSWORD_DEFAULT);
$membres = [];
foreach (['Camille' => ['decoupe-laser', 'impression-3d'], 'Sacha' => ['electroportatif', 'machines-bois', 'cnc-bois'],
    'Dominique' => ['impression-3d'], 'Noa' => [], 'Maxime' => [], 'Alix' => []] as $prenom => $formations) {
    $membres[$prenom] = $resa->base->inserer('membres', ['prenom' => $prenom, 'nom' => 'Exemple', 'hash' => $hash,
        'email' => strtolower($prenom) . '@example.org', 'cree' => date('Y-m-d H:i', time() - 40 * 86400), 'vu' => $resa->base->maintenant(),
        // Alix has not joined yet: the team has something to do.
        'adhesion_fin' => $prenom === 'Alix' ? null : date('Y-m-d', time() + 200 * 86400)]);
    $resa->membres->habiliter($membres[$prenom], $formations, EQUIPE);
}

$resa->seances->synchroniser();  // sessions and closures first: no booking falls on them

/** Books the first of the coming open days that takes it, $rang days later: this must work on any day of the year. */
$reserver = static function (resa $resa, string $prenom, string $machine, string $de, string $a, int $rang = 0) use ($membres): void {
    foreach (array_slice(array_keys(array_filter($resa->planning->jours($resa->planning->machine($machine)))), $rang) as $jour) {
        try {
            $resa->base->transaction(fn() => $resa->planning->reserver($membres[$prenom], $machine, "$jour $de", "$jour $a", EQUIPE));
        } catch (resa_exception) {
            continue;  // a session, a time already gone, or somebody else
        }
        return;
    }
};
$passe = $ouvrir(-12);  // as if the bookings had been made twelve days ago: some are over and wait for their payment
$reserver($passe, 'Camille', 'laser', '10:00', '12:00');
$reserver($passe, 'Sacha', 'scie-sur-table', '14:00', '17:00');
$reserver($resa, 'Camille', 'bambu-p2s', '10:00', '13:00');
$reserver($resa, 'Dominique', 'bambu-a1-1', '10:00', '12:30');
$reserver($resa, 'Sacha', 'raboteuse-degauchisseuse', '14:00', '16:00');
$reserver($resa, 'Camille', 'laser', '14:00', '16:00', 1);

/** @param string[] $prenoms */
$inscrire = static function (array $seance, array $prenoms) use ($resa, $membres): void {
    foreach ($prenoms as $prenom) {
        try {
            $resa->seances->inscrire($membres[$prenom], $seance['id']);
        } catch (resa_exception) {
            // Full, or not for this member.
        }
    }
};
// The smallest session is full, to show its waiting list; nobody is at two sessions on the same day.
$parJour = [];
foreach ($resa->seances->aVenir() as $seance) {
    $parJour[substr($seance['debut'], 0, 10)] ??= $seance;
}
uasort($parJour, static fn(array $a, array $b): int => ($a['places'] ?? 99) <=> ($b['places'] ?? 99));
foreach (array_values($parJour) as $i => $seance) {
    $inscrire($seance, [['Sacha', 'Dominique', 'Noa', 'Maxime'], ['Dominique', 'Noa'], ['Maxime']][$i] ?? []);
}
$resa->base->ecrire('DELETE FROM courriers');  // only what the visitor does writes the e-mails they read
