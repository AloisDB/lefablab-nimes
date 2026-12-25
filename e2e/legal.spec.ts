import { expect, test } from "@playwright/test";

// The three legal pages: dated from one constant, the accessibility declaration in the official model, the site name
// contracted after « de » (it may start with « Le »), and no word glued to a link: Astro's compressHTML drops a line
// break between a word and the tag that follows it.
const LEGALES = ["/mentions-legales/", "/confidentialite/", "/accessibilite/"];

for (const path of LEGALES) {
  test(`${path} is dated, names the site correctly and keeps a space around its links`, async ({ page }) => {
    await page.goto(path);
    await expect(page.locator("main")).toContainText("Mise à jour");
    await expect(page.locator("main time[datetime]").first()).toBeVisible();
    const colles = await page
      .locator("main a, main code")
      .evaluateAll((liens) =>
        liens
          .filter(
            (a) =>
              /[\p{L}\d,;]$/u.test(a.previousSibling?.textContent ?? "") ||
              /^[\p{L}\d]/u.test(a.nextSibling?.textContent ?? ""),
          )
          .map((a) => a.textContent),
      );
    expect(colles, "words glued to a link").toEqual([]);
    const metas = await page
      .locator('meta[name="description"], meta[property="og:image:alt"], link[rel="alternate"][type="text/calendar"]')
      .evaluateAll((els) => els.map((e) => e.getAttribute("content") ?? e.getAttribute("title") ?? ""));
    for (const texte of metas) expect(texte).not.toMatch(/\b(du|de|des) (Le|La|Les) |\b(du|de|des) L['’]/);
  });
}

test("the accessibility declaration follows the official model and the footer says it is not compliant", async ({
  page,
}) => {
  await page.goto("/accessibilite/");
  await expect(page.locator("main")).toContainText("non conforme");
  for (const titre of [
    "État de conformité",
    "Contenus non accessibles",
    "Retour d’information et contact",
    "Voies de recours",
  ]) {
    await expect(page.getByRole("heading", { level: 2, name: titre })).toBeVisible();
  }
  await expect(page.locator("main")).toContainText("Défenseur des droits");
  await expect(page.locator("footer").getByRole("link", { name: /Accessibilité\s*:\s*non conforme/ })).toBeVisible();
});

test("the privacy policy covers each processing and every right", async ({ page }) => {
  await page.goto("/confidentialite/");
  const main = page.locator("main");
  for (const mot of [
    "Base légale",
    "Durée",
    "Journaux du serveur",
    "sauvegarde",
    "HelloAsso",
    "Transferts hors de l’Union européenne",
    "limitation",
    "portabilité",
    "CNIL",
  ]) {
    await expect(main).toContainText(mot);
  }
  await expect(main).not.toContainText("serveur de l’association");
});
