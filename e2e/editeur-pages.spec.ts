import { expect, test, type Page } from "@playwright/test";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { extname, join } from "node:path";
import { build } from "vite";

// The page editor (src/editeur-pages) on its own: the bundle built from the current sources, in a shell like
// editeur/public/pages.php, against an in-memory stand-in for api.php (the PHP side has its own tests, editeur/tests).

let dossier = "";
test.beforeAll(async () => {
  // One build per worker, in its own folder: workers never write the same files.
  dossier = mkdtempSync(join(tmpdir(), "editeur-pages-"));
  await build({
    configFile: "vite.editeur.config.mjs",
    logLevel: "error",
    build: { outDir: dossier, emptyOutDir: true },
  });
});
test.afterAll(() => rmSync(dossier, { recursive: true, force: true }));

const PAGE = readFileSync("contenu/pages/documents.json", "utf8");
const TYPES: Record<string, string> = { ".js": "text/javascript", ".css": "text/css", ".woff2": "font/woff2" };

/** What api.php would hold and answer; the tests change it on the way (session lost, failed build). */
interface Serveur {
  version: number;
  data: string;
  session: boolean;
  etat: { etat: string; date?: string; message?: string };
  publiees: string[];
  chargements: string[];
  lectures: number;
}

async function ouvrir(page: Page, serveur: Serveur): Promise<void> {
  page.on("dialog", (d) => d.accept());
  await page.route("**/admin/pages.php?page=documents", (route) =>
    route.fulfill({
      contentType: "text/html",
      body: `<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Éditeur</title>
<link rel="stylesheet" href="pages/editeur.css?v=1"></head><body><div id="editeur"></div>
<script type="module" src="pages/editeur.js?v=1"></script>
<script type="application/json" id="editeur-reglages">{"api":"api.php?jeton=x","site":"http://127.0.0.1:4330","page":"documents","liens":{"accueil":"./","fiches":"fiches.php"}}</script>
</body></html>`,
    }),
  );
  await page.route("**/admin/pages/**", (route) => {
    const nom = new URL(route.request().url()).pathname.replace(/^.*\/admin\/pages\//, "");
    if (nom === "editeur.js") serveur.chargements.push(route.request().url());
    return route.fulfill({ path: join(dossier, nom), contentType: TYPES[extname(nom)] ?? "application/octet-stream" });
  });
  await page.route("**/donnees-editeur.json", (route) => route.fulfill({ status: 404, body: "" }));
  await page.route("**/admin/api.php*", (route) => {
    const { action, params } = route.request().postDataJSON();
    if (!serveur.session) {
      return route.fulfill({
        status: 401,
        json: { error: "Session expirée : reconnectez-vous depuis l'accueil de l'éditeur, puis rechargez cette page." },
      });
    }
    if (action === "etat") return route.fulfill({ json: serveur.etat });
    if (action === "getEntry") {
      serveur.lectures++;
      return route.fulfill({ json: { data: serveur.data, file: { path: params.path, id: `v${serveur.version}` } } });
    }
    if (action === "persistEntry") {
      serveur.data = params.dataFiles[0].raw;
      serveur.version++;
      serveur.publiees.push(serveur.data);
      return route.fulfill({ json: {} });
    }
    return route.fulfill({ status: 400, json: { error: `action ${action}` } });
  });
  await page.goto("/admin/pages.php?page=documents");
  await expect(page.locator("[data-puck-drawer-item][tabindex]").first()).toBeVisible();
}

const nouveauServeur = (): Serveur => ({
  version: 1,
  data: PAGE,
  session: true,
  etat: { etat: "inconnu" },
  publiees: [],
  chargements: [],
  lectures: 0,
});
const etat = (page: Page) => page.locator(".ed-etat");
const brouillon = (page: Page) => page.evaluate(() => localStorage.getItem("lefablab-brouillon:documents"));

/** Enter on a block of the list, as a keyboard user does once it has the focus. */
async function ajouter(page: Page, bloc: string): Promise<void> {
  await page.locator(`[data-puck-drawer-item][tabindex]:visible:has([data-bloc="${bloc}"])`).focus();
  await page.keyboard.press("Enter");
}

test("Publier is a real button: reached with the keyboard, it publishes", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  const publier = page.getByRole("button", { name: "Publier" });
  await expect(publier).toHaveAttribute("type", "button");
  await publier.focus();
  await page.keyboard.press("Enter");
  await expect(etat(page)).toContainText("Page enregistrée.");
  expect(serveur.publiees).toHaveLength(1);
});

