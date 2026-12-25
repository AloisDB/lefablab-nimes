# Réservations : comment ça marche

Pour la personne qui entretient le code. Le mode d'emploi de l'équipe est dans `docs/guide-reservations.md`, la mise en
place sur le serveur dans `deploy/LISEZMOI.txt`.

PHP sans dépendance, une base SQLite, aucun JavaScript dans les pages de réservation. **La base en ligne fait foi** :
machines, tarifs, horaires et règles se changent dans `/admin/reservations/`. `depart.php` ne sert qu'une fois, à la
création de la base ; le modifier ne change rien sur un serveur déjà en service.

## Les fichiers

| Où | Quoi |
| --- | --- |
| `editeur/lib/resa/planning.php` | machines, heures libres, **toutes les règles d'une réservation**, créneaux surveillés |
| `editeur/lib/resa/seances.php` | séances : lecture de l'agenda, inscriptions, liste d'attente, présences |
| `editeur/lib/resa/membres.php` | comptes, connexion, import HelloAsso, formations validées, effacement |
| `editeur/lib/resa/reglements.php` | prix, règlements, forfaits d'heures |
| `editeur/lib/resa/catalogue.php` | ce que l'équipe modifie : machines, espaces, formations, tarifs, horaires, fermetures, règles |
| `editeur/lib/resa/courriers.php` | file des e-mails |
| `editeur/lib/resa/base.php`, `schema.sql`, `depart.php` | base, tables, données de départ |
| `editeur/lib/resa/outils.php` | la classe `resa`, qui réunit le tout, efface un membre et fait le ménage ; dates, durées et prix en français |
| `editeur/lib/resa/composants.php` | morceaux de page communs aux membres et à l'équipe : cadre, champs, boutons, messages, et la politique de contenu (`POLITIQUE`) |
| `editeur/membres/` | pages des membres, `/reserver/` (entrée et session : `lib/resa/porte.php` ; cadre : `vue_membre.php`) |
| `editeur/public/reservations/` | pages de l'équipe, `/admin/reservations/` (entrée, cadre, refus et avertissements : `lib/resa/vue_equipe.php`) |
| `editeur/bin/reservations.php` | `entretien` (toutes les 2 minutes) et `copier <fichier>` (sauvegarde) |

## Les règles d'une réservation

Tout passe par `planning::refus()`, relu dans la transaction qui écrit : deux personnes ne peuvent pas prendre la
dernière place ensemble. Un pas de 30 minutes (`planning::PAS`), aux heures de Nîmes.

- **Machine** : son état est « ouverte ». Au départ, une machine dont la formation n'est pas décidée est fermée
  (`depart.php` : imprimante résine, Snapmaker, poste d'électronique). Une machine ajoutée est fermée ; une machine
  remise après un retrait (`remettreMachine`) aussi, avec ses formations d'avant. Ouvrir une machine sans formation
  demande une confirmation, sur sa fiche (« Accès libre ») comme dans la liste (« Ouvrir sans formation »).
- **Membre** (`refusMembre`) : compte non suspendu, toutes les formations de la machine validées, adhésion à jour **le
  jour de la réservation**.
- **Capacité** (`plein`, `pointe`) : jamais plus de personnes que `machines.places` sur la machine, ni que
  `espaces.personnes` dans l'espace, toutes machines ensemble. On compte des personnes : un membre sur deux machines du
  même espace compte une fois. Il peut prendre deux machines à la fois, mais pas deux fois la même. Les inscrits d'une
  séance qui se tient dans l'espace (elle enseigne une formation d'une de ses machines, heure publiée) comptent parmi
  ces personnes pendant la séance, sans nettoyage après (`occupations`) ; `depassements` ne compte que les réservations.
  La ligne « Personnes » du planning vient du même calcul (`personnes`).
- **Nettoyage** (`espaces.nettoyage`) : gardé libre après chaque réservation pour les autres, doit tenir avant la
  fermeture, n'est pas facturé.
- **Horaires** (`plages`) : ceux de l'espace s'il en a, sinon les généraux, moins les fermetures et les jours fériés
  (`resa_ferie`, réglage `feries`). Deux plages qui se touchent n'en font qu'une.
