<?php
// Members: accounts opened by a link, login limits, HelloAsso's memberships, what the team changes, and what is erased.
require_once __DIR__ . '/ResaOutils.php';

final class MembresTest extends ResaOutils {
    private const IP = '192.0.2.1';

    /** A member who can log in; a cheap hash, so that the tests of the limits stay quick. */
    private function connectable(string $prenom, array $plus = []): int {
        return $this->membre($prenom, [], $plus + ['hash' => password_hash(self::MDP, PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    private function connecter(string $email, string $mdp = self::MDP, string $ip = self::IP): array {
        return $this->resa->membres->connexion($email, $mdp, $ip);
    }

    private function compter(string $table): int {
        return (int) $this->resa->base->valeur("SELECT count(*) FROM $table");
    }

    // ---------- Account ----------

    public function test_rien_ne_dit_si_une_adresse_a_un_compte(): void {
        $m = $this->resa->membres;
        $this->connectable('Ana');
        $m->demander('Ana', 'Test', 'ana@example.org', '', self::IP);
        $m->demander('Bob', 'Test', 'bob@example.org', '', self::IP);
        $this->assertSame([1, 1], [count($this->courriers('Ana')), count($this->courriers('Bob'))], 'One e-mail each, on the same page');
        $m->oublie('ANA@example.org ', self::IP);
        $m->oublie('inconnu@example.org', self::IP);
        $this->assertCount(2, $this->courriers('Ana'));
        $this->assertSame([], $this->courriers('Inconnu'));
        foreach (['ana@example.org', 'bob@example.org', 'inconnu@example.org', 'pas une adresse', ''] as $email) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter($email, 'un mauvais mot de passe'));
        }
    }

    public function test_le_lien_sert_une_fois_expire_et_seule_son_empreinte_est_gardee(): void {
        $m = $this->resa->membres;
        $m->demander(' Ana  Maria ', 'Test', 'Ana@Example.org', '06 00 00 00 00', self::IP);
        $jeton = $this->jeton('Ana');
        $this->assertSame(hash('sha256', $jeton), $this->resa->base->valeur('SELECT empreinte FROM jetons'));
        $this->assertStringContainsString(self::RESERVER . "motdepasse.php?jeton=$jeton\n", $this->resa->base->valeur('SELECT corps FROM courriers'));
        $m->demander('Bob', 'Test', 'bob@example.org', '', self::IP, 'seance.php?id=laser');
        $this->assertStringContainsString('motdepasse.php?jeton=' . $this->jeton('Bob') . "&retour=seance.php%3Fid%3Dlaser\n",
            $this->resa->base->valeur('SELECT corps FROM courriers WHERE destinataire = ?', ['bob@example.org']), 'Back to what was being chosen');
        $this->assertSame('Ana Maria', $m->duLien($jeton)['prenom']);
        $this->assertNull($m->duLien(hash('sha256', $jeton)), 'What the database holds opens nothing');
        $this->refuse('12 caractères au moins', fn() => $m->choisirMotDePasse($jeton, 'court', 'court'));
        $this->refuse('pas identiques', fn() => $m->choisirMotDePasse($jeton, self::MDP, self::MDP . '.'));

        $m->oublie('ana@example.org', self::IP);
        $second = $this->jeton('Ana');
        $this->assertSame('ana@example.org', $m->choisirMotDePasse($jeton, self::MDP, self::MDP)['email']);
        foreach ([$jeton, $second] as $j) {
            $this->refuse('plus valable', fn() => $m->choisirMotDePasse($j, self::MDP, self::MDP));
        }
        $this->assertSame('Ana Maria', $this->connecter(' ANA@example.org')['prenom']);

        $m->oublie('ana@example.org', self::IP);
        $jeton = $this->jeton('Ana');
        $this->t += 7 * 86400;
        $this->assertNull($m->duLien($jeton));
        $this->refuse('plus valable', fn() => $m->choisirMotDePasse($jeton, self::MDP, self::MDP));
    }

    public function test_un_mot_de_passe_ne_dit_pas_qui_l_on_est(): void {
        $m = $this->resa->membres;
        $m->demander('Marie-Bernadette', 'Test', 'marie@example.org', '', self::IP);
        $jeton = $this->jeton('Marie');
        foreach (['marie@example.org', 'MARIE@Example.org', 'marie@example.org1', 'Marie-Bernadette Test', 'aaaaaaaaaaaaaa'] as $facile) {
            $this->refuse('ni votre adresse e-mail', fn() => $m->choisirMotDePasse($jeton, $facile, $facile));
        }
        $this->refuse('plus valable', fn() => $m->choisirMotDePasse(str_repeat('0', 64), 'marie@example.org', 'marie@example.org'));
        $this->assertSame('marie@example.org', $m->choisirMotDePasse($jeton, self::MDP, self::MDP)['email']);
    }

    public function test_un_faux_lien_ne_coute_rien_au_serveur(): void {
        $t = hrtime(true);
        password_hash(self::MDP, PASSWORD_DEFAULT);
        $un = hrtime(true) - $t;
        $t = hrtime(true);
        for ($i = 0; $i < 10; $i++) {
            $this->refuse('plus valable', fn() => $this->resa->membres->choisirMotDePasse(str_repeat((string) $i, 64), self::MDP, self::MDP));
        }
        $this->assertLessThan($un, hrtime(true) - $t, 'Ten false links take less time than one slow hash');
    }

    public function test_l_adresse_d_un_autre_ne_donne_rien(): void {
        $id = $this->connectable('Ana');
        $avant = $this->resa->membres->trouver($id);
        $this->assertNull($this->resa->membres->demander('Eve', 'Pirate', 'ana@example.org', '0600000000', self::IP));
        $this->assertSame($avant, $this->resa->membres->trouver($id), 'Neither the name, nor the password, nor the phone changes');
        $this->connecter('ana@example.org');
        // An address without an account yet: no login before its owner has used the link.
        $this->resa->membres->demander('Eve', 'Pirate', 'bob@example.org', '', self::IP);
        $this->assertNull($this->resa->membres->parEmail('bob@example.org')['hash']);
        $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('bob@example.org', ''));
        // The name travels in an e-mail to an address nobody has proved yet: it carries no link.
        foreach (['https://evil.example/', 'Gagnez sur evil.example', '<b>Eve</b>', 'eve@evil.example', "evil\u{2024}example",
            'URGENT votre compte est bloqué, appelez le 08 99 00 00 00', 'Eve 2', 'Ève !'] as $nom) {
            $this->refuse('ni adresse, ni lien', fn() => $this->resa->membres->demander($nom, 'Test', 'cyr@example.org', '', self::IP));
            $this->refuse('ni adresse, ni lien', fn() => $this->resa->membres->demander('Eve', $nom, 'cyr@example.org', '', self::IP));
        }
        $this->resa->membres->demander('J.-P.', "O'Neill-D’Arc", 'cyr@example.org', '', self::IP);
        $this->resa->membres->demander("Zoe\u{308} Łucja", str_repeat('é', membres::MAX_NOM), 'fay@example.org', '', self::IP);
        $this->refuse('Trop long', fn() => $this->resa->membres->demander(str_repeat('é', membres::MAX_PRENOM + 1), 'Test', 'gil@example.org', '', self::IP));
        $this->refuse('Trop long', fn() => $this->resa->membres->demander('Gil', str_repeat('é', membres::MAX_NOM + 1), 'gil@example.org', '', self::IP));
        $this->refuse('Indiquez le prénom', fn() => $this->resa->membres->demander(" \n", 'Test', 'dan@example.org', '', self::IP));
        foreach (["dan@example.org\nBcc: x@example.org", 'x?bcc=evil@example.org', 'x&cc=evil@example.org', 'x%0abcc@example.org', '"x y"@example.org'] as $email) {
            $this->refuse('Adresse e-mail refusée', fn() => $this->resa->membres->demander('Dan', 'Test', $email, '', self::IP));
        }
        $this->resa->membres->demander('Dan', 'Test', "d.a-n_o'neill+fablab@example.org", '', self::IP);
    }

    public function test_tant_que_le_lien_n_a_pas_servi_la_derniere_demande_compte(): void {
        $m = $this->resa->membres;
        $this->importer(['01/12/2026;Validé;Curie;Marie;;;marie@example.org', '02/12/2026;Validé;Curie;Pierre;;;pierre@example.org']);
        $m->demander('Mari', 'Curie', 'marie@example.org', '06 00 00 00 00', self::IP);
        $this->assertNull($m->parEmail('marie@example.org')['adhesion_fin']);
        $m->demander('Marie', 'Curie', 'marie@example.org', '', self::IP);
        $marie = $m->parEmail('marie@example.org');
        $this->assertSame(['Marie', '', '2027-11-30'], [$marie['prenom'], $marie['telephone'], $marie['adhesion_fin']]);
        $this->assertStringContainsString('Bonjour Marie,', $this->resa->base->valeur('SELECT corps FROM courriers ORDER BY id DESC'));
        // Once in, the member corrects the name alone.
        $m->demander('Pier', 'Curie', 'pierre@example.org', '', self::IP);
        $id = $m->choisirMotDePasse($this->jeton('Pierre'), self::MDP, self::MDP)['id'];
        $m->modifier($id, 'Pierre', 'Curie', '');
        $this->assertSame('2027-12-01', $m->trouver($id)['adhesion_fin']);
        $this->assertSame(0, $this->compter('adhesions'), 'Neither waits any more');
    }

    /** Anybody can type a member's address: what is noted on a sheet stays under the name it was noted for. */
    public function test_une_demande_ne_renomme_pas_une_fiche_deja_remplie(): void {
        $m = $this->resa->membres;
        $fiche = static fn(array $membre): array => [$membre['prenom'], $membre['nom'], $membre['telephone'], $membre['adhesion_fin']];
        $attend = '02/01/2027;Validé;Pirate;Eve;;;%s@example.org';
        $notes = [
            'adhesion' => fn(int $id) => $m->enregistrer($id, ['adhesion_fin' => '2027-06-30'] + $m->trouver($id)),
            'formation' => fn(int $id) => $m->habiliter($id, ['decoupe-laser'], 'Équipe'),
            'structure' => fn(int $id) => $m->enregistrer($id, ['structure' => 'Atelier Vert', 'adhesion_fin' => ''] + $m->trouver($id)),
            'gratuit' => fn(int $id) => $m->enregistrer($id, ['gratuit' => '1', 'adhesion_fin' => ''] + $m->trouver($id)),
            'suspendu' => fn(int $id) => $m->enregistrer($id, ['suspendu' => '1', 'adhesion_fin' => ''] + $m->trouver($id)),
            'forfait' => fn(int $id) => $this->resa->reglements->ajouterForfait($m->trouver($id), 'laser', 10, '2027-01-01', '', false, 'Équipe'),
            'inscription' => fn(int $id) => $this->resa->seances->inscrire($id, 'ouvert'),
        ];
        $this->publier(['ouvert' => ['membres' => false, 'code' => '']]);
        $i = 0;
        foreach ($notes as $quoi => $noter) {
            $id = $m->inviter('Ana', 'Test', "$quoi@example.org", '04 66 00 00 02');
            $noter($id);
            $this->importer([sprintf($attend, $quoi)]);
            $avant = $fiche($m->trouver($id));
            $m->demander('Eve', 'Pirate', "$quoi@example.org", '06 99 99 99 98', '198.51.100.' . ++$i);
            $this->assertSame($avant, $fiche($m->trouver($id)), $quoi);
            $this->assertStringStartsWith('Bonjour Ana,', $this->resa->base->valeur('SELECT corps FROM courriers ORDER BY id DESC'), 'The link still leaves');
        }
        $this->assertSame(count($notes), $this->compter('adhesions'), 'Eve’s own still waits');
        // The same for an account asked for online, once its membership is found.
        $this->importer(['01/12/2026;Validé;Curie;Marie;;;marie@example.org']);
        $m->demander('Marie', 'Curie', 'marie@example.org', '', self::IP);
        $m->demander('Eve', 'Pirate', 'marie@example.org', '06 99 99 99 98', self::IP);
        $this->assertSame(['Marie', 'Curie', '', '2027-11-30'], $fiche($m->parEmail('marie@example.org')));
    }

    public function test_numero_de_telephone(): void {
        $m = $this->resa->membres;
        $id = $this->membre('Ana');
        foreach (['', '06 00 00 00 00', '0600000000', '06.00.00.00.00', '04-66-00-00-00', '+33 (0)6 00 00 00 00', '+33600000000'] as $numero) {
            $m->modifier($id, 'Ana', 'Test', " $numero ");
            $this->assertSame($numero, $m->trouver($id)['telephone']);
        }
        // Marks nobody sees, that some address books copy around a number.
        $m->modifier($id, 'Ana', 'Test', "\u{202d}+33 6 00 00 00 00\u{202c}");
        $this->assertSame('+33 6 00 00 00 00', $m->trouver($id)['telephone']);
        $m->modifier($id, 'Ana', 'Test', '+33600000000');
        foreach (['pas de téléphone', '06', '06 12 (après 18 h)', '()', '<b>0600000000</b>', '=1+0600000000', '06+00000000', '0600000000000000'] as $faux) {
            $refus = fn(\Closure $faire) => $this->refuse('Numéro de téléphone refusé : des chiffres seulement, par exemple 06 00 00 00 00.', $faire);
            $refus(fn() => $m->modifier($id, 'Ana', 'Test', $faux));
            $refus(fn() => $m->demander('Bob', 'Test', 'bob@example.org', $faux, self::IP));
            $refus(fn() => $m->inviter('Bob', 'Test', 'bob@example.org', $faux));
            $refus(fn() => $m->enregistrer($id, ['telephone' => $faux] + $m->trouver($id)));
        }
        $this->assertSame('+33600000000', $m->trouver($id)['telephone']);
    }

    public function test_limites_des_connexions(): void {
        $this->connectable('Ana');
        for ($i = 0; $i < 4; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('ana@example.org', 'mauvais'));
        }
        $this->connecter('ana@example.org');
        $this->assertSame(4, $this->compter('essais') / 2, 'A success gives its own try back, and forgets the pair');
        for ($i = 0; $i < 5; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('ana@example.org', 'mauvais'));
        }
        $this->refuse('Trop d’essais', fn() => $this->connecter('ana@example.org'));
        $this->assertSame('Ana', $this->connecter('ana@example.org', self::MDP, '192.0.2.2')['prenom'], 'Her other connection is not locked');
        $this->t += 899;
        $this->refuse('Trop d’essais', fn() => $this->connecter('ana@example.org'));
        $this->t += 2;
        $this->connecter('ana@example.org');
        foreach ($this->resa->base->lire('SELECT cle FROM essais') as ['cle' => $cle]) {
            $this->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $cle, 'Only a keyed hash of the address');
        }
    }

    public function test_limites_par_connexion_et_par_adresse(): void {
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $p) {
            $this->connectable($p);
        }
        for ($i = 0; $i < 30; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('ABCDEF'[intdiv($i, 5)] . '@example.org', 'mauvais'));
        }
        $this->refuse('Trop d’essais', fn() => $this->connecter('g@example.org'));
        for ($i = 0; $i < 30; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('g@example.org', 'mauvais', "198.51.100.$i"));
        }
        $this->refuse('Trop d’essais', fn() => $this->connecter('g@example.org', self::MDP, '203.0.113.1'));
    }

    public function test_un_appareil_deja_connecte_n_est_pas_bloque_par_les_essais_des_autres(): void {
        $m = $this->resa->membres;
        $this->connectable('Ana');
        $this->connectable('Bob');
        $appareil = $m->appareil('ana@example.org');
        for ($i = 0; $i < 30; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('ana@example.org', 'mauvais', "198.51.100.$i"));
        }
        foreach (['', $m->appareil('bob@example.org'), $this->t . '.' . str_repeat('0', 64)] as $autre) {
            $this->refuse('Trop d’essais', fn() => $m->connexion('ana@example.org', self::MDP, self::IP, $autre));
        }
        $this->assertSame('Ana', $m->connexion(' ANA@example.org', self::MDP, self::IP, $appareil)['prenom']);
        // Its own limit, through whichever connection.
        for ($i = 0; $i < 30; $i++) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $m->connexion('ana@example.org', 'mauvais', "203.0.113.$i", $appareil));
        }
        $this->refuse('Trop d’essais', fn() => $m->connexion('ana@example.org', self::MDP, self::IP, $appareil));

        for ($i = 0; $i < 3; $i++) {
            $m->oublie('ana@example.org', "198.51.100.$i");
        }
        $this->refuse('Trop de demandes', fn() => $m->oublie('ana@example.org', self::IP));
        for ($i = 0; $i < 3; $i++) {
            $m->oublie('ana@example.org', self::IP, $appareil);
        }
        $this->refuse('Trop de demandes', fn() => $m->oublie('ana@example.org', self::IP, $appareil));
        $this->t += comptes::APPAREIL_SECONDES + 1;
        for ($i = 0; $i < 3; $i++) {
            $m->oublie('ana@example.org', "198.51.100.$i");
        }
        $this->refuse('Trop de demandes', fn() => $m->oublie('ana@example.org', self::IP, $appareil));
    }

    public function test_soixante_demandes_par_heure_pour_tout_le_monde(): void {
        $m = $this->resa->membres;
        for ($i = 0; $i < 60; $i++) {
            $this->assertFalse($m->demandesBloquees());
            $i % 2 ? $m->oublie("m$i@example.org", "198.51.100.$i") : $m->demander('Eve', 'Test', "m$i@example.org", '', "198.51.100.$i");
        }
        $this->refuse('Trop de demandes', fn() => $m->demander('Ana', 'Test', 'ana@example.org', '', self::IP));
        $this->refuse('Trop de demandes', fn() => $m->oublie('ana@example.org', self::IP));
        $this->assertTrue($m->demandesBloquees(), 'What the team is told');
        $m->inviter('Ana', 'Test', 'ana@example.org', '');  // the team is not held back
        $this->t += 3599;
        $this->refuse('Trop de demandes', fn() => $m->oublie('ana@example.org', self::IP));
        $this->assertTrue($m->demandesBloquees());
        $this->t += 2;
        $this->assertFalse($m->demandesBloquees());
        $m->oublie('ana@example.org', self::IP);
    }

    public function test_trente_actions_par_heure_et_par_membre(): void {
        $m = $this->resa->membres;
        [$ana, $bob] = [$this->membre('Ana'), $this->membre('Bob')];
        for ($i = 0; $i < 30; $i++) {
            $m->freiner($ana);
        }
        $this->refuse('Trop de changements en peu de temps', fn() => $m->freiner($ana));
        $m->freiner($bob);
        $this->t += 3599;
        $this->refuse('Trop de changements en peu de temps', fn() => $m->freiner($ana));
        $this->t += 2;
        $m->freiner($ana);
    }

    public function test_limites_des_demandes_de_lien(): void {
        $m = $this->resa->membres;
        for ($i = 0; $i < 3; $i++) {
            $m->oublie('ana@example.org', "198.51.100.$i");
        }
        $this->refuse('Trop de demandes', fn() => $m->demander('Ana', 'Test', 'ana@example.org', '', '198.51.100.9'));
        for ($i = 0; $i < 10; $i++) {
            $m->oublie("m$i@example.org", self::IP);
        }
        $this->refuse('Trop de demandes', fn() => $m->oublie('autre@example.org', self::IP));
        $this->t += 3599;
        $this->refuse('Trop de demandes', fn() => $m->demander('Ana', 'Test', 'ana@example.org', '', '198.51.100.9'));
        $this->refuse('Trop de demandes', fn() => $m->oublie('autre@example.org', self::IP));
        $this->t += 2;
        $m->demander('Ana', 'Test', 'ana@example.org', '', self::IP);
    }

    public function test_l_equipe_ouvre_un_compte_sans_jamais_choisir_le_mot_de_passe(): void {
        $m = $this->resa->membres;
        $id = $m->inviter('Ana', 'Test', 'ana@example.org', '');
        $this->assertNull($m->trouver($id)['hash']);
        $this->refuse('déjà un compte', fn() => $m->inviter('Ana', 'Autre', 'ANA@example.org', ''));
        $lien = $this->jeton('Ana');
        $bob = $this->connectable('Bob');
        $hash = $m->trouver($bob)['hash'];
        $champs = ['prenom' => 'Ana', 'nom' => 'Test', 'email' => 'ana@example.org', 'hash' => 'x', 'mot_de_passe' => 'x',
            'adhesion_fin' => '2027-06-30', 'gratuit' => '1', 'structure' => ' Atelier  Vert '];
        $m->enregistrer($id, $champs);
        $m->enregistrer($bob, ['prenom' => 'Bob', 'email' => 'bob@example.org', 'structure' => 'atelier vert'] + $champs);
        $ana = $m->trouver($id);
        $this->assertSame([null, '2027-06-30', 1, 0, 'Atelier Vert'], [$ana['hash'], $ana['adhesion_fin'], $ana['gratuit'], $ana['suspendu'], $ana['structure']]);
        $this->assertSame([$hash, $ana['structure_id']], [$m->trouver($bob)['hash'], $m->trouver($bob)['structure_id']]);
        $this->refuse('celle d’un autre compte', fn() => $m->enregistrer($bob, ['email' => 'Ana@example.org'] + $champs));
        $this->refuse('Date de fin', fn() => $m->enregistrer($id, ['adhesion_fin' => '2027-02-30'] + $champs));

        // Another address: a link already sent to the old one no longer opens the account.
        $this->assertNotNull($m->duLien($lien));
        $m->enregistrer($id, ['email' => 'ana.test@example.org'] + $champs);
        $this->assertNull($m->duLien($lien));
        $this->assertNotNull($m->duLien($this->jeton('Ana.Test')), 'A new one leaves for the new address');
    }

    public function test_une_autre_adresse_coupe_l_acces_de_l_ancienne(): void {
        $m = $this->resa->membres;
        $id = $this->connectable('Bob', ['adhesion_fin' => null]);
        $bob = ['adhesion_fin' => ''] + $m->trouver($id);
        $this->assertFalse($m->enregistrer($id, ['email' => 'BOB@example.org'] + $bob), 'The same address in capitals');
        $this->assertSame([[], $bob['hash']], [$this->courriers('Bob'), $m->trouver($id)['hash']]);

        $this->assertTrue($m->enregistrer($id, ['email' => 'robert@example.org'] + $bob));
        foreach (['bob@example.org', 'robert@example.org'] as $email) {
            $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter($email));
        }
        $this->assertSame([[], ['Votre nouvelle adresse de connexion au FabLab']], [$this->courriers('Bob'), $this->courriers('Robert')]);
        $texte = $this->resa->base->valeur("SELECT corps FROM courriers WHERE destinataire = 'robert@example.org'");
        $this->assertStringContainsString('L’ancien mot de passe ne sert plus', $texte);
        $this->assertStringNotContainsString('rien ne change', $texte);
        $this->resa->base->regler('factice', '');  // Made again, as after an update of PHP.
        $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('inconnu@example.org'));
        $this->assertTrue($m->sansMotDePasse($m->trouver($id)), 'The team reads it on the sheet');

        // The link was never used: the account had been opened, so the daily clean-up leaves it alone.
        $jeton = $this->jeton('Robert');
        $this->t += 31 * 86400;
        $this->resa->purger();
        $this->assertNotNull($m->trouver($id));
        $this->t -= 31 * 86400;
        $m->oublie('robert@example.org', self::IP);
        $this->assertNotSame($jeton, $this->jeton('Robert'));
        $m->choisirMotDePasse($this->jeton('Robert'), self::MDP, self::MDP);
        $this->assertSame($id, $this->connecter('robert@example.org')['id']);
        $this->assertFalse($m->sansMotDePasse($m->trouver($id)));
    }

    public function test_un_mot_de_passe_remplace_pendant_la_connexion_n_ouvre_rien(): void {
        $id = $this->connectable('Bob');
        // Another request changes the password between its check and the end of the login.
        $this->resa->base->ecrire("CREATE TEMP TRIGGER pendant AFTER DELETE ON essais BEGIN UPDATE membres SET hash = 'autre' WHERE id = $id; END");
        $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('bob@example.org'));
    }

    public function test_une_connexion_ne_fait_pas_refuser_la_fiche_que_l_equipe_enregistre(): void {
        $m = $this->resa->membres;
        $id = $this->connectable('Bob');
        $lue = $m->trouver($id);
        $this->t += 60;
        $m->oublie('bob@example.org', self::IP);
        $m->choisirMotDePasse($this->jeton('Bob'), self::MDP, self::MDP);
        $this->connecter('bob@example.org');
        $m->enregistrer($id, ['telephone' => '06 00 00 00 00'] + $lue, resa_empreinte($lue));
        $this->assertSame('06 00 00 00 00', $m->trouver($id)['telephone']);
    }

    public function test_une_fiche_changee_entre_temps_n_est_pas_ecrasee(): void {
        $m = $this->resa->membres;
        $id = $this->membre('Ana', [], ['adhesion_fin' => null]);
        $lue = $m->trouver($id);
        $this->importer(['02/01/2027;Validé;Test;Ana;;;ana@example.org']);
        $this->refuse('a changé entre-temps', fn() => $m->enregistrer($id, ['telephone' => '06 00 00 00 00'] + $lue, resa_empreinte($lue)));
        $this->assertSame('2028-01-01', $this->fin('Ana'));
        $lue = $m->trouver($id);
        $m->enregistrer($id, ['telephone' => '06 00 00 00 00'] + $lue, resa_empreinte($lue));
        $this->assertSame(['06 00 00 00 00', '2028-01-01'], [$m->trouver($id)['telephone'], $this->fin('Ana')]);
    }

    public function test_recherche_et_formations_validees(): void {
        $m = $this->resa->membres;
        $id = $this->membre('Élodie', ['decoupe-laser'], ['email' => 'elo@example.org', 'nom' => 'D’Arc']);
        $this->membre('Bob', [], ['adhesion_fin' => '2027-01-03']);
        $noms = static fn(array $l): array => array_column($l, 'prenom');
        foreach (['elodie', 'ARC élo', "d'arc", 'elo@example.org', 'd’arc'] as $q) {
            $this->assertSame(['Élodie'], $noms($m->liste($q)), $q);
        }
        $this->assertSame([], $m->liste('elodie bob'));
        $this->assertSame([['Élodie'], []], [$noms($m->liste('laser')), $m->liste('couture')], 'By a training validated');
        $this->membre('Ivan', [], ['nom' => 'Kovač']);
        $this->membre('Ayşe', [], ['nom' => 'Şahin', 'email' => 'ayse@example.org']);
        $this->assertSame([['Ivan'], ['Ayşe']], [$noms($m->liste('kovac ivan')), $noms($m->liste('ayse sahin'))]);
        foreach (['Élodie D’Arc' => 'elodie d arc', 'Łukasz Wójcik' => 'lukasz wojcik', 'İpek Doğan-Yıldız' => 'ipek dogan yildiz', 'Dvořák' => 'dvorak', 'Đorđe Šimić' => 'dorde simic',
            'Strauß' => 'strauss', 'Ørsted' => 'orsted', 'Æsop Œuvre' => 'aesop oeuvre', 'Őri Żak' => 'ori zak', 'Ștefan Țăranu' => 'stefan taranu'] as $nom => $attendu) {
            $this->assertSame($attendu, membres::simple($nom));
        }
        $this->assertSame([['Élodie', 'Ivan', 'Ayşe'], ['Bob']], [$noms($m->liste('', 'ajour')), $noms($m->liste('', 'expiree'))]);
        $this->allerA('2027-01-20 10:00');
        $m->habiliter($id, ['decoupe-laser', 'cnc-bois', 'inconnue'], 'Autre');
        $this->assertSame([['cnc-bois', '2027-01-20', 'Autre'], ['decoupe-laser', '2027-01-04', 'Équipe']],
            array_map(static fn(array $h): array => [$h['id'], $h['date'], $h['par']], $m->habilitations($id)));
        $m->habiliter($id, ['cnc-bois'], 'Autre', true);
        $this->assertSame(['cnc-bois'], array_column($m->habilitations($id), 'id'));
    }

    // ---------- HelloAsso ----------

    private function importer(array $lignes, string $entetes = 'Date;Statut;Nom adhérent;Prénom adhérent;Nom payeur;Prénom payeur;Email payeur'): array {
        return array_values(array_diff_key($this->importerTout($lignes, $entetes), ['autres' => 0]));
    }

    private function importerTout(array $lignes, string $entetes = 'Date;Statut;Nom adhérent;Prénom adhérent;Nom payeur;Prénom payeur;Email payeur'): array {
        return $this->resa->membres->importerAdhesions($entetes . "\n" . implode("\n", $lignes) . "\n");
    }

    private function fin(string $prenom): ?string {
        return $this->resa->base->valeur('SELECT adhesion_fin FROM membres WHERE prenom = ?', [$prenom]);
    }

    public function test_import_l_adherent_plutot_que_le_payeur(): void {
        $this->membre('Ana', [], ['adhesion_fin' => null, 'nom' => 'D’Arc']);
        $this->assertSame([3, 1, 2, 0], $this->importer(["12/12/2026 14:32;Validé;D'ARC;ana;Durand;Paul;ANA@example.org",
            '02/01/2027;Validé;Durand;Zoé;Durand;Paul;paul@example.org', '03/01/2027;Validé;Durand;Paul;Durand;Paul;paul@example.org']));
        $this->assertSame('2027-12-11', $this->fin('Ana'));
        // One address paid for two people: the account that opens gets the membership of its own name.
        $this->resa->membres->demander('Zoe', 'DURAND', 'paul@example.org', '', self::IP);
        $this->assertSame('2028-01-01', $this->fin('Zoe'));
        // Nobody else gets one by knowing the address of a member.
        $this->resa->membres->supprimer($this->resa->membres->parEmail('paul@example.org')['id']);
        $this->importer(['02/01/2027;Validé;Durand;Zoé;Durand;Paul;paul@example.org']);
        $this->resa->membres->demander('Eve', 'Pirate', 'paul@example.org', '', self::IP);
        $this->assertNull($this->fin('Eve'));
    }

    public function test_import_ne_raccourcit_jamais_et_ignore_les_remboursements(): void {
        $this->membre('Ana', [], ['adhesion_fin' => '2027-11-30']);
        $this->membre('Bob', [], ['adhesion_fin' => null]);
        $this->assertSame([7, 1, 2, 4], $this->importer(['01/06/2026;Validé;Test;Ana;;;ana@example.org', '01/12/2026;Remboursé;Test;Bob;;;bob@example.org',
            '01/12/2026;Refusé;Test;Bob;;;bob@example.org', '31/02/2027;Validé;Test;Bob;;;bob@example.org', '01/12/2026;Validé;Test;Bob;;;',
            '01/12/2026;Validé;Test;Cyr;;;cyr@example.org', '01/06/2026;Validé;Test;Cyr;;;cyr@example.org', '', ';;;;;;']));
        $this->assertSame(['2027-11-30', null], [$this->fin('Ana'), $this->fin('Bob')]);
        $this->assertSame([['email' => 'cyr@example.org', 'personne' => 'cyr test', 'fin' => '2027-11-30']], $this->resa->base->lire('SELECT * FROM adhesions'));
        $this->importer(['15/12/2026;Validé;Test;Ana;;;ana@example.org']);
        $this->assertSame('2027-12-14', $this->fin('Ana'));
        // A day to come is a mistake (day and month exchanged): not a membership already paid.
        $this->assertSame([2, 1, 0, 1], $this->importer(['05/01/2027;Validé;Test;Ana;;;ana@example.org', '04/01/2027;Validé;Test;Bob;;;bob@example.org']));
        $this->assertSame(['2027-12-14', '2028-01-03'], [$this->fin('Ana'), $this->fin('Bob')]);
    }

    public function test_import_d_un_nom_ecrit_sans_ses_accents(): void {
        $this->membre('Ivan', [], ['nom' => 'Kovač', 'adhesion_fin' => null]);
        $this->assertSame([1, 1, 0, 0], $this->importer(['02/01/2027;Validé;Kovac;Ivan;;;ivan@example.org']));
        $this->assertSame('2028-01-01', $this->fin('Ivan'));
    }

    public function test_import_nomme_les_comptes_qui_portent_un_autre_nom(): void {
        $m = $this->resa->membres;
        $jp = $this->membre('JP', [], ['nom' => 'Dupont', 'adhesion_fin' => null]);
        $ana = $this->membre('Ana', [], ['adhesion_fin' => null]);
        $lignes = ['02/01/2027;Validé;DUPONT;Jean-Pierre;;;jp@example.org', '01/12/2025;Validé;Dupont;jean pierre;;;JP@example.org',
            '02/01/2027;Validé;Test;Ana;;;ana@example.org', '02/01/2027;Validé;Test;Cyr;;;cyr@example.org'];
        $bilan = $this->importerTout($lignes);
        $this->assertSame([1, 3], [$bilan['membres'], $bilan['attente']]);
        $this->assertSame([['id' => $jp, 'compte' => 'JP Dupont', 'fichier' => 'jean pierre Dupont', 'fin' => '2028-01-01']], $bilan['autres']);
        $this->assertNull($m->trouver($jp)['adhesion_fin']);
        // The team corrects the name: the membership that waited is found, and nothing is left to name.
        $champs = ['prenom' => 'Jean-Pierre', 'adhesion_fin' => ''] + $m->trouver($jp);
        $m->enregistrer($jp, $champs);
        $this->assertSame('2028-01-01', $m->trouver($jp)['adhesion_fin']);
        // A date corrected by hand stays: nothing waits any more.
        $m->enregistrer($jp, ['adhesion_fin' => '2027-06-30'] + $champs);
        $m->enregistrer($ana, ['adhesion_fin' => ''] + $m->trouver($ana));
        $this->assertSame(['2027-06-30', null], [$m->trouver($jp)['adhesion_fin'], $m->trouver($ana)['adhesion_fin']]);
        $this->assertSame([], $this->importerTout($lignes)['autres']);
        // The right name, then the right address.
        $id = $m->inviter('Cyr', 'Test', 'cyr.test@example.org', '');
        $m->enregistrer($id, ['email' => 'cyr@example.org', 'adhesion_fin' => ''] + $m->trouver($id));
        $this->assertSame('2028-01-01', $m->trouver($id)['adhesion_fin']);
    }

    public function test_import_separateurs_encodages_et_colonnes(): void {
        $utf8 = "Référence,Nom,Prénom,E-mail,Date de la commande,Statut\n1,\"Test, fils\",Zoé,zoe@example.org,2027-01-02T10:00:00,Validé\n";
        foreach ([$utf8, "\u{feff}$utf8", mb_convert_encoding($utf8, 'Windows-1252', 'UTF-8'), str_replace(',', ';', str_replace('Test, fils', 'Test fils', $utf8)),
            str_replace("\n", "\r\n", $utf8)] as $i => $csv) {
            $this->resa->base->ecrire('DELETE FROM adhesions');
            $this->assertSame(['lignes' => 1, 'membres' => 0, 'attente' => 1, 'ignorees' => 0, 'autres' => []], $this->resa->membres->importerAdhesions($csv), "Fichier $i");
            $this->assertSame([['email' => 'zoe@example.org', 'personne' => 'fils test zoe', 'fin' => '2028-01-01']], $this->resa->base->lire('SELECT * FROM adhesions'));
        }
        foreach (['', "Nom;Prénom;Date\nTest;Zoé;02/01/2027", 'n’importe quoi'] as $mauvais) {
            $this->refuse('Fichier refusé', fn() => $this->resa->membres->importerAdhesions($mauvais));
        }
    }

    public function test_une_adhesion_dure_un_an_de_date_a_date(): void {
        $this->assertSame(['2028-01-04', '2029-02-28', '2028-02-27'],
            array_map(membres::finAdhesion(...), ['2027-01-05', '2028-03-01', '2027-02-28']));
        $membre = ['adhesion_fin' => '2027-01-05'];
        $this->assertTrue(membres::aJour($membre, '2027-01-05 23:30'));
        $this->assertFalse(membres::aJour($membre, '2027-01-06'));
        $this->assertFalse(membres::aJour(['adhesion_fin' => null], '2027-01-05'));
    }

    // ---------- Personal data ----------

    public function test_menage_de_chaque_jour(): void {
        $b = $this->resa->base;
        $vieux = ['cree' => '2023-06-01 10:00', 'vu' => '2024-01-03 10:00', 'hash' => 'x'];
        $jamais = ['cree' => '2026-12-05 08:59', 'adhesion_fin' => null];
        $this->membre('Parti', [], ['adhesion_fin' => '2024-01-03'] + $vieux);
        $this->membre('Sansadhesion', [], ['adhesion_fin' => null] + $vieux);
        $this->membre('Adherent', [], ['adhesion_fin' => '2024-01-04'] + $vieux);
        $this->membre('Revenu', [], ['vu' => '2024-01-04 10:00', 'adhesion_fin' => null] + $vieux);
        $venu = $this->membre('Venu', [], ['adhesion_fin' => null] + $vieux);
        $b->inserer('reservations', ['membre_id' => $venu, 'machine_id' => 'laser', 'debut' => '2024-01-04 10:00', 'fin' => '2024-01-04 11:00', 'cree' => '2024-01-01 10:00']);
        // Registered by the team at a session open to everybody: never logged in, no membership.
        $seance = $this->membre('Seance', [], ['adhesion_fin' => null] + $vieux);
        $b->inserer('seances', ['id' => 'atelier', 'titre' => 'Atelier', 'debut' => '2026-06-01 10:00', 'fin' => '2026-06-01 12:00']);
        $b->inserer('inscriptions', ['seance_id' => 'atelier', 'membre_id' => $seance, 'etat' => 'inscrit', 'rang' => 1, 'cree' => '2026-05-01 10:00']);
        $this->membre('Jamais', [], $jamais);
        $this->membre('Recent', [], ['cree' => '2026-12-05 09:01'] + $jamais);
        $this->membre('Forme', ['decoupe-laser'], $jamais);
        $heures = $this->membre('Heures', [], $jamais);
        $this->resa->reglements->ajouterForfait($this->resa->membres->trouver($heures), 'laser', 10, '2026-12-04', '', false, 'Équipe');
        $lien = $this->membre('Lien', [], $jamais);
        $this->resa->membres->renvoyerLien($lien);
        $b->inserer('alertes', ['membre_id' => $venu, 'machine_id' => 'laser', 'debut' => '2027-01-03 10:00']);
        $b->inserer('alertes', ['membre_id' => $venu, 'machine_id' => 'laser', 'debut' => '2027-01-05 10:00']);
        $b->inserer('adhesions', ['email' => 'x@example.org', 'personne' => 'x', 'fin' => '2024-01-03']);
        $b->inserer('adhesions', ['email' => 'y@example.org', 'personne' => 'y', 'fin' => '2024-01-04']);
        $b->inserer('courriers', ['destinataire' => 'x@example.org', 'sujet' => 'x', 'corps' => 'x', 'cree' => '2026-12-28 08:59']);
        $b->inserer('essais', ['cle' => 'x', 't' => $this->t - 3600]);
        $b->inserer('essais', ['cle' => 'y', 't' => $this->t - 3599]);

        $this->resa->purger();
        $this->assertSame(['Adherent', 'Forme', 'Heures', 'Lien', 'Recent', 'Revenu', 'Seance', 'Venu'],
            array_column($b->lire('SELECT prenom FROM membres ORDER BY prenom'), 'prenom'));
        $this->assertSame([1, 1, 1, 1, 1], array_map(fn(string $t): int => $this->compter($t), ['alertes', 'adhesions', 'courriers', 'essais', 'jetons']));
        $this->t += 8 * 86400;
        $this->resa->purger();
        $this->assertNull($this->resa->membres->trouver($lien), 'Its link has expired, unused');
    }

    public function test_effacement_sans_rien_laisser(): void {
        $ana = $this->connectable('Ana');
        $bob = $this->membre('Bob', ['decoupe-laser']);
        $this->resa->membres->habiliter($ana, ['decoupe-laser'], 'Équipe');
        $this->publier(['laser' => ['places' => 1]]);
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->reserver($bob, 'laser', '16:00', '17:00');
        $this->resa->planning->prevenir($bob, 'laser', self::MARDI . ' 14:00');
        $this->resa->planning->prevenir($ana, 'laser', self::MARDI . ' 16:00');
        $this->resa->seances->inscrire($ana, 'laser');
        $this->resa->seances->inscrire($bob, 'laser', true);
        $this->resa->membres->renvoyerLien($ana);
        $this->resa->base->inserer('adhesions', ['email' => 'ana@example.org', 'personne' => 'ana test', 'fin' => '2027-01-01']);
        $this->resa->reglements->ajouterForfait($this->resa->membres->trouver($ana), 'laser', 10, '2027-01-01', '', false, 'Équipe');
        $this->refuse(membres::MESSAGE_ECHEC, fn() => $this->connecter('ana@example.org', 'mauvais'));

        $this->resa->supprimerMembre($ana);
        $this->assertContains('Créneau libéré : Découpe laser 160 W, ' . resa_jour(self::MARDI), $this->courriers('Bob'));
        $this->assertSame('inscrit', $this->resa->seances->inscription('laser', $bob)['etat']);
        foreach (array_column($this->resa->base->lire('SELECT name FROM sqlite_master WHERE type = ?', ['table']), 'name') as $table) {
            $lignes = $this->resa->base->lire("SELECT * FROM $table");
            $this->assertStringNotContainsStringIgnoringCase('ana@example.org', (string) json_encode($lignes, JSON_UNESCAPED_SLASHES), $table);
            $this->assertNotContains($ana, array_column($lignes, 'membre_id'), $table);
        }
        // Nor in the files themselves, once the database is closed.
        unset($this->resa);
        gc_collect_cycles();
        foreach (glob($this->dossier . '/' . base::FICHIER . '*') as $fichier) {
            $this->assertStringNotContainsString('ana@example.org', (string) file_get_contents($fichier), basename($fichier));
        }
    }

    public function test_un_membre_ne_part_pas_seul_avec_une_dette(): void {
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $id = $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->allerA('2027-01-05 16:00');
        $this->refuse('à régler', fn() => $this->resa->supprimerMembre($ana));
        $this->resa->reglements->regler($id, 'regle');
        $this->resa->supprimerMembre($ana);
        $this->assertNull($this->resa->membres->trouver($ana));
        $this->refuse('introuvable', fn() => $this->resa->supprimerMembre($ana, true));
    }

    public function test_copie_complete_de_ses_donnees_sans_secret(): void {
        $ana = $this->connectable('Ana', ['telephone' => '06 00 00 00 00']);
        $this->resa->membres->habiliter($ana, ['decoupe-laser'], 'Équipe');
        $this->publier(['laser' => []]);
        $this->reserver($ana, 'laser', '14:00', '15:00');
        $this->reserver($this->membre('Bob', ['decoupe-laser']), 'laser', '16:00', '17:00');
        $this->resa->planning->prevenir($ana, 'laser', self::MARDI . ' 16:00');
        $this->resa->seances->inscrire($ana, 'laser');
        $this->resa->membres->renvoyerLien($ana);
        $this->resa->reglements->ajouterForfait($this->resa->membres->trouver($ana), 'laser', 10, '2027-01-01', '', false, 'Équipe');
        $this->importer(['02/01/2027;Validé;Test;Zoé;Test;Ana;ana@example.org']);
        $copie = $this->resa->membres->exporter($ana);
        $this->assertSame(['ana@example.org', '06 00 00 00 00'], [$copie['compte']['email'], $copie['compte']['telephone']]);
        unset($copie['compte']);
        $this->assertSame(['formations' => 1, 'reservations' => 1, 'inscriptions' => 1, 'forfaits' => 1, 'alertes' => 1, 'adhesions' => 1], array_map(count(...), $copie));
        $texte = (string) json_encode($this->resa->membres->exporter($ana));
        $this->assertStringNotContainsString((string) json_encode($this->resa->membres->trouver($ana)['hash']), $texte);
        $this->assertStringNotContainsString($this->resa->base->valeur('SELECT empreinte FROM jetons'), $texte);
        $this->assertStringNotContainsStringIgnoringCase('bob', $texte);
    }

    public function test_l_equipe_suspend_un_compte_depuis_sa_fiche(): void {
        $m = $this->resa->membres;
        $ana = $this->membre('Ana', ['decoupe-laser']);
        $champs = ['prenom' => 'Ana', 'nom' => 'Test', 'email' => 'ana@example.org', 'adhesion_fin' => '2027-12-31'];
        $m->enregistrer($ana, $champs + ['suspendu' => '1']);
        $this->assertSame(1, $m->trouver($ana)['suspendu']);
        $this->refuse('suspendu', fn() => $this->reserver($ana, 'laser', '14:00', '15:00'));
        $m->enregistrer($ana, $champs);
        $this->assertSame(0, $m->trouver($ana)['suspendu']);
        $this->reserver($ana, 'laser', '14:00', '15:00');
    }
}
