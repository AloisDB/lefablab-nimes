#!/usr/bin/env bash
# Le FabLab de Nîmes — installs or updates the site lefablab.fr, its online editor (/admin/) and the members' bookings
# (/reserver/) from the delivery ZIP.
# On the server, from the unzipped folder:
#   sudo bash installer.sh --admin=<id>   first install: <id> names the editor's first administrator account
#   sudo bash installer.sh                every update
#   sudo bash installer.sh --remplacer=pages/accueil.json   … taking the ZIP's version of a file changed online too
# The site's content lives in CONTENT_DIR, edited online at /admin/ with the editor's own accounts. A dedicated user
# rebuilds the site in WORK_DIR, from SOURCE_DIR and that content, each time an editor publishes (deploy/publier.sh,
# run by cron). Once editors work online, what they changed stays: an update brings new code, and new content only
# where nobody touched it. The accounts and the bookings (DATA_DIR) are never touched. Three accounts, three trees: once the content is the web user's and the site the build user's, root
# no longer writes, changes rights or walks in them.
# No password is ever created here: the first administrator gets a one-time link and chooses it.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
SITE_DIR="${SITE_DIR:-/srv/lefablab/site}"              # web root of lefablab.fr: static files only
SOURCE_DIR="${SOURCE_DIR:-/srv/lefablab/source}"        # site sources as delivered (root's); contact.php is served from here
WORK_DIR="${WORK_DIR:-/srv/lefablab/fabrication}"       # the build user's copy: sources, content, packages, build
CONTENT_DIR="${CONTENT_DIR:-/srv/lefablab/contenu}"     # content edited online: never replaced by a ZIP
HISTORY_DIR="${HISTORY_DIR:-/srv/lefablab/contenu-historique}"  # one content snapshot per publication
EDITEUR_DIR="${EDITEUR_DIR:-/srv/lefablab/editeur}"     # their code (root's): /admin/ from public/, /reserver/ from membres/
DATA_DIR="${DATA_DIR:-/srv/lefablab/editeur-donnees}"   # accounts, sessions and bookings (reservations.sqlite): the web user's only
TMP_DIR="${TMP_DIR:-/srv/lefablab/tmp}"                 # PHP's temporary files, the contact form's counters: the web user's only
LIVE_MARK="${LIVE_MARK:-$(dirname "$CONTENT_DIR")/.editeur-en-service}"  # root's: editors work online from here on
WEB_USER="${WEB_USER:-lefablab-web}"                    # the FabLab's own PHP-FPM pool (serveur/php-fpm-lefablab.conf)
BUILD_USER="${BUILD_USER:-lefablab}"                    # rebuilds the site: neither root nor the web user
CRON_SITE="${CRON_SITE:-/etc/cron.d/lefablab-site}"
CRON_RESA="${CRON_RESA:-/etc/cron.d/lefablab-reservations}"
CRON_BACKUP="${CRON_BACKUP:-/etc/cron.d/lefablab-sauvegarde}"
BACKUP_DIR="${BACKUP_DIR:-/srv/lefablab/sauvegardes}"   # daily backups (root's): content, images, team accounts, bookings
NGINX_SITES="${NGINX_SITES:-/etc/nginx/sites-enabled}"  # where nginx reads serveur/nginx-lefablab.conf, copied by hand
LOG_DIR="${LOG_DIR:-/var/log/nginx/lefablab}"           # nginx's logs of this site, rotated by LOGROTATE
PHP_LOG="${PHP_LOG:-/var/log/lefablab/php.log}"         # PHP's messages (serveur/php-fpm-lefablab.conf), rotated too
LOGROTATE="${LOGROTATE:-/etc/logrotate.d/lefablab}"
MSMTP_CONF="${MSMTP_CONF:-/etc/lefablab/msmtprc}"       # mail account of the site and the bookings (LISEZMOI.txt, étape 4)
SITE_URL="${SITE_URL:-https://lefablab.fr}"
[[ -z "${NODE_BIN:-}" ]] || PATH="$NODE_BIN:$PATH"      # folder of node and npm, when sudo's PATH does not hold it
PHP="${PHP:-php}"
REMPLACER=""  # content files whose ZIP version wins over a change made online, one per line
ADMIN_ID=""  # no default: anyone could lock a well-known « admin » out with wrong passwords

fail() { echo "✗ $*" >&2; exit 1; }