- **Séances** (`refusSeance`) : une séance de l'agenda qui enseigne une formation de la machine (début du code) la garde
  pendant toute sa durée, pour l'équipe aussi. Sans heure de fin, jusqu'à minuit ; sans heure de début, elle ne garde
  rien.
- **Règles** (`catalogue::REGLES`) : `horizon` (jours), `preavis` (heures), `preavis_club` (membres rattachés à une
  structure), `max_a_venir` (0 : pas de maximum).

**L'équipe** passe outre les horaires, les fermetures et les règles, jusqu'à 7 jours d'affilée ; jamais l'état de la
machine, la formation, l'adhésion, la capacité ni une séance.

**Ce qui est déjà pris reste pris** : baisser une limite, changer un horaire, ajouter une séance ou recevoir une
fermeture du site n'annule rien. L'inscription à une séance n'est pas refusée non plus quand l'espace est déjà réservé.
L'équipe voit les limites dépassées (`depassements`) et, dans « À voir » du planning, les réservations sur lesquelles
tombe une fermeture du site ou une séance (`prisesParSeance`), ou que les inscrits d'une séance mettent en trop dans
leur espace, nettoyage compris (`prisesEnTrop`), puis décide. Seuls annulent, avec un e-mail : le retrait d'une machine,
et une fermeture dont la case est cochée ; jamais une réservation déjà commencée (`concernees`). De même quand une
formation est retirée, une adhésion raccourcie ou un compte suspendu : l'équipe lit quelles réservations ne remplissent
plus les conditions (`hors_conditions`), aucune n'est annulée.

**« Prévenez-moi »** (`prevenir`, table `alertes`) : une demi-heure attendue part dans un e-mail dès qu'elle passe
`refus()`, un seul par membre, machine et jour (`prevenirLibres`). La vérification suit une annulation, un changement
d'espace ou de machine par l'équipe, et chaque passage de l'entretien (`alerterEspace`).

**Prix** (`reglements::montant`) : à l'heure, demi-heures comprises. Une réservation garde le prix du moment où elle est
prise (colonnes `tarif_id`, `heure`, `commun`) ; si la machine n'en avait pas, celui d'aujourd'hui compte. Avec un tarif
`commun`, deux machines prises en même temps se paient une fois ; si celle qui porte le prix est annulée ou manquée,
l'autre revient « À régler » (`sansElle`). Un forfait ne couvre que les passages compris entre ses dates et ne descend
pas sous zéro : ce qui dépasse revient « À régler ». Rien ne s'encaisse ici. Les minimums écrits dans la note d'un tarif
ne sont pas calculés.

**Règlement noté puis réservation annulée** : elle reste dans la liste et dans le total « Réglé », « Annulée, à
rembourser », jusqu'à « Noter remboursé ».

**Deux personnes sur la même fiche** (membre, machine, réglage) : le formulaire renvoie l'empreinte de la fiche lue
(`resa_empreinte`) ; si elle a changé, rien n'est écrasé et la saisie est rendue.

**Ce que le catalogue refuse** : un nom déjà pris à l'ajout (`refuserDouble`), une fermeture déjà notée (`fermer`), et
deux formations dont les codes commencent pareil, qu'une même séance validerait toutes les deux.

## Les séances viennent de l'agenda

Une séance s'écrit une seule fois, dans l'agenda du site, avec l'inscription « Avec un compte » (`mode: reservation`).

1. La fabrication du site écrit `/reservations.json` (`src/pages/reservations.json.ts`, `src/lib/reservations.ts`) : ces
   séances, jusqu'à 60 jours après leur date, et les fermetures exceptionnelles des réglages.
2. `seances::synchroniser()` le copie dans la base dès qu'il a changé, à l'ouverture d'une page ou par l'entretien.
3. `/reserver/places.php` rend au site les places restantes (des nombres, jamais un nom) ;
   `src/blocs/scripts-espaces.ts` affiche « Complet » ou « Encore 3 places ». Sans réponse, la page garde l'état de sa
   fiche.

