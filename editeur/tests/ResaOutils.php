<?php
// Common ground of the bookings' tests: a new database on a clock that the test moves, its starting data, and members.
require_once __DIR__ . '/../lib/resa/outils.php';

use PHPUnit\Framework\TestCase;

abstract class ResaOutils extends TestCase {
    protected const RESERVER = 'https://lefablab.fr/reserver/';
    /** A Monday at 9:00: the FabLab opens on Tuesday the 5th. */
    protected const LUNDI = '2027-01-04 09:00';
    protected const MARDI = '2027-01-05';
    protected const MDP = 'une phrase assez longue';

    protected int $t;
    protected string $dossier;
    protected resa $resa;

    protected function setUp(): void {
        $this->dossier = dossier_temporaire();
        $this->allerA(self::LUNDI);
        $this->resa = $this->ouvrir();
    }

    protected function ouvrir(?\Closure $transport = null): resa {
        return new resa(new base($this->dossier, fn(): int => $this->t),
            ['reserver' => self::RESERVER, 'donnees' => $this->dossier . '/reservations.json', 'transport' => $transport]);
    }

    protected function allerA(string $quand): void {
        $this->t = (int) strtotime($quand);
    }

    /** A member up to date until the end of 2027 (unless told otherwise), with these trainings. */
    protected function membre(string $prenom, array $formations = [], array $plus = []): int {
        $id = $this->resa->base->inserer('membres', $plus + ['email' => strtolower($prenom) . '@example.org', 'prenom' => $prenom,
            'nom' => 'Test', 'cree' => $this->resa->base->maintenant(), 'adhesion_fin' => '2027-12-31']);
        $this->resa->membres->habiliter($id, $formations, 'Équipe');
        return $id;
    }

    protected function reserver(int $membre, string $machine, string $de, string $a, string $jour = self::MARDI, string $par = ''): int {
        return $this->resa->planning->reserver($membre, $machine, "$jour $de", "$jour $a", $par);
    }

    /** Publishes these sessions as the site does, and reads them. */
    protected function publier(array $seances, array $fermetures = []): void {
        static $n = 0;
        $defaut = ['titre' => 'Initiation à la découpe laser', 'date' => '2027-01-14', 'debut' => '18:30', 'fin' => '20:30',
            'code' => '#LAS2027', 'places' => 2, 'complet' => false, 'membres' => true, 'statut' => 'confirme'];
        file_put_contents($this->dossier . '/reservations.json', json_encode(['seances' => array_map(static fn(string $id, array $s): array =>
            ['id' => $id] + $s + $defaut, array_keys($seances), $seances), 'fermetures' => $fermetures, 'n' => ++$n]));
        touch($this->dossier . '/reservations.json', $this->t + $n);
        $this->resa->seances->synchroniser();
    }

    protected function refuse(string $attendu, \Closure $faire): void {
        try {
            $faire();
        } catch (resa_exception $e) {
            $this->assertStringContainsString($attendu, $e->getMessage());
            return;
        }
        $this->fail("Aucun refus, alors que « $attendu » était attendu.");
    }

    /** Subjects of the e-mails waiting for this person, oldest first. */
    protected function courriers(string $prenom): array {
        return array_column($this->resa->base->lire('SELECT sujet FROM courriers WHERE destinataire = ? ORDER BY id',
            [strtolower($prenom) . '@example.org']), 'sujet');
    }

    /** Token of the last link sent to this person. */
    protected function jeton(string $prenom): string {
        preg_match_all('~jeton=([0-9a-f]{64})~', implode("\n", array_column($this->resa->base->lire(
            'SELECT corps FROM courriers WHERE destinataire = ? ORDER BY id', [strtolower($prenom) . '@example.org']), 'corps')), $m);
        return end($m[1]) ?: '';
    }

    /**
     * Runs this code in other PHP processes at the same moment, on the same data and the same clock ($resa is ready).
     *
     * @param string[] $codes
     * @return string[] What each one printed.
     */
    protected function ensemble(array $codes): array {
        $dossier = var_export($this->dossier, true);
        $debut = 'date_default_timezone_set("Europe/Paris"); require ' . var_export(__DIR__ . '/../lib/resa/outils.php', true) . ";
            while (!is_file($dossier . '/top')) { usleep(200); }
            \$resa = new resa(new base($dossier, static fn(): int => $this->t), ['donnees' => $dossier . '/reservations.json']);\n";
        $lances = [];
        foreach ($codes as $code) {
            $p = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-r', $debut . $code], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux);
            $lances[] = [$p, $tuyaux[1]];
        }
        usleep(150000);  // all started and waiting
        touch($this->dossier . '/top');
        $sorties = [];
        foreach ($lances as [$p, $tuyau]) {
            $sorties[] = (string) stream_get_contents($tuyau);
            proc_close($p);
        }
        unlink($this->dossier . '/top');
        return $sorties;
    }
}