test("Enter adds a block, the editor loads once, and unpublished work survives a reload", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  expect(await brouillon(page), "nothing kept before any change").toBeNull();
  await ajouter(page, "Citation");
  await expect(etat(page)).toContainText("Bloc « Citation » ajouté");
  // The first rich-text block of the page: it used to load a second copy of the editor, which started again.
  await ajouter(page, "Texte");
  await expect(etat(page)).toContainText("Bloc « Titre et texte » ajouté");
  expect(serveur.chargements).toHaveLength(1);
  expect(serveur.lectures).toBe(1);
  expect(await brouillon(page)).toContain('"type":"Citation"');

  await page.reload();
  await expect(etat(page)).toContainText("Modifications non publiées reprises");
  await expect(page.frameLocator("#preview-frame").locator('[data-puck-component^="Citation"]')).toHaveCount(1);
  await page.getByRole("button", { name: "Revenir à la version publiée" }).click();
  await expect(page.frameLocator("#preview-frame").locator('[data-puck-component^="Citation"]')).toHaveCount(0);
  expect(await brouillon(page)).toBeNull();
});

test("work made before someone else's publication is offered, not imposed", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  const citations = page.frameLocator("#preview-frame").locator('[data-puck-component^="Citation"]');
  await ajouter(page, "Citation");
  serveur.version++;
  await page.reload();
  await expect(etat(page)).toContainText("n'ont pas été reprises");
  await expect(citations).toHaveCount(0);
  await page.getByRole("button", { name: "Les reprendre quand même" }).click();
  await expect(citations).toHaveCount(1);
  expect(JSON.parse((await brouillon(page)) ?? "{}").version, "taken back onto the version now on the server").toBe(
    "v2",
  );

  serveur.version++;
  await page.reload();
  await expect(etat(page)).toContainText("n'ont pas été reprises");
  await page.getByRole("button", { name: "Les effacer" }).click();
  await expect(etat(page)).not.toContainText("n'ont pas été reprises");
  await expect(citations).toHaveCount(0);
  expect(await brouillon(page)).toBeNull();
});

test("a lapsed session is not a failed publication, and the work waits for the next login", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  await ajouter(page, "Citation");
  serveur.session = false;
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("restent gardées dans ce navigateur");
  await expect(etat(page)).toHaveAttribute("data-etat", "illisible", { timeout: 10_000 });
  await expect(etat(page)).not.toContainText("La dernière publication a échoué");
  expect(serveur.publiees).toHaveLength(0);

  serveur.session = true;
  await page.reload();
  await expect(etat(page)).toContainText("Modifications non publiées reprises");
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("Page enregistrée.");
  expect(serveur.publiees[0]).toContain('"type": "Citation"');
  expect(await brouillon(page)).toBeNull();
});

test("a failed build shows in the open tab, under the editor's own message", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("Page enregistrée.");
  serveur.etat = { etat: "erreur", date: new Date().toISOString(), message: "Contenu invalide (essai)" };
  await expect(etat(page)).toContainText("La dernière publication a échoué", { timeout: 10_000 });
  await expect(etat(page)).toContainText("Page enregistrée.");
  await expect(etat(page)).toHaveAttribute("data-etat", "erreur");
});

