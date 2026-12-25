# Modifier le site lefablab.fr : mode d'emploi de l'éditeur

Pour les membres du bureau du FabLab de Nîmes qui tiennent le site à jour. Rien à installer : tout se fait dans le
navigateur, à l'adresse <https://lefablab.fr/admin/>.

> **Sur quel appareil.** Travailler sur un **ordinateur**. Un iPad tenu **à l'horizontale** convient pour de petites
> retouches : dans l'éditeur de pages, choisir l'aperçu « Tablette », ou modifier dans le panneau de droite. Tenu à la
> verticale, l'en-tête de l'éditeur de pages passe sur deux lignes, **Publier** compris. Pas de téléphone : les
> fiches débordent de l'écran et **Publier** y est en partie caché.
>
> **Coller un texte** venu de Word, LibreOffice, Google Docs ou d'un e-mail : si le résultat est abîmé (mots collés,
> liste devenue des « · »), ou si l'éditeur refuse de publier le texte collé, le coller de nouveau **sans la mise en
> forme** : **Cmd + Option + Maj + V** sur Mac (menu Édition › Coller et adapter au style), **Ctrl + Maj + V** sur PC.
> Remettre ensuite le gras et les listes avec les boutons. Pour un lien : dans une fiche, le bouton de lien ; dans une
> page, sélectionner le mot et y coller l'adresse complète (`https://…`). Dans tous les cas, relire l'aperçu avant de
> publier.

## 1. Se connecter

1. Ouvrir <https://lefablab.fr/admin/>.
2. Taper son **identifiant** (par exemple `marie.dupont`) et son **mot de passe**, puis **Se connecter**.
3. L'accueil de l'éditeur s'ouvre. Il propose :
   - **Pages du site** : la liste des pages ; un clic ouvre la page à modifier, telle qu'on la voit en ligne ;
   - **Fiches et réglages** : l'agenda, les machines et les espaces de l'atelier, les actualités, les projets, les
     documents PDF, les partenaires, l'adhésion, l'association, et les réglages du site : coordonnées, horaires, menu,
     pied de page, bande d'annonce ;
   - **Réservations** : le planning, les membres, les séances, les règlements et l'éditeur des machines à réserver.
     Elles ont leur propre mode d'emploi, le guide des réservations (`guide-reservations.md`) ;
   - l'**état de la dernière publication** (voir le point 6) ;
   - **Comptes**, pour les administrateurs seulement (voir le point 2) ;
   - **Se déconnecter**, à faire en fin de séance sur un ordinateur partagé.

   Chacun ne voit que ce que son rôle ouvre (point 2).

Sans rien faire pendant deux heures, l'éditeur ferme la session : il suffit de se reconnecter. L'éditeur ramène à la
page ouverte, et le travail en cours sur une page n'est pas perdu (voir le point 3).

Après cinq erreurs de mot de passe sur un identifiant, ce compte est bloqué un quart d'heure, sauf dans un navigateur où
il s'est déjà connecté. Après trente erreurs venues d'une même connexion internet (celle du FabLab, par exemple), elle
est bloquée un quart d'heure pour tous. Bloqué malgré tout : un nouveau lien (point 2) permet de choisir un mot de passe
et d'entrer tout de suite.

**Mot de passe oublié** : demander à un administrateur un **nouveau lien** (point 2). L'ancien mot de passe reste
valable tant que le nouveau lien n'a pas servi.

## 2. Inviter un membre (administrateurs)

Il y a quatre rôles :
- **Réservations** : le planning, les membres, les règlements et les machines à réserver ; pas le site ;
- **Éditeur du site** : les pages, les fiches et les réglages ; pas les réservations ;
- **Site et réservations** : les deux ;
- **Administrateur** : les deux, et les comptes de l'équipe.

Ces comptes sont ceux de l'équipe. Les membres qui réservent une machine créent le leur à
<https://lefablab.fr/reserver/>.

1. Dans l'accueil de l'éditeur, cliquer sur **Gérer les comptes**.
2. Sous **Inviter un membre**, remplir **Prénom et nom**, **Identifiant de connexion** (minuscules sans accent,
   chiffres, points et tirets, par exemple `marie.dupont`) et **Rôle**, puis **Créer le compte et le lien**.
