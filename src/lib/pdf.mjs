// A link to a PDF of the site says so, with the file's weight, as the Documents list does: a visitor on a phone knows
// what the link costs (« Lire le portfolio (PDF, 8,7 Mo) »). Applied to the built pages (astro.config.mjs), whether
// the link comes from a text, a button or a page block: the weight is always that of the file being published.
import { statSync } from "node:fs";

/** Size of a PDF of contenu/medias (src/data/documents.ts), undefined when the file is missing. @param {string} nom */
function tailleMedia(nom) {
  try {
    return statSync(`contenu/medias/${nom}`).size;
  } catch {
    return undefined;
  }
}

/** « 404 Ko », « 8,7 Mo », as src/components/sections/Documents.astro writes it. @param {number} octets */
export const poids = (octets) =>
  octets < 1_000_000
    ? `${Math.max(1, Math.round(octets / 1000))} Ko`
    : `${(octets / 1_000_000).toLocaleString("fr-FR", { maximumFractionDigits: 1 })} Mo`;

/**
 * Adds « (PDF, 8,7 Mo) » to the text of each link to /documents/<name>.pdf, or the weight to the « (PDF) » it already
 * says. Left alone: a link that gives a weight, a card of the Documents list (the card writes it under the title),
 * and a missing file, which the link check of the build names.
 * @param {string} html a built page
 * @param {(nom: string) => number | undefined} [taille] size in bytes of a PDF of the site
 */
export function avecPoidsDesPdf(html, taille = tailleMedia) {
  return html.replace(/<a\b([^>]*)>([\s\S]*?)<\/a>/g, (lien, attributs, texte) => {
    const nom = /\bhref="\/documents\/([^"/?#]+\.pdf)"/.exec(attributs)?.[1];
    const octets =
      nom && !/\bcarte-lien__lien\b/.test(attributs) && !/\d\s?[KM]o\b/.test(texte) ? taille(nom) : undefined;
    if (octets === undefined) return lien;
    const p = poids(octets);
    const marque = texte.includes("(PDF)")
      ? texte.replace("(PDF)", `(PDF, ${p})`)
      : /\bPDF\b/.test(texte)
        ? `${texte} (${p})`
        : `${texte} (PDF, ${p})`;
    return `<a${attributs}>${marque}</a>`;
  });
}