for arg in "$@"; do
  case "$arg" in
    --admin=*) ADMIN_ID="${arg#--admin=}" ;;
    --remplacer=*)
      [[ "${arg#*=}" =~ ^([a-z]+/)?[A-Za-z0-9_-][A-Za-z0-9._-]*$ && -f "$HERE/source/contenu/${arg#*=}" ]] \
        || fail "--remplacer : fichier de contenu absent de ce ZIP (exemple : --remplacer=pages/accueil.json). Rien n'a été modifié."
      REMPLACER+="${arg#*=}"$'\n' ;;
    *) fail "Option inconnue : $arg (usage : sudo bash installer.sh [--admin=<identifiant>] [--remplacer=<fichier>])" ;;
  esac
done
[[ -z "$ADMIN_ID" || "$ADMIN_ID" =~ ^[a-z0-9][a-z0-9._-]{0,39}$ ]] \
  || fail "--admin : 1 à 40 caractères, lettres minuscules sans accent, chiffres, points et tirets."

[[ $EUID -eq 0 ]] || fail "Lancer avec sudo : sudo bash installer.sh"
[[ -n "$ADMIN_ID" || -s "$DATA_DIR/comptes.json" ]] \
  || fail "Première installation : nommer le premier compte administrateur de l'éditeur, par exemple sudo bash installer.sh --admin=prenom.nom. Rien n'a été modifié."
for d in site source editeur; do [[ -d "$HERE/$d" ]] || fail "Dossier $d/ absent : décompresser tout le ZIP."; done
command -v rsync >/dev/null || fail "rsync est requis (apt install rsync)."
"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' 2>/dev/null \
  || fail "L'éditeur et le formulaire de contact demandent PHP 8.2 ou plus récent ($PHP -v)."
# Debian's and Ubuntu's package for each, at the version of the PHP found here (php8.3-sqlite3).
missing="$("$PHP" -r '$paquets = ["gd" => "gd", "mbstring" => "mbstring", "pdo_sqlite" => "sqlite3", "exif" => "common",
  "fileinfo" => "common", "posix" => "common"];
  $manque = array_filter($paquets, fn($e) => !extension_loaded($e), ARRAY_FILTER_USE_KEY);
  foreach (array_unique($manque) as $p) echo " php", PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION, "-", $p;')"
[[ -z "$missing" ]] || fail "Extensions PHP manquantes : sudo apt install$missing, puis redémarrer PHP-FPM. Rien n'a été modifié."
# The site's own PHP account: other sites of the same server neither read its accounts nor its content,
# once their own pool no longer runs as www-data, which can reach this pool's socket (LISEZMOI.txt, annexe C).
id "$WEB_USER" >/dev/null 2>&1 \
  || useradd --system --user-group --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin "$WEB_USER"

# --- site editor: begin (scripts/test-editeur.sh runs these functions on a scratch folder) ---
as_build() { sudo -u "$BUILD_USER" env PATH="$PATH" "$@"; }
as_web() { sudo -u "$WEB_USER" "$PHP" "$@"; }

