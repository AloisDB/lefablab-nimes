# Conception du nouveau lefablab.fr (4 décembre 2026, refondu le 24 décembre 2026)

Contrat commun de construction. Toute équipe qui touche au projet le suit ; une modification de ce contrat
(un champ, une adresse, un nom de fichier) se fait ici d'abord.

## 0. Cadre

- Site de l'association **Les Incroyables Possibles**, qui gère et anime **Le FabLab de Nîmes**.
- Demande de l'association (4/12/2026) : reprendre le site actuel (WordPress), design inspiré des plus beaux sites de
  fablabs, infos mises à jour (Facebook, mails publics), **site entièrement modifiable par les membres du bureau**,
  en reprenant de garDigital l'éditeur de pages (WYSIWYG), l'affichage des PDF dans la même fenêtre et le dépôt de
  documents.
- Hébergement sur un serveur de l'association ou d'un de ses membres, comptes propres au site.
- **Refonte du 24 décembre 2026**, demandée par le FabLab : cahier des charges « Site & Com » (neuf espaces, leurs
  textes et leurs rubriques), charte graphique de juillet 2025 (nouveau logo, nouvelles couleurs, § 4) et système de
  réservation (§ 3.8). Elle remplace la règle du 4 décembre « logo et couleurs actuels conservés ».
- Sources des faits : relevés du 4/12/2026, le plus récent l'emporte. **Aucun fait, chiffre, date ou prix inventé.** Un
  fait incertain est publié avec la mention prévue (`aConfirmer`, `statut: a-confirmer`) ou laissé de côté, et soumis au
  bureau.
- **Décisions de l'association (4/12/2026), prioritaires sur les relevés :**
  - le bureau élu à l'AG du 11 juin 2025 est publié (`contenu/reglages/association.json`), et le président est le
    directeur de la publication ;
  - adresse affichée : **69 rue Georges Besse, Site EERIE, 30900 Nîmes** (`adresse.codePostal` = `30900`) ; le siège
    des mentions légales reste celui du registre SIRENE (30000) ;
  - samedi : « **le 3e samedi du mois** » ;
  - tarifs machines **tous valables** (impression 3D 5 €/h, résine 10 €/h, laser 25 €/h, grande CNC 40 €/h ou 350 € les
    10 h, menuiserie 7 €/h · 60 € les 10 h · 100 € les 20 h) : aucun « à confirmer » sur ces prix ; le modèle de la
    nouvelle imprimante résine (novembre 2026) reste inconnu, ne pas écrire « Form 2 ».
- Base technique reprise de garDigital :
  Astro 7 statique, blocs React + Puck, Decap CMS, API PHP de dépôt, `publier.sh`, `contact.php`.
- Libellés et documentation en français. Le code reprend les conventions de garDigital (noms français dans le
  domaine, commentaires techniques en anglais).

## 1. Plan du site et adresses

Les adresses de premier niveau de l'ancien site sont gardées. Les articles et événements repris de WordPress gardent
leur identifiant (`<slug>-article-<id>`, `<slug>-event-<id>`) pour que les anciens liens restent valides.

| Adresse | Page | Faite de |
| --- | --- | --- |
| `/` | Accueil | page Puck `accueil` |
| `/centre-d-apprentissage/` | Centre d'apprentissage populaire : calendrier du mois, initiations, clubs, ateliers payants, Repaire Café | page Puck `centre-d-apprentissage` |
| `/machines/` | Atelier partagé : espaces, machines, règles, tarifs, réservation | page Puck `machines` + `reglages/espaces.json` |
| `/machines/<id>/` | Fiche machine | collection `machines` |
| `/agenda/` | Agenda des ateliers | page Puck `agenda` (section agenda filtrable) |
| `/agenda/<id>/` | Fiche atelier, inscription | collection `evenements` |
| `/agenda.ics` | Abonnement calendrier | collection `evenements` |
| `/adherer/` | Adhérer (formules, étapes, questions) | page Puck `adherer` |
| `/entreprises/` | Notre entreprise : fabrication d'objets, animations, références, devis | page Puck `entreprises` |
| `/reseau-de-faiseurs/` | Réseau de faiseurs : fiches des entrepreneurs adhérents | page Puck `reseau-de-faiseurs` + `partenaires.json` (`faiseur`) |
| `/laboratoire/` | Laboratoire : projets de recherche et financeurs | page Puck `laboratoire` + collection `projets` |
| `/club-fabriquer-demain/` | Club Fabriquer demain (onglet « Club entreprises ») : forfaits annuels, les salariés fabriquent | page Puck `club-fabriquer-demain` |
| `/le-blog/` | Actualités | page Puck `le-blog` (bandeau) + liste |
| `/le-blog/<id>/` | Article | collection `actualites` |
| `/le-blog/rss.xml` | Flux RSS des 20 derniers articles, annoncé sur chaque page ; les anciennes adresses `/feed/` y mènent | collection `actualites` |
| `/actions-et-projets/` | Actions et projets | page Puck `actions-et-projets` + liste |
| `/actions-et-projets/<id>/` | Fiche projet | collection `projets` |
| `/le-lieu/` | Notre histoire : projet, frise, partenaires historiques, association | page Puck `le-lieu` |
| `/la-charte-d-un-fablab/` | La charte d'un fablab | page Puck `la-charte-d-un-fablab` |
| `/contact/` | Contact, horaires, accès, équipe, réseaux, newsletter, formulaire | page Puck `contact` |
| `/documents/` | Documents publics (PDF) | page Puck `documents` + liste `contenu/documents.json` |
| `/documents/<nom>.pdf` | Un PDF, ouvert dans le visualiseur du navigateur, même onglet | `contenu/medias/*.pdf` |
| `/mentions-legales/`, `/confidentialite/`, `/accessibilite/` | Pages légales | code + faits de `reglages/site.json` |
| `/404.html` | Page introuvable | code |
| `/admin/` | Éditeur (connexion requise) | PHP `editeur/public/` |
| `/contact.php` | Envoi du formulaire de contact, des inscriptions et de la liste d'attente | PHP `public/contact.php` |
| `/reserver/` | Réservation des machines et inscription aux séances, avec un compte de membre (§ 3.8) | PHP `editeur/membres/` |
| `/admin/reservations/` | Planning, séances, membres, règlements, machines et règles, pour l'équipe | PHP `editeur/public/reservations/` |
| `/reservations.json` | Séances avec compte et fermetures, lues par les réservations | `src/pages/reservations.json.ts` |
| `/reserver/places.php` | Places restantes des séances, lues par les pages du site | PHP `editeur/membres/places.php` |

