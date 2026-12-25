# Les technologies du site lefablab.fr

Le site public est fait de pages statiques, fabriquées à l'avance par Astro et servies par nginx derrière Caddy. L'éditeur du bureau et l'outil de réservation sont en PHP, sans framework, avec une base SQLite pour les réservations. Quand le bureau enregistre une modification, le serveur refait le site lui-même, puis remplace la version en ligne si tout s'est bien passé.

## En bref

| Partie | Techno | Version | À quoi ça sert |
| --- | --- | --- | --- |
| Site public | Astro | 7.4.7 | fabrique les pages HTML |
| Blocs des pages | React | 19.3.1 | dessine les blocs, à la fabrication et dans l'éditeur |
| Éditeur de pages | Puck | 0.24.2 | modifier une page en la voyant |
| Fiches et réglages | Decap CMS | 3.18.0 | formulaires : agenda, machines, réglages… |
| Partie dynamique | PHP-FPM | 8.2 ou plus | éditeur, réservations, formulaire de contact |
| Base des réservations | SQLite | celle de PHP | un seul fichier, pas de serveur à part |
| Fabrication du site | Node.js | 24.22.1 min. | refait le site à chaque publication |
| Serveur web | nginx, Caddy | non imposée | nginx sert le site, Caddy fait le HTTPS devant |
| Envoi des e-mails | msmtp | non imposée | passe par la messagerie Google de l'association |

Les versions des paquets JavaScript sont figées par `package-lock.json`. **Licences** qu'ils déclarent : MIT pour Astro, React, Puck, Decap CMS, Vite, Zod, sanitize-html et Vitest ; Apache 2.0 pour Playwright, TypeScript et sharp (images, avec libvips en LGPL 3.0 ou plus) ; MPL 2.0 pour axe (tests seulement) ; OFL 1.1 pour les polices Jost et Atkinson Hyperlegible.

## Le site public

- **Contenu** : des fichiers JSON et Markdown, des images et des PDF, sans base de données.
- **Contrôles** : la fabrication s'arrête si une fiche est mal remplie (schémas Zod) ou si un lien interne est cassé. Le site en ligne ne change alors pas.
- **JavaScript** : quelques petits scripts (menu, filtres, formulaires). Le public ne charge pas React.
- **Formulaires de contact et d'inscription** : `contact.php` envoie un e-mail, sans garder le message.

## L'éditeur du bureau

Il est à l'adresse `/admin/` et réunit Puck (les pages) et Decap CMS (les fiches et les réglages). Les deux sont livrés déjà construits dans le ZIP. Un programme PHP reçoit les enregistrements : il n'accepte que les fichiers prévus, refuse le code HTML hors d'une courte liste de balises et contrôle le type réel des images et des PDF.

Les comptes sont propres au site, dans un fichier `comptes.json` placé hors du dossier public. Il y a quatre rôles : administrateur, site et réservations, site seul, réservations seules.

## Les réservations

- `/reserver/` pour les membres, `/admin/reservations/` pour l'équipe : PHP, sans JavaScript.
- Chaque place est vérifiée et prise dans une même transaction : pas de double réservation.
- Les séances viennent de l'agenda du site, par le fichier `reservations.json`.
- Les adhésions sont importées à la main (CSV de HelloAsso). Aucun paiement dans l'outil.

## Le serveur

**À prévoir** : Debian ou Ubuntu, avec sudo, cron, rsync et unzip ; les extensions PHP gd, exif, fileinfo, mbstring, pdo_sqlite et posix. Connexions sortantes : `registry.npmjs.org` en HTTPS, quand les paquets changent, et `smtp.gmail.com`, port 587, pour les e-mails.

**En permanence** : nginx et PHP-FPM. Le PHP du FabLab a son propre groupe de processus : cinq au plus, démarrés à la demande. Caddy, sur la machine frontale, reçoit les visiteurs en HTTPS et les relaie à nginx par le réseau local, en HTTP simple, port 8080 (à ne pas ouvrir sur Internet). Node.js ne tourne que pendant une fabrication.

