// Runs the real booking tool (editeur/) in the visitor's browser, for the preview on Netlify, which has no PHP: this
// service worker answers /reserver/ and /admin/ with PHP compiled to WebAssembly. Nothing leaves the browser: the
// database, the sessions and the cookies are kept in its own storage (IndexedDB), apart for each visitor.
import { PHP, loadPHPRuntime } from "@php-wasm/universal";
import * as chargeur from "./node_modules/@php-wasm/web-8-4/asyncify/php_8_4.js";
import { FICHIERS, MOTEUR } from "construction"; // construire.mjs

const RACINE = "/outil";
const DONNEES = "/donnees";
// The tool believes it is on somebody's own computer: it then sends no e-mail and shows them on the page instead.
const LOCAL = "http://localhost";
const CACHE = `demo-${MOTEUR}`; // PHP is downloaded again only when it changes
const BASE = "lefablab-demo";
/** Requests before PHP starts afresh: its memory only grows. */
const MAX_REQUETES = 150;
/** Pages of the site's editor: they need the server that builds the site. */
const SANS_SERVEUR = /^\/admin\/(?:(?:index|pages|fiches|api|comptes)\.php)?$/;

let moteur = null;
let requetes = 0;
let cookies = [];
let file = Promise.resolve();

// ---------- What the visitor did, kept from one page to the next ----------

const stock = (mode, faire) =>
  new Promise((ok, non) => {
    const ouverture = indexedDB.open(BASE, 1);
    ouverture.onupgradeneeded = () => ouverture.result.createObjectStore("etat");
    ouverture.onerror = () => non(ouverture.error);
    ouverture.onsuccess = () => {
      const base = ouverture.result;
      const transaction = base.transaction("etat", mode);
      const demande = faire(transaction.objectStore("etat"));
      transaction.oncomplete = () => (base.close(), ok(demande.result));
      transaction.onerror = transaction.onabort = () => (base.close(), non(transaction.error));
    };
  });

function lireDossier(php, dossier, fichiers = {}) {
  for (const nom of php.listFiles(dossier)) {
    const chemin = `${dossier}/${nom}`;
    if (php.isDir(chemin)) lireDossier(php, chemin, fichiers);
    else fichiers[chemin] = php.readFileAsBuffer(chemin).slice();
  }
  return fichiers;
}

function ecrire(php, fichiers) {
  for (const [chemin, contenu] of Object.entries(fichiers)) {
    php.mkdirTree(chemin.slice(0, chemin.lastIndexOf("/")));
    php.writeFile(chemin, contenu);
  }
}

// ---------- PHP ----------

async function demarrer() {
  const module = await WebAssembly.compileStreaming(fichierMoteur());
  const php = new PHP(
    await loadPHPRuntime(chargeur, {
      instantiateWasm: (imports, recevoir) => {
        WebAssembly.instantiate(module, imports).then((instance) => recevoir(instance, module));
        return {};
      },
    }),
  );
  ecrire(php, FICHIERS);
  php.mkdirTree(DONNEES);
  const garde = await stock("readonly", (etat) => etat.get("donnees"));
  cookies = garde?.cookies ?? [];
  ecrire(php, garde?.fichiers ?? {});
  if (!garde) {
    const depart = await php.run({ scriptPath: `${RACINE}/demo/depart.php` });
    if (depart.exitCode !== 0) throw new Error(`Données d'exemple : ${depart.text} ${depart.errors}`);
    await garder(php);
  }
  return php;
}

const garder = (php) =>
  stock("readwrite", (etat) => etat.put({ fichiers: lireDossier(php, DONNEES), cookies }, "donnees"));

async function fichierMoteur() {
  const cache = await caches.open(CACHE);
  const garde = await cache.match(MOTEUR);
  if (garde) return garde;
  const reponse = await fetch(MOTEUR);
  if (!reponse.ok) throw new Error(`${MOTEUR} : ${reponse.status}`);
  await cache.put(MOTEUR, reponse.clone());
  return reponse;
}

