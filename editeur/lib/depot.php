<?php
require_once __DIR__ . '/depot_exception.php';

/**
 * File store behind the site editor: the server side of Decap CMS's "proxy" protocol, limited to the content files
 * of the public site. Everything the editor can read, write or delete is named by the patterns below; any other
 * path is refused, so an editor account can change the content of the site but never its code.
 * Every pattern ends with \z: "$" would also accept a name followed by a line break.
 */
class depot {
    /** Entries the editor may create, rename and delete. The editor cuts a name at 200 bytes and keeps "_". */
    private const ENTRIES = '~^(?:(?:evenements|actualites|projets)/[a-z0-9][a-z0-9_-]{0,199}\.md'
        . '|machines/[a-z0-9][a-z0-9_-]{0,199}\.json)\z~';
    /** Single files: always present, never deleted or renamed. */
    private const SINGLETONS = '~^(?:partenaires|documents|reglages/(?:site|adhesion|association|espaces)|pages/[a-z0-9][a-z0-9-]{0,59})\.json\z~';
    /** Tags the rich text of a page (pages/*.json, page editor) may hold. Kept in step with src/blocs/riche.ts. */
    private const RICH_TAGS = ['p', 'br', 'strong', 'em', 'u', 's', 'a', 'ul', 'ol', 'li', 'h2', 'h3', 'blockquote'];
    private const SAFE_LINK = '~^(https?://|mailto:|tel:|/(?!/)|#)~i';
    /** Uploaded images. No SVG: it can carry scripts and would be served from the site's own address. */
    private const MEDIA = '~^medias/[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.(?:png|jpe?g|webp|avif|gif)\z~';
    /** @var string Public documents (press releases…), served by the site at /documents/<name>.pdf. */
    private const DOCUMENT = '~^medias/[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf\z~';
    private const FOLDERS = ['evenements' => 'md', 'actualites' => 'md', 'projets' => 'md', 'machines' => 'json'];
    /** Where the site shows each folder's entries: evenements/<id>.md is the page /agenda/<id>/. */
    private const ADDRESSES = ['evenements' => 'agenda', 'actualites' => 'le-blog', 'projets' => 'actions-et-projets',
        'machines' => 'machines'];
    private const MAX_DATA_BYTES = 262144;
    private const MAX_MEDIA_BYTES = 8388608;
    private const MAX_DOCUMENT_BYTES = 10485760;
    /** Longest side of a stored image, in pixels: a larger one is reduced when it is uploaded. */
    private const MAX_MEDIA_SIDE = 2000;
    /** Largest image opened to be reduced (a 24-megapixel phone photo fits): its pixels are held in memory, four
     *  bytes each, twice that while a PNG is read: 100 to 200 MB here. */
    private const MAX_MEDIA_PIXELS = 25000000;
    /** JPEG and WebP quality of a reduced image: the site build compresses it once more. */
    private const MEDIA_QUALITY = 85;
    private const MIMES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
        'avif' => 'image/avif', 'gif' => 'image/gif'];
    /** Where a deleted file, or an image or a PDF about to be replaced, waits TRASH_DAYS days (docs/guide-editeur.md
     *  §7). Hidden, like the folders below: never served by this API, built into the site nor kept in a snapshot. */
    private const TRASH = '.corbeille';
    private const TRASH_DAYS = 30;
    /** Small copies of the images for the media list, named after the hash of their image. */
    private const THUMBS = '.vignettes';
    /** Longest side of an image in the media list: the editor loads that list each time a fiche opens. */
    private const THUMB_SIDE = 400;

    /** @var string Absolute path of the content folder, without trailing slash. */
    private string $root;

    /**
     * @param string $root Content folder (contenu/ of the site sources).
     * @throws depot_exception When the folder is missing.
     */
    public function __construct(string $root) {
        $real = realpath($root);
        if ($real === false || !is_dir($real)) {
            throw new depot_exception('Dossier de contenu introuvable.', 500);
        }
        $this->root = $real;
    }

    /**
     * Runs one action of the proxy protocol.
     *
     * @param string $action Action name.
     * @param array $params Action parameters, as sent by the editor.
     * @return mixed JSON-serialisable answer.
     * @throws depot_exception On a refused path, an oversized or malformed file, or an unknown action.
     */
    public function handle(string $action, array $params): mixed {
        if (self::modifies($action)) {
            $this->purge_trash();
        }
        switch ($action) {
            case 'info':
                return ['repo' => 'lefablab', 'publish_modes' => ['simple'], 'type' => 'local_fs'];
            case 'entriesByFolder':
                return $this->entries_by_folder((string) ($params['folder'] ?? ''), (string) ($params['extension'] ?? ''));
            case 'entriesByFiles':
                return array_map(fn($f) => $this->entry((string) ($f['path'] ?? ''), $f['label'] ?? null),
                    array_values((array) ($params['files'] ?? [])));
            case 'getEntry':
                return $this->entry((string) ($params['path'] ?? ''));
            case 'persistEntry':
                return $this->persist_entry($params);
            case 'getMedia':
                return $this->media_list((string) ($params['mediaFolder'] ?? ''));
            case 'getMediaFile':
                return $this->media_file($this->checked((string) ($params['path'] ?? ''), self::MEDIA, self::DOCUMENT));
            case 'persistMedia':
                return $this->media_file($this->write_media((array) ($params['asset'] ?? [])));
            case 'deleteFile':
                $this->delete([$params['path'] ?? '']);
                return ['message' => 'deleted'];
            case 'deleteFiles':
                $this->delete((array) ($params['paths'] ?? []));
                return ['message' => 'deleted'];
            case 'getDeployPreview':
                return null;
            default:
                // Editorial-workflow and notes actions are not offered: the editor runs in simple mode.
                throw new depot_exception('Action non prise en charge.', 422);
        }
    }

    /**
     * Whether an action changes the content (and so calls for a new publication of the site).
     *
     * @param string $action Action name.
     * @return bool
     */
    public static function modifies(string $action): bool {
        return in_array($action, ['persistEntry', 'persistMedia', 'deleteFile', 'deleteFiles'], true);
    }

    /**
     * Validates a relative path against a pattern and makes sure it cannot leave the content folder.
     *
     * @param string $path Path relative to the content folder.
     * @param string ...$patterns Accepted patterns.
     * @return string The same path, safe to append to the root.
     * @throws depot_exception
     */
    private function checked(string $path, string ...$patterns): string {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $ok = false;
        foreach ($patterns as $pattern) {
            $ok = $ok || preg_match($pattern, $path) === 1;
        }
        if (!$ok || str_contains($path, '..')) {
            // A title gives its file name: the editor keeps "~" and a leading "_", which make no address.
            if (preg_match('~^(?:evenements|actualites|projets)/[^/]+\.md\z|^machines/[^/]+\.json\z~', $path)) {
                throw new depot_exception('Titre refusé : retirez-en le signe « ~ » (ou un « _ » placé au début), il ne peut pas '
                    . "servir dans l'adresse de la page.", 403);
            }
            $why = str_starts_with($path, 'medias/') && !str_contains($path, '..')
                ? 'Nom de fichier refusé : il doit commencer par une lettre ou un chiffre, puis seulement des lettres sans '
                    . 'accent, des chiffres, des points, des tirets ou « _ » (100 caractères au plus). Renommez le fichier : '
                : 'Fichier non autorisé : ';
            throw new depot_exception($why . substr(preg_replace('~[^\w./-]~u', '?', $path), 0, 120), 403);
        }
        // A link planted in the folder must not lead outside it: the nearest existing parent has to be inside.
        $parent = realpath(dirname($this->root . '/' . $path));
        $target = realpath($this->root . '/' . $path);
        foreach ([$parent, $target] as $real) {
            if ($real !== false && $real !== $this->root && !str_starts_with($real, $this->root . DIRECTORY_SEPARATOR)) {
                throw new depot_exception('Fichier non autorisé.', 403);
            }
        }
        return $path;
    }

    /**
     * One entry in the shape the editor expects.
     *
     * @param string $path Relative path.
     * @param string|null $label Optional label echoed back.
     * @return array
     */
    private function entry(string $path, ?string $label = null): array {
        $path = $this->checked($path, self::ENTRIES, self::SINGLETONS);
        $content = @file_get_contents($this->root . '/' . $path);
        $file = ['path' => $path, 'id' => $content === false ? null : hash('sha256', $content)];
        if ($label !== null) {
            $file['label'] = (string) $label;
        }
        return ['data' => $content === false ? null : $content, 'file' => $file];
    }

    /**
     * Entries of a folder collection.
     *
     * @param string $folder Folder name.
     * @param string $extension File extension, without dot.
     * @return array
     */
    private function entries_by_folder(string $folder, string $extension): array {
        $folder = trim($folder, '/');
        $extension = ltrim($extension, '.');
        if ((self::FOLDERS[$folder] ?? null) !== $extension) {
            throw new depot_exception('Dossier non autorisé.', 403);
        }
        $entries = [];
        foreach (glob($this->root . '/' . $folder . '/*.' . $extension) ?: [] as $file) {
            $path = $folder . '/' . basename($file);
            if (preg_match(self::ENTRIES, $path)) {
                $entries[] = $this->entry($path);
            }
        }
        return $entries;
    }

    /**
     * Saves the data files of an entry, its new images, and renames it when its address changed.
     *
     * @param array $params Protocol parameters.
     * @return array
     */
    private function persist_entry(array $params): array {
        $datafiles = (array) ($params['dataFiles'] ?? (isset($params['entry']) ? [$params['entry']] : []));
        $assets = (array) ($params['assets'] ?? []);
        if ($datafiles === []) {
            throw new depot_exception('Aucun contenu à enregistrer.', 422);
        }
        // Validate everything first: nothing is written when one item is refused.
        $writes = [];
        $moves = [];
        foreach ($datafiles as $datafile) {
            $path = $this->checked((string) ($datafile['path'] ?? ''), self::ENTRIES, self::SINGLETONS);
            // The build knows the pages by name (src/data/pages.ts): another file would show nowhere and never go away.
            if (str_starts_with($path, 'pages/') && !is_file($this->root . '/' . $path)) {
                throw new depot_exception("Cette page n'existe pas : l'éditeur modifie les pages du site, il n'en crée pas.", 422);
            }
            $raw = (string) ($datafile['raw'] ?? '');
            if (strlen($raw) > self::MAX_DATA_BYTES) {
                throw new depot_exception('Contenu trop volumineux.', 413);
            }
            if (str_ends_with($path, '.json') && !is_array(json_decode($raw, true))) {
                throw new depot_exception('Contenu illisible (JSON attendu).', 422);
            }
            // Content is never code: the editor (/admin/) shares the site's address, so a script in a page of the
            // site could act on an editor's session. The site build strips HTML too; this gives the editor a message.
            // Same rule as src/lib/markdown.mjs: no raw HTML, links to web pages, e-mail, phones or the site itself only.
            if (str_ends_with($path, '.md')) {
                // "](destination" and anything that can be a reference definition "]: destination", wherever it stands.
                preg_match_all('~\]\(\s*<?([^)\s>]*)|\]:\s*<?(\S*)~', $raw, $links, PREG_SET_ORDER);
                $unsafe = array_filter($links, static fn(array $m): bool =>
                    !preg_match(self::SAFE_LINK, ($m[2] ?? '') !== '' ? $m[2] : ($m[1] ?? '')));
                // "<https://…>" and "<mailto:…>": what Decap writes for a link whose text is its own address.
                $text = preg_replace('~<(?:https?://|mailto:)[^\s<>]+>~i', '', $raw);
                if (preg_match('~<\s*[/!?]?\s*[a-z]~i', $text) || $unsafe !== []) {
                    throw new depot_exception('Le code HTML et les liens autres que https://, mailto:, tel: ou internes au site ne sont '
                        . 'pas acceptés : gardez du texte simple, et écrivez les liens sous la forme [texte](https://…).', 422);
                }
            }
            if (str_starts_with($path, 'pages/') && !self::rich_text_ok(json_decode($raw, true))) {
                throw new depot_exception('Seuls le gras, l\'italique, les liens (https://, mailto:, tel: ou internes au site), les '
                    . 'listes et les intertitres sont acceptés dans les textes : retirez le code collé ou le lien.', 422);
            }
            $writes[$path] = $raw;
            if (!empty($datafile['newPath'])) {
                // Only entries move, and only within their own folder.
                $newpath = $this->checked((string) $datafile['newPath'], self::ENTRIES);
                $path = $this->checked($path, self::ENTRIES);
                if (dirname($newpath) !== dirname($path) || is_file($this->root . '/' . $newpath)) {
                    throw new depot_exception('Renommage refusé.', 409);
                }
                $users = $this->users_of($path, [$path]);
                if ($users !== '') {
                    throw new depot_exception("Cette fiche est encore citée dans $users : son adresse ne peut pas changer. "
                        . "Retirez d'abord ces liens, sinon la publication du site s'arrête.", 409);
                }
                $moves[$path] = $newpath;
            }
        }
        $images = array_map(fn($asset) => $this->decoded_media((array) $asset), $assets);
        foreach ($writes as $path => $raw) {
            $this->write($path, $raw);
        }
        foreach ($images as [$path, $bytes]) {
            $this->write($path, $bytes);
        }
        foreach ($moves as $from => $to) {
            if (!@rename($this->root . '/' . $from, $this->root . '/' . $to)) {
                throw new depot_exception("La fiche est enregistrée, mais son adresse n'a pas pu changer : prévenez "
                    . "l'administrateur du serveur.", 500);
            }
        }
        return ['message' => 'entry persisted'];
    }

    /**
     * Whether every text of a page holds only the rich-text tags, with no attribute but those the page editor writes:
     * a safe address on <a> (and rel, target, class, title), where a numbered list starts and how it counts on <ol>.
     * Same rule as verifier() in src/blocs/champs.ts; the site build filters the HTML once more.
     *
     * @param mixed $value Decoded page, or a part of it.
     * @return bool
     */
    private static function rich_text_ok(mixed $value): bool {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                if (!self::rich_text_ok($key) || !self::rich_text_ok($item)) {
                    return false;
                }
            }
            return true;
        }
        if (!is_string($value)) {
            return true;
        }
        $rest = preg_replace_callback('~<\s*/?\s*([a-z0-9]+)((?:\s+[a-z-]+\s*=\s*"[^"]*")*)\s*/?\s*>~i',
            static function (array $m): string {
                $tag = strtolower($m[1]);
                if (!in_array($tag, self::RICH_TAGS, true)) {
                    return $m[0];
                }
                preg_match_all('~([a-z-]+)\s*=\s*"([^"]*)"~i', $m[2], $attributes, PREG_SET_ORDER);
                foreach ($attributes as [, $name, $content]) {
                    $name = strtolower($name);
                    $ok = match ($tag) {
                        'a' => $name === 'href' ? preg_match(self::SAFE_LINK, trim(html_entity_decode($content))) === 1
                            : in_array($name, ['rel', 'target', 'class', 'title'], true),
                        'ol' => ($name === 'start' && preg_match('~^-?[0-9]{1,9}\z~', trim($content)) === 1)
                            || ($name === 'type' && preg_match('~^[1aAiI]\z~', trim($content)) === 1),
                        default => false,
                    };
                    if (!$ok) {
                        return $m[0];
                    }
                }
                return '';
            }, $value);
        return !preg_match('~<\s*(!|[/?]?\s*[a-z])~i', (string) $rest);
    }

    /**
     * Checks an uploaded image or PDF: allowed name, size, and content that really is the announced kind of file.
     *
     * @param array $asset ['path' => string, 'content' => string, 'encoding' => 'base64'].
     * @return array{0: string, 1: string} Relative path and bytes.
     */
    private function decoded_media(array $asset): array {
        $path = $this->checked((string) ($asset['path'] ?? ''), self::MEDIA, self::DOCUMENT);
        $bytes = ($asset['encoding'] ?? '') === 'base64' ? base64_decode((string) ($asset['content'] ?? ''), true) : false;
        if ($bytes === false || $bytes === '') {
            throw new depot_exception('Fichier illisible.', 422);
        }
        if (preg_match(self::DOCUMENT, $path)) {
            return [$path, self::plain_pdf($bytes)];
        }
        if (strlen($bytes) > self::MAX_MEDIA_BYTES) {
            throw new depot_exception('Image trop lourde (8 Mo au plus).', 413);
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info['mime'] ?? '') !== self::MIMES[$extension]) {
            throw new depot_exception("Ce fichier n'est pas une image " . strtoupper($extension) . ' valide.', 422);
        }
        return [$path, $this->reduced($bytes, $info)];
    }

    /**
     * Checks an uploaded PDF: whole (header and end mark), not too heavy, and with nothing that acts by itself.
     *
     * @param string $bytes File as uploaded.
     * @return string The same bytes.
     * @throws depot_exception
     */
    private static function plain_pdf(string $bytes): string {
        if (strlen($bytes) > self::MAX_DOCUMENT_BYTES) {
            throw new depot_exception('PDF trop lourd (10 Mo au plus) : enregistrez-le en « taille réduite ».', 413);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!str_starts_with($bytes, '%PDF-') || !str_contains(substr($bytes, -1024), '%%EOF') || $mime !== 'application/pdf') {
            throw new depot_exception("Ce fichier n'est pas un PDF complet.", 422);
        }
        // Only the structure is read: stream bodies (photos, fonts) are compressed, close to random, and spell
        // "/JS " by chance about once in 20 MB. Cut with strpos, not a regex that could give up on a large stream.
        // Two places still hold structure: names written in #xx code (/J#61vaScript is /JavaScript), and object
        // streams (/ObjStm), compressed lists of objects, read once inflated.
        $decoded = static fn(string $text): string =>
            preg_replace_callback('~#([0-9A-Fa-f]{2})~', static fn(array $m): string => chr(hexdec($m[1])), $text);
        $structure = '';
        $at = 0;
        while (($start = strpos($bytes, 'stream', $at)) !== false && ($end = strpos($bytes, 'endstream', $start + 6)) !== false) {
            $before = $decoded(substr($bytes, $at, $start - $at));
            $structure .= $before;
            if (preg_match('~/ObjStm(?![A-Za-z])~', $before)) {
                // The data starts after the end of line that follows "stream"; inflating stops at its own end.
                $data = substr($bytes, $start + 6, $end - $start - 6);
                $data = substr($data, str_starts_with($data, "\r\n") ? 2 : (str_starts_with($data, "\n") ? 1 : 0));
                // Read only when inflating alone gives the objects: a predictor or a second filter would hide them.
                $filter = preg_match_all('~/Filter\s*(\[[^\]]*\]|/[^\s/<>\[\]()]+)~', $before, $m) === 1
                    ? trim($m[1][0], "[] \t\r\n") : '';
                $objects = $filter === '/FlateDecode' && !preg_match('~/DecodeParms(?![A-Za-z])~', $before)
                    ? @gzuncompress($data, self::MAX_DOCUMENT_BYTES) : false;
                if ($objects === false) {
                    throw new depot_exception("Ce PDF n'a pas pu être vérifié : enregistrez-le de nouveau en PDF simple "
                        . '(Imprimer > Enregistrer au format PDF).', 422);
                }
                $structure .= $decoded($objects);
            }
            $at = $end + 9;
        }
        $structure .= $decoded(substr($bytes, $at));
        // shortcut: a file built to fool this cut (the word "stream" inside a dictionary) still gets through; browsers'
        // PDF viewers run scripts in a sandbox. Check with a real PDF parser if documents ever come from outside.
        if (preg_match('~/(JavaScript|JS|Launch|EmbeddedFiles?|RichMedia)(?![A-Za-z])~', $structure)) {
            throw new depot_exception('Ce PDF contient un script, un programme ou un fichier joint : '
                . 'enregistrez-le de nouveau en PDF simple (Imprimer > Enregistrer au format PDF).', 422);
        }
        return $bytes;
    }

    /**
     * Brings an image back to MAX_MEDIA_SIDE pixels on its longest side (a photo straight from a phone weighs several
     * megabytes), or to the side of a thumbnail (see media_list()).
     *
     * @param string $bytes Image as uploaded.
     * @param array $info What getimagesizefromstring() says about it.
     * @param int $side Longest side wanted, in pixels.
     * @return string Image to store: the same bytes when it is small enough.
     * @throws depot_exception When the image is too large and cannot be reduced here.
     */
    private function reduced(string $bytes, array $info, int $side = self::MAX_MEDIA_SIDE): string {
        [$width, $height] = $info;
        if (max($width, $height) <= $side) {
            return $bytes;
        }
        $refused = new depot_exception("Image trop grande ($width × $height pixels) : le serveur n'a pas pu la réduire. "
            . 'Envoyez-la avec ' . self::MAX_MEDIA_SIDE . ' pixels au plus de côté.', 413);
        $isjpeg = $info['mime'] === 'image/jpeg';
        if ($isjpeg && !function_exists('exif_read_data')) {
            // Redrawing a photo loses its "turn me to display" note: without it the photo would be stored sideways.
            throw new depot_exception("Le serveur ne sait pas réduire les photos (extension PHP « exif » absente) : prévenez "
                . 'son administrateur, ou envoyez la photo avec ' . self::MAX_MEDIA_SIDE . ' pixels au plus de côté.', 413);
        }
        // GIF (maybe animated) and AVIF are not redrawn here.
        $image = in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)
            && $width * $height <= self::MAX_MEDIA_PIXELS ? @imagecreatefromstring($bytes) : false;
        if ($image === false) {
            throw $refused;
        }
        $ratio = $side / max($width, $height);
        $small = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        imagealphablending($small, false);  // Transparency is copied, not painted over black.
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, imagesx($small), imagesy($small), $width, $height);
        unset($image);
        if ($isjpeg) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);
            $orientation = (int) (@exif_read_data($stream)['Orientation'] ?? 1);
            fclose($stream);
            // The eight EXIF orientations: a turn (anticlockwise for GD), then a mirror for 2, 4, 5 and 7.
            $angle = [3 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
            $small = $angle === 0 ? $small : imagerotate($small, $angle, 0);
            if (in_array($orientation, [2, 4, 5, 7], true)) {
                imageflip($small, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
            }
        }
        ob_start();
        $done = match ($info['mime']) {
            'image/jpeg' => imagejpeg($small, null, self::MEDIA_QUALITY),
            'image/png' => imagepng($small),
            'image/webp' => imagewebp($small, null, self::MEDIA_QUALITY),
        };
        $reduced = (string) ob_get_clean();
        if ($done && $isjpeg) {
            // GD writes the start mark and its own header (APP0): the colour profile goes right after them.
            $after = ($reduced[3] ?? '') === "\xE0" ? 4 + unpack('n', $reduced, 4)[1] : 2;
            $reduced = substr_replace($reduced, self::jpeg_profile($bytes), $after, 0);
        }
        if (!$done || $reduced === '' || strlen($reduced) > self::MAX_MEDIA_BYTES) {
            throw $refused;
        }
        return $reduced;
    }

    /**
     * Colour profile of a JPEG, as the header segments that carry it (APP2 "ICC_PROFILE"). An iPhone photo is in
     * Display P3: redrawn without its profile, its colours would be read as sRGB and come out dull on the site.
     * shortcut: the profile of a PNG or WebP (a screenshot) is not carried over; copy their iCCP/ICCP chunk the
     * same way if screenshots ever look off.
     *
     * @param string $bytes JPEG as uploaded.
     * @return string Segments to put in the redrawn JPEG, '' when it has no profile.
     */
    private static function jpeg_profile(string $bytes): string {
        $segments = '';
        // Headers follow the start mark, each one "FF, kind, length on two bytes, data", up to the picture (FF DA).
        for ($at = 2; $at + 4 <= strlen($bytes) && $bytes[$at] === "\xFF" && $bytes[$at + 1] !== "\xDA"; $at += 2 + $length) {
            $length = unpack('n', $bytes, $at + 2)[1];
            if ($bytes[$at + 1] === "\xE2" && substr($bytes, $at + 4, 12) === "ICC_PROFILE\0") {
                $segments .= substr($bytes, $at, 2 + $length);
            }
        }
        return $segments;
    }

    /**
     * Stores an uploaded image or PDF.
     *
     * @param array $asset Protocol asset.
     * @return string Relative path of the stored image.
     */
    private function write_media(array $asset): string {
        [$path, $bytes] = $this->decoded_media($asset);
        $this->write($path, $bytes);
        return $path;
    }

    /**
     * Writes a file in one step (temporary file, then rename), so a reader never sees half a file.
     *
     * @param string $path Checked relative path.
     * @param string $bytes Content.
     */
    private function write(string $path, string $bytes): void {
        $target = $this->root . '/' . $path;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0775, true) && !is_dir(dirname($target))) {
            throw new depot_exception("Écriture impossible dans le dossier de contenu.", 500);
        }
        // Decap replaces an image or a PDF by sending a new one under the same name: the old one is kept first.
        if (str_starts_with($path, 'medias/') && is_file($target) && hash_file('sha256', $target) !== hash('sha256', $bytes)) {
            $this->trash($path, true);
        }
        $temp = $target . '.tmp' . bin2hex(random_bytes(4));
        if (file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes) || !rename($temp, $target)) {
            @unlink($temp);
            throw new depot_exception("Écriture impossible dans le dossier de contenu.", 500);
        }
        @chmod($target, 0664);
    }

    /**
     * Deletes entries, images or PDFs, all or none, into TRASH. Single files (settings, pages, partners) cannot be
     * deleted, nor an entry, an image or a PDF the content still names: the site would lose the photo without a word,
     * or stop publishing on the broken link.
     *
     * @param array $paths Relative paths.
     * @throws depot_exception
     */
    private function delete(array $paths): void {
        $paths = array_map(fn(mixed $path): string => $this->checked(is_string($path) ? $path : '', self::ENTRIES,
            self::MEDIA, self::DOCUMENT), array_values($paths));
        foreach ($paths as $path) {
            $users = $this->users_of($path, $paths);
            if ($users !== '' && !str_starts_with($path, 'medias/')) {
                throw new depot_exception("Cette fiche est encore citée dans $users : elle n'est pas supprimée. Retirez "
                    . "d'abord ces liens, sinon la publication du site s'arrête."
                    . (str_starts_with($path, 'evenements/') ? ' Pour une séance annulée, choisissez plutôt le statut '
                        . '« Annulé » : sa page le dira.' : ''), 409);
            }
            if ($users !== '') {
                // Decap also asks for this deletion before sending a file of the same name, and sends it anyway: at once
                // from the media library, but only with the fiche (at its next save) when sent from a fiche.
                throw new depot_exception(basename($path) . " sert encore dans $users : il n'est pas supprimé. Retirez-le "
                    . "d'abord de ces fiches ou pages. (Si vous le remplaciez par un fichier du même nom : depuis l'onglet "
                    . "Médias, c'est fait ; depuis une fiche, ce sera fait quand vous la publierez. L'ancien est gardé "
                    . self::TRASH_DAYS . ' jours.)', 409);
            }
        }
        foreach ($paths as $path) {
            $this->trash($path);
        }
    }

    /**
     * Content files that still name an image or a PDF ("medias/<name>" in a field, or "/documents/<name>", the
     * address of a PDF on the site, in a text), or link to the page of an entry ("/agenda/<id>/", "/agenda/<id>.ics").
     *
     * @param string $path Checked path "medias/<name>", or of an entry.
     * @param string[] $except Paths not to count (the files deleted with it).
     * @return string Their paths, relative to the content folder, as a list to read; empty when none.
     */
    private function users_of(string $path, array $except = []): string {
        // Not followed by more of a name: medias/a.jpg is not medias/a.jpg.webp, but may end a sentence. JSON may
        // write the slash as "\/". A link from another site (https://…/agenda/<id>/) does not stop the build; one to
        // this site written in full (https://lefablab.fr/agenda/<id>/) does, as src/lib/liens.mjs checks it.
        $pattern = str_starts_with($path, 'medias/')
            ? '~(?:medias\\\\?/|/documents/)' . preg_quote(basename($path), '~') . '(?![\w-]|\.\w)~'
            : '~(?:(?<![\w.\\\\-])|(?<=[/.]lefablab\.fr))\\\\?/' . self::ADDRESSES[dirname($path)] . '\\\\?/'
                . preg_quote(pathinfo($path, PATHINFO_FILENAME), '~') . '(?![\w-])~';
        $users = [];
        foreach ([...glob($this->root . '/*.json') ?: [], ...glob($this->root . '/*/*.json') ?: [],
            ...glob($this->root . '/*/*.md') ?: []] as $file) {
            $user = substr($file, strlen($this->root) + 1);
            if (is_file($file) && !is_link($file) && !in_array($user, $except, true)
                && preg_match($pattern, (string) file_get_contents($file))) {
                $users[] = $user;
            }
        }
        $more = count($users) - 5;
        return implode(', ', array_slice($users, 0, 5)) . ($more > 0 ? " (et $more autre" . ($more > 1 ? 's)' : ')') : '');
    }

    /**
     * Puts a content file in TRASH for TRASH_DAYS days: moved there when it is deleted, copied when a new file is
     * about to take its place (so the site never sees the name missing).
     *
     * @param string $path Checked relative path; nothing happens when no file has this name.
     * @param bool $copy Copy instead of moving.
     * @throws depot_exception When the file cannot be put aside.
     */
    private function trash(string $path, bool $copy = false): void {
        $from = $this->root . '/' . $path;
        if (!is_file($from)) {
            return;
        }
        $dir = $this->root . '/' . self::TRASH;
        // The date first: what purge_trash() reads, and the order in which the administrator finds them.
        $to = sprintf('%s/%s-%s-%s', $dir, date('Ymd-His'), bin2hex(random_bytes(2)), str_replace('/', '-', $path));
        if ((!is_dir($dir) && !@mkdir($dir, 0770) && !is_dir($dir)) || !($copy ? @copy($from, $to) : @rename($from, $to))) {
            throw new depot_exception("Le fichier n'a pas pu être mis à la corbeille : prévenez l'administrateur du serveur.", 500);
        }
    }

    /** Empties TRASH of what has waited there more than TRASH_DAYS days. */
    private function purge_trash(): void {
        $limit = date('Ymd-His', strtotime('-' . self::TRASH_DAYS . ' days'));
        foreach (glob($this->root . '/' . self::TRASH . '/*') ?: [] as $old) {
            if (strcmp(substr(basename($old), 0, 15), $limit) < 0) {
                @unlink($old);  // One left behind goes at the next change.
            }
        }
    }

    /**
     * Images and PDFs of the media folder.
     *
     * @param string $folder Folder asked by the editor.
     * @return array
     */
    private function media_list(string $folder): array {
        if (trim($folder, '/') !== 'medias') {
            throw new depot_exception('Dossier non autorisé.', 403);
        }
        // The editor's protocol takes every file in one answer, at each opening of a fiche: images go as thumbnails
        // (the editor shows them, and never sends them back), PDFs by name only (getMediaFile gives a whole file).
        $files = [];
        $thumbs = [];
        foreach (glob($this->root . '/medias/*') ?: [] as $file) {
            $path = 'medias/' . basename($file);
            $real = realpath($file);
            // A link planted in the folder is not followed (see checked()).
            if ($real === false || dirname($real) !== $this->root . DIRECTORY_SEPARATOR . 'medias' || !is_file($real)
                || !preg_match(self::MEDIA, $path) && !preg_match(self::DOCUMENT, $path)) {
                continue;
            }
            $hash = hash_file('sha256', $real);
            $content = '';
            if (preg_match(self::MEDIA, $path)) {
                $content = base64_encode($this->thumbnail($real, $hash));
                $thumbs[] = $hash;
            }
            $files[] = ['id' => $hash, 'content' => $content, 'encoding' => 'base64', 'path' => $path, 'name' => basename($path)];
        }
        foreach (glob($this->root . '/' . self::THUMBS . '/*') ?: [] as $old) {
            if (!in_array(basename($old), $thumbs, true)) {
                @unlink($old);  // The thumbnail of a replaced or deleted image: made again if ever needed.
            }
        }
        return $files;
    }

    /**
     * Small copy of an image for the media list, made once and kept in THUMBS under the image's hash.
     *
     * @param string $file Absolute path of the image.
     * @param string $hash Its SHA-256.
     * @return string Thumbnail, or the image itself when it is small or cannot be redrawn (GIF, AVIF).
     */
    private function thumbnail(string $file, string $hash): string {
        $cached = $this->root . '/' . self::THUMBS . '/' . $hash;
        if (is_file($cached) && !is_link($cached) && ($bytes = file_get_contents($cached)) !== false) {
            return $bytes;
        }
        $bytes = (string) file_get_contents($file);
        $info = @getimagesizefromstring($bytes);
        try {
            $small = $info === false ? $bytes : $this->reduced($bytes, $info, self::THUMB_SIDE);
        } catch (depot_exception) {
            $small = $bytes;
        }
        // A cache only: when it cannot be written, the thumbnail is made again next time.
        if (is_dir(dirname($cached)) || @mkdir(dirname($cached), 0770)) {
            @file_put_contents($cached, $small, LOCK_EX);
        }
        return $small;
    }

    /**
     * One image, in the shape the editor expects.
     *
     * @param string $path Checked relative path.
     * @return array
     */
    private function media_file(string $path): array {
        $bytes = @file_get_contents($this->root . '/' . $path);
        if ($bytes === false) {
            throw new depot_exception('Fichier introuvable.', 404);
        }
        return ['id' => hash('sha256', $bytes), 'content' => base64_encode($bytes), 'encoding' => 'base64',
            'path' => $path, 'name' => basename($path)];
    }
}
