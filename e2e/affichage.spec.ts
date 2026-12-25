import { expect, test, type Page } from "@playwright/test";
import { readFileSync } from "node:fs";

// What shows at each width, without JavaScript, on paper, and the buttons the specification asks for on every page.
const SITE = JSON.parse(readFileSync("contenu/reglages/site.json", "utf8")) as {
  menu: { lien: string }[];
  helloasso: { adhesion: string };
};

test.beforeEach(({ page }) => page.route("**/reserver/places.php", (route) => route.fulfill({ json: { places: {} } })));

const debord = (page: Page) => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);

test("« Adhésion » and « Réserver une machine » are in the header, the footer and the home page", async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto("/");
  const barre = page.locator(".entete .barre__actions");
  // Their arrow is drawn, not part of the name read aloud.
  await expect(barre.getByRole("link", { name: "Adhésion", exact: true })).toHaveAttribute("href", "/adherer/");
  await expect(barre.getByRole("link", { name: "Réserver une machine", exact: true })).toHaveAttribute(
    "href",
    "/reserver/",
  );
  const pied = page.locator("footer .pied__services");
  await expect(pied.locator('a[href="/reserver/"]')).toHaveText("Réserver une machine");
  await expect(pied.locator(`a[href="${SITE.helloasso.adhesion}"]`)).toHaveText("Adhérer");
  for (const lien of ["/reserver/", "/adherer/"])
    await expect(page.locator(`main a[href="${lien}"]`).first()).toBeVisible();
});

test("on a phone the menu opens right under the bar, with the two buttons first and on the screen", async ({
  page,
}) => {
  for (const largeur of [320, 375, 768]) {
    await page.setViewportSize({ width: largeur, height: 700 });
    await page.goto("/");
    await page.getByRole("button", { name: "Menu" }).click();
    const nav = page.getByRole("navigation", { name: "Navigation principale" });
    for (const lien of ["/reserver/", "/adherer/"])
      await expect(nav.locator(`a[href="${lien}"]`).first(), `${lien} at ${largeur} px`).toBeInViewport({ ratio: 1 });
    const [barre, panneau] = [await page.locator(".entete .barre").boundingBox(), await nav.boundingBox()];
    expect(Math.abs(panneau!.y - (barre!.y + barre!.height)), `at ${largeur} px`).toBeLessThanOrEqual(1);
    // The announcement strip and its link stay under the panel.
    const dessus = await nav.evaluate((n) => {
      const r = n.getBoundingClientRect();
      return [0.02, 0.1, 0.2, 0.3].every((p) =>
        n.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height * p)),
      );
    });
    expect(dessus, `nothing shows through the panel at ${largeur} px`).toBe(true);
  }
});

test.describe("without JavaScript", () => {
  test.use({ javaScriptEnabled: false });

  test("the menu and the two buttons show at every width, without the button that cannot open it", async ({ page }) => {
    for (const largeur of [320, 375, 1024, 1280]) {
      await page.setViewportSize({ width: largeur, height: 800 });
      await page.goto("/machines/");
      await expect(page.locator("#navigation li a:visible"), `at ${largeur} px`).toHaveCount(SITE.menu.length);
      await expect(page.locator("[data-menu]")).toBeHidden();
      for (const lien of ["/reserver/", "/adherer/"])
        await expect(page.locator(`header.entete a.btn[href="${lien}"]:visible`), `at ${largeur} px`).toHaveCount(1);
      expect(await debord(page), `no horizontal scroll at ${largeur} px`).toBeLessThanOrEqual(0);
    }
  });
});

test("figures, times and phone numbers are never cut at the end of a line", async ({ page }) => {
  for (const [largeur, chemin] of [
    [320, "/contact/"],
    [320, "/machines/"],
    [375, "/centre-d-apprentissage/"],
    [375, "/machines/"],
    [768, "/machines/"],
    [1280, "/machines/"],
    // The month of the calendar: a day is narrow.
    [1024, "/centre-d-apprentissage/"],
    [1100, "/centre-d-apprentissage/"],
    [1440, "/centre-d-apprentissage/"],
  ] as const) {
    await page.setViewportSize({ width: largeur, height: 800 });
    await page.goto(chemin);
    const coupes = await page.evaluate(() => {
      // « 18 h 30 », « 14 h – 18 h », « 09 80 56 14 08 », « T-shirts » anywhere; a figure or a decimal in a nameplate.
      const partout = /\d+\sh(?:\s\d\d)?(?:\s–\S*\s\d+\sh(?:\s\d\d)?)?|0\d(?:\s\d\d){4}|[Tt]-\S?shirts?/g;
      const trouves: string[] = [];
      const suivre = document.createTreeWalker(document.querySelector("main")!, NodeFilter.SHOW_TEXT);
      for (let n = suivre.nextNode(); n; n = suivre.nextNode()) {
        const texte = n.nodeValue ?? "";
        const motifs = n.parentElement?.closest(".plaque__lignes") ? [partout, /\d+(?:,\d+)?/g] : [partout];
        for (const m of motifs.flatMap((motif) => [...texte.matchAll(motif)])) {
          const r = document.createRange();
          r.setStart(n, m.index);
          r.setEnd(n, m.index + m[0].length);
          if (new Set([...r.getClientRects()].filter((x) => x.width > 0).map((x) => Math.round(x.top))).size > 1)
            trouves.push(m[0]);
        }
      }
      return trouves;
    });
    expect(coupes, `${chemin} at ${largeur} px`).toEqual([]);
    expect(await debord(page), `${chemin} at ${largeur} px`).toBeLessThanOrEqual(0);
  }
});

