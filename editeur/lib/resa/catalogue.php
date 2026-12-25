<?php
// What the team edits at /admin/reservations/: machines, spaces, trainings, prices, opening hours, closures and general
// rules. Everything can be added, changed or removed there, without touching the code. A machine that was already booked
// leaves the site but keeps its past bookings; removing one, or closing for a while, cancels the bookings that have not
// started and tells their members.

final class catalogue {
    public const ETATS = ['ouverte' => 'Ouverte à la réservation', 'panne' => 'En panne', 'fermee' => 'Pas à la réservation'];
    /** General rules: key => [default, smallest, largest]. */
    public const REGLES = ['horizon' => [60, 1, 365], 'preavis' => [0, 0, 720], 'preavis_club' => [48, 0, 720], 'max_a_venir' => [0, 0, 100],
        'feries' => [1, 0, 1]];

    public function __construct(private base $base, private planning $planning) {
    }

    // ---------- Machines ----------

    /**
     * Adds a machine ($id '') or changes one. A removed one stays removed, whatever its state in the form.
     *
     * @param array $c nom, espace_id, places, etat, tarif_id, note, fiche, ordre, formations (ids).
     * @param string $lu resa_empreinte(planning::machine($id)) when the form was shown; '' when nothing was shown.
     * @return string Its id.
     */
    public function machine(string $id, array $c, string $lu = ''): string {
        $ligne = ['nom' => self::nom($c['nom'] ?? ''), 'espace_id' => (string) ($c['espace_id'] ?? ''),
            'places' => self::entier($c['places'] ?? 1, 1, 100, 'Nombre de personnes'), 'etat' => (string) ($c['etat'] ?? 'ouverte'),
            'tarif_id' => ($c['tarif_id'] ?? '') ?: null, 'note' => resa_ligne((string) ($c['note'] ?? ''), 300),
            'fiche' => trim((string) ($c['fiche'] ?? '')), 'ordre' => self::entier($c['ordre'] ?? 10, 0, 9999, 'Ordre')];
        $formations = array_values(array_unique(array_filter(is_array($c['formations'] ?? null) ? $c['formations'] : [], is_string(...))));
        if (!$this->existe('espaces', $ligne['espace_id'])
            || ($ligne['tarif_id'] !== null && !$this->existe('tarifs', $ligne['tarif_id']))
            || array_filter($formations, fn(string $f): bool => !$this->existe('formations', $f)) !== []) {
            throw new resa_exception('Espace, tarif ou formation inconnu.');
        }
        if ($ligne['fiche'] !== '' && !preg_match('~^[a-z0-9][a-z0-9_-]{0,99}\z~', $ligne['fiche'])) {
            throw new resa_exception('Fiche refusée : seulement la fin de son adresse, par exemple « decoupe-laser » pour /machines/decoupe-laser/.');
        }
        return $this->base->transaction(function () use ($id, $ligne, $formations, $lu): string {
            $avant = $this->planning->machine($id);
            if ($lu !== '' && $avant !== null && $lu !== resa_empreinte($avant)) {
                throw new resa_exception('Cette fiche a changé entre-temps : relisez-la avant d’enregistrer.');
            }
            if (($avant['etat'] ?? '') === 'retiree') {
                $ligne['etat'] = 'retiree';
            } elseif (!isset(self::ETATS[$ligne['etat']])) {
                throw new resa_exception('État inconnu.');
            }
            $id = $this->ecrire('machines', $id, $ligne);
            $this->base->ecrire('DELETE FROM machine_formations WHERE machine_id = ?', [$id]);
            foreach ($formations as $f) {
                $this->base->inserer('machine_formations', ['machine_id' => $id, 'formation_id' => $f]);
            }
            foreach (array_unique([$ligne['espace_id'], $avant['espace_id'] ?? $ligne['espace_id']]) as $espace) {
                $this->planning->alerterEspace($espace);
            }
            return $id;
        });
    }

