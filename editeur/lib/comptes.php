<?php
// Accounts of the online editor: comptes.json in DATA_DIR, outside the web root. Nobody ever chooses a password for
// somebody else: an administrator (comptes.php) or the server (bin/compte.php) creates a one-time invitation link,
// and the member sets the password on invitation.php. Entry of comptes.json (docs/conception.md §3.1):
// {"id", "nom", "role": one of ROLES, "hash": password_hash()|null,
//  "invitation": {"jeton": sha256 of the link's token, "expire": ISO date}|null, "cree": ISO date}

class comptes_exception extends \RuntimeException {
}

final class comptes {
    public const ROLES = ['admin' => 'Administrateur', 'equipe' => 'Site et réservations', 'editeur' => 'Éditeur du site',
        'accueil' => 'Réservations'];
    /** What each right opens: the site's content, the bookings (members' data), the accounts. */
    private const DROITS = ['site' => ['admin', 'equipe', 'editeur'], 'reservations' => ['admin', 'equipe', 'accueil'], 'admin' => ['admin']];
    public const MIN_MOT_DE_PASSE = 12;
    /** Beyond this, password_hash() would only waste time: bcrypt reads 72 bytes. */
    private const MAX_MOT_DE_PASSE = 200;
    private const ID = '~^[a-z0-9][a-z0-9._-]{0,39}\z~';
    private const INVITATION_SECONDES = 7 * 86400;
    /** Login: this many failures per account name (or known device) within the window block the next attempts. */
    private const MAX_ECHECS = 5;
    /** Per address, far more: members behind one connection (the FabLab's) must not lock each other out. */
    private const MAX_ECHECS_ADRESSE = 30;
    private const FENETRE_SECONDES = 900;
    /** Cookie set at login (session::connecter()) on a device where an account proved who it is. */
    public const COOKIE_APPAREIL = 'lefablab_appareil';
    public const APPAREIL_SECONDES = 365 * 86400;
    /** Same answer for an unknown name and a wrong password: the page never tells which accounts exist. */
    public const MESSAGE_ECHEC = 'Identifiant ou mot de passe incorrect.';
    private const MESSAGE_LIEN = "Ce lien d'invitation n'est plus valable (déjà utilisé ou plus de 7 jours) : demandez-en un nouveau à un administrateur.";
    private const MESSAGE_DISQUE = "Les comptes de l'éditeur sont inaccessibles sur ce serveur : prévenir son administrateur.";

    private \Closure $horloge;

    /**
     * @param string $dir Data folder of the editor (DATA_DIR).
     * @param \Closure|null $horloge Current time as a Unix timestamp; the tests move it forward.
     */
    public function __construct(private string $dir, ?\Closure $horloge = null) {
        $this->horloge = $horloge ?? time(...);
    }

    /** All accounts, in the order they were created. */
    public function liste(): array {
        $fichier = $this->dir . '/comptes.json';
        if (!is_file($fichier)) {
            return [];
        }
        // An unreadable file is an error, never "no account": the installer would then invite a new administrator.
        $comptes = json_decode((string) @file_get_contents($fichier), true);
        if (!is_array($comptes) || !array_is_list($comptes)) {
            throw new comptes_exception(self::MESSAGE_DISQUE);
        }
        return $comptes;
    }

    public function trouver(string $id): ?array {
        $comptes = $this->liste();
        $i = self::indice($comptes, $id);
        return $i === null ? null : $comptes[$i];
    }

    /**
     * Creates an account waiting for its owner.
     *
     * @return string Token of the invitation link (only its sha256 is kept).
     */
    public function inviter(string $id, string $nom, string $role): string {
        $id = self::identifiant($id);
        $nom = self::nom($nom);
        self::role($role);
        return $this->modifier(function (array $comptes) use ($id, $nom, $role): array {
            if (self::indice($comptes, $id) !== null) {
                throw new comptes_exception("Le compte « $id » existe déjà : envoyez-lui plutôt un nouveau lien.");
            }
            [$jeton, $invitation] = $this->invitation();
            $compte = ['id' => $id, 'nom' => $nom, 'role' => $role, 'hash' => null, 'invitation' => $invitation,
                'cree' => date('c', ($this->horloge)())];
            return [[...$comptes, $compte], $jeton];
        });
    }

