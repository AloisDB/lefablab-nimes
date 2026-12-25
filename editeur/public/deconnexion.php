<?php
// Logout: a POST with the session's token (a link could be triggered from another site).
require_once __DIR__ . '/../lib/session.php';

session::demarrer();
if (session::compte() !== null) {
    session::verifierPost();
    session::deconnecter();
}
header('Location: connexion.php?sortie=1', true, 303);
