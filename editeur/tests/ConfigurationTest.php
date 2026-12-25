<?php
// Forms of « Fiches et réglages »: the content model of docs/conception.md §2, and nothing the file store refuses.
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(configuration::class)]
final class ConfigurationTest extends \PHPUnit\Framework\TestCase {
    private static function config(): array {
        return configuration::get('https://lefablab.fr/admin/api.php?jeton=x', 'https://lefablab.fr');
    }

    /** Finds a field by name in a list of fields. */
    private static function field(array $fields, string $name): array {
        foreach ($fields as $f) {
            if (($f['name'] ?? '') === $name) {
                return $f;
            }
        }
        throw new \RuntimeException('No field ' . $name);
    }

    private static function names(array $fields): array {
        return array_column($fields, 'name');
    }

    public function test_the_collections_and_their_fields_follow_the_content_model(): void {
        $collections = array_column(self::config()['collections'], null, 'name');
        $this->assertSame(['evenements', 'actualites', 'machines', 'projets', 'documents', 'partenaires', 'reglages'],
            array_keys($collections));
        // docs/conception.md §2.5, §2.4, §2.6, §2.7: same names, same order.
        $this->assertSame(['titre', 'date', 'debut', 'fin', 'type', 'pole', 'public', 'age', 'code', 'tarif', 'reserveMembres',
            'places', 'complet', 'statut', 'inscription', 'animation', 'lieu', 'photo', 'alt', 'document', 'documentLibelle', 'body'],
            self::names($collections['evenements']['fields']));
        $inscription = self::field($collections['evenements']['fields'], 'inscription')['fields'];
        $this->assertSame(['mode', 'lien', 'libelle'], self::names($inscription));
        // With an account first, and chosen for a new event: the places are counted and a full session closes itself.
        $this->assertSame(['reservation', 'formulaire', 'lien', 'sur-place', 'contact'],
            array_column(self::field($inscription, 'mode')['options'], 'value'));
        $this->assertSame('reservation', self::field($inscription, 'mode')['default']);
        $this->assertSame(['nom', 'pole', 'espace', 'modele', 'resume', 'description', 'photo', 'alt', 'cote', 'caracteristiques', 'tarif',
            'tarifNote', 'initiation', 'habilitation', 'aConfirmer', 'ordre'], self::names($collections['machines']['fields']));
        $this->assertSame(['titre', 'date', 'categorie', 'resume', 'aLaUne', 'photo', 'alt', 'document', 'documentLibelle', 'body'],
            self::names($collections['actualites']['fields']));
        $this->assertSame(['titre', 'categorie', 'periode', 'resume', 'photo', 'alt', 'partenaires', 'ordre', 'body'],
            self::names($collections['projets']['fields']));
        $reglages = array_column($collections['reglages']['files'], null, 'name');
        $this->assertSame(['nom', 'structure', 'slogan', 'url', 'email', 'telephone', 'adresse', 'itineraire', 'acces', 'horaires',
            'fermetures', 'reseaux', 'newsletter', 'newsletterTexte', 'helloasso', 'annonce', 'menu', 'piedDePage', 'sujetsContact',
            'legal'], self::names($reglages['site']['fields']));
        $this->assertSame(['id', 'nom', 'texte', 'fonctionnement', 'formation', 'referents', 'reservable'],
            self::names(self::field($reglages['espaces']['fields'], 'espaces')['fields']));
        $this->assertSame(['validite', 'formules', 'avantages', 'conditions'], self::names($reglages['adhesion']['fields']));
        $this->assertSame(['presentation', 'bureau', 'bureauMaj', 'equipe', 'chiffres'], self::names($reglages['association']['fields']));
    }

    public function test_every_collection_is_one_the_file_store_accepts(): void {
        $root = dossier_temporaire();
        $depot = new depot($root);
        foreach (self::config()['collections'] as $collection) {
            if (isset($collection['folder'])) {
                $this->assertSame([], $depot->handle('entriesByFolder',
                    ['folder' => $collection['folder'], 'extension' => $collection['extension']]), $collection['name']);
            }
            foreach ($collection['files'] ?? [] as $file) {
                $this->assertNull($depot->handle('getEntry', ['path' => $file['file']])['data'], $file['file']);
            }
        }
    }

    public function test_pdf_fields_only_take_pdfs_of_the_media_folder(): void {
        $collections = array_column(self::config()['collections'], null, 'name');
        $documents = self::field($collections['documents']['files'][0]['fields'], 'documents')['fields'];
        foreach ([self::field($collections['evenements']['fields'], 'document'), self::field($collections['actualites']['fields'], 'document'),
            self::field($documents, 'fichier')] as $field) {
            $this->assertSame('file', $field['widget']);
            $this->assertFalse($field['choose_url'], 'No address of another site');
            // Decap tests the pattern on the file name of the value (widget file, getValidateValue), never on the
            // whole "medias/<name>": a pattern on the path refused every PDF, and no form with one could be saved.
            $accepte = static fn(string $value): bool => preg_match('~' . $field['pattern'][0] . '~', basename($value)) === 1;
            foreach (['medias/reglement-interieur-2026.pdf', 'medias/programme_v2.pdf', 'medias/statuts-2025.pdf'] as $stored) {
                $this->assertTrue($accepte($stored), $stored);
                $this->assertMatchesRegularExpression('~^medias/[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf\z~', $stored,
                    'A name the file store (DOCUMENT) accepts too');
            }
            foreach (['medias/affiche.png', 'medias/_scan.pdf', 'medias/.cache.pdf'] as $refused) {
                $this->assertFalse($accepte($refused), $refused);
            }
        }
        $this->assertSame('medias', self::config()['media_folder']);
        $this->assertSame('medias', self::config()['public_folder']);
    }