/** One request at a time, as they came: there is one PHP, and the state is kept after each. */
function executer(faire) {
  const suite = file.then(async () => {
    if (++requetes > MAX_REQUETES) {
      (await moteur)?.exit();
      moteur = null;
      requetes = 1;
    }
    moteur ??= demarrer();
    try {
      return await faire(await moteur);
    } catch (erreur) {
      moteur = null; // a PHP that broke down is not used again
      throw erreur;
    }
  });
  file = suite.catch(() => {});
  return suite;
}

// ---------- Cookies: a service worker can neither read nor set the browser's ----------

function noterCookies(entetes) {
  for (const entete of entetes) {
    const [paire, ...attributs] = entete.split(/;\s*/);
    const nom = paire.slice(0, paire.indexOf("="));
    const attribut = (cherche) =>
      attributs.find((a) => a.toLowerCase().startsWith(`${cherche}=`))?.slice(cherche.length + 1);
    const chemin = attribut("path") ?? "/";
    const fin = attribut("expires");
    cookies = cookies.filter((c) => c.nom !== nom || c.chemin !== chemin);
    if (!fin || Date.parse(fin) > Date.now()) cookies.push({ nom, paire, chemin });
  }
}

const cookiesPour = (chemin) =>
  cookies
    .filter((c) => chemin.startsWith(c.chemin))
    .map((c) => c.paire)
    .join("; ");

// ---------- Requests ----------

/** File of the tool that answers this address, null when there is none. */
function page(chemin) {
  const [, espace, reste] = /^\/(reserver|admin|demo)\/(.*)$/.exec(chemin) ?? [];
  if (!espace) return null;
  const dossier = { reserver: "membres", admin: "public", demo: "demo" }[espace];
  const nom = reste === "" || reste.endsWith("/") ? `${reste}index.php` : reste;
  const fichier = `${RACINE}/${dossier}/${nom}`;
  return Object.hasOwn(FICHIERS, fichier) ? fichier : null;
}

async function repondre(requete, url) {
  if (["/reserver", "/admin", "/admin/reservations"].includes(url.pathname)) {
    return Response.redirect(`${url.origin}${url.pathname}/`, 302);
  }
  if (SANS_SERVEUR.test(url.pathname)) return fetch("/demo/editeur/");
  // The team's session ended, or never began: straight back in. After « Se déconnecter », the page is shown.
  if (url.pathname === "/admin/connexion.php" && requete.method === "GET" && !url.searchParams.has("sortie")) {
    return Response.redirect(`${url.origin}/demo/entrer.php?qui=equipe`, 302);
  }
  const script = page(url.pathname);
  if (script === null) return fetch("/404.html").then((r) => new Response(r.body, { status: 404, headers: r.headers }));
  const poste = requete.method === "POST";
  const corps = poste ? new Uint8Array(await requete.arrayBuffer()) : undefined;
  const { status, headers, octets } = await executer(async (php) => {
    const reponse = await php
      .run({
        scriptPath: script,
        relativeUri: url.pathname + url.search,
        protocol: "http",
        method: requete.method,
        headers: {
          host: "localhost",
          cookie: cookiesPour(url.pathname),
          ...(poste && { "content-type": requete.headers.get("content-type") ?? "", origin: LOCAL }),
        },
        body: corps,
        $_SERVER: { REMOTE_ADDR: "127.0.0.1", SCRIPT_NAME: url.pathname, DOCUMENT_ROOT: RACINE },
      })
      .catch((erreur) => {
        if (erreur.response) return erreur.response;
        throw erreur;
      });
    if (reponse.errors) console.warn(reponse.errors);
    noterCookies(reponse.headers["set-cookie"] ?? []);
    await garder(php);
    return { status: reponse.httpStatusCode, headers: reponse.headers, octets: reponse.bytes };
  });
  const suite = headers.location?.[0];
  if (suite) return Response.redirect(new URL(suite, url), status);
  const sortie = new Headers();
  for (const [nom, valeurs] of Object.entries(headers)) {
    if (nom !== "set-cookie" && nom !== "content-length") sortie.set(nom, valeurs.join(", "));
  }
  if (!sortie.get("content-type")?.startsWith("text/html")) return new Response(octets, { status, headers: sortie });
  return new Response(habiller(new TextDecoder().decode(octets), url), { status, headers: sortie });
}

