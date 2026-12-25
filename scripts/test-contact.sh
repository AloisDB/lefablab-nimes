#!/usr/bin/env bash
# Self-test of public/contact.php on a throwaway PHP server; the e-mails land in a file, nothing is sent.
# Accepted: a message, a registration (event id as the editor names it), a send without the time trap (no
# JavaScript), each e-mail well-formed (MIME, quoted-printable, Date, Message-ID, encoded subject) and addressed to the
# published « E-mail de contact », or to maker@lefablab.fr when there is none, it is not valid or not at lefablab.fr.
# Refused with the reason the page shows: too fast, no first name, no name, invalid e-mail, short message, 6th send of
# the hour (an IPv6 visitor counted by /64). Refused: header injection, invalid event id, a post from another site; the
# honeypot gets "ok" and no e-mail. The hourly counters hold no reversible hash of the address and are deleted once the
# hour is past. On this computer (editeur/bin/routeur.php), a page says that the form needs the server.
set -euo pipefail
cd "$(dirname "$0")/.."

if ! command -v php >/dev/null; then
  echo "⚠ php absent : test du formulaire de contact ignoré"
  exit 0
fi

TMP="$(mktemp -d)"
PORT=$((20000 + RANDOM % 20000))
# The handler reads the published site's data from its web root: a scratch one, with the handler linked in.
mkdir "$TMP/site"
ln -s "$PWD/public/contact.php" "$TMP/site/contact.php"
: >"$TMP/mails.txt"
# The visitor's address, which nginx gives on the server: here the tests choose it.
echo '<?php $_SERVER["REMOTE_ADDR"] = $_SERVER["HTTP_X_ESSAI_IP"] ?? $_SERVER["REMOTE_ADDR"];' >"$TMP/visiteur.php"
php -d auto_prepend_file="$TMP/visiteur.php" -d sys_temp_dir="$TMP" -d "sendmail_path=cat >> $TMP/mails.txt" -S "127.0.0.1:$PORT" -t "$TMP/site" >/dev/null 2>&1 &
PID=$!
LOCAL=
trap 'kill "$PID" $LOCAL 2>/dev/null; wait "$PID" $LOCAL 2>/dev/null || true; rm -rf "$TMP"' EXIT
for _ in $(seq 50); do
  curl -s -o /dev/null "http://127.0.0.1:$PORT/" && break
  sleep 0.1
done
COMPTEURS="$TMP/lefablab-contact"

envoyer() {
  curl -s -o /dev/null -w "%{redirect_url}" --data-urlencode "nom=Test" --data-urlencode "email=test@example.org" \
    --data-urlencode "t=10" "$@" "http://127.0.0.1:$PORT/contact.php"
}
post() {
  envoyer --data-urlencode "formulaire=contact" --data-urlencode "sujet=Autre" \
    --data-urlencode "message=Bonjour, ceci est un message de test." "$@"
}
inscrire() {
  envoyer --data-urlencode "formulaire=inscription" --data-urlencode "atelierTitre=Atelier de test" \
    --data-urlencode "atelierDate=samedi 9 janvier 2027" "$@"
}
echec() {
  echo "✗ formulaire, $1" >&2
  exit 1
}
attendu() {
  [[ "$2" == "http://127.0.0.1:$PORT$1" ]] || echec "$3 : attendu $1, reçu « $2 »"
}
mails() { grep -c '^Message-ID:' "$TMP/mails.txt" || true; }
# The last e-mail written, CRLF line ends kept.
dernier() { php -r '$m = preg_split("/^(?=To: )/m", file_get_contents($argv[1])); echo end($m);' "$TMP/mails.txt"; }
destinataire() { dernier | tr -d '\r' | sed -n 's/^To: //p'; }
LONG_200="a$(printf 'b%.0s' {1..199})"

# Refused, with the reason the page shows
attendu "/contact/?envoi=erreur#envoi-erreur" "$(post --data-urlencode $'sujet=Autre\nBcc: victime@example.org')" "injection d'en-tête"
attendu "/contact/?envoi=erreur&motif=delai#envoi-delai" "$(post --data-urlencode "t=1")" "envoi en 1 s"
attendu "/contact/?envoi=erreur&motif=nom#envoi-nom" "$(post --data-urlencode "nom=   ")" "nom fait d'espaces"
attendu "/contact/?envoi=erreur&motif=email#envoi-email" "$(post --data-urlencode "email=jean@exemple")" "e-mail sans domaine complet"
attendu "/contact/?envoi=erreur&motif=message#envoi-message" "$(post --data-urlencode "message=   abcdefg   ")" "message trop court"
attendu "/agenda/atelier-test/?envoi=erreur&motif=prenom#envoi-prenom" \
  "$(inscrire --data-urlencode "atelier=atelier-test")" "inscription sans prénom"