test("the state plaque, fixed at the bottom left, never hides what has the focus in the blocks and plan column", async ({
  page,
}) => {
  const serveur = nouveauServeur();
  serveur.etat = { etat: "ok", date: new Date().toISOString() };
  await ouvrir(page, serveur);
  await ajouter(page, "Citation");
  await expect(etat(page)).toContainText("Site à jour");
  // From the first block of the list to the plan's last layer, as Tab goes.
  await page.locator("[data-puck-drawer-item][tabindex]").first().focus();
  const arrets: string[] = [];
  const caches: string[] = [];
  for (let i = 0; i < 100; i++) {
    const arret = await page.evaluate(() => {
      const e = document.activeElement;
      if (!e?.closest("[class*='PuckPluginTab-body']")) return null;
      const b = e.getBoundingClientRect();
      const dessus = document.elementFromPoint(b.x + Math.min(b.width / 2, 60), b.y + b.height / 2);
      return { texte: e.textContent?.trim() ?? "", cache: !!dessus?.closest(".ed-etat") };
    });
    if (!arret) break;
    arrets.push(arret.texte);
    if (arret.cache) caches.push(arret.texte);
    await page.keyboard.press("Tab");
  }
  expect(arrets.at(-1), "the walk reaches the plan's last layer").toContain("Citation");
  expect(caches).toEqual([]);
});

/** What Word puts on the clipboard for a bulleted list item. */
const PUCE_WORD = (texte: string) =>
  `<p class=MsoListParagraph style='text-indent:-18.0pt;mso-list:l0 level1 lfo1'><![if !supportLists]><span style='font-family:Symbol'>·` +
  `<span style='font:7.0pt "Times New Roman"'>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; </span></span><![endif]>${texte}<o:p></o:p></p>`;

