<?php
// Sessions (trainings, workshops) copied from the site's agenda: places never exceeded, waiting list, what is told when
// the agenda changes, attendance and validated trainings.
require_once __DIR__ . '/ResaOutils.php';

final class SeancesTest extends ResaOutils {
    /** Registers these people in order; the ones after the last place join the waiting list. */
    private function remplir(string $seance, int ...$membres): array {
        return array_map(fn(int $m): string => $this->resa->seances->inscrire($m, $seance, true), $membres);
    }

    private function etat(int $membre, string $seance = 'laser'): ?string {
        return $this->resa->seances->inscription($seance, $membre)['etat'] ?? null;
    }

    public function test_jamais_plus_d_inscrits_que_de_places(): void {
        [$ana, $bob, $cyr] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr']);
        $this->publier(['laser' => ['places' => 2]]);
        $s = $this->resa->seances;
        $this->assertSame('inscrit', $s->inscrire($ana, 'laser'));
        $this->refuse('déjà inscrit', fn() => $s->inscrire($ana, 'laser'));
        $this->assertSame(['restantes' => 1, 'complet' => false], $s->places()['laser']);
        $s->inscrire($bob, 'laser');
        // Read by the member, and by the team that registers somebody.
        $this->refuse('Cette séance est complète. Il reste la liste d’attente.', fn() => $s->inscrire($cyr, 'laser'));
        $this->assertNull($this->etat($cyr));
        $this->assertSame('attente', $s->inscrire($cyr, 'laser', true));
        $this->refuse('déjà sur la liste d’attente', fn() => $s->inscrire($cyr, 'laser', true));
        $this->assertSame([2, 1], [$s->une('laser')['inscrits'], $s->une('laser')['attente']]);
        $this->assertSame(['Inscription confirmée : Initiation à la découpe laser'], $this->courriers('Bob'));
        $this->assertSame(['Liste d’attente : Initiation à la découpe laser'], $this->courriers('Cyr'));
        // What the site reads: numbers only, never a name.
        $this->assertSame(['laser' => ['restantes' => 0, 'complet' => true]], $s->places());
    }