test("in the agenda, the title of a session never runs under its price", async ({ page }) => {
  await page.goto("/agenda/");
  const sousLePrix = () =>
    page.evaluate(() =>
      [...document.querySelectorAll(".seance")].flatMap((s) => {
        const [corps, etat] = [s.querySelector(".seance__corps")!, s.querySelector(".seance__etat")];
        if (!etat || !s.getClientRects().length) return [];
        const texte = document.createRange();
        texte.selectNodeContents(corps);
        const [a, b] = [texte.getBoundingClientRect(), etat.getBoundingClientRect()];
        return a.right > b.left + 1 && a.bottom > b.top + 1 ? [corps.textContent!.trim().slice(0, 60)] : [];
      }),
    );
  for (const largeur of [375, 768, 900, 1024, 1440]) {
    await page.setViewportSize({ width: largeur, height: 800 });
    expect(await sousLePrix(), `at ${largeur} px`).toEqual([]);
  }
  await page.setViewportSize({ width: 794, height: 1123 });
  await page.emulateMedia({ media: "print" });
  expect(await sousLePrix(), "on an A4 sheet").toEqual([]);
});

test("beside two buttons, the text of a purple band keeps room to read", async ({ page }) => {
  for (const chemin of ["/machines/", "/entreprises/"]) {
    await page.goto(chemin);
    for (const largeur of [900, 1024, 1440]) {
      await page.setViewportSize({ width: largeur, height: 800 });
      const parts = await page.evaluate(() =>
        [...document.querySelectorAll(".b-appel")].map(
          (b) => b.firstElementChild!.getBoundingClientRect().width / b.getBoundingClientRect().width,
        ),
      );
      expect(Math.min(...parts), `${chemin} at ${largeur} px`).toBeGreaterThan(0.4);
    }
  }
});

test("on the narrowest phone, the answers of an activity stay in their column", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto("/centre-d-apprentissage/");
  const reponses = page.locator(".activite__reponses dd");
  expect(await reponses.count()).toBeGreaterThan(0);
  expect(
    await reponses.evaluateAll((l) => l.filter((e) => e.scrollWidth > e.clientWidth).map((e) => e.textContent)),
  ).toEqual([]);
});

test("no photo is enlarged from a file too small for its place", async ({ page }) => {
  for (const [largeur, chemin] of [
    [1024, "/machines/"],
    [900, "/le-blog/"],
    [1024, "/le-blog/"],
    [1024, "/actions-et-projets/"],
    [880, "/"],
    [880, "/entreprises/"],
    [880, "/machines/decoupe-laser/"],
  ] as const) {
    await page.setViewportSize({ width: largeur, height: 800 });
    await page.goto(chemin);
    const agrandies = await page.evaluate(async () => {
      const petites: string[] = [];
      for (const img of document.querySelectorAll<HTMLImageElement>("main img[srcset][sizes]")) {
        if (!img.getClientRects().length) continue;
        img.loading = "eager";
        await img.decode().catch(() => undefined);
        const largeurs = new Map(
          img.srcset.split(",").map((s) => {
            const [src, w] = s.trim().split(/\s+/);
            return [new URL(src, location.href).href, parseInt(w)];
          }),
        );
        const w = largeurs.get(img.currentSrc) ?? Infinity;
        if (w < Math.max(...largeurs.values()) && w * 1.1 < img.clientWidth * devicePixelRatio)
          petites.push(`${img.alt.slice(0, 40)}: ${img.clientWidth} px from ${w}`);
      }
      return petites;
    });
    expect(agrandies, `${chemin} at ${largeur} px`).toEqual([]);
  }
});

