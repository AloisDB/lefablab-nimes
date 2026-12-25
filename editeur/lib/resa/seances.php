<?php
// Sessions (trainings, workshops, clubs) booked with a member's account. They are written once, in the site's agenda
// (/admin/, « Agenda », inscription « Avec un compte »); synchroniser() copies them here from the published site. What
// lives here only: who is registered, who waits, who came and whose training is validated.

final class seances {
    public function __construct(private base $base, private courriers $courriers, private membres $membres,
        private string $adresse, private string $donnees) {
    }

    // ---------- From the site ----------

    /**
     * Reads the published site's reservations.json ({seances, fermetures}, src/pages/reservations.json.ts) when it
     * changed. The people registered are told when their session is cancelled, postponed or moved; a session that
     * disappears from the file is only closed, since a mistake in the agenda must not write to everybody.
     */
    public function synchroniser(): void {
        if (in_array($this->marque(), ['', $this->base->reglage('synchro')], true)) {
            return;
        }
        $this->base->transaction(function (): void {
            // Read with the lock held: a page that waited while another one read a newer file must not bring the older back.
            $marque = $this->marque();
            $texte = @file_get_contents($this->donnees);
            $d = json_decode((string) $texte, true);
            if (!is_array($d['seances'] ?? null)) {
                error_log('reservations: ' . $this->donnees . ' cannot be read');
                if ($texte !== false) {
                    $this->base->regler('synchro', $marque);  // looked at again once it has changed, not at every page
                }
                return;
            }
            $vues = [];
            foreach ($d['seances'] as $s) {
                $ligne = self::ligne(is_array($s) ? $s : []);
                if ($ligne !== null) {
                    $this->copier($ligne);
                    $vues[] = $ligne['id'];
                }
            }
            foreach ($this->base->lire('SELECT id FROM seances WHERE retiree = 0') as ['id' => $id]) {
                if (!in_array($id, $vues, true)) {
                    $this->base->ecrire('UPDATE seances SET retiree = 1 WHERE id = ?', [$id]);
                }
            }
            $this->base->ecrire('DELETE FROM fermetures WHERE origine = ?', ['site']);
            foreach (is_array($d['fermetures'] ?? null) ? $d['fermetures'] : [] as $f) {
                if (resa_jour_valide($f['du'] ?? null) && resa_jour_valide($f['au'] ?? null) && $f['du'] <= $f['au']) {
                    $this->base->inserer('fermetures', ['du' => "$f[du] 00:00", 'au' => "$f[au] 24:00",
                        'motif' => resa_ligne((string) ($f['motif'] ?? ''), 200), 'origine' => 'site']);
                }
            }
            $this->base->ecrire(planning::ALERTES_FERMEES);
            $this->base->regler('synchro', $marque);
        });
    }

    /** What tells one version of the file from the next; '' when there is no file. */
    private function marque(): string {
        clearstatcache();
        return is_file($this->donnees) ? filemtime($this->donnees) . '-' . filesize($this->donnees) : '';
    }

    /** One session of the file in the table's columns, or null when it cannot be read. */
    private static function ligne(array $s): ?array {
        $id = $s['id'] ?? null;
        if (!is_string($id) || !preg_match('~^[a-z0-9][a-z0-9_-]{0,199}\z~', $id) || !resa_jour_valide($s['date'] ?? null)) {
            return null;
        }
        $debut = resa_heure_valide($s['debut'] ?? null) ? $s['debut'] : null;
        $fin = $debut !== null && resa_heure_valide($s['fin'] ?? null) && $s['fin'] > $debut ? $s['fin'] : '23:59';
        return ['id' => $id, 'titre' => resa_ligne((string) ($s['titre'] ?? ''), 200), 'debut' => "$s[date] " . ($debut ?? '00:00'),
            'fin' => "$s[date] $fin", 'heure' => (int) ($debut !== null),
            'code' => strtoupper(ltrim((string) ($s['code'] ?? ''), '#')), 'places' => is_int($s['places'] ?? null) ? max(0, $s['places']) : null,
            'complet' => (int) !empty($s['complet']), 'membres' => (int) !empty($s['membres']), 'statut' => (string) ($s['statut'] ?? 'confirme'), 'retiree' => 0];
    }

    private function copier(array $ligne): void {
        $avant = $this->base->ligne('SELECT * FROM seances WHERE id = ?', [$ligne['id']]);
        if ($avant === null) {
            $this->base->inserer('seances', $ligne);
            return;
        }
        $this->base->ecrire('UPDATE seances SET ' . implode(', ', array_map(static fn(string $c): string => "$c = :$c",
            array_diff(array_keys($ligne), ['id']))) . ' WHERE id = :id', $ligne);
        if ($ligne['fin'] > $this->base->maintenant()) {
            $this->annoncer($avant, $ligne);
        }
        $this->promouvoir($ligne['id']);
    }

