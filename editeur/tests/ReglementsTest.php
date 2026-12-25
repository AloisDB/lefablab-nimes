<?php
// What a booking costs and how it is settled: prices by the hour, the wood workshop's common price, packages.
require_once __DIR__ . '/ResaOutils.php';

final class ReglementsTest extends ResaOutils {
    /** Price of a booking, in cents. */
    private function prix(int $id): ?int {
        return $this->resa->reglements->montant($this->resa->planning->une($id));
    }

    private function forfait(int $membre, string $tarif, float $heures, bool $partage = false, string $du = '2027-01-01', string $au = ''): int {
        $this->resa->reglements->ajouterForfait($this->resa->membres->trouver($membre), $tarif, $heures, $du, $au, $partage, 'Équipe');
        return (int) $this->resa->base->valeur('SELECT max(id) FROM forfaits');
    }

    private function reste(int $membre, int $forfait): int {
        return array_column($this->resa->reglements->forfaits($membre, $this->resa->membres->trouver($membre)['structure_id']), 'reste', 'id')[$forfait];
    }

    public function test_prix_a_l_heure(): void {
        $ana = $this->membre('Ana', ['decoupe-laser', 'metallerie', 'cnc-bois', 'machines-bois']);
        $this->assertSame(3750, $this->prix($this->reserver($ana, 'laser', '10:00', '11:30')));
        $this->assertNull($this->prix($this->reserver($ana, 'atelier-metal', '14:00', '15:00')), 'No price yet');
        $this->assertSame(0, $this->prix($this->reserver($this->membre('Bob', ['decoupe-laser'], ['gratuit' => 1]), 'laser', '14:00', '18:00')));
        // The CNC has a price of its own: used with the saw, both are paid.
        $this->assertSame([4000, 700], [$this->prix($this->reserver($ana, 'cnc-bois', '14:00', '15:00')), $this->prix($this->reserver($ana, 'scie-a-ruban', '14:00', '15:00'))]);
        $nuit = $this->resa->planning->reserver($this->membre('Cyr', ['impression-3d']), 'bambu-p2s', '2027-03-27 18:00', '2027-03-28 10:00', 'Anthony');
        $this->assertSame(16 * 500, $this->prix($nuit));
        // Said before the booking exists: nothing for a member who pays nothing.
        $prise = ['debut' => '2027-01-05 14:00', 'fin' => '2027-01-05 16:00', 'tarif_id' => 'laser', 'membre_id' => $ana];
        $this->assertSame([5000, 0], [$this->resa->reglements->montant($prise + ['gratuit' => 0]), $this->resa->reglements->montant($prise + ['gratuit' => 1])]);
        // The prices the bookings start with are those of the site's machine sheets.
        $this->assertSame(['cnc' => 4000, 'impression-3d' => 500, 'laser' => 2500, 'menuiserie' => 700, 'resine' => 1000],
            array_column($this->resa->base->lire('SELECT id, heure FROM tarifs ORDER BY id'), 'heure', 'id'));
    }

    public function test_un_forfait_ne_couvre_rien_avant_son_premier_jour(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $f = $this->forfait($ana, 'laser', 5, false, '2027-01-06');
        $this->refuse('ne couvre pas', fn() => $this->resa->reglements->regler($this->reserver($ana, 'laser', '10:00', '11:00'), 'forfait', null, $f));
        $this->resa->reglements->regler($this->reserver($ana, 'laser', '10:00', '11:00', '2027-01-06'), 'forfait', null, $f);
        $this->assertSame(240, $this->reste($ana, $f));
    }

