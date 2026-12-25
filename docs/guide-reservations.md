# Réservations du FabLab : mode d'emploi de l'équipe

Pour les personnes qui accueillent les membres et tiennent l'atelier. Tout se fait dans le navigateur. Les membres
réservent à <https://lefablab.fr/reserver/> ; l'équipe travaille à <https://lefablab.fr/admin/reservations/>.

Ce que l'outil vérifie tout seul, à chaque réservation : l'adhésion est à jour ce jour-là, les formations de la machine
sont validées, l'heure est ouverte, aucune séance n'occupe la machine, elle est libre et l'espace n'est pas plein.
Personne ne peut dépasser le nombre de places, l'équipe non plus.

En bas de chaque page de l'équipe : **Tout l'éditeur** (l'accueil), **Ce que voient les membres** et **Voir le site**.

## 1. Se connecter

1. Ouvrir <https://lefablab.fr/admin/>, taper son **identifiant** et son **mot de passe**, puis **Se connecter**.
2. Cliquer sur **Ouvrir les réservations**.

Le menu a six pages : **Planning**, **Séances**, **Membres**, **Règlements**, **Machines**, **Horaires et règles**.
Sur un ordinateur partagé, finir par **Se déconnecter**.

Sans rien faire pendant deux heures, la session se ferme. La connexion ramène ensuite à la fiche ou au jour ouvert. Si
un formulaire venait d'être envoyé, la page le dit : « ce que vous veniez d'envoyer n'a pas été enregistré ».
Recommencer la saisie.

Mot de passe oublié : un administrateur crée un nouveau lien (page **Comptes**). Un mot de passe a 12 caractères au
moins. L'outil refuse l'identifiant, le nom, ou un seul caractère répété. Les mots de passe déjà choisis restent
valables.

### Les rôles de l'équipe

Un administrateur invite chaque personne : accueil de l'éditeur › **Gérer les comptes** › **Inviter un membre**, puis
**Créer le compte et le lien**. Le lien sert une fois, pendant 7 jours.

| Rôle | Réservations | Site (pages, agenda) | Comptes de l'équipe |
| --- | --- | --- | --- |
| **Réservations** | oui | non | non |
| **Éditeur du site** | non | oui | non |
| **Site et réservations** | oui | oui | non |
| **Administrateur** | oui | oui | oui |

Le rôle **Réservations** voit tout ce qui concerne les membres : coordonnées, formations, sommes à régler. Le donner
seulement à qui en a besoin.

## 2. Le premier jour

À faire une fois, dans cet ordre, avant d'annoncer l'ouverture aux membres.

1. **Horaires et règles** : vérifier les **Horaires**, les **Tarifs** et les **Règles**. L'outil démarre avec les
   horaires et les prix publiés sur le site : du mardi au vendredi, de 10 h à 13 h et de 14 h à 18 h.
   - Dans **Règles**, **Réservations à venir par membre, au plus** est à 0 : pas de maximum. Une seule personne pourrait
     prendre tous les créneaux. Écrire le nombre choisi par le bureau.
   - Dans **Formations**, « Flocage » et « Outillage électroportatif » n'ont pas de code. Leur en donner un, le même que
     dans l'agenda, pour que leurs séances soient reconnues (point 4).
2. **Machines** : relire chaque ligne.
   - Trois machines sont fermées, **Pas à la réservation**, tant que le bureau n'a pas choisi leur formation :
     l'imprimante 3D résine, la Snapmaker 3-en-1 et le poste d'électronique et de soudure. Une fois le choix fait :
     **Modifier**, cocher la formation, **Enregistrer**, puis cliquer sur **Ouverte**.
   - Une machine ouverte **sans formation** se réserve par tout adhérent à jour, même sans savoir s'en servir. L'outil
     demande de le confirmer (point 3).
   - Une machine sans prix affiche « Tarif à l'atelier ».
3. **Personnes déjà inscrites aux séances à venir, avant tout import** (par e-mail, par téléphone, par le formulaire du
   site) : l'outil ne les connaît pas, et donnerait leurs places à d'autres. Commencer par les séances ouvertes à tous.
   Pour chaque personne :
   - **Membres** › **Ajouter un membre** › **Créer le compte** ;
   - pour une séance réservée aux membres, écrire sur sa fiche le **Dernier jour de l'adhésion** (un an après la date de
     l'adhésion, moins un jour, comme à l'import), puis **Enregistrer la fiche** ;
   - **Séances**, ouvrir la séance, choisir la personne, **Inscrire**. Elle reçoit un e-mail de confirmation.

   Tant que les adhésions ne sont pas importées (étape 4), aucun autre membre ne peut prendre une place, ni la liste
   d'attente, d'une séance réservée aux membres.
