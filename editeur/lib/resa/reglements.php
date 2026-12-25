<?php
// What the bookings cost and how they are settled. Nothing is paid here: the team takes the payment at the FabLab
// (or bought hours count it down) and notes it.

final class reglements {
    public const MODES = ['a-regler' => 'À régler', 'regle' => 'Réglé', 'forfait' => 'Sur forfait', 'gratuit' => 'Gratuit'];

    /** Bookings left to settle, once held: not cancelled, not missed. */
    private const A_REGLER = "r.annulee IS NULL AND r.reglement = 'a-regler' AND coalesce(r.presence, 1) = 1";

    public function __construct(private base $base) {
    }

    /**
     * Price of a booking in cents: hours by the hour, at the price it was made at, or null when the machine had none and
     * still has none. A price common to a workshop is paid once for two machines used at the same time: the booking made
     * first carries it.
     *
     * @param array $r A row of planning's lists, or a booking to come (id null).
     */
    public function montant(array $r): ?int {
        if (self::offert($r)) {
            return 0;
        }
        $tarif = $this->tarif($r);
        return $tarif === null ? null : (int) round($tarif['heure'] * $this->minutes($r) / 60);
    }

    /** Whether a price of 0 comes from the common price, carried by another booking of the same time: not a gift. */
    public function compris(array $r): bool {
        return !self::offert($r) && ($this->tarif($r)['heure'] ?? 0) > 0 && $this->minutes($r) === 0;
    }

    /** Free of charge: noted so on the booking, when it was made by a member who pays nothing or by the team since. What
     *  a member already owes does not go away when they stop paying. */
    private static function offert(array $r): bool {
        return ($r['reglement'] ?? '') === 'gratuit' || (!isset($r['id']) && !empty($r['gratuit']));
    }

    /** heure and commun of the price a booking was made at, else of today's; null when there is none. */
    private function tarif(array $r): ?array {
        return isset($r['heure']) ? $r : $this->base->ligne('SELECT heure, commun FROM tarifs WHERE id = ?', [$r['tarif_id']]);
    }

    /** Minutes a booking is paid for, in euros or on a package. */
    private function minutes(array $r): int {
        return resa_minutes($r['debut'], $r['fin']) - (($this->tarif($r)['commun'] ?? 0) ? $this->dejaCompte($r) : 0);
    }

    /** Minutes of this booking already carried by the member's earlier ones at the same common price, if they came. */
    private function dejaCompte(array $r): int {
        $avant = $this->base->lire('SELECT max(r.debut, :d) AS debut, min(r.fin, :f) AS fin FROM reservations r JOIN machines m ON m.id = r.machine_id
            WHERE r.membre_id = :m AND coalesce(r.tarif_id, m.tarif_id) = :t AND r.annulee IS NULL AND coalesce(r.presence, 1) = 1
            AND r.id < :id AND r.debut < :f AND r.fin > :d ORDER BY 1',
            ['d' => $r['debut'], 'f' => $r['fin'], 'm' => $r['membre_id'], 't' => $r['tarif_id'], 'id' => $r['id'] ?? PHP_INT_MAX]);
        $minutes = 0;
        $jusque = $r['debut'];
        foreach ($avant as $a) {
            $debut = max($a['debut'], $jusque);
            if ($debut < $a['fin']) {
                $minutes += resa_minutes($debut, $a['fin']);
                $jusque = $a['fin'];
            }
        }
        return $minutes;
    }

