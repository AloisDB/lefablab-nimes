import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";
import { readdirSync, readFileSync } from "node:fs";
import { jourParis } from "../src/lib/dates";

// One page of each kind (docs/conception.md §1). Detail pages are found from their lists, so the suite keeps working
// when the bureau adds or removes content.
const PAGES = [
  "/",
  "/centre-d-apprentissage/",
  "/machines/",
  "/agenda/",
  "/adherer/",
  "/entreprises/",
  "/reseau-de-faiseurs/",
  "/laboratoire/",
  "/club-fabriquer-demain/",
  "/le-blog/",
  "/actions-et-projets/",
  "/le-lieu/",
  "/la-charte-d-un-fablab/",
  "/contact/",
  "/documents/",
  "/mentions-legales/",
  "/confidentialite/",
  "/accessibilite/",
];

/** The menu, as the bureau sets it. */
const MENU: { texte: string; lien: string }[] = JSON.parse(readFileSync("contenu/reglages/site.json", "utf8")).menu;

const LOCAL = new Set(["127.0.0.1", "localhost"]);

/** Console errors, uncaught exceptions and requests to any other host, collected while the test runs. */
function surveiller(page: Page) {
  const erreurs: string[] = [];
  const dehors: string[] = [];
  page.on("console", (m) => m.type() === "error" && erreurs.push(`${m.text()} ${m.location().url}`));
  page.on("pageerror", (e) => erreurs.push(String(e)));
  page.on("request", (r) => {
    const url = new URL(r.url());
    if ((url.protocol === "http:" || url.protocol === "https:") && !LOCAL.has(url.hostname)) dehors.push(r.url());
  });
  return { erreurs, dehors };
}