const BANDEAU = `<aside class="demo" aria-label="Démonstration"><p><strong>Démonstration.</strong> Rien n’est réservé pour de vrai, aucun e-mail ne part. <a href="/demo/">Mode d’emploi</a></p>
<ul><li><a href="/demo/entrer.php?qui=equipe">Entrer comme l’équipe</a></li><li><a href="/demo/entrer.php?qui=membre">Entrer comme Camille, membre</a></li></ul></aside>`;

/** Above the login forms: nobody knows the passwords of the example accounts. */
const SANS_MOT_DE_PASSE = {
  "/admin/connexion.php": `<p class="note"><strong>Démonstration :</strong> pas de mot de passe ici. <a href="/demo/entrer.php?qui=equipe">Entrer comme l’équipe</a>.</p>`,
  "/reserver/connexion.php": `<p class="note"><strong>Démonstration :</strong> <a href="/demo/entrer.php?qui=membre">entrez comme Camille</a>, sans mot de passe, ou avec le compte d’essai que vous avez créé.</p>`,
};

/** What the tool says of e-mails on somebody's own computer, as it is here. The first that fits, then the next. */
const TEXTES = [
  ["Vous êtes sur un ordinateur d’essai : aucun e-mail ne part.", "Dans la démonstration, aucun e-mail ne part."],
  ["Essai sur cet ordinateur : aucun e-mail ne part.", "Démonstration : aucun e-mail ne part."],
  ["aucun ne part de cet ordinateur", "aucun ne part de la démonstration"],
  ["Aucun e-mail en attente : tout est parti.", "Aucun e-mail pour le moment."],
  ["La confirmation part par e-mail au membre.", "L’e-mail de confirmation se lit depuis le planning."],
  ["La confirmation part par e-mail.", "L’e-mail de confirmation se lit côté équipe."],
].map(([avant, apres]) => [new RegExp(avant.replaceAll(".", "\\.").replaceAll(" ", "\\s"), "g"), apres]);

function habiller(html, url) {
  const note = SANS_MOT_DE_PASSE[url.pathname] ?? "";
  return TEXTES.reduce((texte, [avant, apres]) => texte.replace(avant, apres), html)
    .replaceAll(`${LOCAL}/`, `${url.origin}/`)
    .replace("</head>", `<link rel="stylesheet" href="/demo/demo.css"></head>`)
    .replace(/<body[^>]*>(?:\s*<a class="evitement".*?<\/a>)?/s, (debut) => debut + BANDEAU)
    .replace("<form", `${note}<form`);
}

/** Without starting PHP: what is kept may be the very thing that stops it. */
async function remettreAZero(url) {
  const suite = file.then(async () => {
    (await moteur?.catch(() => null))?.exit();
    moteur = null;
    await stock("readwrite", (etat) => etat.delete("donnees"));
  });
  file = suite.catch(() => {});
  await suite;
  return Response.redirect(`${url.origin}/demo/fait/`, 302);
}

const panne = (erreur) => {
  console.error(erreur);
  return fetch("/demo/panne/").then((r) => new Response(r.body, { status: 503, headers: r.headers }));
};

self.addEventListener("install", (e) => e.waitUntil(fichierMoteur().then(() => self.skipWaiting())));
self.addEventListener("activate", (e) =>
  e.waitUntil(
    caches
      .keys()
      .then((noms) =>
        Promise.all(noms.filter((n) => n.startsWith("demo-") && n !== CACHE).map((n) => caches.delete(n))),
      )
      .then(() => self.clients.claim()),
  ),
);
self.addEventListener("fetch", (e) => {
  const url = new URL(e.request.url);
  if (url.origin !== location.origin) return;
  if (url.pathname === "/demo/zero") return e.respondWith(remettreAZero(url).catch(panne));
  // Styles, fonts and drawings are plain files on Netlify, and so are the demonstration's own pages.
  const outil =
    /^\/(?:reserver|admin)(?:\/|$)/.test(url.pathname) && !/\.(?:css|js|woff2|svg|png|txt)$/.test(url.pathname);
  if (outil || url.pathname === "/demo/entrer.php") e.respondWith(repondre(e.request, url).catch(panne));
});
