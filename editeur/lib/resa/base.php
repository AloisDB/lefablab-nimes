<?php
// Database of the FabLab's bookings: one SQLite file in DATA_DIR, outside the web root, next to the editor's accounts.
// Times are the wall clock of Nîmes, 'YYYY-MM-DD HH:MM': they sort and compare as text, and a booking at 14:00 stays
// at 14:00 whatever the season. Every rule that limits a number of places is checked and written inside
// transaction(), which takes the write lock first: two people never get the last place.

/** A refusal or a trouble, with a message for the person in front of the page. */
final class resa_exception extends \RuntimeException {
}

final class base {
    public const FICHIER = 'reservations.sqlite';
    private const VERSION = 2;
    private const MESSAGE = 'Les réservations sont inaccessibles pour le moment : réessayez dans quelques minutes.';

    private \PDO $pdo;
    private \Closure $horloge;
    private bool $enTransaction = false;

    /**
     * @param string $dir Data folder (DATA_DIR).
     * @param \Closure|null $horloge Current time as a Unix timestamp; the tests move it.
     */
    public function __construct(string $dir, ?\Closure $horloge = null) {
        $this->horloge = $horloge ?? time(...);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            error_log('reservations: data folder ' . $dir . ' cannot be created');
            throw new resa_exception(self::MESSAGE);
        }
        $fichier = $dir . '/' . self::FICHIER;
        try {
            $this->pdo = new \PDO('sqlite:' . $fichier, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
            @chmod($fichier, 0600);
            // secure_delete: what a member asks to erase does not stay readable in the file.
            foreach (['busy_timeout = 5000', 'foreign_keys = ON', 'secure_delete = ON'] as $reglage) {
                $this->pdo->exec('PRAGMA ' . $reglage);
            }
            if ($this->valeur('PRAGMA user_version') < self::VERSION) {
                $this->installer();
            }
            try {
                $this->pdo->exec('PRAGMA journal_mode = WAL');  // kept in the file: does nothing once it is done
            } catch (\PDOException) {
                // This change alone does not wait for the other visitors of a new database: a next page makes it.
            }
        } catch (\PDOException $e) {
            throw self::panne($e);
        }
    }

    public function heure(): int {
        return ($this->horloge)();
    }

    /** Now in Nîmes, as the database writes it. */
    public function maintenant(): string {
        return date('Y-m-d H:i', $this->heure());
    }

    public function aujourdhui(): string {
        return date('Y-m-d', $this->heure());
    }

    /** @return array<int, array<string, mixed>> */
    public function lire(string $sql, array $valeurs = []): array {
        return $this->executer($sql, $valeurs)->fetchAll();
    }

    /** @return array<string, mixed>|null First row. */
    public function ligne(string $sql, array $valeurs = []): ?array {
        return $this->executer($sql, $valeurs)->fetch() ?: null;
    }

    /** First column of the first row, null when there is none. */
    public function valeur(string $sql, array $valeurs = []): mixed {
        $ligne = $this->executer($sql, $valeurs)->fetch(\PDO::FETCH_NUM);
        return $ligne === false ? null : $ligne[0];
    }

    /** @return int Number of rows changed. */
    public function ecrire(string $sql, array $valeurs = []): int {
        return $this->executer($sql, $valeurs)->rowCount();
    }

    /** Adds one row; column names come from the code, never from a request. @return int Its number. */
    public function inserer(string $table, array $ligne): int {
        $colonnes = array_keys($ligne);
        $this->ecrire("INSERT INTO $table (" . implode(', ', $colonnes) . ') VALUES (:' . implode(', :', $colonnes) . ')', $ligne);
        return (int) $this->pdo->lastInsertId();
    }

    /** Runs $faire with the write lock held from the start: all of it is kept, or none. Joins one already open. */
    public function transaction(\Closure $faire): mixed {
        if ($this->enTransaction) {
            return $faire();
        }
        try {
            $this->pdo->exec('BEGIN IMMEDIATE');
        } catch (\PDOException $e) {
            throw self::panne($e);
        }
        $this->enTransaction = true;
        try {
            $resultat = $faire();
            $this->pdo->exec('COMMIT');
            return $resultat;
        } catch (\Throwable $e) {
            try {
                $this->pdo->exec('ROLLBACK');
            } catch (\PDOException) {
                // SQLite has already undone it (disk full).
            }
            throw $e instanceof \PDOException ? self::panne($e) : $e;
        } finally {
            $this->enTransaction = false;
        }
    }