    public function test_une_reservation_garde_le_prix_auquel_elle_a_ete_prise(): void {
        $c = $this->resa->catalogue;
        $ana = $this->membre('Ana', ['decoupe-laser', 'metallerie', 'machines-bois', 'electroportatif']);
        $laser = $this->reserver($ana, 'laser', '10:00', '12:00');
        $metal = $this->reserver($ana, 'atelier-metal', '14:00', '15:00');
        $scie = $this->reserver($ana, 'scie-a-ruban', '14:00', '16:00');
        $etabli = $this->reserver($ana, 'etabli', '14:00', '16:00');
        $f = $this->forfait($ana, 'menuiserie', 4);
        $this->resa->reglements->regler($scie, 'forfait', null, $f);
        $this->resa->reglements->regler($etabli, 'forfait', null, $f);
        $c->tarif('laser', ['nom' => 'Découpe laser', 'heure' => '30']);
        $c->tarif('menuiserie', ['nom' => 'Atelier bois', 'heure' => '9']);  // and no longer common
        $this->assertSame([5000, 1400, 0], [$this->prix($laser), $this->prix($scie), $this->prix($etabli)]);
        $c->machine('scie-a-ruban', ['tarif_id' => 'cnc', 'formations' => ['machines-bois']] + $this->resa->planning->machine('scie-a-ruban'));
        $this->assertSame([1400, 0], [$this->prix($scie), $this->prix($etabli)]);
        $this->assertSame(120, $this->reste($ana, $f), 'Nor do the hours already used change');
        $c->machine('laser', ['tarif_id' => '', 'formations' => ['decoupe-laser']] + $this->resa->planning->machine('laser'));
        $this->assertSame(5000, $this->prix($laser));
        $this->assertNull($this->prix($this->reserver($ana, 'laser', '16:00', '17:00')));
        // Without any price when it was taken, today's one counts.
        $this->assertNull($this->prix($metal));
        $c->machine('atelier-metal', ['tarif_id' => 'cnc', 'formations' => ['metallerie']] + $this->resa->planning->machine('atelier-metal'));
        $this->assertSame(4000, $this->prix($metal));
        // A price that is removed later stays the one of its bookings.
        $c->supprimerTarif('laser');
        $this->allerA('2027-01-05 13:00');
        $this->assertSame([5000, 5000], [$this->prix($laser), $this->resa->reglements->du($ana)]);
    }

    public function test_compris_dans_le_tarif_commun_n_est_pas_gratuit(): void {
        $r = $this->resa->reglements;
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif', 'metallerie']);
        $etudiant = $this->membre('Bob', ['decoupe-laser'], ['gratuit' => 1]);
        $ids = [$this->reserver($ana, 'scie-sur-table', '14:00', '16:00'), $this->reserver($ana, 'etabli', '14:30', '15:00'), $this->reserver($ana, 'scie-a-ruban', '15:00', '17:00'),
            $this->reserver($ana, 'atelier-metal', '14:00', '15:00'), $this->reserver($etudiant, 'laser', '14:00', '15:00')];
        $this->assertSame([false, true, false, false, false], array_map(fn(int $id): bool => $r->compris($this->resa->planning->une($id)), $ids));
        // For a booking to come, as the member chooses its end.
        $membre = $this->resa->membres->trouver($ana);
        $choix = ['debut' => self::MARDI . ' 15:00', 'tarif_id' => 'menuiserie', 'membre_id' => $ana, 'gratuit' => $membre['gratuit']];
        $this->assertSame([[0, true], [700, false]], array_map(static fn(string $fin): array => [$r->montant(['fin' => self::MARDI . $fin] + $choix), $r->compris(['fin' => self::MARDI . $fin] + $choix)],
            [' 17:00', ' 18:00']));
    }

    public function test_annuler_celle_qui_portait_le_prix_remet_l_autre_a_regler(): void {
        $r = $this->resa->reglements;
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        $reglements = fn(int ...$ids): array => array_map(fn(int $id): array => [$this->resa->planning->une($id)['reglement'], $this->prix($id)], $ids);
        $scie = $this->reserver($ana, 'scie-sur-table', '10:00', '12:00');
        $etabli = $this->reserver($ana, 'etabli', '10:00', '12:00');
        $r->regler($etabli, 'regle');
        $this->resa->planning->annuler($scie, null);
        $this->assertSame([['a-regler', 1400]], $reglements($etabli));
        // The same when the member did not come on the first one.
        $scie = $this->reserver($ana, 'scie-sur-table', '14:00', '16:00');
        $ruban = $this->reserver($ana, 'scie-a-ruban', '14:00', '16:00');
        $offerte = $this->reserver($ana, 'raboteuse-degauchisseuse', '15:00', '17:00');
        $r->regler($ruban, 'regle');
        $r->regler($offerte, 'regle', 0);
        $this->allerA('2027-01-05 17:30');
        $this->resa->planning->noterPresence($scie, false);
        $this->assertSame([['a-regler', 1400], ['regle', 700]], $reglements($ruban, $offerte), 'What the team gave stays given');
        // Cancelled second, or still carried by a third one: nothing to settle again.
        $jour = '2027-01-06';
        [$a, $b, $c] = [$this->reserver($ana, 'scie-sur-table', '10:00', '12:00', $jour), $this->reserver($ana, 'etabli', '10:00', '12:00', $jour), $this->reserver($ana, 'scie-a-ruban', '10:00', '12:00', $jour)];
        $r->regler($a, 'regle', 0);
        $r->regler($c, 'regle');
        $this->resa->planning->annuler($b, null);
        $this->assertSame([['regle', 1400], ['regle', 0]], $reglements($a, $c));
    }