En-tête : barre utilitaire (ouvert ou fermé, prochain atelier, newsletter, téléphone), logo, boutons « Adhésion »
(`/adherer/`) et « Réserver une machine » (`/reserver/`), puis le menu sur sa propre ligne : Accueil · Centre
d'apprentissage · Atelier partagé · Entreprise · Réseau de faiseurs · Laboratoire · Club entreprises · Histoire ·
Contact. Menu complet à partir de 1 200 px, repliable en dessous ; sous 860 px, les deux boutons passent en tête du
menu. Sans JavaScript, le menu reste visible en entier. Pied de page : adresse avec le logo, « Horaires » (« On vous
accueille »), « Nos services » (réserver, adhérer sur HelloAsso, newsletter), puis les autres pages, les réseaux et les
pages légales. Entreprise et club se renvoient l'un à l'autre : avec les prestations, le FabLab fabrique, sur devis ;
avec le club, ce sont les salariés qui fabriquent, au forfait annuel. Menu, liens du pied de page, réseaux et sujets du
formulaire sont des réglages (§ 2.1).

Thème clair uniquement (pas de thème sombre). Aucun traceur soumis à consentement (seul le stockage de session du
navigateur garde une saisie de formulaire et une fenêtre déjà vue), aucune police ou ressource externe chargée par le
site. Les trois pages légales sont datées par `src/components/legal/maj.ts` : `LEGAL_MAJ`, à changer à chaque modification
(y compris d'un fait des mentions légales saisi dans l'éditeur) ; `DECLARATION_ETABLIE`, seulement quand la déclaration
d'accessibilité est refaite.

## 2. Modèle de contenu (`contenu/`)

Tout ce que le bureau modifie vit dans `contenu/`. Le site le lit au moment de la fabrication et refuse de se
fabriquer si un fichier est invalide (schémas zod). Les champs facultatifs laissés vides par l'éditeur arrivent en
`""` ou `null` : les lire comme absents (helper `facultatif` de garDigital). Les liens web sont `https?` uniquement.
Une image est une valeur `medias/<fichier>` ; un PDF une valeur `medias/<fichier>.pdf`.

Énumérations partagées :
- `pole` : `numerique` (impression 3D, laser, CNC, scan, modélisation), `bois-metal` (menuiserie, métallerie,
  modélisme), `textile` (couture, retouches, tissage), `reparation` (réparation, électronique, solidaire).
- `public` : `tous`, `adultes`, `enfants`, `femmes` (Brico Girls, non mixte), `familles`.

### 2.1 `contenu/reglages/site.json` (fichier unique)
```jsonc
{
  "nom": "Le FabLab de Nîmes",
  "structure": "Les Incroyables Possibles",            // association loi 1901 qui gère le FabLab
  "slogan": "…",                                       // phrase courte, reprise de l'existant
  "url": "https://lefablab.fr",
  "email": "maker@lefablab.fr",
  "telephone": "09 80 56 14 08",
  "adresse": { "lieu": "Site EERIE", "rue": "69 rue Georges Besse", "codePostal": "30900", "ville": "Nîmes" },   // lieu facultatif
  "itineraire": "https://…",                            // lien de carte (facultatif)
  "acces": "…",                                         // texte : bus, arrêt (facultatif)
  "horaires": {
    "semaine": [                                        // un élément par jour ouvert, jours = lundi…dimanche
      { "jour": "mardi", "creneaux": [ { "de": "10:00", "a": "13:00", "note": "sur rendez-vous" },
                                        { "de": "14:00", "a": "18:00", "note": "sans rendez-vous" } ] },
      { "jour": "samedi", "rang": 3, "creneaux": [] }   // rang (samedi seulement) : une seule semaine du mois
    ],                                                  // (le 3e samedi) ; sans créneau (permis seulement avec
                                                        // un rang) : « Aujourd'hui, horaires dans l'agenda »,
                                                        // ni « Ouvert » ni « Fermé » ; la ligne « Samedi » des
                                                        // horaires s'écrit d'après ce rang (« Le 3e samedi du
                                                        // mois, voir l'agenda », phraseSamedi)
    "note": "…"                                         // facultatif
  },
  "fermetures": [ { "du": "AAAA-MM-JJ", "au": "AAAA-MM-JJ", "motif": "…" } ],   // exceptionnelles, peut être vide
                                                         // (motif facultatif) ; elles ferment aussi les
                                                         // réservations (§ 3.8)
  "reseaux": [ { "nom": "Facebook", "url": "https://…" } ],   // dans l'ordre affiché, peut être vide
  "newsletter": "https://…",                            // facultatif
  "newsletterTexte": "…",                               // phrase de la page Contact (facultatif)
  "helloasso": { "adhesion": "https://…", "dons": "https://…" },   // dons facultatif
  "annonce": { "visible": true, "texte": "…(≤160)", "lienTexte": "…(≤40)", "lien": "/… ou https://…",
               "jusqua": "AAAA-MM-JJ" },                 // dernier jour affiché, à Nîmes (facultatif) : la page la
                                                         // retire d'elle-même ensuite, avant la publication suivante
  "menu": [ { "texte": "Accueil", "lien": "/" } ],       // 1 à 9 liens, 115 caractères de noms en tout (menu
                                                         // complet sur une ligne dès 1 200 px)
  "piedDePage": [ { "texte": "…", "lien": "/… ou https://…" } ],  // les autres pages (au moins un lien) ; les
                                                         // liens légaux restent dans le code
  "sujetsContact": [ { "texte": "…(≤80)", "cle": "devis" } ],  // au moins un ; le texte devient l'objet de l'e-mail,
                                                         // la clé (facultative) sert aux liens /contact/?sujet=devis
  "legal": { "rna": "W302014022", "siret": "831 104 716 00020", "fondation": "28 juin 2017",
             "siege": "69 rue Georges Besse, 30000 Nîmes", "directeurPublication": "…",
             "hebergeur": "…", "hebergeurContact": "" }
}
```

