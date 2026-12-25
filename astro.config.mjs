// @ts-check
import { defineConfig } from "astro/config";
import { satteri } from "@astrojs/markdown-satteri";
import sitemap from "@astrojs/sitemap";
import react from "@astrojs/react";
import { readdir, readFile, writeFile } from "node:fs/promises";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { liensCasses } from "./src/lib/liens.mjs";
import { titresSousLeH1 } from "./src/lib/markdown.mjs";
import { avecPoidsDesPdf } from "./src/lib/pdf.mjs";
import { frenchSpacing } from "./src/lib/typo.mjs";

/** Applies French no-break spaces, and the format and weight of PDF links, to every generated page. @type {import("astro").AstroIntegration} */
const typographieFrancaise = {
  name: "typographie-francaise",
  hooks: {
    "astro:build:done": async ({ dir }) => {
      const root = fileURLToPath(dir);
      for (const file of await readdir(root, { recursive: true })) {
        if (!file.endsWith(".html")) continue;
        const path = join(root, file);
        await writeFile(path, frenchSpacing(avecPoidsDesPdf(await readFile(path, "utf8"))));
      }
    },
  },
};

/** Fails the build when an internal link, media file or anchor leads nowhere. @type {import("astro").AstroIntegration} */
const liensInternes = {
  name: "liens-internes",
  hooks: {
    "astro:build:done": async ({ dir }) => {
      const root = fileURLToPath(dir);
      const pages = new Map();
      const fichiers = new Set();
      for (const entry of await readdir(root, { recursive: true, withFileTypes: true })) {
        if (!entry.isFile()) continue;
        const url = `/${join(entry.parentPath, entry.name).slice(root.length).split("\\").join("/")}`;
        if (url.endsWith(".html")) {
          const page = url.endsWith("/index.html") ? url.slice(0, -"index.html".length) : url;
          pages.set(page, await readFile(join(entry.parentPath, entry.name), "utf8"));
        } else fichiers.add(url);
      }
      const problemes = liensCasses(pages, fichiers);
      if (problemes.length > 0)
        throw new Error(
          `Liens internes cassés (corriger le lien, ou remettre la page ou le fichier retiré) :\n  ${problemes.join("\n  ")}`,
        );
    },
  },
};

// Static output on the association's servers; trailing slashes keep the old WordPress URLs valid.
export default defineConfig({
  site: "https://lefablab.fr",
  trailingSlash: "always",
  build: { format: "directory" },
  integrations: [react(), sitemap(), typographieFrancaise, liensInternes],
  devToolbar: { enabled: false },
  // Astro's own Markdown processor (Sätteri, installed with astro): the headings of a text start under the h1 of its page.
  markdown: { processor: satteri({ hastPlugins: [titresSousLeH1] }) },
  // Scripts always in files, never inlined however small (nor the ?url ones of src/scripts/ turned into data: URLs):
  // the site's CSP runs scripts of the site only (script-src 'self', deploy/nginx-lefablab.conf). Other assets keep
  // Vite's default limit.
  vite: { build: { assetsInlineLimit: (fichier) => (fichier.endsWith(".js") ? false : undefined) } },
});
