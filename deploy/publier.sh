#!/usr/bin/env bash
# Publication job of the online site editor. Run every minute by cron as the build user (never as root, never as
# the web user): when an editor has saved something, it copies the sources and the content into its own work
# folder, rebuilds the site there and puts it in place. A build that fails (a date or a link an editor broke)
# changes nothing online: the reason is written where the editor shows it, the details in WORK_DIR/.publication.log.
# Usage: publier.sh [--force | --jour]. --force: build now (the installer). --jour: the nightly rebuild (cron, just
# after midnight), so that the agenda and the "past" labels follow the date even when nobody publishes.
#
# Three accounts, three trees: SOURCE_DIR is root's (read here), CONTENT_DIR is the web user's (read here, plus
# the two hand-over files), WORK_DIR, SITE_DIR and HISTORY_DIR are the build user's. Nothing is ever written
# through a name the web user could have turned into a link.
set -uo pipefail
umask 022                          # the web server reads what this job writes
export ASTRO_TELEMETRY_DISABLED=1  # the build calls no outside service

SOURCE_DIR="${SOURCE_DIR:-/srv/lefablab/source}"       # site sources as delivered by the ZIP, read-only here
WORK_DIR="${WORK_DIR:-/srv/lefablab/fabrication}"      # this job's copy: sources, content, packages, build
CONTENT_DIR="${CONTENT_DIR:-/srv/lefablab/contenu}"    # content edited online, written by the web user
SITE_DIR="${SITE_DIR:-/srv/lefablab/site}"             # web root of lefablab.fr (static files only)
HISTORY_DIR="${HISTORY_DIR:-/srv/lefablab/contenu-historique}"
KEEP="${KEEP:-60}"                                      # content snapshots kept, six months at most
REQUEST="$CONTENT_DIR/.a-publier"
RESULT="${RESULT:-$CONTENT_DIR/.publication.json}"     # elsewhere for the installer's trial build only
export HOME="$WORK_DIR"                                 # npm's cache stays in the work folder

# Snapshots are kept six months at most (privacy policy): done every minute, not only when somebody publishes.
find "$HISTORY_DIR" -name 'contenu-*.tar.gz' -mtime +183 -delete 2>/dev/null
mode="${1:-}"
[[ -f "$REQUEST" || "$mode" == --force || "$mode" == --jour ]] || exit 0
# One publication at a time: mkdir is atomic everywhere; a lock older than 15 minutes is a crashed run.
LOCK="$WORK_DIR/.publication.lock"
find "$LOCK" -maxdepth 0 -mmin +15 -exec rmdir {} \; 2>/dev/null
mkdir "$LOCK" 2>/dev/null || exit 0
trap 'rmdir "$LOCK" 2>/dev/null' EXIT
# This run's own log (npm, Astro, a missing Node): replaced at each run, hidden from the copies below.
exec >"$WORK_DIR/.publication.log" 2>&1
date

stamp="$(cat "$REQUEST" 2>/dev/null)"
requested=0
[[ -f "$REQUEST" ]] && requested=1
cd "$WORK_DIR" || exit 1

finish() {  # finish <ok|erreur> <message>: writes the result, settles the request, ends the run
  # Written in the work folder, then moved: the move replaces whatever stands at that name, link included.
  # Without a working Node the result is still written, with a fixed message: never an earlier "ok" left in place.
  if ! PUB_ETAT="$1" PUB_MESSAGE="$2" node -e 'process.stdout.write(JSON.stringify({ etat: process.env.PUB_ETAT,
    date: new Date().toISOString(), message: process.env.PUB_MESSAGE }) + "\n")' > "$WORK_DIR/.resultat.tmp"; then
    printf '{"etat":"erreur","date":"%s","message":"%s"}\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
      "Node.js est introuvable ou en panne sur le serveur : prévenir l’administrateur du serveur." > "$WORK_DIR/.resultat.tmp"
  fi && mv -f "$WORK_DIR/.resultat.tmp" "$RESULT" || {
    # No result written (disk full?): the request stays, so the editor keeps waiting instead of showing an old state.
    echo "Résultat impossible à écrire dans $RESULT : la demande de publication reste en attente."
    exit 1
  }
  # A save made while this run was building keeps its request: the next run publishes it.
  [[ "$requested" == 1 && "$(cat "$REQUEST" 2>/dev/null)" == "$stamp" ]] && rm -f "$REQUEST"
  exit 0
}

