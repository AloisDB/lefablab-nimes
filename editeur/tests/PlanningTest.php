<?php
// Machine time: the rules the FabLab gave on 14 December 2026 (people at once, trainings, five printers), opening
// hours, closures, cleaning, cancellations and the e-mail to those who wait.
require_once __DIR__ . '/ResaOutils.php';

final class PlanningTest extends ResaOutils {
    public function test_laser_une_personne_formee_a_la_fois(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $cyr = $this->membre('Cyr');
        $this->refuse('Formation à suivre avant de réserver cette machine : Découpe laser', fn() => $this->reserver($cyr, 'laser', '14:00', '15:00'));
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->refuse('déjà réservée', fn() => $this->reserver($bob, 'laser', '14:30', '15:30'));
        $this->refuse('Vous avez déjà réservé', fn() => $this->reserver($ana, 'laser', '14:30', '15:30'));
        $this->reserver($bob, 'laser', '15:00', '16:00');
        $this->assertCount(2, $this->resa->planning->duJour(self::MARDI));
    }

    public function test_atelier_bois_cinq_personnes_au_plus(): void {
        $formes = ['electroportatif', 'machines-bois', 'cnc-bois'];
        $m = array_map(fn(string $p): int => $this->membre($p, $formes), ['A', 'B', 'C', 'D', 'E', 'F']);
        $this->reserver($m[0], 'scie-sur-table', '14:00', '16:00');
        $this->refuse('déjà réservée', fn() => $this->reserver($m[1], 'scie-sur-table', '15:00', '17:00'));
        $this->reserver($m[1], 'scie-a-ruban', '14:00', '16:00');
        $this->reserver($m[2], 'cnc-bois', '14:00', '16:00');
        $this->reserver($m[3], 'etabli', '14:00', '16:00');
        $this->reserver($m[4], 'etabli', '15:00', '16:00');
        // Five people from 15:00: nobody else, on any machine, cleaning time (30 min) included.
        $this->refuse('5 personnes au plus', fn() => $this->reserver($m[5], 'raboteuse-degauchisseuse', '15:00', '15:30'));
        $this->refuse('5 personnes au plus', fn() => $this->reserver($m[5], 'etabli', '16:00', '17:00'));
        // On the shared bench alone, it says how many people it takes.
        $this->resa->catalogue->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '', 'nettoyage' => '30']);
        foreach ([$m[0], $m[1], $m[2]] as $id) {
            $this->reserver($id, 'etabli', '15:00', '16:00');
        }
        $this->refuse('Complet sur ce créneau : 5 personnes au plus', fn() => $this->reserver($m[5], 'etabli', '15:00', '16:00'));
        $this->reserver($m[5], 'raboteuse-degauchisseuse', '14:00', '14:30');
        // The bench is full, not the workshop: without a limit of its own, its other machines still take people.
        $this->reserver($m[4], 'raboteuse-degauchisseuse', '15:00', '16:00');
    }

    public function test_les_places_qui_restent_sur_une_machine_a_plusieurs(): void {
        $formes = ['electroportatif', 'machines-bois'];
        $m = array_map(fn(string $p): int => $this->membre($p, $formes), ['A', 'B', 'C', 'D']);
        foreach ([$m[0], $m[1], $m[2]] as $id) {
            $this->reserver($id, 'etabli', '10:00', '11:00');
        }
        $this->reserver($m[0], 'scie-a-ruban', '14:00', '15:00');
        $restantes = fn(int $moi): array => array_column($this->resa->planning->demiHeures($this->resa->planning->machine('etabli'), self::MARDI, $moi), 'restantes', 'debut');
        $vues = $restantes($m[3]);
        $this->assertSame([2, 2, 2, 5], array_map(static fn(string $h): int => $vues[self::MARDI . " $h"], ['10:00', '10:30', '11:00', '11:30']), 'Cleaning time included');
        $this->assertSame(4, $vues[self::MARDI . ' 14:00'], 'Somebody at a saw is one of the five people of the workshop');
        $this->assertSame(3, $restantes($m[0])[self::MARDI . ' 10:00'], 'Without oneself');
        $this->reserver($m[0], 'scie-a-ruban', '16:00', '17:00');
        $this->assertSame(4, $restantes($m[3])[self::MARDI . ' 15:30'], 'Its own cleaning runs into the next booking');
    }

    public function test_atelier_bois_trois_formations(): void {
        $id = $this->membre('Ana', ['electroportatif']);
        $this->reserver($id, 'etabli', '14:00', '15:00');
        $this->refuse('scie sur table et scie à ruban', fn() => $this->reserver($id, 'scie-a-ruban', '14:00', '15:00'));
        $this->refuse('CNC bois', fn() => $this->reserver($id, 'cnc-bois', '14:00', '15:00'));
        $this->refuse('Formation à suivre', fn() => $this->reserver($id, 'raboteuse-degauchisseuse', '14:00', '15:00'));
        // Each machine of the workshop asks for its own training, and for that one only.
        foreach (['etabli' => ['electroportatif'], 'raboteuse-degauchisseuse' => ['machines-bois'], 'scie-sur-table' => ['machines-bois'],
            'scie-a-ruban' => ['machines-bois'], 'cnc-bois' => ['cnc-bois']] as $machine => $formations) {
            $this->assertSame($formations, array_column($this->resa->planning->machine($machine)['formations'], 'id'), $machine);
        }
    }

    public function test_scies_et_cnc_bois_une_personne_a_la_fois(): void {
        $formes = ['electroportatif', 'machines-bois', 'cnc-bois'];
        [$ana, $bob] = [$this->membre('Ana', $formes), $this->membre('Bob', $formes)];
        foreach (['scie-sur-table', 'scie-a-ruban', 'cnc-bois'] as $machine) {
            $this->assertSame(1, $this->resa->planning->machine($machine)['places'], $machine);
            $this->reserver($ana, $machine, '14:00', '15:00');
            $this->refuse('déjà réservée', fn() => $this->reserver($bob, $machine, '14:30', '15:00'));
        }
    }

    public function test_une_personne_sur_deux_machines_du_bois_ne_compte_qu_une_fois(): void {
        $formes = ['electroportatif', 'machines-bois', 'cnc-bois'];
        $m = array_map(fn(string $p): int => $this->membre($p, $formes), ['A', 'B', 'C', 'D', 'E', 'F']);
        foreach ([$m[0], $m[1], $m[2], $m[3]] as $id) {
            $this->reserver($id, 'etabli', '14:00', '16:00');
        }
        $this->reserver($m[0], 'scie-sur-table', '14:00', '16:00');  // A on a second machine: still four people
        $this->reserver($m[4], 'etabli', '14:00', '16:00');           // so the fifth comes in
        $this->refuse('5 personnes au plus', fn() => $this->reserver($m[5], 'scie-a-ruban', '14:00', '15:00'));
    }

    public function test_les_inscrits_d_une_seance_comptent_dans_les_personnes_de_l_atelier(): void {
        $p = $this->resa->planning;
        $m = array_map(fn(string $n): int => $this->membre($n, ['electroportatif']), ['A', 'B', 'C', 'D', 'E', 'F']);
        $seance = ['code' => '#MEN2027', 'date' => self::MARDI, 'debut' => '14:00', 'fin' => '16:00', 'places' => 4];
        $this->publier(['bois' => $seance, 'laser' => ['date' => self::MARDI, 'debut' => '16:00', 'fin' => '18:00']]);
        foreach (array_slice($m, 0, 5) as $id) {
            $this->resa->seances->inscrire($id, 'bois', true);  // the fifth waits: not in the workshop
        }
        $this->resa->seances->inscrire($m[0], 'laser');  // in another space
        $this->reserver($m[4], 'etabli', '14:00', '15:00');
        foreach (['', 'Anthony'] as $par) {
            $this->refuse('est complet sur ce créneau : 5 personnes au plus', fn() => $this->reserver($m[5], 'etabli', '14:00', '15:00', self::MARDI, $par));
        }
        $this->assertSame('complet', array_column($p->demiHeures($p->machine('etabli'), self::MARDI), 'etat', 'debut')[self::MARDI . ' 14:30']);
        $this->reserver($m[0], 'etabli', '14:00', '15:00');  // of the session and at the bench: one person
        $personnes = static fn(string $de, string $a): int => $p->personnes('bois', self::MARDI . " $de", self::MARDI . " $a");
        $this->assertSame([0, 5, 4, 0], [$personnes('13:30', '14:00'), $personnes('14:00', '14:30'), $personnes('15:30', '16:00'), $personnes('16:00', '16:30')]);
        $this->reserver($m[5], 'etabli', '16:00', '17:00');
        // Somebody of the session who gives their place back makes room, once those who wait for it are not taking it.
        $p->prevenir($m[5], 'etabli', self::MARDI . ' 14:30');
        $this->resa->seances->desinscrire($m[1], 'bois');  // the fifth, already at the bench, takes the place
        $this->assertSame(4, $personnes('14:00', '14:30'));
        $p->alerterEspace();
        $p->alerterEspace();
        $this->assertSame(['Créneau libéré : Établi et outillage électroportatif, ' . resa_jour(self::MARDI)], array_slice($this->courriers('F'), 1));
        // Only bookings can be cancelled from the planning: a limit under the session's own people names none of them.
        $this->resa->catalogue->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '2', 'nettoyage' => '30']);
        $this->assertSame([], $p->depassements('bois'));
        $this->resa->catalogue->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '5', 'nettoyage' => '30']);
        // Cancelled, or without a time: nobody is there.
        foreach ([['statut' => 'annule'], ['debut' => '', 'fin' => '']] as $autre) {
            $this->publier(['bois' => $autre + $seance]);
            $this->assertSame(2, $personnes('14:00', '14:30'));
        }
    }

    public function test_une_seance_ne_compte_plus_dans_l_espace_d_une_machine_retiree(): void {
        $this->publier(['laser' => ['date' => self::MARDI, 'debut' => '16:00', 'fin' => '18:00']]);
        $this->resa->seances->inscrire($this->membre('Ana'), 'laser');
        $espace = $this->resa->planning->machine('laser')['espace_id'];
        $personnes = fn(): int => $this->resa->planning->personnes($espace, self::MARDI . ' 16:00', self::MARDI . ' 18:00');
        $this->assertSame(1, $personnes());
        $this->resa->base->ecrire("UPDATE machines SET etat = 'retiree' WHERE id = 'laser'");
        $this->assertSame(0, $personnes());
    }

    /** The other way round: the workshop is booked first, and registering for the session is not refused. */
    public function test_les_inscrits_venus_apres_les_reservations_se_disent(): void {
        $p = $this->resa->planning;
        $m = array_map(fn(string $n): int => $this->membre($n, ['electroportatif']), ['A', 'B', 'C', 'D', 'E', 'F']);
        $this->publier(['bois' => ['code' => '#MEN2027', 'date' => self::MARDI, 'debut' => '14:00', 'fin' => '16:00', 'places' => 4]]);
        $debuts = [];
        foreach (array_slice($m, 0, 4) as $id) {
            $debuts[$this->reserver($id, 'etabli', '14:00', '15:00')] = self::MARDI . ' 14:00';
        }
        $this->reserver($m[0], 'etabli', '16:00', '17:00');  // once the session is over
        $this->resa->seances->inscrire($m[0], 'bois');  // already at the bench
        $this->resa->seances->inscrire($m[4], 'bois');
        $this->assertSame([], $p->prisesEnTrop(), 'Five people');
        $this->resa->seances->inscrire($m[5], 'bois');
        $this->assertSame($debuts, $p->prisesEnTrop(), 'Six');
        $this->allerA(self::MARDI . ' 15:00');
        $this->assertSame([], $p->prisesEnTrop(), 'Over');
        $this->allerA(self::LUNDI);
        $this->resa->seances->desinscrire($m[5], 'bois');
        $this->assertSame([], $p->prisesEnTrop());
        // Too many by the bookings alone: depassements() says it, not this.
        $this->resa->catalogue->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '3', 'nettoyage' => '30']);
        $this->resa->seances->desinscrire($m[4], 'bois');
        $this->assertSame([], $p->prisesEnTrop());
        $this->assertCount(1, $p->depassements('bois'));
    }

    public function test_les_inscrits_en_trop_pendant_le_nettoyage_se_disent(): void {
        $p = $this->resa->planning;
        $m = array_map(fn(string $n): int => $this->membre($n, ['electroportatif']), ['A', 'B', 'C', 'D', 'E', 'F']);
        $this->publier(['bois' => ['code' => '#MEN2027', 'date' => self::MARDI, 'debut' => '15:00', 'fin' => '17:00', 'places' => 4]]);
        $debuts = [];
        foreach (array_slice($m, 0, 5) as $id) {
            $debuts[$this->reserver($id, 'etabli', '14:00', '15:00')] = self::MARDI . ' 14:00';
        }
        $this->assertSame([], $p->prisesEnTrop());
        $this->resa->seances->inscrire($m[5], 'bois');
        $this->assertSame(6, $p->personnes('bois', self::MARDI . ' 15:00', self::MARDI . ' 15:30'), 'What the planning shows');
        $this->assertSame($debuts, $p->prisesEnTrop());
        // The place is free again when the session starts.
        $this->resa->catalogue->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '5', 'nettoyage' => '0']);
        $this->assertSame([], $p->prisesEnTrop());
    }

    public function test_cinq_imprimantes_une_personne_chacune(): void {
        $imprimantes = ['bambu-p2s', 'bambu-a1-1', 'bambu-a1-2', 'bambu-a1-3', 'bambu-a1-mini'];
        foreach ($imprimantes as $i => $imprimante) {
            $this->reserver($this->membre("M$i", ['impression-3d']), $imprimante, '14:00', '18:00');
        }
        $autre = $this->membre('Autre', ['impression-3d']);
        foreach ($imprimantes as $imprimante) {
            $this->refuse('déjà réservée', fn() => $this->reserver($autre, $imprimante, '17:30', '18:00'));
        }
    }

    public function test_adhesion_a_jour_le_jour_de_la_reservation(): void {
        $id = $this->membre('Ana', ['decoupe-laser'], ['adhesion_fin' => '2027-01-06']);
        $this->reserver($id, 'laser', '14:00', '15:00', '2027-01-06');
        $this->refuse('se termine avant cette date', fn() => $this->reserver($id, 'laser', '14:00', '15:00', '2027-01-07'));
        $sans = $this->membre('Bob', ['decoupe-laser'], ['adhesion_fin' => null]);
        $this->refuse('n’est pas à jour', fn() => $this->reserver($sans, 'laser', '14:00', '15:00'));
        $suspendu = $this->membre('Cyr', ['decoupe-laser'], ['suspendu' => 1]);
        $this->refuse('suspendu', fn() => $this->reserver($suspendu, 'laser', '14:00', '15:00'));
    }

    public function test_heures_d_ouverture_nettoyage_et_fermetures(): void {
        $id = $this->membre('Ana', ['decoupe-laser', 'electroportatif']);
        foreach ([['12:30', '14:30', self::MARDI], ['18:00', '19:00', self::MARDI], ['14:00', '15:00', '2027-01-04']] as [$de, $a, $jour]) {
            $this->refuse('heures d’ouverture', fn() => $this->reserver($id, 'laser', $de, $a, $jour === '2027-01-04' ? '2027-01-10' : $jour));
        }
        $this->reserver($id, 'laser', '17:00', '18:00');
        // The workshop's cleaning is done before closing time.
        $this->refuse('nettoyage avant la fermeture', fn() => $this->reserver($id, 'etabli', '17:00', '18:00'));
        $this->reserver($id, 'etabli', '16:30', '17:30');
        $this->refuse('l’heure ou à la demi-heure', fn() => $this->reserver($id, 'laser', '14:10', '15:00'));
        $this->refuse('déjà passé', fn() => $this->reserver($id, 'laser', '10:00', '11:00', '2026-12-30'));
        $this->refuse('pas encore ouvert', fn() => $this->reserver($id, 'laser', '10:00', '11:00', '2027-06-01'));

        $this->assertSame(1, $this->resa->catalogue->fermer('machine:laser', '2027-01-05 16:00', '2027-01-06 12:00', 'Entretien', true));
        $laser = $this->resa->planning->machine('laser');
        $this->assertSame([['2027-01-05 10:00', '2027-01-05 13:00'], ['2027-01-05 14:00', '2027-01-05 16:00']], $this->resa->planning->plages($laser, self::MARDI));
        $this->assertSame([['2027-01-06 12:00', '2027-01-06 13:00'], ['2027-01-06 14:00', '2027-01-06 18:00']], $this->resa->planning->plages($laser, '2027-01-06'));
        $this->assertContains('Réservation annulée : Découpe laser 160 W, ' . resa_jour(self::MARDI), $this->courriers('Ana'));
    }

    public function test_nettoyage_bloque_la_machine_pour_les_autres_pas_pour_soi(): void {
        $ana = $this->membre('Ana', ['machines-bois']);
        $bob = $this->membre('Bob', ['machines-bois']);
        $this->reserver($ana, 'scie-a-ruban', '14:00', '15:00');
        $this->refuse('déjà réservée', fn() => $this->reserver($bob, 'scie-a-ruban', '15:00', '16:00'));
        $this->reserver($ana, 'scie-a-ruban', '15:00', '15:30');
        $this->reserver($bob, 'scie-a-ruban', '16:00', '17:00');
    }

    public function test_delai_du_club_entreprises(): void {
        $club = $this->resa->base->inserer('structures', ['nom' => 'Entreprise']);
        $id = $this->membre('Ana', ['decoupe-laser'], ['structure_id' => $club]);
        $this->refuse("réservez au moins 48\u{a0}h à l’avance.", fn() => $this->reserver($id, 'laser', '14:00', '15:00'));
        $this->reserver($id, 'laser', '14:00', '15:00', '2027-01-06');
    }

    public function test_demi_heures_trop_proches_ou_a_soi(): void {
        $p = $this->resa->planning;
        $club = $this->resa->base->inserer('structures', ['nom' => 'Entreprise']);
        $ana = $this->membre('Ana', ['decoupe-laser'], ['structure_id' => $club]);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $laser = $p->machine('laser');
        $membre = $this->resa->membres->trouver($ana);
        // Monday 9:00: forty-eight hours later is Wednesday 9:00.
        $this->assertSame([self::MARDI . ' 10:00', '2027-01-06 10:00', self::MARDI . ' 10:00'],
            [$p->prochain($laser), $p->prochain($laser, 14, $membre), $p->prochain($laser, 14, $this->resa->membres->trouver($bob))]);
        $this->assertSame(['tard'], array_values(array_unique(array_column($p->demiHeures($laser, self::MARDI, 0, $membre), 'etat'))));
        $this->reserver($ana, 'laser', '14:00', '15:00', self::MARDI, 'Anthony');
        $this->reserver($bob, 'laser', '15:00', '16:00');
        $etats = fn(?array $qui, int $moi = 0): array => array_intersect_key(array_column($p->demiHeures($laser, self::MARDI, $moi, $qui), 'etat', 'debut'),
            array_flip([self::MARDI . ' 14:30', self::MARDI . ' 15:00', self::MARDI . ' 16:00']));
        $this->assertSame(['moi', 'tard', 'tard'], array_values($etats($membre)));
        $this->assertSame(['complet', 'moi', 'libre'], array_values($etats($this->resa->membres->trouver($bob))));
        $this->assertSame(['moi', 'complet', 'libre'], array_values($etats(null, $ana)), 'Without the member, no notice');
        $this->assertSame(['complet', 'complet', 'libre'], array_values($etats(null)));
        $this->refuse('déjà à vous', fn() => $p->prevenir($bob, 'laser', self::MARDI . ' 15:00'));
        $this->refuse('ne peut plus être réservé', fn() => $p->prevenir($ana, 'laser', self::MARDI . ' 15:00'));
        $this->assertSame([], $p->alertes($bob));
        // The general notice is everybody's, known or not.
        $this->resa->catalogue->regler(['preavis' => '26'] + $this->resa->catalogue->regles());
        $this->assertSame(self::MARDI . ' 11:00', $p->prochain($laser));
        $this->allerA(self::MARDI . ' 15:10');
        $this->assertSame(['passe', 'passe', 'tard'], array_values($etats(null, $ana)));
    }

    public function test_horaires_qui_se_touchent_une_seule_plage(): void {
        $this->resa->catalogue->ouvrir(null, 2, null, '13:00', '14:00');
        $laser = $this->resa->planning->machine('laser');
        $this->assertSame([[self::MARDI . ' 10:00', self::MARDI . ' 18:00']], $this->resa->planning->plages($laser, self::MARDI));
        $this->assertCount(2, $this->resa->planning->plages($laser, '2027-01-06'));
        $ana = $this->membre('Ana', ['decoupe-laser', 'machines-bois']);
        $this->reserver($ana, 'laser', '12:00', '15:00');
        // The workshop is cleaned before closing time, not at each join.
        $this->reserver($ana, 'scie-a-ruban', '12:30', '13:30');
        $this->refuse('nettoyage avant la fermeture', fn() => $this->reserver($ana, 'scie-a-ruban', '17:00', '18:00'));
        // A closure in the middle still cuts it.
        $this->resa->catalogue->fermer('machine:laser', self::MARDI . ' 16:00', self::MARDI . ' 16:40', '', false);
        $debuts = array_column($this->resa->planning->demiHeures($laser, self::MARDI), 'debut');
        $this->assertSame([self::MARDI . ' 15:30', self::MARDI . ' 17:00'], array_values(array_filter($debuts, static fn(string $t): bool => $t >= self::MARDI . ' 15:30'
            && $t <= self::MARDI . ' 17:00')), 'Starts stay on the half hour');
    }

    public function test_une_seance_occupe_les_machines_de_sa_formation(): void {
        $p = $this->resa->planning;
        [$ana, $bob] = [$this->membre('Ana', ['decoupe-laser', 'impression-3d']), $this->membre('Bob', ['decoupe-laser'])];
        $deja = $this->reserver($bob, 'laser', '15:00', '15:30');
        $seance = ['date' => self::MARDI, 'debut' => '14:00', 'fin' => '16:00'];
        $this->publier(['laser' => $seance]);
        $this->assertNull($p->une($deja)['annulee'], 'What was booked before is kept');
        foreach (['', 'Anthony'] as $par) {
            $this->refuse('Une séance occupe cette machine', fn() => $this->reserver($ana, 'laser', '15:30', '16:30', self::MARDI, $par));
        }
        $this->refuse('« Initiation à la découpe laser », ' . resa_jour(self::MARDI) . " à 14\u{a0}h.", fn() => $this->reserver($ana, 'laser', '13:00', '14:30', self::MARDI, 'Anthony'));
        $laser = $p->machine('laser');
        $this->assertSame([[self::MARDI . ' 10:00', self::MARDI . ' 13:00'], [self::MARDI . ' 16:00', self::MARDI . ' 18:00']], $p->plages($laser, self::MARDI));
        $this->reserver($ana, 'bambu-p2s', '14:00', '16:00');
        $this->reserver($ana, 'laser', '16:00', '17:00');
        $this->resa->planning->annuler($p->deMembre($ana)[1]['id'], $ana);
        // Neither cancelled, postponed, without a time, out of the agenda, nor of another training.
        foreach ([['statut' => 'annule'], ['statut' => 'reporte'], ['debut' => '', 'fin' => ''], ['code' => '#MEN2027'], ['code' => '']] as $i => $autre) {
            $this->publier(['laser' => $autre + $seance]);
            $this->assertCount(2, $p->plages($laser, self::MARDI), "Cas $i");
        }
        $this->publier(['laser' => ['statut' => 'a-confirmer'] + $seance]);
        $this->refuse('Une séance occupe', fn() => $this->reserver($ana, 'laser', '14:00', '14:30'));
        $this->publier([]);
        $this->reserver($ana, 'laser', '14:00', '14:30');
        // In the workshop, the cleaning is done before the session too.
        $this->publier(['bois' => ['code' => '#MEN2027'] + $seance]);
        $forme = $this->membre('Cyr', ['machines-bois', 'electroportatif']);
        foreach (['', 'Anthony'] as $par) {
            $this->refuse('Une séance occupe', fn() => $this->reserver($forme, 'scie-a-ruban', '13:00', '14:00', self::MARDI, $par));
        }
        $this->reserver($forme, 'scie-a-ruban', '12:30', '13:30', self::MARDI, 'Anthony');
        $this->reserver($forme, 'etabli', '14:00', '15:00');
    }

    public function test_presence_notee_une_fois_commencee(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $id = $this->reserver($ana, 'laser', '14:00', '16:00');
        $p = $this->resa->planning;
        $this->refuse('pas encore commencé', fn() => $p->noterPresence($id, true));
        $this->allerA(self::MARDI . ' 14:00');
        foreach ([[true, 1], [false, 0], [null, null]] as [$venu, $attendu]) {
            $p->noterPresence($id, $venu);
            $this->assertSame($attendu, $p->une($id)['presence']);
        }
        $p->annuler($id, null);
        $this->refuse('annulée', fn() => $p->noterPresence($id, true));
        $this->refuse('introuvable', fn() => $p->noterPresence(999, true));
    }

    public function test_limite_abaissee_les_depassements_sont_dits(): void {
        $c = $this->resa->catalogue;
        $p = $this->resa->planning;
        $m = array_map(fn(string $n): int => $this->membre($n, ['electroportatif', 'decoupe-laser']), ['A', 'B', 'C', 'D', 'E']);
        foreach ($m as $id) {
            $this->reserver($id, 'etabli', '14:00', '15:00');
        }
        $this->reserver($m[0], 'etabli', '15:00', '15:30');
        $this->reserver($m[1], 'etabli', '10:00', '11:00', '2027-01-06');
        $this->reserver($m[0], 'laser', '14:30', '15:30', '2027-01-07');
        $this->assertSame([], $p->depassements('bois'));
        $c->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '3', 'nettoyage' => '30']);
        // One stretch, cleaning included (A stays until 15:30 and the others leave at 15:30), whatever happens within it.
        $this->assertSame([['jour' => self::MARDI, 'heure' => '14:00', 'nom' => 'Atelier bois', 'personnes' => 5, 'limite' => 3]], $p->depassements('bois'));
        $c->machine('etabli', ['places' => '4', 'formations' => []] + $p->machine('etabli'));
        $this->assertSame([['Atelier bois', 3], ['Établi et outillage électroportatif', 4]], array_map(static fn(array $d): array => [$d['nom'], $d['limite']], $p->depassements('bois')));
        // A machine that comes from another space brings its bookings.
        $c->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '1', 'nettoyage' => '30']);
        $this->reserver($m[1], 'etabli', '14:00', '15:00', '2027-01-07');
        $c->machine('laser', ['espace_id' => 'bois', 'formations' => []] + $p->machine('laser'));
        $this->assertContains(['jour' => '2027-01-07', 'heure' => '14:30', 'nom' => 'Atelier bois', 'personnes' => 2, 'limite' => 1], $p->depassements('bois'));
        $this->allerA('2027-01-07 15:40');  // B's cleaning is done, A is alone
        $this->assertSame([], $p->depassements('bois'));
    }

    public function test_compte_efface_pendant_qu_il_occupe_sa_place(): void {
        $formes = ['electroportatif'];
        $m = array_map(fn(string $n): int => $this->membre($n, $formes), ['A', 'B', 'C', 'D', 'E', 'F']);
        $ids = array_map(fn(int $id): int => $this->reserver($id, 'etabli', '14:00', '16:00'), array_slice($m, 0, 5));
        $this->allerA(self::MARDI . ' 14:10');
        foreach ([0, 1] as $i) {
            $this->resa->reglements->regler($ids[$i], 'regle');
            $this->resa->supprimerMembre($m[$i], true);
        }
        $jour = $this->resa->planning->duJour(self::MARDI);
        $this->assertSame([null, 'Compte', 'effacé', '', ''], [$jour[0]['membre_id'], $jour[0]['prenom'], $jour[0]['nom'], $jour[0]['email'], $jour[0]['telephone']]);
        $this->refuse('5 personnes au plus', fn() => $this->reserver($m[5], 'etabli', '14:30', '15:30'));
        $this->resa->planning->annuler($ids[0], null, 'essai');
        $this->assertSame(0, $this->resa->base->valeur('SELECT count(*) FROM courriers WHERE destinataire = ?', ['']), 'Nobody left to write to');
        $this->reserver($m[5], 'etabli', '14:30', '15:30');
    }

    public function test_l_etat_de_la_machine_suit_la_reservation(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->assertSame('ouverte', $this->resa->planning->deMembre($ana)[0]['etat_machine']);
        $this->resa->catalogue->machine('laser', ['etat' => 'panne', 'formations' => []] + $this->resa->planning->machine('laser'));
        $this->assertSame(['panne', 'panne'], [$this->resa->planning->deMembre($ana)[0]['etat_machine'], $this->resa->planning->duJour(self::MARDI)[0]['etat_machine']]);
    }

    public function test_l_equipe_reserve_hors_horaires_mais_jamais_au_dela_des_places(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $this->reserver($ana, 'laser', '19:00', '21:00', self::MARDI, 'Anthony');
        $this->refuse('déjà réservée', fn() => $this->reserver($bob, 'laser', '20:00', '21:00', self::MARDI, 'Anthony'));
        $this->refuse('Formation à suivre', fn() => $this->reserver($this->membre('Cyr'), 'laser', '10:00', '11:00', self::MARDI, 'Anthony'));
    }

    public function test_l_equipe_ne_reserve_pas_une_machine_en_panne_fermee_ou_retiree(): void {
        $ana = $this->membre('Ana', ['decoupe-laser', 'impression-3d']);
        $p = $this->resa->planning;
        $this->refuse('pas ouverte à la réservation', fn() => $this->reserver($ana, 'snapmaker', '14:00', '15:00', self::MARDI, 'Anthony'));
        $this->resa->catalogue->machine('laser', ['etat' => 'panne', 'formations' => ['decoupe-laser']] + $p->machine('laser'));
        $this->refuse('en panne', fn() => $this->reserver($ana, 'laser', '14:00', '15:00', self::MARDI, 'Anthony'));
        // A machine that has bookings is kept, « retirée », when the team removes it.
        $this->reserver($ana, 'bambu-a1-1', '10:00', '11:00');
        $this->resa->catalogue->supprimerMachine('bambu-a1-1');
        $this->assertSame('retiree', $p->machine('bambu-a1-1')['etat']);
        $this->refuse('plus au FabLab', fn() => $this->reserver($ana, 'bambu-a1-1', '14:00', '15:00', self::MARDI, 'Anthony'));
    }

    public function test_annulation_et_creneau_libere(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $id = $this->reserver($ana, 'laser', '14:00', '16:00');
        $this->refuse('n’est pas complet', fn() => $this->resa->planning->prevenir($bob, 'laser', self::MARDI . ' 10:00'));
        $this->resa->planning->prevenir($bob, 'laser', self::MARDI . ' 15:00');
        $this->refuse('introuvable', fn() => $this->resa->planning->annuler($id, $bob));
        $this->resa->planning->annuler($id, $ana);
        $this->assertSame(['Créneau libéré : Découpe laser 160 W, ' . resa_jour(self::MARDI)], $this->courriers('Bob'));
        $this->assertSame([], $this->resa->planning->alertes($bob));
        $corps = $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['bob@example.org']);
        $this->assertStringContainsString(resa_jour(self::MARDI) . " à 15\u{a0}h\n", $corps);
        $this->assertStringContainsString(self::RESERVER . 'machine.php?id=laser&jour=' . self::MARDI . "&debut=15:00#titre-fin\n", $corps, 'It opens the half hour');
        $this->reserver($bob, 'laser', '14:00', '16:00');
        $this->allerA(self::MARDI . ' 14:05');
        $this->refuse('déjà commencé', fn() => $this->resa->planning->annuler($this->resa->planning->deMembre($bob)[0]['id'], $bob));
    }

    public function test_une_annulation_ecrit_une_fois_a_qui_attend_plusieurs_heures(): void {
        $p = $this->resa->planning;
        [$ana, $bob, $cyr] = array_map(fn(string $n): int => $this->membre($n, ['decoupe-laser', 'impression-3d']), ['Ana', 'Bob', 'Cyr']);
        $id = $this->reserver($ana, 'laser', '14:00', '17:00');
        $this->reserver($ana, 'laser', '17:00', '18:00');
        foreach (['16:30', '14:30', '14:00', '15:00', '17:30', '15:30', '16:00'] as $heure) {
            $p->prevenir($bob, 'laser', self::MARDI . " $heure");
        }
        $p->prevenir($cyr, 'laser', self::MARDI . ' 16:00');
        $p->annuler($id, $ana);
        $this->assertSame([1, 1], [count($this->courriers('Bob')), count($this->courriers('Cyr'))]);
        $corps = $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['bob@example.org']);
        $this->assertStringContainsString("à 14\u{a0}h, 14\u{a0}h\u{a0}30, 15\u{a0}h, 15\u{a0}h\u{a0}30, 16\u{a0}h et 16\u{a0}h\u{a0}30\n", $corps);
        $this->assertStringContainsString('&debut=14:00#titre-fin', $corps);
        $this->assertSame([self::MARDI . ' 17:30'], array_column($p->alertes($bob), 'debut'), 'Still taken: still waited for');
    }

    /** The upkeep: an alert goes with its e-mail, or stays. */
    public function test_un_courrier_qui_ne_s_ecrit_pas_garde_les_alertes(): void {
        $p = $this->resa->planning;
        [$ana, $bob] = [$this->membre('Ana', ['decoupe-laser']), $this->membre('Bob', ['decoupe-laser'])];
        $id = $this->reserver($ana, 'laser', '14:00', '15:00');
        foreach (['14:00', '14:30'] as $heure) {
            $p->prevenir($bob, 'laser', self::MARDI . " $heure");
        }
        $this->resa->base->ecrire('DELETE FROM reservations WHERE id = ?', [$id]);
        $this->resa->base->ecrire("CREATE TRIGGER plein BEFORE INSERT ON courriers BEGIN SELECT RAISE(ABORT, 'disque plein'); END");
        try {
            $p->alerterEspace();
            $this->fail('The e-mail cannot be written');
        } catch (resa_exception) {
            $this->assertCount(2, $p->alertes($bob));
        }
        $this->resa->base->ecrire('DROP TRIGGER plein');
        $p->alerterEspace();
        $this->assertSame([[], 1], [$p->alertes($bob), count($this->courriers('Bob'))]);
    }

    public function test_demi_heures_et_fins_proposees(): void {
        $ana = $this->membre('Ana', ['machines-bois']);
        $bob = $this->membre('Bob', ['machines-bois']);
        $this->reserver($ana, 'scie-sur-table', '15:00', '16:00');
        $scie = $this->resa->planning->machine('scie-sur-table');
        $etats = array_column($this->resa->planning->demiHeures($scie, self::MARDI, $bob), 'etat', 'debut');
        $this->assertSame('libre', $etats[self::MARDI . ' 14:00']);
        $this->assertSame('complet', $etats[self::MARDI . ' 14:30']);  // its cleaning would run over Ana's booking
        $this->assertSame('complet', $etats[self::MARDI . ' 16:00']);  // Ana cleans until 16:30
        $this->assertSame('libre', $etats[self::MARDI . ' 16:30']);
        $this->assertArrayNotHasKey(self::MARDI . ' 17:30', $etats);
        $membre = $this->resa->membres->trouver($bob);
        $this->assertSame([self::MARDI . ' 14:30'], $this->resa->planning->fins($membre, $scie, self::MARDI . ' 14:00'));
        $this->assertSame([self::MARDI . ' 17:00', self::MARDI . ' 17:30'], $this->resa->planning->fins($membre, $scie, self::MARDI . ' 16:30'));
    }

    public function test_ferme_les_jours_feries_sauf_si_l_equipe_en_decide_autrement(): void {
        foreach (['2027-01-01', '2027-03-29', '2027-05-01', '2027-05-06', '2027-05-08', '2027-05-17', '2027-07-14', '2027-08-15', '2027-11-01',
            '2027-11-11', '2027-12-25', '2026-12-25', '2028-04-17'] as $ferie) {
            $this->assertTrue(resa_ferie($ferie), $ferie);
        }
        foreach (['2027-01-02', '2027-03-30', '2027-04-30', '2027-05-07', '2027-08-16', '2027-11-02', '2027-11-12', '2027-12-24', '2027-12-26'] as $ouvre) {
            $this->assertFalse(resa_ferie($ouvre), $ouvre);
        }
        $laser = $this->resa->planning->machine('laser');
        $this->assertSame([], $this->resa->planning->plages($laser, '2027-07-14'));
        $this->resa->catalogue->regler(['feries' => '0'] + $this->resa->catalogue->regles());
        $this->assertCount(2, $this->resa->planning->plages($laser, '2027-07-14'));
    }

    /** Times are the wall clock: the two nights of the year when it changes count like the others. */
    public function test_nuits_du_changement_d_heure(): void {
        $this->assertSame('2027-03-28 02:00', resa_plus('2027-03-28 01:30', 30));
        $this->assertSame('2027-03-27 23:30', resa_plus('2027-03-28 00:00', -30));
        $this->assertSame('2027-01-06 00:30', resa_plus('2027-01-05 24:00', 30));
        foreach ([['2027-03-27 18:00', '2027-03-28 10:00'], ['2027-10-30 18:00', '2027-10-31 10:00'], ['2027-01-05 18:00', '2027-01-06 10:00']] as [$de, $a]) {
            $this->assertSame(16 * 60, resa_minutes($de, $a), $de);
        }
        $this->resa->catalogue->ouvrir('decoupe-laser', 7, null, '00:00', '23:30');
        foreach (['2027-03-28', '2027-10-31', '2027-02-07'] as $dimanche) {
            $this->assertCount(47, $this->resa->planning->demiHeures($this->resa->planning->machine('laser'), $dimanche), $dimanche);
        }
    }

    public function test_plusieurs_jours_par_l_equipe_et_fin_a_minuit(): void {
        $ana = $this->membre('Ana', ['impression-3d']);
        $bob = $this->membre('Bob', ['impression-3d']);
        $this->resa->planning->reserver($ana, 'bambu-p2s', '2027-01-05 17:00', '2027-01-07 11:00', 'Anthony');
        $this->refuse('déjà réservée', fn() => $this->reserver($bob, 'bambu-p2s', '10:00', '11:00', '2027-01-06'));
        $this->refuse('déjà réservée', fn() => $this->reserver($bob, 'bambu-p2s', '10:30', '11:30', '2027-01-07'));
        $this->reserver($bob, 'bambu-p2s', '11:00', '12:00', '2027-01-07');
        foreach (['2027-01-04' => 0, '2027-01-05' => 1, '2027-01-06' => 1, '2027-01-07' => 2, '2027-01-08' => 0] as $jour => $n) {
            $this->assertCount($n, $this->resa->planning->duJour($jour), $jour);
        }
        $this->refuse('7 jours au plus', fn() => $this->resa->planning->reserver($ana, 'bambu-a1-1', '2027-01-05 17:00', '2027-01-13 11:00', 'Anthony'));
        // A closure of whole days ends at midnight: the next day is untouched.
        $this->resa->catalogue->fermer('espace:decoupe-laser', '2027-01-12 00:00', '2027-01-12 24:00', '', false);
        $laser = $this->resa->planning->machine('laser');
        $this->assertSame([], $this->resa->planning->plages($laser, '2027-01-12'));
        $this->assertCount(2, $this->resa->planning->plages($laser, '2027-01-13'));
        $this->assertCount(2, $this->resa->planning->plages($this->resa->planning->machine('bambu-p2s'), '2027-01-12'));
    }

    public function test_reservations_a_venir_limitees_par_personne(): void {
        $this->resa->catalogue->regler(['max_a_venir' => '1'] + $this->resa->catalogue->regles());
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $id = $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->refuse('Vous avez déjà une réservation à venir, le maximum : annulez-la depuis votre compte pour en prendre une autre.',
            fn() => $this->reserver($ana, 'laser', '16:00', '17:00'));
        $this->resa->planning->annuler($id, $ana);
        $this->reserver($ana, 'laser', '16:00', '17:00');
        $this->resa->catalogue->regler(['max_a_venir' => '2'] + $this->resa->catalogue->regles());
        $this->reserver($ana, 'laser', '17:00', '18:00');
        $this->refuse('Vous avez déjà 2 réservations à venir, le maximum : annulez-en une depuis votre compte pour en prendre une autre.',
            fn() => $this->reserver($ana, 'laser', '14:00', '15:00'));
    }

    /** Bookings, cancellations and closures at random (always the same ones), counted again without the tool's own rules. */
    public function test_jamais_trop_de_monde_apres_des_centaines_d_actions(): void {
        mt_srand(20270105);
        $au = static fn(array $quoi): mixed => $quoi[mt_rand(0, count($quoi) - 1)];
        $membres = array_map(fn(int $i): int => $this->membre("M$i", ['electroportatif', 'machines-bois', 'cnc-bois', 'decoupe-laser', 'impression-3d']), range(1, 9));
        $machines = ['etabli', 'etabli', 'etabli', 'raboteuse-degauchisseuse', 'scie-sur-table', 'scie-a-ruban', 'cnc-bois', 'laser', 'bambu-p2s'];
        $jours = [self::MARDI, '2027-01-06', '2027-01-07'];
        $faits = ['reserver' => 0, 'annuler' => 0, 'fermer' => 0];
        for ($i = 0; $i < 600; $i++) {
            $jour = $au($jours);
            $de = mt_rand(20, 34);
            $heure = static fn(int $n): string => sprintf('%02d:%s', intdiv($n, 2), $n % 2 ? '30' : '00');
            $quoi = $i % 60 === 59 ? 'fermer' : (mt_rand(1, 5) === 1 ? 'annuler' : 'reserver');
            try {
                match ($quoi) {
                    'reserver' => $this->reserver($au($membres), $au($machines), $heure($de), $heure($de + mt_rand(1, 6)), $jour, mt_rand(1, 4) === 1 ? 'Anthony' : ''),
                    'annuler' => $this->resa->planning->annuler((int) $this->resa->base->valeur('SELECT id FROM reservations WHERE annulee IS NULL ORDER BY (id * 7919) % 101 LIMIT 1'), null),
                    'fermer' => $this->resa->catalogue->fermer('machine:' . $au($machines), "$jour " . $heure($de), "$jour " . $heure($de + 1), '', true),
                };
                $faits[$quoi]++;
            } catch (resa_exception) {
                // A refusal is an answer too.
            }
            if ($i % 100 === 99) {
                $this->assertSame([], $this->tropDeMonde($jours), "Après $i actions");
            }
        }
        $this->assertGreaterThan(5, min($faits), 'Every kind of action took place');
    }

    /** Every five minutes of these days: more people than a machine or a space takes, counted from the tables alone. */
    private function tropDeMonde(array $jours): array {
        $b = $this->resa->base;
        $limites = array_merge($b->lire('SELECT id, places AS n FROM machines'), $b->lire('SELECT id, personnes AS n FROM espaces WHERE personnes IS NOT NULL'));
        $limites = array_column($limites, 'n', 'id');
        $presents = [];
        foreach ($b->lire('SELECT r.membre_id, r.machine_id, m.espace_id, r.debut, r.fin, e.nettoyage FROM reservations r JOIN machines m ON m.id = r.machine_id
            JOIN espaces e ON e.id = m.espace_id WHERE r.annulee IS NULL') as $r) {
            for ($t = strtotime("$r[debut] UTC"); $t < strtotime("$r[fin] UTC") + 60 * $r['nettoyage']; $t += 300) {
                foreach (array_unique([$r['machine_id'], $r['espace_id']]) as $lieu) {
                    $presents[$lieu][$t][$r['membre_id']] = true;
                }
            }
        }
        $trop = [];
        foreach ($presents as $lieu => $instants) {
            foreach ($instants as $t => $qui) {
                if (count($qui) > ($limites[$lieu] ?? PHP_INT_MAX)) {
                    $trop[] = "$lieu " . gmdate('Y-m-d H:i', $t);
                }
            }
        }
        return $trop;
    }
}