    /**
     * New one-time link for an existing account (forgotten password, expired invitation). The current password keeps
     * working until the link is used.
     *
     * @return string Token of the invitation link.
     */
    public function nouveauLien(string $id): string {
        return $this->modifier(function (array $comptes) use ($id): array {
            $i = self::indice($comptes, $id) ?? throw new comptes_exception('Compte introuvable.');
            [$jeton, $invitation] = $this->invitation();
            $comptes[$i] = array_replace($comptes[$i], ['invitation' => $invitation]);
            return [$comptes, $jeton];
        });
    }

    public function changerRole(string $id, string $role): void {
        self::role($role);
        $this->modifier(function (array $comptes) use ($id, $role): array {
            $i = self::indice($comptes, $id) ?? throw new comptes_exception('Compte introuvable.');
            if ($role !== 'admin' && $comptes[$i]['role'] === 'admin') {
                self::pasLeDernierAdmin($comptes, $id);
            }
            $comptes[$i] = array_replace($comptes[$i], ['role' => $role]);
            return [$comptes, null];
        });
    }

    /** Removes an account: its session ends at its next request (lib/session.php checks the account each time). */
    public function retirer(string $id): void {
        $this->modifier(function (array $comptes) use ($id): array {
            $i = self::indice($comptes, $id) ?? throw new comptes_exception('Compte introuvable.');
            if ($comptes[$i]['role'] === 'admin') {
                self::pasLeDernierAdmin($comptes, $id);
            }
            return [array_values(array_filter($comptes, static fn(array $c): bool => $c['id'] !== $id)), null];
        });
    }

    /** Account whose invitation link carries this token, while the link is valid. */
    public function invite(string $jeton): ?array {
        $comptes = $this->liste();
        $i = $this->indiceInvitation($comptes, $jeton);
        return $i === null ? null : $comptes[$i];
    }

    /**
     * Sets the password the member chose on the invitation page; the link stops working.
     *
     * @return array The account.
     */
    public function accepter(string $jeton, string $motDePasse, string $confirmation): array {
        // Before the slow hash: a false link must cost the server nothing.
        $compte = $this->invite($jeton) ?? throw new comptes_exception(self::MESSAGE_LIEN);
        self::motDePasseValide($motDePasse, $confirmation, [$compte['id'], $compte['nom']]);
        $hash = password_hash($motDePasse, PASSWORD_DEFAULT);  // Slow on purpose: done before taking the lock.
        return $this->modifier(function (array $comptes) use ($jeton, $hash): array {
            $i = $this->indiceInvitation($comptes, $jeton) ?? throw new comptes_exception(self::MESSAGE_LIEN);
            $comptes[$i] = array_replace($comptes[$i], ['hash' => $hash, 'invitation' => null]);
            return [$comptes, $comptes[$i]];
        });
    }