Séance annulée, reportée ou déplacée : les inscrits et la liste d'attente reçoivent un e-mail, chacun pour sa place
(`annoncer`). Séance disparue du fichier : elle se ferme, et personne n'est prévenu ; sa page le dit. Une place rendue
va aussitôt à la première personne de la liste qui remplit encore les conditions (`promouvoir`) ; l'entretien repasse
pour celles qui les remplissent de nouveau (`rattraper`). Après une séance, la machine s'ouvre à un membre quand
l'équipe **valide** sa formation (`emarger`), reconnue par le début du code : `#LAS2025` pour `LAS`. Une formation sans
code n'a pas de séance : elle se valide sur la fiche du membre. Les présences se notent à partir du jour de la séance,
jamais pour une séance annulée ou reportée. Une fermeture, du site ou de l'équipe, n'annule aucune séance et laisse
ouvertes ses inscriptions.

`espaces.json` (site) et la table `espaces` (base) partagent leurs identifiants : le bouton « Réserver » d'un espace
mène à `/reserver/#<id>` (`src/data/espaces.test.ts` le vérifie pour les données de départ). Un espace ajouté d'un côté
n'est pas créé de l'autre : dans la base, l'identifiant vient du nom (`catalogue::ecrire`) ; dans l'éditeur, il se
saisit (pas à pas : `docs/guide-editeur.md`, point 3).

## E-mails

Écrits dans la file avec le changement lui-même. Une fois rendue, la page envoie ceux qu'elle vient d'écrire, trois au
plus ; l'entretien envoie le reste, un seul processus à la fois. Un e-mail refusé est réessayé après 10 minutes, puis de
plus en plus tard, jusqu'à une fois par heure, et effacé au bout de 7 jours. L'équipe le lit « en échec » cinq minutes
après son écriture. Sur un ordinateur personnel (`localhost`),
aucun ne part : on les lit dans « E-mails en attente ».

## Données personnelles

- La base est dans `DATA_DIR`, hors du site, lisible du seul compte web. Elle n'est jamais dans `contenu/` ni dans le
  ZIP.
- Gardé : prénom, nom, e-mail, téléphone facultatif, adhésion, formations, réservations, inscriptions, règlements. Le
  mot de passe et les liens n'y sont qu'en empreinte.
- Le public ne voit jamais un nom. Session des membres à part de celle de l'équipe (`lefablab_membre`, 12 h). Sans
  compte, une session (1 h) ne s'ouvre que sur les pages à formulaire : connexion, inscription, mot de passe.
  L'entretien efface les sessions finies, des membres (`porte::nettoyer`) et de l'éditeur (`session::nettoyer`).
