#!/usr/bin/env bash
# The whole site on this computer, at one address (npm run editeur): the site as last built (dist/), the online editor
# (/admin/), which edits contenu/ directly, the members' bookings (/reserver/) and the team's (/admin/reservations/).
# Accounts, sessions and bookings live in editeur/.local/ (not versioned). The first time, builds what is missing and
# prints a one-time link to create the "admin" account and choose its password. No e-mail leaves this computer: those
# of the bookings are read at /admin/reservations/.
# EDITEUR_PORT and EDITEUR_DONNEES: another port, another data folder (tests).
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="${NODE_BIN:-$HOME/.local/share/node-v24.22.3/bin}:$PATH"
PORT="${EDITEUR_PORT:-8081}"
SITE="http://localhost:$PORT"
command -v php >/dev/null || { echo "✗ PHP absent : il faut PHP 8.2 ou plus récent (brew install php)" >&2; exit 1; }
# What the page editor and the bookings' look are made from: they are made again when one of these is newer.
if [[ ! -f editeur/public/interface/decap-cms.js || ! -f editeur/public/pages/editeur.js || ! -f editeur/membres/charte/tokens.css
  || -n "$(find src scripts/vendor-editeur.sh -type f ! -name '*.astro' ! -name '*.test.ts' -newer editeur/public/pages/editeur.js -print -quit)" ]]; then
  bash scripts/vendor-editeur.sh || echo "! Éditeur incomplet (voir l'erreur ci-dessus) : les pages qui en dépendent le diront."
fi
# reservations.json: a build from before the bookings would show them no session.
if [[ ! -f dist/reservations.json ]]; then
  echo "Fabrication du site (une minute environ)…"
  npm run build --silent || { echo "✗ Le site ne se fabrique pas (voir l'erreur ci-dessus)." >&2; exit 1; }
fi
export EDITEUR_URL="$SITE/admin/" EDITEUR_SITE="$SITE" EDITEUR_SITE_DIR="$PWD/dist"
if [[ -z "$(php editeur/bin/compte.php liste)" ]]; then
  echo "Premier lancement : création du compte administrateur « admin »."
  php editeur/bin/compte.php inviter admin "Administrateur" admin
  echo "→ Ouvrez ce lien pour choisir le mot de passe, puis invitez les autres membres depuis « Comptes »."
fi
echo "✓ Le site :      $SITE/"
echo "  Réservations : $SITE/reserver/"
echo "  Équipe :       $SITE/admin/reservations/"
echo "  Éditeur :      $SITE/admin/"
echo "  Le site montré est celui de la dernière fabrication : npm run build pour y voir une modification. Ctrl+C pour arrêter."
PHP_CLI_SERVER_WORKERS=4 exec php -d post_max_size=64M -d upload_max_filesize=64M -d memory_limit=512M \
  -d display_errors=0 -d log_errors=1 -S "localhost:$PORT" editeur/bin/routeur.php