3. L'éditeur affiche un **lien d'invitation**, une seule fois (recharger la page ne le remplace pas). Le copier et
   l'envoyer au membre (par e-mail ou par message). Le lien sert une seule fois et reste valable **7 jours**.
4. Le membre ouvre le lien, choisit son mot de passe et arrive dans l'éditeur. Le mot de passe a 12 caractères au
   moins ; une phrase facile à retenir convient très bien. L'éditeur refuse l'identifiant, le nom, ou un seul caractère
   répété.

Sur la même page, pour chaque compte :
- **Nouveau lien** : pour un mot de passe oublié, ou un lien expiré ;
- **Changer** le rôle ;
- **Retirer l'accès** : le compte est supprimé et la personne perd l'accès tout de suite, même si elle est en train
  de travailler.

On ne peut ni retirer ni rétrograder le dernier administrateur : il en faut toujours un qui puisse se connecter (un
administrateur invité qui n'a pas encore choisi son mot de passe ne compte pas). Personne ne connaît le mot de passe
d'un autre membre, pas même les administrateurs.

## 3. Modifier une page

1. Dans **Pages du site**, cliquer sur la page (Accueil, Notre atelier partagé, Agenda des ateliers, Adhérer…).
   L'éditeur modifie les pages qui existent : il n'en crée pas de nouvelle (voir le point 9).
2. La page s'affiche telle qu'elle sera en ligne, faite de **blocs** (bandeau, titre et texte, cartes, étapes,
   questions fréquentes, bande avec photo…).
   - **Changer un texte** : cliquer dessus dans la page, ou le modifier dans le panneau de droite. Collé dans un titre,
     un texte sur plusieurs lignes y tient sur une ligne.
   - **Liens d'un texte** : coller un lien copié ailleurs (il garde son adresse), ou taper une adresse complète
     (`https://…`) ou une adresse e-mail, qui devient un lien. Pour faire d'un mot un lien, le sélectionner puis y
     coller l'adresse complète. Un lien copié de l'ancien site (`https://lefablab.fr/…`) devient un lien vers la page
     du site (`/agenda/…`) : s'il ne mène nulle part, l'éditeur le dit avant de publier. Les renvois internes d'un
     document collé (sommaire de Word) deviennent du simple texte. Une liste collée de Word ou de Google Docs reste
     une liste. Un **bouton** mène à une page (`/agenda/`), à une adresse complète, à un e-mail (`mailto:…`) ou à un
     numéro de téléphone (`tel:+33…`).
   - **Ajouter un bloc** : cliquer (ou toucher) un bloc de la liste : il s'ajoute sous le bloc choisi, ou en fin de
     page. **Déplacer un bloc** : boutons **Monter** et **Descendre**, en haut du panneau de droite. Faire glisser un
     bloc marche aussi. **Dupliquer ou supprimer** : icônes au-dessus du bloc choisi.
   - **Au clavier** (Tab ; dans Safari, Option + Tab) : **Entrée** sur un bloc de la liste l'ajoute de même ;
     **Entrée** sur un bloc du **Plan**, sous la liste, le choisit et ouvre ses réglages dans le panneau de droite, avec
     **Monter** et **Descendre**. **Publier** s'atteint aussi au clavier.
   - **Titre et description de la page** (onglet du navigateur, résultats de recherche, partages) : dans le panneau
     de droite quand aucun bloc n'est choisi (« Page »). Pour l'accueil, seule la description se règle ici.
   - **Photo** : choisir parmi les images du site, ou envoyer une image depuis l'ordinateur.
   - **Aperçu** téléphone, tablette ou ordinateur : icônes au-dessus de la page.
3. Cliquer sur **Publier** (en haut à droite). Avant d'enregistrer, l'éditeur signale ce qui manque (un titre
   obligatoire, un lien mal écrit). Si un autre membre a publié la même page entre-temps, l'éditeur le dit et
   n'écrase rien : recharger la page, qui montre sa version, puis choisir de reprendre ou non ses propres
   modifications.

Tant qu'une modification n'est pas publiée, le navigateur la garde : après un rechargement, une session fermée ou un
ordinateur éteint, elle revient à la réouverture de la page (« Modifications non publiées reprises » ; **Revenir à la
version publiée** pour l'abandonner). Si quelqu'un a publié la même page entre-temps, elle est seulement proposée :
**Les reprendre quand même** remplace alors sa version par la vôtre au moment de publier, **Les effacer** les
abandonne.

Les couleurs, les polices et la mise en page des blocs sont fixes : on choisit parmi des fonds proposés, on ne les
dessine pas. Les blocs « Section du site » (agenda, catalogue des machines, formulaire de contact…) affichent le
contenu des **Fiches et réglages** : on y règle leur place et leur titre, pas leur contenu. Chacune écrit où son contenu
se modifie, par exemple « Fiches et réglages › Agenda ».

**Tableau comparatif** (page du club) : chaque ligne a une case par formule, qui porte le nom de la formule.
Supprimer, déplacer ou dupliquer une formule emporte ses cases ; une formule ajoutée commence avec des cases vides.
**Fenêtre d'annonce** : elle s'ouvre à l'arrivée, une fois par visite, et une seule à la fois si la page en a deux ;
après son dernier jour, elle disparaît d'elle-même. Qui la ferme par réflexe ne la revoit pas : reprendre aussi
l'information dans la page, ou mettre dans la fenêtre un bouton vers une page qui la reprend.

Le menu, le pied de page, la bande d'annonce, les réseaux sociaux et le formulaire de contact se règlent dans **Fiches
et réglages** › **Réglages** › « Le FabLab : coordonnées, horaires, menu et liens » :
- **Liens du menu principal** : nom et lien de chaque entrée, dans l'ordre (glisser pour déplacer). Neuf liens au
  plus et 115 caractères en tout pour leurs noms, sinon le menu ne tient plus sur une ligne : l'éditeur refuse
  d'enregistrer. Les boutons « Adhésion » et « Réserver une machine » sont toujours
  au-dessus.
- **Liens du pied de page** : les autres pages, sous les colonnes. Les liens des pages légales n'y sont pas : ils
  restent en bas de chaque page.
- **Réseaux sociaux** : nom et lien de chaque compte (TikTok, LinkedIn… s'ajoutent ici), dans l'ordre affiché.
- **Sujets du formulaire de contact** : le sujet devient l'objet de l'e-mail reçu. Le **mot-clé** permet à un lien
  d'ouvrir le formulaire sur ce sujet (`/contact/?sujet=devis`) : des boutons des pages s'en servent, ne pas changer
  un mot-clé existant.
- **Présentation de la lettre d'information** : la phrase de la page Contact, au-dessus de « S'abonner ».
- **Bande d'annonce** : la bande en haut de chaque page. **Afficher la bande**, son **Texte** (160 caractères au plus),
  le **Texte du lien** et le **Lien** (facultatifs), et **Afficher jusqu'au** : le lendemain de cette date, la bande
  quitte le site d'elle-même. Une date passée la garde cachée : pour une nouvelle annonce, vider ce champ ou changer la
  date.

Un lien est une page du site, qui commence par `/` (par exemple `/agenda/`), ou une adresse complète en `https://`.
Une page qui n'existe pas fait échouer la publication (bandeau rouge, point 6) : corriger le lien.

**L'atelier partagé** (Fiches et réglages › Réglages) : les espaces de la page « Atelier partagé », dans l'ordre. Pour
chacun : présentation, règles de fonctionnement, formation demandée, référents (seulement avec leur accord) et bouton
« Réserver », qui mène aux machines de cet espace dans les réservations. Chaque fiche **Machine** choisit son
**espace**, et s'affiche dessous. Ces fiches décrivent les machines ; pour en ouvrir une à la réservation, changer son
prix à l'heure ou la mettre en panne : **Ouvrir les réservations** › **Machines**. Un prix changé est à corriger aux
deux endroits.

**Ajouter un espace à l'atelier.** Les réservations et la page du site sont deux choses. Ce qui les relie est
l'**Identifiant** de l'espace, le même des deux côtés.
1. Si des machines doivent s'y réserver, commencer par **Ouvrir les réservations** › **Horaires et règles** › **Ajouter
   un espace**. L'outil tire l'identifiant du nom : en minuscules, sans accent, avec un tiret à la place des espaces.
   « Petit outillage » donnerait `petit-outillage`.
2. Dans **L'atelier partagé**, ajouter un espace avec ce même **Identifiant**, puis son **Titre** et sa présentation.
   Cocher **Bouton « Réserver »** si l'espace existe dans les réservations. **Publier**, puis **Publier maintenant**.
3. Recharger la page : les fiches **Machine** proposent le nouvel espace. Ne plus changer l'identifiant ensuite.

**Accueil, réseau et club** :
- **Diaporama des actualités** : cocher « À la une » sur les actualités à montrer en premier.
- **Réseau de faiseurs** et **entreprises du club** : fiches **Partenaires**, cases **Fiche sur la page « Réseau de
  faiseurs »** et **Entreprise adhérente du club**. Le rang « Membre » montre la fiche sur ces pages seulement, pas
  parmi les partenaires. Demander l'accord de l'entreprise avant de la publier.
- **Laboratoire** : ses projets sont les fiches **Actions et projets** de catégorie « Projet ».

**Ce qu'on ne sait pas reste vide.** La période d'un projet, le rôle d'un partenaire, le lieu de l'adresse, le motif
d'une fermeture, le formulaire de dons, l'unité et le public d'une formule d'adhésion, et la source de la liste du
bureau peuvent rester vides : le site n'écrit alors rien à leur place.

**Le titre d'une fiche** sert à fabriquer son adresse. L'éditeur refuse un titre qui contient le signe « ~ » ou commence
par « _ », et le dit.

## 4. Ajouter un atelier à l'agenda

1. Accueil de l'éditeur › **Ouvrir les fiches et réglages** › **Agenda**, puis le bouton de création en haut de la
   liste.
2. Remplir au moins le **titre**, le **jour**, le **type** et le **statut**. Le **Public** est « Tout public » au
   départ : le changer au besoin. Les heures de début et de fin s'écrivent comme `14:00` ; si l'heure n'est pas encore
   connue, laisser les heures vides. Un stage sur plusieurs jours prend la date du premier jour et nomme les jours dans
   son titre, par exemple « Stage kids 3D (9 et 10 février) » : le site n'a pas de date de fin.
3. **Inscription** › **Comment s'inscrire** :
   - **Avec un compte : places comptées, liste d'attente** (le choix de départ) : remplir le **Nombre de places**. Le
     site compte, affiche « Complet » et tient la liste d'attente tout seul. Les inscrits se voient dans
     **Réservations** › **Séances** (guide des réservations, point 6). Pour une formation, remplir aussi le **Code de
     l'atelier** et l'**Heure de fin** : pendant la séance, les machines de cette formation ne se réservent plus. Sans
     heure de fin, elles restent prises jusqu'à minuit ;
   - **Formulaire du site** : chaque inscription arrive par e-mail à l'**E-mail de contact** des réglages (« Le FabLab :
     coordonnées, horaires, menu et liens »), comme les messages du formulaire de contact, si cette adresse finit par
     @lefablab.fr ; sinon à maker@lefablab.fr. Le site ne compte pas les places ;
   - **Lien vers une billetterie**, **Sur place, sans inscription**, **En nous contactant**.
4. Case **Complet** : le site n'accepte plus d'inscription, même s'il reste des places. Avec un compte, on peut encore
   rejoindre la liste d'attente, mais personne n'en sort tant que la case est cochée. Avec le formulaire du site, la
   **liste d'attente** arrive par e-mail (objet « Liste d'attente : … ») et l'équipe rappelle elle-même les personnes.
5. Cliquer sur **Publier**, puis **Publier maintenant** (en haut de la fiche).

Un rendez-vous dont le lieu, l'horaire ou le tarif n'est pas arrêté porte le statut **À confirmer**. On n'écrit
jamais une date, un prix ou un horaire au hasard. Une séance annulée ou reportée garde sa fiche, avec le statut
**Annulé** ou **Reporté** : sa page le dit, et les liens qui y mènent restent bons. Avec un compte, ce statut prévient
aussi les inscrits par e-mail ; supprimer la fiche ne prévient personne. De même, ne pas changer **Comment s'inscrire**
d'une séance qui a des inscrits : elle sort des réservations sans que personne soit prévenu. Pour l'annuler, choisir le
statut **Annulé**.

**Fermer le FabLab** quelques jours : **Réglages** › « Le FabLab : coordonnées, horaires, menu et liens » ›
**Fermetures exceptionnelles**. Le site l'affiche et plus personne ne réserve ces jours-là. Les réservations déjà prises
et les séances, elles, restent : les annuler à part (guide des réservations, points 5 et 6).

## 5. Mettre un document PDF en ligne

1. **Fiches et réglages** › **Documents PDF** › **Liste des documents publics**.
2. Ajouter un document : un **titre**, puis **Fichier PDF** › envoyer le fichier depuis l'ordinateur.
3. **Publier**, puis **Publier maintenant**.

On peut aussi joindre un PDF à un rendez-vous de l'agenda ou à une actualité (champ « Document PDF »), ou à un
bouton dans une page (« Envoyer un PDF »).

À savoir :
- **10 Mo au plus**, sans script ni fichier joint. Si l'éditeur refuse le fichier, le réenregistrer depuis le
  lecteur de PDF par **Imprimer › Enregistrer au format PDF**.
- Un PDF envoyé est **public** : il est en ligne à `lefablab.fr/documents/<nom>.pdf` dès la publication suivante,
  et s'ouvre dans le navigateur. **Jamais de données personnelles** dans un PDF (liste d'adhérents, adresses,
  téléphones…).
