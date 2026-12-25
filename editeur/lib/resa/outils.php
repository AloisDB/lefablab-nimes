<?php
// Words, dates and opening of the bookings: shared by the members' pages (/reserver/), the team's pages
// (/admin/reservations/), the command line and the tests.
require_once __DIR__ . '/base.php';
require_once __DIR__ . '/courriers.php';
require_once __DIR__ . '/membres.php';
require_once __DIR__ . '/planning.php';
require_once __DIR__ . '/reglements.php';
require_once __DIR__ . '/seances.php';
require_once __DIR__ . '/catalogue.php';

const RESA_JOURS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
const RESA_MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre',
    'novembre', 'décembre'];

/** The parts of the booking tool, on one database. */
final class resa {
    public readonly courriers $courriers;
    public readonly membres $membres;
    public readonly planning $planning;
    public readonly reglements $reglements;
    public readonly seances $seances;
    public readonly catalogue $catalogue;

    /** @param array{reserver?: string, donnees?: string, transport?: \Closure|null} $reglages Address of the members'
     *        pages, the site's published data (reservations.json) and the mail transport. */
    public function __construct(public readonly base $base, array $reglages = []) {
        $adresse = $reglages['reserver'] ?? 'http://localhost/reserver/';
        $this->courriers = new courriers($base, $reglages['transport'] ?? null);
        $this->membres = new membres($base, $this->courriers, $adresse);
        $this->reglements = new reglements($base);
        $this->planning = new planning($base, $this->courriers, $this->reglements, $adresse);
        $this->seances = new seances($base, $this->courriers, $this->membres, $adresse, $reglages['donnees'] ?? '');
        $this->catalogue = new catalogue($base, $this->planning);
    }

    /** The server's one, with the settings of config.php; the e-mails a page writes leave once its answer has been sent. */
    public static function ouvrir(): self {
        $resa = new self(new base(DATA_DIR), ['reserver' => RESERVER_URL, 'donnees' => DONNEES_SITE,
            'transport' => courriers::transport(EDITEUR_URL)]);
        $resa->seances->synchroniser();
        $resa->courriers->differer();
        if (PHP_SAPI !== 'cli') {
            register_shutdown_function(static function () use ($resa): void {
                if (function_exists('fastcgi_finish_request')) {
                    session_write_close();
                    fastcgi_finish_request();
                }
                $resa->courriers->envoyerEcrits();
            });
        }
        return $resa;
    }

    /**
     * Erases a member: what they had booked goes back to the others first, what they paid stays counted without them. The
     * member alone cannot leave a debt behind, nor go while they use a machine.
     */
    public function supprimerMembre(int $id, bool $equipe = false): void {
        $this->base->transaction(function () use ($id, $equipe): void {
            if (!$equipe && $this->reglements->resteARegler($id)) {
                throw new resa_exception('Une réservation commencée ou passée reste à régler : voyez l’équipe avant de supprimer votre compte.');
            }
            foreach ($this->planning->deMembre($id) as $r) {
                if ($r['debut'] > $this->base->maintenant()) {
                    $this->planning->annuler($r['id'], $id);
                }
            }
            foreach ($this->seances->deMembre($id) as $s) {
                $this->seances->desinscrire($id, $s['id'], true);
            }
            $this->reglements->garderConsommees($id);
            $this->membres->supprimer($id);
        });
    }

    /** Daily clean-up: the people gone for three years are erased the same way as the others. */
    public function purger(): void {
        $this->membres->purger(fn(int $id) => $this->supprimerMembre($id, true));
    }
}

/**
 * What tells a sheet from the one that was read when its form was shown (planning::machine(), membres::trouver()). Sent
 * back with the form, it shows that somebody changed the sheet in between. A member who logs in
 * or chooses their password changes nothing of it.
 */
function resa_empreinte(array $ligne): string {
    unset($ligne['vu'], $ligne['hash']);
    return hash('sha256', serialize($ligne));
}

