<?php
// E-mails of the bookings: kept with the change they tell about, sent once, tried again when the mail server is down,
// by one process at a time, and never sent from somebody's own computer.
require_once __DIR__ . '/ResaOutils.php';
require_once __DIR__ . '/Serveur.php';
require_once __DIR__ . '/../lib/resa/composants.php';

final class CourriersTest extends ResaOutils {
    use Serveur;

    /** Recipient and subject of what « left ». */
    private array $partis = [];

    private function transport(bool $marche = true): \Closure {
        return function (string $a, string $sujet, string $corps) use ($marche): bool {
            $this->partis[] = [$a, $sujet];
            return $marche;
        };
    }

    public function test_un_courrier_part_une_fois_et_quitte_la_file(): void {
        $this->resa = $this->ouvrir($this->transport());
        foreach (['a', 'b', 'c'] as $x) {
            $this->resa->courriers->ecrire("$x@example.org", "Sujet $x", 'Bonjour');
        }
        $this->assertSame(['c@example.org', 'b@example.org', 'a@example.org'], array_column($this->resa->courriers->attente(), 'destinataire'));
        $this->assertSame(2, $this->resa->courriers->envoyer(2));
        $this->assertSame([1, 0], [$this->resa->courriers->envoyer(), $this->resa->courriers->envoyer()]);
        $this->assertSame([['a@example.org', 'Sujet a'], ['b@example.org', 'Sujet b'], ['c@example.org', 'Sujet c']], $this->partis);
        $this->assertSame([], $this->resa->courriers->attente());
    }

    public function test_un_seul_processus_envoie_a_la_fois(): void {
        $autre = $this->ouvrir($this->transport());
        // While the first one sends, another page writes its own e-mail: it waits for the scheduled task.
        $this->resa = $this->ouvrir(function (string $a) use ($autre): bool {
            $this->partis[] = [$a, 'premier processus'];
            $autre->courriers->ecrire("page-$a", 'Sujet', '');
            $this->assertSame([0, 0], [$autre->courriers->envoyerEcrits(), $autre->courriers->envoyer()]);
            return true;
        });
        $this->resa->courriers->ecrire('a@example.org', 'Sujet a', '');
        $this->assertSame(1, $this->resa->courriers->envoyer());
        $this->assertSame([['a@example.org', 'premier processus']], $this->partis);
        $this->assertSame(1, $autre->courriers->envoyer());
        $this->assertSame(['page-a@example.org', 'Sujet'], $this->partis[1]);
    }

    public function test_une_page_n_envoie_que_les_siens_trois_au_plus(): void {
        $this->resa->courriers->ecrire('ancien@example.org', 'Sujet', '');
        $page = $this->ouvrir($this->transport());
        $this->assertSame(0, $page->courriers->envoyerEcrits());
        $page->courriers->ecrire('agenda@example.org', 'Séance annulée', '');
        $page->courriers->differer();
        $this->assertSame(0, $page->courriers->envoyerEcrits());
        foreach (['a', 'b', 'c', 'd'] as $x) {
            $page->courriers->ecrire("$x@example.org", "Sujet $x", '');
        }
        $this->assertSame(3, $page->courriers->envoyerEcrits());
        $this->assertSame(['a@example.org', 'b@example.org', 'c@example.org'], array_column($this->partis, 0));
        $this->assertSame(3, $page->courriers->envoyer());
        $this->assertSame(['ancien@example.org', 'agenda@example.org', 'd@example.org'], array_column(array_slice($this->partis, 3), 0));
    }

    public function test_un_membre_efface_pendant_l_envoi_ne_recoit_rien(): void {
        $this->resa = $this->ouvrir(function (string $a): bool {
            $this->partis[] = $a;
            $this->resa->base->ecrire('DELETE FROM courriers WHERE destinataire = ?', ['b@example.org']);
            return true;
        });
        $this->resa->courriers->ecrire('a@example.org', 'Sujet a', '');
        $this->resa->courriers->ecrire('b@example.org', 'Sujet b', '');
        $this->assertSame(1, $this->resa->courriers->envoyer());
        $this->assertSame(['a@example.org'], $this->partis);
    }

