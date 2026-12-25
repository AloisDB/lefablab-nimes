<?php
// E-mails of the bookings. ecrire() puts one in the queue, in the same transaction as the change it tells about:
// a booking and its confirmation are kept together or not at all. A page sends what it has just written once its answer
// has left (envoyerEcrits(), outils.php); the scheduled task sends the rest (envoyer(), bin/reservations.php). A mail
// server that is down only delays them: each one is tried again until it leaves, or is erased after seven days
// (membres::purger()).
require_once __DIR__ . '/base.php';

final class courriers {
    private const EXPEDITEUR = 'maker@lefablab.fr';  // the mailbox of the server's own mail account, as in contact.php
    /** Before another try: ten minutes, then ten more each time, up to an hour. */
    private const ATTENTE_SECONDES = 600;
    private const ATTENTE_MAX_SECONDES = 3600;
    private const MAX_PAGE = 3;

    /** Numbers of the e-mails written by this request. @var int[] */
    private array $ecrits = [];

    /**
     * @param \Closure|null $transport (recipient, subject, body) → bool. Null: nothing leaves this computer, the
     *                                 queue is read at /admin/reservations/ (transport()).
     */
    public function __construct(private base $base, private ?\Closure $transport = null) {
    }

    public function ecrire(string $destinataire, string $sujet, string $corps): void {
        $this->ecrits[] = $this->base->inserer('courriers', ['destinataire' => $destinataire, 'sujet' => $sujet,
            'corps' => $corps, 'cree' => $this->base->maintenant()]);
    }

    /** What was written so far is left to the scheduled task: the visitor whose page copied the agenda did not ask for it. */
    public function differer(): void {
        $this->ecrits = [];
    }

    /** The whole queue, for the scheduled task. @return int Number of e-mails sent. */
    public function envoyer(int $max = 200): int {
        return $this->vider('', $max);
    }

    /** Only what this request wrote, and a few at most, for the pages. @return int Number of e-mails sent. */
    public function envoyerEcrits(): int {
        return $this->ecrits === [] ? 0 : $this->vider('AND id IN (' . implode(', ', $this->ecrits) . ')', self::MAX_PAGE);
    }

    private function vider(string $lesquels, int $max): int {
        if ($this->transport === null) {
            return 0;
        }
        // One process at a time: a mail server that does not answer must not hold every process of the site.
        $verrou = fopen($this->base->ligne('PRAGMA database_list')['file'] . '-envoi', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) {
            return 0;
        }
        $envoyes = 0;
        $maintenant = $this->base->heure();
        foreach ($this->base->lire("SELECT * FROM courriers WHERE prochain <= ? $lesquels ORDER BY id LIMIT ?", [$maintenant, $max]) as $c) {
            // Counted first: a try cut short waits like the others. The member may also have been erased meanwhile.
            if ($this->base->ecrire('UPDATE courriers SET essais = essais + 1, prochain = ? WHERE id = ?',
                [$maintenant + min(self::ATTENTE_MAX_SECONDES, self::ATTENTE_SECONDES * ($c['essais'] + 1)), $c['id']]) !== 1) {
                continue;
            }
            if (($this->transport)($c['destinataire'], $c['sujet'], $c['corps'])) {
                $this->base->ecrire('DELETE FROM courriers WHERE id = ?', [$c['id']]);
                $envoyes++;
            } else {
                error_log('reservations: e-mail ' . $c['id'] . ' refused by the mail transport');
            }
        }
        fclose($verrou);
        return $envoyes;
    }

    /** Waiting e-mails, latest first. */
    public function attente(): array {
        return $this->base->lire('SELECT * FROM courriers ORDER BY id DESC LIMIT 100');
    }

    /** The server's mail transport, or null when this runs on somebody's own computer: no test ever writes to a member. */
    public static function transport(string $url): ?\Closure {
        return self::local($url) ? null : self::mail(...);
    }

    public static function local(string $url): bool {
        return in_array(strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]')), ['localhost', '127.0.0.1', '::1'], true);
    }

    private static function mail(string $destinataire, string $sujet, string $corps): bool {
        $entetes = [
            'From' => '=?UTF-8?B?' . base64_encode('Le FabLab de Nîmes') . '?= <' . self::EXPEDITEUR . '>',
            'Date' => date(DATE_RFC2822),
            'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@lefablab.fr>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'quoted-printable',
            'Auto-Submitted' => 'auto-generated',  // no out-of-office answer comes back
        ];
        $sujet = (string) preg_replace('~\s+~u', ' ', $sujet);
        return mail($destinataire, mb_encode_mimeheader($sujet, 'UTF-8', 'B', "\r\n", strlen('Subject: ')),
            quoted_printable_encode(str_replace("\n", "\r\n", $corps)), $entetes);
    }
}
