// Assembles the online preview in demo/.sortie/: the site as last built (dist/) and the booking tool, run by PHP compiled
// to WebAssembly in the visitor's browser (service.js). Netlify, or any host of plain files, serves it.
//   npm ci --prefix demo && npm run construire --prefix demo
import { build } from "esbuild";
import { execFileSync } from "node:child_process";
import { createHash } from "node:crypto";
import { cpSync, existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { basename, join } from "node:path";

process.chdir(import.meta.dirname);
const EDITEUR = "../editeur";
const SORTIE = ".sortie";
const RACINE = "/outil";
const php = (...args) => execFileSync("php", args, { encoding: "utf8", maxBuffer: 64 * 1024 * 1024 });
if (!existsSync("../dist/reservations.json")) throw new Error("Site absent : npm run build d'abord.");

rmSync(SORTIE, { recursive: true, force: true });
// The site, without its PHP (contact.php): no source is ever served.
cpSync("../dist", SORTIE, { recursive: true, filter: (de) => !de.endsWith(".php") && !basename(de).startsWith(".") });

// Nobody must take the copy for the real site: a strip on each page, no form that loses what somebody wrote, and no link
// to a real payment or subscription.
const BANDEAUX = {
  "mentions-legales/index.html":
    "Cette copie est hébergée par Netlify (États-Unis) : le texte ci-dessous décrit le futur site.",
  "confidentialite/index.html":
    "Cette copie est hébergée par Netlify (États-Unis) : le texte ci-dessous décrit le futur site.",
};
for (const nom of readdirSync(SORTIE, { recursive: true }).filter((n) => n.endsWith(".html"))) {
  const bandeau = `<aside class="demo" aria-label="Aperçu"><p><strong>Aperçu du nouveau site.</strong> ${BANDEAUX[nom] ?? ""} <a href="/demo/">Essayer la réservation</a></p></aside>`;
  const html = readFileSync(join(SORTIE, nom), "utf8")
    .replace(/<form [^>]*action="\/contact\.php".*?<\/form>/gs, (formulaire) =>
      formulaire.replace(
        /<button type="submit"([^>]*>.*?<\/button>)/gs,
        `<button type="submit" disabled style="opacity: 0.45; cursor: not-allowed"$1<p><strong>Aperçu du site : l’envoi est coupé, aucun message ne part d’ici.</strong></p>`,
      ),
    )
    .replace(/href="https:\/\/(?:www\.helloasso\.com|eepurl\.com)\/[^"]*"/g, 'href="/demo/coupe/"')
    .replace("</head>", '<link rel="stylesheet" href="/demo/demo.css"></head>')
    .replace(/<body[^>]*>(?:\s*<a class="skip-link".*?<\/a>)?/s, (debut) => debut + bandeau);
  writeFileSync(join(SORTIE, nom), html);
}

// ---------- The tool: its PHP inside the service worker, without its comments; the rest as plain files ----------
const fichiers = {};
// Two folders also hold the site's editor, which stays out: only these files of theirs.
const CHOISIS = {
  lib: ["comptes.php", "comptes_exception.php", "session.php", "vue.php"],
  public: ["connexion.php", "deconnexion.php", "invitation.php"],
};
for (const de of ["lib", "lib/resa", "membres", "public", "public/reservations"]) {
  for (const nom of readdirSync(join(EDITEUR, de))) {
    if (CHOISIS[de] && !CHOISIS[de].includes(nom)) continue;
    if (nom.endsWith(".php")) fichiers[`${RACINE}/${de}/${nom}`] = php("-w", join(EDITEUR, de, nom));
    if (nom.endsWith(".sql"))
      fichiers[`${RACINE}/${de}/${nom}`] = readFileSync(join(EDITEUR, de, nom), "utf8").replace(/\s*--.*$/gm, "");
  }
}
fichiers[`${RACINE}/config.php`] = php("-w", join(EDITEUR, "config.php"));
fichiers[`${RACINE}/config.local.php`] =
  `<?php return ${"["}'DATA_DIR' => '/donnees', 'SITE_DIR' => '${RACINE}/site', 'CONTENT_DIR' => '${RACINE}/contenu',
  'SITE_URL' => 'http://localhost', 'EDITEUR_URL' => 'http://localhost/admin/'];`;
// The names of the site's machine pages: without them the tool would forget which one a machine has.
for (const nom of readdirSync("../contenu/machines").filter((n) => n.endsWith(".json"))) {
  const { nom: titre } = JSON.parse(readFileSync(join("../contenu/machines", nom), "utf8"));
  fichiers[`${RACINE}/contenu/machines/${nom}`] = JSON.stringify({ nom: titre });
}
fichiers[`${RACINE}/site/reservations.json`] = readFileSync("../dist/reservations.json", "utf8");
for (const nom of ["depart.php", "entrer.php"]) fichiers[`${RACINE}/demo/${nom}`] = php("-w", nom);

const statique = (nom) => !nom.endsWith(".php") && !basename(nom).startsWith(".");
cpSync(join(EDITEUR, "membres"), join(SORTIE, "reserver"), { recursive: true, filter: statique });
mkdirSync(join(SORTIE, "admin/reservations"), { recursive: true });
for (const nom of ["editeur.css", "reservations/equipe.css", "reservations/machines.css"]) {
  cpSync(join(EDITEUR, "public", nom), join(SORTIE, "admin", nom));
}

// ---------- PHP itself, and the service worker ----------
const { version: PHP_WASM } = JSON.parse(readFileSync("node_modules/@php-wasm/web-8-4/package.json", "utf8"));
const wasm = readFileSync("node_modules/@php-wasm/web-8-4/asyncify/8_4_28/php_8_4.wasm");
const empreinte = (...parts) =>
  parts
    .reduce((h, p) => h.update(p), createHash("sha256"))
    .digest("hex")
    .slice(0, 12);
const MOTEUR = `/demo/php-${empreinte(wasm)}.wasm`;
mkdirSync(join(SORTIE, "demo"), { recursive: true });
writeFileSync(join(SORTIE, MOTEUR), wasm);
const construction = { FICHIERS: fichiers, MOTEUR };
await build({
  entryPoints: ["service.js"],
  outfile: join(SORTIE, "demo-service.js"),
  bundle: true,
  minify: true,
  format: "iife",
  target: ["chrome110", "firefox115", "safari16.4"],
  banner: {
    js: `/*! Contient php-wasm ${PHP_WASM} (WordPress Playground), GPL-2.0-or-later : /demo/php-wasm-LICENSE.txt, sources : https://github.com/WordPress/wordpress-playground/tree/v${PHP_WASM} */`,
  },
  define: { "import.meta.url": "self.location.href" },
  external: ["worker_threads", "fs", "path", "crypto", "url"],
  logLevel: "error",
  plugins: [
    {
      name: "construction",
      setup(b) {
        b.onResolve({ filter: /^construction$/ }, () => ({ path: "construction", namespace: "construction" }));
        b.onLoad({ filter: /.*/, namespace: "construction" }, () => ({
          contents: Object.entries(construction)
            .map(([nom, valeur]) => `export const ${nom} = ${JSON.stringify(valeur)};`)
            .join("\n"),
        }));
      },
    },
  ],
});
for (const nom of ["demarrage.js", "demo.css"]) cpSync(nom, join(SORTIE, "demo", nom));
for (const page of ["accueil", "fait", "ouverture", "editeur", "coupe", "panne"]) {
  const adresse = page === "accueil" ? "" : page;
  mkdirSync(join(SORTIE, "demo", adresse), { recursive: true });
  writeFileSync(join(SORTIE, "demo", adresse, "index.html"), php("pages.php", page, PHP_WASM));
}
writeFileSync(join(SORTIE, "demo/places.json"), '{"places":{}}\n');
cpSync("node_modules/@php-wasm/web-8-4/LICENSE", join(SORTIE, "demo/php-wasm-LICENSE.txt"));

// ---------- Netlify: these two files are read wherever the copy is sent from, unlike a netlify.toml ----------
// 'wasm-unsafe-eval' is for PHP, in the service worker. For every address: Netlify joins two policies that match one.
const CSP =
  "default-src 'self'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'";
const entetes = {
  "/*": {
    "X-Robots-Tag": "noindex, nofollow",
    "X-Content-Type-Options": "nosniff",
    "X-Frame-Options": "DENY",
    "Referrer-Policy": "strict-origin-when-cross-origin",
    "Permissions-Policy": "camera=(), microphone=(), geolocation=()",
    "Content-Security-Policy": CSP,
  },
  [MOTEUR]: { "Content-Type": "application/wasm", "Cache-Control": "public, max-age=31536000, immutable" },
};
writeFileSync(
  join(SORTIE, "_headers"),
  Object.entries(entetes)
    .map(
      ([adresse, valeurs]) =>
        `${adresse}\n${Object.entries(valeurs)
          .map(([nom, valeur]) => `  ${nom}: ${valeur}\n`)
          .join("")}`,
    )
    .join("\n"),
);
writeFileSync(
  join(SORTIE, "_redirects"),
  `# The places are not known before the tool is there.
/reserver/places.php /demo/places.json 200
${["/reserver/*", "/admin/*", "/demo/entrer.php", "/demo/zero"].map((de) => `${de} /demo/ouverture/ 200`).join("\n")}
`,
);
console.log(`✓ demo/${SORTIE} : ${Object.keys(fichiers).length} fichiers de l'outil`);
