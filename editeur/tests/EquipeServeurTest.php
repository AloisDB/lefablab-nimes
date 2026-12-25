<?php
// The team's pages as the server gives them (an address that is not this computer's): what is shown « on a personal
// computer only » stays hidden there. Also what all these pages share: their policy, their foot, how they give way. No
// page read here writes an e-mail, and mail() is made inert all the same.
require_once __DIR__ . '/Serveur.php';
require_once __DIR__ . '/../lib/resa/outils.php';

final class EquipeServeurTest extends \PHPUnit\Framework\TestCase {
    use Serveur;

    private const MDP = 'une phrase assez longue';
    private const SITE = 'https://lefablab.fr';
    private static resa $resa;

    public static function setUpBeforeClass(): void {
        $base = dossier_temporaire();
        mkdir("$base/site");
        mkdir("$base/ini");
        file_put_contents("$base/ini/sans-courrier.ini", "sendmail_path = /usr/bin/true\n");
        self::demarrer(['EDITEUR_URL' => self::SITE . '/admin/', 'EDITEUR_CONTENU' => "$base/contenu", 'EDITEUR_DONNEES' => "$base/donnees",
            'EDITEUR_SITE_DIR' => "$base/site", 'PHP_INI_SCAN_DIR' => ":$base/ini"]);
        $comptes = new comptes("$base/donnees");
        $comptes->accepter($comptes->inviter('accueil', 'Accueil', 'accueil'), self::MDP, self::MDP);
        self::$resa = new resa(new base("$base/donnees"));
    }

