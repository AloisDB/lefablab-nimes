<?php
// Accounts of the editor: invitations, passwords, roles, login throttling.
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(comptes::class)]
final class ComptesTest extends \PHPUnit\Framework\TestCase {
    private string $dir;
    private int $maintenant;
    private comptes $comptes;
    private const MDP = 'une phrase assez longue';

    protected function setUp(): void {
        parent::setUp();
        $this->dir = dossier_temporaire() . '/donnees';
        $this->maintenant = strtotime('2026-12-04T10:00:00+01:00');
        $this->comptes = new comptes($this->dir, fn(): int => $this->maintenant);
    }

    /** An account with its password set, through its invitation. */
    private function actif(string $id, string $role = 'editeur', string $mdp = self::MDP): array {
        return $this->comptes->accepter($this->comptes->inviter($id, ucfirst($id), $role), $mdp, $mdp);
    }

    private function refuse(\Closure $essai, string $morceau = ''): string {
        try {
            $essai();
        } catch (comptes_exception $e) {
            $this->assertStringContainsString($morceau, $e->getMessage());
            return $e->getMessage();
        }
        $this->fail('Accepted');
    }

    public function test_an_invitation_is_used_once_within_seven_days(): void {
        $jeton = $this->comptes->inviter('Marie.Dupont', 'Marie  Dupont', 'admin');
        $this->assertMatchesRegularExpression('~^[0-9a-f]{64}$~', $jeton);
        $compte = $this->comptes->trouver('marie.dupont');
        $this->assertSame(['marie.dupont', 'Marie Dupont', 'admin', null], [$compte['id'], $compte['nom'], $compte['role'], $compte['hash']]);
        $fichier = (string) file_get_contents($this->dir . '/comptes.json');
        $this->assertStringNotContainsString($jeton, $fichier, 'Only the sha256 of the token is kept');
        $this->assertStringContainsString(hash('sha256', $jeton), $fichier);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir . '/comptes.json')), -4));
        $this->assertSame('marie.dupont', $this->comptes->invite($jeton)['id']);
        $this->assertNull($this->comptes->invite(str_repeat('0', 64)));
        $this->assertNull($this->comptes->invite($jeton . "\n"));

        $this->refuse(fn() => $this->comptes->accepter($jeton, 'court', 'court'), '12 caractères');
        $this->refuse(fn() => $this->comptes->accepter($jeton, self::MDP, self::MDP . '!'), 'pas identiques');
        $this->refuse(fn() => $this->comptes->accepter($jeton, str_repeat('a', 201), str_repeat('a', 201)), 'trop long');
        $this->assertSame('marie.dupont', $this->comptes->accepter($jeton, self::MDP, self::MDP)['id']);
        $this->assertStringNotContainsString(self::MDP, (string) file_get_contents($this->dir . '/comptes.json'));
        $this->assertSame('actif', $this->comptes->etat($this->comptes->trouver('marie.dupont')));
        $this->refuse(fn() => $this->comptes->accepter($jeton, self::MDP, self::MDP), "n'est plus valable");
        $this->assertSame('marie.dupont', $this->comptes->connexion('Marie.Dupont ', self::MDP, '192.0.2.1')['id']);

        $autre = $this->comptes->inviter('paul', 'Paul', 'editeur');
        $this->maintenant += 7 * 86400 + 1;
        $this->assertNull($this->comptes->invite($autre), 'Expired after 7 days');
        $this->assertStringStartsWith('lien expiré', $this->comptes->etat($this->comptes->trouver('paul')));
        $this->refuse(fn() => $this->comptes->accepter($autre, self::MDP, self::MDP), "n'est plus valable");
    }

    public function test_a_false_link_costs_the_server_nothing(): void {
        $this->actif('marie', 'admin');
        $t = hrtime(true);
        password_hash(self::MDP, PASSWORD_DEFAULT);
        $un = hrtime(true) - $t;
        $t = hrtime(true);
        for ($i = 0; $i < 10; $i++) {
            $this->refuse(fn() => $this->comptes->accepter(str_repeat((string) $i, 64), self::MDP, self::MDP), "n'est plus valable");
        }
        $this->assertLessThan($un, hrtime(true) - $t, 'Ten false links take less time than one slow hash');
    }

    public function test_a_new_link_keeps_the_old_password_until_it_is_used(): void {
        $this->actif('marie', 'admin');
        $jeton = $this->comptes->nouveauLien('marie');
        $this->assertStringStartsWith('actif, lien en attente', $this->comptes->etat($this->comptes->trouver('marie')));
        $this->assertSame('marie', $this->comptes->connexion('marie', self::MDP, '192.0.2.1')['id']);
        $this->comptes->accepter($jeton, 'un tout nouveau mot de passe', 'un tout nouveau mot de passe');
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '192.0.2.1'), comptes::MESSAGE_ECHEC);
        $this->assertSame('marie', $this->comptes->connexion('marie', 'un tout nouveau mot de passe', '192.0.2.1')['id']);
        $this->refuse(fn() => $this->comptes->nouveauLien('inconnu'), 'introuvable');
    }

    /**
     * Account names and display names that must be refused.
     *
     * @return array
     */
    public static function refused_accounts(): array {
        return [
            'space' => ['marie dupont', 'Marie'],
            'accent' => ['élodie', 'Élodie'],
            'line break inside' => ["marie\nadmin", 'Marie'],
            'leading dot' => ['.marie', 'Marie'],
            'too long' => [str_repeat('a', 41), 'A'],
            'empty name' => ['marie', '   '],
            'control character in name' => ['marie', "Marie\x01"],
            'name too long' => ['marie', str_repeat('a', 81)],
        ];
    }

    #[DataProvider('refused_accounts')]
    public function test_refuses_odd_account_names(string $id, string $nom): void {
        $this->refuse(fn() => $this->comptes->inviter($id, $nom, 'editeur'), 'refusé');
        $this->assertSame([], $this->comptes->liste());
    }

    public function test_refuses_a_second_account_with_the_same_name_or_an_unknown_role(): void {
        $this->comptes->inviter('marie', 'Marie', 'admin');
        $this->refuse(fn() => $this->comptes->inviter('MARIE', 'Marie bis', 'editeur'), 'existe déjà');
        $this->refuse(fn() => $this->comptes->inviter('paul', 'Paul', 'root'), 'Rôle inconnu');
        $this->refuse(fn() => $this->comptes->changerRole('marie', 'root'), 'Rôle inconnu');
    }

    public function test_the_last_administrator_can_be_neither_removed_nor_demoted(): void {
        $this->actif('marie', 'admin');
        $this->actif('paul');
        $this->refuse(fn() => $this->comptes->retirer('marie'), 'dernier administrateur');
        $this->refuse(fn() => $this->comptes->changerRole('marie', 'editeur'), 'dernier administrateur');
        $this->comptes->changerRole('paul', 'admin');
        $this->comptes->changerRole('marie', 'editeur');
        $this->refuse(fn() => $this->comptes->retirer('paul'), 'dernier administrateur');
        $this->comptes->retirer('marie');
        $this->assertSame(['paul'], array_column($this->comptes->liste(), 'id'));
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '192.0.2.1'), comptes::MESSAGE_ECHEC);
    }

    public function test_an_administrator_who_has_not_chosen_a_password_does_not_count(): void {
        $this->actif('marie', 'admin');
        $this->comptes->inviter('paul', 'Paul', 'admin');
        $this->refuse(fn() => $this->comptes->changerRole('marie', 'editeur'), 'dernier administrateur');
        $this->refuse(fn() => $this->comptes->retirer('marie'), 'dernier administrateur');
        // The invited administrator may go, though: marie can still log in.
        $this->comptes->retirer('paul');
        $this->assertSame(['marie'], array_column($this->comptes->liste(), 'id'));
    }

    public function test_failure_counters_keep_no_plain_hash_of_the_address_and_go_once_stale(): void {
        $this->actif('marie');
        $this->actif('paul');
        $this->refuse(fn() => $this->comptes->connexion('marie', 'mauvais mot de passe', '192.0.2.1'), comptes::MESSAGE_ECHEC);
        $anciens = glob($this->dir . '/essais/*') ?: [];
        $this->assertCount(2, $anciens);
        $this->assertNotContains($this->dir . '/essais/' . hash('sha256', 'ip:192.0.2.1'), $anciens);
        foreach ($anciens as $fichier) {
            touch($fichier, time() - 3600);
        }
        $this->refuse(fn() => $this->comptes->connexion('paul', 'mauvais mot de passe', '198.51.100.7'), comptes::MESSAGE_ECHEC);
        $this->assertSame([], array_intersect($anciens, glob($this->dir . '/essais/*') ?: []));
    }

    public function test_five_failures_block_an_account_for_a_quarter_of_an_hour_but_not_its_address(): void {
        $this->actif('marie', 'admin');
        for ($i = 0; $i < 5; $i++) {
            $this->refuse(fn() => $this->comptes->connexion('marie', 'mauvais mot de passe', '192.0.2.1'), comptes::MESSAGE_ECHEC);
        }
        // Blocked even with the right password, and from another address: the name is blocked.
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '192.0.2.1'), "Trop d'essais");
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '198.51.100.7'), "Trop d'essais");
        // Another member behind the same connection (the FabLab's) still logs in.
        $this->actif('paul');
        $this->assertSame('paul', $this->comptes->connexion('paul', self::MDP, '192.0.2.1')['id']);

        $this->maintenant += 15 * 60 - 1;
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '192.0.2.1'), "Trop d'essais");
        $this->maintenant += 2;
        $this->assertSame('marie', $this->comptes->connexion('marie', self::MDP, '192.0.2.1')['id']);
    }

    public function test_thirty_failures_block_an_address_for_any_name(): void {
        $this->actif('paul');
        // 25 failures of other names already counted for the address (each check takes a slow hash), then 5 more.
        $reserver = new \ReflectionMethod(comptes::class, 'reserver');
        for ($i = 0; $i < 25; $i++) {
            $this->assertNotNull($reserver->invoke($this->comptes, 'ip:192.0.2.1', PHP_INT_MAX));
        }
        for ($i = 0; $i < 5; $i++) {
            $this->refuse(fn() => $this->comptes->connexion("nom$i", 'mauvais mot de passe', '192.0.2.1'), comptes::MESSAGE_ECHEC);
        }
        $this->refuse(fn() => $this->comptes->connexion('paul', self::MDP, '192.0.2.1'), "Trop d'essais");
        $this->assertSame('paul', $this->comptes->connexion('paul', self::MDP, '198.51.100.7')['id']);
    }

    public function test_a_known_device_logs_in_while_strangers_fill_the_account_name(): void {
        $this->actif('marie', 'admin');
        $appareil = (string) $this->comptes->appareil('marie');
        for ($i = 1; $i <= 5; $i++) {
            $this->refuse(fn() => $this->comptes->connexion('marie', 'mauvais mot de passe', "203.0.113.$i"), comptes::MESSAGE_ECHEC);
        }
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '198.51.100.7'), "Trop d'essais");
        $this->assertSame('marie', $this->comptes->connexion('MARIE', self::MDP, '198.51.100.7', $appareil)['id']);
        // The cookie is the account's own: forged, made for another name or older than a year, it changes nothing.
        $this->actif('paul');
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '198.51.100.7', (string) $this->comptes->appareil('paul')), "Trop d'essais");
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '198.51.100.7', $this->maintenant . '.' . str_repeat('0', 64)), "Trop d'essais");
        // A known device has its own limit: guessing through it stops at five as well.
        for ($i = 0; $i < 5; $i++) {
            $this->refuse(fn() => $this->comptes->connexion('marie', 'mauvais mot de passe', '198.51.100.7', $appareil), comptes::MESSAGE_ECHEC);
        }
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '198.51.100.7', $appareil), "Trop d'essais");
        $this->maintenant += comptes::APPAREIL_SECONDES + 1;
        $cle = (string) file_get_contents($this->dir . '/appareils.cle');
        $this->assertNotNull(comptes::signature('marie', $appareil, $this->maintenant - 1, $cle));
        $this->assertNull(comptes::signature('marie', $appareil, $this->maintenant, $cle), 'Older than a year');
    }

    public function test_attempts_still_being_checked_count_against_the_limit(): void {
        $this->actif('marie', 'admin');
        // Five parallel requests that took their attempt and are still checking the password.
        $reserver = new \ReflectionMethod(comptes::class, 'reserver');
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotNull($reserver->invoke($this->comptes, 'id:marie'));
        }
        $this->refuse(fn() => $this->comptes->connexion('marie', self::MDP, '192.0.2.1'), "Trop d'essais");
    }

    public function test_successful_logins_do_not_use_up_the_address(): void {
        $this->actif('marie', 'admin');
        for ($i = 0; $i < 7; $i++) {
            $this->assertSame('marie', $this->comptes->connexion('marie', self::MDP, '192.0.2.1')['id']);
        }
    }

    public function test_an_unknown_name_gets_the_same_answer_and_the_same_work(): void {
        $this->actif('marie', 'admin');
        $inconnu = $this->refuse(fn() => $this->comptes->connexion('personne', self::MDP, '192.0.2.1'));
        $mauvais = $this->refuse(fn() => $this->comptes->connexion('marie', 'mauvais mot de passe', '192.0.2.1'));
        $this->assertSame($mauvais, $inconnu);
        // The unknown name was checked against a real hash with the same settings, not answered at once.
        $factice = (string) file_get_contents($this->dir . '/factice.hash');
        $this->assertFalse(password_needs_rehash($factice, PASSWORD_DEFAULT));
        // Invited but no password yet: refused the same way, empty password included.
        $this->comptes->inviter('paul', 'Paul', 'editeur');
        $this->assertSame($mauvais, $this->refuse(fn() => $this->comptes->connexion('paul', '', '198.51.100.7')));
    }

    public function test_a_password_is_neither_the_account_s_name_nor_one_repeated_character(): void {
        $jeton = $this->comptes->inviter('marie.dupont', 'Marie Dupont-Durand', 'accueil');
        foreach (['marie.dupont', ' Marie.DUPONT ', 'marie dupont-durand', 'aaaaaaaaaaaa', 'AaAaAaAaAaAa', str_repeat(' ', 12)] as $facile) {
            $this->refuse(fn() => $this->comptes->accepter($jeton, $facile, $facile), 'ni votre nom');
        }
        $this->assertNotNull($this->comptes->invite($jeton), 'The link still works');
        // The members' address (lib/resa/membres.php), alone or with something around it.
        foreach (['neo@example.org', 'NEO@example.org', 'neo@example.org2027'] as $facile) {
            $this->refuse(fn() => comptes::motDePasseValide($facile, $facile, ['neo@example.org', 'Neo Test']), 'ni votre adresse e-mail');
        }
        comptes::motDePasseValide('neo aime les phrases', 'neo aime les phrases', ['neo@example.org', 'Neo Test']);
        $this->assertSame('marie.dupont', $this->comptes->accepter($jeton, 'douze lettres', 'douze lettres')['id']);
    }

    public function test_an_unreadable_accounts_file_is_an_error_not_an_empty_list(): void {
        mkdir($this->dir, 0700, true);
        file_put_contents($this->dir . '/comptes.json', '{pas du json');
        $this->refuse(fn() => $this->comptes->liste(), 'inaccessibles');
        $this->refuse(fn() => $this->comptes->inviter('marie', 'Marie', 'admin'), 'inaccessibles');
        $this->assertSame('{pas du json', file_get_contents($this->dir . '/comptes.json'));
    }
}