    /**
     * Runs $faire, after which a booking no longer carries the common price (cancelled, or the member did not come): the
     * ones it carried, settled at 0, are to settle again. One it carried in part keeps the amount received: the team
     * corrects it by hand if it wants the rest. The ones on a package now count their own hours on it: past what it
     * holds, the last ones are to settle again too.
     */
    public function sansElle(array $r, \Closure $faire): void {
        $suivantes = fn(string $ou): array => $this->lignes("r.membre_id = :m AND r.id > :id AND r.debut < :f AND r.fin > :d AND r.annulee IS NULL
            AND $ou", ['m' => $r['membre_id'], 'id' => $r['id'], 'd' => $r['debut'], 'f' => $r['fin']]);
        $portees = array_filter($suivantes("r.reglement = 'regle' AND r.montant = 0"), $this->compris(...));
        $faire();
        foreach ($portees as $p) {
            if ($this->montant($p) !== 0) {
                $this->base->ecrire('UPDATE reservations SET reglement = \'a-regler\', montant = NULL WHERE id = ?', [$p['id']]);
            }
        }
        foreach (array_reverse($suivantes("r.reglement = 'forfait'")) as $p) {
            if ((array_column($this->forfaits($p['membre_id'], $p['structure_id']), 'reste', 'id')[$p['forfait_id']] ?? 0) < 0) {
                $this->base->ecrire('UPDATE reservations SET reglement = \'a-regler\', forfait_id = NULL WHERE id = ?', [$p['id']]);
            }
        }
    }

    /**
     * Notes how a booking is settled. One that was cancelled only goes back to 'a-regler': its amount was given back, it
     * leaves the list.
     *
     * @param ?int $montant Cents really paid; null: the price worked out.
     */
    public function regler(int $id, string $mode, ?int $montant = null, ?int $forfait_id = null): void {
        if (!isset(self::MODES[$mode]) || ($montant !== null && $montant < 0)) {
            throw new resa_exception('Règlement refusé.');
        }
        $this->base->transaction(function () use ($id, $mode, $montant, $forfait_id): void {
            $r = $this->base->ligne(planning::LISTE . ' WHERE r.id = ?', [$id]);
            if ($r === null || ($r['annulee'] !== null && $mode !== 'a-regler')) {
                throw new resa_exception('Réservation introuvable, ou annulée entre-temps.');
            }
            if ($r['membre_id'] === null && $r['annulee'] === null) {
                throw new resa_exception('Ce compte est effacé : son règlement ne change plus.');
            }
            // Counted afresh: the booking may move from one package to another.
            $this->base->ecrire('UPDATE reservations SET reglement = ?, montant = NULL, forfait_id = NULL WHERE id = ?', ['a-regler', $id]);
            if ($mode === 'forfait') {
                $forfait = array_column($this->forfaits($r['membre_id'], $r['structure_id']), null, 'id')[$forfait_id ?? 0] ?? null;
                if ($forfait === null || $forfait['tarif_id'] !== $r['tarif_id'] || substr($r['debut'], 0, 10) < $forfait['du']
                    || ($forfait['au'] !== null && substr($r['debut'], 0, 10) > $forfait['au'])) {
                    throw new resa_exception('Ce forfait ne couvre pas cette réservation.');
                }
                if ($forfait['reste'] < $this->minutes($r)) {
                    throw new resa_exception('Il ne reste que ' . resa_duree(max(0, $forfait['reste'])) . ' sur ce forfait.');
                }
            }
            $this->base->ecrire('UPDATE reservations SET reglement = ?, montant = ?, forfait_id = ? WHERE id = ?',
                [$mode, $mode === 'regle' ? $montant ?? $this->montant(['reglement' => ''] + $r) ?? 0 : null, $mode === 'forfait' ? $forfait_id : null, $id]);
        });
    }

    /** Packages a member can use, their own and their structure's, with the minutes left. */
    public function forfaits(int $membre_id, ?int $structure_id): array {
        $forfaits = $this->base->lire('SELECT f.*, t.nom AS tarif, s.nom AS structure FROM forfaits f JOIN tarifs t ON t.id = f.tarif_id
            LEFT JOIN structures s ON s.id = f.structure_id WHERE f.membre_id = ? OR f.structure_id = ? ORDER BY f.du DESC, f.id DESC',
            [$membre_id, $structure_id]);
        return array_map(fn(array $f): array => $f + ['reste' => $f['minutes'] - array_sum(array_map($this->minutes(...),
            $this->base->lire(planning::LISTE . ' WHERE r.forfait_id = ? AND r.annulee IS NULL', [$f['id']])))], $forfaits);
    }

    /**
     * Before a member is erased: the hours they used on their structure's packages stay used (one minute at least is
     * left, as the table asks; no booking is that short), and what they paid stays counted, without them.
     */
    public function garderConsommees(int $membre_id): void {
        foreach ($this->base->lire(planning::LISTE . ' WHERE r.membre_id = ? AND r.annulee IS NULL
            AND r.forfait_id IN (SELECT id FROM forfaits WHERE structure_id IS NOT NULL)', [$membre_id]) as $r) {
            $this->base->ecrire('UPDATE forfaits SET minutes = max(1, minutes - ?) WHERE id = ?', [$this->minutes($r), $r['forfait_id']]);
        }
        $this->base->ecrire('UPDATE reservations SET membre_id = NULL WHERE membre_id = ? AND reglement = \'regle\' AND montant > 0', [$membre_id]);
    }

    /** @param float $heures Hours bought. @param bool $partage True: for the member's whole structure. */
    public function ajouterForfait(array $membre, string $tarif_id, float $heures, string $du, string $au, bool $partage, string $par): void {
        $minutes = (int) round($heures * 60);
        if ($minutes <= 0 || $minutes > 60000 || !resa_jour_valide($du) || ($au !== '' && (!resa_jour_valide($au) || $au < $du))) {
            throw new resa_exception('Forfait refusé : un nombre d’heures, un premier jour et, s’il y en a un, un dernier jour.');
        }
        if ($this->base->valeur('SELECT count(*) FROM tarifs WHERE id = ?', [$tarif_id]) === 0) {
            throw new resa_exception('Tarif introuvable.');
        }
        if ($partage && $membre['structure_id'] === null) {
            throw new resa_exception('Ce membre n’est rattaché à aucune structure.');
        }
        $this->base->inserer('forfaits', ['membre_id' => $partage ? null : $membre['id'], 'structure_id' => $partage ? $membre['structure_id'] : null,
            'tarif_id' => $tarif_id, 'minutes' => $minutes, 'du' => $du, 'au' => $au ?: null, 'par' => $par]);
    }

    public function retirerForfait(int $id): void {
        if ($this->base->valeur('SELECT count(*) FROM reservations WHERE forfait_id = ?', [$id]) > 0) {
            throw new resa_exception('Ce forfait a déjà servi : il reste dans l’historique.');
        }
        $this->base->ecrire('DELETE FROM forfaits WHERE id = ?', [$id]);
    }

    /**
     * Bookings between two days, with their price ('prix'): the list the team settles and exports. One that was paid then
     * cancelled stays there ('annulee'), since its amount was received; so does the one of a member erased since.
     */
    public function liste(string $du, string $au, string $mode = ''): array {
        return $this->lignes('r.debut >= :du AND r.debut < :au AND (:mode = \'\' OR r.reglement = :mode)
            AND (r.annulee IS NULL OR (r.reglement = \'regle\' AND r.montant > 0))', ['du' => "$du 00:00", 'au' => "$au 24:00", 'mode' => $mode]);
    }

    /** Among them, the ones left to settle: finished, and not missed. $du '': since the first one. */
    public function dus(string $du, string $au): array {
        return $this->lignes('r.debut >= :du AND r.debut < :au AND r.fin <= :t AND ' . self::A_REGLER,
            ['du' => "$du 00:00", 'au' => "$au 24:00", 't' => $this->base->maintenant()]);
    }

    /** What a member still owes for bookings already held, in cents. */
    public function du(int $membre_id): int {
        return array_sum(array_column($this->lignes('r.membre_id = :m AND r.fin <= :t AND ' . self::A_REGLER,
            ['m' => $membre_id, 't' => $this->base->maintenant()]), 'prix'));
    }

    /** Whether a booking of this member has begun and is not settled. One without a price holds
     *  the member back only while they use the machine. */
    public function resteARegler(int $membre_id): bool {
        $t = $this->base->maintenant();
        return array_filter($this->lignes('r.membre_id = :m AND r.debut <= :t AND ' . self::A_REGLER, ['m' => $membre_id, 't' => $t]),
            static fn(array $r): bool => $r['prix'] === null ? $r['fin'] > $t : $r['prix'] > 0) !== [];
    }

    /** @param string $ou Condition written in the code above, never taken from a request. */
    private function lignes(string $ou, array $valeurs): array {
        return array_map(fn(array $r): array => ['prix' => $r['montant'] ?? ($r['reglement'] === 'forfait' ? null : $this->montant($r))] + $r,
            $this->base->lire(planning::LISTE . " WHERE $ou ORDER BY r.debut", $valeurs));
    }
}
