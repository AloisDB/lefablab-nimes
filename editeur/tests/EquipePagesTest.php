<?php
// The team's booking pages (/admin/reservations/) on PHP's built-in server: the main way through each of them, as
// somebody of the team does it, what is said back, and who may. The rules themselves are tested on the library.
require_once __DIR__ . '/ResaOutils.php';
require_once __DIR__ . '/Serveur.php';

final class EquipePagesTest extends \PHPUnit\Framework\TestCase {
    use Serveur;

    private const MDP = 'une phrase assez longue';
    private static string $site = '';
    private static resa $resa;
    /** @var string[] Days when the laser can be booked; each test takes its own. */
    private static array $jours = [];

    public static function setUpBeforeClass(): void {
        $base = dossier_temporaire();
        self::$site = "$base/site/reservations.json";
        mkdir("$base/site");
        mkdir("$base/contenu/pages", 0700, true);
        file_put_contents("$base/contenu/pages/accueil.json", json_encode(['titre' => "Page d'accueil"]));
        mkdir("$base/contenu/machines");
        file_put_contents("$base/contenu/machines/decoupe-laser.json", json_encode(['nom' => 'Découpeuse laser']));
        self::$resa = new resa(new base("$base/donnees"), ['donnees' => self::$site]);
        self::$jours = array_keys(array_filter(self::$resa->planning->jours(self::$resa->planning->machine('laser'))));
        self::publier();
        self::demarrer(['EDITEUR_CONTENU' => "$base/contenu", 'EDITEUR_DONNEES' => "$base/donnees", 'EDITEUR_SITE_DIR' => "$base/site"]);
        $comptes = new comptes("$base/donnees");
        foreach (['accueil', 'editeur', 'equipe', 'admin'] as $role) {
            $comptes->accepter($comptes->inviter($role, "Compte $role", $role), self::MDP, self::MDP);
        }
    }

    /** What the site publishes: a session on an afternoon of the laser, two evening ones, one of yesterday; its closures. */
    private static function publier(array $fermetures = []): void {
        static $n = 0;
        $seance = static fn(string $id, string $titre, string $jour, string $de, string $a, int $places): array => ['id' => $id, 'titre' => $titre, 'date' => $jour,
            'debut' => $de, 'fin' => $a, 'code' => '#LAS2027', 'places' => $places, 'complet' => false, 'membres' => true, 'statut' => 'confirme'];
        file_put_contents(self::$site, json_encode(['seances' => [
            $seance('jour', 'Initiation <laser>', self::$jours[6], '14:00', '16:15', 4), $seance('soir', 'Laser du soir', self::$jours[10], '18:30', '20:30', 1),
            $seance('complete', 'Laser complet', self::$jours[14], '18:30', '20:30', 1),
            $seance('hier', 'Laser d’hier', date('Y-m-d', (int) strtotime('-1 day')), '18:30', '20:30', 4)], 'fermetures' => $fermetures, 'n' => ++$n]));
        touch(self::$site, time() + $n);
        self::$resa->seances->synchroniser();
    }

    protected function setUp(): void {
        $this->connecter('equipe');
    }

    protected function assertPostConditions(): void {
        $this->assertDoesNotMatchRegularExpression('~PHP (Warning|Notice|Deprecated|Fatal|Parse)[^\n]*~', (string) file_get_contents(self::$journal));
    }

    private function connecter(string $compte): void {
        $this->cookies = [];
        $jeton = self::jetonDuFormulaire($this->requete('/admin/connexion.php')[2]);
        $this->assertSame(303, $this->requete('/admin/connexion.php', ['jeton' => $jeton, 'id' => $compte, 'mot_de_passe' => self::MDP])[0]);
    }

    /** A member up to date, trained for these. */
    private function membre(string $prenom, array $formations = ['decoupe-laser'], array $plus = []): int {
        $id = self::$resa->base->inserer('membres', $plus + ['email' => strtolower($prenom) . '@example.org', 'prenom' => $prenom, 'nom' => 'Test',
            'cree' => self::$resa->base->maintenant(), 'adhesion_fin' => date('Y-m-d', (int) strtotime('+1 year'))]);
        self::$resa->membres->habiliter($id, $formations, 'Équipe');
        return $id;
    }

    /** A booking written as it is, so that it may be over. */
    private function passage(?int $membre, string $jour, string $de, string $a, array $plus = []): int {
        return self::$resa->base->inserer('reservations', $plus + ['membre_id' => $membre, 'machine_id' => 'laser', 'debut' => "$jour $de", 'fin' => "$jour $a",
            'cree' => self::$resa->base->maintenant(), 'tarif_id' => 'laser', 'heure' => 2500]);
    }

    private static function texte(string $html): string {
        return trim((string) preg_replace('~\s+~u', ' ', html_entity_decode((string) preg_replace('~<[^>]+>~', ' ', $html), ENT_QUOTES)));
    }

    /** The HTML of a page of the team. */
    private function page(string $page = ''): string {
        [$statut, , $html] = $this->requete("/admin/reservations/$page");
        $this->assertSame(200, $statut, $page);
        return $html;
    }

    private function lire(string $page = ''): string {
        return self::texte($this->page($page));
    }

    /** What stands between two marks of a page, without its tags. */
    private function extrait(string $page, string $debut, string $fin): string {
        $html = $this->page($page);
        $this->assertStringContainsString($debut, $html);
        return self::texte(explode($fin, explode($debut, $html, 2)[1], 2)[0]);
    }

    /** Sends a form with the session's token. @return array{0: string, 1: string, 2: string} Message, page it leads to (HTML), its address. */
    private function envoyer(string $page, array $champs): array {
        [$statut, $entetes, $html] = $this->requete("/admin/reservations/$page", ['jeton' => $this->jeton()] + $champs);
        $this->assertSame(303, $statut, self::texte($html));
        $adresse = str_replace('/./', '/', $entetes['location'][0]);
        $this->assertStringStartsWith('/admin/reservations/', $adresse);
        [$statut, , $html] = $this->requete(explode('#', $adresse)[0]);
        $this->assertSame(200, $statut, $adresse);
        $this->assertLessThanOrEqual(1, preg_match_all('~<p class="note note--(?:ok|alerte)" role="(?:status|alert)">([^<]*)</p>~', $html, $m), 'Said once');
        return [self::texte($m[1][0] ?? ''), $html, substr($adresse, strlen('/admin/reservations/'))];
    }

    private function jeton(): string {
        return self::jetonDuFormulaire($this->page('membres.php'));
    }

    /** @return string[][] The rows of a CSV the page gives. */
    private function csv(string $page): array {
        [$statut, $entetes, $csv] = $this->requete("/admin/reservations/$page");
        $this->assertSame([200, ['text/csv; charset=utf-8']], [$statut, $entetes['content-type']]);
        return array_map(static fn(string $l): array => str_getcsv($l, ';', '"', ''), explode("\n", trim(substr($csv, 3))));
    }

    private static function lu(string $html): string {
        preg_match('~name="lu" value="([0-9a-f]{64})"~', $html, $m);
        return $m[1] ?? '';
    }

    private static function courriers(string $email): string {
        return (string) self::$resa->base->valeur('SELECT group_concat(sujet || char(10) || corps, char(10)) FROM courriers WHERE destinataire = ?', [$email]);
    }

    // ---------- Who may ----------

    public function test_ce_que_chaque_role_voit_et_ouvre(): void {
        $attendu = [
            'accueil' => [['Réservations'], 200, 403],
            'editeur' => [['Publication', 'Fiches et réglages', 'Pages du site'], 403, 403],
            'equipe' => [['Publication', 'Réservations', 'Fiches et réglages', 'Pages du site'], 200, 403],
            'admin' => [['Publication', 'Réservations', 'Fiches et réglages', 'Comptes', 'Pages du site'], 200, 200],
        ];
        foreach ($attendu as $role => [$cartes, $reservations, $comptes]) {
            $this->connecter($role);
            $html = $this->requete('/admin/')[2];
            preg_match_all('~<h2[^>]*>([^<]+)</h2>~', $html, $m);
            $this->assertSame($cartes, $m[1], $role);
            $this->assertStringNotContainsString("'", self::texte($html), $role);
            $this->assertSame($comptes, $this->requete('/admin/comptes.php')[0], $role);
            foreach (glob(__DIR__ . '/../public/reservations/*.php') as $fichier) {
                $page = basename($fichier);
                $page .= ['machine.php' => '?id=laser', 'seance.php' => '?id=jour'][$page] ?? '';
                $this->assertSame($page === 'membre.php' && $reservations === 200 ? 303 : $reservations, $this->requete("/admin/reservations/$page")[0], "$role, $page");
            }
        }
        // The agenda is changed by those who have the site; the others only see it.
        $this->assertStringContainsString('fiches.php#/collections/evenements/entries/jour', $this->page('seance.php?id=jour'));
        $this->assertStringContainsString('/admin/fiches.php#/collections/machines/entries/decoupe-laser', $this->page('machine.php?id=laser'));
        $this->connecter('accueil');
        $this->assertStringNotContainsString('fiches.php', $this->page('seance.php?id=jour'));
        $html = $this->page('machine.php?id=laser');
        $this->assertStringNotContainsString('fiches.php', $html);
        $this->assertStringContainsString('<a href="/machines/decoupe-laser/">', $html);
    }

