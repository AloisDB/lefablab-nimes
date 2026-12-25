<?php
// What the team edits: machines added, changed and removed, spaces, trainings, prices, opening hours, closures, rules;
// and the last place, asked by several people at the very same moment.
require_once __DIR__ . '/ResaOutils.php';

final class CatalogueTest extends ResaOutils {
    private const MACHINE = ['nom' => 'Brodeuse n° 1', 'espace_id' => 'flocage', 'places' => '1', 'etat' => 'ouverte', 'tarif_id' => 'laser',
        'note' => '', 'fiche' => 'couture', 'ordre' => '20', 'formations' => ['flocage', 'decoupe-laser', 'flocage']];

    private function formations(string $machine): array {
        return array_column($this->resa->planning->machine($machine)['formations'], 'id');
    }

    public function test_ajouter_dupliquer_modifier_une_machine(): void {
        $c = $this->resa->catalogue;
        $this->assertSame('brodeuse-n-1', $c->machine('', self::MACHINE));
        $m = $this->resa->planning->machine('brodeuse-n-1');
        $this->assertSame(['Brodeuse n° 1', 1, 2500, 'Flocage et personnalisation de T-shirts'], [$m['nom'], $m['places'], $m['heure'], $m['espace']]);
        $this->assertSame(['decoupe-laser', 'flocage'], $this->formations('brodeuse-n-1'));
        $ana = $this->membre('Ana', ['flocage']);
        $this->refuse('Découpe laser', fn() => $this->reserver($ana, 'brodeuse-n-1', '14:00', '15:00'));
        // The form sent twice adds one machine; in another space the name may be the same, each keeps its own bookings.
        foreach (['Brodeuse n° 1', 'BRODEUSE  N° 1'] as $nom) {
            $this->refuse('Ce nom existe déjà : modifiez la fiche existante, ou changez le nom.', fn() => $c->machine('', ['nom' => $nom] + self::MACHINE));
        }
        $this->assertSame('brodeuse-n-1-2', $c->machine('', ['espace_id' => 'metal', 'formations' => ['flocage']] + self::MACHINE));
        $this->reserver($ana, 'brodeuse-n-1-2', '14:00', '15:00');
        $c->machine('brodeuse-n-1-2', ['nom' => 'Brodeuse bleue', 'etat' => 'panne', 'tarif_id' => '', 'formations' => []] + self::MACHINE);
        $m = $this->resa->planning->machine('brodeuse-n-1-2');
        $this->assertSame(['Brodeuse bleue', 'panne', null, []], [$m['nom'], $m['etat'], $m['tarif_id'], $m['formations']]);
        $this->assertSame(['decoupe-laser', 'flocage'], $this->formations('brodeuse-n-1'));
        $this->refuse('en panne', fn() => $this->reserver($ana, 'brodeuse-n-1-2', '16:00', '17:00'));
        $this->assertSame('nouveau', $c->machine('', ['nom' => '机器'] + self::MACHINE), 'A name without any Latin letter');
        $this->refuse('existe déjà', fn() => $c->machine('', ['nom' => '机器'] + self::MACHINE));
        $this->assertSame('nouveau-2', $c->machine('', ['nom' => '机床'] + self::MACHINE));

        foreach ([['Donnez un nom', ['nom' => '  ']], ['inconnu', ['espace_id' => 'x']], ['inconnu', ['etat' => 'retiree']], ['inconnu', ['tarif_id' => 'x']],
            ['inconnu', ['formations' => ['x']]], ['Fiche refusée', ['fiche' => 'javascript:alert(1)']], ['1 à 100', ['places' => '0']],
            ['1 à 100', ['places' => 'deux']], ['0 à 9999', ['ordre' => '-1']]] as [$message, $faux]) {
            $this->refuse($message, fn() => $c->machine('', $faux + self::MACHINE));
        }
        $this->refuse('introuvable', fn() => $c->machine('inconnue', self::MACHINE));
    }

