<?php
// File API of the online editor: Decap CMS's "proxy" protocol (lib/depot.php), for logged-in accounts. Every request
// is a JSON POST {action, params} from the editor's own pages, carrying the session's token in its address
// (api.php?jeton=…: Decap only knows an address, no custom header). "etat" answers the state of the publication.
require_once __DIR__ . '/../lib/session.php';
require_once __DIR__ . '/../lib/depot.php';
require_once __DIR__ . '/../lib/publication.php';

$answer = static function (int $status, mixed $body): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $answer(405, ['error' => 'POST attendu.']);
}
session::demarrer(false);
$compte = session::compte();
if ($compte === null) {
    $answer(401, ['error' => "Session expirée : reconnectez-vous depuis l'accueil de l'éditeur, puis rechargez cette page."]);
}
if (!comptes::peut($compte, 'site')) {
    $answer(403, ['error' => "Votre compte ne modifie pas le site : demandez ce droit à un administrateur."]);
}
// The token is the barrier against another site posting here (the body is read whatever its type); the origin too.
// The body comes after: up to 64 MB of JSON, it is only read for an account that may send it.
if (!session::origineOk($_SERVER['HTTP_ORIGIN'] ?? null, $_SERVER['HTTP_REFERER'] ?? null)
    || !hash_equals(session::jeton(), is_string($_GET['jeton'] ?? null) ? $_GET['jeton'] : '')) {
    $answer(403, ['error' => 'Page trop ancienne ou session changée : rechargez cette page.']);
}
ini_set('memory_limit', '512M');  // A photo in the JSON, then all its pixels while it is reduced (depot::reduced()).
$request = json_decode((string) file_get_contents('php://input'), true);
$action = is_array($request) && is_string($request['action'] ?? null) ? $request['action'] : null;
$etat = $action === 'etat';
// An open editor reads "etat" every 6 s: that read keeps the session open only when the page editor sends it for
// real edits (params.actif), so an idle tab still closes after two hours.
if (!$etat || (($request['params']['actif'] ?? null) === true)) {
    session::actif();
}
session_write_close();  // The editor sends several requests at once: none waits for the session file.
if ($action === null) {
    $answer(400, ['error' => 'Requête illisible.']);
}

try {
    $publication = new publication(CONTENT_DIR);
    if ($etat) {
        $answer(200, $publication->status());
    }
    $params = is_array($request['params'] ?? null) ? $request['params'] : [];
    $result = (new depot($publication->root()))->handle($action, $params);
    if (depot::modifies($action)) {
        $publication->request($compte['nom'], $action, $params);
    }
    $answer(200, $result);
} catch (depot_exception $e) {
    $answer($e->getCode() ?: 500, ['error' => $e->getMessage()]);
} catch (\Throwable $e) {
    error_log('editeur/api.php: ' . $e->getMessage());
    $answer(500, ['error' => "Erreur du serveur : réessayez, puis prévenez l'administrateur si elle revient."]);
}