    public function test_aucun_changement_sans_le_jeton_ni_d_ailleurs(): void {
        $m = $this->membre('Jeton');
        $r = self::$resa->planning->reserver($m, 'laser', self::$jours[3] . ' 10:00', self::$jours[3] . ' 11:00');
        $formes = [
            ['', ['action' => 'annuler', 'reservation' => $r]], ['', ['action' => 'presence', 'reservation' => $r, 'presence' => '1']],
            ['', ['action' => 'reserver', 'membre' => $m, 'machine' => 'laser', 'jour' => self::$jours[3], 'de' => '14:00', 'a' => '15:00']],
            ['machine.php', ['nom' => 'Pirate', 'espace_id' => 'bois', 'places' => '1', 'etat' => 'ouverte']], ['machine.php?id=laser', ['action' => 'supprimer']],
            ['machines.php', ['machine' => 'laser', 'etat' => 'panne']],
            ['membre.php?id=' . $m, ['action' => 'supprimer']], ['membre.php?id=' . $m, ['action' => 'un-an']], ['membre.php?id=' . $m, ['action' => 'exporter']],
            ['membres.php', ['action' => 'inviter', 'prenom' => 'Pi', 'nom' => 'Rate', 'email' => 'pirate@example.org']],
            ['reglages.php', ['section' => 'tarifs', 'id' => 'laser', 'action' => 'supprimer']],
            ['reglages.php', ['section' => 'fermetures', 'id' => '', 'fermetures-' => ['cible' => '', 'du' => self::$jours[3], 'du_heure' => '00:00', 'au' => self::$jours[3], 'au_heure' => '24:00', 'annuler' => '1']]],
            ['reglements.php', ['reservation' => $r, 'mode' => 'gratuit']], ['seance.php?id=jour', ['action' => 'inscrire', 'membre' => $m]],
        ];
        $etat = static fn(): array => array_map(static fn(string $t): array => self::$resa->base->lire("SELECT * FROM $t ORDER BY 1, 2"),
            ['membres', 'machines', 'reservations', 'fermetures', 'tarifs', 'inscriptions', 'courriers']);
        $avant = $etat();
        $jeton = $this->jeton();
        foreach ($formes as $i => [$page, $champs]) {
            foreach ([[[], 'same'], [['jeton' => str_repeat('0', 64)], 'same'], [['jeton' => $jeton], 'https://evil.example']] as [$porte, $origine]) {
                $this->assertSame(403, $this->requete("/admin/reservations/$page", $porte + $champs, $origine)[0], "Forme $i, $page");
            }
        }
        // The right token does not open what the role does not.
        $this->connecter('editeur');
        $jeton = self::jetonDuFormulaire($this->requete('/admin/')[2]);
        $this->assertNotSame('', $jeton);
        foreach ($formes as [$page, $champs]) {
            $this->assertSame(403, $this->requete("/admin/reservations/$page", ['jeton' => $jeton] + $champs)[0], $page);
        }
        $this->assertSame($avant, $etat());
        // Every page that treats a form is in the list above.
        $pages = array_filter(array_map(basename(...), glob(__DIR__ . '/../public/reservations/*.php')), static fn(string $p): bool =>
            str_contains((string) file_get_contents(__DIR__ . "/../public/reservations/$p"), 'equipe_envoi()'));
        $this->assertSame([], array_diff($pages, ['index.php'], array_map(static fn(array $f): string => explode('?', $f[0])[0], $formes)));
    }

    // ---------- Machines ----------

    /** Fields of a machine's form. */
    private static function fiche(array $plus = []): array {
        return $plus + ['nom' => 'Brodeuse', 'espace_id' => 'flocage', 'places' => '1', 'etat' => 'ouverte', 'tarif_id' => 'laser', 'note' => '', 'fiche' => '', 'ordre' => '', 'formations' => ['flocage']];
    }

    public function test_une_machine_de_son_ajout_a_son_retour(): void {
        [$dit, $html, $ou] = $this->envoyer('machine.php', self::fiche(['nom' => '', 'note' => 'Fil fourni']));
        $this->assertSame(['Donnez un nom.', 'machine.php?reprise=1'], [$dit, $ou]);
        $this->assertStringContainsString('>Fil fourni</textarea>', $html, 'What was typed comes back');
        [$dit, $html, $ou] = $this->envoyer('machine.php', self::fiche());
        $this->assertSame('« Brodeuse » est ajoutée.', $dit);
        $this->assertSame(1, preg_match('~^machine\.php\?id=([a-z0-9-]+)&nouvelle=1$~', $ou, $m));
        $id = $m[1];
        $this->assertStringContainsString('id="titre-suite"', $html);
        $this->assertSame(20, self::$resa->planning->machine($id)['ordre'], 'At the end of its space');

        $this->assertStringContainsString('value="Brodeuse n° 2"', $this->page("machine.php?copie=$id"));
        $this->assertStringContainsString("href=\"machine.php?id=$id#retirer\"", $this->page('machines.php'));
        $this->assertStringContainsString('id="retirer"', $this->page("machine.php?id=$id"));
        $this->assertSame(['« Brodeuse 6 têtes » est enregistrée.', "machines.php?ici=$id#machine-$id"],
            array_values(array_diff_key($this->envoyer("machine.php?id=$id", self::fiche(['nom' => 'Brodeuse 6 têtes', 'note' => "Fil\r\nfourni", 'lu' => self::lu($this->page("machine.php?id=$id"))])), [1 => ''])));
        $this->assertSame('Fil fourni', self::$resa->planning->machine($id)['note'], 'On one line');
        $this->assertSame('« Brodeuse 6 têtes » : en panne, plus personne ne peut la réserver.', $this->envoyer('machines.php', ['machine' => $id, 'etat' => 'panne'])[0]);
        $this->assertSame('« Brodeuse 6 têtes » : ouverte à la réservation.', $this->envoyer('machines.php', ['machine' => $id, 'etat' => 'ouverte'])[0]);

        // Removed with one booking to come, then with none: its past keeps it.
        self::$resa->planning->reserver($this->membre('Brode', ['flocage']), $id, self::$jours[4] . ' 10:00', self::$jours[4] . ' 11:00');
        $this->assertStringContainsString('Une réservation à venir sera annulée et le membre prévenu', $this->lire("machine.php?id=$id"));
        [$dit, $html] = $this->envoyer("machine.php?id=$id", ['action' => 'supprimer']);
        $this->assertSame('« Brodeuse 6 têtes » est retirée. Une réservation est annulée, le membre est prévenu par e-mail.', $dit);
        $this->assertStringContainsString("machine.php?id=$id\">Modifier", $html);

        // cod13: its sheet still opens, to free the price or the space it keeps.
        $html = $this->page("machine.php?id=$id");
        $this->assertStringContainsString('Machine retirée', $html);
        $this->assertStringNotContainsString('name="etat"', $html);
        $this->assertStringNotContainsString('value="supprimer"', $html);
        $this->assertSame('« Brodeuse 6 têtes » est enregistrée.', $this->envoyer("machine.php?id=$id",
            self::fiche(['nom' => 'Brodeuse 6 têtes', 'tarif_id' => '', 'formations' => [], 'etat' => '', 'lu' => self::lu($html)]))[0]);
        $m = self::$resa->planning->machine($id);
        $this->assertSame([null, 'retiree'], [$m['tarif_id'], $m['etat']]);
        $this->assertSame('Cette machine n’est plus dans la liste.', self::texte(explode('</p>', explode('role="alert">', $this->requete($this->requete("/admin/reservations/machine.php?copie=$id")[1]['location'][0])[2])[1])[0]));

        $this->assertStringContainsString('est de retour, mais pas encore à la réservation', $this->envoyer('machines.php', ['action' => 'remettre', 'machine' => $id])[0]);
        $this->assertSame('fermee', self::$resa->planning->machine($id)['etat']);
        $this->assertStringContainsString('a changé entre-temps', $this->envoyer('machines.php', ['action' => 'remettre', 'machine' => $id])[0]);
    }