    public function test_serveur_de_messagerie_en_panne(): void {
        $journal = (string) ini_set('error_log', $this->dossier . '/journal');
        $this->resa = $this->ouvrir($this->transport(false));
        $this->resa->courriers->ecrire('a@example.org', 'Sujet a', '');
        $this->assertSame(0, $this->resa->courriers->envoyer());
        $this->t += 599;
        $this->resa->courriers->envoyer();
        $this->assertCount(1, $this->partis, 'Not before ten minutes');
        $this->t += 1;
        $this->resa->courriers->envoyer();
        $this->t += 600;
        $this->resa->courriers->envoyer();
        $this->assertCount(2, $this->partis, 'Then twenty');
        for ($i = 0; $i < 60; $i++) {
            $this->t += 3600;
            $this->resa->courriers->envoyer();
        }
        $this->assertCount(62, $this->partis, 'Every hour at worst, for as long as it takes');
        $this->assertStringNotContainsString('example.org', (string) file_get_contents($this->dossier . '/journal'), 'The log holds no address');
        ini_set('error_log', $journal);
        $this->assertCount(1, $this->resa->courriers->attente(), 'The team still sees it');
        $this->t += 3600;
        $this->assertSame(1, $this->ouvrir($this->transport())->courriers->envoyer(), 'A mail server back after a week-end gets it');
        $this->resa->courriers->ecrire('b@example.org', 'Sujet b', '');
        $this->t += 7 * 86400 + 60;
        $this->resa->purger();
        $this->assertSame([], $this->resa->courriers->attente(), 'Erased after seven days');
    }

    /** The pages as on the server, but for its sendmail, replaced here by a file: nothing leaves. */
    public function test_les_pages_du_serveur_n_envoient_que_ce_qu_elles_ecrivent(): void {
        $partis = $this->dossier . '/partis';
        file_put_contents($partis, '');
        mkdir($this->dossier . '/ini');
        file_put_contents($this->dossier . '/ini/mail.ini', 'sendmail_path = "cat >> ' . $partis . '"');
        $env = ['PHP_INI_SCAN_DIR' => (string) getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . $this->dossier . '/ini', 'EDITEUR_DONNEES' => $this->dossier,
            'EDITEUR_SITE_DIR' => $this->dossier, 'EDITEUR_URL' => 'https://lefablab.fr/admin/'];
        $p = proc_open([PHP_BINARY, '-r', 'echo ini_get("sendmail_path");'], [1 => ['pipe', 'w']], $tuyaux, null, $env);
        $this->assertSame("cat >> $partis", stream_get_contents($tuyaux[1]), 'Before anything is asked of these pages');
        proc_close($p);
        $this->t = time();
        $seance = ['date' => date('Y-m-d', $this->t + 20 * 86400)];
        $this->publier(['laser' => $seance]);
        $this->resa->seances->inscrire($this->membre('Ana', [], ['adhesion_fin' => '2099-12-31']), 'laser');
        self::demarrer($env);
        $a = static fn(): array => preg_match_all('~^To: (\S+)~m', (string) file_get_contents($partis), $m) ? $m[1] : [];

        $this->assertSame(200, $this->requete('/reserver/places.php')[0]);
        $page = $this->requete('/reserver/inscription.php')[2];
        $this->assertSame([], $a(), 'What waits is left to the scheduled task');
        $fiche = ['jeton' => self::jetonDuFormulaire($page), 'prenom' => 'Bob', 'nom' => 'Test', 'email' => 'bob@example.org'];
        $this->assertStringContainsString('Regardez vos e-mails', $this->requete('/reserver/inscription.php', $fiche, 'https://lefablab.fr')[2]);
        $this->assertSame(['bob@example.org'], $a());
        // Another process is sending: the page does not wait for it.
        $verrou = fopen($this->dossier . '/' . base::FICHIER . '-envoi', 'c');
        $this->assertTrue(flock($verrou, LOCK_EX | LOCK_NB));
        $this->requete('/reserver/inscription.php', ['email' => 'cyr@example.org'] + $fiche, 'https://lefablab.fr');
        fclose($verrou);
        $this->assertSame(['bob@example.org'], $a());
        // The first visit after the agenda changed writes to the people registered, and leaves the sending as well.
        file_put_contents($this->dossier . '/reservations.json', str_replace('"confirme"', '"annule"', (string) file_get_contents($this->dossier . '/reservations.json')));
        $this->requete('/reserver/places.php');
        $this->assertSame(['bob@example.org'], $a());
        $this->assertSame(['Inscription confirmée : Initiation à la découpe laser', 'Séance annulée : Initiation à la découpe laser'], $this->courriers('Ana'));
        $this->assertCount(1, $this->courriers('Cyr'));
    }

