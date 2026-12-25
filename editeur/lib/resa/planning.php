<?php
// Machine time. The rules, all checked again inside the transaction that books (docs/reservations.md):
// - the machine is open, the member is up to date on that day and has every training the machine requires;
// - the booking fits in one opening range of its space, cleaning time included, outside the closures;
// - no session of the agenda that teaches one of its trainings uses the machine at that time;
// - at no moment more people than the machine takes, nor than its space takes, all machines together.
// A person on two machines of the same space counts once. The people of a session held in a space are in it too.

final class planning {
    /** Bookings start and end on the half hour. */
    public const PAS = 30;

    /** Alerts on the half hours that a closure takes: nobody will be told that they are free. */
    public const ALERTES_FERMEES = 'DELETE FROM alertes WHERE EXISTS (SELECT 1 FROM fermetures f JOIN machines m ON m.id = alertes.machine_id
        WHERE (f.espace_id IS NULL OR f.espace_id = m.espace_id) AND (f.machine_id IS NULL OR f.machine_id = m.id)
        AND f.au > alertes.debut AND f.du < strftime(\'%Y-%m-%d %H:%M\', alertes.debut, \'+' . self::PAS . ' minutes\'))';

    public function __construct(private base $base, private courriers $courriers, private reglements $reglements, private string $adresse) {
    }

    // ---------- What there is ----------

    /** Spaces with their machines, in order. @return array<int, array<string, mixed>> */
    public function espaces(bool $retirees = false): array {
        $machines = [];
        foreach ($this->base->lire('SELECT id FROM machines WHERE etat <> ? OR ? ORDER BY ordre, nom', ['retiree', $retirees]) as $m) {
            $m = $this->machine($m['id']);
            $machines[$m['espace_id']][] = $m;
        }
        return array_map(static fn(array $e): array => $e + ['machines' => $machines[$e['id']] ?? []],
            $this->base->lire('SELECT * FROM espaces ORDER BY ordre, nom'));
    }

    /** One machine with its space, its price and the trainings it requires. */
    public function machine(string $id): ?array {
        $m = $this->base->ligne('SELECT m.*, e.nom AS espace, e.personnes, e.nettoyage, t.heure, t.commun, t.nom AS tarif,
            t.note AS tarif_note FROM machines m JOIN espaces e ON e.id = m.espace_id LEFT JOIN tarifs t ON t.id = m.tarif_id
            WHERE m.id = ?', [$id]);
        return $m === null ? null : $m + ['formations' => $this->base->lire('SELECT f.* FROM machine_formations mf
            JOIN formations f ON f.id = mf.formation_id WHERE mf.machine_id = ? ORDER BY f.nom', [$id])];
    }

    /** Opening ranges of a machine on a day, closures and sessions taken out. @return array<int, array{0: string, 1: string}> */
    public function plages(array $machine, string $jour): array {
        if ($this->base->reglage('feries', '1') === '1' && resa_ferie($jour)) {
            return [];
        }
        $n = (int) date('N', (int) strtotime($jour));
        $rang = intdiv((int) substr($jour, 8, 2) - 1, 7) + 1;
        $propres = $this->base->valeur('SELECT count(*) FROM ouvertures WHERE espace_id = ?', [$machine['espace_id']]) > 0;
        $plages = [];
        foreach ($this->base->lire('SELECT de, a FROM ouvertures WHERE espace_id IS ? AND jour = ? AND (rang IS NULL OR rang = ?) ORDER BY de',
            [$propres ? $machine['espace_id'] : null, $n, $rang]) as $o) {
            // Hours that touch are one range: a booking goes across, and the cleaning is only kept at the end.
            $derniere = array_key_last($plages);
            if ($derniere !== null && $plages[$derniere][1] === "$jour $o[de]") {
                $plages[$derniere][1] = "$jour $o[a]";
            } else {
                $plages[] = ["$jour $o[de]", "$jour $o[a]"];
            }
        }
        $fermetures = $this->base->lire('SELECT du, au FROM fermetures WHERE du < ? AND au > ?
            AND (espace_id IS NULL OR espace_id = ?) AND (machine_id IS NULL OR machine_id = ?) ORDER BY du',
            ["$jour 24:00", "$jour 00:00", $machine['espace_id'], $machine['id']]);
        foreach ([...$fermetures, ...$this->seances($machine, "$jour 00:00", "$jour 24:00")] as $f) {
            $reste = [];
            foreach ($plages as [$de, $a]) {
                array_push($reste, ...array_filter([[$de, min($a, $f['du'])], [max($de, $f['au']), $a]],
                    static fn(array $p): bool => $p[0] < $p[1]));
            }
            $plages = $reste;
        }
        return $plages;
    }

    /** Days that can be booked, from today: '2027-01-05' => whether the machine opens that day. */
    public function jours(array $machine, ?int $combien = null): array {
        $jours = [];
        for ($i = 0; $i <= ($combien ?? $this->horizon()); $i++) {
            $jour = date('Y-m-d', (int) strtotime($this->base->aujourdhui() . " +$i days"));
            $jours[$jour] = $this->plages($machine, $jour) !== [];
        }
        return $jours;
    }

    /** Sessions of the agenda that use a machine between two times: they teach one of its trainings, and their time is published. */
    private function seances(array $machine, string $du, string $au): array {
        return $this->base->lire('SELECT DISTINCT s.titre, s.debut AS du, s.fin AS au FROM seances s
            JOIN formations f ON f.code <> \'\' AND substr(s.code, 1, length(f.code)) = f.code
            JOIN machine_formations mf ON mf.formation_id = f.id WHERE mf.machine_id = ? AND ' . seances::OUVERTE . ' AND s.heure = 1
            AND s.debut < ? AND s.fin > ? ORDER BY s.debut', [$machine['id'], $au, $du]);
    }

    /** Bookings not over whose machine a session took afterwards: both hold until the team chooses. @return array<int, string> Number → start. */
    public function prisesParSeance(): array {
        return array_column($this->base->lire('SELECT DISTINCT r.id, r.debut FROM reservations r JOIN machine_formations mf ON mf.machine_id = r.machine_id
            JOIN formations f ON f.id = mf.formation_id AND f.code <> \'\' JOIN seances s ON substr(s.code, 1, length(f.code)) = f.code
            WHERE r.annulee IS NULL AND r.fin > ? AND ' . seances::OUVERTE . ' AND s.heure = 1 AND s.debut < r.fin AND s.fin > r.debut',
            [$this->base->maintenant()]), 'debut', 'id');
    }

    /** Bookings not over, in a space that has too many people with those who registered for a session afterwards: all hold
     *  until the team chooses. Too many by the bookings alone: depassements(). @return array<int, string> Number → start. */
    public function prisesEnTrop(): array {
        return array_column(array_filter($this->base->lire('SELECT r.id, r.debut, r.fin, e.id AS espace, e.personnes, e.nettoyage FROM reservations r
            JOIN machines m ON m.id = r.machine_id JOIN espaces e ON e.id = m.espace_id WHERE r.annulee IS NULL AND r.fin > ? AND e.personnes IS NOT NULL
            AND EXISTS (SELECT 1 FROM seances s WHERE s.debut < strftime(\'%Y-%m-%d %H:%M\', r.fin, \'+\' || e.nettoyage || \' minutes\') AND s.fin > r.debut)',
            [$this->base->maintenant()]), function (array $r): bool {
                $libre = resa_plus($r['fin'], $r['nettoyage']);  // the cleaning keeps the place, as in plein()
                $pointe = fn(bool $seances): int => self::pointe($this->occupations($r['espace'], $r['debut'], $libre, $seances), $r['debut'], $libre);
                return $pointe(true) > max($r['personnes'], $pointe(false));
            }), 'debut', 'id');
    }

    /**
     * The half hours of a day for one machine, as anybody sees them, or as a member does ($membre, or only their number).
     *
     * @return array<int, array{debut: string, fin: string, etat: string, restantes: int}> etat: libre, complet, moi (the
     *         member's own booking), tard (closer than the notice asked of the member), passe; restantes: people it still takes.
     */
    public function demiHeures(array $machine, string $jour, int $moi = 0, ?array $membre = null): array {
        $moi = $membre['id'] ?? $moi;
        $occupations = $this->occupations($machine['espace_id'], "$jour 00:00", "$jour 24:00");
        $maintenant = $this->base->maintenant();
        $limite = $this->auPlusTot($membre);
        $cases = [];
        foreach ($this->plages($machine, $jour) as [$de, $a]) {
            // A closure or a session may end at 14:10: the next booking starts at 14:30.
            $t = resa_plus($de, (self::PAS - (int) substr($de, -2) % self::PAS) % self::PAS);
            for (; ($fin = resa_plus($t, self::PAS)) <= $a; $t = $fin) {
                // The cleaning time must fit too: the last half hour of the workshop is for it.
                if (resa_plus($fin, $machine['nettoyage']) > $a) {
                    break;
                }
                $cases[] = ['debut' => $t, 'fin' => $fin, 'etat' => match (true) {
                    $t < $maintenant => 'passe',
                    self::estAMoi($machine, $occupations, $t, $fin, $moi) => 'moi',
                    $t < $limite => 'tard',
                    default => $this->plein($machine, $occupations, $t, $fin, $moi) === null ? 'libre' : 'complet',
                }, 'restantes' => self::restantes($machine, $occupations, $t, $fin, $moi)];
            }
        }
        return $cases;
    }

    /** First half hour free within the next days, for anybody or for this member, or null. */
    public function prochain(array $machine, int $jours = 14, ?array $membre = null): ?string {
        foreach ($machine['etat'] === 'ouverte' ? array_keys(array_filter($this->jours($machine, min($jours, $this->horizon())))) : [] as $jour) {
            foreach ($this->demiHeures($machine, $jour, 0, $membre) as $case) {
                if ($case['etat'] === 'libre') {
                    return $case['debut'];
                }
            }
        }
        return null;
    }

    /** Ends possible for a booking that starts at $debut. @return array<int, string> */
    public function fins(array $membre, array $machine, string $debut): array {
        $fins = [];
        for ($fin = resa_plus($debut, self::PAS); substr($fin, 0, 10) === substr($debut, 0, 10); $fin = resa_plus($fin, self::PAS)) {
            if ($this->refus($membre, $machine, $debut, $fin) !== null) {
                break;
            }
            $fins[] = $fin;
        }
        return $fins;
    }

    // ---------- Rules ----------

    /** Why this member cannot book this machine at all, or null: what the page says before any date is chosen. */
    public function refusMembre(array $membre, array $machine, ?string $jour = null): ?string {
        if ($membre['suspendu']) {
            return 'Votre compte est suspendu : contactez l’équipe du FabLab.';
        }
        $manque = array_diff(array_column($machine['formations'], 'id'),
            array_column($this->base->lire('SELECT formation_id FROM habilitations WHERE membre_id = ?', [$membre['id']]), 'formation_id'));
        if ($manque !== []) {
            $noms = array_column(array_filter($machine['formations'], static fn(array $f): bool => in_array($f['id'], $manque, true)), 'nom');
            return 'Formation à suivre avant de réserver cette machine : ' . implode(', ', $noms) . '.';
        }
        if (!membres::aJour($membre, $jour ?? $this->base->aujourdhui())) {
            return $jour !== null && membres::aJour($membre, $this->base->aujourdhui())
                ? 'Votre adhésion se termine avant cette date : renouvelez-la pour réserver ce jour-là.'
                : 'Votre adhésion n’est pas à jour : adhérez ou renouvelez-la pour réserver.';
        }
        return null;
    }

    /**
     * Why this booking is refused, or null. The team books outside the opening hours and without notice when it wants
     * to; it goes past neither the trainings nor the number of people.
     */
    public function refus(array $membre, array $machine, string $debut, string $fin, bool $equipe = false): ?string {
        $etats = ['panne' => 'Cette machine est en panne.', 'fermee' => 'Cette machine n’est pas ouverte à la réservation.',
            'retiree' => 'Cette machine n’est plus au FabLab.'];
        return $etats[$machine['etat']]
            ?? $this->refusMembre($membre, $machine, substr($debut, 0, 10))
            ?? $this->refusHoraire($membre, $machine, $debut, $fin, $equipe)
            ?? $this->refusSeance($machine, $debut, $fin)
            ?? $this->plein($machine, $this->occupations($machine['espace_id'], $debut, $fin), $debut, $fin, $membre['id']);
    }

    private function refusHoraire(array $membre, array $machine, string $debut, string $fin, bool $equipe): ?string {
        $forme = '~^\d{4}-\d\d-\d\d ([01]\d|2[0-3]):(00|30)\z~';
        if (!preg_match($forme, $debut) || !preg_match($forme, $fin) || !resa_jour_valide(substr($debut, 0, 10))
            || !resa_jour_valide(substr($fin, 0, 10)) || $debut >= $fin) {
            return 'Horaire refusé : choisissez un début, puis une fin, à l’heure ou à la demi-heure.';
        }
        if ($equipe) {
            return resa_minutes($debut, $fin) > 7 * 1440 ? 'Une réservation dure 7 jours au plus.' : null;
        }
        if ($debut < $this->base->maintenant()) {
            return 'Ce créneau est déjà passé.';
        }
        if ($debut < $this->auPlusTot($membre)) {
            return 'Ce créneau est trop proche : réservez au moins ' . $this->preavis($membre) . "\u{a0}h à l’avance.";
        }
        if (substr($debut, 0, 10) > date('Y-m-d', (int) strtotime($this->base->aujourdhui() . ' +' . $this->horizon() . ' days'))) {
            return 'Ce jour n’est pas encore ouvert à la réservation.';
        }
        $max = (int) $this->base->reglage('max_a_venir', '0');
        if ($max > 0 && $this->base->valeur('SELECT count(*) FROM reservations WHERE membre_id = ? AND annulee IS NULL AND fin > ?',
            [$membre['id'], $this->base->maintenant()]) >= $max) {
            return 'Vous avez déjà ' . ($max === 1 ? 'une réservation à venir, le maximum : annulez-la' : "$max réservations à venir, le maximum : annulez-en une")
                . ' depuis votre compte pour en prendre une autre.';
        }
        $propre = resa_plus($fin, $machine['nettoyage']);
        foreach ($this->plages($machine, substr($debut, 0, 10)) as [$de, $a]) {
            if ($de <= $debut && $propre <= $a) {
                return null;
            }
        }
        return $this->refusSeance($machine, $debut, $fin) ?? 'Ce créneau est en dehors des heures d’ouverture'
            . ($machine['nettoyage'] ? ' (il faut aussi garder ' . resa_duree($machine['nettoyage']) . ' de nettoyage avant la fermeture)' : '') . '.';
    }

    /** Why a session of the agenda keeps this machine, for the team too, or null. */
    private function refusSeance(array $machine, string $debut, string $fin): ?string {
        $seance = $this->seances($machine, $debut, resa_plus($fin, $machine['nettoyage']))[0] ?? null;
        return $seance === null ? null : "Une séance occupe cette machine à ce moment-là : « $seance[titre] », "
            . resa_jour($seance['du']) . ' à ' . resa_heure($seance['du']) . '.';
    }

    /** Hours of notice asked of a member; of anybody else, the general rule. */
    public function preavis(?array $membre): int {
        return ($membre['structure_id'] ?? null) === null ? (int) $this->base->reglage('preavis', '0') : (int) $this->base->reglage('preavis_club', '48');
    }

    /** First time a member can book, their notice counted. */
    private function auPlusTot(?array $membre): string {
        return date('Y-m-d H:i', $this->base->heure() + 3600 * $this->preavis($membre));
    }

    /** Whether the member has already booked this machine at that time. */
    private static function estAMoi(array $machine, array $occupations, string $debut, string $fin, int $moi): bool {
        return array_filter($occupations, static fn(array $o): bool => $o['membre_id'] === $moi && $o['machine_id'] === $machine['id']
            && $o['debut'] < $fin && $debut < $o['fin']) !== [];
    }

    /** Why there is no room left, or null. $occupations: everybody in the space around that time. */
    private function plein(array $machine, array $occupations, string $debut, string $fin, int $moi): ?string {
        if (self::estAMoi($machine, $occupations, $debut, $fin, $moi)) {
            return 'Vous avez déjà réservé cette machine à ce moment-là.';
        }
        $surMachine = array_filter($occupations, static fn(array $o): bool => $o['machine_id'] === $machine['id']);
        $autres = static fn(array $o): bool => $o['membre_id'] !== $moi;
        $libre = resa_plus($fin, $machine['nettoyage']);
        if (self::pointe(array_filter($surMachine, $autres), $debut, $libre) >= $machine['places']) {
            return $machine['places'] === 1 ? 'Cette machine est déjà réservée sur ce créneau.'
                : "Complet sur ce créneau : $machine[places] personnes au plus sur « $machine[nom] ».";
        }
        if ($machine['personnes'] !== null && self::pointe(array_filter($occupations, $autres), $debut, $libre) >= $machine['personnes']) {
            return "L’espace « $machine[espace] » est complet sur ce créneau : "
                . ($machine['personnes'] === 1 ? 'une seule personne' : "$machine[personnes] personnes au plus") . ' en même temps.';
        }
        return null;
    }

    /** People the machine still takes then, by the two limits of plein(): its own places, and the people of its space. */
    private static function restantes(array $machine, array $occupations, string $debut, string $fin, int $moi): int {
        $autres = array_filter($occupations, static fn(array $o): bool => $o['membre_id'] !== $moi);
        $libre = resa_plus($fin, $machine['nettoyage']);
        $n = $machine['places'] - self::pointe(array_filter($autres, static fn(array $o): bool => $o['machine_id'] === $machine['id']), $debut, $libre);
        return max(0, $machine['personnes'] === null ? $n : min($n, $machine['personnes'] - self::pointe($autres, $debut, $libre)));
    }

    /** Largest number of different people present at the same moment between $debut and $fin. */
    private static function pointe(array $occupations, string $debut, string $fin): int {
        $instants = [$debut, ...array_filter(array_column($occupations, 'debut'), static fn(string $t): bool => $t > $debut && $t < $fin)];
        $max = 0;
        foreach ($instants as $t) {
            $presents = array_filter($occupations, static fn(array $o): bool => $o['debut'] <= $t && $t < $o['libre']);
            $max = max($max, count(array_unique(array_column($presents, 'membre_id'))));
        }
        return $max;
    }

    /** Bookings of a space that hold between two times, cleaning included ('libre': when the place is free again), and the
     *  people of the sessions held there ($seances). */
    private function occupations(string $espace, string $debut, string $fin, bool $seances = true): array {
        $nettoyage = (int) $this->base->valeur('SELECT nettoyage FROM espaces WHERE id = ?', [$espace]);
        $reservations = array_map(static fn(array $r): array => $r + ['libre' => resa_plus($r['fin'], $nettoyage)],
            // Somebody erased since is still there until the end: a person apart, whose number is nobody's.
            $this->base->lire('SELECT r.id, coalesce(r.membre_id, -r.id) AS membre_id, r.machine_id, r.debut, r.fin FROM reservations r
                JOIN machines m ON m.id = r.machine_id WHERE m.espace_id = ? AND r.annulee IS NULL AND r.debut < ? AND r.fin > ?',
                [$espace, resa_plus($fin, $nettoyage), resa_plus($debut, -$nettoyage)]));
        // In the space, but on no machine; and no cleaning is known of after a session.
        return !$seances ? $reservations : [...$reservations, ...$this->base->lire('SELECT i.membre_id, \'\' AS machine_id, s.debut, s.fin, s.fin AS libre
            FROM seances s JOIN inscriptions i ON i.seance_id = s.id AND i.etat = \'inscrit\' WHERE ' . seances::OUVERTE . ' AND s.heure = 1
            AND s.debut < ? AND s.fin > ? AND EXISTS (SELECT 1 FROM formations f JOIN machine_formations mf ON mf.formation_id = f.id
            JOIN machines m ON m.id = mf.machine_id WHERE f.code <> \'\' AND substr(s.code, 1, length(f.code)) = f.code
            AND m.espace_id = ? AND m.etat <> \'retiree\')', [resa_plus($fin, $nettoyage), $debut, $espace])];
    }

    /** Most people at once in a space between two times, sessions included. */
    public function personnes(string $espace, string $debut, string $fin): int {
        return self::pointe($this->occupations($espace, $debut, $fin), $debut, $fin);
    }

    /**
     * Coming moments when a space, or one of its machines, has more people than it takes: its limit was lowered or a
     * machine moved there, and the bookings already taken are kept. Bookings alone: the people of a session are not
     * cancelled from the planning.
     *
     * @return array<int, array{jour: string, heure: string, nom: string, personnes: int, limite: int}> One line for each
     *         stretch of time, from its start, with the most people at once; nom: the space or the machine.
     */
    public function depassements(string $espace_id): array {
        $maintenant = $this->base->maintenant();
        $occupations = $this->occupations($espace_id, $maintenant, '9999-12-30 00:00', false);
        $trop = [];
        foreach ($this->base->lire('SELECT NULL AS id, nom, personnes AS limite FROM espaces WHERE id = :e AND personnes IS NOT NULL
            UNION ALL SELECT id, nom, places FROM machines WHERE espace_id = :e', ['e' => $espace_id]) as $l) {
            $ici = array_filter($occupations, static fn(array $o): bool => $l['id'] === null || $o['machine_id'] === $l['id']);
            $instants = array_unique(array_map(static fn(string $t): string => max($t, $maintenant), [...array_column($ici, 'debut'), ...array_column($ici, 'libre')]));
            sort($instants);
            $suite = false;
            foreach ($instants as $t) {
                $n = self::pointe($ici, $t, $t);
                if ($n > $l['limite'] && $suite) {
                    $trop[array_key_last($trop)]['personnes'] = max($n, $trop[array_key_last($trop)]['personnes']);
                } elseif ($n > $l['limite']) {
                    $trop[] = ['jour' => substr($t, 0, 10), 'heure' => substr($t, 11), 'nom' => $l['nom'], 'personnes' => $n, 'limite' => $l['limite']];
                }
                $suite = $n > $l['limite'];
            }
        }
        usort($trop, static fn(array $a, array $b): int => "$a[jour] $a[heure]" <=> "$b[jour] $b[heure]");
        return $trop;
    }

    private function horizon(): int {
        return max(1, (int) $this->base->reglage('horizon', '60'));
    }

    // ---------- Bookings ----------

    /** @param string $par Team account that books for the member, '' for the member. @return int Number of the booking. */
    public function reserver(int $membre_id, string $machine_id, string $debut, string $fin, string $par = ''): int {
        return $this->base->transaction(function () use ($membre_id, $machine_id, $debut, $fin, $par): int {
            $membre = $this->base->ligne('SELECT * FROM membres WHERE id = ?', [$membre_id]) ?? throw new resa_exception('Membre introuvable.');
            $machine = $this->machine($machine_id) ?? throw new resa_exception('Machine introuvable.');
            $refus = $this->refus($membre, $machine, $debut, $fin, $par !== '');
            if ($refus !== null) {
                throw new resa_exception($refus);
            }
            $id = $this->base->inserer('reservations', ['membre_id' => $membre_id, 'machine_id' => $machine_id, 'debut' => $debut,
                'fin' => $fin, 'par' => $par, 'reglement' => $membre['gratuit'] ? 'gratuit' : 'a-regler', 'cree' => $this->base->maintenant(),
                'tarif_id' => $machine['tarif_id'], 'heure' => $machine['heure'], 'commun' => (int) $machine['commun']]);
            $this->base->ecrire('DELETE FROM alertes WHERE membre_id = ? AND machine_id = ? AND debut >= ? AND debut < ?',
                [$membre_id, $machine_id, $debut, $fin]);
            $this->courriers->ecrire($membre['email'], "Réservation confirmée : $machine[nom], " . resa_jour($debut),
                "Bonjour $membre[prenom],\n\nVotre réservation est confirmée :\n$machine[nom] ($machine[espace])\n" . resa_creneau($debut, $fin) . "\n"
                . ($machine['nettoyage'] ? 'Prévoyez ' . resa_duree($machine['nettoyage']) . " de nettoyage après, hors temps réservé.\n" : '')
                . "\nUn empêchement ? Annulez depuis votre compte, le créneau servira à quelqu’un d’autre :\n{$this->adresse}compte.php\n\nLe FabLab de Nîmes\n");
            return $id;
        });
    }

    /**
     * Cancels a booking that has not started and tells the people who wait for that time.
     *
     * @param int|null $membre_id The member who cancels their own; null: the team, and the member is told ($motif).
     */
    public function annuler(int $id, ?int $membre_id, string $motif = ''): void {
        $this->base->transaction(function () use ($id, $membre_id, $motif): void {
            $r = $this->une($id);
            if ($r === null || ($membre_id !== null && $r['membre_id'] !== $membre_id)) {
                throw new resa_exception('Réservation introuvable.');
            }
            if ($r['annulee'] !== null) {
                throw new resa_exception('Cette réservation est déjà annulée.');
            }
            if ($membre_id !== null && $r['debut'] <= $this->base->maintenant()) {
                throw new resa_exception('Cette réservation a déjà commencé : elle ne s’annule plus en ligne.');
            }
            $this->reglements->sansElle($r, fn() => $this->base->ecrire('UPDATE reservations SET annulee = ? WHERE id = ?', [$this->base->maintenant(), $id]));
            if ($membre_id === null && $r['membre_id'] !== null) {
                $this->courriers->ecrire($r['email'], "Réservation annulée : $r[machine], " . resa_jour($r['debut']),
                    "Bonjour $r[prenom],\n\nL’équipe du FabLab a annulé votre réservation :\n$r[machine]\n" . resa_creneau($r['debut'], $r['fin']) . "\n"
                    . ($motif !== '' ? "Raison : $motif\n" : '') . "\nPour choisir un autre créneau :\n{$this->adresse}\n\nLe FabLab de Nîmes\n");
            }
            $this->alerter($r);
        });
    }

    /** Notes whether the member came; null: not told. Only once the booking has started. */
    public function noterPresence(int $id, ?bool $venu): void {
        $this->base->transaction(function () use ($id, $venu): void {
            $r = $this->une($id);
            if ($r === null || $r['annulee'] !== null) {
                throw new resa_exception($r === null ? 'Réservation introuvable.' : 'Cette réservation est annulée.');
            }
            if ($r['debut'] > $this->base->maintenant()) {
                throw new resa_exception('Cette réservation n’a pas encore commencé.');
            }
            $this->reglements->sansElle($r, fn() => $this->base->ecrire('UPDATE reservations SET presence = ? WHERE id = ?', [$venu, $id]));
        });
    }

    /** Bookings of the machines concerned that fall within a period and have not started: what a closure would cancel. */
    public function concernees(?string $espace, ?string $machine, string $du, string $au): array {
        return $this->base->lire('SELECT r.id, r.debut, r.fin, m.nom AS machine, p.prenom, p.nom FROM reservations r
            JOIN machines m ON m.id = r.machine_id JOIN membres p ON p.id = r.membre_id
            WHERE r.annulee IS NULL AND r.debut > :t AND r.debut < :au AND r.fin > :du AND (:e IS NULL OR m.espace_id = :e)
            AND (:m IS NULL OR m.id = :m) ORDER BY r.debut',
            ['t' => $this->base->maintenant(), 'au' => $au, 'du' => $du, 'e' => $espace, 'm' => $machine]);
    }

    /** One booking with its machine and its member. */
    public function une(int $id): ?array {
        return $this->base->ligne(self::LISTE . ' WHERE r.id = ?', [$id]);
    }

    /** Bookings of a day, by time (cancelled ones left out). */
    public function duJour(string $jour): array {
        return $this->base->lire(self::LISTE . ' WHERE r.annulee IS NULL AND r.debut < ? AND r.fin > ? ORDER BY r.debut, m.ordre',
            ["$jour 24:00", "$jour 00:00"]);
    }

    /** A member's bookings: the coming ones first to come, or the past ones, latest first. */
    public function deMembre(int $id, bool $passees = false): array {
        return $this->base->lire(self::LISTE . ' WHERE r.membre_id = ? AND r.fin ' . ($passees ? '<= ?' : '> ? AND r.annulee IS NULL')
            . ' ORDER BY r.debut' . ($passees ? ' DESC LIMIT 200' : ''), [$id, $this->base->maintenant()]);
    }

    /** Bookings with their machine, their price's name (else the machine's of today) and their member, erased since (membre_id null) or not. */
    public const LISTE = 'SELECT r.*, coalesce(r.tarif_id, m.tarif_id) AS tarif_id, m.nom AS machine, m.etat AS etat_machine, m.espace_id, e.nom AS espace,
        coalesce(p.prenom, \'Compte\') AS prenom, coalesce(p.nom, \'effacé\') AS nom, coalesce(p.email, \'\') AS email, coalesce(p.telephone, \'\') AS telephone,
        coalesce(p.gratuit, 0) AS gratuit, p.structure_id, s.nom AS structure FROM reservations r JOIN machines m ON m.id = r.machine_id
        JOIN espaces e ON e.id = m.espace_id LEFT JOIN membres p ON p.id = r.membre_id LEFT JOIN structures s ON s.id = p.structure_id';

    // ---------- Waiting for a time ----------

    /** « Prévenez-moi »: one e-mail if this half hour of the machine gets free. */
    public function prevenir(int $membre_id, string $machine_id, string $debut): void {
        $this->base->transaction(function () use ($membre_id, $machine_id, $debut): void {
            $machine = $this->machine($machine_id) ?? throw new resa_exception('Machine introuvable.');
            $membre = $this->base->ligne('SELECT * FROM membres WHERE id = ?', [$membre_id]) ?? throw new resa_exception('Membre introuvable.');
            $refus = $this->refusMembre($membre, $machine, substr($debut, 0, 10));
            if ($refus !== null) {
                throw new resa_exception($refus);
            }
            $cases = resa_jour_valide(substr($debut, 0, 10)) ? $this->demiHeures($machine, substr($debut, 0, 10), 0, $membre) : [];
            match (array_column($cases, 'etat', 'debut')[$debut] ?? '') {
                'complet' => $this->base->ecrire('INSERT OR IGNORE INTO alertes (membre_id, machine_id, debut) VALUES (?, ?, ?)', [$membre_id, $machine_id, $debut]),
                'libre' => throw new resa_exception('Ce créneau n’est pas complet : vous pouvez le réserver.'),
                'moi' => throw new resa_exception('Ce créneau est déjà à vous.'),
                default => throw new resa_exception('Ce créneau ne peut plus être réservé.'),
            };
        });
    }

    public function oublierAlerte(int $membre_id, string $machine_id, string $debut): void {
        $this->base->ecrire('DELETE FROM alertes WHERE membre_id = ? AND machine_id = ? AND debut = ?', [$membre_id, $machine_id, $debut]);
    }

    public function alertes(int $membre_id): array {
        return $this->base->lire('SELECT a.machine_id, a.debut, m.nom AS machine FROM alertes a JOIN machines m ON m.id = a.machine_id
            WHERE a.membre_id = ? AND a.debut > ? ORDER BY a.debut', [$membre_id, $this->base->maintenant()]);
    }

    /** Tells those who wait for a time that the cancelled booking gives back, on that machine or in a full space. */
    private function alerter(array $r): void {
        $nettoyage = (int) $this->base->valeur('SELECT nettoyage FROM espaces WHERE id = ?', [$r['espace_id']]);
        $this->prevenirLibres($r['espace_id'], resa_plus($r['debut'], -self::PAS - $nettoyage), resa_plus($r['fin'], $nettoyage));
    }

    /** The same once the team has changed a space or one of its machines (more places, a machine repaired). With the
     *  upkeep, for every space (null): the people of a session who gave their place back make room too. */
    public function alerterEspace(?string $espace_id = null): void {
        $this->base->transaction(fn() => $this->prevenirLibres($espace_id, $this->base->maintenant(), '9999'));
    }

    /** One e-mail for each member, machine and day, with every half hour waited for between these times that is free now. */
    private function prevenirLibres(?string $espace_id, string $apres, string $avant): void {
        $libres = [];
        foreach ($this->base->lire('SELECT a.* FROM alertes a JOIN machines m ON m.id = a.machine_id WHERE m.espace_id = coalesce(?, m.espace_id)
            AND a.debut > ? AND a.debut < ? ORDER BY a.debut', [$espace_id, max($apres, $this->base->maintenant()), $avant]) as $a) {
            $membre = $this->base->ligne('SELECT * FROM membres WHERE id = ?', [$a['membre_id']]);
            $machine = $this->machine($a['machine_id']);
            if ($this->refus($membre, $machine, $a['debut'], resa_plus($a['debut'], self::PAS)) === null) {
                $this->oublierAlerte($a['membre_id'], $a['machine_id'], $a['debut']);
                $libres["$a[membre_id] $a[machine_id] " . substr($a['debut'], 0, 10)][] = ['debut' => $a['debut'], 'membre' => $membre, 'machine' => $machine];
            }
        }
        foreach ($libres as $l) {
            ['debut' => $debut, 'membre' => $membre, 'machine' => $machine] = $l[0];
            $heures = array_map(resa_heure(...), array_column($l, 'debut'));
            $derniere = array_pop($heures);
            $this->courriers->ecrire($membre['email'], "Créneau libéré : $machine[nom], " . resa_jour($debut),
                "Bonjour $membre[prenom],\n\n" . ($heures === [] ? 'Un créneau s’est libéré' : 'Des créneaux se sont libérés') . " :\n$machine[nom], "
                . resa_jour($debut) . ' à ' . ($heures === [] ? '' : implode(', ', $heures) . ' et ') . $derniere
                . "\n\nLe premier qui réserve " . ($heures === [] ? 'l’obtient' : 'les obtient') . " :\n{$this->adresse}machine.php?id=$machine[id]&jour="
                . substr($debut, 0, 10) . '&debut=' . substr($debut, -5) . "#titre-fin\n\nLe FabLab de Nîmes\n");
        }
    }
}