# Snapshot of the content as it is about to be published: the way back after a wrong edit (docs/guide-editeur.md).
# Files only, listed by find: no folder entry, so putting a snapshot back never touches the rights of the content
# folders, and no exclusion pattern, which GNU tar and bsdtar do not read the same way. Nothing hidden, at any depth,
# and no image: sixty copies of every photo would fill the disk (the daily backup keeps them, LISEZMOI.txt). The
# nightly rebuild takes none when nobody saved anything: the content has not changed.
if [[ "$mode" != --jour || "$requested" == 1 ]]; then
  mkdir -p "$HISTORY_DIR" && (cd "$CONTENT_DIR" && find . -type f ! -path '*/.*' ! -path './medias/*' -print0 \
    | tar -czf "$HISTORY_DIR/contenu-$(date +%Y%m%d-%H%M%S).tar.gz" --null -T -) 2>/dev/null
  ls -1t "$HISTORY_DIR"/contenu-*.tar.gz 2>/dev/null | tail -n +"$((KEEP + 1))" | while IFS= read -r old; do rm -f "$old"; done
fi

# Sources as delivered, then the content. -rt, not -a: a symbolic link is never copied nor followed.
if ! rsync -rt --delete --exclude='/node_modules' --exclude='/contenu' --exclude='/dist' --exclude='/.*' "$SOURCE_DIR/" "$WORK_DIR/" \
  || ! rsync -rt --delete --exclude='.*' "$CONTENT_DIR/" "$WORK_DIR/contenu/"; then
  finish erreur "Les sources ou le contenu du site n’ont pas pu être lus : prévenir l’administrateur du serveur."
fi

# Packages: versions pinned by package-lock.json, fetched from the npm registry only when that file changed.
if ! cmp -s package-lock.json .paquets-installes; then
  rm -f .paquets-installes   # npm ci empties node_modules first: after a failed install, the next run installs again
  if ! npm ci --omit=dev --ignore-scripts --no-audit --no-fund; then
    finish erreur "Les paquets du site n’ont pas pu être installés (accès du serveur à registry.npmjs.org ?) : prévenir l’administrateur du serveur."
  fi
  cp package-lock.json .paquets-installes
fi

if log="$(TZ=Europe/Paris npx --no-install astro build 2>&1)"; then
  printf '%s\n' "$log"
  # Static files only: no PHP ever lands in the web root (contact.php and the editor are served from their own
  # folders, deploy/nginx-lefablab.conf), and one found there is removed. New files are renamed into place together
  # at the end and old ones deleted after: a visitor never gets a page whose styles are already gone.
  if rsync -a --delete --delete-excluded --delay-updates --delete-after --exclude='*.php' dist/ "$SITE_DIR/"; then finish ok ""; fi
  finish erreur "Le site a été fabriqué mais n’a pas pu être mis en place : prévenir l’administrateur du serveur."
fi
printf '%s\n' "$log"
# Keep what tells an editor what to fix: our own content messages, or Astro's, without colour codes, and without
# Astro's hints, stack and the server's paths (all in the log above).
clean="$(printf '%s\n' "$log" | sed -e 's/\x1b\[[0-9;]*m//g' -e "s#$WORK_DIR/##g")"
court() {
  sed -E -e '/^[[:space:]]*(Hint|Error reference|Location|Stack trace):/,$d' \
    -e 's/^\[InvalidContentEntryDataError\] ([^ ]+) → (.*) data does not match collection schema\.$/La fiche \1\/\2 est mal remplie :/' \
    | head -c 1500
}
message="$(printf '%s\n' "$clean" | grep -A8 -m1 -E 'Contenu invalide|Liens internes cassés|does not match collection schema|InvalidContentEntry' | court)"
[[ -n "$message" ]] || message="$(printf '%s\n' "$clean" | grep -A8 -m1 -F '[ERROR]' | court)"
[[ -n "$message" ]] || message="La fabrication du site a échoué : prévenir l’administrateur du serveur (détail dans fabrication/.publication.log)."
finish erreur "$message"