    public function test_paye_puis_annule_reste_dans_la_liste(): void {
        $r = $this->resa->reglements;
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $payee = $this->reserver($ana, 'laser', '14:00', '16:00');
        $autre = $this->reserver($ana, 'laser', '16:00', '17:00');
        $r->regler($payee, 'regle');
        $this->resa->planning->annuler($payee, $ana);
        $this->resa->planning->annuler($autre, $ana);
        foreach (['', 'regle'] as $mode) {
            $liste = $r->liste(self::MARDI, self::MARDI, $mode);
            $this->assertSame([[$payee, 5000, self::LUNDI]], array_map(static fn(array $l): array => [$l['id'], $l['prix'], $l['annulee']], $liste), "« $mode »");
        }
        $this->assertSame([], $r->liste(self::MARDI, self::MARDI, 'a-regler'));
        $this->allerA('2027-01-06 09:00');
        $this->assertSame([0, []], [$r->du($ana), $r->dus('', '2027-12-31')]);
        // Given back to the member: the amount leaves the list.
        $this->refuse('annulée', fn() => $r->regler($payee, 'regle', 100));
        $r->regler($payee, 'a-regler');
        $this->assertSame([[], 0], [$r->liste(self::MARDI, self::MARDI), $r->du($ana)]);
    }

    public function test_ce_qui_est_paye_reste_compte_sans_la_personne(): void {
        $r = $this->resa->reglements;
        $b = $this->resa->base;
        foreach (['par elle-même' => fn(int $id) => $this->resa->supprimerMembre($id), 'par l’équipe' => fn(int $id) => $this->resa->supprimerMembre($id, true),
            'par le ménage' => function (int $id) use ($b): void {
                $b->ecrire('UPDATE membres SET cree = :t, vu = :t, adhesion_fin = :t WHERE id = :id', ['t' => '2027-01-05', 'id' => $id]);
                $this->allerA('2030-02-01 09:00');
                $this->resa->purger();
            }] as $qui => $effacer) {
            $this->allerA(self::LUNDI);
            $ana = $this->membre('Ana', ['decoupe-laser', 'metallerie']);
            $ids = array_map(fn(string $de, string $a): int => $this->reserver($ana, 'laser', $de, $a), ['10:00', '11:00', '12:00'], ['11:00', '12:00', '13:00']);
            $aVenir = $this->reserver($ana, 'laser', '10:00', '11:00', '2027-01-07');
            $this->allerA('2027-01-05 18:00');
            $r->regler($ids[0], 'regle');
            $r->regler($ids[1], 'gratuit');
            $r->regler($ids[2], 'regle', 0);
            $r->regler($aVenir, 'regle', 1000);
            $effacer($ana);
            $this->assertNull($this->resa->membres->trouver($ana), $qui);
            $lignes = $r->liste('2027-01-01', '2027-01-31');
            $this->assertSame([[$ids[0], null, 2500, 'Compte', 'effacé', ''], [$aVenir, null, 1000, 'Compte', 'effacé', '']],
                array_map(static fn(array $l): array => [$l['id'], $l['membre_id'], $l['prix'], $l['prenom'], $l['nom'], $l['email']], $lignes), $qui);
            $this->assertSame($qui === 'par le ménage', $lignes[1]['annulee'] === null, $qui);
            $this->assertSame(2, $b->valeur('SELECT count(*) FROM reservations'), "$qui: only what was paid");
            $this->assertSame([], $r->dus('', '2031-01-01'), $qui);
            $this->refuse('Ce compte est effacé', fn() => $r->regler($ids[0], 'a-regler'));
            // The accounts to clean still leave, whatever stays without a person: never used, or gone for three years.
            $partis = [$this->membre('Jamais', [], ['adhesion_fin' => null, 'cree' => '2026-01-01 10:00']),
                $this->membre('Parti', ['decoupe-laser'], ['adhesion_fin' => null, 'cree' => '2023-06-01 10:00'])];
            $this->resa->purger();
            $this->assertSame([null, null], array_map($this->resa->membres->trouver(...), $partis), $qui);
            $b->ecrire('DELETE FROM reservations');
        }
    }