### 2.2 `contenu/reglages/adhesion.json`
```jsonc
{
  "validite": "un an, de date à date",
  "formules": [ { "id": "particulier", "nom": "Particulier", "prix": 40, "unite": "par an",
                  "public": "…", "detail": "…", "miseEnAvant": true } ],   // unite, public et detail facultatifs ;
                                                         // prix null = « sur devis »/gratuit selon detail
  "avantages": [ "…" ],                                // ce que donne l'adhésion
  "conditions": [ "…" ]                                 // assurance RC, règlement intérieur…
}
```
Les étapes pour devenir membre (visite découverte → adhésion HelloAsso → initiations → fabriquer) sont un bloc
« Étapes » des pages (`adherer`, `accueil`), écrit dans l'éditeur de pages avec ses cotes.

### 2.3 `contenu/reglages/association.json`
```jsonc
{
  "presentation": "…",                                 // texte court (qui gère le FabLab, depuis quand)
  "bureau": [ { "nom": "…", "role": "…" } ],
  "bureauMaj": "…",                                    // d'où vient la liste (« CA élu à l'AG du 11 juin 2025 »), facultatif
  "equipe": [ { "nom": "…", "role": "…" } ],           // salariés et volontaires cités publiquement
  "chiffres": [ { "valeur": "400", "libelle": "usagers par an", "periode": "2025-2026" } ]
}
```

### 2.4 `contenu/machines/<id>.json` (une fiche par machine ou poste)
```jsonc
{
  "nom": "Découpe laser 160 W",
  "pole": "numerique",
  "espace": "decoupe-laser",         // espace de l'atelier partagé (§ 2.12)
  "modele": "…",                     // facultatif
  "resume": "…(≤200)",
  "description": "…",                // facultatif, texte long (paragraphes séparés par une ligne vide)
  "photo": "medias/…", "alt": "…",   // facultatifs (alt requis si photo)
  "cote": "1600 × 945 mm",           // zone de travail, facultatif : affichée comme une cote de dessin technique
  "caracteristiques": [ { "libelle": "Puissance", "valeur": "160 W" } ],
  "tarif": "25 €/h",                 // facultatif ; absent = « nous contacter »
  "tarifNote": "…",                  // facultatif (minimum facturé, matière comprise…)
  "initiation": "LAS",               // facultatif : préfixe des codes d'ateliers qui forment à la machine (#LAS2025)
  "habilitation": true,              // formation obligatoire avant usage autonome
  "aConfirmer": false,               // true : caractéristiques ou tarif à valider par le fabmanager, affiché en clair
  "ordre": 10
}
```

### 2.5 `contenu/evenements/<id>.md` (ateliers, initiations, stages, clubs, événements)
Front matter :
```yaml
titre: "Initiation à la découpe laser"
date: 2026-12-10            # jour (AAAA-MM-JJ)
debut: "18:30"              # facultatif ; absent = horaire non communiqué (jamais inventé)
fin: "20:30"                # facultatif
type: initiation            # initiation | stage | atelier | club | evenement
pole: numerique             # facultatif
public: adultes             # tous | adultes | enfants | femmes | familles
age: "dès 12 ans"           # facultatif
code: "#LAS2025"            # facultatif
tarif: "Gratuit pour les membres"   # facultatif, texte libre (« 40 € », « Participation libre »)
reserveMembres: true
places: 12                  # facultatif ; compté et limité quand mode = reservation
complet: false
statut: confirme            # confirme | a-confirmer | reporte | annule
inscription:
  mode: reservation         # reservation (avec un compte, défaut de l'éditeur, § 3.8) | formulaire (formulaire du
                            # site → E-mail de contact) | lien | sur-place | contact
  lien: "https://…"         # requis si mode = lien
  libelle: "…"              # facultatif (« Billetterie HelloAsso », « Billetterie des Briconomes »)
animation: "…"              # facultatif : qui anime (nom public ou structure partenaire)
lieu: "…"                   # facultatif, défaut : le FabLab
photo: "medias/…"           # facultatif
alt: "…"
document: "medias/….pdf"    # facultatif : bouton qui ouvre le PDF dans le même onglet
documentLibelle: "…"        # facultatif (≤60)
```
Corps : description en Markdown restreint (gras, italique, liens, titres h2/h3, listes, citations ; jamais de HTML).
Au rendu, les intertitres d'un texte (fiche, actualité, projet) commencent au h2, sous le h1 de la page, quel que soit
le nombre de `#` saisis (`titresSousLeH1`, `src/lib/markdown.mjs`, branché dans `astro.config.mjs`).