/** Serious and critical axe violations, once the scroll reveals have settled. */
async function violations(page: Page) {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.evaluate(() => document.querySelectorAll("[data-reveal]").forEach((e) => e.classList.add("is-visible")));
  // WebKit may start a fade-in before it applies the reduced motion just asked for: measured mid-fade, a text fails
  // its contrast. Wait for the end of every finite animation first.
  await page.evaluate(() =>
    Promise.all(
      document
        .getAnimations()
        .filter((a) => a.effect?.getComputedTiming().endTime !== Infinity)
        .map((a) => a.finished.catch(() => undefined)),
    ),
  );
  const axe = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
  return axe.violations
    .filter((v) => v.impact === "serious" || v.impact === "critical")
    .map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(" ")).join(", ")}`);
}

/** The first link of a list page that leads to a detail page under the same path. */
async function premierLien(page: Page, liste: string): Promise<string> {
  await page.goto(liste);
  const href = await page
    .locator(`main a[href^="${liste}"]:not([href="${liste}"]):not([href*="?"]):not([href*="#"])`)
    .first()
    .getAttribute("href");
  expect(href, `a detail page linked from ${liste}`).toBeTruthy();
  return href!;
}

// The booking pages (PHP) are not part of the build: nobody has taken a place unless a test says otherwise.
test.beforeEach(({ page }) => page.route("**/reserver/places.php", (route) => route.fulfill({ json: { places: {} } })));

async function verifierPage(page: Page, path: string) {
  const { erreurs, dehors } = surveiller(page);
  const response = await page.goto(path);
  expect(response?.status()).toBe(200);
  await expect(page.locator("h1")).toHaveCount(1);
  // PDFs open in the same tab: no link to a PDF carries a target.
  await expect(page.locator('a[href$=".pdf"][target]')).toHaveCount(0);
  // The site's CSP (script-src 'self', deploy/nginx-lefablab.conf) would refuse any script written in the page.
  const enLigne = await page.evaluate(() => [
    ...[...document.scripts].filter((s) => !s.src && !s.type.includes("json")).map((s) => s.outerHTML.slice(0, 80)),
    ...[...document.querySelectorAll("*")].flatMap((e) =>
      [...e.attributes].filter((a) => a.name.startsWith("on")).map((a) => `${e.tagName} ${a.name}`),
    ),
  ]);
  expect(enLigne, "no inline script nor on… handler").toEqual([]);
  await page.setViewportSize({ width: 320, height: 800 });
  const debord = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(debord, "no horizontal scroll at 320 px").toBeLessThanOrEqual(0);
  await page.setViewportSize({ width: 1280, height: 800 });
  expect(await violations(page)).toEqual([]);
  expect(erreurs).toEqual([]);
  expect(dehors, "nothing is loaded from another host").toEqual([]);
}

for (const path of PAGES) {
  test(`${path} loads cleanly, stays local and is accessible`, async ({ page }) => {
    await verifierPage(page, path);
  });
}

for (const liste of ["/machines/", "/agenda/", "/le-blog/", "/actions-et-projets/"]) {
  test(`a detail page of ${liste} loads cleanly, stays local and is accessible`, async ({ page }) => {
    await verifierPage(page, await premierLien(page, liste));
  });
}

test("unknown page answers 404 with the site frame and ways back", async ({ page }) => {
  const { erreurs, dehors } = surveiller(page);
  const response = await page.goto("/cette-page-n-existe-pas/");
  expect(response?.status()).toBe(404);
  await expect(page.locator("h1")).toHaveText(/pièce n.est pas sur l.établi/);
  await expect(page.locator("main .b-carte a")).toHaveCount(4);
  expect(await violations(page)).toEqual([]);
  // The only error is the 404 of the document itself.
  expect(erreurs.filter((e) => !e.includes("/cette-page-n-existe-pas/"))).toEqual([]);
  expect(dehors).toEqual([]);
});

test("the opening state is written in the top bar and the footer", async ({ page }) => {
  await page.goto("/machines/");
  const etats = page.locator("[data-etat-ouverture]");
  expect(await etats.count()).toBeGreaterThanOrEqual(2);
  for (const etat of await etats.all()) {
    await expect(etat).toBeVisible();
    // « Aujourd'hui, horaires dans l'agenda » on the 3rd Saturday, whose hours only the agenda gives.
    await expect(etat).toHaveText(/^(Ouvert|Fermé|Aujourd)/);
    await expect(etat).toHaveAttribute("data-ouvert", /^(oui|non|agenda)$/);
  }
  await expect(page.locator(".utilitaire [data-etat-ouverture]")).toBeVisible();
  await expect(page.locator("footer [data-etat-ouverture]")).toBeVisible();
  await page.goto("/contact/");
  await expect(page.locator(".acces [data-etat-ouverture]")).toHaveText(/^(Ouvert|Fermé|Aujourd)/);
});

test("an announcement with a last day leaves on its own the next day, even before a new build", async ({ page }) => {
  const reglages = JSON.parse(readFileSync(new URL("../contenu/reglages/site.json", import.meta.url), "utf8"));
  const { visible, jusqua } = (reglages.annonce ?? {}) as { visible?: boolean; jusqua?: string };
  test.skip(!visible || !jusqua, "no announcement with a last day in the content");
  test.skip(jourParis(new Date()) > jusqua!, "built after its last day: the build already leaves the strip out");
  // Built on or before its last day: the page carries the strip and the script that drops it.
  expect(await (await page.request.get("/")).text()).toContain('class="annonce"');
  // 11:00 UTC is noon or 1 pm in Nîmes: the same calendar day, summer or winter.
  const midi = (decalage: number) => new Date(Date.parse(`${jusqua}T11:00:00Z`) + decalage * 86_400_000);
  await page.clock.setFixedTime(midi(0));
  await page.goto("/");
  await expect(page.locator(".annonce")).toBeVisible();
  // The next day: gone, although the page was built with it.
  await page.clock.setFixedTime(midi(1));
  await page.goto("/");
  await expect(page.locator(".annonce")).toHaveCount(0);
});

/** A window as src/blocs/fenetre.tsx draws it, its photo tagged so the test sees when it is fetched. */
const fenetre = (id: string, jusqua = "") =>
  `<dialog class="b-fenetre" aria-labelledby="${id}-titre" data-fenetre="${id}"${jusqua ? ` data-jusqua="${jusqua}"` : ""}>` +
  `<form method="dialog" class="b-fenetre__fermer"><button type="submit" aria-label="Fermer l'annonce">×</button></form>` +
  `<img src="/og-lefablab.png?photo=${id}" width="1200" height="630" alt="" loading="lazy" decoding="async" class="b-fenetre__photo">` +
  `<div class="b-fenetre__corps"><p class="surtitre">À la une</p><h2 id="${id}-titre">Annonce ${id}</h2></div></dialog>`;

/** /le-lieu/ with two windows and one past its last day (no page of the content has one yet); returns the photos fetched. */
async function avecFenetres(page: Page) {
  await page.route("**/le-lieu/", async (route) => {
    const reponse = await route.fetch();
    const html = (await reponse.text()).replace(
      "</main>",
      `${fenetre("une")}${fenetre("deux")}${fenetre("passee", "2026-12-01")}</main>`,
    );
    await route.fulfill({ response: reponse, body: html });
  });
  const photos: string[] = [];
  page.on("request", (r) => {
    const id = new URL(r.url()).searchParams.get("photo");
    if (id) photos.push(id);
  });
  return photos;
}

test("announcement windows open one at a time, and only the open one fetches its photo", async ({ page }) => {
  const photos = await avecFenetres(page);
  await page.goto("/le-lieu/");
  const ouvertes = page.locator("dialog[open]");
  await expect(ouvertes).toHaveCount(1);
  await expect(ouvertes).toHaveAttribute("data-fenetre", "une");
  await expect.poll(() => photos).toContain("une");
  await page.waitForLoadState("networkidle");
  expect(photos, "closed windows wait for their turn without downloading").toEqual(["une"]);
  // One Échap closes it, and no second window was hiding under it.
  await page.keyboard.press("Escape");
  await expect(ouvertes).toHaveCount(0);
  // The next visit in this tab shows the second one; the window past its last day never opens.
  await page.reload();
  await expect(ouvertes).toHaveCount(1);
  await expect(ouvertes).toHaveAttribute("data-fenetre", "deux");
  expect(photos).not.toContain("passee");
});

test("printed with an announcement window open, the page prints and not the window", async ({ page, browserName }) => {
  await avecFenetres(page);
  await page.goto("/le-lieu/");
  await expect(page.locator("dialog[open]")).toHaveCount(1);
  await page.emulateMedia({ media: "print" });
  await expect(page.locator("dialog[open]")).toBeHidden();
  await expect(page.locator("h1")).toBeVisible();
  // Only Chromium prints to PDF: as many sheets as with the window closed (open, it printed alone on each of them).
  if (browserName !== "chromium") return;
  const feuilles = (pdf: Buffer) => (pdf.toString("latin1").match(/\/Type\s*\/Page[^s]/g) ?? []).length;
  const ouverte = feuilles(await page.pdf());
  await page.emulateMedia({ media: "screen" });
  await page.keyboard.press("Escape");
  await expect(page.locator("dialog[open]")).toHaveCount(0);
  expect(ouverte).toBe(feuilles(await page.pdf()));
});

test("the club's offers table scrolls sideways on a small phone, shows it at its edges, and keeps prices in their offer", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto("/club-fabriquer-demain/");
  const cadre = page.locator(".b-tableau__cadre");
  // The band is the landmark named by the title; the scrolling frame inside it is a group, not a second region.
  expect((await new AxeBuilder({ page }).withRules(["landmark-unique"]).analyze()).violations).toEqual([]);
  await expect(cadre).toHaveAttribute("data-defile", "droite");
  // From the keyboard too: Tab reaches it and the arrows scroll it to its end (held a moment: WebKit scrolls while a key is down).
  await cadre.focus();
  await page.keyboard.press("Shift+Tab");
  await page.keyboard.press("Tab");
  await expect(cadre).toBeFocused();
  for (let i = 0; i < 4; i++) await page.keyboard.press("ArrowRight", { delay: 50 });
  await expect(cadre).toHaveAttribute("data-defile", "gauche");
  const prixDebordent = () =>
    page
      .locator(".b-tableau__prix")
      .evaluateAll((ps) => ps.filter((p) => p.scrollWidth > p.clientWidth).map((p) => p.textContent));
  expect(await prixDebordent()).toEqual([]);
  await page.setViewportSize({ width: 1280, height: 800 });
  await expect(cadre).not.toHaveAttribute("data-defile");
  expect(await prixDebordent()).toEqual([]);
});

test("a table of four offers with long prices scrolls on a phone and no price leaves its column", async ({ page }) => {
  // A fourth offer and long prices, written with the no-break spaces of the build's typography pass.
  await page.route("**/club-fabriquer-demain/", async (route) => {
    const reponse = await route.fetch();
    const html = (await reponse.text())
      .replace('style="--colonnes:3"', 'style="--colonnes:4"')
      .replace(/(<span class="b-tableau__prix">)[^<]*/, (_, debut) => `${debut}40\u00a0€/h ou 350\u00a0€ les 10\u00a0h`)
      .replace(
        "</tr></thead>",
        '<th scope="col"><span class="b-tableau__nom">Platine</span><span class="b-tableau__prix">2\u202f400\u00a0€ HT</span></th></tr></thead>',
      )
      .replace(/<\/td><\/tr>/g, "</td><td>Sur devis</td></tr>");
    await route.fulfill({ response: reponse, body: html });
  });
  for (const largeur of [320, 414, 1280]) {
    await page.setViewportSize({ width: largeur, height: 800 });
    await page.goto("/club-fabriquer-demain/");
    await expect(page.locator(".b-tableau thead th")).toHaveCount(5);
    if (largeur < 1280) await expect(page.locator(".b-tableau__cadre")).toHaveAttribute("data-defile", "droite");
    const debordent = await page
      .locator(".b-tableau__prix")
      .evaluateAll((ps) => ps.filter((p) => p.scrollWidth > p.clientWidth).map((p) => p.textContent));
    expect(debordent, `at ${largeur} px`).toEqual([]);
  }
});

test("with wider text spacing (WCAG 1.4.12), the two buttons stay in the header bar and on the screen", async ({
  page,
}) => {
  await page.goto("/");
  await page.addStyleTag({
    content:
      "* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }",
  });
  for (const largeur of [1260, 1300, 1340, 1380, 1440]) {
    await page.setViewportSize({ width: largeur, height: 900 });
    const bouton = (await page.locator(".barre__actions .btn").last().boundingBox())!;
    const barre = (await page.locator(".entete .barre").boundingBox())!;
    expect(bouton.x + bouton.width, `at ${largeur} px`).toBeLessThanOrEqual(
      Math.min(barre.x + barre.width, largeur) + 0.5,
    );
  }
});

test("main navigation leads to each section and marks the current one", async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto("/");
  const nav = page.getByRole("navigation", { name: "Navigation principale" });
  const liens = await nav
    .locator("ul a")
    .evaluateAll((as) => as.map((a) => ({ href: a.getAttribute("href")!, nom: a.textContent!.trim() })));
  expect(liens.map((l) => l.href)).toEqual(MENU.map((m) => m.lien));
  for (const { href, nom } of liens) {
    await nav.getByRole("link", { name: nom, exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`${href}$`));
    await expect(page.locator("h1")).toBeVisible();
    await expect(nav.getByRole("link", { name: nom, exact: true })).toHaveAttribute("aria-current", "page");
  }
});

test("mobile menu opens, is reachable and closes with the keyboard", async ({ page, browserName }) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto("/");
  const bouton = page.getByRole("button", { name: "Menu" });
  const nav = page.getByRole("navigation", { name: "Navigation principale" });
  await expect(nav).toBeHidden();
  await bouton.focus();
  await page.keyboard.press("Enter");
  await expect(bouton).toHaveAttribute("aria-expanded", "true");
  await expect(nav).toBeVisible();
  // Safari moves to links with Option-Tab (Tab alone skips them unless the reader turned that setting on).
  await page.keyboard.press(browserName === "webkit" ? "Alt+Tab" : "Tab");
  await expect(nav.getByRole("link", { name: "Réserver une machine", exact: true })).toBeFocused();
  await page.keyboard.press("Escape");
  await expect(bouton).toHaveAttribute("aria-expanded", "false");
  await expect(nav).toBeHidden();
  await expect(bouton).toBeFocused();
});

// WCAG 2.4.11: the open panel covers the top of the page, so tabbing past its last link closes it.
test("the mobile menu closes when the focus leaves it, so nothing focused hides under it", async ({
  page,
  browserName,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto("/");
  const bouton = page.getByRole("button", { name: "Menu" });
  const nav = page.getByRole("navigation", { name: "Navigation principale" });
  await bouton.focus();
  await page.keyboard.press("Enter");
  await expect(nav).toBeVisible();
  const arrets = await nav.locator("a").count();
  for (let i = 0; i <= arrets; i++) await page.keyboard.press(browserName === "webkit" ? "Alt+Tab" : "Tab");
  await expect(bouton).toHaveAttribute("aria-expanded", "false");
  await expect(nav).toBeHidden();
  const visible = await page.evaluate(() => {
    const el = document.activeElement!;
    const r = el.getBoundingClientRect();
    const dessus = document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2);
    return !!dessus && (dessus === el || el.contains(dessus));
  });
  expect(visible, "the focused element is the one drawn at its place").toBe(true);
});

test("under the CSP that nginx sends, no script is refused and the page still works", async ({ page }) => {
  const conf = readFileSync(new URL("../deploy/nginx-lefablab.conf", import.meta.url), "utf8");
  const csp = /map \$uri \$lefablab_csp \{\s*default "([^"]+)"/.exec(conf)![1];
  expect(csp).toContain("script-src 'self';");
  await page.route("**/*", async (route) => {
    if (route.request().resourceType() !== "document") return route.continue();
    const reponse = await route.fetch();
    await route.fulfill({ response: reponse, headers: { ...reponse.headers(), "content-security-policy": csp } });
  });
  await page.addInitScript(() => {
    const w = window as unknown as { refus: string[] };
    w.refus = [];
    document.addEventListener("securitypolicyviolation", (e) =>
      w.refus.push(`${e.effectiveDirective} ${e.blockedURI}`),
    );
  });
  await page.setViewportSize({ width: 375, height: 812 });
  await page.goto("/");
  await expect(page.locator("html")).toHaveClass(/\bjs\b/);
  // Built, the before-paint script has a hashed name under /_astro/ (cached for good by nginx, so no revalidation
  // delays the first paint); /src/scripts/ is the dev server's address.
  await expect(page.locator('head script[src*="avant-affichage"]')).toHaveAttribute(
    "src",
    /^\/(_astro\/avant-affichage\.[\w-]+|src\/scripts\/avant-affichage)\.js$/,
  );
  await expect(page.locator(".utilitaire [data-etat-ouverture]")).toHaveText(/^(Ouvert|Fermé|Aujourd)/);
  await page.getByRole("button", { name: "Menu" }).click();
  await expect(page.getByRole("navigation", { name: "Navigation principale" })).toBeVisible();
  expect(await page.evaluate(() => (window as unknown as { refus: string[] }).refus)).toEqual([]);
});

/** The page module and its chunks (build: /_astro/…, dev: ?…type=script); not the classic scripts of src/scripts/. */
const moduleDeLaPage = (url: URL) =>
  /^\/_astro\/(?!avant-affichage\.|annonce\.).+\.js$/.test(url.pathname) || url.search.includes("type=script");

test("pieces that settle in on scroll are printed, and show without the page module after a moment", async ({
  page,
}) => {
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/machines/");
  const derniere = page.locator("main [data-reveal]").last();
  await expect(derniere).toHaveCSS("opacity", "0");
  await page.emulateMedia({ media: "print", reducedMotion: "no-preference" });
  await expect(derniere).toHaveCSS("opacity", "1");
  // Module refused (the classic scripts still run): the CSS safety net shows them after 3 s.
  await page.emulateMedia({ media: "screen", reducedMotion: "no-preference" });
  await page.route(moduleDeLaPage, (r) => r.abort());
  await page.goto("/machines/");
  await expect(page.locator("html")).toHaveClass(/\bjs\b/);
  await expect(derniere).toHaveCSS("opacity", "1", { timeout: 8000 });
});

test("pieces the safety net has shown stay shown when the page module comes late", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "no-preference" });
  let lacher!: () => void;
  const tenu = new Promise<void>((ok) => (lacher = ok));
  await page.route(moduleDeLaPage, async (r) => {
    await tenu;
    await r.continue();
  });
  // The held module also holds back DOMContentLoaded and load.
  await page.goto("/machines/", { waitUntil: "commit" });
  // Out of sight, so only the safety net can have shown it.
  const derniere = page.locator("main [data-reveal]").last();
  await expect(derniere).toHaveCSS("opacity", "1", { timeout: 8000 });
  lacher();
  await expect(page.locator("html")).toHaveClass(/\bjs-pret\b/);
  const plusBasse = await derniere.evaluate(async (el) => {
    let min = 1;
    for (const fin = performance.now() + 500; performance.now() < fin; await new Promise(requestAnimationFrame)) {
      min = Math.min(min, Number(getComputedStyle(el).opacity));
    }
    return min;
  });
  expect(plusBasse, "no fade out once the module watches it").toBe(1);
});

test("small links outside running text take 44 px under the finger, neighbours included", async ({ page }) => {
  // Phones, and a tablet for the next workshop of the top bar (shown from 760 px).
  for (const [largeur, chemin] of [
    [375, "/"],
    [375, await premierLien(page, "/machines/")],
    [375, "/contact/"],
    [375, "/machines/"],
    [375, "/mentions-legales/"],
    [375, "/le-lieu/"],
    [1024, "/"],
  ] as const) {
    await page.setViewportSize({ width: largeur, height: 812 });
    await page.goto(chemin);
    // Along a vertical line through each link, the pixels where a tap lands on it (covering boxes count).
    const zones = await page.evaluate(() =>
      [
        ...document.querySelectorAll<HTMLElement>(
          ".utilitaire__tel, .utilitaire__prochain a, .annonce a, .fiche__retour, .pied a, .plaque__lignes a, .lien-fleche, .tarifs tbody th a, .legal__menu a, .partenaire h4 a",
        ),
      ]
        .filter((a) => a.getClientRects().length && !a.closest(".carte-lien"))
        .map((a) => {
          a.scrollIntoView({ block: "center" });
          const r = a.getClientRects()[0];
          let haut = 0;
          for (let y = Math.floor(r.top) - 30; y <= r.bottom + 30; y++) {
            const e = document.elementFromPoint(r.left + Math.min(10, r.width / 2), y);
            if (e && (e === a || a.contains(e))) haut++;
          }
          return { lien: a.textContent!.trim().slice(0, 30), haut };
        }),
    );
    expect(zones.length).toBeGreaterThan(5);
    expect(
      zones.filter((z) => z.haut < 44),
      `${chemin} at ${largeur} px`,
    ).toEqual([]);
  }
});

test("agenda filters narrow the list, announce the count and live in the URL", async ({ page }) => {
  await page.goto("/agenda/");
  const racine = page.locator(".agenda[data-filtres]");
  const compte = racine.locator("[data-compte]");
  await expect(compte).toHaveAttribute("aria-live", "polite");
  const total = await racine.locator("[data-item]:not([hidden])").count();
  expect(total).toBeGreaterThan(0);

  const puce = racine.locator('button[data-filtre="pole"]').first();
  const pole = (await puce.getAttribute("data-valeur"))!;
  await puce.click();
  await expect(puce).toHaveAttribute("aria-pressed", "true");
  await expect(page).toHaveURL(new RegExp(`[?&]pole=${pole}(&|$)`));
  const visibles = racine.locator("[data-item]:not([hidden])");
  const n = await visibles.count();
  expect(n).toBeGreaterThan(0);
  expect(n).toBeLessThanOrEqual(total);
  expect(await visibles.evaluateAll((els) => els.map((e) => (e as HTMLElement).dataset.pole))).toEqual(
    Array(n).fill(pole),
  );
  await expect(compte).toHaveText(new RegExp(`^${n} `));

  // The choice survives a reload (shared link).
  await page.reload();
  await expect(racine.locator(`button[data-filtre="pole"][data-valeur="${pole}"]`)).toHaveAttribute(
    "aria-pressed",
    "true",
  );
  await expect(racine.locator("[data-item]:not([hidden])")).toHaveCount(n);

  // Pressed again, the chip lets go and the URL forgets it.
  await racine.locator(`button[data-filtre="pole"][data-valeur="${pole}"]`).click();
  await expect(page).not.toHaveURL(/[?&]pole=/);
  await expect(racine.locator("[data-item]:not([hidden])")).toHaveCount(total);

  const places = racine.locator('button[data-filtre="places"]');
  if (await places.count()) {
    await places.click();
    await expect(page).toHaveURL(/[?&]places=oui(&|$)/);
    const libres = await racine
      .locator("[data-item]:not([hidden])")
      .evaluateAll((els) => els.map((e) => (e as HTMLElement).dataset.places));
    expect(libres.length).toBeGreaterThan(0);
    expect(new Set(libres)).toEqual(new Set(["oui"]));
  }
});

test("an unknown filter value in a link shows the whole agenda", async ({ page }) => {
  await page.goto("/agenda/?pole=inconnu");
  const racine = page.locator(".agenda[data-filtres]");
  await expect(racine.locator('button[aria-pressed="true"]')).toHaveCount(0);
  await expect(racine.locator("[data-vide]")).toBeHidden();
});

test("after a choice with no result, « show everything » keeps the keyboard in the filters", async ({ page }) => {
  await page.goto("/agenda/");
  const racine = page.locator(".agenda[data-filtres]");
  // A pole and a public that no upcoming session shares, read from the page.
  const vide = await racine.evaluate((r) => {
    const valeurs = (cle: string) =>
      [...r.querySelectorAll<HTMLElement>(`button[data-filtre="${cle}"]`)].map((b) => b.dataset.valeur);
    const paires = new Set(
      [...r.querySelectorAll<HTMLElement>("[data-item]:not([hidden])")].map(
        (i) => `${i.dataset.pole}|${i.dataset.public}`,
      ),
    );
    for (const pole of valeurs("pole"))
      for (const pub of valeurs("public")) if (!paires.has(`${pole}|${pub}`)) return `?pole=${pole}&public=${pub}`;
    return "";
  });
  test.skip(!vide, "every pole meets every public in the agenda");
  await page.goto(`/agenda/${vide}`);
  const tout = racine.locator("[data-tout]");
  await expect(tout).toBeVisible();
  await tout.focus();
  await page.keyboard.press("Enter");
  await expect(racine.locator("[data-vide]")).toBeHidden();
  await expect(racine.locator("button[data-filtre]").first()).toBeFocused();
  await expect(page).not.toHaveURL(/[?&](pole|public)=/);
});

test("the agenda can be subscribed to as a calendar", async ({ page, request }) => {
  await page.goto("/agenda/");
  await expect(page.locator('main a[href="/agenda.ics"]').first()).toBeVisible();
  const ics = await request.get("/agenda.ics");
  expect(ics.ok()).toBe(true);
  expect(ics.headers()["content-type"]).toContain("text/calendar");
  expect(await ics.text()).toMatch(/^BEGIN:VCALENDAR/);
});

test("the news can be followed by RSS, and each article of the feed is on the site", async ({ page, request }) => {
  await page.goto("/");
  await expect(page.locator('link[rel="alternate"][type="application/rss+xml"]')).toHaveAttribute(
    "href",
    "/le-blog/rss.xml",
  );
  const rss = await (await request.get("/le-blog/rss.xml")).text();
  expect(rss).toMatch(/^<\?xml version="1\.0" encoding="UTF-8"\?>\n<rss version="2\.0"/);
  const articles = [
    ...rss.matchAll(/<item><title>[^<]+<\/title><link>https?:\/\/[^/]+(\/le-blog\/[^<]+\/)<\/link>/g),
  ].map((m) => m[1]);
  expect(articles.length).toBeGreaterThan(0);
  for (const a of articles.slice(0, 3)) expect((await request.get(a)).ok(), a).toBe(true);
});

test("an article with a photo is shared with it, a JPEG of the size it announces", async ({ page }) => {
  await page.goto("/le-blog/");
  const liens = await page
    .locator('main a[href^="/le-blog/"]:not([href="/le-blog/"])')
    .evaluateAll((as) => [...new Set(as.map((a) => a.getAttribute("href")))]);
  let avecPhoto: string | undefined;
  for (const lien of liens.slice(0, 10)) {
    await page.goto(lien!);
    if (await page.locator(".fiche__photo img").count()) {
      avecPhoto = lien!;
      break;
    }
  }
  test.skip(!avecPhoto, "no photo among the latest articles");
  const meta = (p: string) => page.locator(`meta[property="${p}"]`).getAttribute("content");
  expect(await meta("og:type")).toBe("article");
  expect(await meta("article:published_time")).toBe(
    await page.locator(".fiche time[datetime]").first().getAttribute("datetime"),
  );
  expect(await meta("og:image:alt")).toBe(await page.locator(".fiche__photo img").getAttribute("alt"));
  const image = new URL((await meta("og:image"))!);
  const vue = await page.evaluate(async (src) => {
    const r = await fetch(src);
    const img = new Image();
    img.src = URL.createObjectURL(await r.blob());
    await img.decode();
    return { type: r.headers.get("content-type"), largeur: img.naturalWidth, hauteur: img.naturalHeight };
  }, image.pathname + image.search);
  expect(vue).toEqual({
    type: "image/jpeg",
    largeur: Number(await meta("og:image:width")),
    hauteur: Number(await meta("og:image:height")),
  });
});

test("the home page tells search engines who and where the FabLab is, from the settings only", async ({ page }) => {
  const reglages = JSON.parse(readFileSync(new URL("../contenu/reglages/site.json", import.meta.url), "utf8"));
  await page.goto("/");
  const donnees = (await page.locator('script[type="application/ld+json"]').allTextContents()).map((t) =>
    JSON.parse(t),
  );
  const lieu = donnees.find((d) => d["@type"] === "LocalBusiness");
  expect(lieu).toMatchObject({
    name: reglages.nom,
    email: reglages.email,
    address: { streetAddress: reglages.adresse.rue, postalCode: reglages.adresse.codePostal },
  });
  // Mornings are by appointment, which opening hours in schema.org would hide.
  expect(lieu).not.toHaveProperty("openingHoursSpecification");
});

test("each space of the workshop has its rules, its machines and a link to it", async ({ page }) => {
  await page.goto("/machines/");
  const acces = page.getByRole("navigation", { name: "Espaces de l'atelier" }).getByRole("link");
  const espaces = page.locator(".espace");
  expect(await acces.count()).toBe(await espaces.count());
  // A space without any rule has no empty list, which would leave a blank.
  await expect(page.locator(".espace__regles:not(:has(dt))")).toHaveCount(0);
  await acces.last().click();
  await expect(espaces.last()).toBeInViewport();
  // « Réserver » leads each space to its own place in the booking pages.
  const boutons = await page
    .locator(".espace__fiche a.btn")
    .evaluateAll((as) => as.map((a) => [a.closest(".espace")!.id, a.getAttribute("href")]));
  expect(boutons.length).toBeGreaterThan(0);
  for (const [espace, lien] of boutons) expect(lien).toBe(`/reserver/#${espace!.replace("espace-", "")}`);
  // Every machine of the catalogue is under one space, once.
  const fiches = await page
    .locator(".espace a[href^='/machines/']")
    .evaluateAll((as) => as.map((a) => a.getAttribute("href")));
  const attendues = readdirSync("contenu/machines").map((f) => `/machines/${f.replace(".json", "")}/`);
  expect([...fiches].sort()).toEqual(attendues.sort());
});