    /** Removes a machine; the booking under way goes on. @return int Number of bookings to come that were cancelled. */
    public function supprimerMachine(string $id): int {
        return $this->base->transaction(function () use ($id): int {
            if (!$this->existe('machines', $id)) {
                throw new resa_exception('Machine introuvable.');
            }
            // Out first: the people who wait for one of its times are not told that it is free.
            $this->base->ecrire('UPDATE machines SET etat = \'retiree\' WHERE id = ?', [$id]);
            $annulees = $this->annulerPendant(null, $id, $this->base->maintenant(), '9999', 'la machine n’est plus disponible.');
            if ($this->base->valeur('SELECT count(*) FROM reservations WHERE machine_id = ?', [$id]) > 0) {
                $this->base->ecrire('DELETE FROM alertes WHERE machine_id = ?', [$id]);
                $this->base->ecrire('DELETE FROM fermetures WHERE machine_id = ?', [$id]);
            } else {
                $this->base->ecrire('DELETE FROM machines WHERE id = ?', [$id]);
            }
            return $annulees;
        });
    }

    /** Puts back a removed machine with its trainings (those removed since are gone), closed to bookings until the team opens it. */
    public function remettreMachine(string $id): void {
        $this->base->ecrire('UPDATE machines SET etat = \'fermee\' WHERE id = ? AND etat = \'retiree\'', [$id]);
    }

    // ---------- Spaces, trainings, prices ----------

    /** @param array $c nom, personnes ('' : no limit), nettoyage (minutes), ordre. */
    public function espace(string $id, array $c): string {
        $personnes = trim((string) ($c['personnes'] ?? ''));
        $ligne = ['nom' => self::nom($c['nom'] ?? ''),
            'personnes' => $personnes === '' ? null : self::entier($personnes, 1, 500, 'Nombre de personnes'),
            'nettoyage' => self::entier($c['nettoyage'] ?? 0, 0, 240, 'Temps de nettoyage'), 'ordre' => self::entier($c['ordre'] ?? 10, 0, 9999, 'Ordre')];
        return $this->base->transaction(function () use ($id, $ligne): string {
            $id = $this->ecrire('espaces', $id, $ligne);
            $this->planning->alerterEspace($id);
            return $id;
        });
    }

    public function supprimerEspace(string $id): void {
        $this->base->transaction(function () use ($id): void {
            // A removed machine whose last booking left with its member has nothing to keep.
            $this->base->ecrire('DELETE FROM machines WHERE espace_id = ? AND etat = \'retiree\' AND id NOT IN (SELECT machine_id FROM reservations)', [$id]);
            $presentes = $this->base->valeur('SELECT count(*) FROM machines WHERE espace_id = ? AND etat <> \'retiree\'', [$id]) > 0;
            $this->supprimer('espaces', $id, 'SELECT nom FROM machines WHERE espace_id = ? AND etat ' . ($presentes ? '<>' : '=') . ' \'retiree\'',
                $presentes ? 'Cet espace contient encore des machines : changez-les d’espace ou retirez-les d’abord'
                    : 'Des machines retirées y gardent leurs réservations passées : changez l’espace dans leur fiche, puis supprimez celui-ci');
        });
    }

    /** @param array $c nom, code (start of the code of its sessions in the agenda, '' when there is none). */
    public function formation(string $id, array $c): string {
        $code = strtoupper(ltrim(trim((string) ($c['code'] ?? '')), '#'));
        if (!preg_match('~^[A-Z0-9]{0,20}\z~', $code) || strlen($code) === 1) {
            throw new resa_exception('Code refusé : 2 à 20 lettres ou chiffres, par exemple LAS pour les séances #LAS2025.');
        }
        $ligne = ['nom' => self::nom($c['nom'] ?? ''), 'code' => $code];
        return $this->base->transaction(function () use ($id, $ligne, $code): string {
            // A session teaches every training whose code starts its own (seances::formations()): it must be one alone.
            foreach ($code === '' ? [] : $this->base->lire('SELECT nom, code FROM formations WHERE id <> ? AND code <> \'\'', [$id]) as $f) {
                if (str_starts_with($code, $f['code']) || str_starts_with($f['code'], $code)) {
                    throw new resa_exception("Code refusé : il commence comme celui de « $f[nom] » ($f[code]). Une même séance validerait les deux formations.");
                }
            }
            return $this->ecrire('formations', $id, $ligne);
        });
    }