4. **Membres** › **Importer les adhésions de HelloAsso** (point 7).
5. **Membres** › **Ajouter un membre** › **Créer le compte**, pour chaque personne déjà formée : elle reçoit un lien par
   e-mail. Sur sa fiche, vérifier son adhésion, cocher ses **Formations validées**, puis **Enregistrer les formations**.
   Sans cela, elle ne pourra rien réserver. Pour un étudiant de l'Université de Nîmes, cocher aussi **Machines
   gratuites**, puis **Enregistrer la fiche**.
6. Faire un essai : ouvrir **Ce que voient les membres** (en bas de page), créer un compte, réserver, annuler.

Les autres membres créent leur compte eux-mêmes. Leur adhésion est retrouvée si l'e-mail **et** le nom sont ceux de
HelloAsso.

## 3. Les machines

Page **Machines**. Les membres voient chaque changement tout de suite.

**Ajouter** : **Ajouter une machine** (en haut, ou dans un espace). Un nom et un espace suffisent. Le formulaire a
quatre parties :

1. **La machine** : nom, espace, **Personnes à la fois sur cette machine** (1, ou davantage pour un établi partagé) ;
2. **Qui peut la réserver** : cocher les **Formations demandées**. Il faut les avoir toutes ;
3. **Son prix** : choisir un tarif, ou **Sans prix** ;
4. **Ce que voient les membres** : **État**, **Mot pour les membres**, **Sa page sur le site**, place dans la liste.

Finir par **Ajouter la machine**. Une nouvelle machine est **Pas à la réservation** : pour l'ouvrir tout de suite,
choisir **Ouverte à la réservation** dans **État**. Il manque l'espace, la formation ou le tarif ? **Créer un espace**,
**Créer une formation** ou **Créer un tarif** gardent ce qui est déjà saisi.

**Une machine qui sert sans formation** : l'outil demande de le confirmer, pour que ce ne soit jamais un oubli. Sur la
fiche, cocher **Accès libre**. Dans la liste, cliquer sur **Ouverte**, puis sur **Ouvrir sans formation**.

**Une machine identique** : **Dupliquer**. Tout est repris, seul le numéro du nom change. Finir par **Ajouter la
machine**. La copie d'une machine en panne est ouverte à la réservation.

**Modifier** : **Modifier**, puis **Enregistrer**. Si l'outil prévient que « des réservations déjà prises dépassent la
limite », elles tiennent toujours : en annuler depuis le planning, au besoin.

**En panne** : cliquer sur **En panne**, puis sur **Ouverte** une fois réparée. Personne ne peut plus la réserver, mais
**les réservations déjà prises restent** : le membre y lit « En panne : l'équipe vous recontacte ». Pour les annuler,
cliquer sur **Annuler et prévenir**, à côté : une fermeture s'ouvre, à remplir (point 5).

**Une machine fermée** : la liste montre les fermetures en cours ou à venir, sur la machine, sur l'espace ou en haut de
page. Une machine remise à **Ouverte** pendant une fermeture reste fermée jusqu'à sa fin, et l'outil le dit. Pour ouvrir
plus tôt, supprimer la fermeture (**Voir les fermetures**) ; celle qui vient du site se change dans les réglages du site
(point 5).