test("the calendar opens on a month with a session and turns its pages with the buttons", async ({ page }) => {
  await page.goto("/centre-d-apprentissage/");
  const calendrier = page.locator("[data-calendrier]");
  const mois = calendrier.locator("[data-mois]:visible");
  await expect(mois).toHaveCount(1);
  const seances = await calendrier.locator("[data-seance]").count();
  if (seances) expect(await mois.locator("[data-seance]").count()).toBeGreaterThan(0);
  const suivant = calendrier.getByRole("button", { name: "Mois suivant" });
  const total = await calendrier.locator("[data-mois]").count();
  // With the keyboard: Safari does not focus a button clicked with the mouse.
  for (let i = 0; i < total && (await suivant.isEnabled()); i++) await suivant.press("Enter");
  await expect(calendrier.locator("[data-mois]").last()).toBeVisible();
  await expect(calendrier.locator("[data-calendrier-courant]")).toHaveText(await mois.locator("h3").innerText());
  // At the last month the button used goes off: the keyboard stays on the calendar.
  if (total > 1) await expect(calendrier.getByRole("button", { name: "Mois précédent" })).toBeFocused();
});

test("the slideshow of the home page moves one slide at a time", async ({ page }) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/");
  const diaporama = page.locator("[data-diaporama]").first();
  const [avant, apres] = [diaporama.locator('[data-pas="-1"]'), diaporama.locator('[data-pas="1"]')];
  await expect(avant).toBeDisabled();
  await apres.click();
  await expect(avant).toBeEnabled();
  expect(await diaporama.locator("[data-diaporama-piste]").evaluate((p) => p.scrollLeft)).toBeGreaterThan(0);
});

