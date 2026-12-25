import { expect, test, type Locator, type Page } from "@playwright/test";
import { execFileSync } from "node:child_process";
import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { extname, join } from "node:path";

// « Fiches et réglages » on its own: the Decap CMS of node_modules with editeur/public/fiches.js and the forms of
// editeur/lib/configuration.php, in a shell like editeur/public/fiches.php, against an in-memory stand-in for api.php
// (the PHP side has its own tests, editeur/tests).

const CONFIG = execFileSync(
  "php",
  [
    "-r",
    'require "editeur/lib/configuration.php"; echo json_encode(configuration::get("http://127.0.0.1:4330/admin/api.php?jeton=x", ' +
      '"http://127.0.0.1:4330"), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);',
  ],
  { encoding: "utf8" },
);
const TYPES: Record<string, string> = { ".js": "text/javascript", ".css": "text/css" };

/** What api.php would hold: the content files by path, and what each save wrote. */
interface Serveur {
  fichiers: Map<string, string>;
  publiees: string[];
}

/** The answer of api.php to one action of Decap's proxy protocol; undefined for an action it does not offer. */
function repondre(serveur: Serveur, action: string, params: Record<string, any>): unknown {
  const entree = (path: string, label?: string) => {
    const data = serveur.fichiers.get(path) ?? null;
    const id = data === null ? null : createHash("sha256").update(data).digest("hex");
    return { data, file: { path, id, ...(label === undefined ? {} : { label }) } };
  };
  if (action === "info") return { repo: "lefablab", publish_modes: ["simple"], type: "local_fs" };
  if (action === "etat") return { etat: "ok", date: new Date().toISOString() };
  if (action === "entriesByFolder")
    return [...serveur.fichiers.keys()].filter((p) => p.startsWith(`${params.folder}/`)).map((p) => entree(p));
  if (action === "entriesByFiles")
    return params.files.map((f: { path: string; label?: string }) => entree(f.path, f.label));
  if (action === "getEntry") return entree(params.path);
  if (action === "getMedia") return [];
  if (action === "persistEntry") {
    const { path, raw } = params.dataFiles[0];
    serveur.fichiers.set(path, raw);
    serveur.publiees.push(raw);
    return { message: "entry persisted" };
  }
  return undefined;
}

async function ouvrir(page: Page, serveur: Serveur, adresse: string): Promise<void> {
  page.on("dialog", (d) => d.accept());
  await page.route("**/admin/fiches.php", (route) =>
    route.fulfill({
      contentType: "text/html",
      body: `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Fiches et réglages</title>
<link rel="stylesheet" href="fiches.css"></head><body class="fiches">
<nav id="editeur-etat" class="etat-flottant" data-etat="inconnu" aria-label="Éditeur du site"><p id="editeur-etat-texte" role="status"></p></nav>
<script type="application/json" id="editeur-fiches">${CONFIG}</script>
<script src="fiches.js"></script><script src="interface/decap-cms.js"></script></body></html>`,
    }),
  );
  await page.route("**/admin/fiches.{js,css}", (route) => {
    const nom = new URL(route.request().url()).pathname.split("/").pop()!;
    return route.fulfill({ path: join("editeur/public", nom), contentType: TYPES[extname(nom)] });
  });
  // What scripts/vendor-editeur.sh copies into editeur/public/interface/.
  await page.route("**/admin/interface/**", (route) => {
    const nom = new URL(route.request().url()).pathname.split("/").pop()!;
    return route.fulfill({
      path: join("node_modules/decap-cms/dist", nom),
      contentType: TYPES[extname(nom)] ?? "application/octet-stream",
    });
  });
  await page.route("**/admin/api.php*", (route) => {
    const { action, params } = route.request().postDataJSON();
    const reponse = repondre(serveur, action, params ?? {});
    return route.fulfill(
      reponse === undefined ? { status: 422, json: { error: `action ${action}` } } : { json: reponse },
    );
  });
  await page.goto(`/admin/fiches.php${adresse}`);
}

/** Replaces the text of a field as a person does: select all, then type. */
async function retaper(page: Page, champ: Locator, texte: string): Promise<void> {
  await champ.click();
  await page.keyboard.press("ControlOrMeta+a");
  await page.keyboard.type(texte);
}

async function publier(page: Page): Promise<void> {
  await page.getByRole("button", { name: /^Publier$/ }).click();
  await page.getByText("Publier maintenant").click();
}