attendu "/agenda/?envoi=erreur" \
  "$(inscrire --data-urlencode "prenom=Camille" --data-urlencode "atelier=../admin/x")" "identifiant d'atelier invalide"
attendu "/agenda/?envoi=erreur" \
  "$(inscrire --data-urlencode "prenom=Camille" --data-urlencode "atelier=${LONG_200}b")" "identifiant de 201 caractères"
attendu "/contact/?envoi=erreur#envoi-erreur" "$(post -H "Origin: https://exemple.invalid")" "envoi depuis un autre site"
attendu "/contact/?envoi=erreur#envoi-erreur" "$(post -H "Origin: null")" "envoi d'origine masquée"
attendu "/contact/?envoi=erreur#envoi-erreur" "$(post -H "Referer: https://exemple.invalid/page")" "envoi depuis un autre site (Referer)"
attendu "/contact/?envoi=ok#envoi-ok" "$(post --data-urlencode "site_web=https://spam.example")" "pot de miel"
[[ "$(mails)" == 0 ]] || echec "un envoi refusé a écrit un e-mail"

# Accepted (5 per visitor and per hour), e-mail well-formed, to the published contact address or maker@lefablab.fr
attendu "/contact/?envoi=ok#envoi-ok" "$(post -H "Origin: http://127.0.0.1:$PORT" \
  --data-urlencode "message=$(printf 'Une ligne accentuée, très longue. %.0s' {1..60})")" "message d'un seul long paragraphe"
m="$(dernier | tr -d '\r')"
for entete in "To: maker@lefablab.fr" "Reply-To: test@example.org" "MIME-Version: 1.0" \
  "Content-Type: text/plain; charset=UTF-8" "Content-Transfer-Encoding: quoted-printable"; do
  grep -qxF "$entete" <<<"$m" || echec "en-tête « $entete » absent"
done
grep -qE '^Date: [A-Z][a-z]{2}, [0-9]{2} [A-Z][a-z]{2} [0-9]{4} [0-9:]{8} [+-][0-9]{4}$' <<<"$m" || echec "en-tête Date absent"
grep -qE '^Message-ID: <[0-9a-f]{32}@lefablab\.fr>$' <<<"$m" || echec "en-tête Message-ID absent"
php -r '
  [$entetes, $corps] = explode("\r\n\r\n", $argv[1], 2);
  preg_match("/^Subject: ([^\r\n]*(?:\r\n[ \t][^\r\n]*)*)/m", $entetes, $sujet);
  $ok = mb_decode_mimeheader($sujet[1]) === "[Site] Autre — Test"
    && str_contains(quoted_printable_decode($corps), "Téléphone : —\r\nSujet : Autre\r\n\r\nUne ligne accentuée, très longue.")
    && max(array_map("strlen", explode("\r\n", $argv[1]))) <= 78
    && !preg_match("/[\x80-\xff]/", $argv[1]);
  exit($ok ? 0 : 1);' "$(dernier)" || echec "e-mail mal formé (objet, corps, lignes de plus de 78 caractères ou octets 8 bits)"

printf '{"contact":{"email":"Bureau@LeFabLab.fr"}}' >"$TMP/site/donnees-editeur.json"
attendu "/contact/?envoi=ok#envoi-ok" "$(post)" "message vers l'adresse publiée"
[[ "$(destinataire)" == "Bureau@LeFabLab.fr" ]] || echec "le message ne va pas à l'« E-mail de contact » publié"
printf '{"contact":{"email":"fablab@example.org"}}' >"$TMP/site/donnees-editeur.json"
attendu "/contact/?envoi=ok#envoi-ok" "$(post --data-urlencode "t=")" "envoi sans JavaScript (t vide)"
[[ "$(destinataire)" == "maker@lefablab.fr" ]] || echec "adresse publiée hors de lefablab.fr : maker@lefablab.fr attendu"
printf '{"contact":{"email":"pas une adresse"}}' >"$TMP/site/donnees-editeur.json"
attendu "/agenda/2027-01-19-club-arduino_debutants/?envoi=ok#envoi-ok" \
  "$(inscrire --data-urlencode "prenom=Camille" --data-urlencode "atelier=2027-01-19-club-arduino_debutants")" \
  "inscription (identifiant écrit par l'éditeur)"
[[ "$(destinataire)" == "maker@lefablab.fr" ]] || echec "adresse publiée invalide : maker@lefablab.fr attendu"
attendu "/agenda/$LONG_200/?envoi=ok#envoi-ok" \
  "$(inscrire --data-urlencode "prenom=Camille" --data-urlencode "attente=oui" --data-urlencode "atelier=$LONG_200")" \
  "liste d'attente (identifiant de 200 caractères)"
