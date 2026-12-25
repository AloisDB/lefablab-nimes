// Walks through the assembled demonstration in Chromium and WebKit, at computer and phone sizes.
//   npm run essai --prefix demo                       → demo/.sortie/, served here with the rules of its _headers and _redirects
//   npm run essai --prefix demo -- https://…          → a published copy
import { chromium, devices, webkit } from "@playwright/test";
import assert from "node:assert/strict";
import { createServer } from "node:http";
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, statSync } from "node:fs";
import { tmpdir } from "node:os";
import { extname, join } from "node:path";

const SORTIE = join(import.meta.dirname, ".sortie");
const CAPTURES = process.env.CAPTURES;
const TYPES = {
  ".html": "text/html; charset=utf-8",
  ".js": "text/javascript",
  ".css": "text/css",
  ".json": "application/json",
  ".svg": "image/svg+xml",
  ".png": "image/png",
  ".webp": "image/webp",
  ".avif": "image/avif",
  ".woff2": "font/woff2",
  ".wasm": "application/wasm",
};

/** Netlify's headers and rewrites, read from the files it will read. */
function servir() {
  const lire = (nom) => readFileSync(join(SORTIE, nom), "utf8");
  const convient = (motif, chemin) =>
    new RegExp(`^${motif.replaceAll(".", "\\.").replaceAll("*", ".*")}$`).test(chemin);
  const regles = [...lire("_redirects").matchAll(/^(\/\S*) (\S+) (\d+)$/gm)].map(([, de, vers, statut]) => ({
    de,
    vers,
    statut: Number(statut),
  }));
  const entetes = lire("_headers")
    .split(/^(?=\/)/m)
    .map((bloc) => ({ pour: bloc.split("\n")[0], valeurs: [...bloc.matchAll(/^ {2}([\w-]+): (.*)$/gm)] }));
  const fichier = (chemin) =>
    [join(SORTIE, chemin), join(SORTIE, chemin, "index.html")].find((f) => existsSync(f) && statSync(f).isFile());
  return createServer((requete, reponse) => {
    const chemin = decodeURIComponent(new URL(requete.url, "http://x").pathname);
    for (const { pour, valeurs } of entetes)
      if (convient(pour, chemin)) for (const [, nom, valeur] of valeurs) reponse.setHeader(nom, valeur);
    let trouve = fichier(chemin);
    const regle = trouve ? undefined : regles.find((r) => convient(r.de, chemin));
    if (regle && regle.statut !== 200) return reponse.writeHead(regle.statut, { location: regle.vers }).end();
    if (regle) trouve = fichier(regle.vers);
    reponse.setHeader("Content-Type", TYPES[extname(trouve ?? ".html")] ?? "application/octet-stream");
    reponse.writeHead(trouve ? 200 : 404).end(readFileSync(trouve ?? join(SORTIE, "404.html")));
  });
}

const erreurs = (page) => {
  const liste = [];
  // The site fades from page to page, the tool does not: Chromium says so when one leads to the other.
  page.on("pageerror", (e) => /ViewTransition|Transition was/.test(String(e)) || liste.push(String(e)));
  // WebKit styles its own <select> lists, and says that the tool refuses styles written in the page: they show all the same.
  page.on(
    "console",
    (m) => m.type() === "error" && !/Refused to apply a stylesheet/.test(m.text()) && liste.push(m.text()),
  );
  return liste;
};
const titreDe = (page) => (texte) => page.getByRole("heading", { level: 1, name: texte }).waitFor({ timeout: 30_000 });

async function reserver(page, base, image) {
  const liste = erreurs(page);
  const titre = titreDe(page);

  // The site leads to the tool, and a first visit installs it whatever the address asked for.
  await page.goto(`${base}/adherer/`);
  assert.equal(
    await page.locator('a[href*="helloasso.com"], a[href*="eepurl.com"]').count(),
    0,
    "un lien mène à un vrai paiement",
  );
  await page.goto(`${base}/contact/`);
  assert.ok(
    await page.getByRole("button", { name: "Envoyer le message" }).isDisabled(),
    "le formulaire promet un envoi",
  );
  await page.goto(`${base}/machines/`);
  assert.equal(await page.locator('a[href*="fabmanager"]').count(), 0, "un lien mène encore à l'ancien outil");
  await page.locator('main a[href^="/reserver/"]').first().click();
  const debut = Date.now();
  await titre("Réserver une machine");
  const ouverture = Date.now() - debut;
  await image("sans-compte");

  // A member books.
  await page.goto(`${base}/demo/`);
  await image("accueil");
  await page.getByRole("link", { name: "Entrer comme Camille" }).click();
  await titre(/Camille/);
  await image("compte");
  await page.goto(`${base}/reserver/machine.php?id=laser`);
  await page.locator(".jours a").last().click();
  await page.locator(".heure a").first().click();
  await page.locator(".fin").first().click();
  await image("creneau");
  await page
    .locator("form")
    .filter({ has: page.locator(".fin") })
    .getByRole("button")
    .click();
  const fait = await page.locator(".note--ok, .note").filter({ hasText: "se lit côté équipe" }).innerText();
  await image("reserve");
  assert.deepEqual(liste, []);
  return { ouverture, jour: /, (\S+ \d+(?:er)? \S+)/.exec(fait)[1] };
}