    public function test_images_come_from_the_editor_and_new_fiches_get_the_media_list(): void {
        $collections = array_column(self::config()['collections'], null, 'name');
        $partenaires = self::field($collections['partenaires']['files'][0]['fields'], 'partenaires')['fields'];
        foreach ([self::field($collections['evenements']['fields'], 'photo'), self::field($partenaires, 'logo')] as $field) {
            $this->assertFalse($field['choose_url'], 'No « Insérer depuis une adresse web »: the site build refuses it');
        }
        foreach (['evenements', 'actualites', 'machines', 'projets'] as $name) {
            // Collection-level folder: Decap loads the list for the fiche itself instead of copying a list not yet loaded.
            $this->assertSame(['/medias', 'medias'], [$collections[$name]['media_folder'], $collections[$name]['public_folder']], $name);
        }
        // The date as typed, never read in UTC (the day before in Nîmes).
        $this->assertSame('{{fields.date}}-{{slug}}', $collections['evenements']['slug']);
        $this->assertSame('{{fields.date}}-{{slug}}', $collections['actualites']['slug']);
    }

    public function test_every_list_names_one_of_its_items(): void {
        $lists = [];
        $walk = static function (array $fields) use (&$walk, &$lists): void {
            foreach ($fields as $field) {
                if (($field['widget'] ?? '') === 'list') {
                    $lists[$field['name']] = $field['label_singular'] ?? null;
                }
                $walk($field['fields'] ?? []);
            }
        };
        foreach (self::config()['collections'] as $collection) {
            $walk($collection['fields'] ?? []);
            foreach ($collection['files'] ?? [] as $file) {
                $walk($file['fields']);
            }
        }
        $this->assertNotEmpty($lists);
        // Decap writes « Ajouter <label_singular> » and « 1 <label_singular> », lower-cased; without it, the plural.
        $this->assertSame([], array_keys(array_filter($lists, static fn(?string $item): bool => $item === null || $item === '')));
    }

    public function test_a_checkbox_keeps_its_own_default(): void {
        $collections = array_column(self::config()['collections'], null, 'name');
        $site = self::field($collections['reglages']['files'], 'site');
        $visible = self::field(self::field($site['fields'], 'annonce')['fields'], 'visible');
        $this->assertTrue($visible['default']);
        $this->assertFalse($visible['required']);
        $this->assertFalse(self::field($collections['evenements']['fields'], 'complet')['default']);
    }

    public function test_what_the_site_can_do_without_may_stay_empty(): void {
        $collections = array_column(self::config()['collections'], null, 'name');
        $reglages = array_column($collections['reglages']['files'], 'fields', 'name');
        $dans = static fn(array $champs, string ...$noms): array => array_reduce($noms, static fn(array $c, string $n): array => self::field($c, $n)['fields'], $champs);
        foreach ([[$collections['projets']['fields'], 'periode'], [$dans($collections['partenaires']['files'][0]['fields'], 'partenaires'), 'role'],
            [$dans($reglages['site'], 'adresse'), 'lieu'], [$dans($reglages['site'], 'fermetures'), 'motif'],
            [$dans($reglages['site'], 'helloasso'), 'dons'], [$dans($reglages['adhesion'], 'formules'), 'unite'],
            [$dans($reglages['adhesion'], 'formules'), 'public'], [$reglages['association'], 'bureauMaj']] as [$champs, $nom]) {
            $this->assertFalse(self::field($champs, $nom)['required'] ?? true, $nom);
        }
        // A new event opens on « Tout public »: the title, the day, the type and the status are enough to save it.
        $this->assertSame('tous', self::field($collections['evenements']['fields'], 'public')['default']);
    }

    public function test_the_bureau_adds_a_space_and_its_machines_name_it(): void {
        $id = self::field(self::field(array_column(array_column(self::config()['collections'], null, 'name')['reglages']['files'], null, 'name')['espaces']['fields'],
            'espaces')['fields'], 'id');
        // Same rule as « espace » in src/lib/contenu.ts (src/data/espaces.test.ts).
        foreach (['essai' => true, 'impression-3d' => true, 'Bois !' => false, '' => false, 'a b' => false, str_repeat('x', 61) => false] as $valeur => $accepte) {
            $this->assertSame($accepte, preg_match('~' . $id['pattern'][0] . '~', (string) $valeur) === 1, (string) $valeur);
        }
        $choix = static fn(array $espaces): array => array_column(self::field(array_column(configuration::get('x', 'y', $espaces)['collections'],
            null, 'name')['machines']['fields'], 'espace')['options'], 'label', 'value');
        $this->assertSame(['couture' => 'Atelier couture', 'autres' => 'Autres machines'], $choix([['label' => 'Atelier couture', 'value' => 'couture']]));
        $this->assertSame(['autres' => 'Le reste', 'bois' => 'Bois'], $choix([['label' => 'Le reste', 'value' => 'autres'], ['label' => 'Bois', 'value' => 'bois']]));
        $this->assertArrayHasKey('bois', $choix([]), 'Without the file, the spaces of the start');
    }

    public function test_the_api_address_is_absolute(): void {
        // Decap's proxy backend refuses a relative proxy_url.
        $this->assertSame('https://lefablab.fr/admin/api.php?jeton=x', self::config()['backend']['proxy_url']);
    }
}