- Une image ou un PDF encore utilisé par une page ou une fiche ne peut pas être supprimé : l'éditeur refuse et dit
  où il sert. Le retirer d'abord de ces pages ou fiches. Pour le **remplacer**, envoyer le nouveau fichier sous le
  même nom et confirmer (« … already exists. Do you want to replace it? » : OK). Le message rouge « Failed to delete
  media … sert encore dans … » qui suit alors est normal. Depuis l'onglet **Médias**, le remplacement est fait
  aussitôt. Depuis une fiche (par exemple la liste des documents), il n'est fait qu'après **Publier**, puis **Publier
  maintenant** : sans publication, l'ancien fichier reste en ligne.
- De même, une fiche (atelier, actualité, projet, machine) vers laquelle mène encore un lien d'une autre fiche ou
  d'une page ne peut pas être supprimée : l'éditeur refuse et dit où sont ces liens (sinon, la publication
  s'arrêterait sur le lien cassé). Retirer ou changer d'abord ces liens.
- Une fiche, une image ou un PDF supprimé, ou remplacé, reste **30 jours** dans la corbeille du serveur : la personne
  qui l'administre peut le remettre en place (§ 7).
- Le bouton **Télécharger un aperçu** de la médiathèque donne une copie réduite d'une image (400 pixels au plus de
  côté), et un fichier vide pour un PDF. Ne jamais renvoyer cette copie sous le même nom : elle remplacerait
  l'original. L'original d'un PDF est à `lefablab.fr/documents/<nom>.pdf` ; celui d'une image est sur le serveur
  (`/srv/lefablab/contenu/medias`) et dans la sauvegarde de chaque nuit.