// The site is static: the places come from the booking pages (editeur/membres/places.php), stood in for here.
test("a session registered with an account shows its places live, then its waiting list", async ({ page, request }) => {
  // From the pages themselves: /reservations.json forgets a session 60 days after its day.
  const seances: { id: string; date: string }[] = [];
  for (const f of readdirSync("contenu/evenements")) {
    const html = await (await request.get(`/agenda/${f.replace(".md", "")}/`)).text();
    const date = /id="inscription"[^>]*data-jour-seance="([\d-]+)"[^>]*data-reservation/.exec(html)?.[1];
    if (date && html.includes("etat--places")) seances.push({ id: f.replace(".md", ""), date });
  }
  const inscrites = seances.sort((a, b) => a.date.localeCompare(b.date));
  const prochaine = inscrites.find((s) => s.date > jourParis(new Date()));
  const id = (prochaine ?? inscrites[0])?.id ?? "";
  test.skip(!id, "no session is registered with an account");
  // None to come: the page of a past one is served as it was before its day, without the link that left it since.
  if (!prochaine) {
    await page.route(`**/agenda/${id}/`, async (route) => {
      const reponse = await route.fetch();
      const html = (await reponse.text())
        .replace(/data-jour-seance="[^"]*"/, 'data-jour-seance="2999-12-31"')
        .replaceAll("data-si-a-venir hidden", "data-si-a-venir");
      await route.fulfill({ response: reponse, body: html });
    });
  }
  const inscription = page.locator("#inscription");
  const bouton = inscription.locator("[data-inscrire]");
  const etat = inscription.locator(".etat");
  const lien = page.locator('.fiche__tete a[href="#inscription"]');
  const repondre = (reponse: object) => page.route("**/reserver/places.php", (route) => route.fulfill(reponse));

  // Out of reach (a preview of the site alone): the page keeps what its sheet says.
  await repondre({ status: 404, body: "" });
  const panne = page.waitForResponse("**/reserver/places.php");
  await page.goto(`/agenda/${id}/`);
  await panne;
  await expect(bouton).toHaveText("S’inscrire");
  await expect(bouton).toHaveAttribute("href", `/reserver/seance.php?id=${id}`);
  await expect(etat).toHaveText("Places disponibles");
  // Under the title, a link leads down to it.
  if (prochaine) {
    // On a line of its own: among the labels, it wrapped when they changed and moved the whole page (CLS 0.37).
    await expect(page.locator(".fiche__etiquettes [data-inscrire]")).toHaveCount(0);
    await expect(lien).toHaveText("S’inscrire");
    await lien.click();
    await expect(bouton).toBeInViewport();
  }

  await repondre({ json: { places: { [id]: { restantes: 1, complet: false } } } });
  await page.reload();
  await expect(etat).toHaveText("Encore 1 place");

  await repondre({ json: { places: { [id]: { restantes: 0, complet: true } } } });
  await page.reload();
  await expect(etat).toHaveText("Complet");
  await expect(inscription.getByRole("heading", { name: "Cette séance est complète" })).toBeVisible();
  await expect(bouton).toHaveText("Rejoindre la liste d’attente");
  await expect(page.locator(".fiche__tete .etat")).toHaveText("Complet");
  if (prochaine) await expect(lien).toHaveText("Rejoindre la liste d’attente");
  expect(await violations(page)).toEqual([]);

  if (prochaine) {
    await page.goto("/centre-d-apprentissage/");
    await expect(page.locator(`[data-calendrier] [data-seance="${id}"] strong`)).toHaveJSProperty("hidden", false);
    await page.goto("/agenda/");
    const ligne = page.locator(`.agenda [data-seance="${id}"]`);
    await expect(ligne.locator(".etat")).toHaveText("Complet");
    await expect(ligne.getByRole("link", { name: /^Rejoindre la liste d’attente/ })).toBeVisible();
    // The filter was applied before the answer came: the full session leaves the list then.
    await page.goto("/agenda/?places=oui");
    await expect(ligne).toBeHidden();
  }
  await page.unroute(`**/agenda/${id}/`);
  // A page older than the session's day: no way left to register, in the text nor under the title, nor any place.
  await page.clock.setFixedTime("2999-01-01T12:00:00Z");
  await page.goto(`/agenda/${id}/`);
  await expect(bouton).toBeHidden();
  await expect(lien).toBeHidden();
  await expect(page.locator(".fiche__tete .etat")).toBeHidden();
});

