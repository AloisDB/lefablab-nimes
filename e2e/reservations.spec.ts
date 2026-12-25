import AxeBuilder from "@axe-core/playwright";
import { expect, test } from "@playwright/test";
import { spawn, type ChildProcess } from "node:child_process";
import { mkdtempSync, rmSync } from "node:fs";
import { createServer, type AddressInfo } from "node:net";
import { tmpdir } from "node:os";
import { join } from "node:path";

// The booking pages open to everybody (/reserver/), served by PHP as « npm run editeur » does, on bookings created empty
// for the test. The pages behind an account have their own tests (editeur/tests).
test.describe.configure({ mode: "default" });
// Only for axe, which runs as a script in pages whose policy refuses every one.
test.use({ bypassCSP: true });

let serveur: ChildProcess;
let donnees = "";
let base = "";

test.beforeAll(async ({ request }) => {
  const port = await new Promise<number>((ok) => {
    const libre = createServer().listen(0, "127.0.0.1", () => {
      const { port } = libre.address() as AddressInfo;
      libre.close(() => ok(port));
    });
  });
  donnees = mkdtempSync(join(tmpdir(), "reservations-"));
  base = `http://127.0.0.1:${port}/reserver/`;
  serveur = spawn("php", ["-S", `127.0.0.1:${port}`, "editeur/bin/routeur.php"], {
    env: {
      ...process.env,
      EDITEUR_DONNEES: donnees,
      EDITEUR_URL: `http://127.0.0.1:${port}/admin/`,
      EDITEUR_SITE_DIR: "dist",
    },
    stdio: "ignore",
  });
  await expect
    .poll(() =>
      request.get(base).then(
        (r) => r.status(),
        () => 0,
      ),
    )
    .toBe(200);
});

test.afterAll(() => {
  serveur?.kill();
  rmSync(donnees, { recursive: true, force: true });
});

for (const nom of ["", "machine.php", "seances.php", "connexion.php", "inscription.php", "oubli.php"]) {
  test(`/reserver/${nom} is accessible, every contrast included`, async ({ page }) => {
    await page.goto(base + (nom === "machine.php" ? "" : nom));
    if (nom === "machine.php") {
      const machine = await page.locator('a[href*="machine.php?id="]').first().getAttribute("href");
      await page.goto(new URL(machine!, base).href);
    }
    await expect(page.locator("h1")).toHaveCount(1);
    // Behind the drawn strokes axe cannot tell the background of a text, and says nothing of its contrast.
    await page.addStyleTag({ content: "main::before { display: none !important }" });
    const axe = await new AxeBuilder({ page }).withTags(["wcag2a", "wcag2aa", "wcag21aa", "wcag22aa"]).analyze();
    const lister = (regles: typeof axe.violations) =>
      regles.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(" ")).join(", ")}`);
    expect(lister(axe.violations)).toEqual([]);
    expect(lister(axe.incomplete.filter((r) => r.id === "color-contrast")), "contrasts axe could not judge").toEqual(
      [],
    );
  });
}
