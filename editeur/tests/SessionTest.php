<?php
// Login session of the editor: the rules on their own, then the whole way through the pages on PHP's built-in
// server (bin/routeur.php, as npm run editeur serves them): invitation, login, token, origin, removal, logout.
use PHPUnit\Framework\Attributes\CoversClass;

require_once __DIR__ . '/Serveur.php';

#[CoversClass(session::class)]
final class SessionTest extends \PHPUnit\Framework\TestCase {
    use Serveur;

    private const MDP = 'une phrase assez longue';
    private static string $donnees = '';
    private static string $contenu = '';

    public function test_the_cookie_is_secure_everywhere_but_on_this_computer(): void {
        $this->assertSame(['lifetime' => 0, 'path' => '/admin/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict'],
            session::cookie('https://lefablab.fr/admin/'));
        foreach (['http://localhost:8081/admin/', 'http://127.0.0.1:8081/admin/', 'http://[::1]:8081/admin/'] as $local) {
            $this->assertFalse(session::cookie($local)['secure'], $local);
        }
    }

    public function test_a_post_must_come_from_the_editor_itself(): void {
        $editeur = 'https://lefablab.fr/admin/';
        $this->assertTrue(session::origineOk('https://lefablab.fr', null, $editeur));
        $this->assertTrue(session::origineOk(null, 'https://lefablab.fr/admin/comptes.php', $editeur));
        foreach ([['https://evil.example', null], ['http://lefablab.fr', null], ['https://lefablab.fr.evil.example', null],
            ['null', 'https://lefablab.fr/admin/'], [null, null], ['', ''], [null, 'https://www.lefablab.fr/admin/']] as [$origin, $referer]) {
            $this->assertFalse(session::origineOk($origin, $referer, $editeur), json_encode([$origin, $referer]));
        }
    }

    public function test_an_ipv6_subscriber_counts_as_one_address(): void {
        foreach (['192.0.2.1' => '192.0.2.1', '2001:db8:1:2:3:4:5:6' => '2001:db8:1:2::/64', '2001:DB8:1:2::9' => '2001:db8:1:2::/64',
            '2001:db8:1:3::9' => '2001:db8:1:3::/64', '::ffff:192.0.2.1' => '192.0.2.1', '' => '', 'x' => 'x'] as $ip => $attendu) {
            $this->assertSame($attendu, session::reseau((string) $ip));
        }
    }

    public function test_a_session_ends_after_two_idle_hours_or_when_its_account_changes(): void {
        $comptes = new comptes(dossier_temporaire());
        $compte = $comptes->accepter($comptes->inviter('marie', 'Marie', 'admin'), self::MDP, self::MDP);
        $empreinte = hash('sha256', $compte['hash']);
        $session = ['id' => 'marie', 'empreinte' => $empreinte, 'derniere' => 1000];
        $this->assertSame('marie', session::compteDe($session, $comptes, 1000 + 7200)['id']);
        $this->assertNull(session::compteDe($session, $comptes, 1000 + 7201), 'Idle for more than 2 hours');
        $this->assertNull(session::compteDe([], $comptes, 1000), 'Anonymous');
        $this->assertNull(session::compteDe(['id' => 'marie', 'derniere' => 1000], $comptes, 1000), 'Incomplete session');
        $comptes->accepter($comptes->nouveauLien('marie'), 'un tout nouveau mot de passe', 'un tout nouveau mot de passe');
        $this->assertNull(session::compteDe($session, $comptes, 1000), 'Password changed since the login');
    }

    public function test_after_login_only_the_editor_s_own_pages(): void {
        foreach (['pages.php?page=le-lieu', 'reservations/', 'reservations/membre.php?id=12', 'reservations/machine.php?id=laser',
            'reservations/seance.php?id=2027-01-14_laser', 'reservations/?jour=2026-12-30'] as $bon) {
            $this->assertSame($bon, session::retour($bon));
        }
        foreach (['https://evil.example/', '//evil.example', '/admin/../x', 'pages.php?page=x&y=z', "comptes.php\n", null, ['index.php'],
            'reservations/membre.php?id=1&x=2', 'reservations/?jour=x', 'pages.php?id=1', 'reservations/membre.php?id=//x'] as $mauvais) {
            $this->assertSame('./', session::retour($mauvais), json_encode($mauvais));
        }
    }