    /** A training a machine requires cannot go: the machine would open to people who never followed it. A removed machine holds none back. */
    public function supprimerFormation(string $id): void {
        $this->supprimer('formations', $id, 'SELECT m.nom FROM machine_formations mf JOIN machines m ON m.id = mf.machine_id WHERE mf.formation_id = ? AND m.etat <> \'retiree\'',
            'Des machines demandent encore cette formation : retirez-la d’abord de leurs réglages');
    }

    /** @param array $c nom, heure (euros by the hour, « 7 » or « 7,50 »), note, commun. */
    public function tarif(string $id, array $c): string {
        return $this->ecrire('tarifs', $id, ['nom' => self::nom($c['nom'] ?? ''), 'heure' => self::centimes((string) ($c['heure'] ?? '')),
            'note' => resa_ligne((string) ($c['note'] ?? ''), 300), 'commun' => (int) !empty($c['commun'])]);
    }

    public function supprimerTarif(string $id): void {
        $this->supprimer('tarifs', $id, 'SELECT nom FROM machines WHERE tarif_id = :id UNION ALL SELECT \'forfaits vendus\' FROM forfaits WHERE tarif_id = :id',
            'Ce tarif sert encore');
    }

    /** « 12,50 » → 1250. */
    public static function centimes(string $euros): int {
        $euros = str_replace([' ', "\u{a0}", "\u{202f}", '€', ','], ['', '', '', '', '.'], $euros);
        if (!preg_match('~^\d{1,5}(\.\d{1,2})?\z~', $euros)) {
            throw new resa_exception('Montant refusé : un nombre d’euros, par exemple 7 ou 7,50.');
        }
        return (int) round((float) $euros * 100);
    }

    public function formations(): array {
        return $this->base->lire('SELECT * FROM formations ORDER BY nom');
    }

    public function tarifs(): array {
        return $this->base->lire('SELECT * FROM tarifs ORDER BY nom');
    }

    public function structures(): array {
        return array_column($this->base->lire('SELECT nom FROM structures ORDER BY nom'), 'nom');
    }

    // ---------- Opening hours and closures ----------