// The contract of public/contact.php (formulaire=inscription): names, limits, hidden context and time trap.
test("a session with a registration form posts the fields contact.php expects", async ({ page, request }) => {
  const fiches = readdirSync("contenu/evenements").map((f) => `/agenda/${f.replace(".md", "")}/`);
  let adresse = "";
  for (const href of fiches) {
    const html = await (await request.get(href)).text();
    if (html.includes("data-inscription") && !html.includes('name="attente"')) {
      adresse = href;
      break;
    }
  }
  test.skip(!adresse, "no session takes registrations through the form");
  // The session may be past, and its form closed: the page is served as it was before that day.
  await page.route(`**${adresse}*`, async (route) => {
    const reponse = await route.fetch();
    const html = (await reponse.text())
      .replace(/data-jour-seance="[^"]*"/, 'data-jour-seance="2999-12-31"')
      .replaceAll("data-si-a-venir hidden", "data-si-a-venir");
    await route.fulfill({ response: reponse, body: html });
  });
  await page.goto(adresse);
  const form = page.locator("form[data-inscription]");
  await expect(form).toHaveAttribute("action", "/contact.php");
  await expect(form).toHaveAttribute("method", "post");
  const noms = await form.locator("[name]").evaluateAll((els) => els.map((e) => e.getAttribute("name")).sort());
  expect(noms).toEqual([
    "atelier",
    "atelierDate",
    "atelierTitre",
    "email",
    "formulaire",
    "message",
    "nom",
    "prenom",
    "site_web",
    "t",
    "telephone",
  ]);
  await expect(form.locator("[name=formulaire]")).toHaveValue("inscription");
  const id = adresse.split("/").filter(Boolean).at(-1)!;
  await expect(form.locator("[name=atelier]")).toHaveValue(id);
  expect(id).toMatch(/^[a-z0-9][a-z0-9_-]{0,199}$/);
  expect((await form.locator("[name=atelierTitre]").inputValue()).length).toBeLessThanOrEqual(200);
  expect((await form.locator("[name=atelierDate]").inputValue()).length).toBeLessThanOrEqual(40);
  for (const [nom, max] of [
    ["prenom", "80"],
    ["nom", "120"],
    ["telephone", "30"],
    ["message", "4000"],
  ] as const) {
    await expect(form.locator(`[name=${nom}]`)).toHaveAttribute("maxlength", max);
  }
  for (const nom of ["prenom", "nom", "email"])
    await expect(form.locator(`[name=${nom}]`)).toHaveAttribute("required", "");
  // Empty until the send, and so without JavaScript (contact.php accepts it then).
  await expect(form.locator("[name=t]")).toHaveValue("");

  const ld = JSON.parse((await page.locator('script[type="application/ld+json"]').textContent()) ?? "{}");
  expect(ld["@type"]).toBe("Event");
  expect(ld.url).toContain(adresse);
  // The sessions of one workshop share their heading: the tab title says which day.
  await expect(page).toHaveTitle(/\s·\s\p{L}+\s\d{1,2}(?:er)?\s\p{L}+\s\d{4}\s·\s/u);

  // At the send, the time trap holds the seconds spent on the page (the device clock plays no part).
  let envoi = "";
  await page.route("**/contact.php", (route) => {
    envoi = route.request().postData() ?? "";
    return route.fulfill({ status: 200, contentType: "text/plain", body: "" });
  });
  await form.locator("[name=prenom]").fill("Camille");
  await form.locator("[name=nom]").fill("Essai");
  await form.locator("[name=email]").fill("camille@example.org");
  await form.locator("button[type=submit]").click();
  await expect.poll(() => envoi).not.toBe("");
  const champs = new URLSearchParams(envoi);
  expect(champs.get("t")).toMatch(/^\d{1,9}$/);
  expect(champs.get("atelier")).toBe(id);

  // contact.php sends the visitor back to the message itself: focused and announced.
  await page.goto(`${adresse}?envoi=ok#envoi-ok`);
  const ok = page.locator("form[data-inscription] #envoi-ok");
  await expect(ok).toBeFocused();
  await expect(ok).toHaveAttribute("role", "status");
});

