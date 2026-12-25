#!/usr/bin/env bash
# Build the site, check it, then package site + online editor as one ZIP to upload by hand. Nothing is ever sent
# from here, and no ZIP is made before the site has been validated locally.
# Usage:  ./deploy/deploy.sh --zip    → livraison/lefablab-AAAAMMJJ.zip (site + éditeur + installer.sh), and its
#                                       installation guide as a PDF beside it
#         ./deploy/deploy.sh          → tests and build only
set -euo pipefail

MODE="${1:-}"
NODE_BIN="${NODE_BIN:-$HOME/.local/share/node-v24.22.3/bin}"

cd "$(dirname "$0")/.."
export PATH="$NODE_BIN:$PATH"

echo "→ Tests"
TZ=Europe/Paris npm test --silent
bash scripts/test-php.sh
bash scripts/test-contact.sh
# One page of each kind (every top page and one detail page per list), Chromium and WebKit, axe's WCAG 2.2 AA rules.
# The e2e server builds the site afresh (astro check, then astro build) and never reuses one already running: that
# build is the dist/ checked below and packaged in the ZIP.
echo "→ Compilation et tests de pages"
TZ=Europe/Paris npm run test:e2e --silent

# Personal data must never leave the machine: internal folder, member lists, address books, spreadsheets.
if [[ -d dist/_interne ]] \
  || find dist -type f \( -name '*.xlsx' -o -name '*.xls' -o -name '*.csv' -o -name '*.vcf' -o -name '*.docx' \) | grep -q .; then
  echo "✗ Données internes détectées dans dist/ : publication annulée." >&2
  exit 1
fi

if [[ "$MODE" == "--zip" ]]; then
  # One ZIP holds everything: the site's pages, its sources (rebuilt on the server at each publication, contact.php
  # included), the online editor and the bookings, the web server configs and installer.sh, which puts it all in place.
  echo "→ Assemblage du livrable unique"
  STAGE="$(mktemp -d)"
  trap 'rm -rf "$STAGE"' EXIT
  rsync -a --exclude '.DS_Store' --exclude '*.php' dist/ "$STAGE/site/"
  bash scripts/sources-serveur.sh "$STAGE/source"
  bash scripts/vendor-editeur.sh   # forms (Decap) and page editor (Puck) into editeur/public/, charte into editeur/membres/
  # Editor and bookings, without their tests nor what belongs to this computer (accounts, bookings, local settings).
  rsync -a --exclude '.DS_Store' --exclude '/tests' --exclude '/.local' --exclude '/config.local.php' \
    editeur/ "$STAGE/editeur/"
  mkdir -p "$STAGE/serveur"
  rsync -a deploy/Caddyfile deploy/nginx-lefablab.conf deploy/php-fpm-lefablab.conf "$STAGE/serveur/"
  rsync -a docs/guide-editeur.md "$STAGE/GUIDE-EDITEUR.md"
  rsync -a docs/guide-reservations.md "$STAGE/GUIDE-RESERVATIONS.md"
  rsync -a deploy/LISEZMOI.txt "$STAGE/"
  rsync -a deploy/installer.sh "$STAGE/" && chmod 0755 "$STAGE/installer.sh"

  ZIP="livraison/lefablab-$(date +%Y%m%d).zip"
  mkdir -p livraison
  # -FS keeps the archive in sync with the staged tree (drops files that no longer exist) without deleting it first.
  (cd "$STAGE" && zip -qr -X -y -FS "$OLDPWD/$ZIP" .)
  # The installation guide as a PDF, from the LISEZMOI.txt of this very ZIP.
  node scripts/pdf-doc.mjs deploy/LISEZMOI.txt livraison/installer-le-site-du-fablab.pdf
  for vieux in livraison/lefablab-*.zip; do
    [[ "$vieux" == "$ZIP" ]] || echo "! Ancien ZIP à supprimer, à ne pas téléverser : $vieux"
  done
  echo "✓ $ZIP ($(du -h "$ZIP" | cut -f1)) : un seul envoi. Sur le serveur : décompresser, puis sudo bash installer.sh (la première fois : sudo bash installer.sh --admin=<identifiant>, voir LISEZMOI.txt)"
  exit 0
fi

echo "✓ Tests et compilation réussis. Pour livrer (après validation en local) : ./deploy/deploy.sh --zip"