# EDITOR=1 when this server can rebuild the site (Node recent enough). LIVE=1 when editors already work online:
# from then on the site online is made from the server's content, and nothing here may replace either.
editor_checks() {
  NODE_MIN="$(sed -n 's/.*"node": *">=\([0-9.]*\)".*/\1/p' "$HERE/source/package.json")"
  [[ -n "$NODE_MIN" ]] || fail "Version de Node requise introuvable dans source/package.json."
  EDITOR=0
  LIVE=0
  if command -v node >/dev/null && command -v npm >/dev/null \
    && [[ "$(printf '%s\n' "$NODE_MIN" "$(node -p process.versions.node)" | sort -V | head -n1)" == "$NODE_MIN" ]]; then
    EDITOR=1
  fi
  if [[ -f "$LIVE_MARK" ]]; then LIVE=1; fi
  # Without the marker a run starts over as a first installation, which copies the ZIP's content over the server's:
  # content already there is never replaced on that guess.
  [[ "$LIVE" == 1 || -z "$(ls -A "$CONTENT_DIR" 2>/dev/null)" ]] \
    || fail "Le contenu modifié en ligne est déjà sur ce serveur ($CONTENT_DIR), mais le repère $LIVE_MARK manque : l'installateur le remplacerait par celui du ZIP. Si l'éditeur est en service, recréer le repère (sudo touch $LIVE_MARK) ; si une première installation s'est interrompue, vider ce dossier. Puis relancer. Rien n'a été modifié."
  [[ "$LIVE" == 0 || "$EDITOR" == 1 ]] || fail "L'éditeur du site est en service : il faut Node $NODE_MIN ou plus pour refabriquer le site (NODE_BIN=/dossier/de/node/bin si sudo ne le trouve pas). Rien n'a été modifié."
  # An update publishes the « Réserver » buttons: with a configuration from before the bookings, all would lead to 404.
  [[ "$LIVE" == 0 ]] || ! nginx_outdated \
    || fail "La configuration nginx en place date d'avant les réservations : les boutons « Réserver » du site mèneraient à une page introuvable. Copier d'abord la nouvelle (LISEZMOI.txt, étape 3 B), sans effet sur le site en place, puis relancer. Rien n'a été modifié."
}
# Our configuration is copied by hand: is the one in place from before the bookings? None yet is not an old one.
nginx_outdated() { grep -qsF 'lefablab.sock' "$NGINX_SITES"/* && ! grep -qsF 'location ^~ /reserver/' "$NGINX_SITES"/*; }

install_site() {
  echo "→ Site public : $SITE_DIR"
  mkdir -p "$SITE_DIR"
  if [[ "$LIVE" == 1 ]]; then
    echo "  Éditeur en service : le site sera refabriqué plus bas avec le contenu du serveur."
    return
  fi
  # --delete removes pages that no longer exist; static files only (the PHP is served from its own folders). New
  # files are renamed into place together at the end, old ones deleted after (as publier.sh does).
  rsync -a --delete --delete-excluded --delay-updates --delete-after --exclude='*.php' "$HERE/site/" "$SITE_DIR/"
}

lock_site() {  # the lock of publier.sh: no publication while the sources change
  local tries=0
  until mkdir "$LOCK" 2>/dev/null; do
    (( ++tries < 150 )) || fail "Une publication du site est en cours depuis plus de 5 minutes : relancer l'installateur un peu plus tard."
    sleep 2
  done
  trap 'rmdir "$LOCK" 2>/dev/null || true' EXIT
}
unlock_site() { rmdir "$LOCK" 2>/dev/null || true; trap - EXIT; }

# Sources as delivered, every time: the build user reads them, and the contact form is served from them.
install_sources() {
  echo "→ Sources du site et formulaire de contact : $SOURCE_DIR"
  mkdir -p "$SOURCE_DIR"
  MAJ_DIR="$SOURCE_DIR.maj-contenu"
  MAJ_MARK="$SOURCE_DIR.maj-en-cours"   # there from the start of an update until it is applied or undone
  LOCK="$WORK_DIR/.publication.lock"
  if [[ -d "$WORK_DIR" ]]; then lock_site; fi
  if [[ -e "$MAJ_MARK" ]]; then
    # The last update stopped halfway (power cut, Ctrl-C): SOURCE_DIR may be the new version already. The one before
    # is still in .precedent; the content goes back to what it was, then this update starts over.
    echo "  La mise à jour précédente s'est interrompue : reprise depuis le début."
    if [[ -d "$MAJ_DIR/apres" ]]; then restore_content; fi
  elif [[ "$LIVE" == 1 ]]; then
    # The version running now, put back by install_editor if this update cannot build the site.
    rsync -a --delete "$SOURCE_DIR/" "$SOURCE_DIR.precedent/"
    rm -rf "$MAJ_DIR"
    : > "$MAJ_MARK"
  fi
  rsync -a --delete "$HERE/source/" "$SOURCE_DIR/"
  chown -R 0:0 "$SOURCE_DIR"
  chmod -R u=rwX,go=rX "$SOURCE_DIR"
  if [[ -d "$WORK_DIR" ]]; then unlock_site; fi
}

# Writes standard input over a content file, as the web user (the content's owner), in one move.
put_content() {
  sudo -u "$WEB_USER" sh -c 'umask 027; d="$(dirname "$1")"; mkdir -p "$d" && cat > "$d/.maj" && mv -f "$d/.maj" "$1"' \
    sh "$CONTENT_DIR/$1"
}
online() { sudo -u "$WEB_USER" test -e "$CONTENT_DIR/$1"; }
# Is a file online the same as this copy of it in MAJ_DIR (avant or apres)?
online_is() { sudo -u "$WEB_USER" cat "$CONTENT_DIR/$2" 2>/dev/null | cmp -s - "$MAJ_DIR/$1/$2"; }

# One file present online and changed by the ZIP: avant/ as it is, apres/ merged, gardes the fields kept as online.
merge_content() {
  sudo -u "$WEB_USER" cat "$CONTENT_DIR/$1" > "$MAJ_DIR/avant/$1"
  as_web "$SOURCE_DIR/deploy/fusion-contenu.php" "$SOURCE_DIR.precedent/contenu/$1" "$SOURCE_DIR/contenu/$1" "$CONTENT_DIR/$1" \
    > "$MAJ_DIR/apres/$1" 2> "$MAJ_DIR/gardes" || fail "Contenu illisible : $CONTENT_DIR/$1 ($(head -n1 "$MAJ_DIR/gardes"))"
}

# An update's content: what the bureau has not touched since the last delivery ($SOURCE_DIR.precedent) follows the ZIP,
# what it changed or deleted stays (fusion-contenu.php), unless --remplacer names the file. Written by the web user.
# MAJ_DIR (root's) keeps each file as it was (avant/) and as written (apres/), for restore_content and for a regret.
update_content() {
  local avant="$SOURCE_DIR.precedent/contenu" neuf="$SOURCE_DIR/contenu" name media changed=0 kept="" options=""
  rm -rf "$MAJ_DIR"
  mkdir -p "$MAJ_DIR"
  chmod 0700 "$MAJ_DIR"
  while IFS= read -r name <&3; do
    mkdir -p "$MAJ_DIR/avant/$(dirname "$name")" "$MAJ_DIR/apres/$(dirname "$name")"
    if ! online "$name"; then
      case "$name" in
        medias/*) continue ;;                      # only with a file that shows it, below
        pages/* | reglages/*) ;;                   # always needed by the code, as the files of the first level
        */*) [[ ! -f "$avant/$name" ]] || continue ;;  # already delivered, so deleted online: stays deleted
      esac
      cp "$neuf/$name" "$MAJ_DIR/apres/$name"
    elif [[ $'\n'"${REMPLACER:-}" == *$'\n'"$name"$'\n'* ]]; then
      sudo -u "$WEB_USER" cat "$CONTENT_DIR/$name" > "$MAJ_DIR/avant/$name"
      cp "$neuf/$name" "$MAJ_DIR/apres/$name"
    else
      if cmp -s "$avant/$name" "$neuf/$name"; then continue; fi   # nothing new in this ZIP
      merge_content "$name"
      online_is avant "$name" || merge_content "$name"   # saved by an editor in the meantime: with that save
      if [[ -s "$MAJ_DIR/gardes" ]]; then
        kept+="    $name ($(paste -sd, "$MAJ_DIR/gardes" | sed 's/,/, /g'))"$'\n'
        options+=" --remplacer=$name"
      fi
    fi
    if [[ -f "$MAJ_DIR/avant/$name" ]] && cmp -s "$MAJ_DIR/avant/$name" "$MAJ_DIR/apres/$name"; then
      rm "$MAJ_DIR/apres/$name" "$MAJ_DIR/avant/$name"   # in this order: apres alone would mean a file to take away
      continue
    fi
    put_content "$name" < "$MAJ_DIR/apres/$name"
    changed=$((changed + 1))
    # With the images and PDFs that file shows (a PDF is published at /documents/<name>.pdf), when missing; never
    # the rest of the ZIP's medias: the bureau may have removed them on purpose.
    case "$name" in medias/*) continue ;; esac
    for media in $(grep -oE '(medias|/documents)/[A-Za-z0-9._-]+' "$MAJ_DIR/apres/$name" | sed 's#^/documents/#medias/#' | sort -u); do
      if [[ ! -f "$neuf/$media" ]] || online "$media"; then continue; fi
      mkdir -p "$MAJ_DIR/apres/medias"
      cp "$neuf/$media" "$MAJ_DIR/apres/$media"
      put_content "$media" < "$neuf/$media"
    done
  done 3< <(cd "$neuf" && find . -type f ! -name '.*' | sed 's#^\./##' | sort)
  echo "  Contenu : $changed fichier(s) mis à jour (versions d'avant dans $MAJ_DIR/avant)."
  if [[ -n "$kept" ]]; then
    echo "! Modifié en ligne et dans ce ZIP : la version en ligne est gardée (entre parenthèses, les champs concernés)."
    printf '%s' "$kept"
    echo "  Pour prendre la version du ZIP à la place (retirer les fichiers à garder) :"
    echo "  sudo bash installer.sh$options"
  fi
}

# The content as it was before update_content; what somebody saved online meanwhile stays.
restore_content() {
  local name
  while IFS= read -r name <&3; do
    online_is apres "$name" || continue
    if [[ -f "$MAJ_DIR/avant/$name" ]]; then
      put_content "$name" < "$MAJ_DIR/avant/$name"
    else
      sudo -u "$WEB_USER" rm -f "$CONTENT_DIR/$name"
    fi
  done 3< <(cd "$MAJ_DIR/apres" && find . -type f | sed 's#^\./##')
}

install_editor() {
  if [[ "$EDITOR" == 0 ]]; then
    echo "! Éditeur du site et réservations inactifs : il faut Node $NODE_MIN ou plus sur ce serveur"
    echo "  (NODE_BIN=/dossier/de/node/bin si sudo ne le trouve pas). Le site est en place, sans /admin/ ni /reserver/ :"
    echo "  relancer l'installateur une fois Node installé, avant la bascule."
    return
  fi
  echo "→ Publication du site : contenu $CONTENT_DIR"
  id "$BUILD_USER" >/dev/null 2>&1 \
    || useradd --system --user-group --home-dir "$WORK_DIR" --no-create-home --shell /usr/sbin/nologin "$BUILD_USER"
  local group file name
  group="$(id -gn "$BUILD_USER")"
  mkdir -p "$WORK_DIR" "$HISTORY_DIR"
  # The two folders themselves, by name (their parent is root's): never a walk inside what the build user owns.
  chown "$BUILD_USER":"$group" "$WORK_DIR" "$HISTORY_DIR"
  chmod 0750 "$HISTORY_DIR"

  if [[ "$LIVE" == 0 ]]; then
    # First time: before anything is handed over or switched on, the server proves it can build the site. The
    # build user makes it in its own folder, from the sources and the content as delivered. If it cannot (no
    # access to the npm registry, say), the site stays the ZIP's ready-made pages, the editor stays off, every
    # tree but the build user's two is still root's, and the next run of this installer starts again from here.
    echo "  Essai de fabrication du site (une à deux minutes quand les paquets sont à télécharger)"
    as_build rm -f "$WORK_DIR/essai.json"
    # The trial's site, snapshot and result stay in the work folder, which the next publication clears of them.
    as_build env SOURCE_DIR="$SOURCE_DIR" WORK_DIR="$WORK_DIR" CONTENT_DIR="$SOURCE_DIR/contenu" SITE_DIR="$WORK_DIR/essai" \
      HISTORY_DIR="$WORK_DIR/essai-historique" RESULT="$WORK_DIR/essai.json" bash "$SOURCE_DIR/deploy/publier.sh" --force || true
    if ! as_build grep -q '"etat":"ok"' "$WORK_DIR/essai.json" 2>/dev/null; then
      echo "! Éditeur du site et réservations inactifs : ce serveur n'a pas réussi à fabriquer le site. Raison :"
      as_build cat "$WORK_DIR/essai.json" 2>/dev/null || echo "  (aucun résultat écrit par deploy/publier.sh)"
      echo "  Détails : $WORK_DIR/.publication.log"
      echo "  Le site (les pages du ZIP) est en place, sans /admin/ ni /reserver/ : corriger, puis relancer"
      echo "  l'installateur, avant la bascule."
      return
    fi
    # The starting content is put in place and its rights are set while the tree is still root's.
    # The web user (the editor) will write it; the build user reads it through its group and, in the folder
    # itself, removes the publication request and writes the result; nobody else gets in. Then the content is
    # handed to the web user and the site to the build user, and the marker says so for every later run.
    mkdir -p "$CONTENT_DIR"
    rsync -a "$HERE/source/contenu/" "$CONTENT_DIR/"
    chmod -R u=rwX,g=rX,o= "$CONTENT_DIR"
    find "$CONTENT_DIR" -type d -exec chmod g+s {} +
    chmod g+w "$CONTENT_DIR"
    chown -R "$WEB_USER":"$group" "$CONTENT_DIR"
    chown -R "$BUILD_USER":"$group" "$SITE_DIR"
    : > "$LIVE_MARK"
  else
    update_content
  fi

  cat > "$CRON_SITE" <<CRON
# Le FabLab de Nîmes: publishes the site when an editor has saved a change (written by installer.sh).
PATH=$(dirname "$(command -v node)"):/usr/local/bin:/usr/bin:/bin
SOURCE_DIR=$SOURCE_DIR
WORK_DIR=$WORK_DIR
CONTENT_DIR=$CONTENT_DIR
SITE_DIR=$SITE_DIR
HISTORY_DIR=$HISTORY_DIR
* * * * * $BUILD_USER bash $SOURCE_DIR/deploy/publier.sh >/dev/null 2>&1
# Just after midnight (server time; 1 or 2 a.m. in Nîmes on a UTC server): the agenda follows the date.
7 0 * * * $BUILD_USER bash $SOURCE_DIR/deploy/publier.sh --jour >/dev/null 2>&1
CRON
  chmod 0644 "$CRON_SITE"

  echo "  Fabrication du site avec le contenu du serveur (une à deux minutes quand les paquets sont à télécharger)"
  local built=1   # publier.sh ends in error when it could not even write its result: the one read below is then old
  as_build env SOURCE_DIR="$SOURCE_DIR" WORK_DIR="$WORK_DIR" CONTENT_DIR="$CONTENT_DIR" SITE_DIR="$SITE_DIR" \
    HISTORY_DIR="$HISTORY_DIR" bash "$SOURCE_DIR/deploy/publier.sh" --force || built=0
  LOCK="$WORK_DIR/.publication.lock"
  lock_site   # cron may have started a publication at the same moment: wait for it before reading the result
  unlock_site
  if [[ "$built" == 1 ]] && grep -q '"etat":"ok"' "$CONTENT_DIR/.publication.json" 2>/dev/null; then
    rm -f "$MAJ_MARK"
    echo "  Site publié."
  else
    echo "! Le site n'a pas pu être refabriqué : la version en ligne n'a pas changé. Raison :"
    if [[ "$built" == 1 ]]; then
      cat "$CONTENT_DIR/.publication.json" 2>/dev/null || echo "  (aucun résultat écrit par deploy/publier.sh)"
    else
      tail -n 1 "$WORK_DIR/.publication.log" 2>/dev/null || true
    fi
    echo "  Détails : $WORK_DIR/.publication.log"
    if [[ "$LIVE" == 1 ]]; then
      # An update stops here, before the new editor. The publication job and the contact form run from SOURCE_DIR:
      # the previous version goes back first, then the site is rebuilt with it (state shown in the editor, waiting
      # request served).
      lock_site
      restore_content
      rsync -a --delete "$SOURCE_DIR.precedent/" "$SOURCE_DIR/"
      rm -f "$MAJ_MARK"
      unlock_site
      as_build env SOURCE_DIR="$SOURCE_DIR" WORK_DIR="$WORK_DIR" CONTENT_DIR="$CONTENT_DIR" SITE_DIR="$SITE_DIR" \
        HISTORY_DIR="$HISTORY_DIR" bash "$SOURCE_DIR/deploy/publier.sh" --force || true
      fail "Mise à jour non appliquée : la version précédente et son contenu sont remis en place. Si la raison ci-dessus désigne une fiche ou une page, la faire corriger dans l'éditeur, ou prendre celle du ZIP (--remplacer=pages/accueil.json, par exemple), puis relancer cet installateur."
    fi
  fi
}

# The code of the editor and of the bookings (root's, read by the web user), where it finds the content, its accounts,
# its database and the published site, and the bookings' upkeep.
install_php() {
  echo "→ Éditeur en ligne : $SITE_URL/admin/ ; réservations : $SITE_URL/reserver/ (code $EDITEUR_DIR, données $DATA_DIR)"
  local chemin
  for chemin in "$CONTENT_DIR" "$DATA_DIR" "$SITE_DIR"; do   # written into PHP below: plain absolute paths only
    [[ "$chemin" =~ ^/[A-Za-z0-9._/-]+$ ]] || fail "Chemin refusé pour l'éditeur : $chemin"
  done
  # Both are emptied of what the ZIP does not hold, and served: the accounts and the bookings never live there.
  [[ "$DATA_DIR/" != "$SITE_DIR/"* && "$DATA_DIR/" != "$EDITEUR_DIR/"* ]] || fail "DATA_DIR refusé, dans un dossier du site : $DATA_DIR"
  [[ "$SITE_URL" =~ ^https?://[A-Za-z0-9.-]+(:[0-9]+)?$ ]] || fail "SITE_URL refusée : $SITE_URL"
  mkdir -p "$EDITEUR_DIR" "$DATA_DIR"
  rsync -a --delete --exclude='/config.local.php' "$HERE/editeur/" "$EDITEUR_DIR/"
  cat > "$EDITEUR_DIR/config.local.php.new" <<PHP
<?php
// Written by installer.sh: the content edited online, the accounts, sessions and bookings, the published site.
return [
    'CONTENT_DIR' => '$CONTENT_DIR',
    'DATA_DIR' => '$DATA_DIR',
    'SITE_DIR' => '$SITE_DIR',
    'SITE_URL' => '$SITE_URL',
    'EDITEUR_URL' => '$SITE_URL/admin/',
];
PHP
  "$PHP" -l "$EDITEUR_DIR/config.local.php.new" >/dev/null || fail "Réglages de l'éditeur invalides."
  mv -f "$EDITEUR_DIR/config.local.php.new" "$EDITEUR_DIR/config.local.php"
  chown -R 0:0 "$EDITEUR_DIR"
  chmod -R u=rwX,go=rX "$EDITEUR_DIR"
  # The folder itself, by name: what the web user wrote inside stays as it is.
  chown "$WEB_USER": "$DATA_DIR"
  chmod 0700 "$DATA_DIR"
  # In a file of its own, written once the code is in place: an update that fails leaves the one before running. The
  # command line does not read the PHP pool's settings: its mail account is given here.
  cat > "$CRON_RESA" <<CRON
# Le FabLab de Nîmes: bookings, every two minutes: the agenda's sessions, the waiting e-mails, the data past its time
# (written by installer.sh). Silent when all is well, else in the system's journal: journalctl -t lefablab-reservations
*/2 * * * * $WEB_USER $PHP -d sendmail_path="/usr/bin/msmtp -C $MSMTP_CONF -t -i" $EDITEUR_DIR/bin/reservations.php entretien 2>&1 | logger -t lefablab-reservations
CRON
  chmod 0644 "$CRON_RESA"
}