    public function test_une_fiche_changee_entre_temps_n_est_pas_ecrasee(): void {
        $c = $this->resa->catalogue;
        $p = $this->resa->planning;
        $fiche = ['formations' => ['decoupe-laser']] + $p->machine('laser');
        $lue = resa_empreinte($p->machine('laser'));
        $c->machine('laser', ['etat' => 'panne'] + $fiche);
        $this->refuse('Cette fiche a changé entre-temps : relisez-la avant d’enregistrer.', fn() => $c->machine('laser', ['note' => 'Vieux formulaire'] + $fiche, $lue));
        $this->assertSame('panne', $p->machine('laser')['etat']);
        // Its trainings are part of what was read.
        $lue = resa_empreinte($p->machine('laser'));
        $c->machine('laser', ['etat' => 'panne', 'formations' => ['decoupe-laser', 'flocage']] + $fiche);
        $this->refuse('a changé entre-temps', fn() => $c->machine('laser', $fiche, $lue));
        $c->machine('laser', $fiche, resa_empreinte($p->machine('laser')));
        $this->assertSame(['ouverte', ['decoupe-laser']], [$p->machine('laser')['etat'], $this->formations('laser')]);
        $this->assertSame('brodeuse-n-1', $c->machine('', self::MACHINE, $lue), 'Added from another one: nothing to compare');

        // The trainings of a member: only what the form changed.
        $m = $this->resa->membres;
        $ana = $this->membre('Ana', ['impression-3d', 'flocage']);
        $m->habiliter($ana, ['decoupe-laser'], 'Un référent');
        $m->habiliter($ana, ['impression-3d', 'decoupe-laser'], 'Un référent', true);
        $m->habiliter($ana, ['flocage', 'cnc-bois'], 'Autre', true, ['impression-3d', 'flocage']);
        $this->assertSame([['cnc-bois', 'Autre'], ['decoupe-laser', 'Un référent']], array_map(static fn(array $h): array => [$h['id'], $h['par']], $m->habilitations($ana)));
    }