    public function test_une_fiche_de_machine_changee_par_un_collegue_ne_se_perd_pas(): void {
        $id = self::$resa->catalogue->machine('', ['nom' => 'Presse', 'espace_id' => 'flocage', 'formations' => ['flocage']]);
        $lu = self::lu($this->page("machine.php?id=$id"));
        $this->envoyer('machines.php', ['machine' => $id, 'etat' => 'panne']);
        $saisie = self::fiche(['nom' => 'Presse à chaud', 'note' => 'Gants fournis', 'lu' => $lu]);
        [$dit, $html, $ou] = $this->envoyer("machine.php?id=$id", $saisie);
        $this->assertStringContainsString('Cette fiche a changé entre-temps. Votre saisie est gardée', $dit);
        $this->assertSame("machine.php?id=$id&reprise=1", $ou);
        $this->assertSame(['Presse', 'panne'], array_values(array_intersect_key(self::$resa->planning->machine($id), ['nom' => 1, 'etat' => 1])));
        $this->assertStringContainsString('>Gants fournis</textarea>', $html);
        $this->assertStringContainsString("<a class=\"lien-fleche\" href=\"machine.php?id=$id\">Voir la fiche enregistrée</a>", $html);
        // A detour to make a price keeps what was typed and what was read.
        $nouveau = self::lu($html);
        $this->assertNotSame($lu, $nouveau);
        [, , $ou] = $this->envoyer("machine.php?id=$id", ['action' => 'tarifs', 'lu' => $nouveau, 'tarif_id' => ''] + $saisie);
        $this->assertSame('reglages.php?machine=1&ici=tarifs-#tarifs-', $ou);
        [$dit, $html, $ou] = $this->envoyer('reglages.php', ['section' => 'tarifs', 'id' => '', 'machine' => '1', 'tarifs-' => ['nom' => 'Presse', 'heure' => '3,50', 'note' => '']]);
        $this->assertSame(["« Presse » : c’est ajouté. Votre machine l’utilise : il reste à l’enregistrer.", "machine.php?id=$id&reprise=1"], [$dit, $ou]);
        $this->assertSame($nouveau, self::lu($html));
        $this->assertMatchesRegularExpression('~<option value="(\w+)" selected>Presse, 3,50~', $html);
        // Told once: seen again, then saved.
        $this->assertSame('« Presse à chaud » est enregistrée.', $this->envoyer("machine.php?id=$id", ['lu' => $nouveau, 'etat' => 'panne'] + $saisie)[0]);
        self::$resa->catalogue->supprimerMachine($id);
    }

    /** Open to everybody without a training is a choice, never what happens by itself. */
    public function test_une_machine_sans_formation_ne_s_ouvre_que_si_on_le_veut(): void {
        $html = $this->page('machine.php');
        $this->assertMatchesRegularExpression('~name="etat" value="fermee" checked~', $html);
        $this->assertStringContainsString('name="libre" value="1">', $html);
        $sans = ['nom' => 'Perceuse', 'formations' => []];
        $refusee = 'Aucune formation n’est cochée : cochez « Accès libre » pour ouvrir cette machine à tout adhérent à jour, ou laissez-la « Pas à la réservation ».';
        $this->assertSame([$refusee, 'machine.php?reprise=1'], array_values(array_diff_key($this->envoyer('machine.php', self::fiche($sans)), [1 => ''])));
        $ou = $this->envoyer('machine.php', self::fiche(['etat' => 'fermee'] + $sans))[2];
        $this->assertSame(1, preg_match('~id=([a-z0-9-]+)~', $ou, $m));
        $id = $m[1];

        // One click in the list asks first; the server asks too.
        $etat = static fn(): string => self::$resa->planning->machine($id)['etat'];
        $ligne = $this->extrait('machines.php', "id=\"machine-$id\"", '</li>');
        $this->assertStringContainsString('tout adhérent à jour pourra la réserver, même sans savoir s’en servir. Ouvrir sans formation', $ligne);
        $this->assertStringContainsString('ne demande aucune formation', $this->envoyer('machines.php', ['machine' => $id, 'etat' => 'ouverte'])[0]);
        $this->assertSame('fermee', $etat());
        $this->assertSame('« Perceuse » : ouverte à la réservation sans formation, tout adhérent à jour peut la réserver.',
            str_replace("\u{a0}", ' ', $this->envoyer('machines.php', ['machine' => $id, 'etat' => 'ouverte', 'libre' => '1'])[0]));
        $this->assertSame('ouverte', $etat());

        // On its sheet the choice shows; without it, the trainings of an open machine do not all go.
        $this->assertStringContainsString('name="libre" value="1" checked>', $this->page("machine.php?id=$id"));
        $this->assertSame('« Perceuse » est enregistrée.', $this->envoyer("machine.php?id=$id", self::fiche(['libre' => '1'] + $sans))[0]);
        $this->assertSame('« Perceuse » est enregistrée.', $this->envoyer("machine.php?id=$id", self::fiche(['nom' => 'Perceuse']))[0]);
        $this->assertSame($refusee, $this->envoyer("machine.php?id=$id", self::fiche($sans))[0]);
        $this->assertSame(['flocage'], array_column(self::$resa->planning->machine($id)['formations'], 'id'));
        self::$resa->catalogue->supprimerMachine($id);
    }

    public function test_une_fermeture_se_lit_dans_la_liste_des_machines(): void {
        $jour = self::$jours[16];
        $fermer = static function (string $cible, string $motif) use ($jour): int {
            self::$resa->catalogue->fermer($cible, "$jour 00:00", "$jour 24:00", $motif, false);
            return max(array_column(self::$resa->catalogue->fermetures(), 'id'));
        };
        $ouvrir = fn(): string => str_replace("\u{a0}", ' ', $this->envoyer('machines.php', ['machine' => 'laser', 'etat' => 'ouverte'])[0]);
        $id = $fermer('machine:laser', 'Tube à changer');
        $this->assertStringContainsString(resa_jour($jour) . ', toute la journée : Tube à changer', $this->extrait('machines.php', 'id="machine-laser"', '</li>'));
        $this->assertSame('« Découpe laser 160 W » : ouverte à la réservation. Attention, elle reste fermée ' . resa_jour($jour)
            . ', toute la journée : supprimez dans « Horaires et règles » la fermeture qui n’a plus lieu d’être.', $ouvrir());
        self::$resa->catalogue->supprimerFermeture($id);
        $this->assertSame('« Découpe laser 160 W » : ouverte à la réservation.', $ouvrir());

        // Once, where it belongs: the whole FabLab above the list, a space in its heading.
        foreach (['' => ['<div class="wrap corps">', 'id="espace-bois"'], 'espace:decoupe-laser' => ['id="espace-decoupe-laser"', 'id="machine-laser"']] as $cible => [$debut, $fin]) {
            $id = $fermer($cible, 'Inventaire');
            $this->assertStringContainsString('Inventaire', $this->extrait('machines.php', $debut, $fin));
            $this->assertSame(1, substr_count($this->page('machines.php'), 'Inventaire'));
            $this->assertStringContainsString('elle reste fermée', $ouvrir());
            // From the site, there is nothing to delete here.
            self::$resa->base->ecrire("UPDATE fermetures SET origine = 'site' WHERE id = ?", [$id]);
            $this->assertStringEndsWith(', toute la journée. Les fermetures du site se changent dans ses réglages.', $ouvrir());
            self::$resa->base->ecrire('DELETE FROM fermetures WHERE id = ?', [$id]);
        }

        // Out of order with a booking to come: the way to cancel comes with its box ticked.
        $r = self::$resa->planning->reserver($this->membre('Panne'), 'laser', "$jour 10:00", "$jour 11:00");
        $html = $this->envoyer('machines.php', ['machine' => 'laser', 'etat' => 'panne'])[1];
        $this->assertStringContainsString('reglages.php?ici=fermetures-&amp;cible=machine:laser&amp;annuler=1#fermetures-', $html);
        $case = 'name="fermetures-[annuler]" value="1"';
        $this->assertStringContainsString("$case checked", $this->page('reglages.php?ici=fermetures-&cible=machine:laser&annuler=1'));
        $this->assertStringNotContainsString("$case checked", $this->page('reglages.php?ici=fermetures-&cible=machine:laser'));
        self::$resa->base->ecrire('UPDATE machines SET etat = ? WHERE id = ?', ['ouverte', 'laser']);
        self::$resa->planning->annuler($r, null);
    }

