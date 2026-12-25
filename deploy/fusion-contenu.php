<?php
// One content file at an update (deploy/installer.sh, update_content), run by the web user:
//   php fusion-contenu.php <last delivered> <newly delivered> <online>
// Prints what goes online: the new version, except what the bureau changed since the last delivery. A JSON file is
// compared field by field (first level: the menu can change while an opening time set online stays), any other file
// as a whole. What both sides changed keeps the online version, and is named on the error output.
declare(strict_types=1);
ini_set('display_errors', 'stderr');

[, $chemin_avant, $chemin_neuf, $chemin_en_ligne] = $argv;
$avant = is_file($chemin_avant) ? (string)file_get_contents($chemin_avant) : null;
$neuf = file_get_contents($chemin_neuf);
$en_ligne = file_get_contents($chemin_en_ligne);
if ($neuf === false || $en_ligne === false) {
    exit(1);
}
if ($en_ligne === $avant || $en_ligne === $neuf || $avant === $neuf) {
    echo $en_ligne === $avant ? $neuf : $en_ligne;
    exit;
}
$a = json_decode((string)$avant);
$n = json_decode($neuf);
$e = json_decode($en_ligne);
if (!$a instanceof stdClass || !$n instanceof stdClass || !$e instanceof stdClass) {
    fwrite(STDERR, "tout le fichier\n");
    echo $en_ligne;
    exit;
}
/** A value as text to compare: whatever the order of the keys, and false, 0 and [] are not « nothing ». */
function empreinte(mixed $v): string {
    if ($v instanceof stdClass) {
        $champs = (array)$v;
        ksort($champs);
        return 'objet' . json_encode(array_map('empreinte', $champs), JSON_THROW_ON_ERROR);
    }
    return is_array($v) ? json_encode(array_map('empreinte', $v), JSON_THROW_ON_ERROR) : json_encode($v, JSON_THROW_ON_ERROR);
}
/** A field left empty in the editor is the same as an absent one. */
$valeur = static fn (stdClass $o, string $champ): string => empreinte(($o->$champ ?? '') === '' ? null : $o->$champ);

foreach (array_map('strval', array_keys((array)$n + (array)$a)) as $champ) {
    $livre = $valeur($n, $champ);
    $actuel = $valeur($e, $champ);
    if ($livre === $valeur($a, $champ) || $livre === $actuel) {
        continue;
    }
    if ($actuel !== $valeur($a, $champ)) {
        fwrite(STDERR, $champ . "\n");
    } elseif (property_exists($n, $champ)) {
        $e->$champ = $n->$champ;
    } else {
        unset($e->$champ);
    }
}
echo json_encode($e, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), "\n";