    // --- Through the pages -------------------------------------------------------------------------------------

    public static function setUpBeforeClass(): void {
        $base = dossier_temporaire();
        self::$donnees = $base . '/donnees';
        self::$contenu = $base . '/contenu';
        mkdir(self::$contenu . '/pages', 0777, true);
        file_put_contents(self::$contenu . '/pages/accueil.json', '{"root":{"props":{}},"content":[],"zones":{}}');
        self::demarrer(['EDITEUR_CONTENU' => self::$contenu, 'EDITEUR_DONNEES' => self::$donnees, 'EDITEUR_SITE' => 'http://localhost:4321',
            'EDITEUR_SITE_DIR' => $base]);
    }

    /** Runs $code after lib/session.php in another process, on this class's data: here DATA_DIR is this computer's own. */
    private static function ailleurs(string $code, string ...$options): string {
        $p = proc_open([PHP_BINARY, ...$options, '-r', 'require $argv[1]; ' . $code, __DIR__ . '/../lib/session.php'],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux, null, ['EDITEUR_DONNEES' => self::$donnees, 'PATH' => (string) getenv('PATH')]);
        $sortie = (string) stream_get_contents($tuyaux[1]);
        proc_close($p);
        clearstatcache();
        return $sortie;
    }

    /** Files of the editor's sessions. */
    private static function sessions(): array {
        clearstatcache();
        return glob(self::$donnees . '/sessions/sess_*') ?: [];
    }

    public function test_only_the_login_and_the_invitation_open_a_session_to_a_stranger(): void {
        $avant = count(self::sessions());
        foreach ([[], ['lefablab_editeur' => 'invente'], ['lefablab_editeur' => '../sessions-membres/sess_x']] as $cookies) {
            foreach (['/admin/' => 303, '/admin/pages.php?page=accueil' => 303, '/admin/comptes.php' => 303, '/admin/reservations/' => 303,
                '/admin/reservations/membres.php' => 303, '/admin/deconnexion.php' => 303] as $page => $attendu) {
                $this->cookies = $cookies;
                [$statut, $entetes] = $this->requete($page);
                $this->assertSame($attendu, $statut, $page);
                $this->assertArrayNotHasKey('set-cookie', $entetes, $page);
            }
            $this->assertSame(401, $this->requete('/admin/api.php', null, 'same', '{"action":"etat"}')[0]);
        }
        $this->assertCount($avant, self::sessions());
        foreach (['connexion.php', 'invitation.php?jeton=x'] as $i => $page) {
            $this->cookies = [];
            [$statut, $entetes] = $this->requete("/admin/$page");
            $this->assertSame(200, $statut, $page);
            $this->assertMatchesRegularExpression('~^lefablab_editeur=[^;]+; path=/admin/; HttpOnly; SameSite=Strict$~i',
                $entetes['set-cookie'][0] ?? '', 'No Secure flag on localhost only');
            $this->assertCount($avant + $i + 1, self::sessions(), $page);
        }
        $this->assertStringContainsString("mot de passe oublié\u{a0}?", $this->requete('/admin/connexion.php')[2], 'French spacing, as in the bookings');
    }

    public function test_the_sessions_left_behind_are_erased(): void {
        $dossier = self::$donnees . '/sessions';
        @mkdir($dossier, 0700, true);
        $connectee = 'id|s:5:"marie";empreinte|s:1:"x";derniere|i:1;jeton|s:1:"x";';
        foreach (['recente' => ['jeton|s:1:"x";', 3500], 'anonyme' => ['jeton|s:1:"x";', 3700], 'ouverte' => [$connectee, 5400],
            'finie' => [$connectee, 7300]] as $nom => [$contenu, $age]) {
            file_put_contents("$dossier/sess_$nom", $contenu);
            touch("$dossier/sess_$nom", time() - $age);
        }
        $this->assertSame('', self::ailleurs('session::nettoyer();'));
        $this->assertSame([true, false, true, false], array_map(static fn(string $nom): bool => is_file("$dossier/sess_$nom"),
            ['recente', 'anonyme', 'ouverte', 'finie']));
    }