test("rich text: what is typed and pasted is published as the editor shows it", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  await ajouter(page, "Texte");
  const texte = page.locator('[class*="Sidebar--right"] .ProseMirror:visible').first();
  await expect(texte).toBeVisible();
  // A new empty paragraph at the end of the text, with the caret in it (TipTap's editor hangs on its element).
  const aLaFin = () =>
    texte.evaluate((el) => {
      const ed = (
        el as HTMLElement & {
          editor: {
            state: { doc: { content: { size: number } } };
            chain(): { insertContentAt(at: number, html: string): { run(): boolean } };
            view: { focus(): void };
          };
        }
      ).editor;
      ed.chain().insertContentAt(ed.state.doc.content.size, "<p></p>").run();
      ed.view.focus();
    });
  await aLaFin();
  await page.keyboard.type("3. Ranger son poste");
  await aLaFin();
  await texte.evaluate(
    (el, html) => {
      const dt = new DataTransfer();
      dt.setData("text/html", html);
      dt.setData("text/plain", "Inscriptions");
      el.dispatchEvent(new ClipboardEvent("paste", { clipboardData: dt, bubbles: true, cancelable: true }));
    },
    '<p>Inscriptions : <a href="https://www.helloasso.com/associations/les-incroyables-possibles">helloasso.com</a>, ' +
      '<a href="https://fr.wikipedia.org/wiki/Tiers-lieu" title="Tiers-lieu">tiers-lieu</a>, <a href="tel:+33980561408">09 80 56 14 08</a>, ' +
      `<a href="https://lefablab.fr/le-lieu/">le lieu</a></p><ol type="a"><li><p>un</p></li><li><p>deux</p></li></ol>` +
      '<p>Billetterie : <a href="https://www.helloasso.com/associations/les-incroyables-possibles/evenements/x">' +
      'https://www.helloasso.com</a>, <a href="https://lefablab.fr/agenda/">https://lefablab.fr/agenda/</a>, ' +
      'voir le <a href="#_Toc123456">programme</a> et https://exemple.org/c</p>' +
      `${PUCE_WORD("Présentation de la machine")}${PUCE_WORD("Consignes de sécurité")}<p class=MsoNormal><o:p>&nbsp;</o:p></p>`,
  );
  // Puck takes the field's text a moment after the last change (Publier is not pressed sooner by a person).
  await expect.poll(async () => (await brouillon(page)) ?? "").toContain("Consignes de sécurité");
  // How a word becomes a link (Puck's bar has no link button): select it, then paste a full address on it.
  await aLaFin();
  await page.keyboard.type("Voir la billetterie");
  await texte.evaluate((el) => {
    const ed = (
      el as HTMLElement & {
        editor: {
          state: { selection: { from: number } };
          commands: { setTextSelection(r: { from: number; to: number }): boolean };
        };
      }
    ).editor;
    const fin = ed.state.selection.from;
    ed.commands.setTextSelection({ from: fin - "billetterie".length, to: fin });
    const dt = new DataTransfer();
    dt.setData("text/plain", "https://www.helloasso.com/associations/les-incroyables-possibles");
    el.dispatchEvent(new ClipboardEvent("paste", { clipboardData: dt, bubbles: true, cancelable: true }));
  });
  await expect.poll(async () => (await brouillon(page)) ?? "").toContain("billetterie</a>");
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("Page enregistrée.");
  const publie = JSON.parse(serveur.publiees[0]).content.find((b: { type: string }) => b.type === "Texte").props.texte;
  expect(publie).toContain(
    'Voir la <a href="https://www.helloasso.com/associations/les-incroyables-possibles">billetterie</a>',
  );
  // « 3. » typed starts the list at 3; a list counted in letters stays so.
  expect(publie).toContain('<ol start="3"><li><p>Ranger son poste</p></li></ol>');
  expect(publie).toContain('<ol type="a"><li><p>un</p></li><li><p>deux</p></li></ol>');
  // A pasted link keeps its own address, whatever its text; a title is no reason to refuse it; a phone number is a link.
  expect(publie).toContain(
    '<a href="https://www.helloasso.com/associations/les-incroyables-possibles">helloasso.com</a>',
  );
  expect(publie).toContain('<a href="https://fr.wikipedia.org/wiki/Tiers-lieu" title="Tiers-lieu">tiers-lieu</a>');
  expect(publie).toContain('<a href="tel:+33980561408">09 80 56 14 08</a>');
  // A link to the site copied from the old one keeps only its page, checked like the others.
  expect(publie).toContain('<a href="/le-lieu/">le lieu</a>');
  // Words that are another address change nothing (TipTap's paste rule gave the link the address of its words); an
  // address written in the pasted text becomes a link; a pasted document's own anchor leads nowhere, its words stay.
  expect(publie).toContain(
    '<a href="https://www.helloasso.com/associations/les-incroyables-possibles/evenements/x">' +
      "https://www.helloasso.com</a>",
  );
  expect(publie).toContain('<a href="/agenda/">https://lefablab.fr/agenda/</a>');
  expect(publie).toContain('voir le programme et <a href="https://exemple.org/c">https://exemple.org/c</a>');
  // Word's bullets become a list, without their « · », spaces and empty paragraph.
  expect(publie).toContain("<ul><li><p>Présentation de la machine</p></li><li><p>Consignes de sécurité</p></li></ul>");
  expect(publie).not.toMatch(/·|&nbsp;&nbsp;|<p><\/p>/);
});

test("a click on the list adds a block, « Monter » and « Descendre » move it, and both are said", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  const blocs = page.frameLocator("#preview-frame").locator("[data-puck-component]");
  await page.locator('[data-puck-drawer-item][tabindex]:visible:has([data-bloc="Citation"])').click();
  await expect(etat(page)).toContainText("Bloc « Citation » ajouté");
  await expect(blocs).toHaveCount(3);
  await expect(blocs.nth(2)).toHaveAttribute("data-puck-component", /^Citation/);
  const monter = page.getByRole("button", { name: "Monter" });
  const descendre = page.getByRole("button", { name: "Descendre" });
  await expect(descendre).toHaveAttribute("aria-disabled", "true");
  await monter.click();
  await expect(etat(page)).toContainText("Bloc « Citation » déplacé en position 2 sur 3.");
  await expect(blocs.nth(1)).toHaveAttribute("data-puck-component", /^Citation/);
  // From the keyboard too (Safari's Tab reaches buttons only when asked to: the focus is given directly).
  await descendre.focus();
  await page.keyboard.press("Enter");
  await expect(etat(page)).toContainText("Bloc « Citation » déplacé en position 3 sur 3.");
  await expect(descendre).toHaveAttribute("aria-disabled", "true");
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("Page enregistrée.");
  expect(JSON.parse(serveur.publiees[0]).content.map((b: { type: string }) => b.type)).toEqual([
    "BandeauPage",
    "Section",
    "Citation",
  ]);
});