    protected function setUp(): void {
        self::$resa->base->ecrire('DELETE FROM courriers');
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php', null, self::SITE)[2]);
        $this->assertSame(303, $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => 'accueil', 'mot_de_passe' => self::MDP], self::SITE)[0]);
    }

    protected function assertPostConditions(): void {
        $this->assertDoesNotMatchRegularExpression('~PHP (Warning|Notice|Deprecated|Fatal|Parse)[^\n]*~', (string) file_get_contents(self::$journal));
    }

    private function page(string $page): string {
        [$statut, , $html] = $this->requete("/admin/reservations/$page", null, self::SITE);
        $this->assertSame(200, $statut);
        return $html;
    }

    public function test_sur_le_serveur_l_equipe_ne_lit_pas_le_texte_des_courriers(): void {
        self::$resa->courriers->ecrire('ana@example.org', 'Votre lien', self::SITE . '/reserver/motdepasse.php?jeton=' . str_repeat('a', 64));
        $html = $this->page('courriers.php');
        $this->assertStringContainsString('Votre lien', $html);
        $this->assertStringContainsString('pas encore essayé', $html);
        $this->assertStringNotContainsString('jeton=', $html);
        $this->assertCount(1, self::$resa->courriers->attente(), 'Nothing was sent');
    }

    /** A try is counted before the mail server answers: an e-mail that is leaving is not told as a failure. */
    public function test_un_courrier_n_est_en_echec_qu_apres_cinq_minutes(): void {
        $ecrire = static fn(int $essais, int $minutes): int => self::$resa->base->inserer('courriers', ['destinataire' => 'ana@example.org', 'sujet' => 'Bonjour',
            'corps' => '', 'essais' => $essais, 'cree' => date('Y-m-d H:i', time() - 60 * $minutes)]);
        $ecrire(1, 0);
        $ecrire(0, 60);
        $this->assertStringNotContainsString('en échec', $this->page(''));
        $ecrire(1, 7);
        $this->assertMatchesRegularExpression('~<a href="courriers\.php">1 e-mail</a> en échec~', $this->page(''));
    }

    /** The people of a session held in a space are in it, as planning::plein() counts them. */
    public function test_le_planning_compte_les_inscrits_d_une_seance_dans_l_espace(): void {
        $base = self::$resa->base;
        $base->inserer('seances', ['id' => 'bois', 'titre' => 'Menuiserie', 'debut' => '2099-01-07 14:00', 'fin' => '2099-01-07 15:00', 'code' => 'MEN2099']);
        foreach (['bea', 'cleo'] as $i => $nom) {
            $m = $base->inserer('membres', ['email' => "$nom@example.org", 'prenom' => $nom, 'nom' => 'Test', 'cree' => $base->maintenant()]);
            $base->inserer('inscriptions', ['seance_id' => 'bois', 'membre_id' => $m, 'etat' => 'inscrit', 'rang' => $i + 1, 'cree' => $base->maintenant()]);
        }
        // At the bench from 14:30 to 15:30, then half an hour of cleaning.
        $base->inserer('reservations', ['membre_id' => $base->inserer('membres', ['email' => 'dina@example.org', 'prenom' => 'Dina', 'nom' => 'Test', 'cree' => $base->maintenant()]),
            'machine_id' => 'etabli', 'debut' => '2099-01-07 14:30', 'fin' => '2099-01-07 15:30', 'cree' => $base->maintenant()]);
        preg_match('~<tr class="planning__presents">.*?</tr>~s', $this->page('?jour=2099-01-07'), $m);
        $this->assertStringContainsString('<td>2/5</td><td>3/5</td><td>1/5</td><td>1/5</td>', $m[0] ?? '');
        // Three more register: the bench was booked first, both hold and the team is told.
        $this->assertStringNotContainsString('de séance', $this->page('?jour=2099-01-07'));
        foreach (['eva', 'flo', 'gus'] as $i => $nom) {
            $m = $base->inserer('membres', ['email' => "$nom@example.org", 'prenom' => $nom, 'nom' => 'Test', 'cree' => $base->maintenant()]);
            $base->inserer('inscriptions', ['seance_id' => 'bois', 'membre_id' => $m, 'etat' => 'inscrit', 'rang' => $i + 3, 'cree' => $base->maintenant()]);
        }
        $html = $this->page('?jour=2099-01-07');
        $this->assertStringContainsString('Une réservation prise</a> sur un temps de fermeture ou de séance', $html);
        $this->assertStringContainsString('Réservée alors que l’espace dépasse sa limite avec les inscrits d’une séance', $html);
    }

    /** Kept for its past, it keeps its trainings too: the sessions that teach them no longer use it. */
    public function test_une_machine_retiree_ne_revient_au_planning_que_pour_ses_reservations(): void {
        $base = self::$resa->base;
        $base->inserer('machines', ['id' => 'ancien-laser', 'nom' => 'Ancien laser', 'espace_id' => 'decoupe-laser', 'etat' => 'retiree']);
        $base->inserer('machine_formations', ['machine_id' => 'ancien-laser', 'formation_id' => 'decoupe-laser']);
        $base->inserer('seances', ['id' => 'vieux', 'titre' => 'Laser', 'debut' => '2099-01-08 14:00', 'fin' => '2099-01-08 15:00', 'code' => 'LAS2099']);
        $html = $this->page('?jour=2099-01-08');
        $this->assertStringContainsString('planning__seance', $html);
        $this->assertStringNotContainsString('Ancien laser', $html);
        // Its last user has erased their account since: no link.
        $base->inserer('reservations', ['membre_id' => null, 'machine_id' => 'ancien-laser', 'debut' => '2099-01-08 16:00', 'fin' => '2099-01-08 17:00', 'cree' => $base->maintenant()]);
        $html = $this->page('?jour=2099-01-08');
        $this->assertStringContainsString('Ancien laser <small>retirée</small>', $html);
        $this->assertStringContainsString('<h3>Compte effacé</h3>', $html);
        $this->assertStringNotContainsString('membre.php?id="', $html);
    }

    public function test_les_demandes_de_compte_refusees_a_tous_se_lisent_sur_le_planning(): void {
        $this->assertStringNotContainsString('Trop de demandes', $this->page(''));
        for ($i = 0; $i < 60; $i++) {
            self::$resa->membres->oublie("inconnu$i@example.org", "192.0.2.$i");
        }
        $this->assertStringContainsString('Trop de demandes de compte depuis une heure', explode('</section>', explode('class="avoir', $this->page(''))[1] ?? '')[0]);
        self::$resa->base->ecrire('DELETE FROM essais');
    }

    /** No script and no inline style, a policy that refuses them, and a way to the editor on a phone too, where the top line goes. */
    public function test_chaque_page_a_la_politique_des_pages_des_membres_et_mene_a_l_editeur(): void {
        $politique = $this->requete('/reserver/', null, self::SITE)[1]['content-security-policy'];
        $this->assertStringContainsString("default-src 'none'", $politique[0]);
        $base = self::$resa->base;
        $m = $base->inserer('membres', ['email' => 'ana@example.org', 'prenom' => 'Ana', 'nom' => 'Test', 'cree' => $base->maintenant()]);
        $base->inserer('reservations', ['membre_id' => $m, 'machine_id' => 'laser', 'debut' => date('Y-m-d 00:00'), 'fin' => date('Y-m-d 23:30'), 'cree' => $base->maintenant()]);
        $base->inserer('seances', ['id' => 'jour', 'titre' => 'Laser', 'debut' => date('Y-m-d 18:30'), 'fin' => date('Y-m-d 20:30'), 'code' => 'LAS2027']);
        $base->inserer('inscriptions', ['seance_id' => 'jour', 'membre_id' => $m, 'etat' => 'inscrit', 'rang' => 1, 'cree' => $base->maintenant()]);
        foreach (['', 'seances.php', 'seance.php?id=jour', 'membres.php', "membre.php?id=$m", 'reglements.php', 'machines.php', 'machine.php', 'machine.php?id=laser', 'reglages.php', 'courriers.php'] as $page) {
            [$statut, $entetes, $html] = $this->requete("/admin/reservations/$page", null, self::SITE);
            $this->assertSame([200, $politique], [$statut, $entetes['content-security-policy']], $page);
            $this->assertDoesNotMatchRegularExpression('~<script|<style|<[^>]+\s(?:style|on[a-z]+)=~i', $html, $page);
            $this->assertStringContainsString('<a href="/admin/">Tout l’éditeur</a>', explode('<footer', $html)[1], $page);
        }
    }

    public function test_la_page_des_machines_nomme_ses_boutons_et_mene_aux_espaces(): void {
        $html = str_replace("\u{a0}", ' ', $this->page('machines.php'));
        $this->assertStringContainsString('<button class="etat" name="etat" value="panne">En panne<span class="invisible"> : Découpe laser 160 W</span></button>', $html);
        $base = self::$resa->base;
        $base->ecrire("DELETE FROM machine_formations WHERE machine_id = 'snapmaker'");  // closed, and with bookings to come
        $m = $base->inserer('membres', ['email' => 'hal@example.org', 'prenom' => 'Hal', 'nom' => 'Test', 'cree' => $base->maintenant()]);
        $base->inserer('reservations', ['membre_id' => $m, 'machine_id' => 'snapmaker', 'debut' => '2099-01-09 14:00', 'fin' => '2099-01-09 15:00', 'cree' => $base->maintenant()]);
        $html = str_replace("\u{a0}", ' ', $this->page('machines.php'));
        foreach (['Ouvrir sans formation', 'Annuler et prévenir'] as $geste) {
            preg_match_all("~>$geste<(.*?)</(?:button|a)>~", $html, $gestes);
            $this->assertNotEmpty($gestes[1], $geste);
            $this->assertSame(array_unique($gestes[1]), $gestes[1], 'Each one names its machine');
            $this->assertStringStartsWith('span class="invisible"> : ', $gestes[1][0]);
        }
        preg_match_all('~<a href="#(espace-[a-z0-9-]+)">~', $html, $m);
        $this->assertSame(array_map(static fn(array $e): string => "espace-$e[id]", self::$resa->planning->espaces()), $m[1]);
        foreach ($m[1] as $id) {
            $this->assertStringContainsString("id=\"$id\"", $html);
        }
    }

    /** The database gives way in the middle of a page: the whole error page, never a blank one, half a page or a file. */
    public function test_une_panne_de_la_base_se_dit_sur_une_page_entiere(): void {
        self::$resa->base->ecrire('ALTER TABLE reservations RENAME TO ailleurs');
        try {
            $reponses = array_map(fn(string $page): array => $this->requete("/admin/reservations/$page", null, self::SITE), ['', 'machines.php', 'reglements.php?du=2026-01-01&au=2026-01-31&export']);
        } finally {
            self::$resa->base->ecrire('ALTER TABLE ailleurs RENAME TO reservations');
        }
        foreach ($reponses as [$statut, $entetes, $html]) {
            $this->assertSame([503, ['text/html; charset=utf-8']], [$statut, array_map(strtolower(...), $entetes['content-type'])]);
            $this->assertArrayNotHasKey('content-disposition', $entetes);
            $this->assertStringContainsString('réessayez dans quelques minutes', $html);
            $this->assertStringEndsWith('</html>', trim($html));
            $this->assertSame(1, substr_count($html, '<html'));
        }
        $this->page('');
    }

    public function test_les_courriers_en_attente_disent_quand_la_liste_est_coupee(): void {
        $ecrire = static fn(int $n) => self::$resa->base->transaction(static function () use ($n): void {
            for ($i = 0; $i < $n; $i++) {
                self::$resa->courriers->ecrire('file@example.org', "Lettre $i", 'Bonjour');
            }
        });
        $ecrire(1);
        $this->assertStringNotContainsString('derniers sur', $this->page('courriers.php'));
        $ecrire(100);
        $this->assertStringContainsString('Les 100 derniers sur 101 sont affichés.', $this->page('courriers.php'));
    }
}