/** « mardi 5 janvier », with the year when it is not this one or when asked. */
function resa_jour(string $quand, bool $annee = false): string {
    $t = (int) strtotime(substr($quand, 0, 10));
    $j = (int) date('j', $t);
    return RESA_JOURS[(int) date('N', $t)] . ' ' . ($j === 1 ? '1er' : $j) . ' ' . RESA_MOIS[(int) date('n', $t)]
        . ($annee || date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
}

/** « aujourd’hui », « demain », else « mardi 5 janvier ». */
function resa_bientot(string $quand, string $aujourdhui): string {
    $jour = substr($quand, 0, 10);
    return match ($jour) {
        $aujourdhui => 'aujourd’hui',
        date('Y-m-d', (int) strtotime("$aujourdhui +1 day")) => 'demain',
        default => resa_jour($jour),
    };
}

/** Whether this day is a public holiday in France. */
function resa_ferie(string $jour): bool {
    $a = (int) substr($jour, 0, 4);
    // Easter Sunday, Gregorian calendar (Butcher's method): PHP's own easter_date() needs an extension.
    $g = $a % 19;
    $s = intdiv($a, 100);
    $h = (19 * $g + $s - intdiv($s, 4) - intdiv($s - intdiv($s + 8, 25) + 1, 3) + 15) % 30;
    $l = (32 + 2 * ($s % 4) + 2 * intdiv($a % 100, 4) - $h - $a % 100 % 4) % 7;
    $m = $h + $l - 7 * intdiv($g + 11 * $h + 22 * $l, 451) + 114;
    $paques = sprintf('%04d-%02d-%02d', $a, intdiv($m, 31), $m % 31 + 1);
    $mobiles = array_map(static fn(int $n): string => date('m-d', (int) strtotime("$paques +$n days")), [1, 39, 50]);
    return in_array(substr($jour, 5), ['01-01', '05-01', '05-08', '07-14', '08-15', '11-01', '11-11', '12-25', ...$mobiles], true);
}

/** « 05/01/2027 », '' when there is none. */
function resa_date(?string $quand): string {
    return $quand ? date('d/m/Y', (int) strtotime(substr($quand, 0, 10))) : '';
}

/** « 14 h », « 14 h 30 », from a time or from the end of a day and time; spaces that never break. */
function resa_heure(string $quand): string {
    [$h, $m] = explode(':', substr($quand, -5));
    return (int) $h . "\u{a0}h" . ($m === '00' ? '' : "\u{a0}" . $m);
}

/** « 30 min », « 2 h », « 1 h 30 ». */
function resa_duree(int $minutes): string {
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return $h === 0 ? "$m\u{a0}min" : "$h\u{a0}h" . ($m ? "\u{a0}" . sprintf('%02d', $m) : '');
}

/** « 12,50 € », « 25 € ». */
function resa_euros(int $centimes): string {
    return number_format($centimes / 100, $centimes % 100 ? 2 : 0, ',', "\u{202f}") . "\u{a0}€";
}

/** « mardi 5 janvier, de 14 h à 16 h »; with both days when it ends on another one. */
function resa_creneau(string $debut, string $fin): string {
    return substr($debut, 0, 10) === substr($fin, 0, 10)
        ? resa_jour($debut) . ', de ' . resa_heure($debut) . ' à ' . resa_heure($fin)
        : 'du ' . resa_jour($debut) . ' à ' . resa_heure($debut) . ' au ' . resa_jour($fin) . ' à ' . resa_heure($fin);
}

/** A day written AAAA-MM-JJ that exists. */
function resa_jour_valide(mixed $jour): bool {
    return is_string($jour) && preg_match('~^(\d{4})-(\d\d)-(\d\d)\z~', $jour, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** A time written HH:MM that exists. */
function resa_heure_valide(mixed $heure): bool {
    return is_string($heure) && preg_match('~^([01]\d|2[0-3]):[0-5]\d\z~', $heure) === 1;
}

/** $minutes later (or earlier), on the wall clock: counted in UTC, where no hour is missing nor comes twice. */
function resa_plus(string $quand, int $minutes): string {
    return gmdate('Y-m-d H:i', (int) strtotime($quand . ' UTC') + 60 * $minutes);
}

function resa_minutes(string $debut, string $fin): int {
    return intdiv((int) strtotime($fin . ' UTC') - (int) strtotime($debut . ' UTC'), 60);
}

/** One line of text as typed: trimmed, single spaces, no control character. */
function resa_ligne(string $texte, int $max): string {
    return mb_substr(trim((string) preg_replace('~[\s\x00-\x1F\x7F]+~u', ' ', $texte)), 0, $max);
}