    public function test_devenir_gratuit_n_efface_pas_ce_qui_est_du(): void {
        $ana = $this->membre('Ana', ['decoupe-laser', 'machines-bois', 'electroportatif']);
        $avant = $this->reserver($ana, 'laser', '10:00', '11:00');
        $scie = $this->reserver($ana, 'scie-sur-table', '14:00', '15:00');
        $etabli = $this->reserver($ana, 'etabli', '14:00', '15:00');
        $this->resa->base->ecrire('UPDATE membres SET gratuit = 1 WHERE id = ?', [$ana]);
        $apres = $this->reserver($ana, 'laser', '16:00', '17:00');
        $this->assertSame([2500, 700, 0, 0], array_map($this->prix(...), [$avant, $scie, $etabli, $apres]));
        $this->allerA('2027-01-05 18:00');
        $this->assertSame(3200, $this->resa->reglements->du($ana));
        // The other way round: what was free when it was booked stays so.
        $this->resa->base->ecrire('UPDATE membres SET gratuit = 0 WHERE id = ?', [$ana]);
        $this->assertSame([0, 3200], [$this->prix($apres), $this->resa->reglements->du($ana)]);
    }

    public function test_une_machine_sans_prix_ne_retient_pas_le_compte(): void {
        $ana = $this->membre('Ana', ['metallerie', 'decoupe-laser']);
        $this->reserver($ana, 'atelier-metal', '14:00', '15:00');
        $laser = $this->reserver($ana, 'laser', '16:00', '17:00');
        $this->allerA('2027-01-05 18:00');
        $this->refuse('reste à régler', fn() => $this->resa->supprimerMembre($ana));
        $this->resa->reglements->regler($laser, 'gratuit');
        $this->resa->supprimerMembre($ana);
        $this->assertNull($this->resa->membres->trouver($ana));
    }

    public function test_deux_machines_du_bois_en_meme_temps_se_paient_une_fois(): void {
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        $bob = $this->membre('Bob', ['machines-bois', 'electroportatif']);
        // Whatever the order of the bookings, the hours in the workshop are paid once: here from 10:00 to 13:00, then 14:00 to 17:30.
        foreach ([[['scie-sur-table', '10:00', '12:00'], ['scie-a-ruban', '11:00', '12:30']], [['scie-a-ruban', '11:00', '12:30'], ['scie-sur-table', '10:00', '12:00']],
            [['etabli', '10:30', '11:00'], ['scie-a-ruban', '11:30', '12:00'], ['scie-sur-table', '10:00', '12:30']],
            [['etabli', '10:00', '12:30'], ['scie-a-ruban', '10:00', '12:30'], ['scie-sur-table', '11:00', '11:30']],
            [['etabli', '10:00', '12:00'], ['scie-a-ruban', '10:30', '11:00'], ['scie-sur-table', '10:30', '12:30']]] as $i => $reservations) {
            $ids = array_map(fn(array $r): int => $this->reserver($ana, ...$r), $reservations);
            $this->assertSame(1750, array_sum(array_map($this->prix(...), $ids)), "Cas $i");
            foreach ($ids as $id) {
                $this->resa->planning->annuler($id, $ana);
            }
        }
        // Somebody else at the same time pays their own hours; a booking that was cancelled carries nothing.
        $a = $this->reserver($ana, 'scie-sur-table', '14:00', '16:00');
        $this->assertSame(1400, $this->prix($this->reserver($bob, 'scie-a-ruban', '14:00', '16:00')));
        $b = $this->reserver($ana, 'etabli', '14:00', '16:00');
        $this->assertSame([1400, 0], [$this->prix($a), $this->prix($b)]);
        $this->resa->planning->annuler($a, $ana);
        $this->assertSame(1400, $this->prix($b));
    }