- Inutile d'écrire le poids du fichier : sur le site, le texte d'un lien vers un PDF reçoit de lui-même son format et
  son poids, par exemple « Lire le portfolio (PDF, 8,7 Mo) ».
- Images : PNG, JPG ou WebP, 8 Mo au plus ; une photo de téléphone est réduite automatiquement à l'envoi. Le format
  HEIC des iPhone et iPad est refusé : sur l'iPhone ou l'iPad, choisir la photo dans la photothèque, qui l'envoie en
  JPG ; sur ordinateur, l'exporter d'abord en JPG.
- **Photos de personnes** : seulement celles qui ont donné leur accord ; pour un mineur, accord écrit des parents.

## 6. Publier, et quand le bandeau devient rouge

Chaque enregistrement (**Publier**) lance la publication : le site est refait en une minute environ.

1. L'accueil de l'éditeur, la ligne d'état des fiches et le cadre en bas à gauche de l'éditeur de pages affichent
   « Publication en cours ».
2. Puis « Site à jour (publié le …) ». **Voir le site** ouvre le résultat.

**Si le bandeau devient rouge**, la publication a été refusée et **le site en ligne n'a pas changé**. Le bandeau
dit ce qu'il faut corriger, par exemple une date incomplète dans l'agenda, ou un lien qui ne mène nulle part.
Corriger la fiche ou la page indiquée, puis cliquer de nouveau sur **Publier**. Tant que le bandeau est rouge, les
modifications suivantes attendent aussi : corriger d'abord.