    public function test_un_changement_refuse_n_ecrit_a_personne(): void {
        try {
            $this->resa->base->transaction(function (): void {
                $this->resa->courriers->ecrire('a@example.org', 'Sujet', '');
                throw new \RuntimeException('stop');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame([], $this->resa->courriers->attente());
    }

    public function test_rien_ne_part_d_un_ordinateur_personnel(): void {
        foreach (['http://localhost:8081/admin/', 'http://127.0.0.1/admin/', 'http://[::1]:8081/admin/', 'http://LOCALHOST/admin/'] as $local) {
            $this->assertNull(courriers::transport($local), $local);
        }
        foreach (['https://lefablab.fr/admin/', 'https://localhost.example.org/admin/'] as $serveur) {
            $this->assertNotNull(courriers::transport($serveur), $serveur);
        }
        $this->resa->courriers->ecrire('a@example.org', 'Sujet', '');
        $this->assertSame(0, $this->resa->courriers->envoyer());
        $this->assertCount(1, $this->resa->courriers->attente());
    }

    /** The server's own transport, whose sendmail is replaced here by a file: nothing leaves. */
    public function test_forme_du_courrier_sur_le_serveur(): void {
        $fichier = $this->dossier . '/courrier';
        $sendmail = 'cat > ' . $fichier;
        $code = 'if (ini_get("sendmail_path") !== ' . var_export($sendmail, true) . ') { exit(1); } require ' . var_export(__DIR__ . '/../lib/resa/courriers.php', true)
            . '; exit((courriers::transport("https://lefablab.fr/admin/"))("ana@example.org", "Créneau libéré : l’atelier\r\nBcc: eve@example.org, un sujet assez long pour deux lignes", "Bonjour Ana,\n\nÀ mardi !\n") ? 0 : 2);';
        $p = proc_open([PHP_BINARY, '-d', "sendmail_path=\"$sendmail\"", '-r', $code], [], $tuyaux);
        $this->assertSame(0, proc_close($p));
        [$entetes, $corps] = preg_split('~\r?\n\r?\n~', (string) file_get_contents($fichier), 2);
        $lignes = iconv_mime_decode_headers($entetes, 0, 'UTF-8');
        $this->assertSame('ana@example.org', $lignes['To']);
        $this->assertArrayNotHasKey('Bcc', $lignes);
        $this->assertSame('Créneau libéré : l’atelier Bcc: eve@example.org, un sujet assez long pour deux lignes', $lignes['Subject']);
        $this->assertSame('Le FabLab de Nîmes <maker@lefablab.fr>', $lignes['From']);
        $this->assertSame(['text/plain; charset=UTF-8', 'auto-generated'], [$lignes['Content-Type'], $lignes['Auto-Submitted']]);
        $this->assertDoesNotMatchRegularExpression('~[^\x00-\x7F]~', $entetes . $corps);
        $this->assertSame("Bonjour Ana,\n\nÀ mardi !", trim(str_replace("\r\n", "\n", quoted_printable_decode($corps))));
    }

    public function test_l_apercu_sur_son_ordinateur_n_execute_rien(): void {
        $this->assertTrue(courriers::local(RESERVER_URL), 'The tests run with the settings of a personal computer');
        $this->resa->courriers->ecrire('ana@example.org', '<b>Sujet</b>', "Bonjour <script>alert(1)</script>,\nhttps://lefablab.fr/reserver/machine.php?id=laser&jour=2027-01-05\nhttps://x\"onclick=\"alert(1) 'fin'");
        $html = courrier_local($this->resa, 'ANA@example.org');
        $this->assertStringContainsString('<a href="https://lefablab.fr/reserver/machine.php?id=laser&amp;jour=2027-01-05">', $html);
        $this->assertStringContainsString('<a href="https://x&quot;onclick=&quot;alert(1)">', $html);
        foreach (['<script', '<b>', '"onclick'] as $danger) {
            $this->assertStringNotContainsString($danger, $html);
        }
        $this->assertSame('', courrier_local($this->resa, 'bob@example.org'));
    }

    /** On the server the page never shows an e-mail: the one of « mot de passe oublié » holds a link that opens the account. */
    public function test_sur_le_serveur_aucune_page_ne_montre_un_courrier(): void {
        $this->resa->courriers->ecrire('ana@example.org', 'Votre lien', 'https://lefablab.fr/reserver/motdepasse.php?jeton=' . str_repeat('a', 64));
        $this->assertStringContainsString('jeton=', courrier_local($this->resa, 'ana@example.org'), 'Shown on a personal computer');
        // RESERVER_URL is a constant: another process reads the same queue with the server's address. No transport: nothing leaves.
        $code = 'require ' . var_export(__DIR__ . '/../lib/resa/outils.php', true) . '; require ' . var_export(__DIR__ . '/../lib/resa/composants.php', true)
            . '; $resa = new resa(new base(' . var_export($this->dossier, true) . '), ["transport" => null]);'
            . ' echo RESERVER_URL, "|", count($resa->courriers->attente()), "|", courrier_local($resa, "ana@example.org");';
        $p = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $tuyaux, null,
            ['EDITEUR_URL' => 'https://lefablab.fr/admin/', 'EDITEUR_DONNEES' => $this->dossier, 'PATH' => (string) getenv('PATH')]);
        $this->assertSame(['https://lefablab.fr/reserver/|1|', 0], [stream_get_contents($tuyaux[1]), proc_close($p)]);
    }
}