    public function test_the_session_files_are_written_the_same_way_whatever_php_ini_says(): void {
        // nettoyer(), here and for the members, looks for « empreinte| » and « membre| » in the files.
        $this->assertSame('php', self::ailleurs("session::ouvrir('essai', 'sessions-essai', 60, session::cookie(EDITEUR_URL));"
            . " echo ini_get('session.serialize_handler');", '-d', 'session.serialize_handler=php_serialize'));
    }

    public function test_the_api_refuses_a_stranger_before_reading_what_he_sends(): void {
        $this->assertSame(401, $this->requete('/admin/api.php', null, 'same', '[' . str_repeat('1,', 5000000) . '1]')[0]);
        $this->assertStringNotContainsString('memory', (string) file_get_contents(self::$journal));
    }

    public function test_a_closed_session_says_what_was_lost_and_leads_back_to_the_same_page(): void {
        foreach (['membre.php?id=12', 'machine.php?id=laser', '?jour=2026-12-30'] as $page) {
            [$statut, $entetes] = $this->requete("/admin/reservations/$page");
            $this->assertSame([303, ['/admin/connexion.php?retour=' . rawurlencode("reservations/$page")]], [$statut, $entetes['location']]);
        }
        $this->assertStringNotContainsString('role="alert"', $this->requete($entetes['location'][0])[2], 'Nothing was sent, nothing is lost');
        [$statut, $entetes] = $this->requete('/admin/reservations/machine.php?id=laser', ['jeton' => 'x', 'note' => 'Buse changée']);
        $this->assertSame([303, ['/admin/connexion.php?retour=reservations%2Fmachine.php%3Fid%3Dlaser&expiree=1']], [$statut, $entetes['location']]);
        [, , $page] = $this->requete($entetes['location'][0]);
        $this->assertStringContainsString('ce que vous veniez d’envoyer n’a pas été enregistré', $page);
        $this->assertMatchesRegularExpression('~<p class="alerte" role="alert" tabindex="-1" autofocus>~', $page);
        $this->assertStringContainsString('action="connexion.php?retour=reservations%2Fmachine.php%3Fid%3Dlaser"', $page, 'Said once');
        [$statut, $entetes] = $this->requete('/admin/comptes.php', ['action' => 'lien']);
        $this->assertSame([303, ['/admin/connexion.php?retour=comptes.php&expiree=1']], [$statut, $entetes['location']]);
        $this->assertSame(['/admin/connexion.php?expiree=1'], $this->requete('/admin/', ['x' => 'y'])[1]['location']);
    }

    public function test_a_login_or_an_invitation_left_open_too_long_shows_its_form_again(): void {
        $comptes = new comptes(self::$donnees);
        $comptes->accepter($comptes->inviter('lea', 'Léa', 'admin'), self::MDP, self::MDP);
        $invitation = $comptes->inviter('luc', 'Luc', 'editeur');
        $mdp = ['mot_de_passe' => self::MDP, 'confirmation' => self::MDP];
        foreach ([['connexion.php?retour=reservations%2F', ['id' => 'lea'] + $mdp, 'name="id" value="lea"', 'reservations/'],
            ["invitation.php?jeton=$invitation", ['invitation' => $invitation] + $mdp, 'name="invitation" value="' . $invitation . '"', './']] as [$page, $f, $garde, $suite]) {
            $this->cookies = [];
            $jeton = self::jetonDuFormulaire($this->requete("/admin/$page")[2]);
            unlink(self::$donnees . '/sessions/sess_' . $this->cookies['lefablab_editeur']);
            foreach ([null, 'https://evil.example'] as $origine) {
                $this->assertSame(403, $this->requete("/admin/$page", ['jeton' => $jeton] + $f, $origine)[0], "$page $origine");
            }
            [$statut, , $corps] = $this->requete("/admin/$page", ['jeton' => $jeton] + $f);
            $this->assertSame(200, $statut, $page);
            $this->assertMatchesRegularExpression('~role="alert" tabindex="-1" autofocus>Cette page est restée ouverte trop longtemps\s: rien n~u', $corps);
            $this->assertStringContainsString($garde, $corps);
            $this->assertStringNotContainsString(self::MDP, $corps, 'Never a password');
            [$statut, $entetes] = $this->requete("/admin/$page", ['jeton' => self::jetonDuFormulaire($corps)] + $f);
            $this->assertSame([303, [$suite]], [$statut, $entetes['location']], $page);
        }
    }