# Only while the editor has no account at all: a one-time link for the first administrator, who chooses the password.
first_admin() {
  local liste
  liste="$(as_web "$EDITEUR_DIR/bin/compte.php" liste)" \
    || fail "Comptes de l'éditeur illisibles ($DATA_DIR/comptes.json) : aucun compte n'a été créé."
  if [[ -n "$liste" ]]; then
    echo "  Comptes de l'éditeur : $(printf '%s\n' "$liste" | wc -l | tr -d ' '), inchangés (à gérer sur $SITE_URL/admin/comptes.php)."
    return
  fi
  [[ -n "$ADMIN_ID" ]] || fail "L'éditeur n'a aucun compte : relancer avec --admin=<identifiant> pour créer le premier administrateur."
  echo "→ Premier compte administrateur de l'éditeur : « $ADMIN_ID »"
  as_web "$EDITEUR_DIR/bin/compte.php" inviter "$ADMIN_ID" "$ADMIN_ID" admin
  echo "  Ouvrir ce lien pour choisir le mot de passe (12 caractères au moins), puis inviter les autres membres"
  echo "  depuis « Comptes ». Lien perdu ou expiré (relancer l'installateur n'en donne pas d'autre) :"
  echo "  sudo -u $WEB_USER $PHP $EDITEUR_DIR/bin/compte.php inviter $ADMIN_ID"
}