### 2.6 `contenu/actualites/<id>.md`
```yaml
titre: "…"
date: 2026-11-13
categorie: vie-asso         # vie-asso | projets | entreprises | recrutement | agenda
resume: "…(≤240)"
aLaUne: false               # true : en tête du diaporama de l'accueil
photo: "medias/…"           # facultatif
alt: "…"
document: "medias/….pdf"    # facultatif
documentLibelle: "…"
```
Corps : Markdown restreint. Le résumé s'affiche en chapô sous le titre (actualités et projets), sauf quand le texte
commence déjà par lui, comme les résumés coupés repris de WordPress (`resumeDansLeTexte`, `src/lib/markdown.mjs`).

### 2.7 `contenu/projets/<id>.md`
```yaml
titre: "…"
categorie: projet           # action | projet
periode: "2024-2025"        # facultatif
resume: "…(≤240)"
photo: "medias/…"           # facultatif
alt: "…"
partenaires: ["…"]          # facultatif
ordre: 10
```
Corps : Markdown restreint.

### 2.8 `contenu/partenaires.json`
`{ "partenaires": [ { "id": "nimes-metropole", "nom": "…", "role": "…", "rang": "financeur", "url": "https://…", "logo": "medias/…" } ] }`
`rang` : `financeur` | `partenaire` | `reseau` | `membre` (fiche montrée seulement sur les pages réseau et club).
`role`, `url` et `logo` facultatifs, comme `faiseur` et `club` (cases qui placent la fiche sur `/reseau-de-faiseurs/` et
`/club-fabriquer-demain/`), `activite` et `reseaux`. Seuls les partenaires cités
publiquement (site, AG 2026, Facebook, mails publics) y figurent.

### 2.9 `contenu/documents.json`
`{ "documents": [ { "titre": "Règlement intérieur 2026", "fichier": "medias/reglement-interieur-2026.pdf", "description": "…", "date": "2025-12-01" } ] }`
Liste les PDF publics de `/documents/`. Un PDF déposé mais non listé reste servi s'il est lié ailleurs.

### 2.10 `contenu/pages/<page>.json` (pages Puck)
Pages : `accueil`, `centre-d-apprentissage`, `machines`, `agenda`, `adherer`, `entreprises`, `reseau-de-faiseurs`,
`laboratoire`, `club-fabriquer-demain`, `le-blog`, `actions-et-projets`, `le-lieu`,
`la-charte-d-un-fablab`, `contact`, `documents`. Format Puck `{ root: { props: {…} }, content: [blocs], zones: {} }`,
validé par `pageValide()` comme chez garDigital. `root.props` porte le `titre` (onglet, résultats de recherche, liste
des pages de l'éditeur) et la `description` de la page, modifiables dans le panneau « Page » de l'éditeur ; vides,
`src/data/pages.ts` donne les valeurs par défaut. L'accueil n'a que la description : son titre est le nom du FabLab.

### 2.11 `contenu/medias/`
Images (png, jpg, webp, avif, gif ; pas de SVG ; ≤ 2000 px de côté) et PDF (≤ 10 Mo). Noms en minuscules sans accents.
Photos : uniquement de vraies photos du FabLab déjà publiées par lui ; pas les photos de banque d'images de 2017,
pas la photo Midi Libre ; seulement des personnes qui ont donné leur accord (pour un mineur, accord écrit des
parents), sinon visages floutés ou photo recadrée. La liste des photos retenues est
soumise au bureau.

### 2.12 `contenu/reglages/espaces.json`
`{ "espaces": [ { "id": "bois", "nom": "Atelier bois", "texte": "…", "fonctionnement": ["…"], "formation": "…", "referents": "…", "reservable": true } ] }`
Dans l'ordre de la page ; `id` libre (minuscules, chiffres, tirets), chacun une seule fois : le bureau ajoute un espace
dans l'éditeur, et les fiches machine le proposent une fois la page rechargée. Les réservations emploient les mêmes
identifiants : un espace à réserver se crée aussi chez elles (`docs/guide-editeur.md`, point 3). Les machines d'un
espace sont les fiches qui le nomment. `referents` vide n'affiche rien ; `reservable` montre le bouton « Réserver »,
vers `/reserver/#<id>`.

## 3. Éditeur en ligne (`/admin/`)

Deux éditeurs, repris de garDigital, sans Moodle :
- **Pages du site** (`/admin/pages.php?page=<id>`) : Puck, mêmes blocs React que le site, aperçu fidèle, dépôt
  d'images et de PDF, verrou optimiste (sha256), contrôles du build avant publication. Un bloc s'ajoute d'un clic ou
  d'Entrée et se déplace par « Monter » et « Descendre » (Puck ne le fait qu'en le glissant) ; un texte collé est remis
  dans la forme que l'éditeur écrit lui-même : listes de Word, liens vers lefablab.fr ramenés à leur page, renvois
  internes du document (`#_Toc…`) devenus du texte, retours à la ligne d'un texte modifié dans la page. Le lien des
  textes est celui de l'éditeur (`LienRiche`), pas celui de Puck : un lien collé garde son adresse, même quand son
  texte en montre une autre (`src/editeur-pages/collage.ts`).