/** In a browser closed, then opened again: the booking is still there, the team sees it, adds a machine and removes it. */
async function administrer(page, base, image, jour) {
  const liste = erreurs(page);
  const titre = titreDe(page);
  await page.goto(`${base}/reserver/compte.php`);
  await page.locator(".corps").getByText(jour).first().waitFor();
  await page.goto(`${base}/demo/entrer.php?qui=equipe`);
  await titre(/20\d\d/); // the day shown
  await page.locator(".corps").getByText("Exemple").first().waitFor();
  await image("planning");
  for (const p of ["seances", "membres", "reglements", "machines", "reglages"]) {
    await page.goto(`${base}/admin/reservations/${p}.php`);
    await page.getByRole("heading", { level: 1 }).waitFor();
    assert.equal(await page.locator('[role="alert"]').count(), 0, `${p}.php montre une erreur`);
    await image(p);
  }
  await page.goto(`${base}/admin/reservations/courriers.php`);
  await page.getByText("Réservation confirmée").first().waitFor();
  await image("courriers");
  await page.goto(`${base}/admin/reservations/machines.php`);
  await page.getByRole("link", { name: "Ajouter une machine", exact: true }).click();
  await page.getByLabel("Nom", { exact: true }).fill("Brodeuse d’essai");
  await page.locator("#espace_id").selectOption({ index: 1 });
  await page.getByRole("button", { name: "Ajouter la machine" }).click();
  await page.getByText("« Brodeuse d’essai » est ajoutée").waitFor();
  await image("machine-ajoutee");
  await page.goto(`${base}/reserver/`);
  await page.getByText("Brodeuse d’essai").waitFor();
  await page.goto(`${base}/admin/reservations/machines.php`);
  await page.getByRole("link", { name: "Retirer Brodeuse d’essai" }).click();
  await page.getByText("Retirer cette machine").click();
  await page.locator(".confirme[open]").getByRole("button").click();
  await titre(/Machines/);
  await page.goto(`${base}/reserver/`);
  assert.equal(await page.getByText("Brodeuse d’essai").count(), 0, "la machine retirée se voit encore");

  // Saved without a change, a machine keeps its page of the site.
  await page.goto(`${base}/admin/reservations/machine.php?id=laser`);
  await page.getByRole("button", { name: "Enregistrer", exact: true }).click();
  await page.getByText("est enregistrée").waitFor();
  await page.goto(`${base}/reserver/machine.php?id=laser`);
  assert.ok(await page.locator('main a[href^="/machines/"]').count(), "la machine a perdu sa page du site");

  // Out, then back in without a password; a session that ended goes straight back in.
  await page.goto(`${base}/admin/reservations/`);
  await page.getByRole("button", { name: "Se déconnecter" }).click();
  await page.locator("main").getByRole("link", { name: "Entrer comme l’équipe" }).waitFor();
  await image("deconnecte");
  await page.goto(`${base}/admin/reservations/membres.php`);
  await titre(/20\d\d/);
  await page.goto(`${base}/demo/entrer.php?qui=visiteur`);
  await page.getByRole("link", { name: "Créer un compte", exact: true }).waitFor();
  await page.goto(`${base}/reserver/connexion.php`);
  await page.locator("main").getByRole("link", { name: "entrez comme Camille" }).waitFor();
  await image("connexion-membre");

  await page.goto(`${base}/admin/`);
  await titre("L’éditeur du site");
  const large = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  assert.ok(large <= 0, `la page déborde de ${large} px`);

  await page.goto(`${base}/demo/`);
  await page.getByText("Tout remettre à zéro").click();
  await page.getByRole("link", { name: "Tout effacer" }).click();
  await page.getByText("C’est fait").waitFor();
  await image("remis-a-zero");
  await page.getByRole("link", { name: "Entrer comme Camille" }).click();
  await titre(/Camille/);
  assert.deepEqual(liste, []);
}

const distant = process.argv[2]?.replace(/\/$/, "");
const serveur = distant ? null : servir();
if (serveur) await new Promise((ok) => serveur.listen(0, "127.0.0.1", ok));
const base = distant ?? `http://localhost:${serveur.address().port}`;
const reussites = await Promise.all(
  [
    ["chromium-ordinateur", chromium, { viewport: { width: 1280, height: 900 } }],
    ["chromium-telephone", chromium, devices["Pixel 7"]],
    ["webkit-ordinateur", webkit, { viewport: { width: 1280, height: 900 } }],
    ["webkit-telephone", webkit, devices["iPhone 14"]],
  ].map(async ([nom, moteur, { defaultBrowserType, ...options }]) => {
    const profil = mkdtempSync(join(tmpdir(), "demo-"));
    let navigateur, page;
    let rang = 0;
    const ouvrir = async () => {
      navigateur = await moteur.launchPersistentContext(profil, { ...options, locale: "fr-FR" });
      navigateur.setDefaultTimeout(20_000);
      page = navigateur.pages()[0] ?? (await navigateur.newPage());
    };
    const image = async (quoi) =>
      CAPTURES &&
      (mkdirSync(CAPTURES, { recursive: true }),
      page.screenshot({ path: join(CAPTURES, `${nom}-${rang++}-${quoi}.png`), fullPage: true }));
    try {
      await ouvrir();
      const { ouverture, jour } = await reserver(page, base, image);
      await navigateur.close();
      await ouvrir();
      await administrer(page, base, image, jour);
      console.log(`✓ ${nom} (première ouverture : ${ouverture} ms)`);
      return true;
    } catch (erreur) {
      console.error(`✗ ${nom} : ${page?.url()}\n${erreur.stack}`);
      await image("echec").catch(() => {});
      return false;
    } finally {
      await navigateur?.close();
      rmSync(profil, { recursive: true, force: true });
    }
  }),
);
serveur?.close();
serveur?.closeAllConnections();
process.exitCode = reussites.every(Boolean) ? 0 : 1;