Deux personnes sur la même fiche en même temps : la dernière qui publie écrase l'autre. Se répartir le travail.

Chaque nuit, peu après minuit, le site est aussi refait sans que personne ne publie, pour que l'agenda suive la
date. Si cette fabrication échoue, le bandeau est rouge le matin : corriger comme ci-dessus. Le détail de chaque
publication est noté sur le serveur, pour la personne qui l'administre (`/srv/lefablab/fabrication/.publication.log`).

## 7. Revenir à une version précédente

Pour une simple erreur de saisie, le plus rapide est de corriger dans l'éditeur et de publier.

Pour revenir en arrière sur beaucoup de choses à la fois : à chaque publication, le serveur garde une copie des
textes du site (les 60 dernières, six mois au plus ; **sans les images ni les PDF** : ceux-là sont dans la sauvegarde
de chaque nuit, gardée 30 jours, que la personne qui administre le serveur peut remettre en place, voir LISEZMOI.txt,
« Sauvegardes »). Ces copies sont dans `/srv/lefablab/contenu-historique`, nommées par date et heure
(`contenu-AAAAMMJJ-HHMMSS.tar.gz`). La remise en place se fait sur le serveur, par la personne qui l'administre,
depuis une session root (`sudo -i`), en remplaçant `AAAAMMJJ-HHMMSS` par la date choisie :