    // ---------- Settings ----------

    public function test_espaces_formations_tarifs_horaires_et_regles(): void {
        $regler = fn(string $section, array $champs, string $id = ''): array => $this->envoyer('reglages.php', ['section' => $section, 'id' => $id, "$section-$id" => $champs]);
        $supprimer = fn(string $section, string $id): string => $this->envoyer('reglages.php', ['section' => $section, 'id' => $id, 'action' => 'supprimer'])[0];
        foreach (['espaces' => ['nom' => 'Couture', 'personnes' => '2', 'nettoyage' => '0', 'ordre' => ''], 'formations' => ['nom' => 'Couture', 'code' => 'COU'],
            'tarifs' => ['nom' => 'Couture', 'heure' => '7,50', 'note' => 'Fil compris.']] as $section => $champs) {
            [$dit, $html, $ou] = $regler($section, ['nom' => ''] + $champs);
            $this->assertSame(['Donnez un nom.', "reglages.php?ici=$section-#$section-"], [$dit, $ou]);
            $this->assertStringContainsString(isset($champs['note']) ? '>Fil compris.</textarea>' : 'value="' . ($champs['code'] ?? '2') . '"', $html, 'What was typed comes back');
            [$dit, , $ou] = $regler($section, $champs);
            $this->assertSame(['« Couture » : c’est ajouté.', "reglages.php?ici=$section-couture#$section-couture"], [$dit, $ou]);
            $this->assertSame('« Couture main » : c’est enregistré.', $regler($section, ['nom' => 'Couture main'] + $champs, 'couture')[0]);
        }
        // The first hours of its own take a space off the general ones, the last ones gone put it back.
        $horaire = fn(string $espace, array $jours): string => $regler('horaires', ['espace' => $espace, 'jours' => $jours, 'rang' => '', 'de' => '09:00', 'a' => '12:00'])[0];
        $this->assertStringNotContainsString('Ne suit pas les horaires généraux', $this->lire('reglages.php'));
        $this->assertStringStartsWith('Horaire ajouté : lundi, samedi, de 9 h à 12 h. Attention, « Couture main » ne suit plus les horaires généraux', $horaire('couture', ['1', '6']));
        $this->assertStringContainsString('Couture main Ne suit pas les horaires généraux', $this->lire('reglages.php'));
        $this->assertSame('Horaire ajouté : dimanche, de 9 h à 12 h.', $horaire('couture', ['7']));
        $this->assertSame('Horaire ajouté : dimanche, de 9 h à 12 h.', $horaire('', ['7']));
        $this->assertSame('Cochez au moins un jour.', $regler('horaires', ['espace' => 'couture', 'rang' => '', 'de' => '09:00', 'a' => '12:00'])[0]);
        $horaires = self::$resa->base->lire('SELECT id FROM ouvertures WHERE espace_id = ?', ['couture']);
        $this->assertCount(3, $horaires);
        foreach ($horaires as $i => ['id' => $h]) {
            $this->assertSame('L’horaire est supprimé. Les réservations déjà prises restent.' . ($i === 2 ? ' « Couture main » suit de nouveau les horaires généraux.' : ''), $supprimer('horaires', (string) $h));
        }
        $general = (string) self::$resa->base->valeur('SELECT id FROM ouvertures WHERE espace_id IS NULL AND jour = 7');
        $this->assertSame(1, preg_match('~<details class="confirme"><summary>Supprimer<span class="invisible"> dimanche, Tout le FabLab</span></summary>.*?name="id" value="' . $general . '"~s', $this->page('reglages.php')));
        $this->assertSame('L’horaire est supprimé. Les réservations déjà prises restent.', $supprimer('horaires', $general));
        $this->assertSame(['L’espace est supprimé.', 'La formation est supprimée.', 'Le tarif est supprimé.'],
            array_map($supprimer, ['espaces', 'formations', 'tarifs'], ['couture', 'couture', 'couture']));

        $regles = array_map(strval(...), self::$resa->catalogue->regles());
        $this->assertStringContainsString('Les règles sont enregistrées', $regler('regles', ['max_a_venir' => '3'] + $regles)[0]);
        $this->assertSame(3, (int) self::$resa->catalogue->regles()['max_a_venir']);
        $regler('regles', $regles);
        $this->assertSame($regles, array_map(strval(...), self::$resa->catalogue->regles()));
    }

    /** As on the sheets of the machines and of the members. */
    public function test_un_reglage_change_par_un_collegue_ne_se_perd_pas(): void {
        $id = self::$resa->catalogue->tarif('', ['nom' => 'Gravure', 'heure' => '5']);
        $lu = static fn(string $html, string $forme): string => self::lu(explode("id=\"$forme\"", $html)[1]);
        $envoyer = fn(string $section, string $id, string $lu, array $champs): array => $this->envoyer('reglages.php', ['section' => $section, 'id' => $id, 'lu' => $lu, "$section-$id" => $champs]);
        $ancien = $lu($this->page('reglages.php'), "tarifs-$id");
        self::$resa->catalogue->tarif($id, ['nom' => 'Gravure', 'heure' => '8', 'note' => 'Matière en plus.']);
        $saisie = ['nom' => 'Gravure', 'heure' => '5', 'note' => 'Matière comprise'];
        $prix = static fn(): int => array_column(self::$resa->catalogue->tarifs(), 'heure', 'id')[$id];
        [$dit, $html] = $envoyer('tarifs', $id, $ancien, $saisie);
        $this->assertSame(['Ce réglage a changé entre-temps. Votre saisie est gardée : comparez-la avec ce qui est enregistré, puis enregistrez de nouveau.', 800], [$dit, $prix()]);
        $this->assertStringContainsString('>Matière comprise</textarea>', $html);
        $this->assertStringContainsString('Enregistré : Matière en plus.<', str_replace("\u{a0}", ' ', $html), 'One full stop');
        $this->assertSame('« Gravure » : c’est enregistré.', $envoyer('tarifs', $id, $lu($html, "tarifs-$id"), $saisie)[0], 'Told once');
        $this->assertSame(500, $prix());
        self::$resa->catalogue->supprimerTarif($id);

        // The rules have no line that sums them up: what is saved is written beside what was typed.
        $regles = array_map(strval(...), self::$resa->catalogue->regles());
        $ancien = $lu($this->page('reglages.php'), 'regles-');
        self::$resa->catalogue->regler(['max_a_venir' => '3'] + $regles);
        [$dit, $html] = $envoyer('regles', '', $ancien, $regles);
        $this->assertStringContainsString('a changé entre-temps', $dit);
        $this->assertStringContainsString('Enregistré : 3.', self::texte($html));
        $this->assertStringContainsString('Les règles sont enregistrées', $envoyer('regles', '', $lu($html, 'regles-'), $regles)[0]);
        $this->assertSame($regles, array_map(strval(...), self::$resa->catalogue->regles()));
    }

    public function test_baisser_une_limite_dit_ce_qui_la_depasse(): void {
        $jour = self::$jours[5];
        foreach (['Un', 'Deux', 'Trois'] as $prenom) {
            self::$resa->planning->reserver($this->membre($prenom, ['electroportatif']), 'etabli', "$jour 10:00", "$jour 11:00");
        }
        $espace = array_column(self::$resa->planning->espaces(true), null, 'id')['bois'];
        $champs = ['nom' => $espace['nom'], 'nettoyage' => (string) $espace['nettoyage'], 'ordre' => (string) $espace['ordre']];
        $regler = fn(string $personnes): string => $this->envoyer('reglages.php', ['section' => 'espaces', 'id' => 'bois', 'espaces-bois' => ['personnes' => $personnes] + $champs])[0];
        $dit = $regler('2');
        $this->assertStringContainsString('« Atelier bois » : c’est enregistré. Attention, des réservations déjà prises dépassent la limite : ' . resa_jour($jour) . ' à 10 h, « Atelier bois », 3 personnes au lieu de 2', $dit);
        $this->assertSame('« Atelier bois » : c’est enregistré.', $regler((string) $espace['personnes']));
        $etabli = self::$resa->planning->machine('etabli');
        $fiche = ['places' => '1', 'fiche' => '', 'tarif_id' => (string) $etabli['tarif_id'], 'formations' => ['electroportatif'], 'ordre' => (string) $etabli['ordre']] + array_intersect_key($etabli, self::fiche());
        $this->assertMatchesRegularExpression('~est enregistrée\. Attention, .* à 10 h, « Établi et outillage électroportatif », 3 personnes au lieu de 1~u', $this->envoyer('machine.php?id=etabli', $fiche)[0]);
        $this->assertStringNotContainsString('Attention', $this->envoyer('machine.php?id=etabli', ['places' => (string) $etabli['places']] + $fiche)[0]);
    }

