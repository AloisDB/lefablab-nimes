<?php
// Forms of « Fiches et réglages » (Decap CMS configuration). Each field mirrors the content model of
// docs/conception.md §2 and the schema the site build checks (src/content.config.ts, src/data/*.ts): keep the three in
// step. Labels and hints are written for members of the bureau, not for developers.

final class configuration {
    /** The four poles of the FabLab (docs/conception.md §2). */
    private const POLES = [['label' => 'Numérique (impression 3D, laser, CNC, scan, modélisation)', 'value' => 'numerique'],
        ['label' => 'Bois et métal (menuiserie, métallerie, modélisme)', 'value' => 'bois-metal'],
        ['label' => 'Textile (couture, retouches, tissage)', 'value' => 'textile'],
        ['label' => 'Réparation (électronique, solidaire)', 'value' => 'reparation']];
    /** The spaces of the workshop at the start, when get() is not given those of reglages/espaces.json. */
    private const ESPACES = [['label' => 'Atelier bois', 'value' => 'bois'], ['label' => 'Impression 3D', 'value' => 'impression-3d'],
        ['label' => 'Découpe laser', 'value' => 'decoupe-laser'], ['label' => 'Flocage et T-shirts', 'value' => 'flocage'],
        ['label' => 'Microélectronique et robotique', 'value' => 'electronique'], ['label' => 'Atelier métal', 'value' => 'metal'],
        ['label' => 'Autres machines', 'value' => 'autres']];
    private const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    private const HEURE = ['^$|^([01]\\d|2[0-3]):[0-5]\\d$', 'Heure sur 24 h, par exemple 18:30'];
    private const LIEN = ['^$|^https?://\\S+$', 'Adresse complète, commençant par https://'];
    /** Same rule as lienOuPage in src/data/site.ts. */
    private const LIEN_OU_PAGE = ['^$|^(https://\\S+|/(?!/)\\S*)$', 'Une page du site (/…) ou une adresse https://…'];
    /** Same limit as MENU_CARACTERES in src/data/site.ts. */
    private const MENU_CARACTERES = 115;