**À heure fixe** (tâches cron, posées par `installer.sh`, à l'heure du serveur) :

| Quand | Quoi | Compte |
| --- | --- | --- |
| chaque minute | publie le site, seulement si une modification attend | `lefablab` |
| chaque nuit à 0 h 07 | refait le site, pour que l'agenda suive la date | `lefablab` |
| toutes les 2 minutes | réservations : séances, e-mails en attente, données à effacer | `lefablab-web` |
| chaque nuit à 3 h 40 | sauvegarde | `root` |

**Les données**, dans `/srv/lefablab/` :

| Dossier | Contenu | Propriétaire |
| --- | --- | --- |
| `contenu` | textes, réglages, images et PDF modifiés en ligne | `lefablab-web` |
| `editeur-donnees` | comptes, sessions, base `reservations.sqlite` | `lefablab-web` |
| `site` | le site publié, refait à chaque publication | `lefablab` |

Les autres dossiers : `LISEZMOI.txt` du ZIP, annexe D. Le mot de passe d'envoi des e-mails est à part, dans `/etc/lefablab/msmtprc`, lisible du seul compte `lefablab-web`, et n'est pas sauvegardé.

**Sauvegardes** : le contenu, les comptes et les réservations, gardés 30 jours dans `sauvegardes`, lisible de `root` seul. Elles ne sont pas chiffrées et restent sur le même serveur tant que la copie vers une autre machine n'est pas réglée (`LISEZMOI.txt`, annexe A).

**Mises à jour** : un nouveau ZIP, puis `installer.sh`, qui garde les comptes, les réservations et ce que le bureau a modifié en ligne. PHP, nginx, Caddy, Node.js et msmtp s'installent et se mettent à jour à part.

## Sécurité et données personnelles

- **Mots de passe** : 12 caractères au moins, gardés sous forme d'empreinte (`password_hash` de PHP). Chacun choisit le sien par un lien à usage unique, valable 7 jours. L'installateur n'en crée aucun.
- **Sessions** : cookies `HttpOnly` et `Secure`, séparés pour l'équipe et pour les membres. Elles se ferment après 2 heures sans activité pour l'équipe, 12 heures pour les membres.
- **Formulaires de l'éditeur et des réservations** : jeton de session et contrôle de la provenance.
- **Abus** : essais de connexion limités ; 10 requêtes par seconde et par adresse IP sur les pages PHP.
- **HTTPS** : imposé par Caddy, pendant un an, à lefablab.fr et à **tous ses sous-domaines**. Si l'un d'eux ne répond qu'en HTTP, voir `LISEZMOI.txt`, étape 6, avant la bascule.
- **Politique de contenu (CSP)** : le site n'exécute que ses propres fichiers de script ; les pages de réservation n'en acceptent aucun.
- **Séparation** : un compte système fabrique le site, un autre fait tourner PHP. Cette séparation n'est complète que si aucun autre PHP du serveur ne tourne sous `www-data` (`LISEZMOI.txt`, annexe C).
- **Durées** : journaux nginx et PHP, 6 mois ; compte de membre inactif, 3 ans (à valider par le bureau).

**Ce qui n'est pas utilisé** : traceurs, statistiques, publicité, polices, images ou vidéos chargées d'un autre site par les pages publiques ; WordPress, Moodle, Docker, MySQL ; double authentification.

## Comment c'est testé

| Outil | Version | Ce qu'il vérifie |
| --- | --- | --- |
| Vitest | 5.1.0 | contenu, dates, liens, cohérence des fichiers du serveur |
| PHPUnit | 11 ou plus | éditeur, comptes, règles et pages des réservations |
| Playwright et axe | 1.64.1 et 4.14.0 | une page de chaque sorte, dans Chromium et WebKit, et son accessibilité |

Des scripts shell essaient aussi le formulaire de contact, l'installation, la publication et la sauvegarde. Tout tourne sur un ordinateur de développement, où comptes système et droits sont simulés. **L'installation sur un vrai serveur, avec nginx et Caddy en service, et l'envoi réel d'e-mails restent à essayer** (`LISEZMOI.txt`, étapes 2 à 6).
