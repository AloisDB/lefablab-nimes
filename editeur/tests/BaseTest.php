<?php
// The database file itself (opened by several visitors at once, locked, full, copied) and the words of dates and prices.
require_once __DIR__ . '/ResaOutils.php';

final class BaseTest extends ResaOutils {
    private const EN_PANNE = 'inaccessibles pour le moment';

    public function test_premiere_ouverture_par_plusieurs_visiteurs(): void {
        for ($i = 0; $i < 3; $i++) {
            $this->dossier = dossier_temporaire();
            $this->assertSame(array_fill(0, 6, '16'), $this->ensemble(array_fill(0, 6, 'echo $resa->base->valeur("SELECT count(*) FROM machines");')));
            $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dossier . '/' . base::FICHIER)), -4));
        }
    }

    public function test_base_occupee_ou_disque_plein(): void {
        $journal = (string) ini_set('error_log', $this->dossier . '/journal');
        $autre = $this->ouvrir();
        $autre->base->lire('PRAGMA busy_timeout = 10');
        $this->resa->base->transaction(function () use ($autre): void {
            $this->resa->base->regler('essai', '1');
            $this->refuse(self::EN_PANNE, fn() => $autre->base->transaction(fn() => $autre->base->regler('essai', '2')));
            $this->refuse(self::EN_PANNE, fn() => $autre->base->regler('essai', '2'));
            $this->assertSame('', $autre->base->reglage('essai'), 'Reading goes on, without the change under way');
        });
        $autre->base->transaction(fn() => $autre->base->regler('essai', '3'));
        $this->assertSame('3', $this->resa->base->reglage('essai'));

        $this->resa->base->lire('PRAGMA max_page_count = ' . $this->resa->base->valeur('PRAGMA page_count'));
        $this->refuse(self::EN_PANNE, fn() => $this->resa->base->transaction(function (): void {
            for ($i = 0; $i < 500; $i++) {
                $this->resa->courriers->ecrire('a@example.org', 'Sujet', str_repeat('x', 5000));
            }
        }));
        $this->assertStringContainsString('full', (string) file_get_contents($this->dossier . '/journal'), 'The log tells the real trouble');
        ini_set('error_log', $journal);
        $this->assertSame([], $this->resa->courriers->attente());
        $this->resa->base->transaction(fn() => $this->resa->base->regler('essai', '4'));
        $this->assertSame('4', $autre->base->reglage('essai'));
    }

    public function test_dossier_de_donnees_impossible_a_creer(): void {
        $journal = (string) ini_set('error_log', $this->dossier . '/journal');
        touch($this->dossier . '/fichier');
        $this->refuse(self::EN_PANNE, fn() => new base($this->dossier . '/fichier/donnees'));
        ini_set('error_log', $journal);
        $this->assertStringContainsString($this->dossier . '/fichier/donnees cannot be created', (string) file_get_contents($this->dossier . '/journal'));
    }

    public function test_copie_de_sauvegarde(): void {
        $this->membre('Ana', ['decoupe-laser']);
        $this->resa->base->copier($this->dossier . '/copie.sqlite');
        $copie = new PDO('sqlite:' . $this->dossier . '/copie.sqlite');
        $this->assertSame(['ana@example.org', 'ok'], [$copie->query('SELECT email FROM membres')->fetchColumn(), $copie->query('PRAGMA integrity_check')->fetchColumn()]);
    }

    /** Version 1 first had bookings without their price, which had to belong to somebody. */
    public function test_une_base_de_la_premiere_forme_est_mise_a_niveau(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $passee = ['membre_id' => $ana, 'machine_id' => 'laser', 'debut' => '2026-12-17 14:00', 'fin' => '2026-12-17 16:00', 'annulee' => null, 'par' => 'Anthony',
            'presence' => 1, 'reglement' => 'regle', 'montant' => 5000, 'forfait_id' => null, 'cree' => '2026-12-10 10:00'];
        $ancienne = new PDO('sqlite:' . $this->dossier . '/' . base::FICHIER);
        $ancienne->exec("DROP TABLE reservations;
            CREATE TABLE reservations (
              id INTEGER PRIMARY KEY,
              membre_id INTEGER NOT NULL REFERENCES membres (id) ON DELETE CASCADE,
              machine_id TEXT NOT NULL REFERENCES machines (id),
              debut TEXT NOT NULL,
              fin TEXT NOT NULL,
              annulee TEXT,
              par TEXT NOT NULL DEFAULT '',
              presence INTEGER,
              reglement TEXT NOT NULL DEFAULT 'a-regler' CHECK (reglement IN ('a-regler', 'regle', 'forfait', 'gratuit')),
              montant INTEGER,
              forfait_id INTEGER REFERENCES forfaits (id) ON DELETE SET NULL,
              cree TEXT NOT NULL,
              CHECK (debut < fin)
            );
            CREATE INDEX reservations_machine ON reservations (machine_id, debut);
            CREATE INDEX reservations_membre ON reservations (membre_id, debut);
            PRAGMA user_version = 1;");
        $this->resa->base->inserer('reservations', $passee);
        $venir = $this->resa->base->inserer('reservations', ['membre_id' => $ana, 'machine_id' => 'laser', 'debut' => self::MARDI . ' 14:00', 'fin' => self::MARDI . ' 16:00', 'cree' => '2026-12-20 10:00']);
        unset($ancienne);

        $this->assertSame(array_fill(0, 4, '2'), $this->ensemble(array_fill(0, 4, 'echo $resa->base->valeur("SELECT count(*) FROM reservations");')), 'Once, by several visitors');
        $this->resa = $this->ouvrir();
        $base = $this->resa->base;
        $this->assertSame($passee, array_intersect_key($base->ligne('SELECT * FROM reservations WHERE debut < ?', ['2027']), $passee));
        $forme = 'SELECT name FROM sqlite_master WHERE sql IS NOT NULL ORDER BY name';
        $neuve = new base(dossier_temporaire());
        $this->assertSame($neuve->lire($forme), $base->lire($forme));
        $this->assertSame($neuve->lire('PRAGMA table_info(reservations)'), $base->lire('PRAGMA table_info(reservations)'));
        $this->assertSame(['ok', []], [$base->valeur('PRAGMA integrity_check'), $base->lire('PRAGMA foreign_key_check')]);
        // What failed on it: the planning, an account, booking, cancelling, erasing a member.
        $this->assertCount(1, $this->resa->planning->duJour(self::MARDI));
        $this->assertCount(1, $this->resa->planning->deMembre($ana));
        $this->assertCount(1, $this->resa->planning->deMembre($ana, true));
        $this->reserver($ana, 'laser', '16:00', '17:00');
        $this->resa->planning->annuler($venir, $ana);
        $this->resa->supprimerMembre($ana);
        $this->assertSame([['membre_id' => null, 'montant' => 5000]], $base->lire('SELECT membre_id, montant FROM reservations'));
    }

    /** The command itself, as the server runs it, on today's clock; no e-mail leaves (courriers::local()). */
    private function entretenir(): void {
        $p = proc_open([PHP_BINARY, __DIR__ . '/../bin/reservations.php', 'entretien'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux, null,
            ['EDITEUR_DONNEES' => $this->dossier, 'EDITEUR_CONTENU' => $this->dossier, 'EDITEUR_SITE_DIR' => $this->dossier, 'PATH' => (string) getenv('PATH')]);
        $this->assertSame(['', 0], [stream_get_contents($tuyaux[1]), proc_close($p)]);
    }

    public function test_l_entretien_donne_ce_qui_s_est_libere(): void {
        $base = $this->resa->base;
        $this->t = time() + 3600;
        $ana = $this->membre('Ana', ['decoupe-laser'], ['adhesion_fin' => '2099-12-31']);
        $libre = $this->resa->planning->prochain($this->resa->planning->machine('laser'), 60);
        $base->inserer('alertes', ['membre_id' => $ana, 'machine_id' => 'laser', 'debut' => $libre]);
        $base->inserer('seances', ['id' => 'essai', 'titre' => 'Essai', 'debut' => '2099-01-06 10:00', 'fin' => '2099-01-06 12:00', 'places' => 1, 'membres' => 0]);
        $base->inserer('inscriptions', ['seance_id' => 'essai', 'membre_id' => $ana, 'etat' => 'attente', 'rang' => 1, 'cree' => $base->maintenant()]);
        $this->entretenir();
        $attendus = ['Une place s’est libérée : Essai', 'Créneau libéré : Découpe laser 160 W, ' . resa_jour($libre)];
        $this->assertSame($attendus, $this->courriers('Ana'));
        $this->entretenir();
        $this->assertSame($attendus, $this->courriers('Ana'), 'Told once');
    }

    public function test_l_entretien_de_la_nuit_garde_ce_qui_a_ete_paye(): void {
        // Somebody gone for years, who had paid once.
        $parti = $this->membre('Parti', ['decoupe-laser'], ['cree' => '2020-01-07 10:00', 'vu' => '2020-01-07', 'adhesion_fin' => '2020-12-31']);
        foreach (['regle', 'a-regler'] as $i => $reglement) {
            $this->resa->base->inserer('reservations', ['membre_id' => $parti, 'machine_id' => 'laser', 'debut' => "2020-01-0" . (7 + $i) . ' 10:00',
                'fin' => '2020-01-0' . (7 + $i) . ' 11:00', 'cree' => '2020-01-07 09:00', 'tarif_id' => 'laser', 'heure' => 2500, 'reglement' => $reglement,
                'montant' => $reglement === 'regle' ? 2500 : null]);
        }
        $this->entretenir();
        $this->assertNull($this->resa->membres->trouver($parti));
        $this->assertSame([['membre_id' => null, 'montant' => 2500]], $this->resa->base->lire('SELECT membre_id, montant FROM reservations'));
    }

    public function test_jours_heures_durees_et_prix_en_francais(): void {
        $this->assertSame('vendredi 1er janvier 2027', resa_jour('2027-01-01', true));
        // Another year than the real one is always said; this year is not.
        $this->assertSame('mardi 5 janvier 1999', resa_jour('1999-01-05'));
        $this->assertStringEndsNotWith(date('Y'), resa_jour(date('Y') . '-07-14'));
        $this->assertSame(['aujourd’hui', 'demain'], [resa_bientot('2027-03-28 14:00', '2027-03-28'), resa_bientot('2027-11-01', '2027-10-31')]);
        $this->assertSame(["9\u{a0}h", "14\u{a0}h\u{a0}30", "24\u{a0}h"], array_map(resa_heure(...), ['09:00', '2027-01-05 14:30', '2027-01-05 24:00']));
        $this->assertSame(["30\u{a0}min", "2\u{a0}h", "1\u{a0}h\u{a0}05"], array_map(resa_duree(...), [30, 120, 65]));
        $this->assertSame(["12,50\u{a0}€", "25\u{a0}€", "1\u{202f}000\u{a0}€"], array_map(resa_euros(...), [1250, 2500, 100000]));
        $this->assertSame(['05/01/2027', ''], [resa_date('2027-01-05 14:00'), resa_date(null)]);
        $this->assertSame(resa_jour('2027-01-05') . ", de 14\u{a0}h à 16\u{a0}h", resa_creneau('2027-01-05 14:00', '2027-01-05 16:00'));
        $this->assertSame([true, false, false, false], array_map(resa_jour_valide(...), ['2028-02-29', '2027-02-29', "2027-01-05\n", null]));
        $this->assertSame([true, false, false], array_map(resa_heure_valide(...), ['23:59', '24:00', '9:00']));
        $this->assertSame('Un deux', resa_ligne(" Un\u{a0}\n\t deux\0 ", 80));
        $this->assertSame('', resa_ligne("\xff", 80), 'Not text');
    }
}