    /** What is booked stays booked: the team is told of what no longer meets the conditions, and decides. */
    public function test_ce_qui_ne_remplit_plus_les_conditions_se_dit_et_tient(): void {
        $jour = self::$jours[11];
        $m = $this->membre('Perd', ['decoupe-laser', 'flocage']);
        $ici = "membre.php?id=$m";
        $former = fn(array $f): string => $this->envoyer($ici, ['action' => 'formations', 'formations' => $f,
            'affichees' => array_column(self::$resa->membres->habilitations($m), 'id')])[0];
        $this->assertSame('Formations enregistrées.', $former(['flocage']), 'Nothing booked');
        $former(['decoupe-laser', 'flocage']);
        self::$resa->planning->reserver($m, 'laser', "$jour 10:00", "$jour 11:00");
        $this->assertStringNotContainsString('Conditions non remplies', $this->lire($ici));
        $attention = 'Attention, une réservation à venir ne remplit plus les conditions (formation, adhésion ou compte suspendu) : ';
        $suite = ', Perd Test, ' . resa_jour($jour) . '. Elle tient toujours : annulez-la depuis le planning si elle ne doit pas avoir lieu.';
        $this->assertSame("Formations enregistrées. {$attention}Découpe laser 160 W$suite", $former(['flocage']));
        $this->assertStringContainsString('Conditions non remplies', $this->lire($ici), 'And still there');
        $this->assertSame('Formations enregistrées.', $former(['decoupe-laser', 'flocage']));

        // The membership cut short before that day.
        $fiche = ['action' => 'enregistrer', 'prenom' => 'Perd', 'nom' => 'Test', 'email' => 'perd@example.org', 'telephone' => '', 'structure' => ''];
        $this->assertSame("Fiche enregistrée. {$attention}Découpe laser 160 W$suite",
            $this->envoyer($ici, ['adhesion_fin' => date('Y-m-d', (int) strtotime("$jour -1 day"))] + $fiche)[0]);
        $this->assertSame('Fiche enregistrée.', $this->envoyer($ici, ['adhesion_fin' => $jour] + $fiche)[0]);

        // A training more on a machine that is booked.
        $id = self::$resa->catalogue->machine('', ['nom' => 'Presse plate', 'espace_id' => 'flocage', 'formations' => ['flocage']]);
        self::$resa->planning->reserver($m, $id, "$jour 14:00", "$jour 15:00");
        $enregistrer = fn(array $formations): string => $this->envoyer("machine.php?id=$id", self::fiche(['nom' => 'Presse plate', 'formations' => $formations]))[0];
        $this->assertSame("« Presse plate » est enregistrée. {$attention}Presse plate$suite", $enregistrer(['flocage', 'metallerie']));
        $this->assertSame('« Presse plate » est enregistrée.', $enregistrer(['flocage']));
        self::$resa->supprimerMembre($m, true);
        self::$resa->catalogue->supprimerMachine($id);
    }

    // ---------- Closures ----------

    public function test_une_fermeture_annule_si_on_le_demande_et_nomme_les_seances(): void {
        $jour = self::$jours[10];
        [$a, $b] = [$this->membre('Ferme'), $this->membre('Close')];
        self::$resa->planning->reserver($a, 'laser', "$jour 10:00", "$jour 11:00");
        self::$resa->planning->reserver($b, 'laser', "$jour 14:00", "$jour 15:00");
        self::$resa->seances->inscrire($a, 'soir');
        $fermer = fn(array $c): array => $this->envoyer('reglages.php', ['section' => 'fermetures', 'id' => '',
            'fermetures-' => $c + ['cible' => '', 'du' => $jour, 'du_heure' => '00:00', 'au' => $jour, 'au_heure' => '24:00', 'motif' => 'Travaux']]);
        $supprimer = fn(): string => $this->envoyer('reglages.php', ['section' => 'fermetures', 'action' => 'supprimer', 'id' => (string) max(array_column(self::$resa->catalogue->fermetures(), 'id'))])[0];

        // Without the box, nothing closes over somebody's booking, and what was typed is still there.
        [$dit, $html] = $fermer([]);
        $this->assertStringNotContainsString('Fermeture ajoutée', $dit);
        $this->assertStringContainsString('value="Travaux"', $html);
        $this->assertSame([], self::$resa->catalogue->fermetures());

        // One machine, one booking: in the singular, and no session is told.
        $this->assertSame('Fermeture ajoutée. Une réservation est annulée, le membre est prévenu par e-mail.', $fermer(['cible' => 'machine:laser', 'au_heure' => '13:00', 'annuler' => '1'])[0]);
        $this->assertStringContainsString('Raison : Travaux', self::courriers('ferme@example.org'));
        $this->assertSame('La fermeture est supprimée.', $supprimer());

        self::$resa->planning->reserver($a, 'laser', "$jour 10:00", "$jour 11:00");
        [$dit, $html] = $fermer(['annuler' => '1']);
        $this->assertSame('Fermeture ajoutée. 2 réservations sont annulées, les membres sont prévenus par e-mail. Une séance de l’agenda a lieu pendant ce temps : « Laser du soir », '
            . resa_jour($jour) . ', 1 inscrit. La fermeture n’annule aucune séance : c’est à changer dans l’agenda, les liens sont ci-dessous.', $dit);
        $this->assertStringContainsString('<a href="seance.php?id=soir">Laser du soir</a>', $html);
        $this->assertStringContainsString('../fiches.php#/collections/evenements/entries/soir', $html);
        $this->assertSame('inscrit', self::$resa->seances->inscription('soir', $a)['etat']);
        // Somebody without the site has the session, not the way to change it.
        $this->connecter('accueil');
        $html = $this->page('reglages.php');
        $this->assertStringContainsString('<a href="seance.php?id=soir">Laser du soir</a>', $html);
        $this->assertStringNotContainsString('fiches.php', $html);
        $supprimer();
    }

    public function test_une_fermeture_du_site_montre_les_reservations_qu_elle_touche(): void {
        $jour = self::$jours[12];
        $r = self::$resa->planning->reserver($this->membre('Surprise'), 'laser', "$jour 10:00", "$jour 11:00");
        $this->assertStringNotContainsString('temps de fermeture', $this->lire());
        self::publier([['du' => $jour, 'au' => $jour, 'motif' => 'Inventaire']]);
        $this->assertNull(self::$resa->planning->une($r)['annulee']);
        $html = $this->page();
        $this->assertStringContainsString("<a href=\"./?jour=$jour#r$r\">Une réservation prise</a> sur un temps de fermeture ou de séance", $html);
        $this->assertStringContainsString('Réservée alors que le FabLab est fermé', $this->extrait("?jour=$jour", "id=\"r$r\"", '</li>'));
        $this->assertStringStartsWith('Réservation annulée.', $this->envoyer("?jour=$jour", ['action' => 'annuler', 'reservation' => $r, 'motif' => 'Inventaire'])[0]);
        $this->assertStringNotContainsString('temps de fermeture', $this->lire());
        self::publier();
    }

    public function test_une_seance_publiee_apres_coup_montre_les_reservations_qu_elle_touche(): void {
        // The session « jour » takes the laser from 14:00 to 16:15: one booking was already there, another one ends when it starts.
        $jour = self::$jours[6];
        $prise = $this->passage($this->membre('Avant'), $jour, '15:30', '16:30');
        $libre = $this->passage($this->membre('Matin'), $jour, '13:00', '14:00');
        $this->assertSame([$prise => "$jour 15:30"], self::$resa->planning->prisesParSeance());
        $this->assertStringContainsString("<a href=\"./?jour=$jour#r$prise\">Une réservation prise</a> sur un temps de fermeture ou de séance", $this->page());
        $this->assertStringContainsString('Réservée alors que la machine sert à une séance', $this->extrait("?jour=$jour", "id=\"r$prise\"", '</li>'));
        $this->assertStringNotContainsString('Réservée alors', $this->extrait("?jour=$jour", "id=\"r$libre\"", '</li>'));
        self::$resa->base->ecrire('DELETE FROM reservations WHERE id IN (?, ?)', [$prise, $libre]);
        $this->assertStringNotContainsString('temps de fermeture', $this->lire());
    }

    // ---------- Planning ----------