test("a change undone just after its publication can be published, without reloading", async ({ page }) => {
  const machine = readFileSync("contenu/machines/atelier-metal.json", "utf8");
  const nom: string = JSON.parse(machine).nom;
  const serveur: Serveur = { fichiers: new Map([["machines/atelier-metal.json", machine]]), publiees: [] };
  await ouvrir(page, serveur, "#/collections/machines/entries/atelier-metal");
  const champ = page.locator("input[id^='nom-field']");
  await expect(champ).toHaveValue(nom);

  await retaper(page, champ, `${nom} (erreur)`);
  await publier(page);
  await expect.poll(() => serveur.publiees.length).toBe(1);
  expect(JSON.parse(serveur.publiees[0]).nom).toBe(`${nom} (erreur)`);
  await expect(page.getByText("Modifications enregistrées")).toBeVisible();

  // Decap used to compare with the entry as loaded: the old name read as « no change », and Publier was gone.
  await retaper(page, champ, nom);
  await expect(page.getByText("Modifications non enregistrées")).toBeVisible();
  await publier(page);
  await expect.poll(() => serveur.publiees.length).toBe(2);
  expect(JSON.parse(serveur.publiees[1]).nom).toBe(nom);
});

/** Clipboards as applications fill them: the HTML they give, and the Markdown the fiche must get. */
const COLLAGES: Record<string, { html: string; corps: string }> = {
  "a LibreOffice list after a paragraph (Chrome used to save none of it)": {
    html: "<p>Intro :</p>\n<ol>\n\t<li><p>un ;</p></li>\n\t<li><p>deux.</p></li>\n</ol>\n<p>Fin.</p>",
    corps: "Avant.\n\nIntro :\n\n1. un ;\n2. deux.\n\nFin. Suite tapée.",
  },
  "a Word paragraph cut by line breaks (words used to be glued)": {
    html: "<p class=MsoNormal>Atelier découverte de la\ndécoupe laser, samedi de 14 h à 17 h,\nau FabLab de Nîmes.<o:p></o:p></p>",
    corps: "Avant.\n\nAtelier découverte de la découpe laser, samedi de 14 h à 17 h, au FabLab de Nîmes. Suite tapée.",
  },
  "the lines of an e-mail, one <div> each (they used to run together)": {
    html: '<div dir="ltr">Bonjour,<div><br></div><div>À bientôt,</div><div>L’équipe du FabLab</div></div>',
    corps: "Avant.\n\nBonjour,\n\nÀ bientôt,\n\nL’équipe du FabLab Suite tapée.",
  },
  "a list within a list": {
    html: "<ul><li>un<ul><li>détail</li></ul></li></ul>",
    corps: "Avant.\n\n* un\n\n  * détail Suite tapée.",
  },
  // The anchor leads to a heading of the document: on the site, nowhere, which used to stop the publication. Safari
  // also gave the spaces beside each link as no-break spaces.
  "a link to the document's own table of contents, beside a phone number": {
    html: '<p>Voir le <a href="#_Toc123456">programme</a> ou appeler le <a href="tel:+33980561408">09 80 56 14 08</a>.</p>',
    corps: "Avant.\n\nVoir le programme ou appeler le [09 80 56 14 08](tel:+33980561408). Suite tapée.",
  },
};

for (const [cas, { html, corps }] of Object.entries(COLLAGES)) {
  test(`text pasted into a fiche is saved whole: ${cas}`, async ({ page, context }) => {
    // A real copy, on a page of another site that fills the clipboard as an application does, then a real paste.
    await context.route("http://source.test/", (route) =>
      route.fulfill({
        contentType: "text/html; charset=utf-8",
        body: '<!doctype html><meta charset="utf-8"><p id="source">source</p>',
      }),
    );
    const source = await context.newPage();
    await source.goto("http://source.test/");
    const texte = html.replace(/<[^>]+>/g, "");
    await source.evaluate(
      ({ html, texte }) => {
        document.addEventListener("copy", (e) => {
          e.clipboardData!.setData("text/html", html);
          e.clipboardData!.setData("text/plain", texte);
          e.preventDefault();
        });
        getSelection()!.selectAllChildren(document.getElementById("source")!);
      },
      { html, texte },
    );
    await source.keyboard.press("ControlOrMeta+c");
    await source.close();

    const serveur: Serveur = { fichiers: new Map(), publiees: [] };
    await ouvrir(page, serveur, "#/collections/actualites/new");
    const champ = async (libelle: string) =>
      page.locator(`[id="${await page.locator("label", { hasText: libelle }).first().getAttribute("for")}"]`);
    await (await champ("Titre")).fill("Collage");
    await (await champ("Date de publication")).fill("2026-12-04");
    await (await champ("Catégorie")).click();
    await page.keyboard.type("Vie");
    await page.keyboard.press("Enter");
    await (await champ("Résumé")).fill("Résumé.");
    const article = page.locator("[data-slate-editor]");
    await article.click();
    await page.keyboard.type("Avant.");
    await page.keyboard.press("Enter");
    await page.keyboard.press("ControlOrMeta+v");
    await expect(article).toContainText(texte.trim().split(/\s+/).pop()!);
    await page.keyboard.type(" Suite tapée.");
    // The preview shows the fiche's data: once it has the end, so will the save.
    await expect(page.frameLocator("#preview-pane").locator("body")).toContainText("Suite tapée.");
    await publier(page);
    await expect.poll(() => serveur.publiees.length).toBe(1);
    expect(serveur.publiees[0].replace(/^---\n[\s\S]*?\n---\n/, "").trim()).toBe(corps);
  });
}
