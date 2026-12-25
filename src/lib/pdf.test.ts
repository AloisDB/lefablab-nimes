import { describe, expect, test } from "vitest";
import { avecPoidsDesPdf, poids } from "./pdf.mjs";

// Sizes of the PDFs of a test site.
const TAILLES: Record<string, number> = {
  "reglement.pdf": 414_210,
  "portfolio.pdf": 8_725_620,
  "cp.pdf": 1_893_000,
  "court.pdf": 300,
};
const avecPoids = (html: string) => avecPoidsDesPdf(html, (nom) => TAILLES[nom]);

describe("poids", () => {
  test("writes the weight as the Documents list does", () => {
    expect([poids(300), poids(414_210), poids(1_893_000), poids(8_725_620)]).toEqual([
      "1 Ko",
      "414 Ko",
      "1,9 Mo",
      "8,7 Mo",
    ]);
  });
});

describe("avecPoidsDesPdf: a link to a PDF of the site says its format and weight", () => {
  test("adds them to a link of a text, inside the link so that screen readers say them", () => {
    expect(avecPoids('<p>Le règlement : <a href="/documents/reglement.pdf">le lire ici</a>.</p>')).toBe(
      '<p>Le règlement : <a href="/documents/reglement.pdf">le lire ici (PDF, 414 Ko)</a>.</p>',
    );
    expect(avecPoids('<strong><a href="/documents/portfolio.pdf"><em>Le portfolio</em></a></strong>')).toBe(
      '<strong><a href="/documents/portfolio.pdf"><em>Le portfolio</em> (PDF, 8,7 Mo)</a></strong>',
    );
  });

  test("completes a button that already says « PDF »", () => {
    expect(avecPoids('<a class="btn" href="/documents/portfolio.pdf">Lire le portfolio (PDF)</a>')).toBe(
      '<a class="btn" href="/documents/portfolio.pdf">Lire le portfolio (PDF, 8,7 Mo)</a>',
    );
    expect(avecPoids('<a class="btn" href="/documents/cp.pdf">Lire le PDF</a>')).toBe(
      '<a class="btn" href="/documents/cp.pdf">Lire le PDF (1,9 Mo)</a>',
    );
  });

  test("leaves weighed links, the cards of the Documents list, missing files and other links alone", () => {
    const html = [
      '<a href="/documents/cp.pdf">Le communiqué (PDF, 2 Mo)</a>',
      '<a class="carte-lien__lien" href="/documents/reglement.pdf">Règlement intérieur 2026</a>',
      '<a href="/documents/absent.pdf">Absent</a>',
      '<a href="https://exemple.org/documents/cp.pdf">Ailleurs</a>',
      '<a href="/documents/">Les documents</a>',
    ].join("");
    expect(avecPoids(html)).toBe(html);
  });
});
