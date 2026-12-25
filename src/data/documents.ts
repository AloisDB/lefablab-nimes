// PDFs sent from the editor (rules, statutes, programmes) live in contenu/medias next to the photos; the site serves
// them at /documents/<name>.pdf (src/pages/documents/[nom].pdf.ts), opened in the browser's viewer, same tab.
import { readdirSync } from "node:fs";

export const DOSSIER_DOCUMENTS = "contenu/medias";
const NOM_DOCUMENT = /^[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf$/;

/** File names of the PDFs of the site, sorted. */
export const DOCUMENTS = readdirSync(DOSSIER_DOCUMENTS)
  .filter((f) => NOM_DOCUMENT.test(f))
  .sort();

/** Address of a PDF on the site: "medias/cp.pdf" → "/documents/cp.pdf". */
export const adresseDocument = (chemin: string): string => `/documents/${chemin.replace(/^medias\//, "")}`;