    /**
     * Login. An unknown name costs the same work as a known one (a password_verify() against a dummy hash).
     *
     * @param string $appareil Device cookie sent with the attempt ('' if none): on a device where this account
     *                         already logged in, failures count against the device instead of the account name,
     *                         which anybody can fill to lock the account's owner out.
     * @return array The account.
     * @throws comptes_exception With a message for the login page.
     */
    public function connexion(string $id, string $motDePasse, string $ip, string $appareil = ''): array {
        $id = strtolower(trim($id));
        $cle = $this->cleAppareils();
        $signature = $cle === null ? null : self::signature($id, $appareil, ($this->horloge)(), $cle);
        $limites = [($signature === null ? 'id:' . $id : 'appareil:' . $signature) => self::MAX_ECHECS,
            'ip:' . $ip => self::MAX_ECHECS_ADRESSE];
        // Each attempt counts before the password is checked, in the same locked step as the limit: parallel
        // requests cannot all slip in under it. A failed attempt stays counted; a successful one is given back.
        $pris = [];
        foreach ($limites as $cle => $max) {
            $t = $this->reserver($cle, $max);
            if ($t === null) {
                foreach ($pris as $c => $r) {
                    $this->rendre($c, $r);
                }
                throw new comptes_exception("Trop d'essais : réessayez dans un quart d'heure.");
            }
            $pris[$cle] = $t;
        }
        $compte = preg_match(self::ID, $id) ? $this->trouver($id) : null;
        $hash = is_string($compte['hash'] ?? null) ? $compte['hash'] : $this->factice();
        if (!password_verify($motDePasse, $hash) || !is_string($compte['hash'] ?? null)) {
            throw new comptes_exception(self::MESSAGE_ECHEC);
        }
        @unlink($this->fichierEchecs(array_key_first($limites)));
        $this->rendre('ip:' . $ip, $pris['ip:' . $ip]);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $nouveau = password_hash($motDePasse, PASSWORD_DEFAULT);
            $this->modifier(function (array $comptes) use ($id, $hash, $nouveau): array {
                $i = self::indice($comptes, $id);
                if ($i !== null && $comptes[$i]['hash'] === $hash) {
                    $comptes[$i] = array_replace($comptes[$i], ['hash' => $nouveau]);
                }
                return [$comptes, null];
            });
            $compte = $this->trouver($id) ?? $compte;
        }
        return $compte;
    }

    /**
     * Value of the device cookie for an account that just proved who it is, or null when the key cannot be kept: logins
     * then count against the account name.
     */
    public function appareil(string $id): ?string {
        $cle = $this->cleAppareils();
        return $cle === null ? null : self::marque($id, ($this->horloge)(), $cle);
    }

    /** A device cookie: the time, then a signature of the account name and that time. Also the members' (membres::appareil()). */
    public static function marque(string $id, int $t, string $cle): string {
        return $t . '.' . hash_hmac('sha256', "$id\n$t", $cle);
    }

    /** Signature of a device cookie made with this key for this account within the year before $t, or null. */
    public static function signature(string $id, string $appareil, int $t, string $cle): ?string {
        return preg_match('~^(\d{1,12})\.([0-9a-f]{64})\z~', $appareil, $m) && (int) $m[1] >= $t - self::APPAREIL_SECONDES
            && hash_equals(self::marque($id, (int) $m[1], $cle), $appareil) ? $m[2] : null;
    }

    /** @param string $droit 'site', 'reservations' or 'admin'. */
    public static function peut(array $compte, string $droit): bool {
        return in_array($compte['role'], self::DROITS[$droit], true);
    }

    /** State of an account in words, for the accounts page and the command line. */
    public function etat(array $compte): string {
        $invitation = $compte['invitation'] ?? null;
        $actif = is_string($compte['hash'] ?? null);
        if (!is_array($invitation)) {
            return $actif ? 'actif' : 'sans mot de passe';
        }
        $expire = (int) strtotime((string) $invitation['expire']);
        $quand = date('d/m/Y à H:i', $expire);
        $lien = $expire > ($this->horloge)() ? "lien en attente jusqu'au $quand" : "lien expiré le $quand";
        return $actif ? "actif, $lien" : $lien;
    }

    /** Account name as typed, normalised, or a refusal saying what is accepted. */
    public static function identifiant(string $id): string {
        $id = strtolower(trim($id));
        if (!preg_match(self::ID, $id)) {
            throw new comptes_exception('Identifiant refusé : 1 à 40 caractères, lettres minuscules sans accent, chiffres, '
                . 'points et tirets (par exemple marie.dupont).');
        }
        return $id;
    }

    /** @param string[] $interdits What anybody would try first: the account's name, its owner's, its e-mail address. */
    public static function motDePasseValide(string $motDePasse, string $confirmation, array $interdits = []): void {
        if ($motDePasse !== $confirmation) {
            throw new comptes_exception('Les deux mots de passe saisis ne sont pas identiques.');
        }
        if (mb_strlen($motDePasse) < self::MIN_MOT_DE_PASSE) {
            throw new comptes_exception('Mot de passe trop court : ' . self::MIN_MOT_DE_PASSE . ' caractères au moins.');
        }
        if (strlen($motDePasse) > self::MAX_MOT_DE_PASSE || str_contains($motDePasse, "\0")) {
            throw new comptes_exception('Mot de passe trop long : ' . self::MAX_MOT_DE_PASSE . ' caractères au plus.');
        }
        $lu = mb_strtolower(trim($motDePasse));
        $facile = str_replace(mb_substr($lu, 0, 1), '', $lu) === '';  // one character, repeated
        foreach (array_map(static fn(string $i): string => mb_strtolower(trim($i)), $interdits) as $interdit) {
            $facile = $facile || $lu === $interdit || (str_contains($interdit, '@') && str_contains($lu, $interdit));
        }
        if ($facile) {
            throw new comptes_exception('Choisissez un mot de passe qui ne soit ni votre adresse e-mail ou votre identifiant, '
                . 'ni votre nom, ni un seul caractère répété.');
        }
    }

    private static function nom(string $nom): string {
        $nom = trim((string) preg_replace('~\s+~u', ' ', $nom));
        if ($nom === '' || mb_strlen($nom) > 80 || preg_match('~[\x00-\x1F\x7F]~', $nom)) {
            throw new comptes_exception('Nom refusé : 1 à 80 caractères (par exemple Marie Dupont).');
        }
        return $nom;
    }

    private static function role(string $role): void {
        if (!isset(self::ROLES[$role])) {
            throw new comptes_exception('Rôle inconnu.');
        }
    }

    private static function indice(array $comptes, string $id): ?int {
        foreach ($comptes as $i => $compte) {
            if (($compte['id'] ?? null) === $id) {
                return $i;
            }
        }
        return null;
    }

    private function indiceInvitation(array $comptes, string $jeton): ?int {
        if (!preg_match('~^[0-9a-f]{64}\z~', $jeton)) {
            return null;
        }
        $empreinte = hash('sha256', $jeton);
        foreach ($comptes as $i => $compte) {
            $invitation = $compte['invitation'] ?? null;
            if (is_array($invitation) && hash_equals((string) ($invitation['jeton'] ?? ''), $empreinte)
                && (int) strtotime((string) ($invitation['expire'] ?? '')) > ($this->horloge)()) {
                return $i;
            }
        }
        return null;
    }

    /** Refuses to remove or demote $id unless another administrator can log in (an invitation alone is not enough). */
    private static function pasLeDernierAdmin(array $comptes, string $id): void {
        $autres = array_filter($comptes, static fn(array $c): bool =>
            $c['role'] === 'admin' && $c['id'] !== $id && is_string($c['hash'] ?? null));
        if ($autres === []) {
            throw new comptes_exception("C'est le dernier administrateur qui peut se connecter : nommez d'abord un autre "
                . "administrateur et attendez qu'il ait choisi son mot de passe.");
        }
    }

    /** @return array{0: string, 1: array} Token for the link, and what the accounts file keeps of it. */
    private function invitation(): array {
        $jeton = bin2hex(random_bytes(32));
        return [$jeton, ['jeton' => hash('sha256', $jeton), 'expire' => date('c', ($this->horloge)() + self::INVITATION_SECONDES)]];
    }

    /**
     * Reads, changes and writes the accounts file under a lock, in one step for readers (temporary file, rename).
     *
     * @param \Closure $changer array of accounts → [new array of accounts, result].
     * @return mixed The result.
     */
    private function modifier(\Closure $changer): mixed {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new comptes_exception(self::MESSAGE_DISQUE);
        }
        $verrou = @fopen($this->dir . '/comptes.lock', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new comptes_exception(self::MESSAGE_DISQUE);
        }
        try {
            [$comptes, $resultat] = $changer($this->liste());
            $json = json_encode(array_values($comptes), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
            $fichier = $this->dir . '/comptes.json';
            $temp = $fichier . '.tmp' . bin2hex(random_bytes(4));
            if (@file_put_contents($temp, $json) !== strlen($json) || !@chmod($temp, 0600) || !@rename($temp, $fichier)) {
                @unlink($temp);
                throw new comptes_exception(self::MESSAGE_DISQUE);
            }
            return $resultat;
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    /** Hash checked when the name is unknown, made once per server with the same settings as real ones. */
    private function factice(): string {
        $fichier = $this->dir . '/factice.hash';
        $hash = @file_get_contents($fichier);
        if (!is_string($hash) || !str_starts_with($hash, '$') || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            @file_put_contents($fichier, $hash, LOCK_EX);
        }
        return $hash;
    }

    /** Secret key of the device cookies, made once per server (a lost key only makes known devices unknown again). */
    private function cleAppareils(): ?string {
        $fichier = $this->dir . '/appareils.cle';
        $cle = @file_get_contents($fichier);
        if (is_string($cle) && preg_match('~^[0-9a-f]{64}\z~', $cle)) {
            return $cle;
        }
        $cle = bin2hex(random_bytes(32));
        return is_dir($this->dir) && @file_put_contents($fichier, $cle, LOCK_EX) === 64 && @chmod($fichier, 0600) ? $cle : null;
    }

    private function fichierEchecs(string $cle): string {
        // Keyed: a plain SHA-256 of an IPv4 address gives the address back to anyone who tries them all.
        return $this->dir . '/essais/' . hash_hmac('sha256', $cle, $this->cleAppareils() ?? '');
    }

    /**
     * Takes one login attempt for an account name, a device or an address, in the same locked step as the limit.
     * Returns the attempt's time, or null when the last quarter of an hour already holds $max of them.
     */
    private function reserver(string $cle, int $max = self::MAX_ECHECS): ?int {
        $t = ($this->horloge)();
        $pris = $this->essais($cle, static fn(array $recents): array =>
            count($recents) >= $max ? [$recents, false] : [[...$recents, $t], true]);
        if ($pris) {
            // One file per name or address tried: the stale ones go at each attempt (the privacy page says so).
            foreach (glob($this->dir . '/essais/*') ?: [] as $vieux) {
                if (@filemtime($vieux) < time() - self::FENETRE_SECONDES) {
                    @unlink($vieux);
                }
            }
        }
        return $pris ? $t : null;
    }

    /** Gives back an attempt taken by reserver(): the login succeeded, or was refused before any password check. */
    private function rendre(string $cle, int $t): void {
        $this->essais($cle, static function (array $recents) use ($t): array {
            $i = array_search($t, $recents, true);
            if ($i !== false) {
                array_splice($recents, $i, 1);
            }
            return [$recents, null];
        });
    }

    /**
     * Runs $changer on the recent attempts of an account name or an address, under an exclusive lock, and writes
     * what it returns. Fails closed: a disk that cannot keep the count refuses logins rather than allowing unlimited
     * guesses.
     */
    private function essais(string $cle, \Closure $changer): mixed {
        $dossier = $this->dir . '/essais';
        if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
            throw new comptes_exception(self::MESSAGE_DISQUE);
        }
        $fh = @fopen($this->fichierEchecs($cle), 'c+');
        if ($fh === false || !flock($fh, LOCK_EX)) {
            throw new comptes_exception(self::MESSAGE_DISQUE);
        }
        $maintenant = ($this->horloge)();
        $recents = array_values(array_filter(array_map('intval', explode("\n", (string) stream_get_contents($fh))),
            static fn(int $t): bool => $t > $maintenant - self::FENETRE_SECONDES));
        [$recents, $resultat] = $changer($recents);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, implode("\n", $recents));
        flock($fh, LOCK_UN);
        fclose($fh);
        return $resultat;
    }
}