    public function test_le_planning_reserve_note_la_presence_et_annule(): void {
        $jour = self::$jours[7];
        $m = $this->membre('Planche', ['decoupe-laser'], ['telephone' => '06 12 34 56 78']);
        $champs = ['action' => 'reserver', 'membre' => $m, 'machine' => 'laser', 'jour' => $jour, 'jour_fin' => '', 'de' => '08:00', 'a' => '09:30'];
        [$dit, $html, $ou] = $this->envoyer('', ['a' => '08:00'] + $champs);
        $this->assertStringStartsWith('Réservation refusée : «', $dit);
        $this->assertStringContainsString("<option value=\"$m\" selected>", $html, 'The form comes back filled in');
        $this->assertStringContainsString('<option value="laser" selected>', $html);
        [$dit, , $ou] = $this->envoyer('', $champs);
        $this->assertStringStartsWith('C’est réservé, ', $dit);
        $this->assertSame("?jour=$jour", $ou);
        $r = self::$resa->planning->deMembre($m)[0];
        $this->assertSame(["$jour 08:00", "$jour 09:30", 'Compte equipe'], [$r['debut'], $r['fin'], $r['par']], 'Outside the opening hours');
        $ligne = $this->extrait("?jour=$jour", "id=\"r$r[id]\"", '</li>');
        $this->assertStringContainsString('Planche Test Découpe laser 160 W · 06 12 34 56 78', $ligne);
        $this->assertStringContainsString('<a href="tel:0612345678">', $this->page("?jour=$jour"));
        $this->assertStringNotContainsString('Présent', $ligne, 'Not before it begins');
        $this->assertSame('Cette réservation n’a pas encore commencé.', $this->envoyer("?jour=$jour", ['action' => 'presence', 'reservation' => $r['id'], 'presence' => '0'])[0]);
        $this->assertNull(self::$resa->planning->une($r['id'])['presence']);

        self::$resa->reglements->regler($r['id'], 'regle', 3750);
        $this->assertSame('Réservation annulée. Le membre est prévenu par e-mail. Elle était déjà réglée : le montant est à rembourser, voyez les règlements.',
            $this->envoyer("?jour=$jour", ['action' => 'annuler', 'reservation' => $r['id'], 'motif' => 'Laser en réparation'])[0]);
        $this->assertStringContainsString('Raison : Laser en réparation', self::courriers('planche@example.org'));
        $this->assertStringNotContainsString("id=\"r$r[id]\"", $this->page("?jour=$jour"));

        $hier = date('Y-m-d', (int) strtotime('-1 day'));
        $passe = $this->passage($m, $hier, '10:00', '11:00');
        $this->assertStringContainsString('Présent', $this->extrait("?jour=$hier", "id=\"r$passe\"", '</li>'));
        [$dit, , $ou] = $this->envoyer("?jour=$hier", ['action' => 'presence', 'reservation' => $passe, 'presence' => '1']);
        $this->assertSame(['', "?jour=$hier#r$passe", 1], [$dit, $ou, self::$resa->planning->une($passe)['presence']]);
        self::$resa->base->ecrire('DELETE FROM reservations WHERE id = ?', [$passe]);
    }

    public function test_le_planning_montre_les_seances_du_jour_et_leurs_machines(): void {
        $jour = self::$jours[6];
        self::$resa->seances->inscrire($this->membre('Stage'), 'jour');
        $html = $this->page("?jour=$jour");
        $this->assertStringContainsString('Initiation <laser> ce jour-là à 14 h, 1 inscrit', self::texte($html));
        // On the laser's line and on no other, until the end of the half hour it uses.
        $this->assertSame(1, preg_match_all('~<td class="planning__seance" colspan="5"><a href="seance\.php\?id=jour">Séance<span class="invisible"> «\x{a0}Initiation &lt;laser&gt;\x{a0}», ~u', $html));
        $this->assertSame(1, substr_count($html, '<td class="planning__seance"'));
        $this->assertStringContainsString('<i class="planning__seance"></i> Séance', $html);
        // Told by words too, the free half hours as the others; the hint of the times belongs to both fields.
        $this->assertStringContainsString('<td class="planning__heure"><span class="invisible">libre</span></td>', $html);
        $this->assertSame([2, 1], [substr_count($html, 'aria-describedby="aide-heures"'), substr_count($html, 'id="aide-heures"')]);
        $autre = $this->page('?jour=' . self::$jours[8]);
        $this->assertStringNotContainsString('Initiation', $autre);
        $this->assertStringNotContainsString('planning__seance', $autre);
    }

    // ---------- Sessions ----------

    public function test_une_seance_ses_inscrits_son_attente_et_son_emargement(): void {
        [$a, $b] = [$this->membre('Assis', []), $this->membre('Attend', [])];
        $inscrire = ['action' => 'inscrire', 'attendre' => '0'];
        $this->assertSame('Le membre est inscrit. La confirmation part par e-mail.', $this->envoyer('seance.php?id=complete', $inscrire + ['membre' => $a])[0]);
        $this->assertStringContainsString('est complète', $this->envoyer('seance.php?id=complete', $inscrire + ['membre' => $b])[0]);
        $this->assertStringContainsString('Ajouter à la liste d’attente', $this->lire('seance.php?id=complete'));
        $this->assertStringContainsString('liste d’attente', $this->envoyer('seance.php?id=complete', ['attendre' => '1', 'membre' => $b] + $inscrire)[0]);
        $this->assertSame([['Test', 'Assis', 'assis@example.org', '', 'Inscrit', '', ''], ['Test', 'Attend', 'attend@example.org', '', 'Liste d’attente', '', '']],
            array_slice($this->csv('seance.php?id=complete&export'), 1));
        $this->assertStringContainsString('retiré de la séance', $this->envoyer('seance.php?id=complete', ['action' => 'retirer', 'membre' => $a])[0]);
        // A refusal is written for the member: it is quoted to the team.
        $this->assertStringStartsWith('Retrait refusé : « Vous n’êtes pas inscrit', $this->envoyer('seance.php?id=complete', ['action' => 'retirer', 'membre' => $a])[0]);
        $perime = $this->membre('Perime', [], ['adhesion_fin' => '2020-01-01']);
        $this->assertStringStartsWith('Inscription refusée : « Cette séance est réservée aux adhérents à jour', $this->envoyer('seance.php?id=complete', $inscrire + ['membre' => $perime])[0]);
        $this->assertSame('inscrit', self::$resa->seances->inscription('complete', $b)['etat'], 'The first who waits takes the place');

        // The sheet to sign: a column for that, and on paper nobody's telephone nor address.
        $html = $this->page('seance.php?id=complete');
        foreach (['class="hors-papier">Téléphone', 'class="hors-papier">E-mail', 'class="papier">Signature'] as $colonne) {
            $this->assertStringContainsString($colonne, $html);
        }
        $this->assertStringContainsString('à partir du jour de la séance', $this->envoyer('seance.php?id=complete', ['action' => 'emarger', 'valides' => [$b]])[0]);
        $this->assertSame([], self::$resa->membres->habilitations($b));

        // Yesterday's: whoever is ticked « formation validée » was there, and may book from now on.
        foreach ([$a, $b] as $rang => $membre) {
            self::$resa->base->inserer('inscriptions', ['seance_id' => 'hier', 'membre_id' => $membre, 'etat' => 'inscrit', 'rang' => $rang + 1, 'cree' => self::$resa->base->maintenant()]);
        }
        $this->assertStringContainsString('Laser d’hier', $this->extrait('seances.php', 'id="titre-emarger"', '</section>'));
        $this->assertStringContainsString('Présences enregistrées.', $this->envoyer('seance.php?id=hier', ['action' => 'emarger', 'valides' => [$a]])[0]);
        $this->assertSame(['Présent', 'Absent'], array_column(array_slice($this->csv('seance.php?id=hier&export'), 1), 5));
        $jour = self::$jours[9];
        $reserver = fn(int $m): string => $this->envoyer('', ['action' => 'reserver', 'membre' => $m, 'machine' => 'laser', 'jour' => $jour, 'jour_fin' => '', 'de' => '10:00', 'a' => '11:00'])[0];
        $this->assertStringContainsString('Formation', $reserver($b));
        $this->assertStringStartsWith('C’est réservé', $reserver($a));
        $this->assertStringContainsString('role="region" aria-label="Liste des inscrits"', $this->page('seance.php?id=hier'));
        $this->assertStringContainsString('Laser d’hier', $this->lire('seances.php'));
    }

