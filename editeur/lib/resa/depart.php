<?php
// What the bookings start with, written once when the database is made; the team changes it all at
// /admin/reservations/. Sources: the FabLab's message of 14 December 2026 (people at once, trainings, the five
// printers), the site's machine sheets (prices, page of each machine) and its published opening hours.
// Nothing invented: a machine whose training or price is not known yet stays closed to bookings, or without a price.

$heures = [];
foreach ([2, 3, 4, 5] as $jour) {  // Tuesday to Friday
    $heures[] = ['jour' => $jour, 'de' => '10:00', 'a' => '13:00'];
    $heures[] = ['jour' => $jour, 'de' => '14:00', 'a' => '18:00'];
}

$machine = static fn(string $id, string $espace, string $nom, ?string $tarif, string $fiche, int $ordre, array $plus = []): array =>
    ['id' => $id, 'espace_id' => $espace, 'nom' => $nom, 'tarif_id' => $tarif, 'fiche' => $fiche, 'ordre' => $ordre] + $plus;
$exige = static fn(string $formation, string ...$machines): array =>
    array_map(static fn(string $m): array => ['machine_id' => $m, 'formation_id' => $formation], $machines);

return [
    'espaces' => [
        ['id' => 'bois', 'nom' => 'Atelier bois', 'personnes' => 5, 'nettoyage' => 30, 'ordre' => 10],
        ['id' => 'impression-3d', 'nom' => 'Impression 3D', 'ordre' => 20],
        ['id' => 'decoupe-laser', 'nom' => 'Découpe laser', 'ordre' => 30],
        ['id' => 'flocage', 'nom' => 'Flocage et personnalisation de T-shirts', 'ordre' => 40],
        ['id' => 'electronique', 'nom' => 'Microélectronique et robotique', 'ordre' => 50],
        ['id' => 'metal', 'nom' => 'Atelier métal', 'ordre' => 60],
    ],
    'tarifs' => [
        ['id' => 'menuiserie', 'nom' => 'Atelier bois', 'heure' => 700, 'commun' => 1,
            'note' => '60 € les 10 heures, 100 € les 20 heures, à régler avant usage.'],
        ['id' => 'cnc', 'nom' => 'Grande CNC', 'heure' => 4000, 'note' => 'ou 350 € les 10 heures.'],
        ['id' => 'laser', 'nom' => 'Découpe laser', 'heure' => 2500, 'note' => '50 % du temps réservé facturé au minimum.'],
        ['id' => 'impression-3d', 'nom' => 'Impression 3D', 'heure' => 500, 'note' => 'Filament PLA ou PETG compris.'],
        ['id' => 'resine', 'nom' => 'Impression 3D résine', 'heure' => 1000, 'note' => 'Résine comprise.'],
    ],
    'formations' => [
        ['id' => 'decoupe-laser', 'nom' => 'Découpe laser', 'code' => 'LAS'],
        ['id' => 'impression-3d', 'nom' => 'Impression 3D', 'code' => 'IMP3D'],
        ['id' => 'electroportatif', 'nom' => 'Outillage électroportatif', 'code' => ''],
        ['id' => 'machines-bois', 'nom' => 'Raboteuse-dégauchisseuse, scie sur table et scie à ruban', 'code' => 'MEN'],
        ['id' => 'cnc-bois', 'nom' => 'CNC bois', 'code' => 'CNC'],
        ['id' => 'metallerie', 'nom' => 'Métallerie', 'code' => 'MET'],
        ['id' => 'flocage', 'nom' => 'Flocage', 'code' => ''],
    ],
    'machines' => [
        $machine('etabli', 'bois', 'Établi et outillage électroportatif', 'menuiserie', 'menuiserie', 10, ['places' => 5]),
        $machine('raboteuse-degauchisseuse', 'bois', 'Raboteuse-dégauchisseuse', 'menuiserie', 'menuiserie', 20),
        $machine('scie-sur-table', 'bois', 'Scie sur table (scie à format)', 'menuiserie', 'menuiserie', 30),
        $machine('scie-a-ruban', 'bois', 'Scie à ruban', 'menuiserie', 'menuiserie', 40),
        $machine('cnc-bois', 'bois', 'Grande CNC bois', 'cnc', 'grande-cnc', 50),
        $machine('bambu-p2s', 'impression-3d', 'Bambu Lab P2S', 'impression-3d', 'imprimantes-3d-fdm', 10),
        $machine('bambu-a1-1', 'impression-3d', 'Bambu Lab A1 n° 1', 'impression-3d', 'imprimantes-3d-fdm', 20),
        $machine('bambu-a1-2', 'impression-3d', 'Bambu Lab A1 n° 2', 'impression-3d', 'imprimantes-3d-fdm', 30),
        $machine('bambu-a1-3', 'impression-3d', 'Bambu Lab A1 n° 3', 'impression-3d', 'imprimantes-3d-fdm', 40),
        $machine('bambu-a1-mini', 'impression-3d', 'Bambu Lab A1 mini', 'impression-3d', 'imprimantes-3d-fdm', 50),
        // Which training opens these two, and the electronics bench below, is not decided: closed until the team chooses.
        $machine('imprimante-resine', 'impression-3d', 'Imprimante 3D résine', 'resine', 'imprimante-resine', 60, ['etat' => 'fermee']),
        $machine('snapmaker', 'impression-3d', 'Snapmaker 3-en-1', null, 'snapmaker', 70, ['etat' => 'fermee']),
        $machine('laser', 'decoupe-laser', 'Découpe laser 160 W', 'laser', 'decoupe-laser', 10),
        $machine('plotter-presse', 'flocage', 'Plotter de découpe vinyle et presse à chaud', null, 'plotter-vinyle-presse-a-chaud', 10),
        $machine('poste-electronique', 'electronique', 'Poste d’électronique et de soudure', null, 'electronique-reparation', 10,
            ['etat' => 'fermee']),
        $machine('atelier-metal', 'metal', 'Atelier métal', null, 'atelier-metal', 10,
            ['note' => 'Réservé aux adhérents de 18 ans et plus.']),
    ],
    'machine_formations' => [
        ...$exige('electroportatif', 'etabli'),
        ...$exige('machines-bois', 'raboteuse-degauchisseuse', 'scie-sur-table', 'scie-a-ruban'),
        ...$exige('cnc-bois', 'cnc-bois'),
        ...$exige('impression-3d', 'bambu-p2s', 'bambu-a1-1', 'bambu-a1-2', 'bambu-a1-3', 'bambu-a1-mini'),
        ...$exige('decoupe-laser', 'laser'),
        ...$exige('flocage', 'plotter-presse'),
        ...$exige('metallerie', 'atelier-metal'),
    ],
    'ouvertures' => $heures,
];