// The contract of public/contact.php (formulaire=contact), and the subject chosen by a link.
test("the contact form posts the fields contact.php expects", async ({ page }) => {
  await page.goto("/contact/?sujet=devis");
  const form = page.locator("form[data-contact]");
  await expect(form).toHaveAttribute("action", "/contact.php");
  await expect(form).toHaveAttribute("method", "post");
  const noms = await form.locator("[name]").evaluateAll((els) => els.map((e) => e.getAttribute("name")).sort());
  expect(noms).toEqual(["email", "formulaire", "message", "nom", "prenom", "site_web", "sujet", "t", "telephone"]);
  await expect(form.locator("[name=formulaire]")).toHaveValue("contact");
  await expect(form.locator("select[name=sujet]")).toHaveValue(/^Demande de devis/);
  const sujets = await form
    .locator("select[name=sujet] option")
    .evaluateAll((os) => os.map((o) => (o as HTMLOptionElement).value));
  for (const s of sujets) expect(s.length).toBeLessThanOrEqual(80);
  await expect(form.locator("[name=message]")).toHaveAttribute("minlength", "10");
  await expect(form.locator("[name=message]")).toHaveAttribute("maxlength", "4000");
  for (const nom of ["nom", "email", "message"])
    await expect(form.locator(`[name=${nom}]`)).toHaveAttribute("required", "");
  await expect(form.locator("[name=prenom]")).not.toHaveAttribute("required", "");
  await expect(form.locator("[name=t]")).toHaveValue("");

  // A refusal names what to correct, takes the focus and marks the field; an old link gets the general message.
  await page.goto("/contact/?envoi=erreur&motif=email#envoi-email");
  await expect(page.locator("#envoi-email")).toBeFocused();
  await expect(page.locator("#envoi-erreur")).toBeHidden();
  await expect(form.locator("[name=email]")).toHaveAttribute("aria-invalid", "true");
  await expect(form.locator("[name=email]")).toHaveAttribute("aria-describedby", "envoi-email");
  await page.goto("/contact/?envoi=erreur");
  await expect(form.locator('[data-envoi="erreur"]')).toBeVisible();
  await page.goto("/contact/?envoi=ok");
  await expect(form.locator('[data-envoi="ok"]')).toBeFocused();
});