    /** A setting (table reglages), with its default when it was never written. */
    public function reglage(string $cle, string $defaut = ''): string {
        return (string) ($this->valeur('SELECT valeur FROM reglages WHERE cle = ?', [$cle]) ?? $defaut);
    }

    public function regler(string $cle, string $valeur): void {
        $this->ecrire('INSERT INTO reglages (cle, valeur) VALUES (:cle, :valeur)
            ON CONFLICT (cle) DO UPDATE SET valeur = excluded.valeur', ['cle' => $cle, 'valeur' => $valeur]);
    }

    /** Secret of this server, for the keyed hashes (login attempts): made once, never shown. */
    public function secret(): string {
        $this->ecrire('INSERT OR IGNORE INTO reglages (cle, valeur) VALUES (?, ?)', ['secret', bin2hex(random_bytes(32))]);
        return $this->reglage('secret');
    }

    /** One consistent copy of the database, for the nightly backup (the file alone may miss the latest writes). */
    public function copier(string $destination): void {
        $this->executer('VACUUM INTO ?', [$destination]);
    }

    private function executer(string $sql, array $valeurs): \PDOStatement {
        try {
            $requete = $this->pdo->prepare($sql);
            foreach ($valeurs as $cle => $valeur) {
                // Numbers stay numbers: SQLite would otherwise compare COUNT(*) with a text.
                $type = match (true) {
                    is_int($valeur) || is_bool($valeur) => \PDO::PARAM_INT,
                    $valeur === null => \PDO::PARAM_NULL,
                    default => \PDO::PARAM_STR,
                };
                $requete->bindValue(is_int($cle) ? $cle + 1 : ':' . $cle, is_bool($valeur) ? (int) $valeur : $valeur, $type);
            }
            $requete->execute();
            return $requete;
        } catch (\PDOException $e) {
            throw self::panne($e);
        }
    }

    /** A trouble of the database itself (busy for too long, disk full): the log says which, the page stays polite. */
    private static function panne(\PDOException $e): resa_exception {
        error_log('reservations: ' . $e->getMessage());
        return new resa_exception(self::MESSAGE);
    }

    private function installer(): void {
        $this->transaction(function (): void {
            // Another request may have done it while this one waited for the lock.
            $version = $this->valeur('PRAGMA user_version');
            if ($version >= self::VERSION) {
                return;
            }
            if ($version > 0) {
                $this->migrer();
                return;
            }
            $this->pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
            foreach (require __DIR__ . '/depart.php' as $table => $lignes) {
                foreach ($lignes as $ligne) {
                    $this->inserer($table, $ligne);
                }
            }
            $this->pdo->exec('PRAGMA user_version = ' . self::VERSION);
        });
    }

    /**
     * Version 1 had two shapes: its first bookings had no price of their own and could not lose their member. The table is
     * made again as schema.sql has it. The next change of a table needs a step of its own here, after this one.
     */
    private function migrer(): void {
        if (!in_array('tarif_id', array_column($this->lire('PRAGMA table_info(reservations)'), 'name'), true)) {
            preg_match('~^CREATE TABLE reservations \(.*?^\);~ms', (string) file_get_contents(__DIR__ . '/schema.sql'), $table);
            $colonnes = 'id, membre_id, machine_id, debut, fin, annulee, par, presence, reglement, montant, forfait_id, cree';
            $this->pdo->exec("ALTER TABLE reservations RENAME TO reservations_1;
                $table[0]
                INSERT INTO reservations ($colonnes) SELECT $colonnes FROM reservations_1;
                DROP TABLE reservations_1;
                CREATE INDEX reservations_machine ON reservations (machine_id, debut);
                CREATE INDEX reservations_membre ON reservations (membre_id, debut);");
        }
        $this->pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