    public function test_supprimer_une_machine(): void {
        $c = $this->resa->catalogue;
        $c->machine('', self::MACHINE);
        $c->fermer('machine:brodeuse-n-1', '2027-01-05 10:00', '2027-01-05 11:00', '', false);
        $this->assertSame(0, $c->supprimerMachine('brodeuse-n-1'));
        $this->assertNull($this->resa->planning->machine('brodeuse-n-1'), 'Never booked: nothing stays');
        $this->refuse('introuvable', fn() => $c->supprimerMachine('brodeuse-n-1'));

        $ana = $this->membre('Ana', ['decoupe-laser']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $passee = $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->reserver($ana, 'laser', '14:00', '15:00', '2027-01-07');
        $this->resa->planning->prevenir($bob, 'laser', '2027-01-07 14:00');
        $this->allerA('2027-01-06 09:00');
        $this->assertSame(1, $c->supprimerMachine('laser'));
        $this->assertSame('Réservation annulée : Découpe laser 160 W, ' . resa_jour('2027-01-07'), $this->courriers('Ana')[2]);
        $this->assertSame([], $this->courriers('Bob'), 'Nobody is told that a machine that leaves is free');
        $this->assertSame([], $this->resa->planning->alertes($bob));
        $this->assertSame([$passee], array_column($this->resa->planning->deMembre($ana, true), 'id'), 'What took place stays in the history');
        $this->assertNull($this->resa->planning->une($passee)['annulee']);
        $this->assertNotContains('laser', array_merge(...array_map(static fn(array $e): array => array_column($e['machines'], 'id'), $this->resa->planning->espaces())));
        $this->refuse('plus au FabLab', fn() => $this->reserver($ana, 'laser', '14:00', '15:00', '2027-01-07'));

        $nouvelle = $c->machine('', ['nom' => 'Découpe laser 160 W', 'espace_id' => 'decoupe-laser', 'formations' => ['decoupe-laser']] + self::MACHINE);
        $this->assertSame('decoupe-laser-160-w', $nouvelle);
        $this->reserver($ana, $nouvelle, '14:00', '15:00', '2027-01-07');
        $c->remettreMachine('laser');
        $this->assertSame(['fermee', ['decoupe-laser']], [$this->resa->planning->machine('laser')['etat'], $this->formations('laser')], 'It comes back with its trainings');
        $c->machine('laser', ['etat' => 'ouverte', 'formations' => $this->formations('laser')] + $this->resa->planning->machine('laser'));
        $this->refuse('Formation à suivre', fn() => $this->reserver($this->membre('Cyr'), 'laser', '16:00', '17:00', '2027-01-07'));
    }

    public function test_une_reservation_commencee_n_est_annulee_ni_par_une_fermeture_ni_par_un_retrait(): void {
        $c = $this->resa->catalogue;
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $enCours = $this->reserver($ana, 'laser', '10:00', '13:00');
        $aVenir = $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->allerA(self::MARDI . ' 10:00');
        $this->assertSame(1, $c->fermer('machine:laser', self::MARDI . ' 10:00', self::MARDI . ' 18:00', 'Panne', true));
        $this->reserver($ana, 'laser', '14:00', '15:00', '2027-01-06');
        $this->allerA(self::MARDI . ' 12:50');
        $this->assertSame(1, $c->supprimerMachine('laser'));
        $this->assertSame([null, self::MARDI . ' 10:00'], [$this->resa->planning->une($enCours)['annulee'], $this->resa->planning->une($aVenir)['annulee']]);
        $this->allerA('2027-01-06 09:00');
        $this->assertSame(7500, $this->resa->reglements->du($ana));
    }

    public function test_une_machine_retiree_ne_retient_rien(): void {
        $c = $this->resa->catalogue;
        $p = $this->resa->planning;
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $id = $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->allerA('2027-01-06 09:00');
        $c->supprimerMachine('laser');
        $c->supprimerFormation('decoupe-laser');
        $this->assertSame([], $this->formations('laser'), 'Put back, it would be closed and without a training');
        $this->refuse('Ce tarif sert encore (Découpe laser 160 W)', fn() => $c->supprimerTarif('laser'));
        $this->refuse('Des machines retirées y gardent leurs réservations passées : changez l’espace dans leur fiche', fn() => $c->supprimerEspace('decoupe-laser'));
        // Its sheet changes without putting it back, whatever the form says of its state.
        $c->machine('laser', ['espace_id' => 'flocage', 'tarif_id' => '', 'etat' => 'ouverte', 'formations' => []] + $p->machine('laser'));
        $c->machine('laser', ['formations' => []] + $p->machine('laser'));
        $this->assertSame(['retiree', 'flocage', null], [$p->machine('laser')['etat'], $p->machine('laser')['espace_id'], $p->machine('laser')['tarif_id']]);
        $c->supprimerTarif('laser');
        $c->supprimerEspace('decoupe-laser');
        $this->assertSame(2500, $this->resa->reglements->montant($p->une($id)));
        // Among machines still there, only these are named.
        $this->refuse('retirez-les d’abord (Plotter de découpe vinyle et presse à chaud).', fn() => $c->supprimerEspace('flocage'));
        // Its last booking leaves with the member: nothing holds the space any more.
        $c->supprimerMachine('plotter-presse');
        $this->refuse('Des machines retirées', fn() => $c->supprimerEspace('flocage'));
        $this->resa->supprimerMembre($ana, true);
        $c->supprimerEspace('flocage');
        $this->assertNull($p->machine('laser'));
    }

    public function test_au_depart_rien_n_est_ouvert_sans_formation(): void {
        foreach (array_merge([], ...array_column($this->resa->planning->espaces(), 'machines')) as $m) {
            $this->assertSame($m['formations'] === [] ? 'fermee' : 'ouverte', $m['etat'], $m['nom']);
        }
        $this->refuse('pas ouverte à la réservation', fn() => $this->reserver($this->membre('Ana'), 'poste-electronique', '14:00', '15:00'));
    }

    public function test_ce_qui_sert_encore_ne_se_supprime_pas(): void {
        $c = $this->resa->catalogue;
        $this->refuse('Des machines demandent encore cette formation : retirez-la d’abord de leurs réglages (Découpe laser 160 W)', fn() => $c->supprimerFormation('decoupe-laser'));
        $this->refuse('Ce tarif sert encore (Découpe laser 160 W)', fn() => $c->supprimerTarif('laser'));
        $this->refuse('contient encore des machines', fn() => $c->supprimerEspace('decoupe-laser'));
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $this->resa->reglements->ajouterForfait($this->resa->membres->trouver($ana), 'laser', 10, '2027-01-01', '', false, 'Équipe');
        $c->supprimerMachine('laser');
        $c->ouvrir('decoupe-laser', 6, null, '10:00', '12:00');
        $c->supprimerEspace('decoupe-laser');
        $this->assertCount(8, $c->ouvertures(), 'Its own hours leave with it');
        $c->supprimerFormation('decoupe-laser');
        $this->assertSame([], $this->resa->membres->habilitations($ana));
        $this->refuse('forfaits vendus', fn() => $c->supprimerTarif('laser'));
        $this->resa->reglements->retirerForfait(1);
        $c->supprimerTarif('laser');
        $this->assertNotContains('laser', array_column($c->tarifs(), 'id'));
    }

    public function test_espaces_formations_et_tarifs(): void {
        $c = $this->resa->catalogue;
        $this->assertSame('couture', $c->espace('', ['nom' => 'Couture', 'personnes' => '', 'nettoyage' => '15', 'ordre' => '5']));
        $c->espace('bois', ['nom' => 'Atelier bois', 'personnes' => '1', 'nettoyage' => '0', 'ordre' => '10']);
        $this->reserver($this->membre('Ana', ['machines-bois']), 'scie-a-ruban', '14:00', '15:00');
        $this->refuse('L’espace « Atelier bois » est complet sur ce créneau : une seule personne en même temps.',
            fn() => $this->reserver($this->membre('Bob', ['machines-bois']), 'scie-sur-table', '14:00', '15:00'));
        $this->refuse('1 à 500', fn() => $c->espace('bois', ['nom' => 'Bois', 'personnes' => '0']));
        $this->refuse('0 à 240', fn() => $c->espace('bois', ['nom' => 'Bois', 'nettoyage' => '300']));

        $this->assertSame('broderie', $c->formation('', ['nom' => 'Broderie', 'code' => '#bro']));
        $this->assertSame('BRO', array_column($c->formations(), 'code', 'id')['broderie']);
        foreach (['B', 'BRO 1', 'BRO%'] as $code) {
            $this->refuse('Code refusé', fn() => $c->formation('', ['nom' => 'Broderie', 'code' => $code]));
        }
        $this->assertSame('atelier-verre', $c->tarif('', ['nom' => 'Atelier verre', 'heure' => "7,50\u{a0}€", 'commun' => '1']));
        $this->assertSame([750, 1], [array_column($c->tarifs(), 'heure', 'id')['atelier-verre'], array_column($c->tarifs(), 'commun', 'id')['atelier-verre']]);
        foreach ([fn() => $c->espace('', ['nom' => 'atelier BOIS']), fn() => $c->formation('', ['nom' => 'Broderie']), fn() => $c->tarif('', ['nom' => 'Decoupe laser', 'heure' => '7'])] as $double) {
            $this->refuse('Ce nom existe déjà', $double);
        }
        $c->tarif('atelier-verre', ['nom' => 'Atelier verre', 'heure' => '8']);
        $this->assertSame([1250, 700, 1990, 0], array_map(catalogue::centimes(...), ['12,50', '7', '19.9', '0']));
        foreach (['', '-1', '7,505', '1e3', 'gratuit', '100000'] as $faux) {
            $this->refuse('Montant refusé', fn() => catalogue::centimes($faux));
        }
    }

    /** A session is told by the start of its code: one of « CNCMET » would teach « CNC » too, and open its machine. */
    public function test_une_seance_ne_valide_jamais_deux_formations_par_erreur(): void {
        $c = $this->resa->catalogue;
        foreach (['CNCMET', '#cnc', 'CN', 'ME', 'IMP'] as $code) {
            $this->refuse('Code refusé : il commence comme celui de', fn() => $c->formation('', ['nom' => 'Autre', 'code' => $code]));
        }
        $this->refuse('« CNC bois » (CNC). Une même séance validerait les deux formations.', fn() => $c->formation('flocage', ['nom' => 'Flocage', 'code' => 'CNC2']));
        $c->formation('flocage', ['nom' => 'Flocage', 'code' => 'FLO']);
        $c->formation('cnc-bois', ['nom' => 'Grande CNC', 'code' => 'CNC']);
        $c->formation('electroportatif', ['nom' => 'Outillage électroportatif', 'code' => '']);
        $codes = array_column($c->formations(), 'code', 'id');
        $this->assertSame(['FLO', 'CNC', ''], [$codes['flocage'], $codes['cnc-bois'], $codes['electroportatif']]);
    }

    /** « Prévenez-moi » holds when the team makes room, not only when somebody cancels. */
    public function test_plus_de_places_previennent_ceux_qui_attendent(): void {
        $c = $this->resa->catalogue;
        $p = $this->resa->planning;
        [$ana, $bob, $cyr] = array_map(fn(string $n): int => $this->membre($n, ['decoupe-laser', 'electroportatif', 'machines-bois']), ['Ana', 'Bob', 'Cyr']);
        $laser = fn(array $plus): string => $c->machine('laser', $plus + ['formations' => ['decoupe-laser']] + $p->machine('laser'));
        $bois = ['nom' => 'Atelier bois', 'personnes' => '1', 'nettoyage' => '30'];
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $p->prevenir($bob, 'laser', self::MARDI . ' 14:00');
        $laser(['note' => 'Essai']);
        $this->assertSame([], $this->courriers('Bob'), 'Still full');
        $laser(['places' => '2']);
        $this->assertSame([['Créneau libéré : Découpe laser 160 W, ' . resa_jour(self::MARDI)], []], [$this->courriers('Bob'), $p->alertes($bob)]);
        // More people in the whole space.
        $c->espace('bois', $bois);
        foreach ([self::MARDI, '2027-01-06'] as $jour) {
            $this->reserver($ana, 'scie-a-ruban', '14:00', '15:00', $jour);
        }
        $p->prevenir($cyr, 'etabli', self::MARDI . ' 14:00');
        $c->espace('bois', $bois);
        $this->assertSame([], $this->courriers('Cyr'), 'Still full');
        $c->espace('bois', ['personnes' => '2'] + $bois);
        $this->assertCount(1, $this->courriers('Cyr'));
        // A machine that leaves the space, with the person who booked it.
        $c->espace('bois', $bois);
        $p->prevenir($cyr, 'etabli', '2027-01-06 14:00');
        $c->machine('scie-a-ruban', ['espace_id' => 'metal', 'formations' => ['machines-bois']] + $p->machine('scie-a-ruban'));
        $this->assertSame([2, []], [count($this->courriers('Cyr')), $p->alertes($cyr)]);
    }

    public function test_heures_d_ouverture(): void {
        $c = $this->resa->catalogue;
        foreach ([['12:00', '15:00', null], ['10:00', '10:30', null], ['17:30', '20:00', null], ['09:00', '19:00', 3]] as [$de, $a, $rang]) {
            $this->refuse('recouvre un autre', fn() => $c->ouvrir(null, 2, $rang, $de, $a));
        }
        foreach ([[8, null, '10:00', '11:00'], [0, null, '10:00', '11:00'], [1, 6, '10:00', '11:00'], [1, null, '11:00', '10:00'], [1, null, '10:00', '10:00'],
            [1, null, '10:15', '11:00'], [1, null, '10:00', '24:00']] as [$jour, $rang, $de, $a]) {
            $this->refuse('Horaire refusé', fn() => $c->ouvrir(null, $jour, $rang, $de, $a));
        }
        $this->refuse('Horaire refusé', fn() => $c->ouvrir('inconnu', 1, null, '10:00', '11:00'));
        $c->ouvrir(null, 2, null, '18:30', '20:00');
        // The third Saturday of the month only.
        $c->ouvrir(null, 6, 3, '10:00', '12:00');
        $c->ouvrir(null, 6, 1, '10:00', '12:00');
        $laser = $this->resa->planning->machine('laser');
        $this->assertSame([1, 0, 1, 0], array_map(fn(string $j): int => count($this->resa->planning->plages($laser, $j)), ['2027-01-02', '2027-01-09', '2027-01-16', '2027-01-23']));
        // A space with hours of its own no longer follows the general ones, until they are removed.
        $c->ouvrir('decoupe-laser', 3, null, '09:00', '12:00');
        $this->assertSame([], $this->resa->planning->plages($laser, self::MARDI));
        $this->assertCount(3, $this->resa->planning->plages($this->resa->planning->machine('bambu-p2s'), self::MARDI));
        $c->supprimerOuverture($c->ouvertures()[array_key_last($c->ouvertures())]['id']);
        $this->assertCount(3, $this->resa->planning->plages($laser, self::MARDI));
    }

    public function test_fermetures(): void {
        $c = $this->resa->catalogue;
        $ana = $this->membre('Ana', ['decoupe-laser', 'impression-3d']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->resa->planning->prevenir($bob, 'laser', self::MARDI . ' 14:00');
        $this->reserver($ana, 'bambu-p2s', '16:00', '17:00');
        $this->assertSame(0, $c->fermer('', '2027-01-05 10:00', '2027-01-05 14:00', 'Réunion', false), 'It ends when the booking starts');
        $this->refuse('1 réservation tombe', fn() => $c->fermer('machine:laser', '2027-01-05 14:30', '2027-01-05 16:00', '', false));
        $this->refuse('2 réservations tombent', fn() => $c->fermer('', '2027-01-05 00:00', '2027-01-05 24:00', '', false));
        $this->refuse('Cette fermeture existe déjà.', fn() => $c->fermer('', '2027-01-05 10:00', '2027-01-05 14:00', 'Envoyée deux fois', false));
        $this->assertCount(1, $c->fermetures(), 'A refused closure is not kept');
        $this->assertSame(1, $c->fermer('espace:decoupe-laser', '2027-01-05 00:00', '2027-01-05 24:00', "Panne\n d’aspiration", true));
        $this->assertStringContainsString("Raison : Panne d’aspiration\n", $this->resa->base->valeur('SELECT corps FROM courriers WHERE sujet LIKE ?', ['Réservation annulée%']));
        $this->assertSame([], $this->courriers('Bob'), 'Closed is not free');
        $this->assertCount(1, $this->resa->planning->deMembre($ana));
        // Nobody waits any more for a time that is closed, on this machine alone.
        $this->reserver($ana, 'laser', '14:00', '16:00', '2027-01-06');
        $this->reserver($ana, 'bambu-p2s', '14:00', '16:00', '2027-01-06');
        $cyr = $this->membre('Cyr', ['decoupe-laser', 'impression-3d']);
        foreach (['laser 14:00', 'laser 14:30', 'laser 15:30', 'bambu-p2s 14:30'] as $alerte) {
            [$machine, $heure] = explode(' ', $alerte);
            $this->resa->planning->prevenir($cyr, $machine, "2027-01-06 $heure");
        }
        $c->fermer('machine:laser', '2027-01-06 14:45', '2027-01-06 15:30', '', true);
        $this->assertSame([['bambu-p2s', '2027-01-06 14:30']], array_map(static fn(array $a): array => [$a['machine_id'], $a['debut']], $this->resa->planning->alertes($cyr)));
        $this->assertCount(1, $this->courriers('Cyr'));
        $this->assertStringContainsString("à 14\u{a0}h et 15\u{a0}h\u{a0}30\n", $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['cyr@example.org']),
            'Told of 14:00 and 15:30, free again around the closure; not of 14:30');
        foreach ([['inconnu', '2027-02-01 10:00', '2027-02-01 11:00'], ['machine:inconnue', '2027-02-01 10:00', '2027-02-01 11:00'], ['', '2027-02-01 11:00', '2027-02-01 10:00'],
            ['', '2027-02-30 10:00', '2027-03-01 10:00'], ['', '2027-02-01', '2027-02-02'], ['', '2027-02-01 24:30', '2027-02-02 10:00']] as [$cible, $du, $au]) {
            $this->refuse('Fermeture refusée', fn() => $c->fermer($cible, $du, $au, '', false));
        }
        // The site's own closures are only changed in the site's settings.
        $this->publier([], [['du' => '2027-02-01', 'au' => '2027-02-05', 'motif' => 'Congés']]);
        foreach ($c->fermetures() as $f) {
            $c->supprimerFermeture($f['id']);
        }
        $this->assertSame(['site'], array_column($c->fermetures(), 'origine'));
    }

    public function test_regles_generales(): void {
        $c = $this->resa->catalogue;
        $defaut = ['horizon' => 60, 'preavis' => 0, 'preavis_club' => 48, 'max_a_venir' => 0, 'feries' => 1];
        $this->assertSame($defaut, $c->regles());
        foreach (['horizon' => ['0', '366', '', 'x'], 'preavis' => ['-1', '721'], 'preavis_club' => ['721', '1.5'], 'max_a_venir' => ['101'], 'feries' => ['2']] as $cle => $faux) {
            foreach ($faux as $v) {
                $this->refuse('Réglage', fn() => $c->regler([$cle => $v] + $defaut));
            }
        }
        $this->assertSame($defaut, $c->regles(), 'All or nothing');
        $c->regler(['horizon' => '7', 'preavis' => '24'] + $defaut);
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $this->refuse("au moins 24\u{a0}h", fn() => $this->reserver($ana, 'laser', '10:00', '11:00', '2027-01-04'));
        $this->reserver($ana, 'laser', '10:00', '11:00');
        $this->refuse('pas encore ouvert', fn() => $this->reserver($ana, 'laser', '10:00', '11:00', '2027-01-12'));
        $this->assertCount(8, $this->resa->planning->jours($this->resa->planning->machine('laser')));
    }

    // ---------- Several people at the very same moment ----------

    public function test_la_derniere_place_demandee_en_meme_temps(): void {
        $this->publier(['laser' => ['places' => 1]]);
        $membres = array_map(fn(int $i): int => $this->membre("M$i", ['decoupe-laser']), range(1, 5));
        $essai = static fn(string $faire): string => 'try { ' . $faire . '; echo "oui"; } catch (resa_exception $e) { echo $e->getMessage(); }';
        foreach (['2027-01-05', '2027-01-06', '2027-01-07'] as $jour) {
            $sorties = $this->ensemble(array_map(static fn(int $m): string =>
                $essai("\$resa->planning->reserver($m, 'laser', '$jour 14:00', '$jour 15:00')"), $membres));
            sort($sorties);
            $this->assertSame([...array_fill(0, 4, 'Cette machine est déjà réservée sur ce créneau.'), 'oui'], $sorties, $jour);
            $this->assertCount(1, $this->resa->planning->duJour($jour));
        }
        $sorties = $this->ensemble(array_map(static fn(int $m): string => $essai("\$resa->seances->inscrire($m, 'laser')"), $membres));
        sort($sorties);
        $this->assertSame([...array_fill(0, 4, 'Cette séance est complète. Il reste la liste d’attente.'), 'oui'], $sorties);
        $this->assertSame(1, $this->resa->seances->une('laser')['inscrits']);
    }
}