    public function test_une_machine_laissee_de_cote_ne_porte_pas_le_prix_de_l_autre(): void {
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        $scie = $this->reserver($ana, 'scie-sur-table', '14:00', '16:00');
        $etabli = $this->reserver($ana, 'etabli', '14:00', '16:00');
        $this->allerA('2027-01-05 17:00');
        $this->assertSame(1400, $this->resa->reglements->du($ana));
        $this->resa->base->ecrire('UPDATE reservations SET presence = 0 WHERE id = ?', [$scie]);
        $this->assertSame([1400, 1400], [$this->prix($etabli), $this->resa->reglements->du($ana)]);
    }

    public function test_reste_a_payer(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $ids = array_map(fn(string $jour): int => $this->reserver($ana, 'laser', '14:00', '15:00', $jour), ['2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08', '2027-01-12']);
        $this->assertSame(0, $this->resa->reglements->du($ana));
        $this->allerA('2027-01-08 14:30');  // the fourth is under way, the fifth to come
        $this->assertSame(7500, $this->resa->reglements->du($ana));
        $this->resa->base->ecrire('UPDATE reservations SET presence = 0 WHERE id = ?', [$ids[0]]);
        $this->assertSame(5000, $this->resa->reglements->du($ana), 'Did not come');
        $this->resa->reglements->regler($ids[1], 'regle', 1000);
        $this->resa->reglements->regler($ids[2], 'gratuit');
        $this->assertSame(0, $this->resa->reglements->du($ana));
        $this->resa->reglements->regler($ids[2], 'a-regler');
        $this->assertSame(2500, $this->resa->reglements->du($ana));
        $dus = fn(string $du, string $au): array => array_column($this->resa->reglements->dus($du, $au), 'prix', 'id');
        $this->assertSame([[$ids[2] => 2500], [$ids[2] => 2500], []], [$dus('', '2027-01-31'), $dus('2027-01-07', '2027-01-07'), $dus('2027-01-08', '2027-01-31')]);
        $this->resa->reglements->regler($ids[2], 'regle');
        $this->refuse('Règlement refusé', fn() => $this->resa->reglements->regler($ids[2], 'offert'));
        $this->refuse('Règlement refusé', fn() => $this->resa->reglements->regler($ids[2], 'regle', -1));
        $this->assertSame([[$ids[1], 1000], [$ids[2], 2500]], array_map(static fn(array $r): array => [$r['id'], $r['prix']],
            $this->resa->reglements->liste('2027-01-06', '2027-01-07')));
        $this->assertSame([$ids[0]], array_column($this->resa->reglements->liste('2027-01-05', '2027-01-05', 'a-regler'), 'id'));
        $this->resa->planning->annuler($ids[4], $ana);
        $this->refuse('introuvable', fn() => $this->resa->reglements->regler($ids[4], 'regle'));
    }