php -r '
  [$entetes, $corps] = explode("\r\n\r\n", $argv[1], 2);
  preg_match("/^Subject: ([^\r\n]*(?:\r\n[ \t][^\r\n]*)*)/m", $entetes, $sujet);
  exit(mb_decode_mimeheader($sujet[1]) === "[Site] Liste d’attente : Atelier de test — Camille Test"
    && str_contains(quoted_printable_decode($corps), "demande de liste d’attente") ? 0 : 1);' "$(dernier)" \
  || echec "liste d'attente : l'e-mail ne le dit pas"
attendu "/contact/?envoi=erreur&motif=limite#envoi-limite" "$(post)" "6e envoi dans l'heure"
[[ "$(mails)" == 5 ]] || echec "5 e-mails attendus, $(mails) écrits"
# A flood never makes the counters grow: a refused send is not written
taille() { cat "$COMPTEURS"/* | wc -c; }
avant="$(taille)"
for _ in $(seq 20); do post >/dev/null; done
[[ "$(taille)" == "$avant" ]] || echec "compteurs grossis par des envois refusés : $avant puis $(taille) octets"

# Counters: named by a keyed hash, key private, files past the hour deleted at the next send (the key kept)
[[ ! -e "$COMPTEURS/$(php -r 'echo hash("sha256", "ip:127.0.0.1");')" ]] || echec "compteur nommé par l'empreinte SHA-256 de l'adresse"
[[ "$(php -r 'printf("%o", fileperms($argv[1]) & 0777);' "$COMPTEURS/.cle")" == 600 ]] || echec "clé des compteurs lisible par d'autres"
php -r 'foreach (array_merge(glob($argv[1] . "/*"), [$argv[1] . "/.cle", $argv[1] . "/ancien"]) as $f) touch($f, time() - 7200);' "$COMPTEURS"
attendu "/contact/?envoi=ok#envoi-ok" "$(post)" "envoi une fois l'heure passée"
[[ ! -e "$COMPTEURS/ancien" ]] || echec "compteur de plus d'une heure gardé"
[[ -e "$COMPTEURS/.cle" ]] || echec "clé des compteurs effacée"

# IPv6: a subscriber changes address at will within their /64, never of /64; IPv4 written as IPv6 stays one visitor each
for i in 1 2 3 4 5; do
  attendu "/contact/?envoi=ok#envoi-ok" "$(post -H "X-Essai-Ip: 2001:db8:0:1::$i")" "envoi $i depuis un même /64"
done
attendu "/contact/?envoi=erreur&motif=limite#envoi-limite" "$(post -H "X-Essai-Ip: 2001:db8:0:1:ffff::6")" "6e envoi depuis un même /64"
attendu "/contact/?envoi=ok#envoi-ok" "$(post -H "X-Essai-Ip: 2001:db8:0:2::1")" "envoi depuis un autre /64"
for i in 1 2 3 4 5 6; do
  attendu "/contact/?envoi=ok#envoi-ok" "$(post -H "X-Essai-Ip: ::ffff:192.0.2.$i")" "envoi depuis l'adresse IPv4 192.0.2.$i"
done

# On this computer: never the form's source, a page that says where it works; a null byte is a page not found
PORT_LOCAL=$((PORT + 1))
EDITEUR_DONNEES="$TMP/donnees" EDITEUR_CONTENU="$TMP" EDITEUR_SITE_DIR="$TMP/publie" EDITEUR_URL="http://localhost:$PORT_LOCAL/admin/" \
  php -d display_errors=0 -S "127.0.0.1:$PORT_LOCAL" editeur/bin/routeur.php >/dev/null 2>&1 &
LOCAL=$!
mkdir "$TMP/publie" && cat public/contact.php >"$TMP/publie/contact.php" && echo "accueil" >"$TMP/publie/index.html"
for _ in $(seq 50); do
  [[ "$(curl -s "http://127.0.0.1:$PORT_LOCAL/")" == accueil ]] && break
  sleep 0.1
done
page="$(curl -s -w ' %{http_code}' -d nom=Test "http://127.0.0.1:$PORT_LOCAL/contact.php")"
[[ "$page" == *"ne marche que sur le serveur"*" 501" && "$page" != *'<?php'* ]] || echec "page locale de /contact.php : « ${page:0:200} »"
for chemin in "/a%00b" "/reserver/a%00b" "/admin/index.php%00"; do
  [[ "$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:$PORT_LOCAL$chemin")" == 404 ]] || echec "octet nul dans $chemin : 404 attendu"
done
echo "✓ formulaire de contact : contact, inscription et liste d'attente acceptés (aussi sans JavaScript), e-mail conforme et adressé à" \
  "l'« E-mail de contact » publié ; refus motivés (délai, prénom, nom, e-mail, message, 6e envoi de l'heure, IPv6 comptée par /64) ;" \
  "injection, identifiant invalide et envoi d'un autre site refusés ; compteurs à clé secrète, effacés après l'heure"
