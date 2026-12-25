<?php
// The bookings through their pages, on PHP's built-in server: every page answers without a PHP warning, what protects
// them (headers, token, origin, rights of each account), and the whole way from the sign-up to a cancelled booking.
require_once __DIR__ . '/ResaOutils.php';
require_once __DIR__ . '/Serveur.php';
require_once __DIR__ . '/../lib/resa/vue_membre.php';

final class ReserverPagesTest extends \PHPUnit\Framework\TestCase {
    use Serveur;

    private const MDP = 'une phrase assez longue';
    private static string $donnees = '';
    private static resa $resa;
    /** A day the laser can be booked in the afternoon. */
    private static string $jour = '';

    public static function setUpBeforeClass(): void {
        $base = dossier_temporaire();
        self::$donnees = $base . '/donnees';
        mkdir($base . '/site');
        $date = date('Y-m-d', (int) strtotime('+20 days'));
        file_put_contents($base . '/site/reservations.json', json_encode(['seances' => [
            ['id' => 'laser', 'titre' => 'Initiation <laser>', 'date' => $date, 'debut' => '18:30', 'fin' => '20:30', 'type' => 'initiation', 'code' => '#LAS2027',
                'places' => 1, 'complet' => false, 'membres' => true, 'statut' => 'confirme']], 'fermetures' => []]));
        self::demarrer(['EDITEUR_CONTENU' => $base . '/contenu', 'EDITEUR_DONNEES' => self::$donnees, 'EDITEUR_SITE_DIR' => $base . '/site']);
        self::$resa = new resa(new base(self::$donnees), ['donnees' => $base . '/site/reservations.json']);
        self::$resa->seances->synchroniser();
        self::$jour = array_keys(array_filter(self::$resa->planning->jours(self::$resa->planning->machine('laser'))))[2];
        $comptes = new comptes(self::$donnees);
        foreach (['accueil', 'editeur', 'equipe'] as $role) {
            $comptes->accepter($comptes->inviter($role, ucfirst($role), $role), self::MDP, self::MDP);
        }
    }

    protected function assertPostConditions(): void {
        $this->assertDoesNotMatchRegularExpression('~PHP (Warning|Notice|Deprecated|Fatal|Parse)[^\n]*~', (string) file_get_contents(self::$journal));
    }

    /** A member who can log in, up to date and trained unless told otherwise. */
    private function membre(string $prenom, array $formations = ['decoupe-laser'], array $plus = []): int {
        $id = self::$resa->base->inserer('membres', $plus + ['email' => strtolower($prenom) . '@example.org', 'prenom' => $prenom, 'nom' => 'Test',
            'hash' => password_hash(self::MDP, PASSWORD_BCRYPT, ['cost' => 4]), 'cree' => self::$resa->base->maintenant(), 'adhesion_fin' => date('Y-m-d', (int) strtotime('+1 year'))]);
        self::$resa->membres->habiliter($id, $formations, 'Équipe');
        return $id;
    }

    private function connecterMembre(string $email, string $retour = ''): array {
        $this->cookies = [];
        $adresse = '/reserver/connexion.php' . ($retour === '' ? '' : '?retour=' . rawurlencode($retour));
        return $this->requete($adresse, ['jeton' => self::jetonDuFormulaire($this->requete($adresse)[2]), 'email' => $email, 'mot_de_passe' => self::MDP]);
    }