    /** src/data/fiches.test.ts reads configuration.php alone: here, the page as the bureau opens it. */
    public function test_a_space_just_added_is_offered_on_a_machine_s_sheet(): void {
        if (!is_file(__DIR__ . '/../public/interface/decap-cms.js')) {
            $this->markTestSkipped('Forms not copied yet (scripts/vendor-editeur.sh)');
        }
        mkdir(self::$contenu . '/reglages');
        file_put_contents(self::$contenu . '/reglages/espaces.json', '{"espaces":[{"id":"petit-outillage","nom":"Petit outillage"}]}');
        $lien = (new comptes(self::$donnees))->inviter('ida', 'Ida', 'editeur');
        $jeton = self::jetonDuFormulaire($this->requete("/admin/invitation.php?jeton=$lien")[2]);
        $this->requete('/admin/invitation.php', ['jeton' => $jeton, 'invitation' => $lien, 'mot_de_passe' => self::MDP, 'confirmation' => self::MDP]);
        $page = $this->requete('/admin/fiches.php')[2];
        preg_match('~<script type="application/json" id="editeur-fiches">(.*?)</script>~s', $page, $m);
        $machines = array_column(json_decode($m[1] ?? '', true)['collections'] ?? [], null, 'name')['machines']['fields'];
        $this->assertSame(['petit-outillage' => 'Petit outillage', 'autres' => 'Autres machines'],
            array_column(array_column($machines, null, 'name')['espace']['options'], 'label', 'value'));
    }

    /** Files of the members' sessions. */
    private static function sessionsMembres(): array {
        return glob(self::$donnees . '/sessions-membres/sess_*') ?: [];
    }

    public function test_a_visitor_who_only_reads_the_booking_pages_gets_no_session(): void {
        $avant = count(self::sessionsMembres());
        $lues = ['', 'index.php', 'seances.php', 'machine.php?id=laser', 'places.php', 'seance.php?id=inconnue', 'compte.php'];
        foreach ($lues as $page) {
            [$statut, $entetes] = $this->requete("/reserver/$page");
            $this->assertContains($statut, [200, 303, 404], $page);
            $this->assertArrayNotHasKey('set-cookie', $entetes, $page);
        }
        $this->assertCount($avant, self::sessionsMembres());
        // A form sent without a session is never treated, whatever it holds: it leads to the login.
        foreach (['', str_repeat('0', 64)] as $jeton) {
            [$statut, $entetes] = $this->requete('/reserver/machine.php?id=laser', ['jeton' => $jeton]);
            $this->assertSame(303, $statut);
            $this->assertStringStartsWith('/reserver/connexion.php?', $entetes['location'][0]);
        }
        $this->assertCount($avant, self::sessionsMembres());
        foreach (['connexion.php', 'inscription.php', 'oubli.php', 'motdepasse.php?jeton=x'] as $i => $page) {
            $this->cookies = [];
            [$statut, $entetes] = $this->requete("/reserver/$page");
            $this->assertSame(200, $statut, $page);
            $this->assertMatchesRegularExpression('~^lefablab_membre=[^;]+; path=/reserver/; HttpOnly; SameSite=Lax$~i', $entetes['set-cookie'][0] ?? '', $page);
            $this->assertCount($avant + $i + 1, self::sessionsMembres(), $page);
        }
    }