    /**
     * Full configuration handed to Decap CMS.
     *
     * @param string $apiurl Address of api.php with the session's token (absolute: Decap refuses a relative one).
     * @param string $siteurl Address of the public site.
     * @param array<int, array{label: string, value: string}> $espaces The spaces a machine may name: their title and id.
     * @return array
     */
    public static function get(string $apiurl, string $siteurl, array $espaces = []): array {
        $espaces = $espaces ?: self::ESPACES;
        if (!in_array('autres', array_column($espaces, 'value'), true)) {
            $espaces[] = ['label' => 'Autres machines', 'value' => 'autres'];  // the default of a sheet: always a choice
        }
        $opt = ['required' => false];
        $s = static fn(string $name, string $label, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'string'] + $more;
        $t = static fn(string $name, string $label, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'text'] + $more;
        // label_singular names the add button and a count of one, lower-cased: « Ajouter créneau », « 1 créneau ».
        $list = static fn(string $name, string $label, string $item, array $fields, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'label_singular' => $item, 'widget' => 'list', 'fields' => $fields] + $more;
        // Open by default: folded, Decap would show each line as its label (« Avantage ») instead of its text.
        $lines = static fn(string $name, string $label, string $item, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'label_singular' => $item, 'widget' => 'list', 'collapsed' => false,
                'field' => ['name' => 'ligne', 'label' => $item, 'widget' => 'string']] + $more;
        $obj = static fn(string $name, string $label, array $fields, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'object', 'fields' => $fields] + $more;
        $bool = static fn(string $name, string $label, array $more = []): array =>
            $more + ['name' => $name, 'label' => $label, 'widget' => 'boolean', 'default' => false, 'required' => false];
        $select = static fn(string $name, string $label, array $options, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'select', 'options' => $options] + $more;
        $number = static fn(string $name, string $label, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'number'] + $more + ['value_type' => 'int'];
        $day = static fn(string $name, string $label, array $more = []): array =>
            ['name' => $name, 'label' => $label, 'widget' => 'datetime', 'format' => 'YYYY-MM-DD',
                'date_format' => 'DD/MM/YYYY', 'time_format' => false] + $more;
        $link = static fn(string $name, string $label, array $more = []): array =>
            $s($name, $label, $more + ['pattern' => self::LIEN]);
        // No « Insérer depuis une adresse web »: the site only takes images and PDFs sent from the editor (medias/…).
        $photo = [['name' => 'photo', 'label' => 'Photo', 'widget' => 'image', 'required' => false, 'choose_url' => false,
            'hint' => 'Une vraie photo du FabLab (PNG, JPG ou WebP, 8 Mo au plus). Seulement des personnes '
                . 'qui ont donné leur accord ; pour un mineur, accord écrit des parents.'],
            $s('alt', 'Description de la photo', $opt + ['hint' => 'Ce que montre la photo, en une phrase, pour les personnes '
                . 'qui ne la voient pas. À remplir dès qu\'il y a une photo.'])];
        // Decap tests the pattern on the file name alone, not on the stored "medias/<name>": same rule as lib/depot.php.
        $pdf = static fn(string $name, string $label, array $more = []): array => ['name' => $name, 'label' => $label,
            'widget' => 'file', 'choose_url' => false,
            'pattern' => ['^[A-Za-z0-9][A-Za-z0-9._-]{0,99}\\.pdf$', 'Choisissez ou envoyez un fichier PDF.'],
            'hint' => 'PDF public, visible de tous à lefablab.fr/documents/. 10 Mo au plus, aucune donnée personnelle.'] + $more;
        $document = [$pdf('document', 'Document PDF (programme, affiche…)', $opt),
            $s('documentLibelle', 'Texte du bouton du document', $opt + ['pattern' => ['^.{0,60}$', '60 caractères au plus.'],
                'hint' => 'Par exemple « Le programme en PDF ». Vide : « Lire le document (PDF) ».'])];
        $body = ['name' => 'body', 'label' => 'Texte', 'widget' => 'markdown', 'required' => false,
            'buttons' => ['bold', 'italic', 'link', 'heading-two', 'heading-three', 'bulleted-list', 'numbered-list', 'quote'],
            'editor_components' => [], 'hint' => 'Gras, italique, liens, intertitres, listes et citations. Pas de code.'];
        // The date as typed: {{year}}-{{month}}-{{day}} reads it in UTC and gives the day before in Nîmes.
        $slug = '{{fields.date}}-{{slug}}';
        // On each collection that can create a fiche: a new fiche then gets the media list itself, instead of the one
        // Decap had before its own list finished loading (empty when the fiche is opened directly).
        $medias = ['media_folder' => '/medias', 'public_folder' => 'medias'];

        $evenements = [
            'name' => 'evenements', 'label' => 'Agenda', 'label_singular' => 'rendez-vous', 'folder' => 'evenements', ...$medias,
            'extension' => 'md', 'format' => 'frontmatter', 'create' => true, 'identifier_field' => 'titre', 'slug' => $slug,
            'summary' => "{{date | date('DD/MM/YYYY')}} — {{titre}}", 'sortable_fields' => ['date', 'titre'],
            'description' => 'Ateliers, initiations, stages, clubs et événements. Une date, un horaire ou un tarif qui n\'est '
                . 'pas encore sûr : statut « À confirmer », ou laisser le champ vide. Jamais de valeur inventée.',
            'fields' => [
                $s('titre', 'Titre', ['hint' => 'Par exemple « Initiation à la découpe laser ».']),
                $day('date', 'Jour'),
                $s('debut', 'Heure de début', $opt + ['pattern' => self::HEURE, 'hint' => 'Par exemple 18:30. Vide si l\'heure '
                    . 'n\'est pas encore connue : le site n\'en affiche pas.']),
                $s('fin', 'Heure de fin', $opt + ['pattern' => self::HEURE, 'hint' => 'Par exemple 20:30.']),
                $select('type', 'Type', [['label' => 'Initiation', 'value' => 'initiation'], ['label' => 'Stage', 'value' => 'stage'],
                    ['label' => 'Atelier', 'value' => 'atelier'], ['label' => 'Club', 'value' => 'club'],
                    ['label' => 'Événement', 'value' => 'evenement']]),
                $select('pole', 'Pôle', self::POLES, $opt),
                $select('public', 'Public', [['label' => 'Tout public', 'value' => 'tous'], ['label' => 'Adultes', 'value' => 'adultes'],
                    ['label' => 'Enfants', 'value' => 'enfants'], ['label' => 'Femmes (Brico Girls, non mixte)', 'value' => 'femmes'],
                    ['label' => 'Familles', 'value' => 'familles']], ['default' => 'tous']),
                $s('age', 'Âge', $opt + ['hint' => 'Par exemple « dès 12 ans ».']),
                $s('code', 'Code de l\'atelier', $opt + ['pattern' => ['^.{0,20}$', '20 caractères au plus.'],
                    'hint' => 'Par exemple #LAS2025 : le code qui relie l\'atelier à une machine et à la formation qu\'il valide.']),
                $s('tarif', 'Tarif', $opt + ['hint' => 'Texte libre : « Gratuit pour les membres », « 40 € », « Participation libre ».']),
                $bool('reserveMembres', 'Réservé aux membres', [
                    'hint' => 'Avec un compte, seuls les adhérents à jour ce jour-là peuvent s\'inscrire.']),
                $number('places', 'Nombre de places', $opt + ['min' => 1, 'hint' => 'Avec un compte, plus personne ne peut s\'inscrire '
                    . 'au-delà : le site affiche « Complet » et propose la liste d\'attente. Vide : pas de limite.']),
                $bool('complet', 'Complet', ['hint' => 'Cochez quand il ne reste plus de place : le site l\'écrit en toutes lettres. '
                    . 'Avec un compte, il le fait seul ; cochez seulement pour fermer les inscriptions plus tôt.']),
                $select('statut', 'Statut', [['label' => 'Confirmé', 'value' => 'confirme'],
                    ['label' => 'À confirmer', 'value' => 'a-confirmer'], ['label' => 'Reporté', 'value' => 'reporte'],
                    ['label' => 'Annulé', 'value' => 'annule']]),
                $obj('inscription', 'Inscription', [
                    $select('mode', 'Comment s\'inscrire', [
                        ['label' => 'Avec un compte : places comptées, liste d\'attente', 'value' => 'reservation'],
                        ['label' => 'Formulaire du site (message à l\'e-mail de contact)', 'value' => 'formulaire'],
                        ['label' => 'Lien vers une billetterie', 'value' => 'lien'],
                        ['label' => 'Sur place, sans inscription', 'value' => 'sur-place'],
                        ['label' => 'En nous contactant', 'value' => 'contact']], ['default' => 'reservation',
                        'hint' => 'Avec un compte, les inscrits et la liste d\'attente sont dans « Réservations ».']),
                    $link('lien', 'Lien de la billetterie', $opt + ['hint' => 'Obligatoire si l\'inscription se fait par un lien.']),
                    $s('libelle', 'Texte du bouton de la billetterie', $opt + ['pattern' => ['^.{0,60}$', '60 caractères au plus.'],
                        'hint' => 'Par exemple « Billetterie HelloAsso ».']),
                ]),
                $s('animation', 'Animé par', $opt + ['hint' => 'Nom public de l\'animateur ou de la structure partenaire.']),
                $s('lieu', 'Lieu', $opt + ['hint' => 'Vide : au FabLab.']),
                ...$photo,
                ...$document,
                ['label' => 'Présentation'] + $body,
            ],
        ];

        $machines = [
            'name' => 'machines', 'label' => 'Machines', 'label_singular' => 'machine', 'folder' => 'machines', ...$medias,
            'extension' => 'json', 'format' => 'json', 'create' => true, 'identifier_field' => 'nom', 'slug' => '{{slug}}',
            'summary' => '{{nom}}', 'sortable_fields' => ['ordre', 'nom'],
            'description' => 'Une fiche par machine ou poste de travail. Une caractéristique ou un tarif à vérifier par le '
                . 'fabmanager : cochez « À confirmer ».',
            'fields' => [
                $s('nom', 'Nom', ['hint' => 'Par exemple « Découpe laser 160 W ».']),
                $select('pole', 'Pôle', self::POLES),
                $select('espace', 'Espace de l\'atelier', $espaces, ['default' => 'autres', 'required' => false,
                    'hint' => 'Où la machine apparaît sur la page « Notre atelier partagé ».']),
                $s('modele', 'Modèle', $opt),
                $t('resume', 'Résumé', ['pattern' => ['^[\\s\\S]{1,200}$', '200 caractères au plus.'],
                    'hint' => 'Une ou deux phrases, 200 caractères au plus.']),
                $t('description', 'Description', $opt + ['hint' => 'Séparez les paragraphes par une ligne vide.']),
                ...$photo,
                $s('cote', 'Zone de travail', $opt + ['pattern' => ['^.{0,40}$', '40 caractères au plus.'],
                    'hint' => 'Par exemple 1600 × 945 mm.']),
                $list('caracteristiques', 'Caractéristiques', 'caractéristique', [$s('libelle', 'Caractéristique'), $s('valeur', 'Valeur')],
                    $opt + ['summary' => '{{libelle}} : {{valeur}}', 'hint' => 'Par exemple Puissance : 160 W.']),
                $s('tarif', 'Tarif', $opt + ['hint' => 'Par exemple « 25 €/h ». Vide : le site affiche « Nous contacter ».']),
                $s('tarifNote', 'Précision sur le tarif', $opt + ['hint' => 'Minimum facturé, matière comprise…']),
                $s('initiation', 'Préfixe des initiations', $opt + ['pattern' => ['^$|^[A-Z0-9]{2,10}$',
                    'De 2 à 10 capitales ou chiffres, sans #.'], 'hint' => 'Par exemple LAS pour les ateliers #LAS2025 : '
                    . 'le site relie la machine aux initiations de l\'agenda.']),
                $bool('habilitation', 'Formation obligatoire avant usage autonome'),
                $bool('aConfirmer', 'À confirmer', ['hint' => 'Caractéristiques ou tarif à valider : le site le signale.']),
                $number('ordre', 'Ordre d\'affichage', ['default' => 10, 'hint' => 'Les plus petits nombres viennent en premier.']),
            ],
        ];

        $actualites = [
            'name' => 'actualites', 'label' => 'Actualités', 'label_singular' => 'actualité', 'folder' => 'actualites', ...$medias,
            'extension' => 'md', 'format' => 'frontmatter', 'create' => true, 'identifier_field' => 'titre', 'slug' => $slug,
            'summary' => "{{date | date('DD/MM/YYYY')}} — {{titre}}", 'sortable_fields' => ['date', 'titre'],
            'description' => 'Les articles du blog : vie de l\'association, projets, entreprises, recrutements, agenda.',
            'fields' => [
                $s('titre', 'Titre'),
                $day('date', 'Date de publication'),
                $select('categorie', 'Catégorie', [['label' => 'Vie de l\'association', 'value' => 'vie-asso'],
                    ['label' => 'Projets', 'value' => 'projets'], ['label' => 'Entreprises', 'value' => 'entreprises'],
                    ['label' => 'Recrutement', 'value' => 'recrutement'], ['label' => 'Agenda', 'value' => 'agenda']]),
                $t('resume', 'Résumé', ['pattern' => ['^[\\s\\S]{1,240}$', '240 caractères au plus.'],
                    'hint' => 'Affiché dans la liste des actualités, 240 caractères au plus.']),
                $bool('aLaUne', 'À la une', ['hint' => 'Passe en premier dans le diaporama de la page d\'accueil.']),
                ...$photo,
                ...$document,
                ['label' => 'Article'] + $body,
            ],
        ];

        $projets = [
            'name' => 'projets', 'label' => 'Actions et projets', 'label_singular' => 'projet', 'folder' => 'projets', ...$medias,
            'extension' => 'md', 'format' => 'frontmatter', 'create' => true, 'identifier_field' => 'titre', 'slug' => '{{slug}}',
            'summary' => '{{titre}} {{periode}}', 'sortable_fields' => ['ordre', 'titre'],
            'fields' => [
                $s('titre', 'Titre'),
                $select('categorie', 'Catégorie', [['label' => 'Action', 'value' => 'action'], ['label' => 'Projet', 'value' => 'projet']]),
                $s('periode', 'Période', $opt + ['hint' => 'Par exemple 2024-2025. Vide si elle n\'est pas connue.']),
                $t('resume', 'Résumé', ['pattern' => ['^[\\s\\S]{1,240}$', '240 caractères au plus.'],
                    'hint' => '240 caractères au plus.']),
                ...$photo,
                $lines('partenaires', 'Partenaires du projet', 'Partenaire', $opt),
                $number('ordre', 'Ordre d\'affichage', ['default' => 10, 'hint' => 'Les plus petits nombres viennent en premier.']),
                ['label' => 'Présentation'] + $body,
            ],
        ];

        $documents = [
            'name' => 'documents', 'label' => 'Documents PDF', 'editor' => ['preview' => false],
            'description' => 'Les PDF publics de la page Documents (règlement intérieur, statuts…). Ils s\'ouvrent dans le '
                . 'navigateur, dans le même onglet.',
            'files' => [['name' => 'documents', 'label' => 'Liste des documents publics', 'file' => 'documents.json',
                'format' => 'json', 'fields' => [
                    $list('documents', 'Documents', 'document', [
                        $s('titre', 'Titre', ['hint' => 'Par exemple « Règlement intérieur 2026 ». Les fiches machines renvoient '
                            . 'au plus récent des documents dont le titre contient « Règlement intérieur ».']),
                        $pdf('fichier', 'Fichier PDF'),
                        $t('description', 'Description', $opt),
                        $day('date', 'Date du document', $opt + ['hint' => 'Vide si elle n\'est pas connue.']),
                    ], ['summary' => '{{titre}}']),
                ]]],
        ];

        $partenaires = [
            'name' => 'partenaires', 'label' => 'Partenaires', 'editor' => ['preview' => false],
            'description' => 'Partenaires déjà cités publiquement par le FabLab, entrepreneurs du réseau de faiseurs et entreprises du club.',
            'files' => [['name' => 'partenaires', 'label' => 'Liste des partenaires', 'file' => 'partenaires.json',
                'format' => 'json', 'fields' => [
                    $list('partenaires', 'Partenaires', 'partenaire', [
                        $s('id', 'Identifiant', ['pattern' => ['^[a-z0-9-]{1,60}$', 'Minuscules, chiffres et tirets (60 au plus)'],
                            'hint' => 'Court et sans espace, par exemple nimes-metropole. Ne le changez plus ensuite.']),
                        $s('nom', 'Nom'),
                        $t('role', 'Rôle auprès du FabLab', $opt),
                        $select('rang', 'Rang', [['label' => 'Financeur', 'value' => 'financeur'],
                            ['label' => 'Partenaire', 'value' => 'partenaire'], ['label' => 'Réseau', 'value' => 'reseau'],
                            ['label' => 'Membre (pages Réseau de faiseurs et Club seulement)', 'value' => 'membre']]),
                        $bool('faiseur', 'Fiche sur la page « Réseau de faiseurs »', ['hint' => 'Entrepreneurs adhérents : seulement '
                            . 'avec leur accord.']),
                        $bool('club', 'Entreprise adhérente du club', ['hint' => 'Montrée sur la page du club, avec son accord.']),
                        $s('activite', 'Activité', $opt + ['pattern' => ['^.{0,200}$', '200 caractères au plus.'],
                            'hint' => 'Ce que la personne ou l\'entreprise fait, en quelques mots.']),
                        $link('url', 'Site officiel', $opt),
                        $list('reseaux', 'Réseaux sociaux', 'réseau', [$s('nom', 'Nom', ['hint' => 'Par exemple « Instagram ».']),
                            $link('url', 'Lien')], $opt + ['summary' => '{{nom}}']),
                        ['name' => 'logo', 'label' => 'Logo', 'widget' => 'image', 'required' => false, 'choose_url' => false,
                            'hint' => 'Le fichier officiel fourni par le partenaire (PNG, JPG ou WebP).'],
                    ], ['summary' => '{{nom}}']),
                ]]],
        ];

        $file = static fn(string $name, string $label, string $path, array $fields): array =>
            ['name' => $name, 'label' => $label, 'file' => $path, 'format' => 'json', 'fields' => $fields];
        $personnes = static fn(string $name, string $label, array $more = []): array =>
            $list($name, $label, 'membre', [$s('nom', 'Prénom et nom'), $s('role', 'Rôle')], $more + ['summary' => '{{nom}} ({{role}})']);
        $links = static fn(string $name, string $label, string $text, array $more): array => $list($name, $label, 'lien', [
            $s('texte', $text),
            $s('lien', 'Lien', ['pattern' => self::LIEN_OU_PAGE, 'hint' => 'Une page du site (par exemple /agenda/) ou une adresse https://…']),
        ], $more + ['min' => 1, 'summary' => '{{texte}} ({{lien}})']);
        $reglages = [
            'name' => 'reglages', 'label' => 'Réglages', 'editor' => ['preview' => false],
            'description' => 'Les informations générales du site. Chaque enregistrement relance la publication du site.',
            'files' => [
                $file('site', 'Le FabLab : coordonnées, horaires, menu et liens', 'reglages/site.json', [
                    $s('nom', 'Nom'),
                    $s('structure', 'Association qui gère le FabLab'),
                    $s('slogan', 'Phrase de présentation'),
                    $link('url', 'Adresse du site'),
                    $s('email', 'E-mail de contact', ['pattern' => ['^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$', 'Une adresse e-mail.'],
                        'hint' => 'Reçoit les messages du formulaire de contact et les inscriptions si elle finit par '
                            . '@lefablab.fr. Sinon, ils arrivent à maker@lefablab.fr.']),
                    $s('telephone', 'Téléphone'),
                    $obj('adresse', 'Adresse', [$s('lieu', 'Lieu', $opt + ['hint' => 'Par exemple « Site EERIE ».']),
                        $s('rue', 'Rue'), $s('codePostal', 'Code postal', ['pattern' => ['^\\d{5}$', 'Cinq chiffres.']]),
                        $s('ville', 'Ville')]),
                    $link('itineraire', 'Lien vers une carte', $opt),
                    $t('acces', 'Comment venir', $opt + ['hint' => 'Bus, arrêt, stationnement.']),
                    $obj('horaires', 'Horaires', [
                        $list('semaine', 'Jours d\'ouverture', 'jour', [
                            $select('jour', 'Jour', self::JOURS),
                            $number('rang', 'Seulement ce samedi du mois (1 à 5)', $opt + ['min' => 1, 'max' => 5,
                                'hint' => 'Samedi seulement : 3 pour « le 3e samedi du mois ». Le site écrit lui-même cette '
                                    . 'ligne des horaires. Vide : chaque semaine.']),
                            $list('creneaux', 'Créneaux', 'créneau', [$s('de', 'De', ['pattern' => self::HEURE]),
                                $s('a', 'À', ['pattern' => self::HEURE]),
                                $s('note', 'Précision', $opt + ['hint' => 'Par exemple « sur rendez-vous ».'])],
                                $opt + ['summary' => '{{de}} – {{a}} {{note}}', 'hint' => 'Aucun créneau : seulement pour un samedi qui '
                                    . 'a un rang (ouvert ce jour-là aux heures de l\'agenda ; le site affiche « Aujourd\'hui, horaires '
                                    . 'dans l\'agenda », ni ouvert ni fermé).']),
                        ], ['summary' => '{{jour}}']),
                        $t('note', 'Note', $opt),
                    ]),
                    $list('fermetures', 'Fermetures exceptionnelles', 'fermeture', [$day('du', 'Du'), $day('au', 'Au (inclus)'),
                        $s('motif', 'Motif', $opt)], $opt + ['summary' => '{{du}} → {{au}} {{motif}}',
                        'hint' => 'Vacances, jours fériés : le site affiche « Fermé » ces jours-là, et aucune machine ne peut '
                            . 'être réservée.']),
                    $list('reseaux', 'Réseaux sociaux', 'réseau', [$s('nom', 'Nom', ['hint' => 'Par exemple « Instagram » : le texte du lien.']),
                        $link('url', 'Lien')], $opt + ['summary' => '{{nom}}',
                        'hint' => 'Dans l\'ordre où le site les affiche (pied de page, page Contact).']),
                    $link('newsletter', 'Inscription à la lettre d\'information', $opt),
                    $t('newsletterTexte', 'Présentation de la lettre d\'information', $opt + [
                        'hint' => 'Une phrase, sur la page Contact, au-dessus du lien « S\'abonner ». Vide : pas de phrase.']),
                    $obj('helloasso', 'HelloAsso', [$link('adhesion', 'Formulaire d\'adhésion'), $link('dons', 'Formulaire de dons', $opt)]),
                    $obj('annonce', 'Bande d\'annonce (en haut de chaque page)', [
                        $bool('visible', 'Afficher la bande', ['default' => true]),
                        $s('texte', 'Texte', ['pattern' => ['^.{0,160}$', '160 caractères au plus.']]),
                        $s('lienTexte', 'Texte du lien', $opt + ['pattern' => ['^.{0,40}$', '40 caractères au plus.']]),
                        $s('lien', 'Lien', $opt + ['pattern' => self::LIEN_OU_PAGE,
                            'hint' => 'Une page du site (par exemple /adherer/) ou une adresse https://…']),
                        $day('jusqua', 'Afficher jusqu\'au (inclus ; vide : sans date de fin)', $opt + [
                            'hint' => 'Le lendemain, la bande quitte le site d\'elle-même. Une date passée la garde cachée : '
                                . 'pour une nouvelle annonce, videz ce champ ou changez la date.']),
                    ]),
                    // The plural count reads « 9 liens du menu principal » (label lower-cased).
                    $links('menu', 'Liens du menu principal', 'Nom dans le menu', ['max' => 9, 'hint' => 'Neuf liens au plus, et '
                        . self::MENU_CARACTERES . ' caractères en tout pour leurs noms : au-delà, le menu ne tient plus sur une '
                        . 'ligne. Les boutons « Adhésion » et « Réserver une machine » sont toujours au-dessus.']),
                    $links('piedDePage', 'Liens du pied de page', 'Texte du lien', ['hint' => 'Les autres pages, sous les colonnes du pied '
                        . 'de page. Les liens des pages légales (mentions légales, confidentialité, accessibilité) restent en bas de '
                        . 'chaque page, hors de cette liste.']),
                    $list('sujetsContact', 'Sujets du formulaire de contact', 'sujet', [
                        $s('texte', 'Sujet', ['pattern' => ['^.{0,80}$', '80 caractères au plus.'],
                            'hint' => 'Il devient l\'objet de l\'e-mail reçu. Le premier de la liste est choisi d\'office.']),
                        $s('cle', 'Mot-clé pour un lien', $opt + ['pattern' => ['^$|^[a-z0-9-]{1,30}$', 'Minuscules, chiffres et tirets (30 au plus).'],
                            'hint' => 'Par exemple devis : un lien vers /contact/?sujet=devis ouvre le formulaire sur ce sujet. Des boutons '
                                . 'des pages s\'en servent : ne changez pas un mot-clé existant.']),
                    ], ['min' => 1, 'summary' => '{{texte}}']),
                    $obj('legal', 'Mentions légales', [$s('rna', 'Numéro RNA'), $s('siret', 'SIRET'),
                        $s('fondation', 'Date de création de l\'association'), $s('siege', 'Siège'),
                        $s('directeurPublication', 'Directeur ou directrice de la publication'), $s('hebergeur', 'Hébergeur du site'),
                        $s('hebergeurContact', 'Adresse et téléphone de l\'hébergeur', $opt + [
                            'hint' => 'Vide, les mentions légales disent que l\'hébergeur peut être joint par l\'intermédiaire '
                                . 'de l\'association, à son adresse e-mail (comme sur gardigital.fr). La loi (LCEN) demande '
                                . 'aussi son adresse et son téléphone : à remplir si le bureau décide de les publier.'])]),
                ]),
                $file('espaces', 'L\'atelier partagé : espaces, règles, réservation', 'reglages/espaces.json', [
                    $list('espaces', 'Espaces', 'espace', [
                        $s('id', 'Identifiant', ['pattern' => ['^[a-z0-9-]{1,60}$', 'Minuscules, chiffres et tirets (60 au plus)'],
                            'hint' => 'Pour un espace qui se réserve, le même que dans les réservations, qui le tirent du nom : '
                                . 'sans majuscule ni accent, un tiret à la place des espaces (« Petit outillage » : '
                                . 'petit-outillage). Ensuite, ne le changez plus : les fiches Machine le citent.']),
                        $s('nom', 'Titre'),
                        $t('texte', 'Présentation', $opt),
                        $lines('fonctionnement', 'Fonctionnement', 'Règle', $opt + ['hint' => 'Par exemple « 1 personne à la fois ».']),
                        $t('formation', 'Formation demandée', $opt),
                        $s('referents', 'Référents', $opt + ['hint' => 'Prénom et nom, seulement avec leur accord.']),
                        $bool('reservable', 'Bouton « Réserver »', [
                            'hint' => 'Mène aux machines de cet espace dans les réservations.']),
                    ], ['min' => 1, 'summary' => '{{nom}}', 'hint' => 'Dans l\'ordre de la page. Chaque espace une seule fois.']),
                ]),
                $file('adhesion', 'Adhésion : formules, avantages, conditions', 'reglages/adhesion.json', [
                    $s('validite', 'Durée de l\'adhésion', ['hint' => 'Par exemple « un an, de date à date ».']),
                    $list('formules', 'Formules', 'formule', [
                        $s('id', 'Identifiant', ['pattern' => ['^[a-z0-9-]{1,40}$', 'Minuscules, chiffres et tirets (40 au plus)'],
                            'hint' => 'Court et sans espace, par exemple particulier.']),
                        $s('nom', 'Nom'),
                        $number('prix', 'Prix en euros', $opt + ['min' => 0, 'step' => 0.01, 'value_type' => 'float',
                            'hint' => 'Les centimes après un point, par exemple 12.50. Vide : sur devis ou selon la précision ci-dessous.']),
                        $s('unite', 'Unité', $opt + ['hint' => 'Par exemple « par an ».']),
                        $s('public', 'Pour qui', $opt),
                        $t('detail', 'Précision', $opt),
                        $bool('miseEnAvant', 'Formule mise en avant'),
                    ], ['min' => 1, 'summary' => '{{nom}}', 'hint' => 'Gardez les mêmes termes que sur le formulaire HelloAsso.']),
                    $lines('avantages', 'Ce que donne l\'adhésion', 'Avantage'),
                    $lines('conditions', 'Conditions', 'Condition', ['hint' => 'Assurance responsabilité civile, règlement intérieur…']),
                ]),
                $file('association', 'L\'association : bureau, équipe, chiffres', 'reglages/association.json', [
                    $t('presentation', 'Présentation', ['hint' => 'Qui gère le FabLab, depuis quand.']),
                    $personnes('bureau', 'Bureau'),
                    $s('bureauMaj', 'Source de la liste du bureau', $opt + ['hint' => 'Par exemple « Conseil d\'administration élu à l\'AG du 11 juin 2025 ».']),
                    $personnes('equipe', 'Équipe', ['hint' => 'Salariés et volontaires déjà cités publiquement.']),
                    $list('chiffres', 'Chiffres clés', 'chiffre', [$s('valeur', 'Chiffre'), $s('libelle', 'Ce qu\'il mesure'),
                        $s('periode', 'Période')], ['summary' => '{{valeur}} {{libelle}}',
                        'hint' => 'Uniquement des chiffres déjà publiés, avec leur période.']),
                ]),
            ],
        ];

        return [
            'backend' => ['name' => 'proxy', 'proxy_url' => $apiurl, 'branch' => 'main'],
            'load_config_file' => false,
            'locale' => 'fr',
            'site_url' => $siteurl,
            'display_url' => $siteurl,
            // Images and PDFs are stored as medias/<name>: the site build serves the PDFs at /documents/<name>.pdf.
            'media_folder' => 'medias',
            'public_folder' => 'medias',
            'slug' => ['encoding' => 'ascii', 'clean_accents' => true, 'sanitize_replacement' => '-'],
            'collections' => [$evenements, $actualites, $machines, $projets, $documents, $partenaires, $reglages],
        ];
    }
}