    private function connecterEquipe(string $compte): void {
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php')[2]);
        $this->assertSame(303, $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => $compte, 'mot_de_passe' => self::MDP])[0]);
    }

    /** What a page of the members says, spaces made plain, without its tags. */
    private function lire(string $page): string {
        [$statut, , $html] = $this->requete("/reserver/$page");
        $this->assertSame(200, $statut, $page);
        return self::texte($html);
    }

    private static function texte(string $html): string {
        return trim((string) preg_replace('~\s+~u', ' ', html_entity_decode((string) preg_replace('~<[^>]+>~', ' ', $html), ENT_QUOTES)));
    }

    /** Sends a form of the members' pages with the session's token, and returns the message of the page it leads to. */
    private function envoyer(string $page, array $champs): string {
        $jeton = self::jetonDuFormulaire($this->requete('/reserver/compte.php')[2]);
        [$statut, $entetes] = $this->requete("/reserver/$page", ['jeton' => $jeton] + $champs);
        $this->assertSame(303, $statut);
        preg_match('~<p class="note note--(?:ok|alerte)" role="(?:status|alert)">([^<]*)</p>~', $this->requete($entetes['location'][0])[2], $m);
        return str_replace("\u{a0}", ' ', html_entity_decode($m[1] ?? ''));
    }

    public function test_chaque_page_repond_et_porte_ses_protections(): void {
        $this->membre('Visite');
        $jour = self::$jour;
        $params = ['machine' => ["?id=laser&jour=$jour&debut=14:00", '?id=laser', '?id=atelier-metal&jour=2000-01-01&debut=99:99', '?id=snapmaker'], 'seance' => ['?id=laser'], 'motdepasse' => ['', '?jeton=x']];
        foreach ([false, true] as $connecte) {
            foreach (array_map(static fn(string $f): string => basename($f, '.php'), glob(__DIR__ . '/../membres/*.php')) as $page) {
                foreach ($params[$page] ?? [''] as $question) {
                    $this->cookies = [];
                    if ($connecte) {
                        $this->connecterMembre('visite@example.org');
                    }
                    [$statut, $entetes, $html] = $this->requete("/reserver/$page.php$question");
                    $ou = "$page$question" . ($connecte ? ', connecté' : '');
                    $this->assertContains($statut, [200, 303], $ou);
                    $this->assertSame(['nosniff'], $entetes['x-content-type-options'], $ou);
                    if (!$connecte) {
                        // A session is a file on the server: only the pages with a form for a visitor open one.
                        $this->assertSame(in_array($page, ['connexion', 'inscription', 'motdepasse', 'oubli'], true), isset($entetes['set-cookie']), $ou);
                    }
                    if ($page === 'places') {
                        continue;
                    }
                    $this->assertSame([['noindex, nofollow'], ['no-store'], ['strict-origin']],
                        [$entetes['x-robots-tag'], $entetes['cache-control'], $entetes['referrer-policy']], $ou);
                    $this->assertSame(["default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'"],
                        $entetes['content-security-policy'], $ou);
                    $this->assertDoesNotMatchRegularExpression('~<script|<style|<[^>]*\s(?:style|on\w+)=|Initiation <laser>~i', $html, $ou);
                    $this->assertSame($statut === 200, str_contains($html, '</html>'), $ou);
                }
            }
        }
        foreach (['machine.php', 'machine.php?id=inconnue', 'machine.php?id[]=laser', 'seance.php?id=inconnue', "seance.php?id=%27%20OR%201=1"] as $page) {
            $this->assertSame(404, $this->requete("/reserver/$page")[0], $page);
        }
    }

    public function test_cookie_des_membres_a_part_de_celui_de_l_equipe(): void {
        $entetes = $this->requete('/reserver/connexion.php')[1];
        $this->assertMatchesRegularExpression('~^lefablab_membre=[^;]+; path=/reserver/; HttpOnly; SameSite=Lax$~i', $entetes['set-cookie'][0], 'Secure everywhere but on localhost');
        $this->assertTrue(session::cookie('https://lefablab.fr/reserver/')['secure']);
        $this->membre('Double');
        $this->assertSame(['/reserver/compte.php'], $this->connecterMembre('double@example.org')[1]['location']);
        // A member's session opens none of the team's pages, even under the name of the team's cookie.
        $this->cookies['lefablab_editeur'] = $this->cookies['lefablab_membre'];
        foreach (['/admin/', '/admin/fiches.php', '/admin/comptes.php', ...$this->pagesEquipe()] as $page) {
            [$statut, $entetes] = $this->requete($page);
            $this->assertSame(303, $statut, $page);
            $this->assertStringStartsWith('/admin/connexion.php', $entetes['location'][0], $page);
            $this->assertSame(303, $this->requete($page, ['jeton' => 'x', 'action' => 'supprimer'])[0], $page);
        }
        $this->assertSame(401, $this->requete('/admin/api.php', null, 'same', '{"action":"etat"}')[0]);
    }

    public function test_un_cookie_invente_n_ouvre_aucune_session(): void {
        $sessions = static fn(): int => count(glob(self::$donnees . '/sessions-membres/sess_*') ?: []);
        $avant = $sessions();
        foreach (['a1b2c3', '../../comptes', str_repeat('a', 300)] as $invente) {
            $this->cookies = ['lefablab_membre' => rawurlencode($invente)];
            $this->assertSame(200, $this->requete('/reserver/')[0]);
        }
        $this->assertSame($avant, $sessions());
    }

    /** @return string[] The team's booking pages. */
    private function pagesEquipe(): array {
        $pages = array_map(static fn(string $f): string => '/admin/reservations/' . basename($f), glob(__DIR__ . '/../public/reservations/*.php'));
        $this->assertNotSame([], $pages);
        return $pages;
    }

    public function test_droits_de_chaque_compte_de_l_equipe(): void {
        $this->connecterEquipe('accueil');
        $this->assertSame(403, $this->requete('/admin/fiches.php')[0]);
        $this->assertSame(403, $this->requete('/admin/pages.php?page=accueil')[0]);
        $this->assertSame(403, $this->requete('/admin/comptes.php')[0]);
        // With the account's own token: refused for what the account is, not for a missing token.
        $jeton = self::jetonDuFormulaire($this->requete('/admin/reservations/')[2]);
        $this->assertNotSame('', $jeton);
        foreach (['etat', 'getEntry', 'persistEntry'] as $action) {
            [$statut, , $corps] = $this->requete("/admin/api.php?jeton=$jeton", null, 'same', json_encode(['action' => $action, 'params' => []]));
            $this->assertSame(403, $statut, $action);
            $this->assertStringContainsString('ne modifie pas le site', (string) json_decode($corps, true)['error'], $action);
        }
        $this->requete('/admin/');
        $fiches = ['membre' => $this->membre('<b>Fiche</b>', ['decoupe-laser'], ['email' => 'fiche@example.org']), 'machine' => 'laser', 'seance' => 'laser'];
        foreach ($this->pagesEquipe() as $page) {
            // With and without the record the page is about, when it is about one.
            $fiche = $fiches[basename($page, '.php')] ?? null;
            foreach ($fiche === null ? [''] : ["?id=$fiche", '', '?id=inconnu'] as $question) {
                [$statut, , $html] = $this->requete($page . $question);
                $this->assertContains($statut, $question === '' || $question === '?id=inconnu' ? [200, 303, 404] : [200], $page . $question);
                $this->assertDoesNotMatchRegularExpression('~<script|<b>Fiche|<[^>]*\s(?:style|on\w+)=~i', $html, $page . $question);
            }
            if (str_contains((string) file_get_contents(__DIR__ . '/../public/' . substr($page, 7)), 'equipe_envoi')) {
                $this->assertSame(403, $this->requete($page . ($fiche === null ? '' : "?id=$fiche"), ['action' => 'x'])[0], "$page: POST without token");
            }
        }
        $this->assertSame(200, $this->requete('/admin/reservations/')[0]);
        $this->connecterEquipe('editeur');
        foreach (['/admin/reservations/', ...$this->pagesEquipe()] as $page) {
            $this->assertSame(403, $this->requete($page)[0], $page);
        }
        $this->assertSame(200, $this->requete('/admin/fiches.php')[0]);
        $this->connecterEquipe('equipe');
        $this->assertSame([200, 200, 403], [$this->requete('/admin/reservations/')[0], $this->requete('/admin/fiches.php')[0], $this->requete('/admin/comptes.php')[0]]);
        $this->assertSame(303, $this->requete('/reserver/compte.php')[0], 'And no account of the team is a member');
    }

    public function test_un_envoi_vient_de_ces_pages_ou_ne_fait_rien(): void {
        $id = $this->membre('Prudent');
        $this->connecterMembre('prudent@example.org');
        $jeton = self::jetonDuFormulaire($this->requete('/reserver/compte.php')[2]);
        $jour = self::$jour;
        $champs = ['jeton' => $jeton, 'debut' => "$jour 10:00", 'fin' => "$jour 11:00"];
        foreach (['https://evil.example', 'null', null] as $i => $origine) {
            $this->assertSame(403, $this->requete('/reserver/machine.php?id=laser', $champs, $origine)[0], "Cas $i");
        }
        // The page left open since an earlier login: it shows again with the time chosen, and a form that works.
        foreach (['', str_repeat('0', 64), [$jeton]] as $i => $vieux) {
            [$statut, , $page] = $this->requete("/reserver/machine.php?id=laser&jour=$jour&debut=10:00", ['jeton' => $vieux] + $champs);
            $this->assertSame(200, $statut, "Cas $i");
            $this->assertStringContainsString('rien n’a été envoyé', $page);
            $this->assertStringContainsString("value=\"$jour 11:00\"", $page);
            $this->assertSame($jeton, self::jetonDuFormulaire($page));
        }
        $this->assertSame([], self::$resa->planning->deMembre($id));
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0], 'Still logged in');
        // Logging out with a link does nothing either.
        $this->requete('/reserver/deconnexion.php');
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0]);
        $this->assertSame(303, $this->requete('/reserver/machine.php?id=laser', $champs)[0]);
        $this->assertCount(1, self::$resa->planning->deMembre($id));
    }

    public function test_du_compte_cree_a_la_reservation_annulee(): void {
        $jour = self::$jour;
        $page = $this->requete('/reserver/inscription.php')[2];
        $fiche = ['jeton' => self::jetonDuFormulaire($page), 'prenom' => 'Ana', 'nom' => 'Test', 'email' => 'Ana@example.org', 'telephone' => ''];
        $this->assertStringContainsString('ni adresse, ni lien', $this->requete('/reserver/inscription.php', ['prenom' => 'https://evil.example'] + $fiche)[2]);
        [$statut, , $page] = $this->requete('/reserver/inscription.php', $fiche);
        $this->assertSame(200, $statut);
        $this->assertStringContainsString('Regardez vos e-mails', $page);
        $corps = (string) self::$resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['ana@example.org']);
        $this->assertSame(1, preg_match('~http://localhost:\d+(/reserver/motdepasse\.php\?jeton=[0-9a-f]{64})~', $corps, $m));

        [, , $page] = $this->requete($m[1]);
        $this->assertStringContainsString('Bonjour Ana', $page);
        $anonyme = $this->cookies['lefablab_membre'];
        $mdp = ['jeton' => self::jetonDuFormulaire($page), 'mot_de_passe' => self::MDP, 'confirmation' => self::MDP];
        $this->assertStringContainsString('12 caractères au moins', $this->requete($m[1], ['mot_de_passe' => 'court', 'confirmation' => 'court'] + $mdp)[2]);
        $this->assertSame(303, $this->requete($m[1], $mdp)[0]);
        $this->assertNotSame($anonyme, $this->cookies['lefablab_membre'], 'New session id at login');
        $this->assertStringContainsString('n’est plus valable', $this->requete($m[1])[2]);
        $vieille = $this->cookies;

        // Out, then in again with the password, back to the time chosen before logging in.
        $jeton = self::jetonDuFormulaire($this->requete('/reserver/compte.php')[2]);
        $this->assertSame(['/reserver/'], array_map(static fn(string $l): string => str_replace('./', '', $l), $this->requete('/reserver/deconnexion.php', ['jeton' => $jeton])[1]['location']));
        $this->cookies = $vieille;
        $this->assertSame(['/reserver/connexion.php?retour=compte.php'], $this->requete('/reserver/compte.php')[1]['location']);
        $ici = "machine.php?id=laser&jour=$jour&debut=14:00";
        $this->assertStringContainsString('connexion.php?retour=' . rawurlencode($ici), $this->requete("/reserver/$ici")[2]);
        $this->assertSame(["/reserver/$ici"], $this->connecterMembre('ana@example.org', $ici)[1]['location']);
        $id = self::$resa->membres->parEmail('ana@example.org')['id'];

        $this->assertStringContainsString('Formation à suivre', $this->requete("/reserver/$ici")[2]);
        $reservation = ['debut' => "$jour 14:00", 'fin' => "$jour 15:30"];
        $this->assertStringContainsString('Formation à suivre', $this->envoyer('machine.php?id=laser', $reservation));
        self::$resa->membres->habiliter($id, ['decoupe-laser'], 'Équipe');
        $this->assertStringContainsString('adhésion n’est pas à jour', $this->envoyer('machine.php?id=laser', $reservation));
        self::$resa->base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', [date('Y-m-d', (int) strtotime('+1 year')), $id]);
        [, , $page] = $this->requete("/reserver/$ici");
        $this->assertStringContainsString("value=\"$jour 15:30\"", $page);
        $this->assertStringContainsString("37,50\u{a0}€", $page);
        $this->assertStringContainsString('C’est réservé : Découpe laser 160 W', $this->envoyer('machine.php?id=laser', $reservation));
        $r = self::$resa->planning->deMembre($id)[0];
        $this->assertSame(["$jour 14:00", "$jour 15:30"], [$r['debut'], $r['fin']]);

        // Somebody else: the time is taken, and Ana's booking is not theirs to cancel.
        $this->membre('Bob');
        $this->connecterMembre('bob@example.org');
        $this->assertStringContainsString('déjà réservée', $this->envoyer('machine.php?id=laser', $reservation));
        $this->assertStringContainsString('vous recevez un e-mail', $this->envoyer('machine.php?id=laser', ['action' => 'prevenir', 'debut' => "$jour 14:00"]));
        $this->assertSame('Réservation introuvable.', $this->envoyer('compte.php', ['action' => 'annuler', 'reservation' => $r['id']]));
        $this->assertNull(self::$resa->planning->une($r['id'])['annulee']);
        $this->assertStringNotContainsString('Ana', $this->requete("/reserver/machine.php?id=laser&jour=$jour")[2], 'The page never says who booked');

        $this->connecterMembre('ana@example.org');
        $this->assertStringContainsString('Réservation annulée', $this->envoyer('compte.php', ['action' => 'annuler', 'reservation' => $r['id']]));
        $this->assertNotNull(self::$resa->planning->une($r['id'])['annulee']);
        $this->assertStringContainsString('Créneau libéré', (string) self::$resa->base->valeur('SELECT group_concat(sujet) FROM courriers WHERE destinataire = ?', ['bob@example.org']));
    }

    public function test_une_seance_complete_puis_sa_liste_d_attente(): void {
        $id = $this->membre('Cyr');
        $this->membre('Dan');
        $this->connecterMembre('cyr@example.org');
        $this->assertStringContainsString('Vous êtes inscrit', $this->envoyer('seance.php?id=laser', ['action' => 'inscrire']));
        $this->connecterMembre('dan@example.org');
        [, , $page] = $this->requete('/reserver/seance.php?id=laser');
        $this->assertStringContainsString('Complet', $page);
        $this->assertStringNotContainsString('value="inscrire"', $page);
        $this->assertStringContainsString('est complète', $this->envoyer('seance.php?id=laser', ['action' => 'inscrire']));
        $this->assertStringContainsString('liste d’attente', $this->envoyer('seance.php?id=laser', ['action' => 'attendre']));
        [, $entetes, $json] = $this->requete('/reserver/places.php');
        $this->assertSame('{"places":{"laser":{"restantes":0,"complet":true}}}', $json);
        $this->assertArrayNotHasKey('set-cookie', $entetes);
        $this->connecterMembre('cyr@example.org');
        $this->assertStringContainsString('place est rendue', $this->envoyer('seance.php?id=laser', ['action' => 'annuler']));
        $this->assertNull(self::$resa->seances->inscription('laser', $id));
        $this->connecterMembre('dan@example.org');
        $this->assertStringContainsString('Vous êtes inscrit', $this->requete('/reserver/seance.php?id=laser')[2]);
    }

    public function test_ses_donnees_puis_son_compte_efface(): void {
        $id = $this->membre('Eli');
        $this->connecterMembre('eli@example.org');
        $this->assertSame('Vos coordonnées sont à jour.', $this->envoyer('compte.php', ['action' => 'modifier', 'prenom' => 'Éli', 'nom' => "L'Autre", 'telephone' => '06 00 00 00 00']));
        $page = $this->requete('/reserver/compte.php')[2];
        // Refused, or sent from a page left open too long: nothing changes, and what was typed is still there.
        foreach ([[self::jetonDuFormulaire($page), 'Numéro de téléphone refusé'], ['x', 'rien n’a été envoyé']] as [$jeton, $dit]) {
            [$statut, , $refus] = $this->requete('/reserver/compte.php', ['jeton' => $jeton, 'action' => 'modifier', 'prenom' => 'Élise', 'nom' => 'Autre', 'telephone' => '0466 (bureau)']);
            $this->assertSame(200, $statut);
            foreach ([$dit, 'value="Élise"', 'value="Autre"', 'value="0466 (bureau)"', 'Bonjour Éli<'] as $attendu) {
                $this->assertStringContainsString($attendu, $refus);
            }
            $this->assertSame('Éli', self::$resa->membres->trouver($id)['prenom']);
        }
        $page = $this->requete('/reserver/compte.php')[2];
        // A program that changes the sheet without end would have each save by the team refused.
        for ($i = 0; $i < 30; $i++) {
            try {
                self::$resa->membres->freiner($id);
            } catch (resa_exception) {
                break;
            }
        }
        $this->assertStringContainsString('Trop de changements en peu de temps', $this->requete('/reserver/compte.php',
            ['jeton' => self::jetonDuFormulaire($page), 'action' => 'modifier', 'prenom' => 'Élise', 'nom' => 'Autre', 'telephone' => ''])[2]);
        $page = $this->requete('/reserver/compte.php')[2];
        $this->assertStringContainsString('value="06 00 00 00 00"', $page);
        $this->assertStringContainsString('value="L&#039;Autre"', $page);
        $this->assertStringContainsString('action="oubli.php"', $page, 'The password changes from there');
        $this->assertStringContainsString('value="Éli" autocomplete="given-name" maxlength="' . membres::MAX_PRENOM . '"', str_replace(' type="text"', '', $page));
        $jeton = self::jetonDuFormulaire($this->requete('/reserver/compte.php')[2]);
        [, $entetes, $json] = $this->requete('/reserver/compte.php', ['jeton' => $jeton, 'action' => 'exporter']);
        $this->assertSame(['attachment; filename="mes-reservations-fablab.json"'], $entetes['content-disposition']);
        $this->assertSame('eli@example.org', json_decode($json, true)['compte']['email']);
        $this->assertStringNotContainsString('hash', $json);
        $this->assertStringContainsString('Vos réservations et vos inscriptions à venir seront annulées', self::texte($page));
        // Erased for good: only with the password, which a shared computer left logged in does not know.
        $this->assertStringNotContainsString('forfait seront perdues', self::texte($page));
        self::$resa->reglements->ajouterForfait(self::$resa->membres->trouver($id), 'menuiserie', 10, date('Y-m-d'), '', false, 'Équipe');
        $this->assertStringContainsString('Les heures restantes de votre forfait seront perdues.', $this->lire('compte.php'));
        foreach ([[], ['mot_de_passe' => 'faux']] as $faux) {
            $this->assertSame('Mot de passe incorrect : votre compte n’est pas supprimé.', $this->envoyer('compte.php', ['action' => 'supprimer'] + $faux));
        }
        $this->assertNotNull(self::$resa->membres->trouver($id));
        $this->assertSame(['/reserver/'], array_map(static fn(string $l): string => str_replace('./', '', $l),
            $this->requete('/reserver/compte.php', ['jeton' => $jeton, 'action' => 'supprimer', 'mot_de_passe' => self::MDP])[1]['location']));
        $this->assertNull(self::$resa->membres->trouver($id));
        $this->assertStringContainsString('sont effacés', $this->requete('/reserver/')[2]);
        $this->assertSame(303, $this->requete('/reserver/compte.php')[0]);
    }

    public function test_sans_formation_la_page_mene_a_une_seance_ou_au_fablab(): void {
        $this->membre('Fanny', []);
        $this->connecterMembre('fanny@example.org');
        [, , $page] = $this->requete('/reserver/machine.php?id=laser');
        $this->assertStringContainsString('href="seance.php?id=laser"', $page);
        $this->assertStringNotContainsString('Aucune séance', $page);
        [, , $page] = $this->requete('/reserver/machine.php?id=bambu-p2s');
        $this->assertStringContainsString('Aucune séance n’est prévue pour le moment : écrivez au FabLab .', self::texte($page));
        $this->assertStringContainsString('<a href="/contact/">écrivez au FabLab</a>', $page);
        // Only the missing training counts, not the one already validated.
        self::$resa->base->inserer('machine_formations', ['machine_id' => 'laser', 'formation_id' => 'impression-3d']);
        $this->membre('Gil');
        $this->connecterMembre('gil@example.org');
        [, , $page] = $this->requete('/reserver/machine.php?id=laser');
        self::$resa->base->ecrire('DELETE FROM machine_formations WHERE machine_id = ? AND formation_id = ?', ['laser', 'impression-3d']);
        $this->assertStringNotContainsString('seance.php?id=laser', $page);
        $this->assertStringContainsString('Aucune séance', $page);
    }

    public function test_un_creneau_dit_pourquoi_il_n_est_pas_libre(): void {
        $base = self::$resa->base;
        $laser = self::$resa->planning->machine('laser');
        $jour = array_keys(array_filter(self::$resa->planning->jours($laser)))[3];  // nobody else's in these tests
        $id = $this->membre('Hugo', ['decoupe-laser', 'metallerie']);
        self::$resa->planning->reserver($id, 'laser', "$jour 10:00", "$jour 11:00");
        self::$resa->planning->reserver($this->membre('Ines'), 'laser', "$jour 11:00", "$jour 12:00");
        $this->connecterMembre('hugo@example.org');
        [, , $page] = $this->requete("/reserver/machine.php?id=laser&jour=$jour");
        $texte = self::texte($page);
        foreach (['10 h à vous', '10 h 30 à vous', '11 h complet', '11 h 30 complet'] as $case) {
            $this->assertStringContainsString($case, $texte);
        }
        preg_match('~<select id="prevenir".*?</select>~s', $page, $m);
        $this->assertSame('11 h 11 h 30', self::texte($m[0]), 'Nobody is told that their own time gets free');

        $this->assertStringNotContainsString('à l’avance', $texte);
        // On a bench for several people, the places left once somebody is there; on the others, nothing to count.
        self::$resa->planning->reserver($this->membre('Karl', ['electroportatif']), 'etabli', "$jour 10:00", "$jour 11:00");
        $this->assertMatchesRegularExpression('~10 h 4 places 10 h 30 4 places .*? 14 h 14 h 30~u', $this->lire("machine.php?id=etabli&jour=$jour"));
        $this->assertDoesNotMatchRegularExpression('~\d places?\b~u', explode('Le début', $texte)[1]);

        // A company's member books five days ahead: closer times are no link, and the home page counts it too.
        $structure = $base->inserer('structures', ['nom' => 'Essai']);
        $club = self::$resa->membres->trouver($this->membre('Jade', ['decoupe-laser'], ['structure_id' => $structure]));
        $proche = substr(self::$resa->planning->prochain($laser), 0, 10);
        $base->regler('preavis_club', '120');
        $this->connecterMembre('jade@example.org');
        [, , $page] = $this->requete("/reserver/machine.php?id=laser&jour=$proche");
        $attendu = self::$resa->planning->prochain($laser, 14, $club);
        $accueil = $this->lire('');
        $base->regler('preavis_club', '48');
        $this->assertStringContainsString('trop tard', self::texte($page));
        $this->assertStringContainsString('Réservation au moins 120 h à l’avance.', self::texte($page));
        $this->assertStringNotContainsString("&amp;jour=$proche&amp;debut=", $page);
        $this->assertMatchesRegularExpression('~jour--tard"><a [^>]*jour=' . $proche . '#~', $page);
        $this->assertStringContainsString('Découpe laser 160 W 25 € de l’heure · Formation validée Libre ' . str_replace("\u{a0}", ' ', resa_bientot($attendu, $base->aujourdhui()) . ' à ' . resa_heure($attendu)), $accueil);

        // The general notice is for everybody, somebody who is not logged in included.
        $this->cookies = [];
        $this->assertStringNotContainsString('à l’avance', $this->lire('machine.php?id=laser'));
        $base->regler('preavis', '120');
        $texte = $this->lire("machine.php?id=laser&jour=$proche");
        $base->regler('preavis', '0');
        $this->assertStringContainsString('Réservation au moins 120 h à l’avance.', $texte);

        // Today, once its only half hour is gone.
        $base->regler('feries', '0');
        $ouverture = $base->inserer('ouvertures', ['espace_id' => 'metal', 'jour' => (int) date('N'), 'de' => '00:00', 'a' => '00:30']);
        [, , $page] = $this->requete('/reserver/machine.php?id=atelier-metal&jour=' . date('Y-m-d'));
        $base->regler('feries', '1');
        $base->ecrire('DELETE FROM ouvertures WHERE id = ?', [$ouverture]);
        $this->assertStringContainsString('0 h passé', self::texte($page));
        $this->assertMatchesRegularExpression('~jour--passe"><a [^>]*aria-current="date">.*?<small>passé</small>~', $page);
        $this->assertStringNotContainsString('complet', $page);
    }

    public function test_le_compte_dit_le_prix_et_la_panne(): void {
        $jour = self::$jour;
        $id = $this->membre('Kim', ['machines-bois', 'electroportatif', 'decoupe-laser']);
        $planning = self::$resa->planning;
        $laser = $planning->reserver($id, 'laser', "$jour 16:00", "$jour 18:00");
        $planning->reserver($id, 'scie-a-ruban', "$jour 14:00", "$jour 16:00");
        $planning->reserver($id, 'etabli', "$jour 14:00", "$jour 16:00");
        $this->connecterMembre('kim@example.org');
        $lignes = function (): array {
            preg_match_all('~<li class="ligne">(.*?)<details~s', $this->requete('/reserver/compte.php')[2], $m);
            return array_map(static fn(string $l): array => array_values(array_filter(array_map(self::texte(...), explode('</p>', str_replace('</h3>', '</p>', $l))))), $m[1]);
        };
        $quand = str_replace("\u{a0}", ' ', resa_creneau("$jour 14:00", "$jour 16:00"));
        $this->assertSame([['Scie à ruban', $quand, '14 €'], ['Établi et outillage électroportatif', $quand, 'compris'],
            ['Découpe laser 160 W', str_replace("\u{a0}", ' ', resa_creneau("$jour 16:00", "$jour 18:00")), '50 €']], $lignes(), 'The price on a line of its own');

        // Hours bought in advance: said for what they cover, and nowhere else.
        $ici = "machine.php?id=scie-a-ruban&jour=$jour&debut=10:00";
        $this->assertStringContainsString('Vous réglez à l’atelier', $this->lire($ici));
        self::$resa->reglements->ajouterForfait(self::$resa->membres->trouver($id), 'menuiserie', 10, date('Y-m-d'), '', false, 'Équipe');
        $this->assertStringContainsString('À régler à l’atelier, après votre passage, ou décompté de votre forfait (il reste 10 h).', $this->lire($ici));
        $this->assertStringContainsString('Vous réglez à l’atelier', $this->lire("machine.php?id=laser&jour=$jour&debut=14:00"));
        $this->assertSame(['14 € ou décompté de votre forfait', 'compris', '50 €'], array_column($lignes(), 2));

        self::$resa->base->ecrire('UPDATE machines SET etat = ? WHERE id = ?', ['panne', 'laser']);
        $panne = $lignes();
        $planning->annuler($laser, $id);
        $apres = $this->lire('compte.php');
        self::$resa->base->ecrire('UPDATE machines SET etat = ? WHERE id = ?', ['ouverte', 'laser']);
        $this->assertSame([3 => 'En panne : l’équipe vous recontacte'], array_slice($panne[2], 3, null, true));
        $this->assertSame([3, 3], [count($panne[0]), count($panne[1])]);
        $this->assertStringNotContainsString('En panne', $apres);

        // What is past: nothing to settle for the booking whose time another one carries, and each area its own name.
        $hier = date('Y-m-d', (int) strtotime('-1 day'));
        self::$resa->base->ecrire('UPDATE reservations SET debut = ? || substr(debut, 11), fin = ? || substr(fin, 11) WHERE membre_id = ? AND annulee IS NULL', [$hier, $hier, $id]);
        [, , $page] = $this->requete('/reserver/compte.php');
        $this->assertStringContainsString('Scie à ruban 2 h 14 € À régler', self::texte($page));
        $this->assertStringContainsString('Établi et outillage électroportatif 2 h compris –', self::texte($page));
        preg_match_all('~aria-labelledby="([^"]+)"~', $page, $m);
        $this->assertSame(array_unique($m[1]), $m[1]);
        self::$resa->base->ecrire('UPDATE reservations SET presence = 0 WHERE membre_id = ? AND machine_id = ?', [$id, 'scie-a-ruban']);
        $this->assertStringContainsString('Scie à ruban 2 h – Absent', $this->lire('compte.php'));
        $this->assertStringContainsString('role="region" aria-label="Tableau de vos passages"', $page);
    }

    public function test_une_place_se_rend_et_se_prend_tant_que_c_est_possible(): void {
        $base = self::$resa->base;
        $id = $this->membre('Lea');
        $seance = ['titre' => 'Essai', 'debut' => self::$jour . ' 18:30', 'fin' => self::$jour . ' 20:30', 'code' => '', 'places' => 2];
        $base->inserer('seances', ['id' => 'essai'] + $seance);
        self::$resa->seances->inscrire($id, 'essai');
        $this->connecterMembre('lea@example.org');
        // Postponed, then past the end of the membership: the e-mails say « annulez-la depuis votre compte ».
        $rendre = 'name="action" value="annuler"';
        $base->ecrire('UPDATE seances SET statut = ? WHERE id = ?', ['reporte', 'essai']);
        $page = $this->requete('/reserver/seance.php?id=essai')[2];
        $this->assertStringContainsString($rendre, $page);
        $this->assertStringContainsString('<span class="tampon">Séance reportée</span>', $page);
        $base->ecrire('UPDATE seances SET statut = ? WHERE id = ?', ['confirme', 'essai']);
        $this->assertStringNotContainsString('Séance reportée', $this->lire('seance.php?id=essai'));
        $base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', [date('Y-m-d'), $id]);
        $this->assertStringContainsString($rendre, $this->requete('/reserver/seance.php?id=essai')[2]);
        // Once it has begun, the place is no longer given back.
        $base->ecrire('UPDATE seances SET debut = ? WHERE id = ?', [date('Y-m-d') . ' 00:00', 'essai']);
        $page = $this->requete('/reserver/seance.php?id=essai')[2];
        $this->assertStringContainsString('Vous êtes inscrit', $page);
        $this->assertStringNotContainsString($rendre, $page);
        $base->ecrire('UPDATE seances SET debut = ? WHERE id = ?', [$seance['debut'], 'essai']);
        $this->assertStringContainsString('place est rendue', $this->envoyer('seance.php?id=essai', ['action' => 'annuler']));

        // Passed over in the waiting list while the membership had ended: once renewed, a free place is for them.
        $base->ecrire('UPDATE inscriptions SET etat = ? WHERE seance_id = ?', ['attente', 'essai']);
        $page = $this->requete('/reserver/seance.php?id=essai')[2];
        $this->assertStringNotContainsString('value="inscrire"', $page);
        $this->assertStringContainsString($rendre, $page);
        $base->ecrire('UPDATE membres SET adhesion_fin = ? WHERE id = ?', [date('Y-m-d', (int) strtotime('+1 year')), $id]);
        $this->assertStringContainsString('Il reste 2 places. M’inscrire', $this->lire('seance.php?id=essai'));
        $this->assertStringContainsString('Vous êtes inscrit', $this->envoyer('seance.php?id=essai', ['action' => 'inscrire']));
        $this->assertStringNotContainsString('value="inscrire"', $this->requete('/reserver/seance.php?id=essai')[2]);
    }

    public function test_trop_d_actions_d_un_membre(): void {
        $jour = self::$jour;
        $id = $this->membre('Max');
        $r = self::$resa->planning->reserver($id, 'laser', "$jour 17:00", "$jour 17:30");
        for ($i = 0; $i < 30; $i++) {
            self::$resa->membres->freiner($id);
        }
        $this->connecterMembre('max@example.org');
        self::$resa->base->inserer('seances', ['id' => 'frein', 'titre' => 'Essai', 'debut' => "$jour 18:30", 'fin' => "$jour 20:30"]);
        foreach ([['machine.php?id=laser', ['debut' => "$jour 14:00", 'fin' => "$jour 14:30"]],
            ['machine.php?id=laser', ['action' => 'prevenir', 'debut' => "$jour 17:00"]],
            ['seance.php?id=frein', ['action' => 'inscrire']], ['seance.php?id=frein', ['action' => 'attendre']]] as [$page, $champs]) {
            $this->assertStringContainsString('Trop de changements', $this->envoyer($page, $champs));
        }
        $this->assertCount(1, self::$resa->planning->deMembre($id));
        $this->assertNull(self::$resa->seances->inscription('frein', $id));
        $this->assertStringContainsString('Réservation annulée', $this->envoyer('compte.php', ['action' => 'annuler', 'reservation' => $r]), 'What gives a place back is never held');
    }

    public function test_un_appareil_reconnu_n_est_pas_bloque_par_les_essais_des_autres(): void {
        $this->membre('Nina');
        $this->connecterMembre('nina@example.org');
        $appareil = ['lefablab_appareil' => $this->cookies['lefablab_appareil']];
        for ($i = 0; $i < 30; $i++) {
            try {
                self::$resa->membres->connexion('nina@example.org', 'faux', "192.0.2.$i");
            } catch (resa_exception) {
            }
        }
        for ($i = 0; $i < 3; $i++) {
            self::$resa->membres->oublie('nina@example.org', "192.0.2.$i");
        }
        $essayer = function (string $page, array $champs, array $cookies): array {
            $this->cookies = $cookies;
            return $this->requete("/reserver/$page", ['jeton' => self::jetonDuFormulaire($this->requete("/reserver/$page")[2]), 'email' => 'nina@example.org'] + $champs);
        };
        $mdp = ['mot_de_passe' => self::MDP];
        $this->assertStringContainsString('role="alert">Trop d’essais', $essayer('connexion.php', $mdp, [])[2]);
        $this->assertSame(['/reserver/compte.php'], $essayer('connexion.php', $mdp, $appareil)[1]['location']);
        $this->assertStringContainsString('role="alert">Trop de demandes', $essayer('oubli.php', [], [])[2]);
        $this->assertStringContainsString('Regardez vos e-mails', $essayer('oubli.php', [], $appareil)[2]);
    }

    public function test_les_pieces_communes_n_ecrivent_que_du_texte(): void {
        $this->assertSame('<option value="1">&lt;b&gt;</option><option value="&quot;" selected>B</option>', options([1 => '<b>', '"' => 'B'], '"'));
        $this->assertStringContainsString('autofocus><p class="note note--ok" role="status">&lt;b&gt;</p>', note('<b>'));
        $this->assertStringContainsString('autofocus><p class="note note--alerte" role="alert">Non</p>', note('Non', true));
        $this->assertSame("<p title=\"3 h : 2\">Le n°\u{a0}2\u{a0}: 3\u{a0}h, 25\u{a0}€, 40\u{a0}%, 1,5\u{a0}kW, 2 heureux, 4 places</p>",
            typographie('<p title="3 h : 2">Le n° 2 : 3 h, 25 €, 40 %, 1,5 kW, 2 heureux, 4 places</p>'));
        $this->assertSame("<label>À 3\u{a0}h</label><textarea rows=\"3\">À 3 h :\n« ça »</textarea>", typographie("<label>À 3 h</label><textarea rows=\"3\">À 3 h :\n« ça »</textarea>"), 'As typed');
        $this->assertSame("<li>T-\u{2060}shirts, un t-\u{2060}shirt, Port-shirt</li>", typographie('<li>T-shirts, un t-shirt, Port-shirt</li>'));
        $this->assertSame('<a href="tel:+33600000000">+33 6 00 00 00 00 &lt;b&gt;</a>', telephone('+33 6 00 00 00 00 <b>'));
        $this->assertSame('', telephone(''));
        // « (0) » is for who calls from France: after « +33 » it makes another number.
        foreach (['+33 (0)6 00 00 00 00' => '+33600000000', '+33 (0) 6 00 00 00 00' => '+33600000000', '0033 (0)6 00 00 00 00' => '0033600000000', '(0)4 66 00 00 00' => '0466000000', '06 00 00 00 00' => '0600000000'] as $ecrit => $compose) {
            $this->assertSame("<a href=\"tel:$compose\">$ecrit</a>", telephone($ecrit));
        }
        $seance = ['debut' => '2027-01-14 18:30', 'fin' => '2027-01-14 20:30', 'heure' => 1];
        $this->assertSame('jeudi 14 janvier 2027 de 18 h 30 à 20 h 30', self::texte(quand_seance($seance)));
        $this->assertSame('jeudi 14 janvier 2027 à 18 h 30', self::texte(quand_seance(['fin' => '2027-01-14 23:59'] + $seance)));
        $this->assertSame('jeudi 14 janvier 2027 Horaire à confirmer', self::texte(quand_seance(['heure' => 0] + $seance)));
    }

    public function test_base_inaccessible_une_page_polie(): void {
        $this->connecterEquipe('accueil');
        $fichier = self::$donnees . '/' . base::FICHIER;
        chmod($fichier, 0000);
        try {
            foreach (['/reserver/', '/reserver/compte.php', '/admin/reservations/'] as $page) {
                [$statut, , $html] = $this->requete($page);
                $this->assertSame(503, $statut, $page);
                $this->assertStringContainsString('réessayez dans quelques minutes', $html, $page);
                $this->assertStringNotContainsString('SQLSTATE', $html, $page);
            }
            $this->assertSame([503, '{"places":{}}'], array_values(array_diff_key($this->requete('/reserver/places.php'), [1 => 0])));
        } finally {
            chmod($fichier, 0600);
        }
        $this->assertSame(200, $this->requete('/reserver/')[0]);
    }

    public function test_la_base_en_panne_au_milieu_d_une_page_reste_polie(): void {
        $this->membre('Rose');
        $this->connecterMembre('rose@example.org');
        self::$resa->base->ecrire('ALTER TABLE reservations RENAME TO reservations_x');
        try {
            foreach (['', 'compte.php'] as $page) {
                [$statut, , $html] = $this->requete("/reserver/$page");
                $this->assertSame(503, $statut, $page);
                $this->assertStringContainsString('réessayez dans quelques minutes', $html);
                $this->assertStringNotContainsString('SQLSTATE', $html);
                $this->assertSame(1, substr_count($html, '<!doctype html>'), 'The page begun is thrown away');
                $this->assertStringEndsWith('</html>', trim($html));
            }
        } finally {
            self::$resa->base->ecrire('ALTER TABLE reservations_x RENAME TO reservations');
        }
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0]);
    }

    public function test_la_session_d_un_membre_finit_quand_son_mot_de_passe_change(): void {
        $id = $this->membre('Nour');
        $this->connecterMembre('nour@example.org');
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0]);
        self::$resa->base->ecrire('UPDATE membres SET hash = ? WHERE id = ?', [password_hash('une autre phrase assez longue', PASSWORD_BCRYPT, ['cost' => 4]), $id]);
        [$statut, $entetes] = $this->requete('/reserver/compte.php');
        $this->assertSame(303, $statut);
        $this->assertStringContainsString('connexion.php', $entetes['location'][0]);
    }

    public function test_la_session_d_un_membre_finit_quand_l_equipe_change_son_adresse(): void {
        $id = $this->membre('Lina');
        $this->connecterMembre('lina@example.org');
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0]);
        self::$resa->membres->enregistrer($id, ['email' => 'lina.neuve@example.org'] + self::$resa->membres->trouver($id));
        [$statut, $entetes] = $this->requete('/reserver/compte.php');
        $this->assertSame(303, $statut);
        $this->assertStringContainsString('connexion.php', $entetes['location'][0]);
    }

    public function test_la_session_d_un_membre_finit_apres_douze_heures_sans_rien_faire(): void {
        $id = $this->membre('Omar');
        $this->connecterMembre('omar@example.org');
        $page = $this->requete('/reserver/compte.php')[2];
        $fichier = self::$donnees . '/sessions-membres/sess_' . $this->cookies['lefablab_membre'];
        $vieillir = function (int $secondes) use ($fichier): void {
            $session = preg_replace('~derniere\|i:\d+;~', 'derniere|i:' . (time() - $secondes) . ';', (string) file_get_contents($fichier), -1, $n);
            $this->assertSame(1, $n);
            file_put_contents($fichier, $session);
        };
        $vieillir(12 * 3600 - 60);
        $this->assertSame(200, $this->requete('/reserver/compte.php')[0]);
        $vieillir(12 * 3600 + 60);
        // The booking sent from the page left open: the login first, which leads back to the time chosen.
        $ici = 'machine.php?id=laser&jour=' . self::$jour . '&debut=10:00';
        [$statut, $entetes] = $this->requete("/reserver/$ici", ['jeton' => self::jetonDuFormulaire($page), 'debut' => self::$jour . ' 10:00', 'fin' => self::$jour . ' 11:00']);
        $this->assertSame([303, '/reserver/connexion.php?expiree=1&retour=' . rawurlencode($ici)], [$statut, $entetes['location'][0]]);
        $this->assertSame([], self::$resa->planning->deMembre($id));
        $page = $this->requete($entetes['location'][0])[2];
        $this->assertStringContainsString('Votre session a expiré', $page);
        $this->assertStringContainsString('action="connexion.php?retour=' . rawurlencode($ici) . '"', $page);
        // A second press on « Se déconnecter » is no error either.
        $this->assertSame(303, $this->requete('/reserver/deconnexion.php', ['jeton' => 'x'])[0]);
        $this->assertSame(['/reserver/connexion.php?retour=compte.php'], $this->requete('/reserver/compte.php')[1]['location']);
    }

    public function test_un_refus_ouvre_la_page_et_garde_la_saisie(): void {
        $this->membre('Sam');
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete('/reserver/connexion.php')[2]);
        $page = $this->requete('/reserver/connexion.php', ['jeton' => $jeton, 'email' => 'sam@example.org', 'mot_de_passe' => 'faux'])[2];
        $this->assertStringContainsString('<title>Erreur : Se connecter · ', str_replace("\u{a0}", ' ', $page));
        $this->assertSame(1, substr_count($page, ' autofocus'));
        $this->assertStringNotContainsString('autofocus', $this->requete('/reserver/connexion.php')[2]);
        // The form left open until its session was cleaned: nothing typed is lost, and it works the second time.
        $champs = ['prenom' => 'Tom', 'nom' => 'Test', 'email' => 'tom@example.org', 'telephone' => ''];
        [$statut, , $page] = $this->requete('/reserver/inscription.php', ['jeton' => 'x'] + $champs);
        $this->assertSame(200, $statut);
        $this->assertStringContainsString('rien n’a été envoyé', $page);
        $this->assertStringContainsString('value="tom@example.org"', $page);
        $this->assertNull(self::$resa->membres->parEmail('tom@example.org'));
        $this->assertStringContainsString('Regardez vos e-mails', $this->requete('/reserver/inscription.php?retour=compte.php', ['jeton' => self::jetonDuFormulaire($page)] + $champs)[2]);
        $this->assertMatchesRegularExpression('~motdepasse\.php\?jeton=[0-9a-f]{64}&retour=compte\.php\n~', (string) self::$resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['tom@example.org']));
    }

    public function test_creer_son_compte_ramene_a_ce_qu_on_avait_choisi(): void {
        $this->cookies = [];
        $seance = 'retour=' . rawurlencode('seance.php?id=laser');
        foreach (['seance.php?id=laser', "connexion.php?$seance"] as $page) {
            $this->assertStringContainsString("href=\"inscription.php?$seance\"", $this->requete("/reserver/$page")[2], $page);
        }
        $creneau = 'machine.php?id=laser&jour=' . self::$jour . '&debut=14:00';
        $this->assertStringContainsString('href="inscription.php?retour=' . rawurlencode($creneau) . '"', $this->requete("/reserver/$creneau")[2]);
        $page = $this->requete("/reserver/inscription.php?$seance")[2];
        $this->assertStringContainsString("action=\"inscription.php?$seance\"", $page);
        $this->assertStringContainsString("href=\"connexion.php?$seance\"", $page);
        foreach (['uma' => ["&$seance", '/reserver/seance.php?id=laser'], 'vera' => ['&retour=' . rawurlencode('//evil.example'), '/reserver/'], 'wim' => ['', '/reserver/']] as $nom => [$suite, $attendu]) {
            $this->cookies = [];
            self::$resa->membres->demander($nom, 'Test', "$nom@example.org", '', '192.0.2.9');
            preg_match('~motdepasse\.php\?jeton=[0-9a-f]{64}~', (string) self::$resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ["$nom@example.org"]), $m);
            $page = $this->requete("/reserver/$m[0]$suite")[2];
            preg_match('~<form class="formulaire" method="post" action="([^"]+)"~', $page, $action);
            $mdp = ['jeton' => self::jetonDuFormulaire($page), 'mot_de_passe' => self::MDP, 'confirmation' => self::MDP];
            $adresse = '/reserver/' . html_entity_decode($action[1]);
            $this->assertSame([$attendu], array_map(static fn(string $l): string => str_replace('./', '', $l), $this->requete($adresse, $mdp)[1]['location']), $nom);
        }
        // Sent twice by a double click: the link has served, which is no error to correct.
        [$statut, , $page] = $this->requete($adresse, $mdp);
        $this->assertSame(200, $statut);
        $this->assertStringContainsString('Si vous venez de choisir votre mot de passe, connectez-vous.', self::texte($page));
        $this->assertStringNotContainsString('role="alert"', $page);
    }

    public function test_la_liste_et_la_page_disent_les_places_le_complet_et_l_attente(): void {
        [$pia, $quentin] = [$this->membre('Pia'), $this->membre('Quentin')];
        $seance = ['debut' => self::$jour . ' 18:30', 'fin' => self::$jour . ' 20:30', 'code' => ''];
        self::$resa->base->inserer('seances', ['id' => 'une-place', 'titre' => 'Une place', 'places' => 1] + $seance);
        self::$resa->base->inserer('seances', ['id' => 'quatre-places', 'titre' => 'Quatre places', 'places' => 4] + $seance);
        $this->assertStringContainsString('Places 1 place libre sur 1', $this->lire('seance.php?id=une-place'));
        $this->assertMatchesRegularExpression('~Dernière place.* 4 places~', $this->lire('seances.php'));
        $this->assertStringContainsString('Places 4 places libres sur 4', $this->lire('seance.php?id=quatre-places'));
        self::$resa->seances->inscrire($pia, 'une-place');
        self::$resa->seances->inscrire($quentin, 'une-place', true);
        self::$resa->seances->inscrire($pia, 'quatre-places');
        $liste = $this->lire('seances.php');
        $this->assertStringContainsString('Complet liste d’attente ouverte', $liste);
        $this->assertStringContainsString('3 places', $liste);
        $this->assertStringContainsString('Places Complet 1 en liste d’attente', $this->lire('seance.php?id=une-place'));
        $this->assertStringContainsString('Places 3 places libres sur 4', $this->lire('seance.php?id=quatre-places'));
    }

    public function test_une_seance_dit_ou_elle_en_est(): void {
        $base = self::$resa->base;
        $id = $this->membre('Xena');
        $base->inserer('seances', ['id' => 'suivi', 'titre' => 'Suivi', 'debut' => self::$jour . ' 18:30', 'fin' => self::$jour . ' 20:30', 'code' => '', 'places' => 4, 'membres' => 1]);
        self::$resa->seances->inscrire($id, 'suivi');
        $etat = static fn(string $statut, int $retiree) => $base->ecrire('UPDATE seances SET statut = ?, retiree = ? WHERE id = ?', [$statut, $retiree, 'suivi']);
        $lire = function (bool $connecte): array {
            $this->cookies = [];
            if ($connecte) {
                $this->connecterMembre('xena@example.org');
            }
            $page = $this->requete('/reserver/seance.php?id=suivi')[2];
            return [self::texte($page), $page, $connecte ? $this->lire('compte.php') : ''];
        };
        $rendre = 'name="action" value="annuler"';
        foreach ([['a-confirmer', 0, 'Date à confirmer'], ['confirme', 1, 'Retirée de l’agenda'], ['reporte', 1, 'Séance reportée'], ['annule', 1, 'Séance annulée']] as $i => [$statut, $retiree, $tampon]) {
            $etat($statut, $retiree);
            [$texte, $page, $compte] = $lire(true);
            $this->assertStringContainsString("Quand $tampon", $texte);
            $this->assertStringContainsString(['date à confirmer Inscrit', 'Retirée de l’agenda', 'Reportée', 'Annulée'][$i], $compte);
            $this->assertSame($i === 0, str_contains($page, 'note--ok'), $tampon);
            $this->assertSame($i === 0, str_contains($page, 'href="/agenda/suivi/"'), 'No link to a page that is gone');
            $this->assertSame($i === 1 || $i === 2, str_contains($texte, 'Cette séance n’est plus à l’agenda du site'), $tampon);
            $this->assertSame($i !== 3, str_contains($page, $rendre), 'Nothing to give back once cancelled');
            $this->assertSame($i !== 3, str_contains($compte, 'Je ne peux plus venir'), $tampon);
            [$texte, $page] = $lire(false);
            $this->assertSame($i === 0, str_contains($texte, ' Places '), $tampon);
            $this->assertSame($i === 0, str_contains($this->lire('seances.php'), 'date à confirmer'), $tampon);
            $this->assertSame($i === 0, str_contains($page, 'href="connexion.php?retour'), 'No account asked for in vain');
            $this->assertSame($i !== 0, str_contains($texte, 'Cette séance n’est plus ouverte aux inscriptions.'), $tampon);
        }
        // Begun: no account asked for in vain either.
        $etat('confirme', 0);
        $base->ecrire('UPDATE seances SET debut = ?, fin = ? WHERE id = ?', [date('Y-m-d 00:00'), date('Y-m-d 23:59'), 'suivi']);
        [$texte, $page] = $lire(false);
        $this->assertStringContainsString('Cette séance est passée.', $texte);
        $this->assertStringNotContainsString('href="connexion.php?retour', $page);
        // Past: what became of it, and « Retirée » no more, since the site itself drops its old sessions.
        $etat('confirme', 1);
        $hier = date('Y-m-d', time() - 86400);
        $base->ecrire('UPDATE seances SET debut = ?, fin = ?, code = ? WHERE id = ?', ["$hier 18:30", "$hier 20:30", 'IMP3D2027', 'suivi']);
        [$texte, , $compte] = $lire(true);
        $this->assertStringNotContainsString('Retirée', $texte . $compte);
        $this->assertMatchesRegularExpression('~Séances passées Suivi, .*En attente de validation par un référent~', $compte);
        $this->assertStringNotContainsString('Aucune inscription en cours', $compte);
        self::$resa->membres->habiliter($id, ['impression-3d'], 'Équipe');
        $this->assertStringContainsString('Formation validée', $this->lire('compte.php'));
        $base->ecrire('UPDATE inscriptions SET presence = 0 WHERE seance_id = ?', ['suivi']);
        $this->assertStringContainsString('Absent', $this->lire('compte.php'));
        $base->ecrire('UPDATE inscriptions SET etat = ? WHERE seance_id = ?', ['attente', 'suivi']);
        $this->assertStringNotContainsString('Suivi', $this->lire('compte.php'), 'Waited for in vain: nothing to follow');
    }

    public function test_l_adhesion_qui_finit_avant_le_jour_choisi_se_dit_avant_de_choisir_l_heure(): void {
        $jours = array_keys(array_filter(self::$resa->planning->jours(self::$resa->planning->machine('laser'))));
        $dernier = end($jours);
        $this->membre('Yves', ['decoupe-laser'], ['adhesion_fin' => date('Y-m-d', (int) strtotime("$dernier -1 day"))]);
        self::$resa->planning->reserver($this->membre('Wanda'), 'laser', "$dernier 10:00", "$dernier 10:30");
        $this->connecterMembre('yves@example.org');
        $adherer = '<a class="lien-fleche" href="/adherer/">Adhérer ou renouveler</a>';
        $this->assertStringNotContainsString($adherer, $this->requete('/reserver/machine.php?id=laser&jour=' . self::$jour)[2]);
        $page = $this->requete("/reserver/machine.php?id=laser&jour=$dernier")[2];
        $this->assertSame(1, substr_count($page, $adherer));
        $this->assertStringContainsString('10 h complet', self::texte($page));
        $this->assertStringNotContainsString('value="prevenir"', $page, 'Nothing to wait for on a day they cannot book');
        $this->assertSame(2, substr_count($this->requete("/reserver/machine.php?id=laser&jour=$dernier&debut=14:00")[2], $adherer), 'And under the refusal');
    }

    public function test_l_accueil_dit_la_limite_les_machines_fermees_et_ce_que_le_membre_a_deja(): void {
        $this->cookies = [];
        $html = $this->requete('/reserver/')[2];
        $this->assertStringContainsString('5 personnes au plus en même temps', self::texte($html));
        $this->assertStringContainsString('machine.php?id=laser"', $html);
        foreach (['snapmaker', 'imprimante-resine', 'poste-electronique'] as $fermee) {
            $this->assertStringNotContainsString("machine.php?id=$fermee\"", $html, $fermee);
        }
        $fermees = count(array_filter(self::$resa->base->lire('SELECT etat FROM machines'), static fn(array $m): bool => $m['etat'] === 'fermee'));
        $this->assertSame($fermees, substr_count($html, '<a href="/contact/?sujet=machine">écrivez au FabLab</a>'));
        $this->assertStringContainsString('Chaque machine demande sa formation.', self::texte($html));
        $limite = self::$resa->base->ligne('SELECT id, personnes FROM espaces WHERE personnes = 5');
        self::$resa->base->ecrire('UPDATE espaces SET personnes = 1 WHERE id = ?', [$limite['id']]);
        $texte = $this->lire('');
        self::$resa->base->ecrire('UPDATE espaces SET personnes = 5 WHERE id = ?', [$limite['id']]);
        $this->assertStringContainsString('Une seule personne en même temps', $texte);

        $this->assertStringNotContainsString('Gratuit', $texte . $this->lire('machine.php?id=laser'));
        $id = $this->membre('Zoe');
        $this->connecterMembre('zoe@example.org');
        $this->assertStringContainsString('Vos formations validées : Découpe laser. Voir les prochaines .', $this->lire(''));
        $this->assertStringNotContainsString('Gratuit', $this->lire('') . $this->lire('machine.php?id=laser'));
        self::$resa->base->ecrire('UPDATE membres SET gratuit = 1, suspendu = 1 WHERE id = ?', [$id]);
        $this->assertStringContainsString('Découpe laser 160 W Gratuit pour vous', $this->lire(''));
        $this->assertStringContainsString('Gratuit pour vous.', $this->lire('machine.php?id=laser'));
        foreach (['', 'compte.php'] as $page) {
            $this->assertStringContainsString('Votre compte est suspendu : contactez l’équipe du FabLab .', $this->lire($page));
        }
    }

    public function test_un_forfait_n_est_annonce_que_s_il_couvre_la_reservation(): void {
        $forfait = ['tarif_id' => 'laser', 'du' => '2027-01-06', 'au' => '2027-01-07', 'reste' => 60];
        $prise = static fn(string $jour, string $fin = '11:00'): array => ['tarif_id' => 'laser', 'debut' => "$jour 10:00", 'fin' => "$jour $fin"];
        $this->assertNull(forfait_pour([$forfait], $prise('2027-01-05')), 'The day before its first day');
        $this->assertSame($forfait, forfait_pour([$forfait], $prise('2027-01-06')));
        $this->assertSame($forfait, forfait_pour([$forfait], $prise('2027-01-07')));
        $this->assertNull(forfait_pour([$forfait], $prise('2027-01-08')), 'The day after its last day');
        $this->assertNull(forfait_pour([$forfait], $prise('2027-01-06', '11:30')), 'More than the hours left');
        $this->assertSame(['au' => null] + $forfait, forfait_pour([['au' => null] + $forfait], $prise('2027-06-01')));
    }
}
