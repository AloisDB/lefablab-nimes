#!/usr/bin/env bash
# Copies the forms' interface (Decap CMS, MIT licence, version pinned in package-lock.json) from node_modules into
# editeur/public/interface/, where fiches.php loads it, and builds the page editor (src/editeur-pages, Puck, MIT
# licence) into editeur/public/pages/, where pages.php loads it. Neither is versioned: deploy.sh runs this before
# packaging, and npm run editeur when one of them is missing or older than what it is made from.
set -euo pipefail
cd "$(dirname "$0")/.."
SRC=node_modules/decap-cms/dist
DST=editeur/public/interface
PAGES=editeur/public/pages
[[ -f "$SRC/decap-cms.js" ]] || { echo "✗ decap-cms absent : npm install" >&2; exit 1; }
mkdir -p "$DST"
rsync -a --delete --include='decap-cms.js' --include='*.decap-cms.js' --include='decap-cms.js.LICENSE.txt' \
  --exclude='*' "$SRC/" "$DST/"
# MIT licences travel with the code. decap-cms ships the notices of the libraries it bundles, not its own: that of the
# Decap monorepo, the same in each of its packages. rsync, not cp, which macOS refuses under the Desktop.
rsync -a node_modules/decap-cms-lib-auth/LICENSE "$DST/LICENSE"
echo "✓ formulaires : $(ls "$DST" | wc -l | tr -d ' ') fichiers dans $DST ($(du -sh "$DST" | cut -f1))"

# Page editor: needs the dev dependencies (Puck is one), present wherever this script runs.
npx vite build -c vite.editeur.config.mjs --logLevel error
rsync -a node_modules/@puckeditor/core/LICENSE "$PAGES/LICENSE"
echo "✓ éditeur de pages : $(du -sh "$PAGES" | cut -f1) dans $PAGES"

# Members' booking pages (/reserver/): the site's tokens, fonts, logo and strokes, so that both always look the same.
CHARTE=editeur/membres/charte
mkdir -p "$CHARTE"
rsync -a src/styles/tokens.css src/assets/logo-fablab.svg src/assets/traits-haut.svg "$CHARTE/"
for police in jost atkinson-hyperlegible-next atkinson-hyperlegible-mono; do
  rsync -a "node_modules/@fontsource-variable/$police/files/$police-latin-wght-normal.woff2" "$CHARTE/$police.woff2"
  # Central European and Turkish letters (Łukasz, Dvořák): fetched only by a page that shows one (cadre.css).
  rsync -a "node_modules/@fontsource-variable/$police/files/$police-latin-ext-wght-normal.woff2" "$CHARTE/$police-ext.woff2"
  rsync -a "node_modules/@fontsource-variable/$police/LICENSE" "$CHARTE/$police-LICENSE.txt"
done
echo "✓ charte des réservations : $(du -sh "$CHARTE" | cut -f1) dans $CHARTE"

# The web server answers 404 to any hidden path under /admin/ (deploy/nginx-lefablab.conf): nothing must need one.
if find editeur/public editeur/membres -path '*/.*' | grep -q .; then
  echo "✗ fichier ou dossier caché dans editeur/public ou editeur/membres : le serveur ne le servirait pas" >&2
  find editeur/public editeur/membres -path '*/.*' >&2
  exit 1
fi
