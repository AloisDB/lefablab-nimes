<?php
require_once __DIR__ . '/depot_exception.php';

/**
 * Hand-over between the editor and the publication job of the server (deploy/publier.sh): the editor leaves a
 * request and a journal line in the content folder, the job rebuilds the site and writes its result back.
 * These files start with a dot: the file store never serves or accepts such names.
 */
class publication {
    /** Request file: its presence asks the server job to rebuild the site. */
    public const REQUEST = '.a-publier';
    /** Who changed what, one line per change. */
    public const JOURNAL = '.journal';
    /** Result of the last publication, written by the server job. */
    public const RESULT = '.publication.json';

    /** @var string Content folder. */
    private string $root;

    /**
     * @param string $root Content folder (CONTENT_DIR of config.php).
     * @throws depot_exception When the editor is not set up on this server.
     */
    public function __construct(string $root) {
        $root = rtrim(trim($root), '/');
        if ($root === '' || !is_dir($root) || !is_writable($root)) {
            throw new depot_exception("L'éditeur du site n'est pas installé sur ce serveur (dossier de contenu absent).", 503);
        }
        $this->root = $root;
    }

    /**
     * Content folder.
     *
     * @return string
     */
    public function root(): string {
        return $this->root;
    }

    /**
     * Records a change and asks for a new publication.
     *
     * @param string $who Name of the editor's account.
     * @param string $action Protocol action.
     * @param array $params Its parameters (only file paths are kept).
     * @throws depot_exception When the request or the journal line cannot be written.
     */
    public function request(string $who, string $action, array $params): void {
        $paths = array_merge(
            array_column((array) ($params['dataFiles'] ?? []), 'path'),
            array_filter([$params['asset']['path'] ?? null, $params['path'] ?? null]),
            (array) ($params['paths'] ?? [])
        );
        $clean = static fn(string $text): string => preg_replace('~[\t\r\n]~', ' ', $text);
        $line = sprintf("%s\t%s\t%s\t%s\n", date('c'), $clean($who), $clean($action),
            $clean(implode(', ', array_map('strval', $paths))));
        // The journal names people: it keeps six months, as the privacy policy of the site says.
        // shortcut: read then write, two saves in the same instant can lose one line; lock the file if the
        // journal ever has to serve as evidence.
        $journal = $this->root . '/' . self::JOURNAL;
        $limit = strtotime('-6 months');
        $kept = array_filter(is_file($journal) ? (file($journal) ?: []) : [],
            static fn(string $old): bool => strtotime((string) strtok($old, "\t")) >= $limit);
        // The request first: the site must follow the change even when the journal cannot be written.
        $asked = @file_put_contents($this->root . '/' . self::REQUEST, date('c') . "\n", LOCK_EX) !== false;
        if (!$asked || @file_put_contents($journal, implode('', $kept) . $line, LOCK_EX) === false) {
            throw new depot_exception('Modification enregistrée, mais ' . ($asked ? "le journal des modifications n'a pas pu "
                . 'être écrit' : "la publication du site n'a pas pu être demandée") . " : prévenez l'administrateur du serveur.", 500);
        }
    }

    /**
     * State shown to editors: waiting, published, or failed with the reason.
     *
     * @return array{etat: string, date: ?string, message: string}
     */
    public function status(): array {
        $result = json_decode((string) @file_get_contents($this->root . '/' . self::RESULT), true);
        $result = is_array($result) ? $result : [];
        if (is_file($this->root . '/' . self::REQUEST)) {
            return ['etat' => 'attente', 'date' => null, 'message' => ''];
        }
        return ['etat' => (string) ($result['etat'] ?? 'inconnu'), 'date' => $result['date'] ?? null,
            'message' => (string) ($result['message'] ?? '')];
    }
}
