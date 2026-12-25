<?php
require_once __DIR__ . '/../lib/resa/porte.php';

porte::ouvrir();
if (porte::membre() !== null && porte::envoi()) {  // sent twice, or the session already ended: nothing left to do
    porte::deconnecter();
    dire('Vous êtes déconnecté.');
}
porte::aller('./');