test("titles keep to the weight of the charte (Medium)", async ({ page }) => {
  for (const chemin of ["/", "/agenda/", "/adherer/", "/contact/", "/le-lieu/", "/le-blog/"]) {
    await page.goto(chemin);
    const gras = await page.evaluate(() =>
      [...document.querySelectorAll<HTMLElement>("body *")]
        .filter((e) => [...e.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && n.nodeValue!.trim()))
        .filter((e) => {
          const s = getComputedStyle(e);
          return /^"?Jost/.test(s.fontFamily) && Number(s.fontWeight) > 500;
        })
        .map((e) => `${e.tagName}.${e.className}: ${e.textContent!.trim().slice(0, 30)}`),
    );
    expect(gras, chemin).toEqual([]);
  }
});

test("open, the dot of the footer stands out on its purple", async ({ page }) => {
  await page.goto("/");
  const etat = page.locator("footer [data-etat-ouverture]");
  const fond = () => etat.evaluate((e) => getComputedStyle(e, "::before").backgroundColor);
  await etat.evaluate((e) => e.setAttribute("data-ouvert", "oui"));
  expect(await fond()).toBe("rgb(160, 220, 224)");
  await etat.evaluate((e) => e.setAttribute("data-ouvert", "non"));
  expect(await fond()).toBe("rgba(0, 0, 0, 0)");
});

test("printed, the purple bands, the logo and the buttons keep the colour behind them", async ({ page }) => {
  await page.goto("/adherer/");
  await page.emulateMedia({ media: "print" });
  for (const sel of [".barre", ".pied", "main .btn"])
    await expect(page.locator(sel).first()).toHaveCSS("print-color-adjust", "exact");
  // The sheet itself stays white: no ink for the paper colour of the page.
  await expect(page.locator("main .fond-papier").first()).toHaveCSS("background-color", "rgba(0, 0, 0, 0)");
  await page.goto("/");
  await expect(page.locator(".premier")).toHaveCSS("background-color", "rgba(0, 0, 0, 0)");
  await expect(page.locator(".premier")).toHaveCSS("background-image", "none");
});

test("the two requests of « Entreprises » open the contact form on their own subject", async ({ page }) => {
  await page.goto("/entreprises/");
  for (const [nom, sujet] of [
    ["Demander un devis", /^Demande de devis/],
    ["Programmer une rencontre", /^Programmer une rencontre/],
  ] as const) {
    const lien = await page.locator("main").getByRole("link", { name: nom, exact: true }).last().getAttribute("href");
    await page.goto(lien!);
    await expect(page.locator("form[data-contact] select[name=sujet]")).toHaveValue(sujet);
    await page.goBack();
  }
});

test("every page has a title of its own", async ({ request }) => {
  const plan = await (await request.get("/sitemap-0.xml")).text();
  const chemins = [...plan.matchAll(/<loc>[^<]*?:\/\/[^/<]+([^<]*)<\/loc>/g)].map((m) => m[1]);
  expect(chemins.length).toBeGreaterThan(20);
  const titres = new Map<string, string[]>();
  for (const chemin of chemins) {
    const titre = /<title>([^<]*)<\/title>/.exec(await (await request.get(chemin)).text())?.[1] ?? "";
    titres.set(titre, [...(titres.get(titre) ?? []), chemin]);
  }
  expect([...titres].filter(([, pages]) => pages.length > 1)).toEqual([]);
});

test("a machine's card says when its next initiation is full", async ({ page }) => {
  const seance = page.locator(".machine__dates > li:has([data-etat-complet]):visible").first();
  await page.goto("/machines/");
  if (!(await seance.count())) {
    // None to come: one as src/components/ui/CarteMachine.tsx draws it.
    await page.route("**/machines/", async (route) => {
      const reponse = await route.fetch();
      const li = `<li data-jour="2999-12-31" data-seance="essai" data-reservation="true"><a href="/agenda/">Prochaine initiation</a><span class="etat etat--complet" data-etat-complet hidden>Complet</span></li>`;
      const html = (await reponse.text()).replace(
        "</main>",
        `<ul class="machine__dates" role="list" data-a-venir="1">${li}</ul></main>`,
      );
      await route.fulfill({ response: reponse, body: html });
    });
    await page.goto("/machines/");
  }
  await expect(seance.locator(".etat")).toBeHidden();
  const id = (await seance.getAttribute("data-seance"))!;
  await page.route("**/reserver/places.php", (route) =>
    route.fulfill({ json: { places: { [id]: { restantes: 0, complet: true } } } }),
  );
  await page.reload();
  await expect(page.locator(`.machine__dates [data-seance="${id}"]`).first().locator(".etat")).toHaveText("Complet");
  await expect(page.locator(`.machine__dates [data-seance="${id}"] .etat`).first()).toBeVisible();
});