    private function annoncer(array $avant, array $s): void {
        $quand = self::quand($s);
        $texte = match (true) {
            $s['statut'] !== $avant['statut'] && $s['statut'] === 'annule' => ['Séance annulée', 'est annulée.'],
            $s['statut'] !== $avant['statut'] && $s['statut'] === 'reporte' => ['Séance reportée',
                'est reportée : la nouvelle date sera annoncée dans l’agenda. Votre inscription est gardée.'],
            // They were told it would not take place, and still hold their places.
            self::ouverte($s) && in_array($avant['statut'], ['annule', 'reporte'], true) => ['Séance confirmée',
                "aura lieu $quand. Votre inscription est gardée ; annulez-la depuis votre compte si cette date ne vous convient pas."],
            self::ouverte($s) && $s['debut'] !== $avant['debut'] => ['Nouvel horaire',
                "a lieu désormais $quand. Votre inscription est gardée ; annulez-la depuis votre compte si cette date ne vous convient pas."],
            default => null,
        };
        foreach ($texte === null ? [] : $this->inscrits($s['id']) as $i) {
            $suite = $i['etat'] === 'inscrit' ? $texte[1]
                : strtr($texte[1], ['Votre inscription est gardée' => 'Vous restez sur la liste d’attente', 'annulez-la' => 'quittez-la']);
            $this->ecrireA($i, "$texte[0] : $s[titre]", "La séance « $s[titre] », prévue le " . resa_jour($avant['debut']) . ", $suite");
        }
    }

    // ---------- Reading ----------

    /** A session that takes place (SQL): neither cancelled, postponed nor out of the agenda. */
    public const OUVERTE = 's.retiree = 0 AND s.statut IN (\'confirme\', \'a-confirmer\')';