- **Fiches et réglages** (`/admin/fiches.php`) : Decap CMS (backend `proxy`) pour agenda, machines, actualités, projets,
  partenaires, documents, réglages du site, de l'adhésion, de l'association et de l'atelier partagé (espaces).
  `editeur/public/fiches.js` relit la liste après chaque enregistrement (un retour en arrière juste après une
  publication se publie) et remet un texte collé (Word, LibreOffice, Google Docs, e-mail) dans la forme que Decap 3.18
  sait lire, sans quoi il perdait ou collait des mots ; les renvois internes du document (sommaire, `#_Toc…`), qui ne
  mènent nulle part sur le site et arrêteraient la publication, y deviennent du texte (`e2e/editeur-fiches.spec.ts`).
- **Accueil de l'éditeur** (`/admin/`) : choix entre les deux, **Réservations** (§ 3.8), état de la dernière publication,
  compte connecté, déconnexion ; lien « Comptes » pour les administrateurs. Chacun n'y voit que ce que son rôle ouvre.

### 3.1 Comptes (remplacent Moodle)
- Fichier hors du site : `comptes.json` dans le dossier de données de l'éditeur (serveur :
  `/srv/lefablab/editeur-donnees/`, local : `editeur/.local/`). Entrée :
  `{ "id": "…", "nom": "…", "role": "admin|equipe|editeur|accueil", "hash": "<password_hash>|null", "invitation": { "jeton": "<sha256>", "expire": "<ISO>" }|null, "cree": "<ISO>" }`.
- Rôles : `accueil` (« Réservations »), `editeur` (« Éditeur du site »), `equipe` (« Site et réservations »), `admin`
  (« Administrateur » : les deux, et les comptes). Droits : `comptes::peut()`.
- Un administrateur invite un membre depuis `/admin/comptes.php` (identifiant, nom, rôle) : le serveur crée un **lien
  d'invitation** à usage unique valable 7 jours, affiché une seule fois pour être transmis ; le membre choisit son mot
  de passe (12 caractères minimum, ni l'identifiant, ni le nom, ni un seul caractère répété) sur
  `/admin/invitation.php`. Même mécanisme pour un mot de passe oublié (nouveau
  lien). Retirer un compte coupe l'accès immédiatement (la session vérifie que le compte existe encore). On ne peut
  pas retirer ni rétrograder un administrateur s'il ne reste aucun autre administrateur ayant choisi son mot de passe
  (un administrateur seulement invité ne compte pas). Après chaque action, `comptes.php` redirige (POST puis GET) :
  recharger la page ne refait pas un nouveau lien qui annulerait celui déjà transmis. Aucun mot de passe n'est jamais
  créé par l'installateur ni par Claude.
- Premier administrateur : l'installateur (ou `php editeur/bin/compte.php inviter <id> "<Nom>" admin`) crée une
  invitation et affiche le lien.
- Sécurité : session PHP à cookie propre (`path=/admin/`, `HttpOnly`, `Secure` hors `localhost`, `SameSite=Strict`),
  `session.use_strict_mode`, régénération à la connexion, expiration après 2 h d'inactivité. Sans compte, le cookie
  `lefablab_editeur` n'est posé que par les pages de connexion et d'invitation, et la session est effacée au bout d'une
  heure. La connexion ramène à la page, à la fiche ou au jour demandé (`session::RETOUR`), et dit si un envoi a été
  perdu ; jeton CSRF par session sur toute requête qui modifie (API : `api.php?jeton=…`, comparé par `hash_equals`) ;
  contrôle de l'en-tête `Origin` sur les POST ; `password_verify` à temps constant (y compris pour un identifiant
  inconnu) ; limitation des essais (sur 15 min : 5 échecs par identifiant et 30 par adresse IP, pour que les membres
  derrière la connexion du FabLab ne se bloquent pas entre eux ; une adresse IPv6 compte par réseau /64) ; une connexion
  réussie pose un cookie d'appareil `lefablab_appareil` (un an, `path=/admin/`, heure + HMAC de l'identifiant, clé
  `appareils.cle` du dossier de données) : depuis cet appareil, les échecs comptent par appareil (5 / 15 min) au lieu de
  l'identifiant, qu'un inconnu peut remplir pour bloquer le titulaire ; messages d'erreur génériques ; `noindex` et
  `no-store`. L'état de la publication, lu toutes les 6 s, ne compte comme activité que s'il est envoyé pour une vraie
  modification de page (`etat` avec `actif`, au plus toutes les 5 min) : un onglet oublié se ferme toujours après 2 h.
  Les modifications non publiées d'une page sont gardées dans le navigateur (`localStorage`, une clé par page) et
  reprises à la réouverture si la page n'a pas été publiée entre-temps par quelqu'un d'autre (sinon proposées).
- Journal : chaque enregistrement note le nom du compte (`.journal`, comme garDigital).

### 3.2 Remise des réglages à l'éditeur de pages
`pages.php` écrit `<script type="application/json" id="editeur-reglages">` :
`{ "api": "api.php?jeton=…", "site": "<adresse du site public>", "page": "<id>", "liens": { "accueil": "./", "fiches": "fiches.php" } }`.
La liste des pages et leurs adresses viennent de `<site>/donnees-editeur.json` (fabriqué par le site). `pages.php`
n'accepte qu'un `page` de la forme `[a-z0-9-]{1,60}` dont le fichier `contenu/pages/<page>.json` existe.

### 3.3 API de dépôt (`api.php` → `lib/depot.php`)
Protocole `proxy` de Decap, repris tel quel de garDigital (actions `info`, `entriesByFolder`, `entriesByFiles`,
`getEntry`, `persistEntry`, `getMedia`, `getMediaFile`, `persistMedia`, `deleteFile(s)`, `getDeployPreview`, `gdStatus`
renommée `etat`). Liste blanche :
- entrées : `evenements/*.md`, `actualites/*.md`, `projets/*.md`, `machines/*.json` ;
- fichiers uniques : `partenaires.json`, `documents.json`, `reglages/(site|adhesion|association|espaces).json`,
  `pages/<id>.json` (une page qui existe : l'éditeur n'en crée pas) ;