    /** General hours first ('espace' null), then those of the spaces that have their own. */
    public function ouvertures(): array {
        return $this->base->lire('SELECT o.*, e.nom AS espace FROM ouvertures o LEFT JOIN espaces e ON e.id = o.espace_id
            ORDER BY o.espace_id IS NOT NULL, e.ordre, o.jour, o.rang, o.de');
    }

    /** @param ?int $rang 3: only the third such day of the month; null: every week. */
    public function ouvrir(?string $espace, int $jour, ?int $rang, string $de, string $a): void {
        if (($espace !== null && !$this->existe('espaces', $espace)) || $jour < 1 || $jour > 7 || ($rang !== null && ($rang < 1 || $rang > 5))
            || !preg_match('~^([01]\d|2[0-3]):(00|30)\z~', $de) || !preg_match('~^([01]\d|2[0-3]):(00|30)\z~', $a) || $de >= $a) {
            throw new resa_exception('Horaire refusé : un jour, une heure de début et une heure de fin plus tardive, à l’heure ou à la demi-heure.');
        }
        if ($this->base->valeur('SELECT count(*) FROM ouvertures WHERE espace_id IS ? AND jour = ? AND (rang IS ? OR rang IS NULL OR ? IS NULL)
            AND de < ? AND a > ?', [$espace, $jour, $rang, $rang, $a, $de]) > 0) {
            throw new resa_exception('Cet horaire en recouvre un autre du même jour : supprimez l’ancien d’abord.');
        }
        $this->base->inserer('ouvertures', ['espace_id' => $espace, 'jour' => $jour, 'rang' => $rang, 'de' => $de, 'a' => $a]);
    }

    public function supprimerOuverture(int $id): void {
        $this->base->ecrire('DELETE FROM ouvertures WHERE id = ?', [$id]);
    }

    /** Closures under way or to come. */
    public function fermetures(): array {
        return $this->base->lire('SELECT f.*, e.nom AS espace, m.nom AS machine FROM fermetures f LEFT JOIN espaces e ON e.id = f.espace_id
            LEFT JOIN machines m ON m.id = f.machine_id WHERE f.au > ? ORDER BY f.du', [$this->base->maintenant()]);
    }

    /**
     * Closes everything, a space or a machine, from one time to another.
     *
     * @param string $cible '' for everything, 'espace:bois' or 'machine:laser'.
     * @param bool $annuler Also cancels the bookings within it. Without it, a closure that hits bookings is refused.
     * @return int Number of bookings cancelled.
     */
    public function fermer(string $cible, string $du, string $au, string $motif, bool $annuler): int {
        [$genre, $id] = array_pad(explode(':', $cible, 2), 2, '');
        $forme = '~^\d{4}-\d\d-\d\d (([01]\d|2[0-3]):[0-5]\d|24:00)\z~';
        if (($cible !== '' && (!in_array($genre, ['espace', 'machine'], true) || !$this->existe($genre . 's', $id)))
            || !preg_match($forme, $du) || !preg_match($forme, $au) || !resa_jour_valide(substr($du, 0, 10)) || !resa_jour_valide(substr($au, 0, 10)) || $du >= $au) {
            throw new resa_exception('Fermeture refusée : choisissez ce qui ferme, un début et une fin plus tardive.');
        }
        $espace = $genre === 'espace' ? $id : null;
        $machine = $genre === 'machine' ? $id : null;
        $motif = resa_ligne($motif, 200);
        return $this->base->transaction(function () use ($espace, $machine, $du, $au, $motif, $annuler): int {
            if ($this->base->valeur('SELECT count(*) FROM fermetures WHERE espace_id IS ? AND machine_id IS ? AND du = ? AND au = ? AND origine <> \'site\'',
                [$espace, $machine, $du, $au]) > 0) {
                throw new resa_exception('Cette fermeture existe déjà.');
            }
            $touchees = count($this->planning->concernees($espace, $machine, $du, $au));
            if ($touchees > 0 && !$annuler) {
                throw new resa_exception("$touchees réservation" . ($touchees > 1 ? 's tombent' : ' tombe')
                    . ' pendant cette fermeture : cochez « Annuler ces réservations et prévenir les membres », ou changez les dates.');
            }
            $this->base->inserer('fermetures', ['espace_id' => $espace, 'machine_id' => $machine, 'du' => $du, 'au' => $au, 'motif' => $motif]);
            $this->base->ecrire(planning::ALERTES_FERMEES);
            return $this->annulerPendant($espace, $machine, $du, $au, $motif !== '' ? $motif : 'fermeture du FabLab ou de la machine.');
        });
    }

    /** The closures copied from the site are removed in the site's settings. */
    public function supprimerFermeture(int $id): void {
        $this->base->ecrire('DELETE FROM fermetures WHERE id = ? AND origine <> \'site\'', [$id]);
    }

    private function annulerPendant(?string $espace, ?string $machine, string $du, string $au, string $motif): int {
        $touchees = $this->planning->concernees($espace, $machine, $du, $au);
        foreach ($touchees as $r) {
            $this->planning->annuler($r['id'], null, $motif);
        }
        return count($touchees);
    }

    // ---------- General rules ----------

    /** @return array<string, int> */
    public function regles(): array {
        return array_map(fn(string $cle): int => (int) $this->base->reglage($cle, (string) self::REGLES[$cle][0]),
            array_combine(array_keys(self::REGLES), array_keys(self::REGLES)));
    }

    public function regler(array $c): void {
        $this->base->transaction(function () use ($c): void {
            foreach (self::REGLES as $cle => [$defaut, $min, $max]) {
                $this->base->regler($cle, (string) self::entier($c[$cle] ?? $defaut, $min, $max, 'Réglage'));
            }
        });
    }

    // ---------- Inside ----------

    /** @param string $table Written in the code above, never taken from a request. */
    private function existe(string $table, string $id): bool {
        return $this->base->valeur("SELECT count(*) FROM $table WHERE id = ?", [$id]) > 0;
    }

    /** Inserts ($id '': made from the name, refused when the table has it already) or updates one row. */
    private function ecrire(string $table, string $id, array $ligne): string {
        return $this->base->transaction(function () use ($table, $id, $ligne): string {
            if ($id === '') {
                $this->refuserDouble($table, $ligne);
                $debut = trim((string) preg_replace('~[^a-z0-9]+~', '-', membres::simple(str_replace('.', ' ', $ligne['nom']))), '-');
                $debut = $debut === '' ? 'nouveau' : substr($debut, 0, 60);
                for ($id = $debut, $n = 2; $this->existe($table, $id); $n++) {
                    $id = "$debut-$n";
                }
                $this->base->inserer($table, ['id' => $id] + $ligne);
                return $id;
            }
            if (!$this->existe($table, $id)) {
                throw new resa_exception('Fiche introuvable : elle a peut-être été supprimée entre-temps.');
            }
            $this->base->ecrire("UPDATE $table SET " . implode(', ', array_map(static fn(string $c): string => "$c = :$c", array_keys($ligne)))
                . ' WHERE id = :id', $ligne + ['id' => $id]);
            return $id;
        });
    }

    /** A form sent twice adds one row. Two machines may have the same name in two spaces, or once the first one is removed. */
    private function refuserDouble(string $table, array $ligne): void {
        $cle = static fn(string $nom): string => membres::simple($nom) ?: mb_strtolower($nom);
        $noms = $table === 'machines' ? $this->base->lire('SELECT nom FROM machines WHERE espace_id = ? AND etat <> \'retiree\'', [$ligne['espace_id']])
            : $this->base->lire("SELECT nom FROM $table");
        if (in_array($cle($ligne['nom']), array_map($cle, array_column($noms, 'nom')), true)) {
            throw new resa_exception('Ce nom existe déjà : modifiez la fiche existante, ou changez le nom.');
        }
    }

    private function supprimer(string $table, string $id, string $usages, string $refus): void {
        $this->base->transaction(function () use ($table, $id, $usages, $refus): void {
            $noms = $this->base->lire($usages, str_contains($usages, ':id') ? ['id' => $id] : [$id]);
            if ($noms !== []) {
                throw new resa_exception($refus . ' (' . implode(', ', array_unique(array_column($noms, 'nom'))) . ').');
            }
            $this->base->ecrire("DELETE FROM $table WHERE id = ?", [$id]);
        });
    }

    private static function nom(mixed $nom): string {
        $nom = resa_ligne(is_string($nom) ? $nom : '', 120);
        return $nom !== '' ? $nom : throw new resa_exception('Donnez un nom.');
    }

    private static function entier(mixed $valeur, int $min, int $max, string $quoi): int {
        $n = filter_var(is_string($valeur) ? trim($valeur) : $valeur, FILTER_VALIDATE_INT);
        return $n !== false && $n >= $min && $n <= $max ? $n : throw new resa_exception("$quoi : un nombre entier de $min à $max.");
    }
}