**Supprimer** : **Retirer** dans la liste, puis **Retirer cette machine** › **Retirer**. Les réservations à venir sont annulées
et les membres prévenus par e-mail ; une réservation en cours va jusqu'à sa fin. Une machine jamais réservée est effacée
pour de bon. Les autres passent dans **Machines retirées** : **Remettre** en fait revenir une, encore fermée, avec les
formations qu'elle demandait. Les vérifier, puis cliquer sur **Ouverte**.

La machine et sa page sur le site sont deux choses : la photo et la description s'écrivent dans l'éditeur du site
(**Fiches et réglages**).

## 4. Espaces, formations, tarifs

Page **Horaires et règles**. Chaque ligne s'ouvre avec **Modifier**, s'enregistre avec **Enregistrer** et se retire avec
**Supprimer**.

- **Espaces** : **Personnes en même temps, au plus** compte toutes les machines de l'espace ensemble (5 pour l'atelier
  bois), avec les inscrits des séances (point 6). Vide : pas de limite. **Minutes de nettoyage après chaque
  réservation** : gardées libres dans le planning, non facturées. Un espace ne se supprime que vide de machines,
  machines retirées comprises : changer d'abord leur espace sur leur fiche.
- **Un nouvel espace** se crée deux fois : ici pour les réservations, et dans l'éditeur du site pour la page « Notre
  atelier partagé » (**Fiches et réglages**). Commencer ici. Le mode d'emploi de l'éditeur explique comment relier les
  deux.
- **Formations** : **Code de ses séances dans l'agenda** est le début du code, sans l'année : `LAS` pour les séances
  `#LAS2025`. Ce code sert à trois choses : la séance valide la formation, elle bloque les machines qui la demandent
  (point 6), et les membres à former la voient. Sans code, l'équipe valide la formation sur la fiche du membre. Une
  formation qu'une machine demande encore ne se supprime pas.
- **Deux formations ne peuvent pas avoir des codes qui commencent pareil** (`LAS` et `LASER`) : une même séance
  validerait les deux. Quand une séance apprend à se servir de plusieurs machines, garder une seule formation et la
  cocher sur la fiche de chaque machine.
- **Tarifs** : le prix de l'heure. **Un nouveau prix ne vaut que pour les prochaines réservations** : celles déjà prises
  gardent le leur. **Tarif commun à tout un atelier** : deux machines prises en même temps ne se paient qu'une fois. La
  **Précision** (« 50 % du temps réservé facturé au minimum ») s'affiche, mais n'est pas calculée. Un tarif encore
  utilisé ne se supprime pas.

**« Ce nom existe déjà »** : l'outil refuse d'ajouter deux fois le même espace, la même formation, le même tarif, ou la
même machine dans un espace. Modifier la fiche qui existe, ou changer le nom.

**« Ce réglage a changé entre-temps »** : une autre personne l'a enregistré pendant la saisie. Rien n'est perdu :
comparer sa saisie avec ce qui est enregistré, puis enregistrer de nouveau.

## 5. Horaires, fermetures, jours fériés

Toujours dans **Horaires et règles**.

- **Horaires** : **Ajouter un horaire**, choisir les jours, les heures et les semaines (toutes, ou par exemple le 3e du
  mois). Un espace qui a ses propres horaires ne suit plus les horaires généraux ; sans aucun horaire à lui, il les suit
  de nouveau. L'outil le dit au moment du changement. Supprimer un horaire demande une confirmation. Deux horaires qui
  se touchent (de 10 h à 13 h, puis de 13 h à 18 h) n'en font qu'un : on peut réserver de 12 h à 14 h. Les horaires
  **affichés sur le site** se changent à part, dans les réglages du site.
- **Fermetures** : **Ajouter une fermeture**, choisir **Ce qui ferme** (tout le FabLab, un espace ou une machine), les
  dates et la raison. S'il y a déjà des réservations, l'outil refuse tant que la case **Annuler ces réservations et
  prévenir les membres** n'est pas cochée. La raison est écrite dans leur e-mail. Une fermeture ajoutée ici ne s'affiche
  pas dans les horaires du site.