    private const LISTE = 'SELECT s.*, (SELECT count(*) FROM inscriptions i WHERE i.seance_id = s.id AND i.etat = \'inscrit\') AS inscrits,
        (SELECT count(*) FROM inscriptions i WHERE i.seance_id = s.id AND i.etat = \'attente\') AS attente FROM seances s';

    public function une(string $id): ?array {
        $s = $this->base->ligne(self::LISTE . ' WHERE s.id = ?', [$id]);
        return $s === null ? null : self::avecPlaces($s);
    }

    /** Sessions to come, soonest first (a cancelled or removed one stays for the team while people are registered). */
    public function aVenir(bool $toutes = false): array {
        return array_map(self::avecPlaces(...), $this->base->lire(self::LISTE . ' WHERE s.fin > ?'
            . ($toutes ? ' AND (s.retiree = 0 OR inscrits > 0)' : ' AND ' . self::OUVERTE)
            . ' ORDER BY s.debut', [$this->base->maintenant()]));
    }

    /**
     * Sessions that take place between two times, or two days, both included; one without a published time counts for
     * its whole day.
     */
    public function entre(string $du, string $au): array {
        return array_map(self::avecPlaces(...), $this->base->lire(self::LISTE . ' WHERE ' . self::OUVERTE . ' AND s.fin > ? AND s.debut < ? ORDER BY s.debut',
            [$du, strlen($au) === 10 ? "$au 24:00" : $au]));
    }

    public function passees(int $combien = 60): array {
        return array_map(self::avecPlaces(...), $this->base->lire(self::LISTE . ' WHERE s.fin <= ? AND (s.retiree = 0 OR inscrits > 0)
            ORDER BY s.debut DESC LIMIT ?', [$this->base->maintenant(), $combien]));
    }

    /** Sessions to come that teach a training. */
    public function pourFormation(array $formation): array {
        return $formation['code'] === '' ? [] : array_values(array_filter($this->aVenir(),
            static fn(array $s): bool => str_starts_with($s['code'], $formation['code'])));
    }

    /** Trainings a session teaches, by the start of its code. */
    public function formations(array $seance): array {
        return array_values(array_filter($this->base->lire('SELECT * FROM formations WHERE code <> \'\' ORDER BY nom'),
            static fn(array $f): bool => str_starts_with($seance['code'], $f['code'])));
    }

    /** People registered or waiting, in order. */
    public function inscrits(string $id, string $etat = ''): array {
        return $this->base->lire('SELECT i.*, p.prenom, p.nom, p.email, p.telephone, p.adhesion_fin FROM inscriptions i JOIN membres p ON p.id = i.membre_id
            WHERE i.seance_id = ? AND i.etat <> \'annule\' AND (? = \'\' OR i.etat = ?) ORDER BY i.etat DESC, i.rang', [$id, $etat, $etat]);
    }

    public function inscription(string $id, int $membre_id): ?array {
        return $this->base->ligne('SELECT * FROM inscriptions WHERE seance_id = ? AND membre_id = ? AND etat <> \'annule\'', [$id, $membre_id]);
    }

    /** Place of a person in the waiting list, from 1. */
    public function rang(string $id, int $membre_id): int {
        return (int) $this->base->valeur('SELECT count(*) FROM inscriptions i JOIN inscriptions moi ON moi.seance_id = i.seance_id AND moi.membre_id = ?
            WHERE i.seance_id = ? AND i.etat = \'attente\' AND i.rang <= moi.rang', [$membre_id, $id]);
    }

    /** A member's sessions, coming or past. */
    public function deMembre(int $membre_id, bool $passees = false): array {
        return $this->base->lire('SELECT s.*, i.etat, i.presence FROM inscriptions i JOIN seances s ON s.id = i.seance_id WHERE i.membre_id = ?
            AND i.etat <> \'annule\' AND s.fin ' . ($passees ? '<= ? ORDER BY s.debut DESC' : '> ? ORDER BY s.debut'), [$membre_id, $this->base->maintenant()]);
    }

    /** For the site's pages: id => {places left (null: no limit), full}. Numbers only, never a name. */
    public function places(): array {
        $places = [];
        foreach ($this->aVenir() as $s) {
            $places[$s['id']] = ['restantes' => $s['restantes'], 'complet' => $s['pleine']];
        }
        return $places;
    }

    /** Adds 'restantes' (null: no limit) and 'pleine'. */
    private static function avecPlaces(array $s): array {
        $restantes = $s['places'] === null ? null : max(0, $s['places'] - $s['inscrits']);
        // A place given back goes at once to the people who wait (promouvoir): one that is free here is really free.
        return $s + ['restantes' => $restantes, 'pleine' => $s['complet'] || $restantes === 0];
    }

    public static function ouverte(array $s): bool {
        return !$s['retiree'] && in_array($s['statut'], ['confirme', 'a-confirmer'], true);
    }

    // ---------- Registering ----------

    /** Why this member cannot register at all, or null. */
    public function refus(array $membre, array $seance): ?string {
        return match (true) {
            !self::ouverte($seance) => 'Cette séance n’est plus ouverte aux inscriptions.',
            // Without a published time the day itself is the limit.
            ($seance['heure'] ? $seance['debut'] : $seance['fin']) <= $this->base->maintenant() => 'Cette séance est passée.',
            (bool) $membre['suspendu'] => 'Votre compte est suspendu : contactez l’équipe du FabLab.',
            $seance['membres'] && !membres::aJour($membre, $seance['debut']) =>
                'Cette séance est réservée aux adhérents à jour à cette date : adhérez ou renouvelez votre adhésion pour vous inscrire.',
            default => null,
        };
    }

    /**
     * Registers a member, or puts them on the waiting list of a full session when they ask for it.
     *
     * @return string 'inscrit' or 'attente'.
     */
    public function inscrire(int $membre_id, string $id, bool $attendre = false): string {
        return $this->base->transaction(function () use ($membre_id, $id, $attendre): string {
            $membre = $this->membres->trouver($membre_id) ?? throw new resa_exception('Membre introuvable.');
            $seance = $this->une($id) ?? throw new resa_exception('Séance introuvable.');
            $refus = $this->refus($membre, $seance);
            if ($refus !== null) {
                throw new resa_exception($refus);
            }
            $deja = $this->inscription($id, $membre_id);
            // Passed over while their membership had ended, then renewed: a place still free is for them too.
            if ($deja !== null && ($deja['etat'] === 'inscrit' || $seance['pleine'])) {
                throw new resa_exception($deja['etat'] === 'inscrit' ? 'Vous êtes déjà inscrit à cette séance.' : 'Vous êtes déjà sur la liste d’attente.');
            }
            if ($seance['pleine'] && !$attendre) {
                throw new resa_exception('Cette séance est complète. Il reste la liste d’attente.');
            }
            $etat = $seance['pleine'] ? 'attente' : 'inscrit';
            $this->base->ecrire('INSERT INTO inscriptions (seance_id, membre_id, etat, rang, cree)
                VALUES (:s, :m, :etat, (SELECT coalesce(max(rang), 0) + 1 FROM inscriptions WHERE seance_id = :s), :cree)
                ON CONFLICT (seance_id, membre_id) DO UPDATE SET etat = excluded.etat, rang = excluded.rang, cree = excluded.cree, presence = NULL',
                ['s' => $id, 'm' => $membre_id, 'etat' => $etat, 'cree' => $this->base->maintenant()]);
            $etat === 'inscrit'
                ? $this->ecrireA($membre, "Inscription confirmée : $seance[titre]", "Vous êtes inscrit à la séance « $seance[titre] », " . self::quand($seance)
                    . '. Un empêchement ? Annulez depuis votre compte : la place servira à quelqu’un d’autre.')
                : $this->ecrireA($membre, "Liste d’attente : $seance[titre]", "La séance « $seance[titre] », " . self::quand($seance)
                    . ', est complète. Vous êtes sur la liste d’attente : si une place se libère, vous êtes inscrit d’office et prévenu par e-mail.');
            return $etat;
        });
    }

    /** Gives a place back, or leaves the waiting list. @param bool $equipe The team does it: the member is told. */
    public function desinscrire(int $membre_id, string $id, bool $equipe = false): void {
        $this->base->transaction(function () use ($membre_id, $id, $equipe): void {
            $seance = $this->une($id) ?? throw new resa_exception('Séance introuvable.');
            if ($this->inscription($id, $membre_id) === null) {
                throw new resa_exception('Vous n’êtes pas inscrit à cette séance.');
            }
            if (!$equipe && ($seance['heure'] ? $seance['debut'] : $seance['fin']) <= $this->base->maintenant()) {
                throw new resa_exception('Cette séance a déjà commencé.');
            }
            $this->base->ecrire('UPDATE inscriptions SET etat = \'annule\' WHERE seance_id = ? AND membre_id = ?', [$id, $membre_id]);
            if ($equipe) {
                $this->ecrireA($this->membres->trouver($membre_id), "Inscription annulée : $seance[titre]",
                    "L’équipe du FabLab a annulé votre inscription à la séance « $seance[titre] », " . self::quand($seance) . '.');
            }
            $this->promouvoir($id);
        });
    }

    /** With the upkeep: a place stayed free because those who wait were held back (suspended, membership ended), and one no longer is. */
    public function rattraper(): void {
        $this->base->transaction(function (): void {
            foreach ($this->aVenir() as $s) {
                if ($s['attente'] > 0 && !$s['pleine']) {
                    $this->promouvoir($s['id']);
                }
            }
        });
    }

    /** Gives the free places to the first people who wait and can still come. */
    private function promouvoir(string $id): void {
        $s = $this->une($id);
        if ($s === null || $s['complet'] || !self::ouverte($s)) {
            return;
        }
        $places = $s['restantes'] ?? PHP_INT_MAX;
        foreach ($this->inscrits($id, 'attente') as $i) {
            if ($places <= 0) {
                break;
            }
            $membre = $this->membres->trouver($i['membre_id']);
            if ($this->refus($membre, $s) !== null) {
                continue;
            }
            $this->base->ecrire('UPDATE inscriptions SET etat = \'inscrit\' WHERE seance_id = ? AND membre_id = ?', [$id, $i['membre_id']]);
            $places--;
            $this->ecrireA($membre, "Une place s’est libérée : $s[titre]", "Une place s’est libérée : vous êtes maintenant inscrit à la séance « $s[titre] », "
                . self::quand($s) . '. Si vous ne pouvez plus venir, annulez depuis votre compte : la personne suivante aura la place.');
        }
    }

    /**
     * After the session: who came, and whose training a referent validates, which opens the machines.
     *
     * @param int[] $presents
     * @param int[] $valides
     */
    public function emarger(string $id, array $presents, array $valides, string $par): void {
        $this->base->transaction(function () use ($id, $presents, $valides, $par): void {
            $seance = $this->une($id) ?? throw new resa_exception('Séance introuvable.');
            if (in_array($seance['statut'], ['annule', 'reporte'], true)) {
                throw new resa_exception('Cette séance est annulée ou reportée dans l’agenda : aucune présence à noter.');
            }
            if (substr($seance['debut'], 0, 10) > $this->base->aujourdhui()) {
                throw new resa_exception('Les présences se notent à partir du jour de la séance.');
            }
            $formations = array_column($this->formations($seance), 'id');
            foreach ($this->inscrits($id, 'inscrit') as $i) {
                $present = in_array($i['membre_id'], $presents, true);
                $this->base->ecrire('UPDATE inscriptions SET presence = ? WHERE seance_id = ? AND membre_id = ?', [(int) $present, $id, $i['membre_id']]);
                if ($present && in_array($i['membre_id'], $valides, true)) {
                    $this->membres->habiliter($i['membre_id'], $formations, $par);
                }
            }
        });
    }

    private static function quand(array $s): string {
        return 'le ' . resa_jour($s['debut']) . ($s['heure'] ? ' à ' . resa_heure($s['debut']) : '') . ($s['statut'] === 'a-confirmer' ? ' (date à confirmer)' : '');
    }

    /** @param array $membre A member, or a row of inscrits(): prenom and email. */
    private function ecrireA(array $membre, string $sujet, string $texte): void {
        $this->courriers->ecrire($membre['email'], $sujet, "Bonjour $membre[prenom],\n\n$texte\n\nVotre compte :\n{$this->adresse}compte.php\n\nLe FabLab de Nîmes\n");
    }
}
