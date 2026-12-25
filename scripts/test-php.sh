#!/usr/bin/env bash
# PHP tests of the online editor (editeur/tests): file store, forms, accounts, sessions.
# PHPUnit (11 or later): $PHPUNIT, else phpunit on the PATH, else the one of garDigital's local test Moodle.
# shortcut: this project pins no PHPUnit of its own (no PHP dependency manager); add one (a phar with its SHA-256,
# or composer) when this computer no longer has that Moodle.
set -euo pipefail
cd "$(dirname "$0")/.."
PHPUNIT="${PHPUNIT:-$(command -v phpunit || true)}"
PHPUNIT="${PHPUNIT:-$HOME/.local/share/gardigital-moodle/moodle/vendor/bin/phpunit}"
if [[ ! -x "$PHPUNIT" ]]; then
  echo "✗ PHPUnit introuvable ($PHPUNIT) : indiquer le sien avec PHPUNIT=/chemin/vers/phpunit npm run test:php" >&2
  exit 1
fi
"$PHPUNIT" --no-configuration --bootstrap editeur/tests/bootstrap.php \
  --fail-on-risky --fail-on-warning --fail-on-deprecation --fail-on-notice editeur/tests