installation() {
  editor_checks
  install_site
  install_sources
  install_editor
  if [[ -f "$LIVE_MARK" ]]; then
    install_php
    first_admin
  fi
}
# --- site editor: end ---

# What only a real server has, outside the editor's block: log rotation, the daily backup, the mail transport.
server_setup() {
  # nginx's logs of this site (serveur/nginx-lefablab.conf): six months, then deleted, as the privacy page says.
  # ifempty: logrotate only looks at the age of the old copies on a day it rotates, a quiet one included.
  # nginx's workers (www-data) reopen the logs after each rotation, so they enter; nobody else does: the first log,
  # made by nginx before any rotation, is 0644.
  install -d -m 0750 -o root -g www-data "$LOG_DIR"
  cat > "$LOGROTATE" <<ROTATE
# Le FabLab de Nîmes: the logs of lefablab.fr, kept six months (privacy page). Written by installer.sh.
$LOG_DIR/*.log {
	daily
	rotate 183
	maxage 183
	missingok
	ifempty
	compress
	delaycompress
	create 0640 www-data adm
	sharedscripts
	postrotate
		invoke-rc.d nginx rotate >/dev/null 2>&1
	endscript
}
# PHP's messages for the site, the editor and the bookings: PHP opens the file again at each message.
$PHP_LOG {
	daily
	rotate 183
	maxage 183
	missingok
	ifempty
	compress
	delaycompress
	create 0640 $WEB_USER adm
}
ROTATE
  chmod 0644 "$LOGROTATE"
  # That log and the pool's temporary folder (serveur/php-fpm-lefablab.conf): an update never empties the log.
  install -d -m 0755 -o root -g root "$(dirname "$PHP_LOG")"
  [[ -e "$PHP_LOG" ]] || install -m 0640 -o "$WEB_USER" -g adm /dev/null "$PHP_LOG"
  install -d -m 0700 -o "$WEB_USER" "$TMP_DIR"

  if [[ -f "$LIVE_MARK" ]]; then
    # Once editors work online, their content, the accounts and the bookings exist nowhere else: one backup a night,
    # kept 30 days.
    # The off-server copy the administrator sets (COPIE_DISTANTE) survives every update.
    local distant
    distant="$(sed -n 's/^COPIE_DISTANTE *= *//p' "$CRON_BACKUP" 2>/dev/null | head -n1 | tr -d "\"'" || true)"  # none yet: first run
    install -d -m 0700 -o root -g root "$BACKUP_DIR"
    cat > "$CRON_BACKUP" <<CRON
# Le FabLab de Nîmes: nightly backup of the content, the team accounts and the bookings (written by installer.sh).
# COPIE_DISTANTE=utilisateur@machine:/dossier/ also copies each backup off this server (LISEZMOI.txt, Sauvegardes).
CONTENT_DIR=$CONTENT_DIR
DATA_DIR=$DATA_DIR
BACKUP_DIR=$BACKUP_DIR
WEB_USER=$WEB_USER
PHP=$PHP
COPIE_DISTANTE="$distant"
40 3 * * * root bash $EDITEUR_DIR/outils/sauvegarde.sh >>/var/log/lefablab-sauvegarde.log 2>&1
CRON
    chmod 0644 "$CRON_BACKUP"
  fi

  # The contact form and the bookings send through msmtp with the FabLab's own account, never another site's.
  if ! command -v msmtp >/dev/null \
    || ! sudo -u "$WEB_USER" msmtp -C "$MSMTP_CONF" --pretend </dev/null >/dev/null 2>&1; then
    echo "! E-mails : ceux du formulaire de contact et des réservations ne partiront pas tant que msmtp et $MSMTP_CONF"
    echo "  ne sont pas en place (LISEZMOI.txt, étape 4). Sans eux, aucun membre ne peut ouvrir de compte."
  fi
  # Copied by hand, as nginx's: a pool from an earlier delivery has no log of its own, and nginx no longer keeps its messages.
  if ! grep -qsF "error_log] = $PHP_LOG" /etc/php/*/fpm/pool.d/lefablab.conf; then
    echo "! PHP-FPM : le pool du FabLab n'est pas en place, ou pas à jour (serveur/php-fpm-lefablab.conf, LISEZMOI.txt, étape 3 A)."
  fi
  if ! grep -qsF 'location ^~ /reserver/' "$NGINX_SITES"/*; then
    echo "! nginx : la configuration du site n'est pas en place (serveur/nginx-lefablab.conf, LISEZMOI.txt, étape 3 B)."
  fi
  # The FabLab's socket is www-data's, for nginx: any PHP that still runs as www-data can reach it.
  if grep -qsE '^[[:space:]]*user[[:space:]]*=[[:space:]]*www-data[[:space:]]*$' /etc/php/*/fpm/pool.d/*.conf; then
    echo "! PHP-FPM : un autre pool tourne encore sous www-data et peut joindre celui du"
    echo "  FabLab : lui donner son propre compte (LISEZMOI.txt, annexe C)."
  fi
}

installation
server_setup
echo "✓ Site installé : $SITE_URL"
if [[ -f "$LIVE_MARK" ]]; then
  echo "  Éditeur : $SITE_URL/admin/ (guide : GUIDE-EDITEUR.md). Réservations : $SITE_URL/reserver/ (équipe : $SITE_URL/admin/reservations/, guide : GUIDE-RESERVATIONS.md)."
else
  echo "! Éditeur et réservations pas encore installés (raison plus haut) : relancer l'installateur avant la bascule."
fi
echo "  Première fois : LISEZMOI.txt, étapes 3 à 6 (PHP-FPM et nginx, e-mails, vérifications, puis la bascule)."