- un titre qui contient « ~ » ou commence par « _ » est refusé avec un message : il ne peut pas faire une adresse ;
- médias : images et PDF de `medias/` (mêmes limites et contrôles que garDigital : base64 strict, type réel, réduction
  à 2000 px, PDF sans JavaScript ni fichier joint, écriture atomique) ;
- motifs ancrés avec `\z`.

### 3.4 Publication
Comme garDigital : chaque enregistrement crée `.a-publier` ; `deploy/publier.sh` (cron chaque minute, utilisateur
système `lefablab`, ni root ni le serveur web) refabrique le site et ne remplace la version en ligne que si la
fabrication réussit ; l'erreur s'affiche en rouge dans l'éditeur (détail dans `fabrication/.publication.log`) ;
historique du contenu (60 copies, 6 mois). Chaque nuit à 0 h 07, `publier.sh --jour` refait le site sans demande, pour
que l'agenda suive la date. PHP tourne dans un pool à part (compte `lefablab-web`, `deploy/php-fpm-lefablab.conf`) ; les
e-mails partent par Google avec msmtp (`/etc/lefablab/msmtprc`). Sauvegarde de chaque nuit du contenu (images
comprises), des comptes et des réservations, gardée 30 jours, copiable hors du serveur (`editeur/outils/sauvegarde.sh`).
Journaux nginx du site gardés 6 mois, sans les paramètres des adresses, qui portent des liens à usage unique et des noms
cherchés ; `error.log`, qui écrit les adresses entières, ne reçoit plus rien de `/admin/` ni de `/reserver/`. Une panne
de PHP s'y lit donc dans `access.log`, par son code (413, 502, 504), et dans `/var/log/lefablab/php.log`, gardé 6 mois
lui aussi. nginx limite toutes les pages PHP, `contact.php` et `api.php` compris : 10 requêtes par seconde et par
adresse IP (par réseau /64 en IPv6), avec une réserve de 40 ; au-delà, la réponse est 429. Un envoi pèse 64 Mo au plus vers
`api.php`, 3 Mo vers les autres pages de l'éditeur, 64 Ko vers `/reserver/` et `contact.php`. Bascule depuis WordPress,
mises à jour et restauration : `deploy/LISEZMOI.txt`. Chemins serveur :
`/srv/lefablab/{source,contenu,fabrication,site,contenu-historique,editeur,editeur-donnees,sauvegardes,tmp}` (`tmp` :
dossier temporaire de PHP, propre au FabLab), `/var/log/lefablab/`, cron `/etc/cron.d/lefablab-site`,
`lefablab-reservations` (toutes les 2 minutes) et `lefablab-sauvegarde`, marqueur `/srv/lefablab/.editeur-en-service`
(une fois en service, une livraison n'écrase jamais le contenu en ligne).

### 3.5 En local
`npm run dev` (site, port 4321) et `npm run editeur` (port 8081 : site de la dernière fabrication, éditeur, `/reserver/`
et `/admin/reservations/` à la même adresse ; contenu = `contenu/` du dépôt, comptes et réservations dans
`editeur/.local/`, ignoré par git ; aucun e-mail ne part). `npm run editeur` refait l'éditeur de pages et l'habillage
des réservations quand leurs sources ont changé ; le site, lui, se refait par `npm run build`. Le vice-président valide
en local avant toute livraison.

### 3.6 PDF
Repris de garDigital : un PDF déposé (éditeur de pages ou fiches) est servi à `/documents/<nom>.pdf` et tous les liens
vers un PDF s'ouvrent **dans le même onglet**, dans le visualiseur du navigateur (pas de `target`, pas de
téléchargement forcé). L'éditeur refuse de supprimer une image ou un PDF que le contenu nomme encore, ou de supprimer
ou renommer une fiche vers laquelle mène encore un lien interne (`/agenda/<id>/`, `/le-blog/<id>/`… : la fabrication
s'arrêterait), avec la liste des fiches et pages concernées ; ce qu'il supprime, et l'image ou le PDF qu'un envoi du même nom remplace (aussitôt depuis
l'onglet Médias, à la publication de la fiche depuis une fiche), va dans `contenu/.corbeille/` pour 30 jours (dossier
caché : ni publié, ni dans l'historique, ni dans le ZIP ; ce qui y a plus de 30 jours part à la modification
suivante). La médiathèque reçoit des vignettes de 400 px (`contenu/.vignettes/`) : son bouton « Télécharger un
aperçu » donne cette vignette, et un fichier vide pour un PDF. À la fabrication, le texte d'un lien vers un PDF du
site reçoit son format et son poids, « Lire le portfolio (PDF, 8,7 Mo) », que le lien vienne d'un texte, d'un bouton
ou d'un bloc (`src/lib/pdf.mjs`) ; la même passe applique la typographie française (`src/lib/typo.mjs` : espaces
fines, apostrophe typographique, « 10 h 30 »), au texte visible seulement.

