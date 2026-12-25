<?php
// Places left in the sessions, for the site's pages (src/blocs/scripts-espaces.ts): {"<event>": {"restantes": 3 or
// null when there is no limit, "complet": false}}. Numbers only, never a name; no session, no cookie.
require_once __DIR__ . '/../lib/resa/outils.php';
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');
header('X-Content-Type-Options: nosniff');
try {
    echo json_encode(['places' => (object) resa::ouvrir()->seances->places()], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    error_log('reservations: places: ' . $e->getMessage());
    http_response_code(503);
    echo '{"places":{}}';
}