test.describe("without JavaScript", () => {
  test.use({ javaScriptEnabled: false });

  test("the outcome of a send shows from its address alone, with what to correct", async ({ page }) => {
    await page.goto("/contact/?envoi=erreur&motif=email#envoi-email");
    await expect(page.locator("#envoi-email")).toBeVisible();
    await expect(page.locator("#envoi-erreur")).toBeHidden();
    await expect(page.locator("#envoi-ok")).toBeHidden();
    await page.goto("/contact/?envoi=ok#envoi-ok");
    await expect(page.locator("#envoi-ok")).toBeVisible();
  });

  test("list filters, which need JavaScript, stay out of sight and the whole list shows with its count", async ({
    page,
  }) => {
    for (const path of ["/agenda/", "/le-blog/"]) {
      await page.goto(path);
      await expect(page.locator("button[data-filtre]:visible")).toHaveCount(0);
      await expect(page.locator(".filtres__compte")).toBeVisible();
      expect(await page.locator("[data-item]:visible").count()).toBeGreaterThan(0);
    }
  });

  test("an announcement window, which needs JavaScript to open, stands in the page without its close button", async ({
    page,
  }) => {
    await avecFenetres(page);
    await page.goto("/le-lieu/");
    const une = page.locator('[data-fenetre="une"]');
    await expect(une.getByRole("heading", { name: "Annonce une" })).toBeVisible();
    await expect(une.getByRole("button", { name: "Fermer l'annonce" })).toBeHidden();
    await page.emulateMedia({ media: "print" });
    await expect(une).toBeHidden();
  });
});