```bash
sudo -u lefablab cat /srv/lefablab/contenu-historique/contenu-AAAAMMJJ-HHMMSS.tar.gz | sudo -u lefablab-web sh -c 'umask 027; tar -xzf - -C /srv/lefablab/contenu'
sudo -u lefablab-web touch /srv/lefablab/contenu/.a-publier
```

Le site est refait dans la minute. Les fiches créées après cette copie restent en place (à supprimer dans
l'éditeur si besoin).

Une fiche, une image ou un PDF supprimé dans l'éditeur, ou une image ou un PDF remplacé par un fichier du même nom,
est gardé 30 jours dans `/srv/lefablab/contenu/.corbeille` (jamais publié), nommé par date et heure puis par son
chemin : `AAAAMMJJ-HHMMSS-xxxx-medias-affiche.png` pour `medias/affiche.png`. Pour le remettre en place (le fichier
du même nom, s'il existe, est remplacé) :

```bash
sudo -u lefablab-web ls /srv/lefablab/contenu/.corbeille
sudo -u lefablab-web cp /srv/lefablab/contenu/.corbeille/AAAAMMJJ-HHMMSS-xxxx-medias-affiche.png /srv/lefablab/contenu/medias/affiche.png
sudo -u lefablab-web touch /srv/lefablab/contenu/.a-publier
```

## 8. Qui a fait quoi

Chaque enregistrement est noté (nom du compte, date, fichier modifié) et gardé six mois sur le serveur. Les comptes de
l'éditeur (identifiant, nom, rôle, empreinte du mot de passe, jamais le mot de passe lui-même) restent sur le serveur de
l'hébergeur du site (voir les mentions légales), et dans ses sauvegardes de la nuit, gardées trente jours ; ils ne sont
jamais publiés.

Les trois pages légales (mentions légales, confidentialité, accessibilité) sont écrites dans le code : seuls les faits
de « Mentions légales » se modifient ici. La page d'erreur (adresse introuvable) est elle aussi écrite dans le code. Un
nouvel outil extérieur (formulaire, lettre d'information, billetterie) ou une nouvelle durée de conservation impose de
faire revoir ces pages, puis de changer leur date de mise à jour (`LEGAL_MAJ` dans `src/components/legal/maj.ts` ; la
date d'établissement de la déclaration d'accessibilité, `DECLARATION_ETABLIE`, ne change que si la déclaration est
refaite). Changer un fait des « Mentions légales » (hébergeur, directeur de la publication, siège) ne change pas leur
date de mise à jour : demander aussi la modification de `src/components/legal/maj.ts`.

## 9. Avant de demander une nouvelle version du site

Dès que l'éditeur est en service, **le contenu en ligne fait foi** : une nouvelle version du site ne remplace rien de ce
qui a été saisi en ligne. Elle apporte du code et, s'il y en a, le nouveau contenu des pages et des champs que personne
n'a modifiés ; ce qui a été gardé est nommé à la fin de l'installation. Pour faire évoluer le site (nouvelle page,
nouveau bloc), joindre à la demande une copie du contenu à jour, images et PDF compris, pour que le travail parte du
contenu réel. La demander à la personne qui administre le serveur (LISEZMOI.txt, « Sauvegardes ») : cette copie laisse
sur le serveur le journal des modifications, qui nomme les membres, et la corbeille.