    public function test_a_member_stays_logged_in_on_every_page_and_old_sessions_are_erased(): void {
        require_once __DIR__ . '/../lib/resa/outils.php';
        $base = new base(self::$donnees);
        $base->inserer('membres', ['email' => 'ana@example.org', 'prenom' => 'Ana', 'nom' => 'Test', 'cree' => $base->maintenant(),
            'hash' => password_hash(self::MDP, PASSWORD_BCRYPT, ['cost' => 4])]);
        $adresse = '/reserver/connexion.php?retour=' . rawurlencode('machine.php?id=laser');
        $jeton = self::jetonDuFormulaire($this->requete($adresse)[2]);
        [$statut, $entetes] = $this->requete($adresse, ['jeton' => $jeton, 'email' => 'ana@example.org', 'mot_de_passe' => self::MDP]);
        $this->assertSame([303, ['/reserver/machine.php?id=laser']], [$statut, $entetes['location']]);
        $this->assertMatchesRegularExpression('~^lefablab_appareil=\d+\.[0-9a-f]{64}; expires=[^;]+; Max-Age=\d+; path=/reserver/; HttpOnly; SameSite=Strict$~i',
            (string) current(preg_grep('~^lefablab_appareil=~', $entetes['set-cookie'])), 'This browser is now a known device of the account');
        [, , $page] = $this->requete('/reserver/');
        $this->assertStringContainsString('Se déconnecter', $page);
        $connecte = self::$donnees . '/sessions-membres/sess_' . $this->cookies['lefablab_membre'];
        $membre = $this->cookies;

        // Somebody else, who logs out: the message still shows, on a page that only reads.
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete($adresse)[2]);
        $this->requete($adresse, ['jeton' => $jeton, 'email' => 'ana@example.org', 'mot_de_passe' => self::MDP]);
        $this->assertSame(303, $this->requete('/reserver/deconnexion.php', ['jeton' => self::jetonDuFormulaire($this->requete('/reserver/')[2])])[0]);
        $this->assertStringContainsString('Vous êtes déconnecté.', $this->requete('/reserver/')[2]);
        $sorti = self::$donnees . '/sessions-membres/sess_' . $this->cookies['lefablab_membre'];

