// Prints a document of docs/ as an accessible PDF in the site's own look, for people who don't read Markdown.
// Usage: node scripts/pdf-doc.mjs docs/technos.md livraison/technos.pdf
import { readFileSync } from "node:fs";
import { chromium } from "@playwright/test";
import { markdownToHtml } from "satteri";

const [source, sortie] = process.argv.slice(2);
if (!source || !sortie) {
  console.error("Usage : node scripts/pdf-doc.mjs <document.md> <sortie.pdf>");
  process.exit(1);
}

const base64 = (fichier) => readFileSync(new URL(`../${fichier}`, import.meta.url)).toString("base64");
const police = (nom, fichier) =>
  `@font-face { font-family: "${nom}"; font-weight: 100 900; src: url(data:font/woff2;base64,${base64(
    `node_modules/@fontsource-variable/${fichier}`,
  )}) format("woff2"); }`;

const markdown = readFileSync(source, "utf8");
const titre = /^# (.+)$/m.exec(markdown)?.[1] ?? "Le FabLab de Nîmes";
// Narrow no-break spaces before the French double punctuation, except in code.
const espaces = (html) =>
  html.replace(/(<code>.*?<\/code>)|«\s| ([»;:!?])/gs, (tout, code, signe) =>
    code ? code : signe ? `\u202f${signe}` : "«\u202f",
  );
const corps = espaces(markdownToHtml(markdown, {}).html);
const date = new Date().toLocaleDateString("fr-FR", { day: "numeric", month: "long", year: "numeric" });
const logo = readFileSync(new URL("../src/assets/logo-fablab.svg", import.meta.url), "utf8");

// The footer is the page's own margin boxes: Chromium's footerTemplate cannot use the fonts embedded here.
const style = `
@page {
  @bottom-left { content: ${JSON.stringify(`Le FabLab de Nîmes · ${titre} · version du ${date}`)}; }
  @bottom-right { content: counter(page) " / " counter(pages); }
  font: 8pt Atkinson, sans-serif; color: #5c5061;
}
${police("Jost", "jost/files/jost-latin-wght-normal.woff2")}
${police("Atkinson", "atkinson-hyperlegible-next/files/atkinson-hyperlegible-next-latin-wght-normal.woff2")}
${police("Mono", "atkinson-hyperlegible-mono/files/atkinson-hyperlegible-mono-latin-wght-normal.woff2")}
.bandeau { background: #5a2b6e; padding: 3mm 4mm; margin-bottom: 8mm; }
.bandeau svg { display: block; height: 14mm; width: auto; }
body { font: 10.5pt/1.5 Atkinson, sans-serif; color: #3a3a3a; margin: 0; }
h1, h2, h3 { font-family: Jost, sans-serif; font-weight: 500; color: #5a2b6e; line-height: 1.2; break-after: avoid; }
h1 { font-size: 26pt; margin: 0 0 5mm; padding-bottom: 3mm; border-bottom: 1.2mm solid #f2b100; }
h2 { font-size: 17pt; margin: 9mm 0 3mm; } h3 { font-size: 13pt; margin: 6mm 0 2mm; }
p { margin: 0 0 3mm; } li { margin-bottom: 2mm; } li::marker { color: #5a2b6e; font-weight: 700; }
code { font: 0.85em Mono, monospace; background: #eee4f1; padding: 0.1em 0.3em; overflow-wrap: anywhere; }
pre code { font-size: 7pt; padding: 0; }
a { color: #5a2b6e; } table { border-collapse: collapse; width: 100%; margin: 3mm 0 5mm; font-size: 9.5pt; }
th, td { border-bottom: 0.3mm solid #d6cbae; padding: 1.6mm 2mm; text-align: left; vertical-align: top; }
th { background: #e8dec3; } tr { break-inside: avoid; }`;

const navigateur = await chromium.launch();
try {
  const page = await navigateur.newPage();
  await page.setContent(
    `<!doctype html><html lang="fr"><head><title>${titre}</title><style>${style}</style></head><body>
<div class="bandeau" role="img" aria-label="Le FabLab de Nîmes">${logo}</div>${corps}</body></html>`,
  );
  await page.evaluate(() => document.fonts.ready);
  await page.pdf({
    path: sortie,
    format: "A4",
    tagged: true,
    outline: true,
    printBackground: true,
    margin: { top: "18mm", bottom: "20mm", left: "18mm", right: "18mm" },
  });
} finally {
  await navigateur.close();
}
console.log(`${sortie} : fait`);