    public function test_une_date_a_confirmer_se_dit_dans_les_e_mails(): void {
        [$ana, $bob] = [$this->membre('Ana'), $this->membre('Bob')];
        $this->publier(['laser' => ['statut' => 'a-confirmer']]);
        $this->resa->seances->inscrire($ana, 'laser');
        $this->publier(['laser' => ['statut' => 'confirme']]);
        $this->resa->seances->inscrire($bob, 'laser');
        $corps = fn(string $p): string => $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ? ORDER BY id', [strtolower($p) . '@example.org']);
        $this->assertStringContainsString('(date à confirmer)', $corps('Ana'));
        $this->assertStringNotContainsString('à confirmer', $corps('Bob'));
        $this->publier(['laser' => ['statut' => 'a-confirmer', 'date' => '2027-01-21']]);
        $this->assertStringContainsString('a lieu désormais le ' . resa_jour('2027-01-21') . ' à ' . resa_heure('18:30') . ' (date à confirmer).',
            $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ? ORDER BY id DESC', ['bob@example.org']));
    }

    public function test_liste_d_attente_dans_l_ordre(): void {
        [$ana, $bob, $cyr, $dan, $eli] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr', 'Dan', 'Eli']);
        $this->publier(['laser' => ['places' => 1]]);
        $s = $this->resa->seances;
        $this->assertSame(['inscrit', 'attente', 'attente', 'attente', 'attente'], $this->remplir('laser', $ana, $bob, $cyr, $dan, $eli));
        $this->assertSame([1, 4], [$s->rang('laser', $bob), $s->rang('laser', $eli)]);
        $s->desinscrire($cyr, 'laser');
        $this->assertSame(3, $s->rang('laser', $eli));
        // Bob's membership ended while he waited: he is passed over, and stays on the list.
        $this->resa->base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', ['2027-01-10', $bob]);
        $s->desinscrire($ana, 'laser');
        $this->assertSame([null, 'attente', null, 'inscrit', 'attente'], array_map($this->etat(...), [$ana, $bob, $cyr, $dan, $eli]));
        $this->assertSame('Une place s’est libérée : Initiation à la découpe laser', $this->courriers('Dan')[1]);
        $this->assertCount(1, $this->courriers('Bob'));
        $this->assertCount(1, $this->courriers('Eli'));
        // Coming back after giving one's place back means the end of the list.
        $this->assertSame('attente', $s->inscrire($ana, 'laser', true));
        $this->assertSame(3, $s->rang('laser', $ana));
        $this->assertSame(1, $s->une('laser')['inscrits']);
    }

    public function test_en_attente_puis_de_nouveau_a_jour_on_prend_la_place_restee_libre(): void {
        [$ana, $bob] = [$this->membre('Ana'), $this->membre('Bob')];
        $this->publier(['laser' => ['places' => 1]]);
        $this->remplir('laser', $ana, $bob);
        $this->resa->base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', ['2027-01-10', $bob]);
        $this->resa->seances->desinscrire($ana, 'laser');
        $this->assertSame(1, $this->resa->seances->une('laser')['restantes']);
        $this->refuse('adhérents à jour', fn() => $this->resa->seances->inscrire($bob, 'laser'));
        $this->resa->base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', ['2028-01-10', $bob]);
        $this->assertSame('inscrit', $this->resa->seances->inscrire($bob, 'laser'));
        $this->assertSame(0, $this->resa->seances->une('laser')['restantes']);
    }

    public function test_le_menage_du_jour_donne_la_place_restee_libre(): void {
        [$ana, $bob, $cyr] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr']);
        $this->publier(['laser' => ['places' => 1]]);
        $s = $this->resa->seances;
        $this->remplir('laser', $ana, $bob, $cyr);
        $empecher = fn(int $n) => $this->resa->base->ecrire('UPDATE membres SET suspendu = ? WHERE id <> ?', [$n, $ana]);
        $empecher(1);
        $s->desinscrire($ana, 'laser');
        $s->rattraper();
        $this->assertSame(['attente', 'attente', 1], [$this->etat($bob), $this->etat($cyr), $s->une('laser')['restantes']], 'Still held back');
        $empecher(0);
        $s->rattraper();
        $s->rattraper();
        $this->assertSame(['inscrit', 'attente'], [$this->etat($bob), $this->etat($cyr)], 'The first one, and no more than the places');
        $this->assertSame(['Une place s’est libérée : Initiation à la découpe laser'], array_slice($this->courriers('Bob'), 1));
        $this->assertCount(1, $this->courriers('Cyr'));
    }

    public function test_l_agenda_ajoute_des_places_ou_coche_complet(): void {
        [$ana, $bob, $cyr] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr']);
        $this->publier(['laser' => ['places' => 1]]);
        $this->remplir('laser', $ana, $bob);
        $this->publier(['laser' => ['places' => 5, 'complet' => true]]);
        $this->assertSame('attente', $this->etat($bob), 'Full by hand: nobody moves up');
        $this->refuse('complète', fn() => $this->resa->seances->inscrire($cyr, 'laser'));
        $this->assertTrue($this->resa->seances->places()['laser']['complet']);
        $this->publier(['laser' => ['places' => 5]]);
        $this->assertSame('inscrit', $this->etat($bob));
        $this->assertSame('inscrit', $this->resa->seances->inscrire($cyr, 'laser'));
        // Fewer places than people: nobody is thrown out, nobody else comes in.
        $this->publier(['laser' => ['places' => 2]]);
        $this->assertSame([3, 0, true], [$this->resa->seances->une('laser')['inscrits'], $this->resa->seances->une('laser')['restantes'], $this->resa->seances->une('laser')['pleine']]);
        $this->resa->seances->desinscrire($cyr, 'laser');
        $this->refuse('complète', fn() => $this->resa->seances->inscrire($cyr, 'laser'));
        // No limit at all.
        $this->publier(['laser' => ['places' => null]]);
        $this->assertSame(['restantes' => null, 'complet' => false], $this->resa->seances->places()['laser']);
    }

    public function test_annulee_reportee_deplacee_on_previent_une_fois(): void {
        $ana = $this->membre('Ana');
        $bob = $this->membre('Bob');
        $this->publier(['laser' => ['places' => 1]]);
        $this->remplir('laser', $ana, $bob);
        foreach ([['Nouvel horaire', ['date' => '2027-01-21']], ['Nouvel horaire', ['date' => '2027-01-21', 'debut' => '18:00']],
            ['Séance reportée', ['date' => '2027-01-21', 'debut' => '18:00', 'statut' => 'reporte']],
            ['Séance confirmée', ['date' => '2027-01-21', 'debut' => '18:00']],
            ['Séance annulée', ['date' => '2027-01-21', 'debut' => '18:00', 'statut' => 'annule']]] as $i => [$sujet, $seance]) {
            $this->publier(['laser' => ['places' => 1] + $seance]);
            $this->publier(['laser' => ['places' => 1, 'titre' => 'Initiation  à la découpe laser'] + $seance]);
            $this->resa->seances->synchroniser();
            foreach (['Ana', 'Bob'] as $p) {
                $this->assertCount($i + 2, $this->courriers($p), "$sujet, $p");
                $this->assertSame("$sujet : Initiation à la découpe laser", $this->courriers($p)[$i + 1]);
            }
            // Who only waits has no registration to keep nor to cancel.
            [$inscrite, $enAttente] = array_map(fn(string $p): string => $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ? ORDER BY id DESC', ["$p@example.org"]), ['ana', 'bob']);
            $this->assertStringNotContainsString('liste d’attente', $inscrite);
            $this->assertStringNotContainsString('inscription', $enAttente);
            if ($sujet !== 'Séance annulée') {
                $this->assertStringContainsString('Votre inscription est gardée', $inscrite);
                $this->assertStringContainsString('Vous restez sur la liste d’attente', $enAttente);
                $this->assertSame($sujet !== 'Séance reportée', str_contains($enAttente, 'quittez-la depuis votre compte'));
            }
        }
        $this->refuse('plus ouverte', fn() => $this->resa->seances->inscrire($this->membre('Cyr'), 'laser'));
        $this->assertSame([], $this->resa->seances->aVenir());
        $this->assertCount(1, $this->resa->seances->aVenir(true), 'The team still sees who was registered');
        // A place given back in a cancelled session promotes nobody.
        $this->resa->seances->desinscrire($ana, 'laser');
        $this->assertSame('attente', $this->etat($bob));
    }

    public function test_seances_d_une_periode(): void {
        [$ana, $bob, $cyr] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr']);
        $this->publier(['laser' => ['places' => 2], 'matin' => ['debut' => '10:00', 'fin' => '12:00'], 'sans-heure' => ['date' => '2027-01-15', 'debut' => '', 'fin' => ''],
            'annulee' => ['statut' => 'annule'], 'reportee' => ['statut' => 'reporte'], 'retiree' => []]);
        $this->publier(['laser' => ['places' => 2], 'matin' => ['debut' => '10:00', 'fin' => '12:00'], 'sans-heure' => ['date' => '2027-01-15', 'debut' => '', 'fin' => ''],
            'annulee' => ['statut' => 'annule'], 'reportee' => ['statut' => 'reporte']]);
        $this->remplir('laser', $ana, $bob, $cyr);
        $s = $this->resa->seances;
        $ids = static fn(string $du, string $au): array => array_column($s->entre($du, $au), 'id');
        $this->assertSame([['matin', 'laser'], ['matin', 'laser', 'sans-heure'], [], ['sans-heure']],
            [$ids('2027-01-14', '2027-01-14'), $ids('2027-01-14', '2027-01-15'), $ids('2027-01-13', '2027-01-13'), $ids('2027-01-15 10:00', '2027-01-15 12:00')]);
        // From one time to another, as a closure is written: what only touches it is outside.
        $this->assertSame([['laser'], ['matin'], []], [$ids('2027-01-14 12:00', '2027-01-14 24:00'), $ids('2027-01-14 00:00', '2027-01-14 18:30'), $ids('2027-01-14 12:00', '2027-01-14 18:30')]);
        $laser = $s->entre('2027-01-14 18:00', '2027-01-14 19:00')[0];
        $this->assertSame([2, 1, true], [$laser['inscrits'], $laser['attente'], $laser['pleine']]);
    }

    public function test_une_fermeture_du_site_efface_les_alertes_de_ces_jours(): void {
        [$ana, $bob] = [$this->membre('Ana', ['decoupe-laser']), $this->membre('Bob', ['decoupe-laser'])];
        foreach ([self::MARDI, '2027-01-06'] as $jour) {
            $this->reserver($ana, 'laser', '14:00', '15:00', $jour);
            $this->resa->planning->prevenir($bob, 'laser', "$jour 14:00");
        }
        $this->publier([], [['du' => self::MARDI, 'au' => self::MARDI, 'motif' => 'Congés']]);
        $this->assertSame(['2027-01-06 14:00'], array_column($this->resa->planning->alertes($bob), 'debut'));
        $this->assertCount(2, $this->resa->planning->deMembre($ana), 'But cancels no booking');
    }

    public function test_absente_du_fichier_elle_ferme_sans_ecrire_a_personne(): void {
        $ana = $this->membre('Ana');
        $this->publier(['laser' => [], 'bois' => ['code' => '#MEN2027']]);
        $this->resa->seances->inscrire($ana, 'laser');
        $this->publier(['bois' => ['code' => '#MEN2027']]);
        $this->assertCount(1, $this->courriers('Ana'));
        $this->refuse('plus ouverte', fn() => $this->resa->seances->inscrire($this->membre('Bob'), 'laser'));
        $this->assertSame(['bois'], array_keys($this->resa->seances->places()));
        $this->publier(['laser' => [], 'bois' => ['code' => '#MEN2027']]);
        $this->assertCount(1, $this->courriers('Ana'));
        $this->assertSame(['inscrit', 1], [$this->etat($ana), $this->resa->seances->une('laser')['restantes']]);
    }

    public function test_fichier_illisible_ou_deja_lu(): void {
        $ana = $this->membre('Ana');
        $this->publier(['laser' => []], [['du' => '2027-02-01', 'au' => '2027-02-02', 'motif' => 'Congés']]);
        $this->resa->seances->inscrire($ana, 'laser');
        $etat = fn(): array => [$this->resa->base->lire('SELECT * FROM seances'), $this->resa->base->lire('SELECT du, au, motif, origine FROM fermetures')];
        $avant = $etat();
        $this->assertSame([['du' => '2027-02-01 00:00', 'au' => '2027-02-02 24:00', 'motif' => 'Congés', 'origine' => 'site']], $avant[1]);
        $fichier = $this->dossier . '/reservations.json';
        $journal = (string) ini_set('error_log', $this->dossier . '/journal');
        foreach (['{"seances": [', '', 'null', '{"seances": "x"}', '[]'] as $i => $mauvais) {
            file_put_contents($fichier, $mauvais);
            touch($fichier, $this->t + 1000 + $i);
            $this->resa->seances->synchroniser();
            $this->resa->seances->synchroniser();
            $this->assertSame($avant, $etat(), $mauvais);
            $this->assertCount($i + 1, file($this->dossier . '/journal'), 'Each bad file is written down once, whatever the number of pages asked');
        }
        // One that could not even be opened is looked at again: giving back the right to read it does not change its date.
        file_put_contents($fichier, '{"seances": []}');
        touch($fichier, $this->t + 2000);
        chmod($fichier, 0);
        $this->resa->seances->synchroniser();
        chmod($fichier, 0600);
        $this->resa->seances->synchroniser();
        $this->assertSame([[1], []], [array_column($etat()[0], 'retiree'), $etat()[1]]);
        ini_set('error_log', $journal);
        $this->publier(['laser' => []], [['du' => '2027-02-01', 'au' => '2027-02-02', 'motif' => 'Congés']]);
        $this->assertSame($avant, $etat());
        unlink($fichier);
        $this->resa->seances->synchroniser();
        $this->assertSame($avant, $etat(), 'No file: the site is being published');
        // Read once: what the team changes afterwards is not undone by the same file.
        $this->publier(['laser' => []]);
        $this->assertSame([], $etat()[1], 'The closures follow the file');
        $this->resa->base->ecrire('UPDATE seances SET places = 9');
        $this->resa->seances->synchroniser();
        $this->assertSame(9, $this->resa->seances->une('laser')['places']);
        $this->assertCount(1, $this->courriers('Ana'));
    }

    public function test_seances_mal_ecrites_dans_l_agenda(): void {
        $this->publier(['laser' => ['fin' => '17:00', 'places' => 'beaucoup'], 'sans-heure' => ['debut' => '', 'fin' => ''], 'sans-date' => ['date' => '2027-02-30'],
            '../x' => [], 'Majuscule' => []], [['du' => '2027-02-02', 'au' => '2027-02-01'], ['du' => 'x'], 'x']);
        $this->assertSame(['laser', 'sans-heure'], array_column($this->resa->base->lire('SELECT id FROM seances ORDER BY id'), 'id'));
        $this->assertSame(['2027-01-14 23:59', null], [$this->resa->seances->une('laser')['fin'], $this->resa->seances->une('laser')['places']]);
        $this->assertSame([], $this->resa->base->lire('SELECT * FROM fermetures'));
        // Without a published time, the day itself is the limit.
        $ana = $this->membre('Ana');
        $this->allerA('2027-01-14 20:00');
        $this->refuse('passée', fn() => $this->resa->seances->inscrire($ana, 'laser'));
        $this->assertSame('inscrit', $this->resa->seances->inscrire($ana, 'sans-heure'));
        $this->allerA('2027-01-15 00:00');
        $this->refuse('passée', fn() => $this->resa->seances->inscrire($this->membre('Bob'), 'sans-heure'));
    }

    /** One process reads the file while another applies the next one: the older version never comes back. */
    public function test_deux_publications_de_suite(): void {
        $ana = $this->membre('Ana');
        $this->publier(['laser' => []]);
        $this->resa->seances->inscrire($ana, 'laser');
        $ecrire = fn(string $date, int $t) => file_put_contents($this->dossier . '/reservations.json', json_encode(['seances' => [['id' => 'laser', 'titre' => 'Laser',
            'date' => $date, 'debut' => '18:30', 'fin' => '20:30', 'places' => 2, 'membres' => true]]])) && touch($this->dossier . '/reservations.json', $t);
        $ecrire('2027-01-21', $this->t + 5000);
        $this->resa->base->transaction(function () use ($ecrire): void {
            $this->resa->base->regler('verrou', '1');
            $autre = proc_open([PHP_BINARY, '-r', 'date_default_timezone_set("Europe/Paris"); require ' . var_export(__DIR__ . '/../lib/resa/outils.php', true)
                . '; $resa = new resa(new base(' . var_export($this->dossier, true) . ", static fn(): int => $this->t), ['donnees' => " . var_export($this->dossier . '/reservations.json', true)
                . ']); touch(' . var_export($this->dossier . '/pret', true) . '); $resa->seances->synchroniser(); touch(' . var_export($this->dossier . '/fini', true) . ');'], [], $tuyaux);
            for ($i = 0; $i < 200 && !is_file($this->dossier . '/pret'); $i++) {
                usleep(10000);
                clearstatcache();
            }
            usleep(200000);  // it has seen the first file, and waits for the lock
            $ecrire('2027-01-28', $this->t + 6000);
            $this->resa->seances->synchroniser();
            $this->assertIsResource($autre);
        });
        for ($i = 0; $i < 500 && !is_file($this->dossier . '/fini'); $i++) {
            usleep(10000);
            clearstatcache();
        }
        $this->assertFileExists($this->dossier . '/fini');
        $this->resa->seances->synchroniser();
        $this->assertSame('2027-01-28 18:30', $this->resa->seances->une('laser')['debut']);
        $this->assertCount(2, $this->courriers('Ana'), 'Registered, then told of the new date once');
    }

    public function test_qui_peut_s_inscrire_et_jusqu_a_quand(): void {
        $this->publier(['laser' => [], 'ouvert' => ['membres' => false, 'code' => '']]);
        $sans = $this->membre('Ana', [], ['adhesion_fin' => null]);
        $this->refuse('adhérents à jour', fn() => $this->resa->seances->inscrire($sans, 'laser'));
        $this->refuse('adhérents à jour', fn() => $this->resa->seances->inscrire($this->membre('Bob', [], ['adhesion_fin' => '2027-01-13']), 'laser'));
        $this->assertSame('inscrit', $this->resa->seances->inscrire($this->membre('Cyr', [], ['adhesion_fin' => '2027-01-14']), 'laser'));
        $this->assertSame('inscrit', $this->resa->seances->inscrire($sans, 'ouvert'));
        $this->refuse('suspendu', fn() => $this->resa->seances->inscrire($this->membre('Dan', [], ['suspendu' => 1]), 'ouvert'));
        $this->refuse('introuvable', fn() => $this->resa->seances->inscrire($sans, 'inconnue'));
        $this->refuse('pas inscrit', fn() => $this->resa->seances->desinscrire($sans, 'laser'));
        $this->allerA('2027-01-14 18:30');
        $this->refuse('passée', fn() => $this->resa->seances->inscrire($this->membre('Eli'), 'ouvert'));
        $this->refuse('déjà commencé', fn() => $this->resa->seances->desinscrire($sans, 'ouvert'));
        $this->resa->seances->desinscrire($sans, 'ouvert', true);
        $this->assertSame('Inscription annulée : Initiation à la découpe laser', $this->courriers('Ana')[1]);
    }

    public function test_presence_puis_formation_validee_ouvrent_la_machine(): void {
        [$ana, $bob, $cyr, $dan] = array_map(fn(string $p): int => $this->membre($p), ['Ana', 'Bob', 'Cyr', 'Dan']);
        $this->publier(['laser' => ['places' => 3]]);
        $this->remplir('laser', $ana, $bob, $cyr, $dan);
        $s = $this->resa->seances;
        $formation = ['id' => 'decoupe-laser', 'nom' => 'Découpe laser', 'code' => 'LAS'];
        $this->assertSame(['laser'], array_column($s->pourFormation($formation), 'id'));
        $this->assertSame([$formation], $s->formations($s->une('laser')));
        $this->assertSame([], $s->pourFormation(['code' => ''] + $formation));
        // Not before the day, nor for a session that does not take place.
        $emarger = fn() => $s->emarger('laser', [$ana], [$ana], 'Anthony');
        $this->refuse('Les présences se notent à partir du jour de la séance.', $emarger);
        foreach (['annule', 'reporte'] as $statut) {
            $this->publier(['laser' => ['date' => self::MARDI, 'places' => 3, 'statut' => $statut]]);
            $this->allerA(self::MARDI . ' 21:00');
            $this->refuse('Cette séance est annulée ou reportée dans l’agenda : aucune présence à noter.', $emarger);
            $this->allerA(self::LUNDI);
        }
        $this->publier(['laser' => ['places' => 3]]);
        $this->assertSame([null, []], [$s->inscription('laser', $ana)['presence'], $this->resa->membres->habilitations($ana)]);
        $this->allerA('2027-01-14 21:00');
        // Bob came without being ready; Cyr did not come, whatever was ticked; Dan was only waiting.
        $s->emarger('laser', [$ana, $bob, $dan], [$ana, $cyr, $dan], 'Anthony');
        $this->assertSame([1, 1, 0, null], array_map(fn(int $m): ?int => $s->inscription('laser', $m)['presence'], [$ana, $bob, $cyr, $dan]));
        $this->assertSame([['id' => 'decoupe-laser', 'nom' => 'Découpe laser', 'date' => '2027-01-14', 'par' => 'Anthony']], $this->resa->membres->habilitations($ana));
        foreach ([$bob, $cyr, $dan] as $m) {
            $this->refuse('Formation à suivre', fn() => $this->reserver($m, 'laser', '14:00', '15:00', '2027-01-19'));
        }
        $this->reserver($ana, 'laser', '14:00', '15:00', '2027-01-19');
        $this->assertSame(['laser'], array_column($s->passees(), 'id'));
        $this->assertSame(['laser'], array_column($s->deMembre($ana, true), 'id'));
    }

    public function test_une_seance_passee_qui_change_ne_previent_plus_personne(): void {
        $ana = $this->membre('Ana');
        $this->publier(['laser' => []]);
        $this->resa->seances->inscrire($ana, 'laser');
        $avant = $this->courriers('Ana');
        $this->allerA('2027-01-15 09:00');
        $this->publier(['laser' => ['statut' => 'annule']]);
        $this->assertSame($avant, $this->courriers('Ana'));
    }

    public function test_le_code_d_une_seance_de_l_agenda_dit_sa_formation(): void {
        foreach (['#LAS2025' => 'decoupe-laser', '#IMP3D' => 'impression-3d', '#MEN25' => 'machines-bois', '#CNC2025' => 'cnc-bois',
            '#MET26' => 'metallerie'] as $code => $formation) {
            $this->publier(['essai' => ['code' => $code]]);
            $this->assertSame([$formation], array_column($this->resa->seances->formations($this->resa->seances->une('essai')), 'id'), $code);
        }
    }
}
