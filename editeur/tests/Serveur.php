<?php
// The pages through PHP's built-in server (bin/routeur.php, as npm run editeur serves them), for the tests of the
// editor's session and of the bookings: one server per class, one visitor with their cookies per test.

trait Serveur {
    /** @var resource|null */
    private static $serveur = null;
    private static string $adresse = '';
    /** What the server says, PHP's warnings included. */
    private static string $journal = '';
    /** Cookies of the visitor, name → value. */
    private array $cookies = [];

    /** @param array<string, string> $env The editor's settings (EDITEUR_*), without its address. */
    private static function demarrer(array $env): void {
        self::$journal = dossier_temporaire() . '/journal';
        $prise = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($prise, false), ':'), 1);
        fclose($prise);
        self::$adresse = "http://127.0.0.1:$port";
        self::$serveur = proc_open([PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_reporting=-1', '-S', "127.0.0.1:$port",
            __DIR__ . '/../bin/routeur.php'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', self::$journal, 'w']], $tuyaux, null,
            $env + ['EDITEUR_URL' => "http://localhost:$port/admin/", 'PATH' => (string) getenv('PATH')]);
        for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); $i++) {
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void {
        if (is_resource(self::$serveur)) {
            proc_terminate(self::$serveur);
            proc_close(self::$serveur);
        }
    }

    /** One request with this visitor's cookies; returns [status, headers (lower-case names), body]. */
    private function requete(string $chemin, ?array $post = null, ?string $origine = 'same', ?string $json = null): array {
        $port = parse_url(self::$adresse, PHP_URL_PORT);
        $entetes = ['Cookie: ' . implode('; ', array_map(fn($n, $v) => "$n=$v", array_keys($this->cookies), $this->cookies))];
        if ($origine !== null) {
            $entetes[] = 'Origin: ' . ($origine === 'same' ? "http://localhost:$port" : $origine);
        }
        $corps = $json ?? ($post === null ? null : http_build_query($post));
        if ($corps !== null) {
            $entetes[] = 'Content-Type: ' . ($json === null ? 'application/x-www-form-urlencoded' : 'application/json');
        }
        $reponse = @file_get_contents(self::$adresse . $chemin, false, stream_context_create(['http' => [
            'method' => $corps === null ? 'GET' : 'POST', 'header' => $entetes, 'content' => (string) $corps,
            'ignore_errors' => true, 'follow_location' => 0]]));
        $lignes = http_get_last_response_headers() ?? [];
        $statut = (int) explode(' ', (string) ($lignes[0] ?? ''))[1];
        $entetesReponse = [];
        foreach (array_slice($lignes, 1) as $ligne) {
            [$nom, $valeur] = array_map('trim', explode(':', $ligne, 2)) + [1 => ''];
            $entetesReponse[strtolower($nom)][] = $valeur;
            if (strtolower($nom) === 'set-cookie' && preg_match('~^([^=]+)=([^;]*)~', $valeur, $m)) {
                $this->cookies[$m[1]] = $m[2];
                if ($m[2] === '' || $m[2] === 'deleted') {
                    unset($this->cookies[$m[1]]);
                }
            }
        }
        return [$statut, $entetesReponse, (string) $reponse];
    }

    private static function jetonDuFormulaire(string $page): string {
        preg_match('~name="jeton" value="([0-9a-f]{64})"~', $page, $m);
        return $m[1] ?? '';
    }
}
