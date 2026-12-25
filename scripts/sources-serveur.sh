#!/usr/bin/env bash
# Copies into <destination> what the server needs to rebuild the site when an editor publishes: the sources, the
# content as it is here (the server keeps its own once the editor is in service), the publication
# job and the merge of contents an update runs.
# Used by deploy/deploy.sh (source/ folder of the ZIP) and by scripts/test-editeur.sh.
set -euo pipefail
cd "$(dirname "$0")/.."
DEST="${1:?Usage : sources-serveur.sh <dossier de destination>}"
mkdir -p "$DEST/deploy"
# Hand-over files of a local editor session (.a-publier, .journal, .publication.json) never leave this machine.
rsync -a --delete --exclude '.DS_Store' --exclude '*.test.ts' --exclude '/contenu/.*' \
  src public contenu astro.config.mjs package.json package-lock.json tsconfig.json "$DEST/"
rsync -a deploy/publier.sh deploy/fusion-contenu.php "$DEST/deploy/"
chmod 0755 "$DEST/deploy/publier.sh"