    public function test_forfait_d_heures(): void {
        $ana = $this->membre('Ana', ['decoupe-laser', 'machines-bois']);
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $f = $this->forfait($ana, 'laser', 3.5, false, '2027-01-05', '2027-01-07');
        $r = $this->resa->reglements;
        $a = $this->reserver($ana, 'laser', '10:00', '12:00');
        $r->regler($a, 'forfait', null, $f);
        $r->regler($a, 'forfait', null, $f);
        $this->assertSame(90, $this->reste($ana, $f), 'Settled twice, counted once');
        $long = $this->reserver($ana, 'laser', '14:00', '16:00');
        $this->refuse("Il ne reste que 1\u{a0}h\u{a0}30", fn() => $r->regler($long, 'forfait', null, $f));
        $this->assertSame('a-regler', $this->resa->planning->une($long)['reglement']);
        $bois = $this->reserver($ana, 'scie-a-ruban', '14:00', '15:00');
        $tard = $this->reserver($ana, 'laser', '10:00', '11:00', '2027-01-08');
        $autre = $this->reserver($bob, 'laser', '10:00', '11:00', '2027-01-06');
        foreach ([$bois, $tard, $autre] as $id) {
            $this->refuse('ne couvre pas', fn() => $r->regler($id, 'forfait', null, $f));
        }
        $this->refuse('ne couvre pas', fn() => $r->regler($a, 'forfait'));
        $this->assertSame([90, 'forfait'], [$this->reste($ana, $f), $this->resa->planning->une($a)['reglement']], 'A refusal leaves the settlement as it was');
        $this->refuse('déjà servi', fn() => $r->retirerForfait($f));
        $r->regler($a, 'regle');
        $this->assertSame(210, $this->reste($ana, $f));
        $r->regler($a, 'forfait', null, $f);
        $this->resa->planning->annuler($a, $ana);
        $this->assertSame(210, $this->reste($ana, $f), 'Cancelled: the hours come back');
        $g = $this->forfait($ana, 'laser', 10);
        $r->retirerForfait($g);
        $this->assertCount(1, $r->forfaits($ana, null));
        foreach ([[0, '2027-01-01', ''], [-1, '2027-01-01', ''], [1001, '2027-01-01', ''], [1, '', ''], [1, '2027-01-02', '2027-01-01']] as [$h, $du, $au]) {
            $this->refuse('Forfait refusé', fn() => $this->forfait($ana, 'laser', $h, false, $du, $au));
        }
        $this->refuse('Tarif introuvable', fn() => $this->forfait($ana, 'inconnu', 1));
        $this->refuse('aucune structure', fn() => $this->forfait($ana, 'laser', 1, true));
    }

    public function test_forfait_du_bois_deux_machines_en_meme_temps_comptent_une_fois(): void {
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        $f = $this->forfait($ana, 'menuiserie', 2);
        $ids = [$this->reserver($ana, 'scie-sur-table', '14:00', '15:30'), $this->reserver($ana, 'etabli', '14:30', '16:00')];
        foreach ($ids as $id) {
            $this->resa->reglements->regler($id, 'forfait', null, $f);
        }
        $this->assertSame(0, $this->reste($ana, $f));
    }

    public function test_un_forfait_ne_passe_jamais_sous_zero(): void {
        $r = $this->resa->reglements;
        $p = $this->resa->planning;
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        foreach (['annulé' => 2, 'absent' => 2, 'le forfait suffit' => 4] as $cas => $heures) {
            $this->allerA(self::LUNDI);
            $f = $this->forfait($ana, 'menuiserie', $heures);
            // The bench carries the saw, counted for nothing; another day uses two hours.
            $etabli = $this->reserver($ana, 'etabli', '14:00', '16:00');
            [$scie, $autre] = [$this->reserver($ana, 'scie-sur-table', '14:00', '16:00'), $this->reserver($ana, 'etabli', '14:00', '16:00', '2027-01-06')];
            $r->regler($scie, 'forfait', null, $f);
            $r->regler($autre, 'forfait', null, $f);
            $this->assertSame($heures * 60 - 120, $this->reste($ana, $f), $cas);
            $this->allerA(self::MARDI . ' 16:30');
            $cas === 'absent' ? $p->noterPresence($etabli, false) : $r->sansElle($p->une($etabli),
                fn() => $this->resa->base->ecrire('UPDATE reservations SET annulee = ? WHERE id = ?', [$this->resa->base->maintenant(), $etabli]));
            $this->assertSame([$heures === 4 ? ['forfait', $f] : ['a-regler', null], 'forfait', 0],
                [[$p->une($scie)['reglement'], $p->une($scie)['forfait_id']], $p->une($autre)['reglement'], $this->reste($ana, $f)], $cas);
            $this->assertSame(1400, $this->prix($scie), $cas);
            $this->resa->base->ecrire('UPDATE reservations SET annulee = ?', [$this->resa->base->maintenant()]);
        }
    }