### 3.7 Inscriptions et contact
`public/contact.php` (repris de garDigital) envoie un seul e-mail et ne stocke aucun message. Destinataire : l'« E-mail
de contact » du site publié (`contact.email` de `/donnees-editeur.json`, à la racine web) s'il est valide et finit
par `@lefablab.fr` (un compte de l'éditeur volé ne peut pas détourner les messages), sinon `maker@lefablab.fr` ;
l'expéditeur reste `maker@lefablab.fr` (SPF, DMARC). E-mail MIME en UTF-8, quoted-printable, avec `Date`,
`Message-ID` et un objet encodé. Il accepte le formulaire de contact (`formulaire=contact`) et l'inscription à un
atelier (`formulaire=inscription`, champs `atelier` = identifiant de l'événement, `atelierTitre`, `atelierDate`,
prénom, nom, e-mail, téléphone, message) et renvoie vers `/contact/?envoi=ok|erreur` ou
`/agenda/<id>/?envoi=ok|erreur` (identifiant vérifié par le motif des noms de fichiers de l'éditeur,
`[a-z0-9][a-z0-9_-]{0,199}`, jamais recopié ailleurs que dans le chemin), avec `&motif=` (delai, prenom, nom, email,
message, limite) quand une vérification refuse l'envoi, et le message à afficher en ancre (`#envoi-ok`,
`#envoi-erreur`, `#envoi-<motif>`) : il s'affiche aussi sans JavaScript (`:target`) ; avec JavaScript il reçoit le
focus et marque le champ à corriger (`MessagesEnvoi.astro`, `src/lib/formulaire.ts`). Protections : pot de miel,
piège à robots (secondes passées sur la page, mesurées par le navigateur seul : vide sans JavaScript, l'envoi passe
alors), envois depuis un autre site refusés (`Origin`, `Referer`), 5 envois par adresse IP (par réseau /64 en IPv6) et
40 en tout par heure.
Les compteurs portent une empreinte HMAC-SHA-256 de l'adresse IP, à clé secrète tirée au premier envoi (fichier 0600
hors de la racine web, dossier temporaire de PHP : `/srv/lefablab/tmp` sur le serveur) ; ils sont effacés au premier
envoi après l'heure, et un envoi refusé n'y ajoute rien. Quand un e-mail ne part pas, le journal garde la sorte de
demande, jamais le sujet ni le message. La limite de nginx (§ 3.4) s'y applique aussi. Autotest :
`scripts/test-contact.sh`.

### 3.8 Réservations, « Complet » et liste d'attente
Outil propre au site : PHP et SQLite, dans `editeur/`, sans dépendance. Il vérifie l'adhésion et les formations, compte
les places des machines, des espaces et des séances, et tient la liste d'attente. Règles, fichiers et tests :
`docs/reservations.md` ; mode d'emploi de l'équipe : `docs/guide-reservations.md`.

Machines, tarifs, horaires et règles vivent dans la base, et se changent dans `/admin/reservations/` : une mise à jour
du site n'y touche jamais. Le bouton « Réserver » est une constante (`LIEN_RESERVATION`, `src/data/site.ts`), pas un
réglage. Une séance s'écrit dans l'agenda : avec `mode: reservation`, elle passe dans les réservations à la
publication, et sa page montre les places restantes, « Complet », puis « Rejoindre la liste d'attente ».

Choix à connaître :
- **Rien ne s'ouvre sans formation décidée** : les machines dont le bureau n'a pas choisi la formation démarrent
  fermées.
- **Le code relie une séance à ses machines** (`#LAS2025` et `LAS`) : la séance permet de valider la formation et garde
  les machines pendant qu'elle a lieu, pour l'équipe aussi.
- **Ce qui est déjà pris n'est jamais annulé en silence** : l'équipe voit ce qui gêne et décide ; une fermeture
  n'annule aucune séance.
- **Le prix est gardé avec la réservation** : un tarif changé ne vaut que pour les suivantes. Une réservation réglée puis
  annulée reste à rembourser.
- **Effacer un compte ne change pas la caisse** : ce qui a été payé reste compté, sans le nom.

Une séance en `mode: formulaire` dont la case « Complet » est cochée garde l'autre liste d'attente : le formulaire
`FormulaireInscription.astro` (`attente=oui`), envoyé à l'équipe par `contact.php`.

### 3.9 Mise à jour d'un site en service
`deploy/installer.sh` compare trois versions de chaque contenu (celle de la dernière livraison, la nouvelle, celle en
ligne) avec `deploy/fusion-contenu.php` : un champ que personne n'a modifié en ligne prend la nouvelle valeur, un champ
modifié en ligne est gardé et nommé. `--remplacer=<fichier>` impose la version livrée. Si la fabrication échoue, l'ancien
contenu est remis.

## 4. Design : « carnet d'atelier »

Couleurs, logo et police des titres viennent
depuis le 24 décembre 2026 de la **charte graphique de juillet 2025**. Résumé contraignant :

- **Couleurs de la charte** : rouge `#D94C4C`, jaune `#F2B100`, beige `#E8DEC3` (logo) ; violet `#5A2B6E`, bleu clair
  `#A0DCE0` ; gris du texte `#3A3A3A` (`--gris`, `--encre`). Dérivés pour le contraste (AA) : papier `#FBF8F0`, lilas
  `#EEE4F1`, rouge-texte `#A62F2F`, bleu-profond `#17505F`, ok `#2F6B45`. Le rouge de la charte ne sert jamais à un
  petit texte. Pas de dégradé. Valeurs et rapports de contraste : `src/styles/tokens.css`.
- **Logo de 2025** (trois couleurs), sur la bande violette de l'en-tête et du pied de page.
- **Typographies** (auto-hébergées, `@fontsource-variable`) : Jost Medium (500, `--graisse-titre`) pour les titres (la
  charte demande Futura Medium, payante), Atkinson Hyperlegible Next (texte, 18 px minimum), Atkinson Hyperlegible Mono
  (codes, horaires, tarifs, cotes).