test("a text typed in the page is saved as typed, and a pasted line break becomes a space", async ({ page }) => {
  const serveur = nouveauServeur();
  await ouvrir(page, serveur);
  const bandeau = page.frameLocator("#preview-frame").locator('[data-puck-component="bandeau"]');
  // Shown in capitals by the site's style: what is saved is what was typed.
  const rubrique = bandeau.locator('.surtitre [class*="_InlineTextField"]');
  await rubrique.hover();
  await rubrique.click();
  await rubrique.evaluate((e) => {
    const selection = e.ownerDocument.getSelection();
    selection?.selectAllChildren(e);
    selection?.collapseToEnd();
  });
  await page.keyboard.type(" et modèles");
  const titre = bandeau.locator('h1 [class*="_InlineTextField"]');
  await titre.hover();
  await titre.click();
  await titre.press("ControlOrMeta+a");
  await titre.evaluate((el) => {
    const dt = new DataTransfer();
    dt.setData("text/plain", "Copié d'un mail\r\nsur deux lignes\n");
    el.dispatchEvent(new ClipboardEvent("paste", { clipboardData: dt, bubbles: true, cancelable: true }));
  });
  await expect(titre).toHaveText("Copié d'un mail sur deux lignes");
  await expect.poll(async () => (await brouillon(page)) ?? "").toContain("Copié d'un mail sur deux lignes");
  await page.getByRole("button", { name: "Publier" }).click();
  await expect(etat(page)).toContainText("Page enregistrée.");
  const { props } = JSON.parse(serveur.publiees[0]).content.find((b: { type: string }) => b.type === "BandeauPage");
  expect(props.rubrique).toBe("Documents et modèles");
  expect(props.titre).toBe("Copié d'un mail sur deux lignes");
});

test("Publier stays whole on a tablet, the state plaque wraps a long message and leaves a phone's tabs free", async ({
  page,
}) => {
  const serveur = nouveauServeur();
  serveur.etat = {
    etat: "erreur",
    date: new Date().toISOString(),
    message: `Lien cassé : /agenda/${"atelier-de-reparation-".repeat(12)}event-7726/`,
  };
  await ouvrir(page, serveur);
  await expect(etat(page)).toContainText("La dernière publication a échoué");
  const publier = page.getByRole("button", { name: "Publier" });
  for (const width of [744, 820, 834]) {
    await page.setViewportSize({ width, height: 1100 });
    // Inside the screen, and the first thing under a tap at its centre.
    const entier = await publier.evaluate((b) => {
      const r = b.getBoundingClientRect();
      return (
        r.left >= 0 &&
        r.right <= innerWidth &&
        document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)?.closest("button") === b
      );
    });
    expect(entier, `Publier at ${width} px`).toBe(true);
  }
  expect(
    await etat(page)
      .locator("pre")
      .evaluate((e) => e.scrollWidth <= e.clientWidth),
  ).toBe(true);
  await page.setViewportSize({ width: 390, height: 844 });
  const onglets = page.locator('[class*="PuckLayout-nav"]');
  await expect(onglets).toBeVisible();
  const [plaque, nav] = [await etat(page).boundingBox(), await onglets.boundingBox()];
  expect(plaque && nav && plaque.y + plaque.height <= nav.y, "the plaque ends above the tabs").toBe(true);
});