- **Une fermeture n'annule aucune séance.** L'outil nomme celles qui tombent pendant ce temps, avec le nombre
  d'inscrits, et les inscriptions y restent ouvertes. Les annuler ou les déplacer dans l'agenda (point 6).
- **Fermetures exceptionnelles du site** : elles arrivent ici toutes seules et ferment tout le FabLab. Attention, elles
  **n'annulent pas** les réservations déjà prises et ne préviennent personne. Le planning les signale dans **À voir** et
  écrit dessus « Réservée alors que le FabLab est fermé » : les annuler une par une. Elles ne se suppriment pas ici :
  elles se changent dans l'éditeur du site, **Réglages** › « Le FabLab : coordonnées, horaires, menu et liens » ›
  **Fermetures exceptionnelles**.
- **Jours fériés** : fermés, calculés tout seuls. Pour ouvrir ces jours-là : **Règles**, décocher **Fermé les jours
  fériés**.
- **Règles** : **Jours ouverts à la réservation** (combien de jours à l'avance), **Délai avant le début, en heures**,
  **Réservations à venir par membre, au plus** (0 : pas de maximum). Le **Délai pour les entreprises du club, en
  heures** vaut pour les membres rattachés à une structure. Finir par **Enregistrer les règles**. Ces règles, comme les
  horaires, ne valent que pour les membres qui réservent seuls : l'équipe peut réserver pour eux en dehors.

## 6. Les séances : formations, ateliers, clubs

### Créer une séance

1. **Séances** › **Créer une séance dans l'agenda** (il faut un compte qui ouvre aussi le site).
2. Remplir le **titre**, le **jour**, l'**Heure de début**, l'**Heure de fin** et le **Nombre de places** (vide : pas de
   limite). Pour une formation, mettre le **Code de l'atelier**, par exemple `#LAS2025`.
3. **Inscription** › **Comment s'inscrire** : choisir **Avec un compte : places comptées, liste d'attente**.
4. **Publier**, puis **Publier maintenant**. La séance arrive dans les réservations une fois le site publié.

Pour la modifier, la reporter ou l'annuler : **Modifier la séance**, puis publier. Les inscrits sont prévenus par e-mail
d'une annulation, d'un report ou d'un nouvel horaire. **Ne pas supprimer la fiche** d'une séance annulée : lui donner le
statut **Annulé**, sinon personne n'est prévenu. De même, ne pas changer **Comment s'inscrire** d'une séance qui a des
inscrits : elle sort des réservations sans que personne soit prévenu. Pour l'annuler, choisir le statut **Annulé**.

### Une formation garde ses machines

Pendant une séance qui porte le code d'une formation, les machines qui demandent cette formation ne se réservent pas,
même par l'équipe. Une séance `#LAS2025` de 18 h 30 à 20 h 30 garde la découpe laser à ces heures-là.

- **Toujours remplir l'heure de fin** : sans elle, la machine reste prise jusqu'à minuit. Sans heure de début, la séance
  ne garde aucune machine.
- **Les réservations prises avant la séance ne sont pas annulées** : le planning montre les deux. Les annuler depuis le
  planning, ou changer l'heure de la séance.
- **Une inscription à la séance n'est jamais refusée parce que l'atelier est déjà réservé**. Si les inscrits font alors
  dépasser la limite de l'espace, les réservations concernées se lisent dans **À voir**, en haut du planning, et portent
  la mention « l'espace dépasse sa limite avec les inscrits d'une séance ». Toutes tiennent : en annuler au besoin.
- **À l'atelier bois, les inscrits de la séance comptent dans les 5 personnes** : pendant la séance, il reste d'autant
  moins de places à réserver. La ligne « Personnes » du planning les compte. La personne qui anime la séance n'est pas
  comptée, et aucun temps de nettoyage n'est gardé après.

### Complet et liste d'attente

Quand la dernière place est prise, le site affiche « Complet », et plus personne ne peut s'inscrire. Il reste
**Rejoindre la liste d'attente**. Dès qu'une place se libère, la première personne de la liste est inscrite d'office et
prévenue par e-mail. Pour ouvrir des places, augmenter leur nombre dans l'agenda : la liste d'attente avance de même.

Sur la page de la séance, l'équipe peut **Inscrire** un membre, ou **Mettre en attente** si c'est plein, tant que la
séance n'a pas commencé. **Retirer**, puis **Retirer de la séance**, rend la place, et la personne reçoit un e-mail.

### Le jour même : présences et formation validée

1. Ouvrir la séance (elle est dans **À voir**, en haut du planning). Pour une feuille à signer, imprimer la page : elle
   porte les noms et une colonne **Signature**, sans téléphone ni e-mail.
2. Cocher **Présent**, et **Formation validée** pour les personnes qui savent se servir de la machine. Les cases
   s'ouvrent le jour de la séance.
3. **Enregistrer les présences**. Une case **Présent** vide note la personne absente.

Oublié ? La séance attend dans **Séances** › **Présences à noter**. Une séance annulée ou reportée n'a pas de présences
à noter.

**C'est la formation validée qui ouvre la réservation des machines**, pas la seule présence. Validée par erreur, une
formation se retire sur la fiche du membre.

## 7. Les membres

Page **Membres** : **Chercher** par nom, e-mail, structure ou formation validée, avec ou sans les accents, ou filtrer
par adhésion.

**Importer les adhésions de HelloAsso**, à refaire régulièrement :

1. dans HelloAsso, ouvrir la campagne d'adhésion et exporter la liste de ses adhérents **au format CSV** (pas Excel) ;
2. ne pas modifier le fichier ;
3. le choisir, puis **Importer**. Le même fichier peut servir plusieurs fois.

Chaque adhésion vaut un an à partir de sa date. Une date raccourcie à la main sur une fiche revient au prochain import,
tant que l'adhésion est valable dans HelloAsso : pour écarter quelqu'un, cocher plutôt **Compte suspendu**.

Une ligne remboursée, annulée, illisible ou datée dans le futur est laissée de côté. Une personne sans compte n'est pas
oubliée : son adhésion l'attend, et se note quand elle crée son compte.

**« Le nom n'est pas celui du compte »** : après l'import, cette liste montre les adhésions dont l'adresse a déjà un
compte, mais à un autre nom. Elles ne sont pas encore notées.

- **C'est la même personne** (nom d'usage, faute de frappe) : ouvrir son compte depuis la liste et y écrire le nom du
  fichier. L'adhésion se note toute seule.