    public function test_un_forfait_depasse_garde_les_premieres_heures(): void {
        $p = $this->resa->planning;
        $ana = $this->membre('Ana', ['machines-bois', 'electroportatif']);
        $f = $this->forfait($ana, 'menuiserie', 2);
        // The bench carries both machines, counted for nothing: two hours, then one, on a package of two.
        $etabli = $this->reserver($ana, 'etabli', '14:00', '17:00');
        [$scie, $raboteuse] = [$this->reserver($ana, 'scie-sur-table', '14:00', '16:00'), $this->reserver($ana, 'raboteuse-degauchisseuse', '16:00', '17:00')];
        foreach ([$scie, $raboteuse] as $id) {
            $this->resa->reglements->regler($id, 'forfait', null, $f);
        }
        $p->annuler($etabli, $ana);
        $this->assertSame(['forfait', 'a-regler', 0], [$p->une($scie)['reglement'], $p->une($raboteuse)['reglement'], $this->reste($ana, $f)]);
    }

    public function test_forfait_partage_par_une_structure(): void {
        $structure = ['structure_id' => $this->resa->base->inserer('structures', ['nom' => 'Atelier Vert'])];
        $ana = $this->membre('Ana', ['decoupe-laser'], $structure);
        $bob = $this->membre('Bob', ['decoupe-laser'], $structure);
        $cyr = $this->membre('Cyr', ['decoupe-laser']);
        $f = $this->forfait($ana, 'laser', 4, true);
        $a = $this->reserver($ana, 'laser', '14:00', '16:00', '2027-01-07');
        $b = $this->reserver($bob, 'laser', '16:00', '17:00', '2027-01-07');
        $c = $this->reserver($cyr, 'laser', '17:00', '18:00', '2027-01-07');
        $this->resa->reglements->regler($a, 'forfait', null, $f);
        $this->resa->reglements->regler($b, 'forfait', null, $f);
        $this->refuse('ne couvre pas', fn() => $this->resa->reglements->regler($c, 'forfait', null, $f));
        $this->assertSame([60, 60], [$this->reste($ana, $f), $this->reste($bob, $f)]);
        $this->assertSame([], $this->resa->reglements->forfaits($cyr, null));
        // Ana leaves and erases her account: the two hours she used do not come back to the structure.
        $this->allerA('2027-01-07 18:00');
        $this->resa->supprimerMembre($ana);
        $this->assertSame(60, $this->reste($bob, $f));
        // Nor Bob's, when the daily clean-up erases him three years later.
        $eva = $this->membre('Eva', [], ['adhesion_fin' => '2030-12-31'] + $structure);
        $this->resa->base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', ['2027-01-07', $bob]);
        $this->allerA('2030-01-09 09:00');
        $this->resa->purger();
        $this->assertNull($this->resa->membres->trouver($bob));
        $this->assertSame(60, $this->reste($eva, $f));
    }

    public function test_un_membre_ne_part_pas_seul_pendant_qu_il_utilise_une_machine(): void {
        foreach (['laser' => 'Its price is known', 'atelier-metal' => 'Its price is not'] as $machine => $cas) {
            $this->allerA(self::LUNDI);
            $ana = $this->membre('Ana', ['decoupe-laser', 'metallerie']);
            $id = $this->reserver($ana, $machine, '10:00', '12:00');
            foreach (['10:00', '11:59', ...($machine === 'laser' ? ['12:30'] : [])] as $heure) {
                $this->allerA(self::MARDI . " $heure");
                $this->refuse('à régler', fn() => $this->resa->supprimerMembre($ana));
            }
            $this->resa->planning->noterPresence($id, false);
            $this->resa->supprimerMembre($ana);
            $this->assertNull($this->resa->membres->trouver($ana), $cas);
        }
        // Nothing holds back who owes nothing: settled, or carried by another booking that is.
        $this->allerA(self::LUNDI);
        $bob = $this->membre('Bob', ['machines-bois', 'electroportatif']);
        $scie = $this->reserver($bob, 'scie-a-ruban', '14:00', '15:00');
        $this->reserver($bob, 'etabli', '14:00', '15:00');
        $this->allerA(self::MARDI . ' 14:30');
        $this->resa->reglements->regler($scie, 'regle');
        $this->resa->supprimerMembre($bob);
        $this->assertNull($this->resa->membres->trouver($bob));
    }
}