        $entretien = function (): void {
            $p = proc_open([PHP_BINARY, __DIR__ . '/../bin/reservations.php', 'entretien'], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux, null,
                ['EDITEUR_DONNEES' => self::$donnees, 'EDITEUR_SITE_DIR' => dirname(self::$donnees), 'PATH' => (string) getenv('PATH')]);
            $this->assertSame('', stream_get_contents($tuyaux[1]));
            $this->assertSame(0, proc_close($p));
            clearstatcache();
        };
        // The team's sessions too, whose folder is another one.
        $equipe = self::$donnees . '/sessions/sess_oubliee';
        @mkdir(dirname($equipe), 0700, true);
        file_put_contents($equipe, 'jeton|s:1:"x";');
        touch($equipe, time() - 3700);
        touch($connecte, time() - 3700);
        touch($sorti, time() - 3500);
        $entretien();
        $this->assertFileDoesNotExist($equipe);
        $this->assertSame([true, true], [is_file($connecte), is_file($sorti)]);
        touch($sorti, time() - 3700);
        $entretien();
        $this->assertSame([true, false], [is_file($connecte), is_file($sorti)], 'Nobody is logged in to the second one');
        $this->cookies = $membre;
        $this->assertStringContainsString('Bonjour Ana', $this->requete('/reserver/compte.php')[2]);
        touch($connecte, time() - 12 * 3600 - 100);
        $entretien();
        $this->assertFileDoesNotExist($connecte);
    }

    public function test_from_the_invitation_link_to_the_logout(): void {
        $comptes = new comptes(self::$donnees);
        $invitation = $comptes->inviter('marie', 'Marie Dupont', 'admin');

        // Not logged in: the pages lead to the login page, the API answers 401.
        [$statut, $entetes] = $this->requete('/admin/');
        $this->assertSame(303, $statut);
        $this->assertSame(['/admin/connexion.php'], $entetes['location']);
        $this->assertSame(['noindex, nofollow'], $entetes['x-robots-tag']);
        $this->assertSame(['no-store'], $entetes['cache-control']);
        $this->assertStringContainsString("script-src 'self';", $entetes['content-security-policy'][0]);
        [$statut, $entetes] = $this->requete('/admin/pages.php?page=accueil');
        $this->assertSame(['/admin/connexion.php?retour=pages.php%3Fpage%3Daccueil'], $entetes['location']);
        $this->assertSame(401, $this->requete('/admin/api.php', null, 'same', '{"action":"etat"}')[0]);
        $cache = __DIR__ . '/../public/.essai-cache';   // the editor itself has none: one for this check only
        file_put_contents($cache, 'x');
        try {
            $this->assertSame(404, $this->requete('/admin/.essai-cache')[0], 'Hidden files are never served');
        } finally {
            unlink($cache);
        }

        // The invitation page, then the password.
        [$statut, $entetes, $page] = $this->requete('/admin/invitation.php?jeton=' . $invitation);
        $this->assertSame(200, $statut);
        $this->assertSame(['strict-origin'], $entetes['referrer-policy'], 'The link is not repeated to the files of the page, nor in the log');
        $this->assertStringContainsString('Marie Dupont', $page);
        // The charte: its logo and its tokens, before the editor's own stylesheet that uses them.
        $this->assertMatchesRegularExpression('~<link rel="icon"[^>]*>\s*<link rel="stylesheet" href="/reserver/charte/tokens\.css\?v=\d+">\s*<link rel="stylesheet" href="/admin/editeur\.css\?v=\d+">~', $page);
        $this->assertMatchesRegularExpression('~<img src="/reserver/charte/logo-fablab\.svg"[^>]* alt="Le FabLab de Nîmes">~', $page);
        $anonyme = $this->cookies['lefablab_editeur'];
        $formulaire = ['jeton' => self::jetonDuFormulaire($page), 'invitation' => $invitation, 'mot_de_passe' => self::MDP,
            'confirmation' => self::MDP];
        $this->assertSame(403, $this->requete('/admin/invitation.php', $formulaire, null)[0], 'No origin');
        $this->assertSame(403, $this->requete('/admin/invitation.php', $formulaire, 'https://evil.example')[0], 'Other origin');
        [$statut, , $page] = $this->requete('/admin/invitation.php', ['jeton' => str_repeat('0', 64)] + $formulaire);
        $this->assertSame(200, $statut, 'Wrong token: the form again');
        $this->assertStringContainsString('restée ouverte trop longtemps', $page);
        $this->assertNotNull($comptes->invite($invitation), 'Nothing was done with it');
        [$statut, , $page] = $this->requete('/admin/invitation.php', ['mot_de_passe' => 'court', 'confirmation' => 'court'] + $formulaire);
        $this->assertSame(200, $statut);
        $this->assertStringContainsString('12 caractères au moins', $page);
        [$statut, $entetes] = $this->requete('/admin/invitation.php', $formulaire);
        $this->assertSame(303, $statut);
        $this->assertSame(['./'], $entetes['location']);
        $this->assertNotSame($anonyme, $this->cookies['lefablab_editeur'], 'New session id at login');
        $this->assertMatchesRegularExpression('~^lefablab_appareil=\d+\.[0-9a-f]{64}; expires=[^;]+; Max-Age=\d+; path=/admin/; HttpOnly; SameSite=Strict$~i',
            (string) current(preg_grep('~^lefablab_appareil=~', $entetes['set-cookie'])), 'This browser is now a known device of the account');

        // Logged in: the home, the pages, the API with the session's token only.
        [$statut, , $page] = $this->requete('/admin/');
        $this->assertSame(200, $statut);
        $this->assertStringContainsString('Bonjour Marie Dupont', $page);
        $this->assertStringContainsString('pages.php?page=accueil', $page);
        $this->assertStringContainsString('comptes.php', $page);
        [$statut, , $page] = $this->requete('/admin/pages.php?page=accueil');
        $this->assertSame(200, $statut);
        preg_match('~<script type="application/json" id="editeur-reglages">(.*?)</script>~', $page, $m);
        $reglages = json_decode($m[1] ?? 'null', true);
        $this->assertSame(['api', 'site', 'page', 'liens'], array_keys($reglages));
        $this->assertSame(['accueil' => './', 'fiches' => 'fiches.php'], $reglages['liens']);
        $this->assertSame(['accueil', 'http://localhost:4321'], [$reglages['page'], $reglages['site']]);
        $this->assertSame(404, $this->requete('/admin/pages.php?page=inconnue')[0]);
        $this->assertSame(404, $this->requete('/admin/pages.php?page=../reglages/site')[0]);
        $api = '/admin/' . $reglages['api'];
        $this->assertSame(403, $this->requete('/admin/api.php?jeton=' . str_repeat('0', 64), null, 'same', '{"action":"etat"}')[0]);
        $this->assertSame(403, $this->requete($api, null, 'https://evil.example', '{"action":"etat"}')[0]);
        $this->assertSame(405, $this->requete($api)[0]);
        [$statut, , $corps] = $this->requete($api, null, 'same', '{"action":"etat","params":{}}');
        $this->assertSame(200, $statut);
        $this->assertSame('inconnu', json_decode($corps, true)['etat']);
        [$statut, , $corps] = $this->requete($api, null, 'same', '{"action":"getEntry","params":{"path":"pages/accueil.json"}}');
        $this->assertSame(200, $statut);
        $this->assertSame(hash_file('sha256', self::$contenu . '/pages/accueil.json'), json_decode($corps, true)['file']['id']);
        $this->assertSame(403, $this->requete($api, null, 'same', '{"action":"getEntry","params":{"path":"../config.php"}}')[0]);

        // The state poll keeps the session open only when the page editor sends it for real edits (actif).
        $session = self::$donnees . '/sessions/sess_' . $this->cookies['lefablab_editeur'];
        file_put_contents($session, preg_replace('~derniere\|i:\d+;~', 'derniere|i:' . (time() - 3600) . ';', (string) file_get_contents($session)));
        $derniere = static fn(): int => preg_match('~derniere\|i:(\d+);~', (string) file_get_contents($session), $m) ? (int) $m[1] : 0;
        $this->assertSame(200, $this->requete($api, null, 'same', '{"action":"etat","params":{}}')[0]);
        $this->assertLessThan(time() - 3000, $derniere(), 'A background poll is not activity');
        $this->assertSame(200, $this->requete($api, null, 'same', '{"action":"etat","params":{"actif":true}}')[0]);
        $this->assertGreaterThan(time() - 60, $derniere(), 'An edit in the page editor is');

        // A second account, an editor: no access to the accounts page.
        $visiteur = $this->cookies;
        $comptes->accepter($comptes->inviter('paul', 'Paul', 'editeur'), self::MDP, self::MDP);
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php')[2]);
        [, , $page] = $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => 'paul', 'mot_de_passe' => 'mauvais']);
        $this->assertStringContainsString(comptes::MESSAGE_ECHEC, $page);
        [$statut, $entetes] = $this->requete('/admin/connexion.php?retour=fiches.php', ['jeton' => $jeton, 'id' => 'paul', 'mot_de_passe' => self::MDP]);
        $this->assertSame([303, ['fiches.php']], [$statut, $entetes['location']]);
        $this->assertSame(403, $this->requete('/admin/comptes.php')[0]);

        // Removing an account closes its session at once.
        $comptes->retirer('paul');
        $this->assertSame(303, $this->requete('/admin/')[0]);

        // Logout: a POST with the token; the session is gone afterwards.
        $this->cookies = $visiteur;
        $jeton = self::jetonDuFormulaire($this->requete('/admin/')[2]);
        $this->assertSame(405, $this->requete('/admin/deconnexion.php')[0]);
        [$statut, $entetes] = $this->requete('/admin/deconnexion.php', ['jeton' => $jeton]);
        $this->assertSame([303, ['connexion.php?sortie=1']], [$statut, $entetes['location']]);
        $this->cookies = $visiteur;
        $this->assertSame(303, $this->requete('/admin/')[0], 'The old session cookie no longer opens the editor');

        // Strangers who fill marie's name with wrong passwords lock her out of new browsers, not of hers.
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php')[2]);
        for ($i = 0; $i < 5; $i++) {
            $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => 'marie', 'mot_de_passe' => 'mauvais']);
        }
        [, , $page] = $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => 'marie', 'mot_de_passe' => self::MDP]);
        $this->assertStringContainsString('réessayez dans un quart', $page);
        $this->cookies = ['lefablab_appareil' => $visiteur['lefablab_appareil']];
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php')[2]);
        $this->assertSame(303, $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => 'marie', 'mot_de_passe' => self::MDP])[0]);
    }
}