- Mot de passe : 12 caractères au moins, ni l'adresse e-mail ni le nom, ni un seul caractère répété
  (`comptes::motDePasseValide`, la même règle que pour l'équipe).
- Adresse e-mail changée par l'équipe (`membres::enregistrer`) : les liens envoyés, le mot de passe et les sessions
  ouvertes ne servent plus, et un lien part à la nouvelle adresse.
- Une connexion réussie pose le cookie `lefablab_appareil` (un an, limité à `/reserver/`) : les échecs d'un inconnu ne
  bloquent pas l'appareil du titulaire.
- Effacer un membre passe par `resa::supprimerMembre()` : ses réservations et inscriptions à venir sont rendues, **ce
  qui a été payé reste compté sans son nom** (« Compte effacé », `membre_id` nul), et les heures prises sur un forfait
  partagé restent prises. Un membre donne son mot de passe pour supprimer son compte, et ne le peut pas tant qu'une
  réservation commencée ou passée est à régler.
- L'import HelloAsso note chaque adhésion pour un an ; il laisse de côté une ligne datée dans le futur. Une date changée
  à la main reste jusqu'au prochain import. Une adhésion sans compte attend (`rattacher`).
- `resa::purger()` : un compte sans activité depuis 3 ans (`membres::OUBLI`) est effacé de la même façon ; un compte
  jamais ouvert, au bout de 30 jours.
- Changer une durée ou une donnée impose de revoir `src/pages/confidentialite.astro`.

## Limites contre les abus

Comptées dans la table `essais`, par empreinte, jamais par adresse en clair. Une adresse IPv6 compte par réseau (/64).

- **Connexion**, sur 15 minutes : 5 échecs pour un compte depuis une même adresse IP, 30 par adresse IP, 30 par compte
  (ou par appareil où son titulaire s'est déjà connecté).
- **Création de compte et mot de passe oublié**, par heure : 3 par adresse e-mail (ou appareil connu), 10 par adresse
  IP, 60 en tout. Au-delà, elles sont refusées à tous, et « À voir » le dit à l'équipe (`demandesBloquees`).
- **Membre connecté** : 30 réservations, inscriptions, alertes et changements de ses coordonnées par heure.
- nginx : 10 requêtes par seconde et par adresse IP sur les pages PHP, avec une réserve de 40
  (`deploy/nginx-lefablab.conf`).

## Quand ça ne marche pas

- **Base injoignable** : membres et équipe lisent « Les réservations sont inaccessibles pour le moment » (503,
  `porte::panne`, `equipe_panne`). La cause est dans le journal de PHP, sur le serveur `/var/log/lefablab/php.log`.
- **Formulaire resté ouvert trop longtemps** : `porte::envoi()` rend la page avec la saisie et un nouveau jeton. Côté
  équipe, `session::envoi()` fait de même pour la connexion et l'invitation, sans jamais réafficher un mot de passe ;
  ailleurs, la connexion ramène à la fiche ou au jour, sans la saisie (`session::exiger`).

## Essayer et vérifier

```bash
npm run build && npm run editeur   # http://localhost:8081/reserver/ et http://localhost:8081/admin/reservations/
npm run test:php                   # règles, séances, membres, prix, e-mails, pages des membres et de l'équipe
npm test                           # fichier des séances, identifiants des espaces
npm run test:editeur               # installation, entretien, sauvegarde et remise en place
npm run test:e2e                   # avec les pages publiques de /reserver/, sur une base neuve et temporaire
```

Les tests sont dans `editeur/tests/` ; ceux des pages passent par un vrai serveur PHP, avec leurs formulaires et les
droits de chaque rôle (`ReserverPagesTest.php`, `EquipePagesTest.php`, `EquipeServeurTest.php`). Playwright
(`e2e/reservations.spec.ts`) regarde les pages publiques, pas celles qui demandent un compte : les regarder après toute
retouche.

`schema.sql` ne s'applique qu'à une base neuve : une fois une base en service, une nouvelle colonne demande une étape de
plus dans `base::migrer()` et un numéro de plus à `VERSION`. La base se met à niveau toute seule à la première page
ouverte, sans rien perdre (version 2 : le prix gardé par chaque réservation, et ce qui reste d'un compte effacé).

## Démonstration en ligne

`demo/` fabrique une copie du site et de l'outil qui s'ouvre sur un hébergement sans PHP (aperçu Netlify). Le code est
celui de `editeur/`, sans modification : un « service worker » (`demo/service.js`) le fait tourner dans le navigateur du
visiteur, avec PHP compilé pour le navigateur (paquets `@php-wasm`, installés à part dans `demo/`, jamais dans le ZIP).

- Les données sont inventées (`demo/depart.php`) et gardées dans le navigateur de chacun : une réservation faite sur un
  téléphone ne se voit pas sur un autre. Rien n'est envoyé, aucun e-mail ne part. **Ce n'est pas l'outil en service.**
- `/demo/` ouvre le côté équipe ou le côté membre sans mot de passe (`demo/entrer.php`). Ces entrées n'existent que là.
- L'éditeur du site et l'envoi du formulaire de contact n'y sont pas : ils ont besoin du serveur.
- Les liens vers HelloAsso et la newsletter y sont coupés : un essai ne doit mener à aucun vrai paiement.
- Les séances viennent de l'agenda du site au moment de l'assemblage : refaire la copie quand elles sont passées.
- Le PHP de l'outil, sans ses commentaires, est lisible par qui ouvre la démonstration.

```bash
npm run build                                # le site, dans dist/
npm ci --prefix demo --ignore-scripts        # une fois
npm run construire --prefix demo             # assemble demo/.sortie/, à envoyer tel quel
npm run essai --prefix demo                  # Chromium et WebKit, ordinateur et téléphone
npm run essai --prefix demo -- https://…     # le même essai sur la copie en ligne
```