- **Tracés de la charte** : dessins au trait beige (`src/assets/traits-*.svg`), en décor seulement.
- **Même charte partout** : `/reserver/`, `/admin/` et les PDF de `livraison/` reprennent ces couleurs, ces polices et
  le logo (`scripts/vendor-editeur.sh` copie les jetons du site, `scripts/pdf-doc.mjs` fait les PDF). Les pages
  s'impriment avec leurs fonds de couleur.
- **Motifs propres au lieu** : trame sergée / hachure de coupe à 45° (le sergé de Nîmes), cotes de dessin technique
  qui portent toujours une vraie donnée, plaques signalétiques à coins coupés pour codes et caractéristiques.
- **Pôles** : une couleur de surface **et** un pictogramme par pôle (numérique bleu-ciel/bleu-profond, bois-métal
  sable/encre, textile lilas/violet, réparation jaune/encre).
- **Composants** : barre utilitaire avec statut d'ouverture calculé (« Ouvert · jusqu'à 18 h » / « Fermé · réouverture
  mardi 10 h », fermetures exceptionnelles comprises) ; premier écran asymétrique (titre, quatre verbes Apprendre ·
  Fabriquer · Partager · Diffuser, deux boutons, mosaïque de vraies photos annotées) ; prochains rendez-vous en lignes
  compactes ; portes par public en bento (Je découvre, En famille, Brico Girls, Entreprise ou association) ; comment ça
  marche en trois étapes cotées ; cartes machines « plaque signalétique » ; cartes atelier avec tuile date, durée
  calculée, états écrits en toutes lettres (Places disponibles, Complet hachuré, Entrée libre, À confirmer) ; agenda
  groupé par mois, filtres en puces (`aria-pressed`, état dans l'URL, compteur annoncé) ; tableau des tarifs en mono à
  chiffres tabulaires ; actualités en diaporama sur l'accueil (flèches, jamais automatique) ; calendrier du mois ; bande des partenaires sans défilement ; pied de page violet-nuit.
- **Mouvement** : seulement `transform` et `opacity` ; cotes qui se tracent une fois, fondu des filtres, élévation de
  2 px au survol et au focus ; aucun carrousel automatique, parallaxe ou compteur animé ; tout s'arrête avec
  `prefers-reduced-motion`.
- **Accessibilité** : AA vérifié, focus visible dessiné (3 px violet), lien d'évitement, `<time datetime>`, cibles de
  44 px, état jamais porté par la seule couleur.
- **Éditable sans casser le design** : choix bornés dans les blocs (fond parmi papier, sable, lilas, violet-nuit ;
  ratio d'image imposé ; aucune couleur ni taille libre).

## 5. Blocs de l'éditeur de pages

Repris de garDigital et restylés : Bandeau de page, Titre et texte, Cartes, Tuiles, Étapes (ex-Calendrier),
Questions fréquentes, Deux colonnes, Bande avec photo, Bande avec bouton, Citation, Fenêtre d'annonce, Section du site,
Prochains rendez-vous, Partenaires, Chiffres clés. Retirés (propres à garDigital) : Formations, Temps forts (carrousel),
Appel à l'adhésion HelloAsso de garDigital, jetons garDigital. Nouveaux : Premier écran (accueil), Portes par public,
Machines à la une, Tableau des tarifs, Formules d'adhésion, Dernières actualités, Horaires et accès, Document PDF,
Rubriques, Activités (quoi, pour qui, quand…), Frise, Diaporama des actualités, Tableau comparatif (2 à 4 formules côte à côte, page du club ; trop large pour l'écran, à 320 px ou à quatre formules
sur un téléphone, il défile de côté et s'estompe du côté des formules cachées ; chaque formule garde sa place dans les
lignes, `cle` c1 à c4, si bien que la supprimer, la déplacer ou la dupliquer emporte ses cases).
Fenêtre d'annonce : une seule ouverte à la fois ; sans JavaScript, sa carte s'affiche dans la page ; jamais imprimée ;
sa photo n'est téléchargée qu'à l'ouverture ; la fabrication de nuit la retire après son dernier jour.
Sections du site (composants Astro) : agenda, calendrier du mois, espaces et machines, réseau de faiseurs, entreprises du
club, projets du laboratoire, financeurs, équipe, réseaux et newsletter, liste des actualités, liste des projets, bureau
et équipe, partenaires détaillés, formulaire de contact, liste des documents.

## 6. Qualité

- `npm test` (vitest : schémas, formulaires de Decap accordés aux schémas, blocs, liens, Markdown, horaires, .ics,
  anciennes adresses de WordPress et fichiers du serveur accordés entre eux),
  `npm run test:php` (dépôt, comptes, sessions, configuration de Decap, réservations : règles, pages des membres et de
  l'équipe), `npm run test:contact`,
  `npm run test:editeur` (installateur, publication, entretien et sauvegarde sur une arborescence de test),
  `npm run build` (astro check + fabrication + liens internes, y compris ceux écrits en entier vers lefablab.fr),
  `npm run test:e2e` (Playwright, sur une fabrication refaite à chaque fois : une page de chaque sorte, c'est-à-dire
  chaque page principale et une fiche par liste, Chromium + WebKit, axe, formulaires, PDF dans le même onglet,
  filtres de l'agenda ; il lance aussi PHP pour les pages publiques de `/reserver/`, sur une base neuve et temporaire).
- Captures aux largeurs 320, 768, 1024, 1440.
- Livraison : `./deploy/deploy.sh --zip` → un seul ZIP dans `livraison/`, **jamais avant la validation en local** par
  le vice-président. La commande refait aussi le PDF d'installation (`livraison/installer-le-site-du-fablab.pdf`) et
  nomme les anciens ZIP à supprimer.
