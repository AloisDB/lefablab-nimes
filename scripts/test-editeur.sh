#!/usr/bin/env bash
# Self-test of the online editor's server side: runs the "site editor" functions of deploy/installer.sh and the
# publication job on a scratch folder standing for the server, then checks the promises made to the editors:
#   - first install on a server that cannot build the site: the ZIP's pages go online, nothing is handed over,
#     the editor stays off (no code, no account), and the next run starts the first install again;
#   - first install: the content is put in place, closed to other accounts, the site is built from it, the editor
#     is configured and a one-time link is printed for the first administrator (no password anywhere);
#   - update: what editors changed or deleted online stays as they left it, accounts too, and the site is rebuilt
#     from it, never replaced by the ZIP's ready-made pages; no second invitation. What nobody touched follows the
#     ZIP, field by field in a settings file; a file changed on both sides is listed, and only --remplacer takes the
#     ZIP's; an update that cannot be built puts the content back too;
#   - a publication that fails (a broken date) leaves the site online untouched and says why;
#   - an update stops before touching anything while nginx still has its configuration from before the bookings;
#   - no PHP ever lands in the web root, so a publication never removes the editor, the bookings or the contact form;
#   - the bookings read the sessions of the published site, send their e-mails through the FabLab's own mail account
#     (here a file: nothing leaves), survive every update, and are in the nightly backup, which can be put back; when
#     their database cannot be copied, the rest of the backup is kept and the job ends in error; the commands of
#     LISEZMOI.txt that put a night back erase nothing when that night, or its copy of the bookings, is missing;
#   - the way back written in the editors' guide puts a snapshot of the content back, and it is published;
#   - once editors work online, a server that can no longer rebuild the site stops the installer;
#   - a link planted in the content folder is neither copied into the build nor written through.
# Assertions do not depend on the wording of the content: the home page's marker is a word read from
# contenu/pages/accueil.json. Fetches the site's packages from the npm registry (cache reused); about a minute.
# Not part of deploy.sh: run it after touching deploy/installer.sh or deploy/publier.sh (npm run test:editeur).
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="${NODE_BIN:-$HOME/.local/share/node-v24.22.3/bin}:$PATH"
export npm_config_cache="${npm_config_cache:-$HOME/.npm}"
REPO="$PWD"

WORK="$(mktemp -d)"
cleanup() { rm -rf "$WORK"; }
trap cleanup EXIT

# Stand-ins for what needs root on a real server: sudo -u <user> runs the command as is, chown and useradd do
# nothing. Everything else is the installer's own code.
sudo() { shift 2; "$@"; }
chown() { :; }
useradd() { :; }
fail() { echo "✗ $*" >&2; exit 1; }

HERE="$WORK/zip"
SITE_DIR="$WORK/srv/site"
SOURCE_DIR="$WORK/srv/source"
WORK_DIR="$WORK/srv/fabrication"
LIVE_MARK="$WORK/srv/.editeur-en-service"
CRON_RESA="$WORK/cron-reservations"
NGINX_SITES="$WORK/sites-enabled"
MSMTP_CONF=/etc/lefablab/msmtprc
CONTENT_DIR="$WORK/srv/contenu"
HISTORY_DIR="$WORK/srv/contenu-historique"
EDITEUR_DIR="$WORK/srv/editeur"
DATA_DIR="$WORK/srv/editeur-donnees"
CRON_SITE="$WORK/cron-site"
SITE_URL="https://lefablab.fr"
WEB_USER="$(id -un)"
BUILD_USER="$(id -un)"
PHP=php
ADMIN_ID=admin
REMPLACER=""
unset EDITEUR_URL EDITEUR_CONTENU EDITEUR_DONNEES EDITEUR_SITE EDITEUR_SITE_DIR   # the installed editor must read its own settings

echo "→ Configuration du serveur web accordée à l'installateur"
NGINX=deploy/nginx-lefablab.conf
grep -qF 'SITE_DIR="${SITE_DIR:-/srv/lefablab/site}"' deploy/installer.sh && grep -qF "root /srv/lefablab/site;" "$NGINX" \
  || fail "dossier du site différent dans deploy/installer.sh et $NGINX"
grep -qF 'EDITEUR_DIR="${EDITEUR_DIR:-/srv/lefablab/editeur}"' deploy/installer.sh \
  && grep -qF "alias /srv/lefablab/editeur/public/;" "$NGINX" && grep -qF "alias /srv/lefablab/editeur/membres/;" "$NGINX" \
  || fail "dossier de l'éditeur ou des réservations différent dans l'installateur et $NGINX"
# /reserver/ is served as /admin/: the same block, with its own folder and, with no file to receive, small forms. Only
# /admin/ has the page that receives images and PDFs.
bloc() {
  sed -n "/^    location ^~ \/$1\/ {/,/^    }/p" "$NGINX" \
    | sed "/^ *#/d; /location = \/admin\/api\.php {/,/^        }/d; s#/$1/#/X/#g; s#editeur/$2/#editeur/X/#g; s#max_body_size $3;#max_body_size X;#"
}
[[ "$(bloc admin public 3m)" == *"max_body_size X;"* && "$(bloc admin public 3m)" == "$(bloc reserver membres 64k)" ]] \
  || fail "/reserver/ n'est pas servi comme /admin/ (3 Mo au plus, hors api.php), avec 64 Ko au plus, dans $NGINX"
