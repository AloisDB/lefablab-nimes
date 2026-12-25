<?php
// Members who book: their account, their membership and the trainings the team validated. An account is opened with a
// name and an e-mail address; the password is chosen from a one-time link sent to that address, so nobody opens an
// account with somebody else's, and nobody, team included, ever chooses a password for a member.
require_once __DIR__ . '/../comptes.php';

final class membres {
    private const LIEN_SECONDES = 7 * 86400;
    private const FENETRE_SECONDES = 900;
    /** Failed logins within a quarter of an hour: for one address from one connection, then for each of them alone. */
    private const MAX_ECHECS = ['couple' => 5, 'ip' => 30, 'email' => 30];
    /** Accounts and links asked for within an hour: these e-mails go to addresses nobody has proved, so all together
     *  they stay few enough for the FabLab's mailbox not to pass for a spammer's. */
    private const MAX_DEMANDES = ['demande-ip' => 10, 'demande-email' => 3, 'demande-tout' => 60];
    /** Bookings, registrations and alerts one member may ask for within an hour: most of them write an e-mail. */
    private const MAX_ACTIONS = 30;
    /** In place of a password cut with the old address: no password gives this, and unlike null it says the account was
     *  opened, so the clean-up leaves it alone (VIERGE). */
    private const COUPE = '!';
    public const MAX_PRENOM = 40;
    public const MAX_NOM = 60;
    public const MESSAGE_ECHEC = 'Adresse e-mail ou mot de passe incorrect.';
    private const MESSAGE_LIEN = 'Ce lien n’est plus valable (déjà utilisé, ou plus de 7 jours) : demandez-en un nouveau.';
    /** A member not seen for three years, and whose membership ended as long ago, is erased (/confidentialite/). */
    private const OUBLI = '-3 years';
    /** An account never opened, and nothing noted on it (SQL). */
    private const VIERGE = 'hash IS NULL AND adhesion_fin IS NULL AND id NOT IN (SELECT membre_id FROM habilitations)
        AND id NOT IN (SELECT membre_id FROM reservations WHERE membre_id IS NOT NULL) AND id NOT IN (SELECT membre_id FROM inscriptions)
        AND id NOT IN (SELECT membre_id FROM forfaits WHERE membre_id IS NOT NULL)';
    /** For simple(): the letters whose HTML entity does not give the plain one, or that have none. shortcut: those with two
     *  accents (Vietnamese) still cut a word in two; add them if members need it. */
    private const LETTRES = ['ß' => 'ss', 'þ' => 'th', 'ð' => 'd', 'đ' => 'd', 'ď' => 'd', 'ł' => 'l', 'ľ' => 'l', 'ĺ' => 'l', 'ı' => 'i',
        'ā' => 'a', 'ă' => 'a', 'ą' => 'a', 'ć' => 'c', 'č' => 'c', 'ē' => 'e', 'ė' => 'e', 'ę' => 'e', 'ě' => 'e', 'ğ' => 'g', 'ī' => 'i', 'į' => 'i',
        'ń' => 'n', 'ň' => 'n', 'ō' => 'o', 'ő' => 'o', 'ŕ' => 'r', 'ř' => 'r', 'ś' => 's', 'ş' => 's', 'ș' => 's', 'š' => 's', 'ť' => 't', 'ţ' => 't',
        'ț' => 't', 'ū' => 'u', 'ů' => 'u', 'ű' => 'u', 'ų' => 'u', 'ź' => 'z', 'ż' => 'z', 'ž' => 'z'];

    public function __construct(private base $base, private courriers $courriers, private string $adresse) {
    }

    // ---------- Account ----------

