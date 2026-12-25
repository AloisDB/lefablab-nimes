<?php
// File store of the online editor: an editor account can change the content of the site and nothing else.
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(depot::class)]
#[CoversClass(publication::class)]
final class DepotTest extends \PHPUnit\Framework\TestCase {
    /** @var string Scratch content folder. */
    private string $root;
    /** @var string A file outside the content folder that must never be touched. */
    private string $outside;

    protected function setUp(): void {
        parent::setUp();
        $base = dossier_temporaire();
        $this->root = $base . '/contenu';
        mkdir($this->root . '/evenements', 0777, true);
        mkdir($this->root . '/reglages', 0777, true);
        mkdir($this->root . '/medias', 0777, true);
        file_put_contents($this->root . '/evenements/2027-01-01-voeux.md', "---\ntitre: Vœux\n---\nBonne année.");
        file_put_contents($this->root . '/reglages/site.json', '{"nom":"Le FabLab de Nîmes"}');
        file_put_contents($this->root . '/documents.json', '{"documents":[]}');
        $this->outside = $base . '/config.php';
        file_put_contents($this->outside, 'secret');
    }

    /**
     * A tiny valid PNG, base64-encoded.
     *
     * @return string
     */
    private static function png(): string {
        return 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    }

    public function test_lists_reads_saves_and_renames_entries(): void {
        $depot = new depot($this->root);
        $entries = $depot->handle('entriesByFolder', ['folder' => 'evenements', 'extension' => 'md', 'depth' => 1]);
        $this->assertSame(['evenements/2027-01-01-voeux.md'], array_column(array_column($entries, 'file'), 'path'));
        $this->assertStringContainsString('Bonne année', $entries[0]['data']);

        $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-02-18-atelier.md', 'raw' => "---\ntitre: A\n---"]],
            'assets' => [['path' => 'medias/affiche.png', 'content' => self::png(), 'encoding' => 'base64']]]);
        $this->assertFileExists($this->root . '/evenements/2027-02-18-atelier.md');
        $this->assertSame(base64_decode(self::png()), file_get_contents($this->root . '/medias/affiche.png'),
            'An image within the size limit is stored as sent');

        $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-02-18-atelier.md', 'raw' => 'x',
            'newPath' => 'evenements/2027-02-19-atelier.md']], 'assets' => []]);
        $this->assertFileDoesNotExist($this->root . '/evenements/2027-02-18-atelier.md');
        $this->assertSame('x', file_get_contents($this->root . '/evenements/2027-02-19-atelier.md'));

        $this->assertSame('{"nom":"Le FabLab de Nîmes"}', $depot->handle('getEntry', ['path' => 'reglages/site.json'])['data']);
        $this->assertSame(['affiche.png'], array_column($depot->handle('getMedia', ['mediaFolder' => 'medias']), 'name'));
    }

    public function test_accepts_the_file_names_the_editor_makes_from_a_long_title_or_an_underscore(): void {
        $depot = new depot($this->root);
        // The editor cuts a name at 200 bytes and keeps "_".
        $long = 'evenements/2027-05-20-' . str_repeat('a', 185) . '.md';
        foreach ([$long, 'machines/decoupe_laser.json', 'actualites/2026-12-04-portes-ouvertes.md',
            'projets/repair-cafe.md'] as $path) {
            $depot->handle('persistEntry', ['dataFiles' => [['path' => $path, 'raw' => '{}']], 'assets' => []]);
            $this->assertFileExists($this->root . '/' . $path);
        }
    }

    /**
     * A tiny PDF, with something put in its catalogue.
     *
     * @param string $catalogue Extra catalogue entries.
     * @return string Raw bytes.
     */
    private static function pdf(string $catalogue = ''): string {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R$catalogue>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n"
            . "trailer<</Root 1 0 R>>\n%%EOF\n";
    }

    /**
     * A tiny PDF whose third object is an object stream (PDF 1.5): objects kept compressed together.
     *
     * @param string $data Stream data, compressed or not.
     * @param string $type How the stream names its type.
     * @return string Raw bytes.
     */
    private static function pdf_objstm(string $data, string $type = '/Type/ObjStm'): string {
        return str_replace("trailer", "3 0 obj<<$type/N 1/First 4/Filter/FlateDecode/Length " . strlen($data)
            . ">>stream\r\n$data\nendstream endobj\ntrailer", self::pdf());
    }

    public function test_accepts_a_pdf_with_a_harmless_object_stream(): void {
        $pdf = self::pdf_objstm(gzcompress('4 0 <</Type/Font/Subtype/Type1/BaseFont/Helvetica>>'));
        (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/objets.pdf',
            'content' => base64_encode($pdf), 'encoding' => 'base64']]);
        $this->assertSame($pdf, file_get_contents($this->root . '/medias/objets.pdf'));
    }

    public function test_stores_a_real_pdf_lists_and_deletes_it(): void {
        $depot = new depot($this->root);
        $depot->handle('persistMedia', ['asset' => ['path' => 'medias/communique.pdf', 'content' => base64_encode(self::pdf()),
            'encoding' => 'base64']]);
        $this->assertSame(self::pdf(), file_get_contents($this->root . '/medias/communique.pdf'));
        // Listed by name only: the form editor loads the list at each opening, PDFs can weigh 10 MB each.
        $liste = $depot->handle('getMedia', ['mediaFolder' => 'medias']);
        $this->assertSame(['communique.pdf'], array_column($liste, 'name'));
        $this->assertSame('', $liste[0]['content']);
        $this->assertSame(base64_encode(self::pdf()), $depot->handle('getMediaFile', ['path' => 'medias/communique.pdf'])['content']);
        $depot->handle('deleteFiles', ['paths' => ['medias/communique.pdf']]);
        $this->assertFileDoesNotExist($this->root . '/medias/communique.pdf');
    }

    public function test_accepts_a_pdf_whose_compressed_data_happens_to_spell_a_script_name(): void {
        // Photos and fonts are compressed, close to random: "/JS " turns up in about one stream in 20 MB.
        $pdf = str_replace("2 0 obj", "3 0 obj<</Length 9>>stream\nab/JS cd\nendstream endobj\n2 0 obj", self::pdf());
        (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/photo.pdf',
            'content' => base64_encode($pdf), 'encoding' => 'base64']]);
        $this->assertFileExists($this->root . '/medias/photo.pdf');
    }

    /**
     * PDF uploads that must be refused, with the HTTP code expected.
     *
     * @return array
     */
    public static function refused_pdfs(): array {
        return [
            'web page named .pdf' => ['<html><script>alert(1)</script></html>', 422],
            'cut short' => [substr(self::pdf(), 0, 40), 422],
            'script inside' => [self::pdf('/OpenAction<</S/JavaScript/JS(app.alert(1))>>'), 422],
            'launches a program' => [self::pdf('/OpenAction<</S/Launch/F(calc.exe)>>'), 422],
            'carries a file' => [self::pdf('/Names<</EmbeddedFiles 3 0 R>>'), 422],
            'script named in #xx code' => [self::pdf('/OpenAction<</S/J#61vaScript/J#53(app.alert(1))>>'), 422],
            'script in an object stream' => [self::pdf_objstm(gzcompress('4 0 <</S/JavaScript/JS(app.alert(1))>>')), 422],
            'object stream named in #xx code' => [self::pdf_objstm(gzcompress('4 0 <</S/Launch/F(calc.exe)>>'), '/Type/Obj#53tm'), 422],
            'object stream that cannot be read' => [self::pdf_objstm('not compressed'), 422],
            'object stream behind a second filter' => [str_replace('/Filter/FlateDecode', '/Filter[/FlateDecode/ASCIIHexDecode]',
                self::pdf_objstm(gzcompress(bin2hex('4 0 <</S/JavaScript/JS(app.alert(1))>>')))), 422],
            'object stream behind a predictor' => [self::pdf_objstm(gzcompress('4 0 <</Type/Font>>'),
                '/Type/ObjStm/DecodeParms<</Predictor 12/Columns 4>>'), 422],
            'too heavy' => ["%PDF-1.4\n" . str_repeat('x', 10 * 1024 * 1024) . "\n%%EOF\n", 413],
        ];
    }

    #[DataProvider('refused_pdfs')]
    public function test_refuses_what_is_not_a_plain_pdf(string $bytes, int $code): void {
        try {
            (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/piege.pdf',
                'content' => base64_encode($bytes), 'encoding' => 'base64']]);
            $this->fail('Accepted');
        } catch (depot_exception $e) {
            $this->assertSame($code, $e->getCode());
        }
        $this->assertFileDoesNotExist($this->root . '/medias/piege.pdf');
    }

    /**
     * Paths an editor account must never reach, for reading as for writing.
     *
     * @return array
     */
    public static function refused_paths(): array {
        return [
            'parent folder' => ['../config.php'],
            'parent inside' => ['evenements/../../config.php'],
            'absolute' => ['/etc/passwd'],
            'code extension' => ['evenements/porte.php'],
            'double extension' => ['evenements/porte.php.md/x.php'],
            'hidden journal' => ['.journal'],
            'unknown folder' => ['src/pages/index.astro'],
            'nested entry' => ['evenements/sous/dossier.md'],
            'settings out of list' => ['reglages/autre.json'],
            'nested page' => ['pages/sous/accueil.json'],
            'page not in JSON' => ['pages/accueil.html'],
            'backslash' => ['evenements\\..\\..\\config.php'],
            'null byte' => ["evenements/a.md\0.php"],
        ];
    }

    #[DataProvider('refused_paths')]
    public function test_refuses_any_path_outside_the_content_files(string $path): void {
        $depot = new depot($this->root);
        foreach ([
            fn() => $depot->handle('getEntry', ['path' => $path]),
            fn() => $depot->handle('persistEntry', ['dataFiles' => [['path' => $path, 'raw' => 'x']], 'assets' => []]),
            fn() => $depot->handle('persistMedia', ['asset' => ['path' => $path, 'content' => self::png(), 'encoding' => 'base64']]),
            fn() => $depot->handle('deleteFiles', ['paths' => [$path]]),
            fn() => $depot->handle('getMediaFile', ['path' => $path]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail("Accepted: $path");
            } catch (depot_exception $e) {
                $this->assertSame(403, $e->getCode());
            }
        }
        $this->assertSame('secret', file_get_contents($this->outside));
    }

    public function test_a_link_planted_in_the_folder_does_not_lead_outside(): void {
        symlink(dirname($this->outside), $this->root . '/machines');
        $depot = new depot($this->root);
        $this->expectException(depot_exception::class);
        $depot->handle('persistEntry', ['dataFiles' => [['path' => 'machines/config.json', 'raw' => '{}']], 'assets' => []]);
    }

    public function test_refuses_what_is_not_a_real_image_and_keeps_the_entry_unwritten(): void {
        $depot = new depot($this->root);
        try {
            $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-03-01-x.md', 'raw' => 'x']],
                'assets' => [['path' => 'medias/faux.png', 'content' => base64_encode('<?php echo 1;'), 'encoding' => 'base64']]]);
            $this->fail('A PHP file named .png was accepted');
        } catch (depot_exception $e) {
            $this->assertSame(422, $e->getCode());
        }
        $this->assertFileDoesNotExist($this->root . '/medias/faux.png');
        $this->assertFileDoesNotExist($this->root . '/evenements/2027-03-01-x.md', 'Nothing is written when one item is refused');

        $this->expectException(depot_exception::class);
        $depot->handle('persistMedia', ['asset' => ['path' => 'medias/image.svg', 'content' => base64_encode('<svg/>'), 'encoding' => 'base64']]);
    }

    /**
     * Encodes a GD image.
     *
     * @param \GdImage $image Image.
     * @param string $encoder imagejpeg, imagepng or imagegif.
     * @return string File content.
     */
    private static function encoded(\GdImage $image, string $encoder): string {
        ob_start();
        $encoder($image);
        return (string) ob_get_clean();
    }

    /**
     * A 3000 × 1500 JPEG as a camera writes it: four coloured quarters (in the file, red and green above, blue and
     * white below), the note saying how to turn it for display (EXIF orientation) and, if asked, a colour profile.
     *
     * @param int $orientation EXIF orientation, 1 to 8.
     * @param string $profile Colour profile bytes, or '' for none.
     * @return string File content.
     */
    private static function photo(int $orientation, string $profile = ''): string {
        $image = imagecreatetruecolor(3000, 1500);
        foreach ([[0, 0, 0xFF0000], [1500, 0, 0x00FF00], [0, 750, 0x0000FF], [1500, 750, 0xFFFFFF]] as [$x, $y, $colour]) {
            imagefilledrectangle($image, $x, $y, $x + 1499, $y + 749, $colour);
        }
        $jpeg = self::encoded($image, 'imagejpeg');
        $segment = static fn(string $marker, string $data): string => "\xFF" . $marker . pack('n', strlen($data) + 2) . $data;
        return substr($jpeg, 0, 2)
            . $segment("\xE1", "Exif\0\0MM\0*" . pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, $orientation, 0, 0))
            . ($profile === '' ? '' : $segment("\xE2", "ICC_PROFILE\0\1\1" . $profile))
            . substr($jpeg, 2);
    }

    /**
     * EXIF orientations, with the colours expected at the top left, top right, bottom left and bottom right once the
     * photo stands upright. Checked against sharp's own auto-orientation, which builds the site.
     *
     * @return array
     */
    public static function orientations(): array {
        return [
            'mirrored (some front cameras)' => [2, 'GRWB'],
            'upside down' => [3, 'WBGR'],
            'mirrored upside down' => [4, 'BWRG'],
            'transposed' => [5, 'RBGW'],
            'quarter turn clockwise (phone held upright)' => [6, 'BRWG'],
            'transverse' => [7, 'WGBR'],
            'quarter turn anticlockwise' => [8, 'GWRB'],
        ];
    }

    #[DataProvider('orientations')]
    public function test_a_large_photo_is_reduced_and_stored_upright(int $orientation, string $corners): void {
        $photo = self::photo($orientation);
        $this->assertSame($orientation, exif_read_data('data://image/jpeg;base64,' . base64_encode($photo))['Orientation']);

        (new depot($this->root))->handle('persistMedia',
            ['asset' => ['path' => 'medias/photo.jpg', 'content' => base64_encode($photo), 'encoding' => 'base64']]);

        $stored = $this->root . '/medias/photo.jpg';
        [$width, $height] = getimagesize($stored);
        $this->assertSame($orientation >= 5 ? [1000, 2000] : [2000, 1000], [$width, $height], 'Longest side brought back to 2000');
        $pixels = imagecreatefromjpeg($stored);
        $seen = '';
        foreach ([[0.25, 0.25], [0.75, 0.25], [0.25, 0.75], [0.75, 0.75]] as [$x, $y]) {
            $c = imagecolorsforindex($pixels, imagecolorat($pixels, (int) ($width * $x), (int) ($height * $y)));
            $seen .= match (true) {
                min($c['red'], $c['green'], $c['blue']) > 200 => 'W',
                $c['red'] > 200 => 'R',
                $c['green'] > 200 => 'G',
                $c['blue'] > 200 => 'B',
                default => '?',
            };
        }
        $this->assertSame($corners, $seen, 'Quarters as a viewer that follows the orientation note shows them');
        // The turn is in the pixels: no note is left for the site build to apply a second time.
        $this->assertArrayNotHasKey('Orientation', (array) @exif_read_data($stored));
    }

    public function test_a_reduced_photo_keeps_its_colour_profile(): void {
        // An iPhone photo is in Display P3: without its profile its colours would be read as sRGB and come out dull.
        $profile = str_repeat('P3', 300);

        (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/p3.jpg',
            'content' => base64_encode(self::photo(1, $profile)), 'encoding' => 'base64']]);

        $stored = file_get_contents($this->root . '/medias/p3.jpg');
        $this->assertStringContainsString("ICC_PROFILE\0\1\1" . $profile, $stored);
        $this->assertSame([2000, 1000], array_slice(getimagesizefromstring($stored), 0, 2), 'Still a JPEG a reader walks through');
        $this->assertNotFalse(imagecreatefromstring($stored));
    }

    public function test_a_large_png_is_reduced_and_stays_transparent(): void {
        $image = imagecreatetruecolor(2600, 1300);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 1000, 400, 1600, 900, imagecolorallocate($image, 112, 80, 121));

        (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/logo.png',
            'content' => base64_encode(self::encoded($image, 'imagepng')), 'encoding' => 'base64']]);

        $stored = $this->root . '/medias/logo.png';
        $this->assertSame([2000, 1000], array_slice(getimagesize($stored), 0, 2));
        $pixels = imagecreatefrompng($stored);
        $this->assertSame(127, imagecolorsforindex($pixels, imagecolorat($pixels, 5, 5))['alpha'], 'Background still transparent');
        $this->assertSame(0, imagecolorsforindex($pixels, imagecolorat($pixels, 1000, 500))['alpha'], 'Logo still opaque');
    }

    /**
     * Large images the server must refuse instead of storing them as they are.
     *
     * @return array
     */
    public static function unreducible_images(): array {
        // A 1 × 1 PNG whose header claims 9000 × 9000 pixels: refused on its header, never opened.
        $bomb = substr_replace(base64_decode(self::png()), pack('NN', 9000, 9000), 16, 8);
        return [
            'more pixels than the server opens' => ['medias/geante.png', $bomb],
            'a large image whose data cannot be read' => ['medias/abimee.png',
                substr_replace(base64_decode(self::png()), pack('NN', 3000, 3000), 16, 8)],
            'a kind it cannot redraw (GIF, maybe animated)' => ['medias/large.gif', self::encoded(imagecreate(2400, 10), 'imagegif')],
        ];
    }

    #[DataProvider('unreducible_images')]
    public function test_refuses_a_large_image_it_cannot_reduce(string $path, string $bytes): void {
        try {
            (new depot($this->root))->handle('persistMedia',
                ['asset' => ['path' => $path, 'content' => base64_encode($bytes), 'encoding' => 'base64']]);
            $this->fail("Stored as sent: $path");
        } catch (depot_exception $e) {
            $this->assertSame(413, $e->getCode());
            $this->assertStringContainsString('2000', $e->getMessage(), 'The message says which size to send');
        }
        $this->assertFileDoesNotExist($this->root . '/' . $path);
    }

    public function test_refuses_html_and_script_links_in_content(): void {
        $depot = new depot($this->root);
        foreach (["---\ntitre: A\n---\n<script>alert(1)</script>", "---\ntitre: A\n---\n<img src=x onerror=alert(1)>", "---\ntitre: A\n---\n<javascript:alert(1)>",
            "---\ntitre: A\n---\n[ici](javascript:alert(1))", "---\ntitre: A\n---\n[ici](java&#x09;script:alert(1))",
            "---\ntitre: A\n---\n> [ici][ref]\n>\n> [ref]: javascript:alert(1)",
            "---\ntitre: A\n---\n[ici][a\\]b]\n\n[a\\]b]: javascript:alert(1)",
            "---\ntitre: A\n---\n[ici][ref]\n\n[ref]:\njavascript:alert(1)"] as $raw) {
            try {
                $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-04-01-x.md', 'raw' => $raw]], 'assets' => []]);
                $this->fail('Accepted: ' . $raw);
            } catch (depot_exception $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
        $this->assertFileDoesNotExist($this->root . '/evenements/2027-04-01-x.md');
        // Plain text with a comparison sign or a heart stays fine.
        $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-04-01-x.md',
            'raw' => "---\ntitre: Moins de 5 € < 10 € et <3\n---\nVoir [le site](https://lefablab.fr/), <https://www.helloasso.com/> "
                . "ou <mailto:maker@lefablab.fr>, ou appeler le [09 80 56 14 08](tel:+33980561408)."]], 'assets' => []]);
        $this->assertFileExists($this->root . '/evenements/2027-04-01-x.md');
    }

    public function test_the_page_editor_changes_the_pages_of_the_site_and_creates_none(): void {
        $depot = new depot($this->root);
        mkdir($this->root . '/pages');
        file_put_contents($this->root . '/pages/accueil.json', '{}');
        $save = fn(string ...$pages) => $depot->handle('persistEntry', ['dataFiles' => array_map(static fn(string $page): array =>
            ['path' => "pages/$page.json", 'raw' => '{"content":[]}'], $pages), 'assets' => []]);
        try {
            $save('accueil', 'inconnue');
            $this->fail('Created');
        } catch (depot_exception $e) {
            $this->assertSame(422, $e->getCode());
            $this->assertStringContainsString("il n'en crée pas", $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->root . '/pages/inconnue.json');
        $this->assertSame('{}', file_get_contents($this->root . '/pages/accueil.json'), 'Nothing is written when one item is refused');
        $save('accueil');
        $this->assertSame('{"content":[]}', file_get_contents($this->root . '/pages/accueil.json'));
    }

    public function test_saves_a_page_of_the_page_editor_with_rich_text_only(): void {
        $depot = new depot($this->root);
        mkdir($this->root . '/pages');
        file_put_contents($this->root . '/pages/accueil.json', '{}');
        $page = fn(string $texte) => json_encode(['root' => ['props' => []], 'content' => [['type' => 'Texte',
            'props' => ['id' => 't', 'titre' => 'T', 'texte' => $texte, 'boutons' => []]]]]);
        $save = fn(string $texte) => $depot->handle('persistEntry', ['dataFiles' => [['path' => 'pages/accueil.json',
            'raw' => $page($texte)]], 'assets' => []]);
        // As the editor writes them too: a list typed from "3. ", a pasted list counted in letters, a link copied with
        // its title, a phone number.
        $good = '<h2>Titre</h2><p><strong>Gras</strong>, <em>it</em>, 5 < 10 et <a href="/agenda/" rel="noopener">lien</a>'
            . ' <a href="mailto:a@b.fr">mail</a></p><ul><li>un</li></ul><blockquote>q</blockquote>'
            . '<ol start="3"><li>trois</li></ol><ol type="a"><li>a</li></ol>'
            . '<p><a href="https://fr.wikipedia.org/wiki/Tiers-lieu" title="Tiers-lieu">tiers-lieu</a>'
            . ' <a href="tel:+33980561408">09 80 56 14 08</a></p>';
        $save($good);
        $this->assertSame($page($good), file_get_contents($this->root . '/pages/accueil.json'));
        foreach (['<p>a</p><script>alert(1)</script>', '<p><img src="x" onerror="alert(1)"></p>',
            '<p onclick="alert(1)">a</p>', '<a href="javascript:alert(1)">x</a>', '<a href="java&#x09;script:alert(1)">x</a>',
            '<a href="//evil.example">x</a>', '<iframe src="https://x"></iframe>', '<p style="color:red">a</p>',
            '<!-- note -->', '<svg onload=alert(1)>', '<ol start="x"><li>a</li></ol>', '<ol type="disc"><li>a</li></ol>',
            '<ul start="3"><li>a</li></ul>', '<ol onclick="alert(1)"><li>a</li></ol>', '<p title="x">a</p>',
            '<a href="/x" onmouseover="alert(1)">x</a>'] as $bad) {
            try {
                $save($bad);
                $this->fail('Accepted: ' . $bad);
            } catch (depot_exception $e) {
                $this->assertSame(422, $e->getCode());
            }
        }
        $this->assertSame($page($good), file_get_contents($this->root . '/pages/accueil.json'));
        // A page is a single file: it cannot be deleted.
        $this->expectException(depot_exception::class);
        $depot->handle('deleteFiles', ['paths' => ['pages/accueil.json']]);
    }

    public function test_settings_files_cannot_be_deleted_or_broken(): void {
        $depot = new depot($this->root);
        foreach ([
            fn() => $depot->handle('deleteFiles', ['paths' => ['reglages/site.json']]),
            fn() => $depot->handle('persistEntry', ['dataFiles' => [['path' => 'reglages/site.json', 'raw' => '{pas du json']], 'assets' => []]),
            fn() => $depot->handle('persistEntry', ['dataFiles' => [['path' => 'documents.json', 'raw' => '{}', 'newPath' => 'evenements/documents.md']], 'assets' => []]),
            fn() => $depot->handle('persistEntry', ['dataFiles' => [['path' => 'documents.json', 'raw' => str_repeat('a', 300000)]], 'assets' => []]),
            fn() => $depot->handle('deleteFiles', ['paths' => ['documents.json']]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Accepted');
            } catch (depot_exception $e) {
                $this->assertContains($e->getCode(), [403, 413, 422]);
            }
        }
        $this->assertSame('{"nom":"Le FabLab de Nîmes"}', file_get_contents($this->root . '/reglages/site.json'));
        $this->assertSame('{"documents":[]}', file_get_contents($this->root . '/documents.json'));
    }

    public function test_a_change_asks_for_publication_and_is_journalled(): void {
        $publication = new publication($this->root);
        $this->assertSame('inconnu', $publication->status()['etat']);
        $this->assertTrue(depot::modifies('persistEntry'));
        $this->assertFalse(depot::modifies('getEntry'));

        // The journal keeps six months: an older line leaves at the next change, a recent one stays.
        file_put_contents($this->root . '/.journal', date('c', strtotime('-7 months')) . "\tAncien\tpersistEntry\tdocuments.json\n"
            . date('c', strtotime('-1 month')) . "\tRécent\tpersistEntry\tdocuments.json\n");
        $publication->request("Alice\tMartin", 'persistEntry', ['dataFiles' => [['path' => 'documents.json']]]);
        $this->assertSame('attente', $publication->status()['etat']);
        $journal = file_get_contents($this->root . '/.journal');
        $this->assertMatchesRegularExpression('~\tAlice Martin\tpersistEntry\tdocuments\.json\n$~', $journal);
        $this->assertStringNotContainsString('Ancien', $journal);
        $this->assertStringContainsString("\tRécent\t", $journal);

        // The server job publishes, removes the request and writes its result.
        unlink($this->root . '/.a-publier');
        file_put_contents($this->root . '/.publication.json', json_encode(['etat' => 'erreur', 'date' => '2027-01-01T10:00:00+01:00', 'message' => 'date invalide']));
        $this->assertSame(['etat' => 'erreur', 'date' => '2027-01-01T10:00:00+01:00', 'message' => 'date invalide'], $publication->status());

        $this->expectException(depot_exception::class);
        new publication('');
    }

    /**
     * Names that only differ from an accepted one by a line break at the end: "$" would let them through.
     *
     * @return array
     */
    public static function trailing_newlines(): array {
        return [
            'entry' => ['evenements/2027-01-01-voeux.md'],
            'machine' => ['machines/laser.json'],
            'settings' => ['reglages/site.json'],
            'page' => ['pages/accueil.json'],
            'list file' => ['documents.json'],
            'image' => ['medias/photo.png'],
            'pdf' => ['medias/programme.pdf'],
        ];
    }

    #[DataProvider('trailing_newlines')]
    public function test_a_name_ending_with_a_line_break_is_refused(string $path): void {
        $depot = new depot($this->root);
        foreach ([
            fn() => $depot->handle('getEntry', ['path' => "$path\n"]),
            fn() => $depot->handle('persistEntry', ['dataFiles' => [['path' => "$path\n", 'raw' => '{}']], 'assets' => []]),
            fn() => $depot->handle('persistMedia', ['asset' => ['path' => "$path\n", 'content' => self::png(), 'encoding' => 'base64']]),
            fn() => $depot->handle('deleteFiles', ['paths' => ["$path\n"]]),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Accepted: ' . json_encode("$path\n"));
            } catch (depot_exception $e) {
                $this->assertSame(403, $e->getCode());
            }
        }
    }

    public function test_an_image_or_a_pdf_still_named_by_the_content_is_not_deleted(): void {
        $depot = new depot($this->root);
        foreach (['photo.png', 'photo.png.webp', 'libre.png'] as $name) {
            file_put_contents($this->root . "/medias/$name", base64_decode(self::png()));
        }
        file_put_contents($this->root . '/medias/reglement.pdf', self::pdf());
        file_put_contents($this->root . '/evenements/2027-01-01-voeux.md', "---\ntitre: Vœux\nphoto: medias/photo.png\n---\n"
            . "Le règlement : /documents/reglement.pdf.");
        // JSON may write the slash as "\/"; a longer name that starts like another one does not count.
        file_put_contents($this->root . '/documents.json', '{"documents":[{"fichier":"medias\\/reglement.pdf"}],"x":"medias/libre.png.webp"}');

        foreach (['medias/photo.png' => ['evenements/2027-01-01-voeux.md'],
            'medias/reglement.pdf' => ['documents.json', 'evenements/2027-01-01-voeux.md']] as $path => $users) {
            try {
                $depot->handle('deleteFiles', ['paths' => [$path]]);
                $this->fail("Deleted while in use: $path");
            } catch (depot_exception $e) {
                $this->assertSame(409, $e->getCode());
                foreach ($users as $user) {
                    $this->assertStringContainsString($user, $e->getMessage(), 'The message says where it is used');
                }
            }
            $this->assertFileExists($this->root . '/' . $path);
        }

        $depot->handle('deleteFiles', ['paths' => ['medias/libre.png']]);
        $this->assertFileDoesNotExist($this->root . '/medias/libre.png');
        $this->assertCount(1, glob($this->root . '/.corbeille/*-medias-libre.png'), 'Kept in the trash');
    }

    public function test_an_entry_a_link_still_leads_to_is_neither_deleted_nor_moved(): void {
        $depot = new depot($this->root);
        foreach (['actualites', 'machines', 'pages'] as $folder) {
            mkdir($this->root . "/$folder");
        }
        file_put_contents($this->root . '/machines/laser.json', '{"nom":"Laser"}');
        file_put_contents($this->root . '/machines/laser-co2.json', '{"nom":"Laser CO2"}');
        file_put_contents($this->root . '/actualites/nouveau-laser.md', "---\ntitre: Nouveau laser\n---\n"
            . 'Voir [la machine](/machines/laser-co2/) et [les vœux](/agenda/2027-01-01-voeux.ics).');
        // JSON may write the slash as "\/"; a link from another site does not stop the build of this one.
        file_put_contents($this->root . '/pages/accueil.json',
            '{"texte":"<a href=\"\\/machines\\/laser-co2\\/\">Laser<\\/a>, https:\\/\\/exemple.fr\\/machines\\/laser\\/"}');

        foreach (['machines/laser-co2.json' => ['actualites/nouveau-laser.md', 'pages/accueil.json'],
            'evenements/2027-01-01-voeux.md' => ['actualites/nouveau-laser.md', '« Annulé »']] as $path => $words) {
            try {
                $depot->handle('deleteFiles', ['paths' => [$path]]);
                $this->fail("Deleted while a link leads to it: $path");
            } catch (depot_exception $e) {
                $this->assertSame(409, $e->getCode());
                foreach ($words as $word) {
                    $this->assertStringContainsString($word, $e->getMessage(), 'The message says where it is cited');
                }
            }
            $this->assertFileExists($this->root . '/' . $path);
        }
        $this->assertSame([], glob($this->root . '/.corbeille/*'), 'Nothing in the trash');
        try {
            $depot->handle('persistEntry', ['dataFiles' => [['path' => 'machines/laser-co2.json', 'raw' => '{"nom":"X"}',
                'newPath' => 'machines/laser-co2-bis.json']], 'assets' => []]);
            $this->fail('Moved while a link leads to it');
        } catch (depot_exception $e) {
            $this->assertSame(409, $e->getCode());
        }
        $this->assertSame('{"nom":"Laser CO2"}', file_get_contents($this->root . '/machines/laser-co2.json'));

        // A link to this site written in full, as pasted from the old one, stops the build like the others.
        file_put_contents($this->root . '/machines/decoupe.json', '{"nom":"Découpe"}');
        file_put_contents($this->root . '/pages/machines.json',
            '{"texte":"<a href=\"https:\\/\\/www.lefablab.fr\\/machines\\/decoupe\\/\">Découpe<\\/a>"}');
        try {
            $depot->handle('deleteFiles', ['paths' => ['machines/decoupe.json']]);
            $this->fail('Deleted while a link to the site written in full leads to it');
        } catch (depot_exception $e) {
            $this->assertStringContainsString('pages/machines.json', $e->getMessage());
        }

        // Only a longer name and another site name this one; a fiche goes with the only one that cites it.
        $depot->handle('deleteFiles', ['paths' => ['machines/laser.json']]);
        $depot->handle('deleteFiles', ['paths' => ['actualites/nouveau-laser.md', 'evenements/2027-01-01-voeux.md']]);
        $this->assertCount(3, glob($this->root . '/.corbeille/*'));
    }

    public function test_deletes_all_or_nothing(): void {
        $depot = new depot($this->root);
        file_put_contents($this->root . '/medias/a.png', base64_decode(self::png()));
        file_put_contents($this->root . '/medias/b.png', base64_decode(self::png()));
        file_put_contents($this->root . '/evenements/2027-01-01-voeux.md', "---\nphoto: medias/b.png\n---\n");
        foreach ([['medias/a.png', '../config.php'], ['medias/a.png', 'medias/b.png'], ['medias/a.png', ['x']]] as $paths) {
            try {
                $depot->handle('deleteFiles', ['paths' => $paths]);
                $this->fail('Accepted: ' . json_encode($paths));
            } catch (depot_exception $e) {
                $this->assertContains($e->getCode(), [403, 409]);
            }
            $this->assertFileExists($this->root . '/medias/a.png', 'Nothing deleted when one path is refused');
        }
        $this->assertSame('secret', file_get_contents($this->outside));
    }

    public function test_a_deleted_or_replaced_file_waits_thirty_days_in_the_trash(): void {
        $depot = new depot($this->root);
        $send = fn(string $bytes) => $depot->handle('persistMedia', ['asset' => ['path' => 'medias/programme.pdf',
            'content' => base64_encode($bytes), 'encoding' => 'base64']]);
        $send(self::pdf());
        $send(self::pdf());
        $this->assertSame([], glob($this->root . '/.corbeille/*'), 'The same file sent again replaces nothing');
        $send(self::pdf('/Lang(fr)'));
        $kept = glob($this->root . '/.corbeille/*-medias-programme.pdf');
        $this->assertCount(1, $kept, 'The replaced version is kept');
        $this->assertSame(self::pdf(), file_get_contents($kept[0]));
        $this->assertSame(self::pdf('/Lang(fr)'), file_get_contents($this->root . '/medias/programme.pdf'));

        $depot->handle('deleteFiles', ['paths' => ['evenements/2027-01-01-voeux.md']]);
        $this->assertCount(1, glob($this->root . '/.corbeille/*-evenements-2027-01-01-voeux.md'));

        // The trash is out of the editor's reach, and emptied of what waited more than 30 days at the next change.
        $old = $this->root . '/.corbeille/' . date('Ymd-His', strtotime('-31 days')) . '-0000-medias-ancien.png';
        $recent = $this->root . '/.corbeille/' . date('Ymd-His', strtotime('-29 days')) . '-0000-medias-recent.png';
        file_put_contents($old, 'x');
        file_put_contents($recent, 'x');
        $depot->handle('persistEntry', ['dataFiles' => [['path' => 'reglages/site.json', 'raw' => '{}']], 'assets' => []]);
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
        $this->expectException(depot_exception::class);
        $depot->handle('getMediaFile', ['path' => '.corbeille/' . basename($recent)]);
    }

    public function test_a_failed_move_or_request_is_reported(): void {
        $depot = new depot($this->root);
        mkdir($this->root . '/evenements/2027-01-02-voeux.md');  // a folder in the way: the rename fails
        try {
            $depot->handle('persistEntry', ['dataFiles' => [['path' => 'evenements/2027-01-01-voeux.md', 'raw' => 'x',
                'newPath' => 'evenements/2027-01-02-voeux.md']], 'assets' => []]);
            $this->fail('A failed rename was reported as done');
        } catch (depot_exception $e) {
            $this->assertSame(500, $e->getCode());
        }
        file_put_contents($this->root . '/medias/a.png', base64_decode(self::png()));
        chmod($this->root . '/medias', 0555);
        try {
            $depot->handle('deleteFiles', ['paths' => ['medias/a.png']]);
            $this->fail('A failed deletion was reported as done');
        } catch (depot_exception $e) {
            $this->assertSame(500, $e->getCode());
        } finally {
            chmod($this->root . '/medias', 0777);
        }
        $this->assertFileExists($this->root . '/medias/a.png');

        mkdir($this->root . '/.a-publier');  // a folder in the way: the request cannot be written
        $this->expectExceptionCode(500);
        (new publication($this->root))->request('Alice', 'persistEntry', ['dataFiles' => [['path' => 'documents.json']]]);
    }

    public function test_the_media_list_sends_thumbnails_and_never_follows_a_link(): void {
        $depot = new depot($this->root);
        $image = imagecreatetruecolor(1600, 800);
        $depot->handle('persistMedia', ['asset' => ['path' => 'medias/grande.png',
            'content' => base64_encode(self::encoded($image, 'imagepng')), 'encoding' => 'base64']]);
        symlink($this->outside, $this->root . '/medias/fuite.png');

        $liste = $depot->handle('getMedia', ['mediaFolder' => 'medias']);
        $this->assertSame(['grande.png'], array_column($liste, 'name'), 'A link planted in the folder is not listed');
        $this->assertSame([400, 200], array_slice(getimagesizefromstring(base64_decode($liste[0]['content'])), 0, 2));
        $this->assertSame(hash_file('sha256', $this->root . '/medias/grande.png'), $liste[0]['id']);
        $this->assertSame([1600, 800], array_slice(getimagesizefromstring(base64_decode(
            $depot->handle('getMediaFile', ['path' => 'medias/grande.png'])['content'])), 0, 2), 'The whole image on demand');
        $this->assertCount(1, glob($this->root . '/.vignettes/*'), 'Made once, then read again');

        unlink($this->root . '/medias/fuite.png');
        $depot->handle('deleteFiles', ['paths' => ['medias/grande.png']]);
        $this->assertSame([], $depot->handle('getMedia', ['mediaFolder' => 'medias']));
        $this->assertSame([], glob($this->root . '/.vignettes/*'), 'The thumbnail of a deleted image goes too');
    }

    public function test_a_refused_file_name_says_which_names_are_accepted(): void {
        try {
            (new depot($this->root))->handle('persistMedia', ['asset' => ['path' => 'medias/_dsc0042.jpg',
                'content' => self::png(), 'encoding' => 'base64']]);
            $this->fail('Accepted');
        } catch (depot_exception $e) {
            $this->assertSame(403, $e->getCode());
            $this->assertStringContainsString('commencer par une lettre ou un chiffre', $e->getMessage());
        }
    }

    public function test_a_title_that_makes_no_address_is_refused_in_words(): void {
        $depot = new depot($this->root);
        foreach (['evenements/2026-12-24-essai-~-test.md' => 'Titre refusé', 'machines/_laser.json' => 'Titre refusé',
            'evenements/porte.php' => 'Fichier non autorisé', 'machines/laser.md' => 'Fichier non autorisé',
            'evenements/../config~.md' => 'Fichier non autorisé'] as $path => $message) {
            try {
                $depot->handle('getEntry', ['path' => $path]);
                $this->fail("Accepted: $path");
            } catch (depot_exception $e) {
                $this->assertSame(403, $e->getCode());
                $this->assertStringContainsString($message, $e->getMessage(), $path);
            }
        }
    }

    public function test_lists_each_collection_of_the_forms_and_nothing_else(): void {
        $depot = new depot($this->root);
        mkdir($this->root . '/machines');
        file_put_contents($this->root . '/machines/laser.json', '{"nom":"Découpe laser"}');
        file_put_contents($this->root . '/machines/notes.md', 'ignored');
        $this->assertSame(['machines/laser.json'],
            array_column(array_column($depot->handle('entriesByFolder', ['folder' => 'machines', 'extension' => 'json']), 'file'), 'path'));
        $this->assertSame([], $depot->handle('entriesByFolder', ['folder' => 'actualites', 'extension' => 'md']));
        foreach ([['machines', 'md'], ['evenements', 'json'], ['membres', 'json'], ['pages', 'json'], ['medias', 'png']] as [$folder, $ext]) {
            try {
                $depot->handle('entriesByFolder', ['folder' => $folder, 'extension' => $ext]);
                $this->fail("Listed: $folder/*.$ext");
            } catch (depot_exception $e) {
                $this->assertSame(403, $e->getCode());
            }
        }
    }
}