- **Ce sont deux personnes** (un parent a payé pour son enfant) : **Ajouter un membre**, avec sa propre adresse e-mail,
  puis noter la date sur sa fiche.

**Sur la fiche d'un membre** :

- **Noter un an à partir d'aujourd'hui** : adhésion prise sur place. Pour une autre date, changer **Dernier jour de
  l'adhésion** ;
- **Formations validées** : cocher ou décocher, puis **Enregistrer les formations** ;
- **Téléphone** : facultatif, de 8 à 15 chiffres. Un ancien numéro mal écrit est à corriger pour pouvoir enregistrer ;
- **Structure** : l'entreprise ou l'organisme. Ses membres partagent ses forfaits et suivent le délai des entreprises ;
- **Machines gratuites** : ses prochaines réservations sont gratuites. À cocher pour les étudiants de l'Université de
  Nîmes (convention avec l'université) : l'import HelloAsso ne coche pas cette case ;
- **Compte suspendu** : ne peut plus réserver ni s'inscrire. Ses réservations déjà prises restent ;
- **Enregistrer la fiche** : à cliquer après avoir changé le nom, l'adresse, le téléphone, la date, la structure ou une
  de ces cases ;
- **Adresse e-mail** : la changer coupe l'ancien accès (mot de passe, connexions ouvertes, liens déjà envoyés). Un lien
  part tout seul à la nouvelle adresse pour choisir un mot de passe. L'import HelloAsso, lui, suit l'adresse donnée au
  paiement : si c'est encore l'ancienne, noter la date de l'adhésion à la main sur la fiche ;
- **Envoyer un lien pour choisir le mot de passe** : pour qui n'arrive plus à se connecter ;
- **Télécharger ses données**, si la personne les demande ;
- **Effacer ce membre** › **Effacer définitivement** : ses réservations à venir sont annulées, son compte et ses données
  disparaissent. Ce qui a été payé reste compté, sans son nom.

**Une formation retirée, une adhésion raccourcie, un compte suspendu** : l'outil nomme les réservations à venir qui ne
remplissent plus les conditions, et la fiche les marque « Conditions non remplies ». **Il n'en annule aucune** : le
faire depuis le planning (**Voir au planning**), au besoin.

**« Cette fiche a changé entre-temps »** : une autre personne l'a enregistrée pendant la saisie. Rien n'est perdu :
ouvrir **Voir la fiche enregistrée**, comparer, puis enregistrer de nouveau. Les fiches des machines font de même.

## 8. Chaque jour : le planning

Le **Planning** montre la journée, machine par machine. Une case **Séance** ouvre la liste de ses inscrits.
**← Veille**, **Lendemain →** et **Aller au** changent de jour. Imprimé, il garde ses couleurs et toutes ses heures ; la
liste du dessous donne les téléphones : ne pas l'afficher dans l'atelier.

**À voir**, en haut, rappelle les séances du jour affiché, les réservations prises sur un temps de fermeture ou de
séance, les passages à régler et les e-mails en échec. Il prévient aussi quand trop de demandes de compte arrivent en
une heure : la création de compte est alors refusée à tous pour un moment. Pour un membre qui attend, lui envoyer un
lien depuis sa fiche.

Sous la grille, pour chaque réservation :

- **Présent** ou **Absent** (un absent ne doit rien) ;
- **Règlement** : pour encaisser (point 9) ;
- **Annuler** : écrire la raison, puis **Annuler et prévenir**. Le membre reçoit un e-mail. Possible jusqu'à la fin de
  la réservation. Si elle était déjà réglée, il faut rembourser (point 9).

**Réserver pour un membre** : choisir le membre, la machine, le jour et les heures, puis **Réserver**. L'équipe peut
réserver en dehors des horaires, pendant une fermeture et sur plusieurs jours, sept au plus. L'état de la machine,
l'adhésion, la formation, le nombre de places et les séances restent vérifiés.

## 9. Encaisser, et les forfaits

Rien ne se paie en ligne : le membre règle au FabLab, et l'équipe le note dans **Règlements**.

- **Réglé** : le montant est déjà calculé ; le corriger au besoin (minimum facturé, prix à l'atelier), puis cliquer.
- **Décompter** : prend les heures sur un forfait du membre ou de sa structure.
- **Gratuit** : rien à payer pour ce passage.
- **Remettre à régler** : en cas d'erreur.

Le prix est celui du jour où la réservation a été prise, même si le tarif a changé depuis. Si la machine n'avait alors
aucun prix, c'est celui d'aujourd'hui.

**Une réservation réglée, puis annulée**, reste dans la liste : « Annulée, à rembourser ». Rendre l'argent, puis cliquer
sur **Noter remboursé**.

La liste se choisit par dates et par règlement, et se télécharge (CSV, pour un tableur). « Compte effacé » : la personne
n'a plus de compte, le montant payé reste compté sans son nom.

**Vendre des heures d'avance** : fiche du membre › **Heures achetées d'avance** › **Ajouter un forfait** : le tarif, le
nombre d'heures, les dates, et la case **Partagé avec tous les membres de…** pour une entreprise. Finir par **Ajouter le
forfait**. L'outil compte ce qu'il reste ; l'argent, lui, s'encaisse à part. Un forfait ajouté par erreur se retire tant
qu'il n'a pas servi.

Un forfait ne sert que pour les passages compris entre ses dates, et ne descend jamais sous zéro. Si une annulation ou
une absence change le compte et qu'il ne reste plus assez d'heures, la réservation en trop redevient « À régler ».

Un forfait porte sur un seul tarif. Pour une formule du club entreprises, renseigner d'abord la **Structure** sur la
fiche de chaque salarié, puis ajouter un forfait partagé par ligne de la formule (découpe laser, impression 3D…).

## 10. Ce que voit le membre

- **Machines** : tout le monde peut regarder les machines, les prix et les heures libres, sans compte et sans aucun nom.
- **Créer un compte** : prénom, nom, e-mail, téléphone facultatif, puis **Recevoir mon lien** pour choisir un mot de
  passe. Il a 12 caractères au moins, et ne peut être ni le nom ni l'adresse e-mail. Une personne venue d'une machine ou
  d'une séance y revient après avoir choisi son mot de passe.
- **Réserver** se fait en trois temps : le jour, le début, la fin, avec le prix. Une heure est **libre**, **complet**,
  **à vous** (déjà réservée par lui) ou **trop tard** (le délai pour réserver est passé). La page dit aussi, avant de
  choisir, si le compte est suspendu, si les machines sont gratuites pour lui, ou si son adhésion se termine avant ce
  jour-là.
- **Prévenez-moi s'il se libère** : quand c'est complet, le membre reçoit un seul e-mail par machine et par jour, avec
  toutes les heures libérées. Cela marche aussi quand l'équipe ajoute une place, relève une limite ou rouvre une
  machine. La machine n'est pas gardée : la première personne qui réserve l'obtient.
- **Formations et ateliers** : **M'inscrire**, ou **Rejoindre la liste d'attente**. La page d'une séance annulée,
  reportée ou sans date sûre le dit.
- **Mon compte** : adhésion, formations, forfaits, sommes à régler, réservations et inscriptions à annuler avant leur
  début, et les dix dernières séances passées, avec la formation validée ou à valider. Le membre y change aussi son mot
  de passe et télécharge ses données.
- **Supprimer mon compte** : la page dit tout ce qui disparaît et demande le mot de passe. C'est impossible tant qu'il
  reste un passage à régler. Ce qui a été payé reste compté, sans le nom.

Une page restée ouverte trop longtemps garde ce qui est écrit : le membre vérifie, puis renvoie. « Les réservations sont
inaccessibles pour le moment » : prévenir la personne qui tient le serveur.

## 11. Les e-mails

Ils partent tout seuls, en quelques minutes, de maker@lefablab.fr : lien pour le mot de passe, réservation confirmée,
réservation annulée par l'équipe, créneau libéré, inscription, inscription annulée par l'équipe, liste d'attente, place
obtenue, séance annulée, reportée, déplacée ou de nouveau confirmée.

Une place ou une heure libre est proposée en quelques minutes à qui l'attend, même si rien n'a été annulé.

Un e-mail « en échec » apparaît dans **À voir** après cinq minutes : l'outil réessaie seul pendant sept jours, puis
l'efface. Si rien ne part, prévenir la personne qui tient le serveur. Une personne qui ne reçoit rien doit d'abord
regarder dans ses indésirables.

## 12. Sauvegarde et données personnelles

Chaque nuit, le serveur sauvegarde les réservations avec le site, et garde 30 jours. Une mise à jour du site ne touche
ni aux comptes ni aux réservations. La remise en place se fait par la personne qui tient le serveur (`LISEZMOI.txt`).

Les comptes sans activité depuis trois ans sont effacés tout seuls ; ce qui a été payé reste compté, sans le nom. Un
fichier téléchargé (membres, inscrits, règlements) contient des données personnelles : ne pas l'envoyer, et le supprimer
après usage.