    /**
     * Opens an account, or sends a new link when the address already has one: the answer is the same, so the page never
     * tells who is a member. The link leaves by e-mail only. Until its owner has used it, nobody has proved the address:
     * the name typed first may be a mistake or a stranger's, and the latest one replaces it, as long as nothing is noted
     * on the sheet: a membership, a training or a booking stays under the name it was noted for.
     *
     * @param string $retour Page the link leads back to once the password is chosen (porte::retour()).
     */
    public function demander(string $prenom, string $nom, string $email, string $telephone, string $ip, string $retour = ''): void {
        $fiche = self::fiche($prenom, $nom, $email, $telephone);
        $this->limiterDemandes($fiche['email'], $ip);
        $this->base->transaction(function () use ($fiche, $retour): void {
            $membre = $this->parEmail($fiche['email']);
            if ($membre !== null && $this->base->valeur('SELECT count(*) FROM membres WHERE id = ? AND structure_id IS NULL AND gratuit = 0 AND suspendu = 0
                AND ' . self::VIERGE, [$membre['id']]) > 0) {
                $this->modifier($membre['id'], $fiche['prenom'], $fiche['nom'], $fiche['telephone']);
                $membre = $this->trouver($membre['id']);
            }
            $this->envoyerLien($membre ?? $this->creer($fiche), $retour);
        });
    }

    /** « Mot de passe oublié »: says nothing when the address is unknown. @param string $appareil As for connexion(). */
    public function oublie(string $email, string $ip, string $appareil = ''): void {
        $email = self::email($email);
        $this->limiterDemandes($this->compteur($email, $appareil), $ip);
        $this->base->transaction(function () use ($email): void {
            $membre = $this->parEmail($email);
            if ($membre !== null) {
                $this->envoyerLien($membre);
            }
        });
    }

    /** By the team: the account is opened and the member gets the link. @return int Its number. */
    public function inviter(string $prenom, string $nom, string $email, string $telephone): int {
        $fiche = self::fiche($prenom, $nom, $email, $telephone);
        return $this->base->transaction(function () use ($fiche): int {
            if ($this->parEmail($fiche['email']) !== null) {
                throw new resa_exception('Cette adresse e-mail a déjà un compte : cherchez-la dans la liste des membres.');
            }
            $membre = $this->creer($fiche);
            $this->envoyerLien($membre);
            return $membre['id'];
        });
    }

    public function renvoyerLien(int $id): void {
        $this->base->transaction(fn() => $this->envoyerLien($this->trouver($id) ?? throw new resa_exception('Membre introuvable.')));
    }

    /** Member whose link carries this token, while it is valid. */
    public function duLien(string $jeton): ?array {
        $id = $this->base->valeur('SELECT membre_id FROM jetons WHERE empreinte = ? AND expire > ?',
            [hash('sha256', $jeton), $this->base->heure()]);
        return $id === null ? null : $this->trouver((int) $id);
    }

    /** The password the member chose; every link and every open session of the account end. @return array The member. */
    public function choisirMotDePasse(string $jeton, string $motDePasse, string $confirmation): array {
        // Before the slow hash: a false link must cost the server nothing.
        $membre = $this->duLien($jeton) ?? throw new resa_exception(self::MESSAGE_LIEN);
        try {
            comptes::motDePasseValide($motDePasse, $confirmation, [$membre['email'], "$membre[prenom] $membre[nom]"]);
        } catch (comptes_exception $e) {
            throw new resa_exception($e->getMessage());
        }
        $hash = password_hash($motDePasse, PASSWORD_DEFAULT);  // slow on purpose: before the lock
        return $this->base->transaction(function () use ($jeton, $hash): array {
            $membre = $this->duLien($jeton) ?? throw new resa_exception(self::MESSAGE_LIEN);
            $this->base->ecrire('DELETE FROM jetons WHERE membre_id = ?', [$membre['id']]);
            $this->base->ecrire('UPDATE membres SET hash = ?, vu = ? WHERE id = ?', [$hash, $this->base->maintenant(), $membre['id']]);
            return $this->trouver($membre['id']);
        });
    }

    /**
     * Login. An unknown address costs the same work as a known one.
     *
     * @param string $appareil Device cookie sent with the attempt (session::appareil()), '' if none.
     * @return array The member.
     */
    public function connexion(string $email, string $motDePasse, string $ip, string $appareil = ''): array {
        $email = mb_strtolower(trim($email));
        $compteur = $this->compteur($email, $appareil);
        // Each attempt counts before the password is checked, in the same locked step as the limits.
        $this->limiter(['couple' => "$email\n$ip", 'ip' => $ip, 'email' => $compteur], self::MAX_ECHECS, self::FENETRE_SECONDES,
            'Trop d’essais : réessayez dans un quart d’heure.');
        $membre = $this->parEmail($email);
        $hash = $membre === null || $this->sansMotDePasse($membre) ? null : $membre['hash'];
        if (!password_verify($motDePasse, $hash ?? $this->factice()) || $hash === null) {
            throw new resa_exception(self::MESSAGE_ECHEC);
        }
        // A login that succeeds gives its try back: the FabLab's own connection serves many members.
        $this->base->ecrire('DELETE FROM essais WHERE cle = ?', [$this->cle('couple', "$email\n$ip")]);
        foreach (['ip' => $ip, 'email' => $compteur] as $genre => $valeur) {
            $this->base->ecrire('DELETE FROM essais WHERE rowid = (SELECT max(rowid) FROM essais WHERE cle = ?)', [$this->cle($genre, $valeur)]);
        }
        return $this->base->transaction(function () use ($membre, $hash): array {
            // The password just checked may have been replaced in the meantime, or the account erased.
            if ($this->base->ecrire('UPDATE membres SET vu = ? WHERE id = ? AND hash = ?', [$this->base->maintenant(), $membre['id'], $hash]) === 0) {
                throw new resa_exception(self::MESSAGE_ECHEC);
            }
            return $this->trouver($membre['id']);
        });
    }

    /** Device cookie of a browser where this address has just logged in (porte::connecter()), as the team's (comptes). */
    public function appareil(string $email): string {
        return comptes::marque($email, $this->base->heure(), $this->cle('appareils', ''));
    }

    /** Before each booking, registration, alert or change of their details a member asks for: a program must not fill the
     *  diary nor the mailboxes, nor change the sheet so often that the team can no longer save it (enregistrer()). */
    public function freiner(int $membre_id): void {
        $this->limiter(['action' => (string) $membre_id], ['action' => self::MAX_ACTIONS], 3600,
            'Trop de changements en peu de temps : réessayez dans une heure.');
    }

    public function trouver(int $id): ?array {
        return $this->base->ligne('SELECT m.*, s.nom AS structure FROM membres m LEFT JOIN structures s ON s.id = m.structure_id
            WHERE m.id = ?', [$id]);
    }

    /** Whether nobody has a password for this account: never chosen, or cut with the old address (enregistrer()). */
    public function sansMotDePasse(array $membre): bool {
        return in_array($membre['hash'], [null, self::COUPE], true);
    }

    public function parEmail(string $email): ?array {
        $id = $this->base->valeur('SELECT id FROM membres WHERE email = ?', [$email]);
        return $id === null ? null : $this->trouver((int) $id);
    }

    /** What the member changes alone; the address stays, since it is what proves who they are. */
    public function modifier(int $id, string $prenom, string $nom, string $telephone): void {
        $f = self::fiche($prenom, $nom, 'x@example.org', $telephone);
        $this->base->transaction(function () use ($id, $f): void {
            $this->base->ecrire('UPDATE membres SET prenom = ?, nom = ?, telephone = ? WHERE id = ?',
                [$f['prenom'], $f['nom'], $f['telephone'], $id]);
            $this->rattacher($id);
        });
    }

    /** Everything the tool holds about a member, for their own copy (RGPD, articles 15 and 20). */
    public function exporter(int $id): array {
        $membre = $this->trouver($id) ?? throw new resa_exception('Membre introuvable.');
        unset($membre['hash'], $membre['structure_id']);
        return ['compte' => $membre,
            'formations' => $this->habilitations($id),
            'reservations' => $this->base->lire('SELECT m.nom AS machine, r.debut, r.fin, r.annulee, r.presence, r.reglement,
                r.montant, r.cree FROM reservations r JOIN machines m ON m.id = r.machine_id WHERE r.membre_id = ? ORDER BY r.debut', [$id]),
            'inscriptions' => $this->base->lire('SELECT s.titre, s.debut, i.etat, i.presence, i.cree FROM inscriptions i
                JOIN seances s ON s.id = i.seance_id WHERE i.membre_id = ? ORDER BY s.debut', [$id]),
            'forfaits' => $this->base->lire('SELECT t.nom, f.minutes, f.du, f.au FROM forfaits f JOIN tarifs t ON t.id = f.tarif_id
                WHERE f.membre_id = ?', [$id]),
            'alertes' => $this->base->lire('SELECT m.nom AS machine, a.debut FROM alertes a JOIN machines m ON m.id = a.machine_id
                WHERE a.membre_id = ?', [$id]),
            'adhesions' => $this->base->lire('SELECT personne, fin FROM adhesions WHERE email = ?', [$membre['email']])];
    }

    /**
     * Erases a member and everything about them. Their coming bookings and sessions must be given back first
     * (planning::annuler, seances::desinscrire), so that the people waiting are told.
     */
    public function supprimer(int $id): void {
        $email = $this->trouver($id)['email'] ?? throw new resa_exception('Membre introuvable.');
        $this->base->transaction(function () use ($id, $email): void {
            $this->base->ecrire('DELETE FROM membres WHERE id = ?', [$id]);
            $this->base->ecrire('DELETE FROM adhesions WHERE email = ?', [$email]);
            $this->base->ecrire('DELETE FROM courriers WHERE destinataire = ?', [$email]);
        });
    }

    /**
     * Daily clean-up: accounts whose link was never used, people gone for three years, old attempts and links.
     *
     * @param \Closure $effacer Erases one of the people gone the whole way, which keeps what they paid and the hours they
     *        used: resa::purger() gives it, and is the one to call.
     */
    public function purger(\Closure $effacer): void {
        $t = $this->base->heure();
        $limite = date('Y-m-d', (int) strtotime(self::OUBLI, $t));
        $this->base->ecrire('DELETE FROM jetons WHERE expire <= ?', [$t]);
        $this->base->ecrire('DELETE FROM essais WHERE t <= ?', [$t - 3600]);
        $this->base->ecrire('DELETE FROM courriers WHERE cree < ?', [date('Y-m-d H:i', $t - 7 * 86400)]);
        $this->base->ecrire('DELETE FROM adhesions WHERE fin < ?', [$limite]);
        $this->base->ecrire('DELETE FROM alertes WHERE debut < ?', [$this->base->maintenant()]);
        $this->base->ecrire('DELETE FROM membres WHERE cree < ? AND id NOT IN (SELECT membre_id FROM jetons) AND ' . self::VIERGE,
            [date('Y-m-d H:i', $t - 30 * 86400)]);
        foreach ($this->base->lire('SELECT id FROM membres WHERE coalesce(vu, cree) < :l AND coalesce(adhesion_fin, \'\') < :l
            AND id NOT IN (SELECT membre_id FROM reservations WHERE fin >= :l AND membre_id IS NOT NULL)
            AND id NOT IN (SELECT i.membre_id FROM inscriptions i JOIN seances s ON s.id = i.seance_id WHERE s.fin >= :l)', ['l' => $limite]) as ['id' => $id]) {
            $effacer($id);
        }
    }

    // ---------- By the team ----------

    /** @return array<int, array<string, mixed>> Members by name; $q looks in the name, the address, the structure and the trainings. */
    public function liste(string $q = '', string $filtre = ''): array {
        $jour = $this->base->aujourdhui();
        $ou = ['ajour' => 'm.adhesion_fin >= :jour', 'expiree' => '(m.adhesion_fin IS NULL OR m.adhesion_fin < :jour)'][$filtre] ?? ':jour = :jour';
        $membres = $this->base->lire("SELECT m.*, s.nom AS structure,
            (SELECT group_concat(f.nom, ', ') FROM habilitations h JOIN formations f ON f.id = h.formation_id WHERE h.membre_id = m.id) AS formations
            FROM membres m LEFT JOIN structures s ON s.id = m.structure_id WHERE $ou ORDER BY m.nom COLLATE NOCASE, m.prenom COLLATE NOCASE",
            ['jour' => $jour]);
        // Compared without accents nor order of the words, which SQLite alone does not do.
        $mots = array_filter(explode(' ', self::simple($q)));
        return array_values(array_filter($membres, static function (array $m) use ($mots): bool {
            $texte = self::simple("$m[prenom] $m[nom] $m[email] $m[structure] $m[formations]");
            return array_filter($mots, static fn(string $mot): bool => !str_contains($texte, $mot)) === [];
        }));
    }

    /**
     * What the team changes on a member's sheet. Another address may be another person's: whoever had the account with the
     * old one no longer enters, and a link leaves for the new one.
     *
     * @param string $lu resa_empreinte() of the sheet the form was filled from: a change made since is never written over.
     * @return bool Whether the address changed.
     */
    public function enregistrer(int $id, array $champs, string $lu = ''): bool {
        $f = self::fiche($champs['prenom'] ?? '', $champs['nom'] ?? '', $champs['email'] ?? '', $champs['telephone'] ?? '');
        $fin = $champs['adhesion_fin'] ?? '';
        if ($fin !== '' && !resa_jour_valide($fin)) {
            throw new resa_exception('Date de fin d’adhésion refusée.');
        }
        return $this->base->transaction(function () use ($id, $f, $fin, $champs, $lu): bool {
            $avant = $this->trouver($id) ?? throw new resa_exception('Membre introuvable.');
            if ($lu !== '' && $lu !== resa_empreinte($avant)) {
                throw new resa_exception('Cette fiche a changé entre-temps : relisez-la, puis recommencez.');
            }
            $autre = $this->parEmail($f['email']);
            if ($autre !== null && $autre['id'] !== $id) {
                throw new resa_exception('Cette adresse e-mail est déjà celle d’un autre compte.');
            }
            $autreAdresse = strcasecmp($avant['email'], $f['email']) !== 0;
            if ($autreAdresse) {
                // The links already sent, the password and the open sessions (porte::empreinte()) stop working.
                $this->base->ecrire('DELETE FROM jetons WHERE membre_id = ?', [$id]);
                $this->base->ecrire('UPDATE membres SET hash = ? WHERE id = ? AND hash IS NOT NULL', [self::COUPE, $id]);
            }
            $this->base->ecrire('UPDATE membres SET prenom = :prenom, nom = :nom, email = :email, telephone = :telephone,
                adhesion_fin = :fin, gratuit = :gratuit, suspendu = :suspendu, structure_id = :structure WHERE id = :id',
                $f + ['fin' => $fin ?: null, 'gratuit' => !empty($champs['gratuit']), 'suspendu' => !empty($champs['suspendu']),
                    'structure' => $this->structure($champs['structure'] ?? ''), 'id' => $id]);
            $this->rattacher($id);
            if ($autreAdresse) {
                $this->envoyerLien($this->trouver($id));
            }
            return $autreAdresse;
        });
    }

    /** Trainings the team validated for a member. */
    public function habilitations(int $id): array {
        return $this->base->lire('SELECT f.id, f.nom, h.date, h.par FROM habilitations h JOIN formations f ON f.id = h.formation_id
            WHERE h.membre_id = ? ORDER BY f.nom', [$id]);
    }

    /**
     * Validates these trainings; the ones already there keep their date and who validated them. $retirer: withdraws the
     * others. $affichees: the ones that were ticked when the form was shown; only what the form changed is changed, and
     * what somebody else did in between stays.
     */
    public function habiliter(int $id, array $formations, string $par, bool $retirer = false, ?array $affichees = null): void {
        $this->base->transaction(function () use ($id, $formations, $par, $retirer, $affichees): void {
            if ($retirer) {
                foreach (array_diff($affichees ?? array_column($this->habilitations($id), 'id'), $formations) as $f) {
                    $this->base->ecrire('DELETE FROM habilitations WHERE membre_id = ? AND formation_id = ?', [$id, $f]);
                }
            }
            foreach (array_diff($formations, $affichees ?? []) as $f) {
                $this->base->ecrire('INSERT OR IGNORE INTO habilitations (membre_id, formation_id, date, par)
                    SELECT ?, id, ?, ? FROM formations WHERE id = ?', [$id, $this->base->aujourdhui(), $par, $f]);
            }
        });
    }

    /**
     * Memberships from HelloAsso's export (CSV): one year from the day of payment. The person is found by address and
     * name; without an account under this name, the membership waits for it (rattacher()). Never shortens one.
     *
     * @return array{lignes: int, membres: int, attente: int, ignorees: int, autres: array<int, array{id: int,
     *         compte: string, fichier: string, fin: string}>} autres: among those that wait, the ones whose address has
     *         an account under another name (a nickname, or somebody who paid for two): the team knows which it is.
     */
    public function importerAdhesions(string $csv): array {
        $bilan = ['lignes' => 0, 'membres' => 0, 'attente' => 0, 'ignorees' => 0];
        $autres = [];
        [$colonnes, $lignes] = self::csv($csv);
        $this->base->transaction(function () use ($colonnes, $lignes, &$bilan, &$autres): void {
            foreach ($lignes as $l) {
                $bilan['lignes']++;
                $email = mb_strtolower(trim($l[$colonnes['email']] ?? ''));
                $noms = [$l[$colonnes['prenom']] ?? '', $l[$colonnes['nom']] ?? ''];
                $personne = self::personne(...$noms);
                $jour = self::jourCsv($l[$colonnes['date']] ?? '');
                $etat = self::simple($colonnes['etat'] === null ? '' : ($l[$colonnes['etat']] ?? ''));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $personne === '' || $jour === null || $jour > $this->base->aujourdhui()
                    || preg_match('~rembours|refus|annul|echec|abandon~', $etat)) {
                    $bilan['ignorees']++;
                    continue;
                }
                $fin = self::finAdhesion($jour);
                $this->base->ecrire('INSERT INTO adhesions (email, personne, fin) VALUES (?, ?, ?)
                    ON CONFLICT (email, personne) DO UPDATE SET fin = max(fin, excluded.fin)', [$email, $personne, $fin]);
                $membre = $this->parEmail($email);
                if ($membre !== null && self::personne($membre['prenom'], $membre['nom']) === $personne) {
                    $this->rattacher($membre['id']);
                    $bilan['membres']++;
                    continue;
                }
                $bilan['attente']++;
                if ($membre !== null) {
                    $autres["$email\n$personne"] = ['id' => $membre['id'], 'compte' => "$membre[prenom] $membre[nom]",
                        'fichier' => resa_ligne(implode(' ', $noms), 120),
                        'fin' => max($fin, $autres["$email\n$personne"]['fin'] ?? '')];
                }
            }
        });
        return $bilan + ['autres' => array_values($autres)];
    }

    /** Last day of a membership taken on $jour: one year, from date to date. */
    public static function finAdhesion(string $jour): string {
        return date('Y-m-d', (int) strtotime("$jour +1 year -1 day"));
    }

    /** Whether the membership covers this day. */
    public static function aJour(array $membre, string $quand): bool {
        return ($membre['adhesion_fin'] ?? '') >= substr($quand, 0, 10);
    }

    // ---------- Inside ----------

    /** @return array{prenom: string, nom: string, email: string, telephone: string} */
    private static function fiche(string $prenom, string $nom, string $email, string $telephone): array {
        // Some address books put invisible marks (\p{Cf}) around a number: nobody could see why it is refused.
        $f = ['prenom' => resa_ligne($prenom, 200), 'nom' => resa_ligne($nom, 200),
            'telephone' => resa_ligne((string) preg_replace('~\p{Cf}+~u', '', $telephone), 30)];
        if ($f['prenom'] === '' || $f['nom'] === '') {
            throw new resa_exception('Indiquez le prénom et le nom.');
        }
        // The name goes into an e-mail to an address nobody has proved yet: it must not carry somebody's message there,
        // nor a link, nor a phone number.
        if (!preg_match('~^[\p{L}\p{M} \'’.-]+\z~u', "$f[prenom] $f[nom]") || preg_match('~\w\.\w{2}~u', "$f[prenom] $f[nom]")) {
            throw new resa_exception('Écrivez seulement le prénom et le nom : ni chiffre, ni adresse, ni lien.');
        }
        if (mb_strlen($f['prenom']) > self::MAX_PRENOM || mb_strlen($f['nom']) > self::MAX_NOM) {
            throw new resa_exception('Trop long : ' . self::MAX_PRENOM . ' caractères au plus pour le prénom, ' . self::MAX_NOM . ' pour le nom.');
        }
        $chiffres = strlen((string) preg_replace('~\D~', '', $f['telephone']));
        if ($f['telephone'] !== '' && (!preg_match('~^\+?[\d .()-]+\z~', $f['telephone']) || $chiffres < 8 || $chiffres > 15)) {
            throw new resa_exception('Numéro de téléphone refusé : des chiffres seulement, par exemple 06 00 00 00 00.');
        }
        return $f + ['email' => self::email($email)];
    }

    private static function email(string $email): string {
        $email = mb_strtolower(trim($email));
        // Without « ? », « & » nor « % », which would add a recipient to the team's mailto: links.
        if (strlen($email) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('~^[a-z0-9.!#$\'*+/=^_`{|}\~-]+@~', $email)) {
            throw new resa_exception('Adresse e-mail refusée : une adresse de la forme nom@domaine.fr.');
        }
        return $email;
    }

    private function creer(array $fiche): array {
        $id = $this->base->inserer('membres', $fiche + ['cree' => $this->base->maintenant()]);
        $this->rattacher($id);
        return $this->trouver($id);
    }

    /**
     * Gives a member the membership that waits under their address and name, if any (HelloAsso's import), each time one
     * of the two may have changed. It then waits no more: a date the team corrects by hand stays, until the next import.
     */
    private function rattacher(int $id): void {
        $membre = $this->trouver($id);
        $cles = [$membre['email'], self::personne($membre['prenom'], $membre['nom'])];
        $fin = $this->base->valeur('SELECT fin FROM adhesions WHERE email = ? AND personne = ?', $cles);
        if ($fin !== null) {
            $this->base->ecrire('UPDATE membres SET adhesion_fin = max(coalesce(adhesion_fin, \'\'), ?) WHERE id = ?', [$fin, $id]);
            $this->base->ecrire('DELETE FROM adhesions WHERE email = ? AND personne = ?', $cles);
        }
    }

    private function envoyerLien(array $membre, string $retour = ''): void {
        $jeton = bin2hex(random_bytes(32));
        $this->base->inserer('jetons', ['empreinte' => hash('sha256', $jeton), 'membre_id' => $membre['id'],
            'expire' => $this->base->heure() + self::LIEN_SECONDES]);
        $lien = $this->adresse . 'motdepasse.php?jeton=' . $jeton . ($retour === '' ? '' : '&retour=' . rawurlencode($retour));
        $sinon = 'Si vous n’avez rien demandé, ignorez ce message : rien ne change.';
        [$sujet, $dit, $sinon] = match (true) {
            $membre['hash'] === null => ['Votre compte de réservation au FabLab',
                'Votre compte de réservation au FabLab de Nîmes est prêt. Choisissez votre mot de passe :', $sinon],
            $this->sansMotDePasse($membre) => ['Votre nouvelle adresse de connexion au FabLab',
                'L’adresse e-mail de votre compte de réservation au FabLab de Nîmes a changé : vous vous connectez maintenant avec celle-ci. '
                . 'L’ancien mot de passe ne sert plus. Choisissez-en un nouveau :', 'Si vous n’avez pas de compte au FabLab, ignorez ce message.'],
            default => ['Votre mot de passe au FabLab',
                'Vous avez déjà un compte de réservation au FabLab de Nîmes. Ce lien sert à choisir un nouveau mot de passe :', $sinon],
        };
        $this->courriers->ecrire($membre['email'], $sujet, "Bonjour {$membre['prenom']},\n\n$dit\n$lien\n\n"
            . "Le lien sert une seule fois, pendant 7 jours. $sinon\n\nLe FabLab de Nîmes\n");
    }

    private function structure(string $nom): ?int {
        $nom = resa_ligne($nom, 120);
        if ($nom === '') {
            return null;
        }
        $this->base->ecrire('INSERT OR IGNORE INTO structures (nom) VALUES (?)', [$nom]);
        return (int) $this->base->valeur('SELECT id FROM structures WHERE nom = ?', [$nom]);
    }

    private function limiterDemandes(string $compteur, string $ip): void {
        $this->limiter(['demande-ip' => $ip, 'demande-email' => $compteur, 'demande-tout' => ''], self::MAX_DEMANDES, 3600,
            'Trop de demandes : réessayez dans une heure, ou écrivez-nous.');
    }

    /** Whether these requests are refused to everybody for now: the team is told on its planning. */
    public function demandesBloquees(): bool {
        return $this->essais($this->cle('demande-tout', ''), 3600) >= self::MAX_DEMANDES['demande-tout'];
    }

    /** What the tries about an address count against: the address, which anybody can fill to lock its owner out, or the
     *  device where this owner already logged in. */
    private function compteur(string $email, string $appareil): string {
        return comptes::signature($email, $appareil, $this->base->heure(), $this->cle('appareils', '')) ?? $email;
    }

    /** Counts one more try for each of these, or refuses when one has reached its limit. */
    private function limiter(array $quoi, array $max, int $fenetre, string $message): void {
        $t = $this->base->heure();
        $this->base->transaction(function () use ($quoi, $max, $fenetre, $message, $t): void {
            $this->base->ecrire('DELETE FROM essais WHERE t <= ?', [$t - 3600]);
            foreach ($quoi as $genre => $valeur) {
                $cle = $this->cle($genre, $valeur);
                if ($this->essais($cle, $fenetre) >= $max[$genre]) {
                    if ($genre === 'demande-tout') {
                        error_log('reservations: limit of account requests reached for the whole site, everybody is refused for up to an hour');
                    }
                    throw new resa_exception($message);
                }
                $this->base->inserer('essais', ['cle' => $cle, 't' => $t]);
            }
        });
    }

    /** Tries counted under this key within the last $fenetre seconds. */
    private function essais(string $cle, int $fenetre): int {
        return (int) $this->base->valeur('SELECT count(*) FROM essais WHERE cle = ? AND t > ?', [$cle, $this->base->heure() - $fenetre]);
    }

    private function cle(string $genre, string $valeur): string {
        return hash_hmac('sha256', "$genre\n$valeur", $this->base->secret());
    }

    /** Hash checked when the address is unknown, made once with the same settings as real ones. */
    private function factice(): string {
        $hash = $this->base->reglage('factice');
        if ($hash === '' || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            $this->base->regler('factice', $hash);
        }
        return $hash;
    }

    /** Lower case, without accents nor punctuation: « Élodie D'Arc » → « elodie d arc ». */
    public static function simple(string $texte): string {
        // Through the entities' names (&eacute; → e, &oelig; → oe): no other PHP extension to install.
        // The other names (&rsquo;, &deg;…) are punctuation: « D’Arc » typed on a phone is « D'Arc ».
        $texte = strtr((string) preg_replace('~\p{M}~u', '', mb_strtolower($texte)), self::LETTRES);
        $texte = (string) preg_replace(['~&([a-z]{1,2})(?:acute|grave|circ|cedil|uml|tilde|ring|lig|slash);~', '~&\w+;~'], ['$1', ' '],
            htmlentities($texte, ENT_NOQUOTES, 'UTF-8'));
        return trim((string) preg_replace('~[^a-z0-9@.]+~', ' ', $texte));
    }

    /** The same person whatever the order of their names, capitals and accents. */
    private static function personne(string $prenom, string $nom): string {
        $mots = array_filter(explode(' ', self::simple(str_replace('.', ' ', "$prenom $nom"))));
        sort($mots);
        return implode(' ', $mots);
    }

    /** @return array{0: array<string, ?int>, 1: array<int, array<int, string>>} Where each field is, and the rows. */
    private static function csv(string $csv): array {
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        }
        $csv = (string) preg_replace('~^\x{FEFF}~u', '', $csv);
        $premiere = (string) strtok($csv, "\n");
        $separateur = substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ',';
        $flux = fopen('php://memory', 'r+');
        fwrite($flux, $csv);
        rewind($flux);
        $entetes = array_map(self::simple(...), array_map(strval(...), fgetcsv($flux, null, $separateur, '"', '') ?: []));
        // The member's own columns before the payer's.
        $trouver = static function (string ...$motifs) use ($entetes): ?int {
            foreach ($motifs as $motif) {
                foreach ($entetes as $i => $e) {
                    if (preg_match($motif, $e)) {
                        return $i;
                    }
                }
            }
            return null;
        };
        $colonnes = ['email' => $trouver('~^e ?mail.*adherent~', '~adherent.*mail~', '~^e ?mail$~', '~mail~'),
            'prenom' => $trouver('~^prenom.*adherent~', '~^prenom$~', '~^prenom~'),
            'nom' => $trouver('~^nom.*adherent~', '~^nom$~', '~^nom (?!.*(campagne|formule|tarif))~'),
            'date' => $trouver('~^date$~', '~^date.*(adhesion|paiement|commande)~', '~^date (?!.*naissance)~'),
            'etat' => $trouver('~^(statut|etat)~')];
        foreach (['email', 'prenom', 'nom', 'date'] as $c) {
            if ($colonnes[$c] === null) {
                throw new resa_exception('Fichier refusé : il faut l’export CSV des adhésions de HelloAsso, avec les colonnes e-mail, prénom, nom et date.');
            }
        }
        $lignes = [];
        while (($l = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            if (array_filter($l, static fn($v): bool => trim((string) $v) !== '') !== []) {
                $lignes[] = array_map(strval(...), $l);
            }
        }
        fclose($flux);
        return [$colonnes, $lignes];
    }

    /** Day of a CSV date: « 05/01/2027 14:32 » or « 2027-01-05… ». */
    private static function jourCsv(string $date): ?string {
        $jour = preg_match('~^(\d\d)/(\d\d)/(\d{4})~', trim($date), $m) ? "$m[3]-$m[2]-$m[1]" : substr(trim($date), 0, 10);
        return resa_jour_valide($jour) ? $jour : null;
    }
}