    public function test_une_seance_qui_n_a_pas_eu_lieu_n_attend_aucune_presence(): void {
        $m = $this->membre('Absente', []);
        $hier = date('Y-m-d', (int) strtotime('-1 day'));
        foreach (['annule' => $hier, 'reporte' => $hier, 'retiree' => self::$jours[15]] as $id => $jour) {
            self::$resa->base->inserer('seances', ['id' => $id, 'titre' => "Atelier $id", 'debut' => "$jour 18:30", 'fin' => "$jour 20:30", 'code' => 'LAS2027',
                'statut' => $id === 'retiree' ? 'confirme' : $id, 'retiree' => (int) ($id === 'retiree')]);
            self::$resa->base->inserer('inscriptions', ['seance_id' => $id, 'membre_id' => $m, 'etat' => 'inscrit', 'rang' => 1, 'cree' => self::$resa->base->maintenant()]);
        }
        $liste = $this->lire('seances.php');
        foreach (['annule', 'reporte'] as $id) {
            $this->assertStringNotContainsString("Atelier $id", $liste);
            $html = $this->page("seance.php?id=$id");
            $this->assertStringNotContainsString('Enregistrer les présences', $html);
            $this->assertSame(2, substr_count($html, ' disabled><span class="invisible">Absente Test'));
            $this->assertStringContainsString('aucune présence à noter', $this->envoyer("seance.php?id=$id", ['action' => 'emarger', 'valides' => [$m]])[0]);
        }
        $this->assertSame([], self::$resa->membres->habilitations($m));
        // Out of the agenda: said on the member's sheet as on the session's page. The past ones all are, and keep what was noted.
        $ligne = fn(string $id): string => $this->extrait("membre.php?id=$m", "seance.php?id=$id\"", '</li>');
        $this->assertStringContainsString('Retirée de l’agenda', $ligne('retiree'));
        self::$resa->base->ecrire('UPDATE seances SET statut = ?, retiree = 1 WHERE id = ?', ['confirme', 'annule']);
        self::$resa->base->ecrire('UPDATE inscriptions SET presence = 1 WHERE seance_id = ?', ['annule']);
        $this->assertStringEndsWith('Présent', $ligne('annule'));
        self::$resa->base->ecrire('DELETE FROM inscriptions WHERE membre_id = ?', [$m]);
        self::$resa->base->ecrire('DELETE FROM seances WHERE id IN (?, ?, ?)', ['annule', 'reporte', 'retiree']);
    }

    // ---------- Members ----------

    public function test_un_membre_de_son_invitation_a_son_effacement(): void {
        [$dit] = [$this->requete('/admin/reservations/membres.php', ['jeton' => $this->jeton(), 'action' => 'inviter', 'prenom' => 'Zoé', 'nom' => 'Test 3', 'email' => 'zoe@example.org'])[2]];
        $this->assertStringContainsString('Écrivez seulement le prénom et le nom', $dit);
        $this->assertStringContainsString('value="zoe@example.org"', $dit, 'What was typed comes back');
        [$dit, $html, $ou] = $this->envoyer('membres.php', ['action' => 'inviter', 'prenom' => 'Zoé', 'nom' => 'Test', 'email' => 'zoe@example.org', 'telephone' => '']);
        $this->assertStringStartsWith('Compte créé.', $dit);
        $this->assertStringContainsString('/reserver/motdepasse.php?jeton=', $html, 'On this computer the page shows the e-mail');
        $id = self::$resa->membres->parEmail('zoe@example.org')['id'];
        $this->assertSame("membre.php?id=$id&lien=1", $ou);
        $ici = "membre.php?id=$id";
        $html = $this->page($ici);
        $this->assertStringContainsString('maxlength="' . membres::MAX_PRENOM . '"', $html);
        $this->assertStringContainsString('maxlength="' . membres::MAX_NOM . '"', $html);

        // Two people have the sheet open: the second one is told, keeps what was typed, and may then save.
        $ancien = self::lu($html);
        $this->assertStringStartsWith('Adhésion notée jusqu’au ', $this->envoyer($ici, ['action' => 'un-an', 'lu' => $ancien])[0]);
        $fin = self::$resa->membres->trouver($id)['adhesion_fin'];
        $fiche = ['action' => 'enregistrer', 'lu' => $ancien, 'prenom' => 'Zoé', 'nom' => 'Test', 'email' => 'zoe@example.org', 'telephone' => '0611223344', 'adhesion_fin' => '', 'structure' => ''];
        [$dit, $html, $ou] = $this->envoyer($ici, $fiche);
        $this->assertSame(["$ici&reprise=1#fiche", $fin], [$ou, self::$resa->membres->trouver($id)['adhesion_fin']]);
        $this->assertStringContainsString('Cette fiche a changé entre-temps. Votre saisie est gardée', $dit);
        $this->assertStringContainsString('value="0611223344"', $html);
        $this->assertGreaterThan(strpos($html, 'id="fiche"'), strpos($html, 'a changé entre-temps'), 'Said beside the form');
        $this->assertSame('Fiche enregistrée.', $this->envoyer($ici, ['lu' => self::lu(explode('id="fiche"', $html)[1]), 'adhesion_fin' => $fin] + $fiche)[0]);
        $this->assertSame('0611223344', self::$resa->membres->trouver($id)['telephone']);

        // Another address: the team reads what it changes for the member, and the link leaves for the new one.
        [$dit, $html, $ou] = $this->envoyer($ici, ['lu' => self::lu(explode('id="fiche"', $this->page($ici))[1]), 'email' => 'zoe.neuve@example.org', 'adhesion_fin' => $fin] + $fiche);
        $this->assertStringStartsWith('Fiche enregistrée. L’adresse a changé', $dit);
        $this->assertSame("$ici&lien=1", $ou);
        $this->assertStringContainsString('/reserver/motdepasse.php?jeton=', $html, 'On this computer the page shows the e-mail');
        $this->envoyer($ici, ['lu' => self::lu(explode('id="fiche"', $this->page($ici))[1]), 'adhesion_fin' => $fin] + $fiche);

        // Trainings: what a colleague validates while the page is open stays, what is unticked goes.
        $formes = ['action' => 'formations', 'formations' => ['decoupe-laser', 'flocage'], 'affichees' => []];
        $this->envoyer($ici, $formes);
        self::$resa->membres->habiliter($id, ['cnc-bois'], 'Collègue');
        $this->assertSame('Formations enregistrées.', $this->envoyer($ici, ['formations' => ['flocage'], 'affichees' => ['decoupe-laser', 'flocage']] + $formes)[0]);
        $ids = array_column(self::$resa->membres->habilitations($id), 'id');
        sort($ids);
        $this->assertSame(['cnc-bois', 'flocage'], $ids);
        preg_match_all('~name="affichees\[\]" value="([^"]+)"~', $this->page($ici), $m);
        sort($m[1]);
        $this->assertSame($ids, $m[1]);
        // Nothing ticked when the page was shown: the empty list counts too.
        $this->envoyer($ici, ['action' => 'formations', 'formations' => ['metallerie']]);
        $this->assertCount(3, self::$resa->membres->habilitations($id));

        $this->assertStringContainsString('Un nouveau lien part', $this->envoyer($ici, ['action' => 'lien'])[0]);
        $export = json_decode($this->requete("/admin/reservations/$ici", ['jeton' => $this->jeton(), 'action' => 'exporter'])[2], true);
        $this->assertSame('zoe@example.org', $export['compte']['email']);
        $this->assertContains(['Test', 'Zoé', 'zoe@example.org', '0611223344'], array_map(static fn(array $l): array => array_slice($l, 0, 4), $this->csv('membres.php?q=zoe&adhesion=&export')));
        $this->assertSame(['Le compte est effacé. Ce qui a été payé reste compté dans les règlements, sans nom.', 'membres.php'],
            array_values(array_diff_key($this->envoyer($ici, ['action' => 'supprimer']), [1 => ''])));
        // A sheet or a session that is gone leads back to its list, and says why.
        foreach ([$ici => ['membres.php', 'Ce membre n’existe pas, ou plus.'], 'seance.php?id=inconnue' => ['seances.php', 'Cette séance n’est pas, ou plus, dans les réservations.']] as $page => [$liste, $dit]) {
            [$statut, $entetes] = $this->requete("/admin/reservations/$page");
            $this->assertSame([303, ["/admin/reservations/$liste"]], [$statut, $entetes['location']]);
            $this->assertStringContainsString($dit, $this->lire($liste));
        }
    }