test("public documents open as PDF in the same tab", async ({ page, request }) => {
  await page.goto("/documents/");
  const liens = page.locator('main a[href^="/documents/"]');
  expect(await liens.count()).toBeGreaterThan(0);
  for (const href of await liens.evaluateAll((as) => as.map((a) => a.getAttribute("href")!))) {
    const pdf = await request.get(href);
    expect(pdf.ok(), href).toBe(true);
    expect(pdf.headers()["content-type"], href).toContain("application/pdf");
    expect((await pdf.body()).subarray(0, 5).toString(), href).toBe("%PDF-");
  }
  await expect(page.locator("main a[target]")).toHaveCount(0);
});

/** Every detail page linked from these list pages, read from their HTML. */
async function pagesDeDetail(request: Page["request"], listes: string[]): Promise<string[]> {
  const chemins = new Set<string>();
  for (const liste of listes) {
    const html = await (await request.get(liste)).text();
    for (const [, href] of html.matchAll(new RegExp(`href="(${liste}[^"?#]+/)"`, "g"))) chemins.add(href);
  }
  return [...chemins];
}

test("the headings of every text start under the h1 of its page and never skip a level", async ({ request }) => {
  const chemins = await pagesDeDetail(request, ["/agenda/", "/le-blog/", "/actions-et-projets/"]);
  expect(chemins.length).toBeGreaterThan(0);
  for (const chemin of chemins) {
    const html = await (await request.get(chemin)).text();
    const niveaux = [...html.slice(html.indexOf("<main"), html.indexOf("</main>")).matchAll(/<h([1-6])\b/g)].map((m) =>
      Number(m[1]),
    );
    expect(
      niveaux.filter((n, i) => i > 0 && n > niveaux[i - 1] + 1),
      `${chemin} : ${niveaux.join(" ")}`,
    ).toEqual([]);
  }
});

test("outside the Documents list, a link to a PDF of the site gives its format and weight", async ({ request }) => {
  const chemins = [
    ...PAGES.filter((p) => p !== "/documents/"),
    ...(await pagesDeDetail(request, ["/le-blog/", "/actions-et-projets/"])),
  ];
  const liens: string[] = [];
  for (const chemin of chemins) {
    const html = await (await request.get(chemin)).text();
    for (const [lien, texte] of html.matchAll(/<a\b[^>]*href="\/documents\/[^"]+\.pdf"[^>]*>([\s\S]*?)<\/a>/g)) {
      // A card of the Documents block writes the weight under its title (src/lib/pdf.mjs).
      if (!lien.includes("carte-lien__lien")) liens.push(`${chemin} « ${texte.replace(/<[^>]+>/g, "").trim()} »`);
    }
  }
  test.skip(liens.length === 0, "no link to a PDF outside the Documents list");
  for (const lien of liens) expect(lien).toMatch(/PDF(?:, | \()\d+(?:,\d)?\s[KM]o\)/);
});

test("the next sessions of the home page stay right on a page a day old, and never claim the agenda is empty", async ({
  browser,
  page,
}) => {
  const liste = /<ol class="seances"[^>]*data-seances="(\d+)"[^>]*>([\s\S]*?)<\/ol>/.exec(
    await (await page.request.get("/")).text(),
  );
  test.skip(!liste, "no upcoming session in the content");
  const n = Number(liste![1]);
  const jours = [...liste![2].matchAll(/data-jour="([\d-]+)"/g)].map((m) => m[1]);
  const seances = page.locator("main ol.seances > li");
  const vide = page.locator("main .seances__vide");
  // 11:00 UTC is noon or 1 pm in Nîmes: the same calendar day, summer or winter.
  const lendemain = (jour: string) => new Date(Date.parse(`${jour}T11:00:00Z`) + 86_400_000);

  // The day after the first listed day (a page built that day, seen before the nightly rebuild): still n sessions, or
  // all the agenda has after that day. Counted in the agenda: a page that kept too few would pass a count of its own.
  const agenda = await (await page.request.get("/agenda/")).text();
  const apres = [...agenda.matchAll(/<li class="seance[^>]*data-jour="([\d-]+)"/g)].filter(
    (m) => m[1] > jours[0],
  ).length;
  await page.clock.setFixedTime(lendemain(jours[0]));
  await page.goto("/");
  await expect(seances.filter({ visible: true })).toHaveCount(Math.min(n, apres));
  for (const j of await seances
    .filter({ visible: true })
    .evaluateAll((lis) => lis.map((li) => (li as HTMLElement).dataset.jour!))) {
    expect(j > jours[0], `${j} is not past`).toBe(true);
  }

  // Once all are past, the band points to the agenda instead of saying it is empty.
  await page.clock.setFixedTime(lendemain(jours.at(-1)!));
  await page.goto("/");
  await expect(seances.filter({ visible: true })).toHaveCount(0);
  await expect(vide).toBeVisible();
  await expect(vide.locator('a[href="/agenda/"]')).toBeVisible();

  // Without JavaScript: the n first, the extra ones and the empty state stay hidden.
  const sansJs = await browser.newContext({ javaScriptEnabled: false });
  const brute = await sansJs.newPage();
  await brute.goto(page.url());
  await expect(brute.locator("main ol.seances > li").filter({ visible: true })).toHaveCount(Math.min(n, jours.length));
  await expect(brute.locator("main .seances__vide")).toBeHidden();
  await sansJs.close();
});
