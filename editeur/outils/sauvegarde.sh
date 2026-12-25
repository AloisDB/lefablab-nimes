#!/usr/bin/env bash
# Le FabLab de Nîmes — nightly backup of what exists nowhere else once the bureau edits the site online: the content
# (images, PDFs and the editors' journal included), the team accounts and the bookings (members, reservations). Run by
# root from /etc/cron.d/lefablab-sauvegarde (written by installer.sh); reads as the web user, so root never walks those
# trees. Everything it writes is readable by root only.
# Keeps KEEP_DAYS days in BACKUP_DIR and, when COPIE_DISTANTE is set, copies each backup there too (rsync over ssh):
# a copy on the same disk does not survive the disk. Restoring: LISEZMOI.txt, « Sauvegardes ».
set -euo pipefail
umask 077

CONTENT_DIR="${CONTENT_DIR:-/srv/lefablab/contenu}"
DATA_DIR="${DATA_DIR:-/srv/lefablab/editeur-donnees}"
BACKUP_DIR="${BACKUP_DIR:-/srv/lefablab/sauvegardes}"
WEB_USER="${WEB_USER:-lefablab-web}"
PHP="${PHP:-php}"
KEEP_DAYS="${KEEP_DAYS:-30}"
COPIE_DISTANTE="${COPIE_DISTANTE:-}"   # utilisateur@machine:/dossier/ ; empty: this server only

dest="$BACKUP_DIR/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$dest"
# An incomplete backup is removed, never kept next to the good ones.
trap '[[ $? == 0 ]] || rm -rf "$dest"' EXIT

# The periods the privacy page gives hold even when nobody saves for months (the editor purges only at a save): the
# journal, which names the members, keeps six months; the trash 30 days, by the date at the head of each name. A purge
# that fails is logged and the backup still runs.
sudo -u "$WEB_USER" bash -s -- "$CONTENT_DIR" <<'PURGE' || echo "$(date '+%F %T') ! purge du journal et de la corbeille impossible"
set -euo pipefail
cd "$1"
il_y_a() { date -d "$1 ago" "+$2" 2>/dev/null || date -v-"$3" "+$2"; }   # GNU date on the server, BSD date elsewhere
if [[ -s .journal ]]; then
  limite=$(il_y_a "6 months" %Y-%m-%dT%H:%M:%S 6m)
  exec 9>>.journal
  # The editor writes the journal under this same lock (LOCK_EX): a save at that minute waits and is kept.
  if command -v flock >/dev/null; then flock 9; fi
  awk -v l="$limite" 'substr($0, 1, 19) >= l' .journal > .journal.purge
  cat .journal.purge > .journal
  rm -f .journal.purge
  exec 9>&-
fi
limite=$(il_y_a "30 days" %Y%m%d-%H%M%S 30d)
for f in .corbeille/*; do
  n=${f##*/}
  if [[ -f $f && ${n:0:15} < $limite ]]; then rm -f -- "$f"; fi
done
PURGE

# Files only, links never followed: putting a backup back never changes the folders' rights (as the snapshots).
# Thumbnails stay out: the editor makes them again when missing.
sudo -u "$WEB_USER" bash -c 'set -o pipefail; cd "$1" && find . -type f ! -path "./.vignettes/*" -print0 | tar -czf - --null -T -' \
  bash "$CONTENT_DIR" > "$dest/contenu.tar.gz"
# The accounts only: sessions, login attempts and the device key are remade by the editor when missing.
if sudo -u "$WEB_USER" test -f "$DATA_DIR/comptes.json"; then
  sudo -u "$WEB_USER" cat "$DATA_DIR/comptes.json" > "$dest/comptes.json"
fi
# The bookings: a consistent copy made by SQLite itself, since the file alone may miss the latest ones, or hold half of
# one. The web user cannot write in BACKUP_DIR: the copy is made next to the database, read here, then removed.
# A copy that fails (damaged database) takes nothing else away: the rest of the night is kept, and the end is an error.
panne=0
if sudo -u "$WEB_USER" test -f "$DATA_DIR/reservations.sqlite"; then
  copie="$DATA_DIR/reservations-copie.sqlite"
  if ! { sudo -u "$WEB_USER" rm -f "$copie" \
    && sudo -u "$WEB_USER" "$PHP" "$(dirname "$0")/../bin/reservations.php" copier "$copie" \
    && sudo -u "$WEB_USER" cat "$copie" > "$dest/reservations.sqlite"; }; then   # first rm: left by an interrupted night
    panne=1
    rm -f "$dest/reservations.sqlite"
    echo "$(date '+%F %T') ! réservations NON sauvegardées cette nuit (raison ci-dessus) ; le contenu et les comptes le sont"
  fi
  sudo -u "$WEB_USER" rm -f "$copie" || true
fi
# Read back before anything older goes: a broken archive never replaces good ones.
tar -tzf "$dest/contenu.tar.gz" >/dev/null
trap - EXIT   # complete: kept here even if the copy off this server fails below (the log says so)

# A night without the bookings erases nothing older: it may be the last good copy of them.
# Gone at the KEEP_DAYS-th night (find -mtime would wait one more day); three hours spare for a slow night or the clock change.
((panne)) || find "$BACKUP_DIR" -mindepth 1 -maxdepth 1 -type d -name '20*' -mmin +"$(((KEEP_DAYS * 24 - 3) * 60))" -exec rm -rf {} +
[[ -z "$COPIE_DISTANTE" ]] || rsync -a -e "ssh -o BatchMode=yes" "$dest" "$COPIE_DISTANTE"
echo "$(date '+%F %T') sauvegarde $dest : $(du -sh "$dest" | cut -f1)${COPIE_DISTANTE:+, copiée vers $COPIE_DISTANTE}"
exit "$panne"