    /** Sends HelloAsso's file as a browser does. */
    private function importer(string $csv): string {
        $limite = 'limite' . bin2hex(random_bytes(8));
        $corps = '';
        foreach (['jeton' => $this->jeton(), 'action' => 'importer'] as $nom => $valeur) {
            $corps .= "--$limite\r\nContent-Disposition: form-data; name=\"$nom\"\r\n\r\n$valeur\r\n";
        }
        $corps .= "--$limite\r\nContent-Disposition: form-data; name=\"fichier\"; filename=\"adhesions.csv\"\r\nContent-Type: text/csv\r\n\r\n$csv\r\n--$limite--\r\n";
        file_get_contents(self::$adresse . '/admin/reservations/membres.php', false, stream_context_create(['http' => ['method' => 'POST', 'content' => $corps, 'follow_location' => 0,
            'header' => ["Content-Type: multipart/form-data; boundary=$limite", 'Origin: http://localhost:' . parse_url(self::$adresse, PHP_URL_PORT),
                'Cookie: ' . implode('; ', array_map(static fn(string $n, string $v): string => "$n=$v", array_keys($this->cookies), $this->cookies))]]]));
        $this->assertStringContainsString(' 303 ', http_get_last_response_headers()[0] . ' ');
        return $this->page('membres.php?import=1');
    }

    public function test_l_import_nomme_les_comptes_a_un_autre_nom(): void {
        $id = $this->membre('JP', [], ['adhesion_fin' => null]);
        $this->membre('Marie', [], ['adhesion_fin' => null]);
        $date = date('d/m/Y', (int) strtotime('-10 days'));
        $html = $this->importer("Email;Prénom;Nom;Date;Statut\njp@example.org;Jean <b>Pierre</b>;Test;$date;Validé\nmarie@example.org;Marie;Test;$date;Validé\ninconnu@example.org;Nina;Test;$date;Validé\n");
        $texte = self::texte($html);
        $this->assertStringContainsString('Lignes lues : 3. Adhésions notées sur un compte : 1. Gardées en attendant un compte à ce nom : 2.', $texte);
        $this->assertStringContainsString("<a class=\"lien-fleche\" href=\"membre.php?id=$id#fiche\">Compte de JP Test</a>", $html);
        $this->assertStringContainsString('Jean &lt;b&gt;Pierre&lt;/b&gt; Test', $html);
        $this->assertStringNotContainsString('Nina', $html, 'Nobody to correct for her');
        // As the page says: with the name of the file on the sheet, the membership joins by itself and the line goes.
        self::$resa->base->ecrire('DELETE FROM adhesions');
        $this->importer("Email;Prénom;Nom;Date\njp@example.org;Jean-Pierre;Test;$date\n");
        $lu = self::lu($this->page("membre.php?id=$id"));
        $this->assertSame('Fiche enregistrée.', $this->envoyer("membre.php?id=$id", ['action' => 'enregistrer', 'lu' => $lu, 'prenom' => 'Jean-Pierre', 'nom' => 'Test',
            'email' => 'jp@example.org', 'telephone' => '', 'adhesion_fin' => '', 'structure' => ''])[0]);
        $this->assertSame(membres::finAdhesion(date('Y-m-d', (int) strtotime('-10 days'))), self::$resa->membres->trouver($id)['adhesion_fin']);
        $this->assertStringNotContainsString('Compte de JP', $this->page('membres.php?import=1'));
        $this->importer("Nom;Prénom\nTest;Marie\n");
        $this->assertStringNotContainsString('Import terminé', $this->lire('membres.php'));
    }

    // ---------- Settlements ----------

    public function test_les_reglements_d_une_journee(): void {
        $jour = date('Y-m-d', (int) strtotime('-5 days'));
        $ici = "reglements.php?du=$jour&au=$jour";
        $m = $this->membre('Regle', ['decoupe-laser'], ['nom' => '=1+1']);
        $r = $this->passage($m, $jour, '10:00', '12:00');
        $regler = fn(int $id, string $mode, array $plus = []): string => $this->envoyer($ici, ['reservation' => $id, 'mode' => $mode] + $plus)[0];
        $somme = fn(string $quoi): string => explode(' €', $this->extrait($ici, "<dt>$quoi</dt>", '</dd>'))[0];
        $this->assertSame(['50', '0'], [$somme('À régler'), $somme('Réglé')]);
        $this->assertStringContainsString('Montant refusé', $regler($r, 'regle', ['montant' => 'beaucoup']));
        $this->assertSame('Règlement noté : réglé.', $regler($r, 'regle', ['montant' => '42,50']));
        $this->assertSame(['0', '42,50'], [$somme('À régler'), $somme('Réglé')]);
        $this->assertSame('Règlement noté : à régler.', $regler($r, 'a-regler'));
        $this->assertSame('Règlement noté : gratuit.', $regler($r, 'gratuit'));

        $this->assertSame('Forfait ajouté.', $this->envoyer("membre.php?id=$m", ['action' => 'forfait', 'tarif' => 'laser', 'heures' => '3', 'du' => $jour, 'au' => ''])[0]);
        $forfait = self::$resa->reglements->forfaits($m, null)[0]['id'];
        $regler($r, 'a-regler');
        // One that starts later does not cover this day, and is not offered.
        $this->envoyer("membre.php?id=$m", ['action' => 'forfait', 'tarif' => 'laser', 'heures' => '10', 'du' => date('Y-m-d'), 'au' => '']);
        $html = $this->page($ici);
        $this->assertStringContainsString("<option value=\"$forfait\">reste 3\u{a0}h, du " . resa_date($jour), $html);
        $this->assertStringNotContainsString('reste 10', $html);
        self::$resa->reglements->retirerForfait(self::$resa->reglements->forfaits($m, null)[0]['id']);
        $this->assertSame('Règlement noté : ' . mb_strtolower(reglements::MODES['forfait']) . '.', $regler($r, 'forfait', ['forfait' => $forfait]));
        $this->assertSame(60, self::$resa->reglements->forfaits($m, null)[0]['reste']);
        $this->assertStringContainsString('déjà servi', $this->envoyer("membre.php?id=$m", ['action' => 'retirer-forfait', 'forfait' => $forfait])[0]);

        // cod5: paid then cancelled is to give back, and leaves the list once it is; paid by an erased account still counts.
        $annulee = $this->passage($m, $jour, '14:00', '15:00', ['reglement' => 'regle', 'montant' => 2500, 'annulee' => "$jour 09:00"]);
        $efface = $this->passage(null, $jour, '16:00', '17:00', ['reglement' => 'regle', 'montant' => 1000]);
        $this->assertStringContainsString('35 € dont 25 € à rembourser', $this->extrait($ici, '<dt>Réglé</dt>', '</dd>'));
        $ligne = $this->extrait($ici, "id=\"r$annulee\"", '</li>');
        $this->assertStringContainsString('Annulée, à rembourser', $ligne);
        $this->assertStringContainsString('Noter remboursé', $ligne);
        $ligne = $this->extrait($ici, "id=\"r$efface\"", '</li>');
        $this->assertStringContainsString('Compte effacé', $ligne);
        $this->assertStringNotContainsString('Remettre', $ligne);
        $this->assertStringNotContainsString('membre.php?id="', $this->page($ici));
        $this->assertStringContainsString('Annulée, à rembourser', $this->lire("membre.php?id=$m"));
        $sansPrix = $this->passage($m, $jour, '18:00', '19:00', ['machine_id' => 'atelier-metal', 'tarif_id' => null, 'heure' => null]);
        $lignes = $this->csv("$ici&export");
        $colonne = array_flip($lignes[0]);
        $this->assertSame([["'=1+1", reglements::MODES['forfait']], ["'=1+1", 'Annulée, à rembourser'], ['Compte effacé', 'Réglé'], ["'=1+1", 'À régler']],
            array_map(static fn(array $l): array => [$l[$colonne['Nom']], $l[$colonne['Règlement']]], array_slice($lignes, 1)));
        $this->assertSame(['Atelier métal', '', ''], [$lignes[4][$colonne['Machine']], $lignes[4][$colonne['Tarif']], $lignes[4][$colonne['Montant (€)']]]);
        self::$resa->base->ecrire('DELETE FROM reservations WHERE id = ?', [$sansPrix]);
        $this->assertStringContainsString('ne change plus', $regler($efface, 'a-regler'));
        $this->assertSame('Remboursement noté : cette réservation annulée quitte la liste.', $regler($annulee, 'a-regler'));
        $this->assertStringNotContainsString("id=\"r$annulee\"", $this->page($ici));
        $this->assertSame('10', $somme('Réglé'));
        // Headings in order: a list never follows the title without one.
        preg_match_all('~<h([1-6])~', $this->page($ici), $m);
        $this->assertSame(['1', '2', '3'], array_slice($m[1], 0, 3));
    }
}
