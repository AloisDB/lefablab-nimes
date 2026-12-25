<?php
// Bootstrap of the editor's PHP tests (scripts/test-php.sh): the editor's code only, and scratch folders removed at
// the end of the run.
require_once __DIR__ . '/../lib/depot.php';
require_once __DIR__ . '/../lib/publication.php';
require_once __DIR__ . '/../lib/configuration.php';
require_once __DIR__ . '/../lib/session.php';

/** A new empty folder, removed (links included, never what they point to) when the tests end. */
function dossier_temporaire(): string {
    $dossier = sys_get_temp_dir() . '/editeur-test-' . bin2hex(random_bytes(6));
    mkdir($dossier, 0700);
    register_shutdown_function(static function () use ($dossier): void {
        $effacer = static function (string $chemin) use (&$effacer): void {
            if (is_dir($chemin) && !is_link($chemin)) {
                foreach (scandir($chemin) ?: [] as $nom) {
                    if ($nom !== '.' && $nom !== '..') {
                        $effacer($chemin . '/' . $nom);
                    }
                }
                @rmdir($chemin);
            } else {
                @unlink($chemin);
            }
        };
        $effacer($dossier);
    });
    return $dossier;
}