grep -qF 'SOURCE_DIR="${SOURCE_DIR:-/srv/lefablab/source}"' deploy/installer.sh \
  && grep -qF "SCRIPT_FILENAME /srv/lefablab/source/public/contact.php;" "$NGINX" || fail "formulaire de contact introuvable pour $NGINX"
[[ -f public/contact.php ]] || fail "public/contact.php absent"
# The server answers 404 to hidden paths under /admin/ and /reserver/: the pages must need none.
! find editeur/public editeur/membres -path '*/.*' | grep . || fail "fichier caché dans l'éditeur ou les réservations : le serveur ne le servirait pas"
# The accounts and the bookings: outside what is served or replaced by an update, where the site's PHP may go.
DONNEES="$(sed -n 's/^DATA_DIR="${DATA_DIR:-\([^}]*\)}".*/\1/p' deploy/installer.sh)"
[[ "$DONNEES" == /srv/lefablab/* && ! "$DONNEES/" =~ ^/srv/lefablab/(site|source|editeur|contenu|fabrication)/ ]] \
  && grep -qxF "php_admin_value[open_basedir] = /srv/lefablab/" deploy/php-fpm-lefablab.conf || fail "dossier des réservations mal placé : $DONNEES"
grep -qF '"pdo_sqlite" => "sqlite3"' deploy/installer.sh && php -r 'exit(extension_loaded("pdo_sqlite") ? 0 : 1);' \
  || fail "extension PHP pdo_sqlite non vérifiée par l'installateur, ou absente de cet ordinateur"

bash scripts/sources-serveur.sh "$HERE/source"
mkdir -p "$HERE/site" "$HERE/editeur"
echo "PAGES-TOUTES-FAITES-DU-ZIP" > "$HERE/site/index.html"
echo "<?php // planted" > "$HERE/site/intrus.php"
rsync -a --exclude '/tests' --exclude '/.local' --exclude '/config.local.php' editeur/ "$HERE/editeur/"

sed -n '/# --- site editor: begin/,/# --- site editor: end/p' deploy/installer.sh > "$WORK/block.sh"
[[ -s "$WORK/block.sh" ]] || fail "bloc « site editor » introuvable dans deploy/installer.sh"
# shellcheck disable=SC1091
source "$WORK/block.sh"
publish() {
  SOURCE_DIR="$SOURCE_DIR" WORK_DIR="$WORK_DIR" CONTENT_DIR="$CONTENT_DIR" SITE_DIR="$SITE_DIR" \
    HISTORY_DIR="$HISTORY_DIR" bash "$SOURCE_DIR/deploy/publier.sh" "$@"
}
ok() { grep -q '"etat":"ok"' "$CONTENT_DIR/.publication.json"; }
# Runs PHP code on the bookings of the installed copy ($b, their database), as the pages do.
resa() { php -r 'require $argv[1] . "/config.php"; require $argv[1] . "/lib/resa/outils.php"; $b = new base(DATA_DIR); '"$1" "$EDITEUR_DIR"; }
no_php_online() { ! find "$SITE_DIR" -name '*.php' | grep -q . || fail "fichier PHP dans le dossier du site ($1)"; }
# In a subshell: the installer's own EXIT trap (publication lock) must not replace this script's.
run() { ( installation ) > "$WORK/$1.log" 2>&1; }

echo "→ Première installation sur un serveur qui n'arrive pas à fabriquer le site"
BROKEN="$HERE/source/contenu/evenements/$(ls "$HERE/source/contenu/evenements" | head -n1)"
cp "$BROKEN" "$WORK/broken.md"
sed -i.bak 's/^date: .*/date: pas-une-date/' "$BROKEN" && rm "$BROKEN.bak"
run run0 || { cat "$WORK/run0.log"; fail "installation interrompue alors que seul l'éditeur ne peut pas être mis en service"; }
[[ ! -e "$LIVE_MARK" ]] || fail "éditeur déclaré en service alors que le serveur n'a pas su fabriquer le site"
grep -q "PAGES-TOUTES-FAITES-DU-ZIP" "$SITE_DIR/index.html" || fail "les pages du ZIP ne sont pas en ligne"
no_php_online "pages du ZIP"
[[ -f "$SOURCE_DIR/public/contact.php" ]] || fail "formulaire de contact absent des sources installées"
[[ ! -e "$CRON_SITE" && ! -e "$CRON_RESA" ]] || fail "tâche planifiée posée sans éditeur en service"
[[ ! -e "$EDITEUR_DIR" && ! -e "$DATA_DIR" ]] || fail "éditeur ouvert sans fabrication réussie"
! grep -q "invitation.php" "$WORK/run0.log" || fail "invitation créée sans éditeur en service"
[[ ! -e "$CONTENT_DIR" ]] || fail "contenu confié au compte web avant une fabrication réussie"
[[ ! -e "$SOURCE_DIR/contenu/.publication.json" ]] || fail "l'essai de fabrication a écrit dans les sources livrées"
[[ -z "$(ls -A "$HISTORY_DIR" 2>/dev/null)" ]] || fail "l'essai de fabrication a laissé une copie dans l'historique du contenu"
grep -q "evenements" "$WORK/run0.log" || { cat "$WORK/run0.log"; fail "l'installateur ne dit pas pourquoi le site n'a pas pu être fabriqué"; }
grep -q "réservations inactifs" "$WORK/run0.log" || { cat "$WORK/run0.log"; fail "l'installateur ne dit pas que les réservations manquent aussi"; }
cp "$WORK/broken.md" "$BROKEN"

echo "→ Première installation, serveur en état de fabriquer le site (relance après l'échec)"
run run1 || { cat "$WORK/run1.log"; fail "première installation en échec"; }
ok || { cat "$WORK/run1.log"; fail "le site n'a pas été fabriqué à la première installation"; }
[[ "$(ls "$CONTENT_DIR/evenements" | wc -l)" -eq "$(ls contenu/evenements | wc -l)" ]] || fail "contenu incomplet sur le serveur"
[[ "$(ls -ld "$CONTENT_DIR" | cut -c1-10)" == "drwxrws---" ]] || fail "droits du dossier de contenu : $(ls -ld "$CONTENT_DIR")"
[[ "$(ls -ld "$CONTENT_DIR/evenements" | cut -c1-10)" == "drwxr-s---" ]] || fail "droits de evenements/ : $(ls -ld "$CONTENT_DIR/evenements")"
# A word of the home page's content, shown on the built home page: the proof that the site is made from the content.
MARK="$(php -r '
  $html = (string) file_get_contents($argv[2]);
  $json = (string) file_get_contents($argv[1]);
  $mots = [];
  $d = json_decode($json, true);
  array_walk_recursive($d, function ($v) use (&$mots) { if (is_string($v)) { preg_match_all("~\b[A-Za-z]{8,}\b~", $v, $m); array_push($mots, ...$m[0]); } });
  foreach ($mots as $mot) { if (substr_count($json, $mot) === 1 && str_contains($html, $mot)) { echo $mot; exit; } }
  exit(1);' "$CONTENT_DIR/pages/accueil.json" "$SITE_DIR/index.html" 2>/dev/null)" \
  || fail "aucun mot de contenu/pages/accueil.json n'apparaît sur la page d'accueil fabriquée"
no_php_online "première publication"
grep -q "^\* \* \* \* \* $BUILD_USER bash $SOURCE_DIR/deploy/publier.sh" "$CRON_SITE" || fail "tâche planifiée de publication absente"
[[ ! -d "$WORK_DIR/.publication.lock" ]] || fail "verrou de publication resté en place"
[[ -f "$LIVE_MARK" ]] || fail "marqueur « éditeur en service » absent"
[[ "$(ls "$HISTORY_DIR" | wc -l)" -eq 1 ]] || fail "historique : une copie du contenu par publication attendue, pas $(ls "$HISTORY_DIR" | wc -l)"
[[ ! -e "$SOURCE_DIR/node_modules" && ! -e "$SOURCE_DIR/dist" ]] || fail "la fabrication a écrit dans les sources livrées"
php -l "$EDITEUR_DIR/config.local.php" >/dev/null || fail "réglages de l'éditeur invalides"
[[ "$(php -r 'require $argv[1]; echo implode("|", [CONTENT_DIR, DATA_DIR, SITE_DIR, SITE_URL, EDITEUR_URL, RESERVER_URL]);' "$EDITEUR_DIR/config.php")" \
  == "$CONTENT_DIR|$DATA_DIR|$SITE_DIR|$SITE_URL|$SITE_URL/admin/|$SITE_URL/reserver/" ]] || fail "l'éditeur installé ne lit pas ses réglages"
[[ "$(ls -ld "$DATA_DIR" | cut -c1-10)" == "drwx------" ]] || fail "droits du dossier des comptes : $(ls -ld "$DATA_DIR")"
[[ ! -e "$EDITEUR_DIR/tests" && ! -e "$EDITEUR_DIR/.local" ]] || fail "tests ou données locales livrés avec l'éditeur"
grep -qE "^https://lefablab\.fr/admin/invitation\.php\?jeton=[0-9a-f]{64}$" "$WORK/run1.log" \
  || { cat "$WORK/run1.log"; fail "pas de lien d'invitation pour le premier administrateur"; }
[[ "$(php "$EDITEUR_DIR/bin/compte.php" liste | cut -f1,2)" == "$ADMIN_ID	admin" ]] || fail "premier compte administrateur absent"
! grep -q '"hash": *"' "$DATA_DIR/comptes.json" || fail "un mot de passe existe avant que l'administrateur l'ait choisi"
COMPTES="$(cat "$DATA_DIR/comptes.json")"

echo "→ Réservations : séances du site publié, e-mails, base fermée aux autres comptes"
[[ -f "$EDITEUR_DIR/membres/charte/tokens.css" ]] || fail "charte des réservations non livrée : lancer scripts/vendor-editeur.sh"
cmp -s src/styles/tokens.css "$EDITEUR_DIR/membres/charte/tokens.css" \
  || fail "charte des réservations périmée (src/styles/tokens.css a changé depuis) : lancer scripts/vendor-editeur.sh"
[[ "$(ls -l "$SITE_DIR/reservations.json" | cut -c1-10)" == "-rw-r--r--" ]] || fail "séances du site illisibles pour les réservations"
# The command of their cron, up to the system's journal, with a file for mailbox.
sed -n "s#^\*/2 \* \* \* \* $WEB_USER \(.*\) 2>&1 | logger -t lefablab-reservations\$#\1#p" "$CRON_RESA" \
  | sed "s#/usr/bin/msmtp -C $MSMTP_CONF -t -i#cat >> $WORK/mails.txt#" > "$WORK/entretien.sh"
grep -qF "cat >> $WORK/mails.txt" "$WORK/entretien.sh" || fail "tâche des réservations absente, ou sans le compte d'envoi du FabLab"
entretien() { bash "$WORK/entretien.sh" 2>&1; }
[[ -z "$(entretien)" ]] || fail "entretien des réservations bavard ou en échec : $(entretien)"
[[ "$(ls -l "$DATA_DIR/reservations.sqlite" | cut -c1-10)" == "-rw-------" ]] || fail "base des réservations lisible par d'autres comptes"
[[ -n "$(resa 'echo $b->reglage("synchro");')" ]] || fail "séances du site publié non reprises par les réservations"
resa '$b->inserer("membres", ["email" => "camille@example.org", "prenom" => "Camille", "nom" => "Exemple", "cree" => $b->maintenant()]);
  (new courriers($b))->ecrire("camille@example.org", "Essai", "Bonjour");'
[[ -z "$(entretien)" && "$(grep -c "^To: camille@example.org" "$WORK/mails.txt")" == 1 ]] || fail "e-mail des réservations non remis au compte d'envoi"
[[ "$(resa 'echo $b->valeur("SELECT count(*) FROM courriers");')" == 0 ]] || fail "e-mail envoyé resté en attente"
# Somebody waits for a session with a free place, passed over while they could not come: the job gives it to them.
resa '$b->inserer("seances", ["id" => "zz-essai", "titre" => "Essai", "debut" => "2099-01-05 10:00", "fin" => "2099-01-05 12:00", "places" => 1, "membres" => 0]);
  $b->inserer("inscriptions", ["seance_id" => "zz-essai", "membre_id" => 1, "etat" => "attente", "rang" => 1, "cree" => $b->maintenant()]);'
[[ -z "$(entretien)" && "$(resa 'echo $b->valeur("SELECT etat FROM inscriptions");')" == inscrit ]] \
  || fail "l'entretien des réservations ne donne pas une place libre à la liste d'attente"

echo "→ Contenu fusionné champ par champ : « non » et une liste vidée en ligne sont des choix, pas une absence"
echo '{"ordre":{"a":1,"b":2},"vide":["x"]}' > "$WORK/a.json"
echo '{"ordre":{"a":1,"b":3},"choix":true,"vide":["y"],"optionnel":"ZIP"}' > "$WORK/n.json"
echo '{"ordre":{"b":2,"a":1},"choix":false,"vide":[],"optionnel":""}' > "$WORK/e.json"
[[ "$(php deploy/fusion-contenu.php "$WORK/a.json" "$WORK/n.json" "$WORK/e.json" 2> "$WORK/gardes" | php -r 'echo json_encode(json_decode(stream_get_contents(STDIN)));')" \
  == '{"ordre":{"a":1,"b":3},"choix":false,"vide":[],"optionnel":"ZIP"}' && "$(paste -sd, "$WORK/gardes")" == "choix,vide" ]] \
  || fail "fusion du contenu : un choix fait en ligne est pris pour un champ jamais rempli"

echo "→ Modifications en ligne, puis mise à jour par un nouveau ZIP"
REMOVED="$(ls "$CONTENT_DIR/evenements" | head -n1)"
rm "$CONTENT_DIR/evenements/$REMOVED"
sed -i.bak "s/$MARK/Zzenligne/" "$CONTENT_DIR/pages/accueil.json" && rm "$CONTENT_DIR/pages/accueil.json.bak"
sed -i.bak "s/$MARK/Zzduzip/" "$HERE/source/contenu/pages/accueil.json" && rm "$HERE/source/contenu/pages/accueil.json.bak"
echo '{}' > "$HERE/source/contenu/reglages/nouveau.json"
cp "$HERE/source/contenu/pages/accueil.json" "$HERE/source/contenu/pages/nouvelle.json"
echo "// nouvelle version" >> "$HERE/editeur/public/fiches.js"
# One settings file changed on both sides, not in the same fields; one page on both sides, the ZIP's asked for; two
# machines, one untouched online, the other new in this ZIP.
champ() { php -r '$d = json_decode(file_get_contents($argv[1])); $d->{$argv[2]} = json_decode($argv[3]); file_put_contents($argv[1], json_encode($d));' "$@"; }
lu() { php -r 'echo json_encode(json_decode(file_get_contents($argv[1]))->{$argv[2]});' "$@"; }
champ "$CONTENT_DIR/reglages/site.json" slogan '"Zzslogan en ligne"'
champ "$HERE/source/contenu/reglages/site.json" slogan '"Zzslogan du ZIP"'
champ "$HERE/source/contenu/reglages/site.json" telephone '"01 02 03 04 05"'
MACHINE="$(cd "$CONTENT_DIR" && ls machines/*.json | head -n1)"
champ "$HERE/source/contenu/$MACHINE" resume '"Zzresume du ZIP"'
cp "$HERE/source/contenu/$MACHINE" "$HERE/source/contenu/machines/zz-nouvelle.json"
echo " " >> "$CONTENT_DIR/pages/contact.json"
champ "$CONTENT_DIR/pages/contact.json" zzenligne true
REMPLACER=$'pages/contact.json\n'
PACKAGES_BEFORE="$(ls -l "$WORK_DIR/.paquets-installes")"
# nginx still as before the bookings: the update stops first. The configuration is a link, as on the server.
mkdir "$NGINX_SITES"
sed 's#/reserver/#/avant/#g' "$NGINX" > "$WORK/nginx-lefablab"
ln -s "$WORK/nginx-lefablab" "$NGINX_SITES/lefablab"
if run run-nginx; then fail "mise à jour lancée avec une configuration nginx d'avant les réservations"; fi
grep -q "nginx.*étape 3 B.*Rien n'a été modifié" "$WORK/run-nginx.log" \
  || { cat "$WORK/run-nginx.log"; fail "l'installateur ne dit pas de copier d'abord la configuration nginx"; }
[[ ! -e "$SOURCE_DIR.maj-en-cours" ]] && ! grep -q "Zzduzip" "$SOURCE_DIR/contenu/pages/accueil.json" \
  && ! grep -q "nouvelle version" "$EDITEUR_DIR/public/fiches.js" || fail "mise à jour refusée, mais commencée"
cat "$NGINX" > "$WORK/nginx-lefablab"
run run2 || { cat "$WORK/run2.log"; fail "mise à jour en échec"; }
ok || { cat "$WORK/run2.log"; fail "le site n'a pas été refabriqué à la mise à jour"; }
grep -q "Zzenligne" "$CONTENT_DIR/pages/accueil.json" || fail "le contenu en ligne a été remplacé par celui du ZIP"
[[ ! -e "$CONTENT_DIR/evenements/$REMOVED" ]] || fail "un rendez-vous supprimé en ligne est revenu avec le ZIP"
[[ -f "$CONTENT_DIR/reglages/nouveau.json" ]] || fail "un nouveau fichier de réglages du ZIP n'a pas été ajouté"
[[ -f "$CONTENT_DIR/pages/nouvelle.json" ]] || fail "une nouvelle page du ZIP n'a pas été ajoutée au contenu du serveur"
[[ "$(lu "$CONTENT_DIR/reglages/site.json" slogan)" == '"Zzslogan en ligne"' ]] || fail "un réglage modifié en ligne a été remplacé"
[[ "$(lu "$CONTENT_DIR/reglages/site.json" telephone)" == '"01 02 03 04 05"' ]] || fail "un réglage changé par le ZIP seul n'est pas arrivé"
[[ "$(lu "$CONTENT_DIR/$MACHINE" resume)" == '"Zzresume du ZIP"' ]] || fail "une fiche intacte en ligne n'a pas suivi le ZIP"
[[ -f "$CONTENT_DIR/machines/zz-nouvelle.json" ]] || fail "une nouvelle fiche du ZIP n'a pas été ajoutée"
cmp -s "$CONTENT_DIR/pages/contact.json" "$HERE/source/contenu/pages/contact.json" || fail "--remplacer n'a pas pris la page du ZIP"
grep -q "zzenligne" "$SOURCE_DIR.maj-contenu/avant/pages/contact.json" || fail "la page remplacée n'a pas été gardée de côté"
grep -q "reglages/site.json (slogan)" "$WORK/run2.log" && grep -q "pages/accueil.json (content)" "$WORK/run2.log" \
  && grep -q "installer.sh --remplacer=pages/accueil.json --remplacer=reglages/site.json" "$WORK/run2.log" \
  || { cat "$WORK/run2.log"; fail "les fichiers modifiés des deux côtés ne sont pas annoncés"; }
REMPLACER=""
grep -q "Zzenligne" "$SITE_DIR/index.html" || fail "le site n'est pas fabriqué avec le contenu du serveur"
! grep -rq "PAGES-TOUTES-FAITES-DU-ZIP\|Zzduzip" "$SITE_DIR" || fail "les pages du ZIP ont remplacé le site en ligne"
[[ "$(ls -l "$WORK_DIR/.paquets-installes")" == "$PACKAGES_BEFORE" ]] || fail "paquets réinstallés sans changement de version"
grep -q "nouvelle version" "$EDITEUR_DIR/public/fiches.js" || fail "le code de l'éditeur n'a pas été mis à jour"
[[ "$(cat "$DATA_DIR/comptes.json")" == "$COMPTES" ]] || fail "les comptes de l'éditeur ont changé à la mise à jour"
! grep -q "invitation.php" "$WORK/run2.log" || fail "nouvelle invitation alors que l'éditeur a déjà un compte"
[[ -f "$EDITEUR_DIR/config.local.php" ]] || fail "réglages de l'éditeur effacés par la mise à jour"
[[ "$(resa 'echo $b->valeur("SELECT prenom FROM membres");')" == Camille ]] || fail "réservations perdues à la mise à jour"

echo "→ Sauvegarde de la nuit : la base des réservations en fait partie et se remet en place"
sauvegarder() {   # <data folder> <backup folder>
  ( export -f sudo; CONTENT_DIR="$CONTENT_DIR" DATA_DIR="$1" EDITEUR_DONNEES="$1" BACKUP_DIR="$2" WEB_USER="$WEB_USER" \
    bash "$EDITEUR_DIR/outils/sauvegarde.sh" ) > "$WORK/sauvegarde.log" 2>&1
}
echo "copie interrompue" > "$DATA_DIR/reservations-copie.sqlite"
sauvegarder "$DATA_DIR" "$WORK/sauvegardes" || { cat "$WORK/sauvegarde.log"; fail "sauvegarde en échec"; }
S="$(echo "$WORK"/sauvegardes/20*)"
[[ "$(ls -l "$S/reservations.sqlite" | cut -c1-10)" == "-rw-------" ]] || fail "sauvegarde des réservations absente ou lisible par d'autres comptes"
[[ ! -e "$DATA_DIR/reservations-copie.sqlite" ]] || fail "copie des réservations laissée dans le dossier des données"
resa '$b->ecrire("DELETE FROM membres");'
# The command of LISEZMOI.txt (annexe A), on this folder.
RESTAURER="$(sed -n '/^cat \$S\/reservations\.sqlite /,/^$/{/^```/q;p;}' deploy/LISEZMOI.txt | sed "s#/srv/lefablab/editeur-donnees#$DATA_DIR#")"
[[ "$RESTAURER" == *"$DATA_DIR"* ]] || fail "LISEZMOI.txt ne donne plus la commande qui remet les réservations"
eval "$RESTAURER"
[[ "$(resa 'echo $b->valeur("SELECT prenom FROM membres");')" == Camille ]] || fail "la sauvegarde des réservations ne se remet pas en place"
[[ "$(ls -l "$DATA_DIR/reservations.sqlite" | cut -c1-10)" == "-rw-------" ]] || fail "base remise en place lisible par d'autres comptes"
# A night without a copy of the bookings, or a mistyped date: the base in place stays as it is.
S="$WORK/nuit-sans-copie"
if eval "$RESTAURER" 2>/dev/null; then fail "LISEZMOI.txt : remettre une nuit sans copie des réservations est annoncé réussi"; fi
[[ "$(resa 'echo $b->valeur("SELECT prenom FROM membres");')" == Camille ]] \
  || fail "LISEZMOI.txt : remettre une nuit sans copie des réservations efface la base"
rm -f "$DATA_DIR/reservations.neuf"
# The whole night (same annexe), pasted with a mistyped date: the content and the accounts stay too.
RESTAURER="$(sed -n '/^S=\/srv\/lefablab\/sauvegardes\//,/^```$/{/^S=/d;/^```/d;p;}' deploy/LISEZMOI.txt \
  | sed "s#/srv/lefablab/editeur-donnees#$DATA_DIR#; s#/srv/lefablab/contenu#$CONTENT_DIR#")"
[[ "$RESTAURER" == *"$DATA_DIR"*"$CONTENT_DIR"* ]] || fail "LISEZMOI.txt ne donne plus les commandes qui remettent une nuit entière"
FICHIERS="$(cd "$CONTENT_DIR" && find . -type f | sort)"
( set +e; eval "$RESTAURER" ) > /dev/null 2>&1 || true
rm -f "$CONTENT_DIR/.a-publier" "$DATA_DIR/comptes.neuf"
[[ "$(cd "$CONTENT_DIR" && find . -type f | sort)" == "$FICHIERS" ]] || fail "LISEZMOI.txt : remettre une nuit absente efface le contenu"
[[ "$(cat "$DATA_DIR/comptes.json")" == "$COMPTES" ]] || fail "LISEZMOI.txt : remettre une nuit absente efface les comptes de l'équipe"

echo "→ Base des réservations abîmée : le reste de la sauvegarde est gardé, et la tâche finit en erreur"
ABIMEE="$WORK/donnees-abimees"
mkdir "$ABIMEE"
cp "$DATA_DIR/comptes.json" "$ABIMEE/"
printf 'abimee%.0s' {1..2000} > "$ABIMEE/reservations.sqlite"
if sauvegarder "$ABIMEE" "$WORK/sauvegardes-abimees"; then cat "$WORK/sauvegarde.log"; fail "sauvegarde sans les réservations annoncée réussie"; fi
S="$(echo "$WORK"/sauvegardes-abimees/20*)"
[[ "$(ls "$S" | paste -sd' ' -)" == "comptes.json contenu.tar.gz" ]] && tar -tzf "$S/contenu.tar.gz" > /dev/null \
  || { cat "$WORK/sauvegarde.log"; fail "contenu et comptes attendus, seuls, dans la sauvegarde : $S"; }
grep -q "réservations NON sauvegardées" "$WORK/sauvegarde.log" || { cat "$WORK/sauvegarde.log"; fail "le journal ne dit pas que les réservations manquent"; }
[[ ! -e "$ABIMEE/reservations-copie.sqlite" ]] || fail "copie ratée des réservations laissée dans le dossier des données"

echo "→ Repère « éditeur en service » perdu : le contenu modifié en ligne n'est pas écrasé"
mv "$LIVE_MARK" "$WORK/repere"
if run run-repere; then cat "$WORK/run-repere.log"; fail "installation relancée sans repère, contenu en ligne présent"; fi
grep -q "le repère" "$WORK/run-repere.log" || { cat "$WORK/run-repere.log"; fail "l'installateur ne dit pas que le repère manque"; }
grep -q "Zzenligne" "$CONTENT_DIR/pages/accueil.json" || fail "le contenu en ligne a été remplacé sans repère"
mv "$WORK/repere" "$LIVE_MARK"

echo "→ Mise à jour qui ne se fabrique pas : la version d'avant revient et reste en ligne"
cp "$HERE/source/src/data/site.ts" "$WORK/site.ts"
echo "export const casse = ;" >> "$HERE/source/src/data/site.ts"
champ "$HERE/source/contenu/$MACHINE" resume '"Zzresume refusé"'
cp "$HERE/source/contenu/$MACHINE" "$HERE/source/contenu/machines/zz-refusee.json"
echo "// version qui ne se fabrique pas" >> "$HERE/editeur/public/fiches.js"
# Cut off once the new sources and content are in place, before the site is built; the next run starts over from there.
if ( as_build() { exit 9; }; installation ) > "$WORK/run-coupee.log" 2>&1; then fail "la mise à jour ne s'est pas interrompue"; fi
[[ "$(lu "$CONTENT_DIR/$MACHINE" resume)" == *refus* && -e "$SOURCE_DIR.maj-en-cours" ]] \
  || { cat "$WORK/run-coupee.log"; fail "mise à jour coupée avant d'avoir touché au contenu : essai sans valeur"; }
if run run3; then cat "$WORK/run3.log"; fail "mise à jour annoncée réussie alors que le site ne se fabrique pas"; fi
grep -q "reprise depuis le début" "$WORK/run3.log" || { cat "$WORK/run3.log"; fail "mise à jour interrompue non signalée"; }
[[ ! -e "$SOURCE_DIR.maj-en-cours" ]] || fail "repère de mise à jour resté en place"
grep -q "Mise à jour non appliquée" "$WORK/run3.log" || { cat "$WORK/run3.log"; fail "échec de la mise à jour non annoncé"; }
! grep -q "export const casse" "$SOURCE_DIR/src/data/site.ts" || fail "les sources qui ne se fabriquent pas sont restées en service"
ok || { cat "$WORK/run3.log"; fail "le site n'a pas été refabriqué avec la version d'avant"; }
[[ "$(lu "$CONTENT_DIR/$MACHINE" resume)" == '"Zzresume du ZIP"' && ! -e "$CONTENT_DIR/machines/zz-refusee.json" ]] \
  || fail "le contenu d'une mise à jour refusée est resté en ligne"
grep -q "Zzenligne" "$SITE_DIR/index.html" || fail "le site en ligne a changé malgré l'échec de la mise à jour"
! grep -q "version qui ne se fabrique pas" "$EDITEUR_DIR/public/fiches.js" || fail "nouvel éditeur installé malgré l'échec"
cp "$WORK/site.ts" "$HERE/source/src/data/site.ts"

echo "→ Publication refusée : le site reste tel quel"
EVENT="$CONTENT_DIR/evenements/$(ls "$CONTENT_DIR/evenements" | head -n1)"
cp "$EVENT" "$WORK/event.md"
sed -i.bak 's/^date: .*/date: pas-une-date/' "$EVENT" && rm "$EVENT.bak"
date > "$CONTENT_DIR/.a-publier"
publish
grep -q '"etat":"erreur"' "$CONTENT_DIR/.publication.json" || fail "une date invalide n'a pas été refusée"
grep -q "evenements" "$CONTENT_DIR/.publication.json" || fail "le refus ne dit pas quel contenu corriger"
grep -q "Zzenligne" "$SITE_DIR/index.html" || fail "le site en ligne a changé malgré le refus"
[[ ! -e "$CONTENT_DIR/.a-publier" ]] || fail "demande de publication non soldée"
cp "$WORK/event.md" "$EVENT"
echo "<?php // planted" > "$SITE_DIR/intrus.php"
date > "$CONTENT_DIR/.a-publier"
publish
ok || fail "le contenu corrigé n'a pas été publié"
no_php_online "publication"
[[ "$(ls "$HISTORY_DIR" | wc -l)" -ge 3 ]] || fail "copies du contenu absentes de l'historique"

echo "→ Copies de plus de six mois effacées, même quand personne ne publie"
OLD="$HISTORY_DIR/contenu-20200101-000000.tar.gz"
: > "$OLD" && touch -t 202001010000 "$OLD"
publish   # no request waiting: nothing is built
[[ ! -e "$OLD" ]] || fail "une copie du contenu de plus de six mois attend la prochaine publication pour être effacée"

echo "→ Liens posés dans le dossier de contenu par un compte web compromis"
echo "intact" > "$WORK/victime"
ln -s "$WORK/victime" "$CONTENT_DIR/medias/lien.png"
ln -s "$WORK/victime" "$CONTENT_DIR/evenements/lien.md"
rm -f "$CONTENT_DIR/.publication.json" && ln -s "$WORK/victime" "$CONTENT_DIR/.publication.json"
mkdir "$CONTENT_DIR/.cachette" && echo '{}' > "$CONTENT_DIR/.cachette/a.json"   # hidden: neither built nor kept in a snapshot
publish --force
rm -r "$CONTENT_DIR/.cachette"
[[ "$(cat "$WORK/victime")" == "intact" ]] || fail "le résultat de la publication a été écrit à travers un lien"
[[ ! -L "$CONTENT_DIR/.publication.json" ]] && ok || fail "résultat de publication non remplacé par un vrai fichier"
[[ ! -e "$WORK_DIR/contenu/medias/lien.png" && ! -L "$WORK_DIR/contenu/medias/lien.png" && ! -L "$WORK_DIR/contenu/evenements/lien.md" ]] \
  || fail "un lien du dossier de contenu a été recopié dans la fabrication"
rm "$CONTENT_DIR/medias/lien.png" "$CONTENT_DIR/evenements/lien.md"

echo "→ Retour en arrière avec une copie du contenu (commande du guide)"
SNAPSHOT="$(ls -1t "$HISTORY_DIR"/contenu-*.tar.gz | head -n1)"
# Folder entries would bring back the folders' rights as another account sees them: the build user could lose its way in.
LISTING="$(tar -tzf "$SNAPSHOT")"   # read whole first: grep -q would cut tar short and pipefail would call it a failure
! grep -q '/$' <<< "$LISTING" || fail "la copie du contenu contient des dossiers : la remettre changerait leurs droits"
grep -q '^\./pages/accueil\.json$' <<< "$LISTING" || fail "la copie du contenu ne contient pas la page d'accueil"
grep -q '^\./evenements/' <<< "$LISTING" || fail "la copie du contenu ne contient pas les rendez-vous"
! grep -q '^\./medias/' <<< "$LISTING" || fail "la copie du contenu recopie toutes les images à chaque publication"
! grep -q '/\.' <<< "$LISTING" || fail "la copie du contenu contient des fichiers cachés (journal, demande de publication, dossier caché)"
grep -qF "sudo -u lefablab cat /srv/lefablab/contenu-historique/contenu-AAAAMMJJ-HHMMSS.tar.gz | sudo -u lefablab-web sh -c 'umask 027; tar -xzf - -C /srv/lefablab/contenu'" docs/guide-editeur.md \
  || fail "le guide ne donne plus la commande de retour en arrière essayée ici"
sed -i.bak 's/Zzenligne/Zzerreur/' "$CONTENT_DIR/pages/accueil.json" && rm "$CONTENT_DIR/pages/accueil.json.bak"
# From a root shell that hides new files from every other account (umask 077), as on a hardened server.
( umask 077; sudo -u "$BUILD_USER" cat "$SNAPSHOT" | sudo -u "$WEB_USER" sh -c 'umask 027; tar -xzf - -C "$0"' "$CONTENT_DIR" )
[[ "$(ls -l "$CONTENT_DIR/pages/accueil.json" | cut -c1-10)" == "-rw-r-----" ]] \
  || fail "contenu remis en place illisible pour le compte de fabrication : $(ls -l "$CONTENT_DIR/pages/accueil.json" | cut -c1-10)"
sudo -u "$WEB_USER" touch "$CONTENT_DIR/.a-publier"
publish
ok || fail "le contenu remis en place n'a pas été publié"
grep -q "Zzenligne" "$CONTENT_DIR/pages/accueil.json" || fail "la copie n'a pas remis le contenu d'avant l'erreur"
[[ ! -e "$CONTENT_DIR/.a-publier" ]] || fail "demande de publication du retour en arrière non soldée"
[[ "$(ls -ld "$CONTENT_DIR" | cut -c1-10)" == "drwxrws---" && "$(ls -ld "$CONTENT_DIR/evenements" | cut -c1-10)" == "drwxr-s---" ]] \
  || fail "droits des dossiers de contenu changés par le retour en arrière"

echo "→ Serveur qui ne peut plus refabriquer le site"
sed -i.bak 's/"node": ">=[0-9.]*"/"node": ">=99.0.0"/' "$HERE/source/package.json" && rm "$HERE/source/package.json.bak"
if ( editor_checks ) 2>/dev/null; then fail "l'installateur continue alors que le site ne peut plus être refabriqué"; fi

echo "✓ éditeur : contenu, comptes et réservations du serveur jamais remplacés, site refabriqué à partir d'eux, premier administrateur" \
  "invité par lien, publication refusée sans effet en ligne, réservations sauvegardées, aucun PHP dans le site"
