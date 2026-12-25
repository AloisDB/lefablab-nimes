// Each PDF of contenu/medias, served as is at /documents/<name>.pdf.
import { readFileSync } from "node:fs";
import type { APIRoute, GetStaticPaths } from "astro";
import { DOCUMENTS, DOSSIER_DOCUMENTS } from "../../data/documents";

export const getStaticPaths = (() =>
  DOCUMENTS.map((f) => ({ params: { nom: f.slice(0, -".pdf".length) } }))) satisfies GetStaticPaths;

export const GET: APIRoute = ({ params }) => {
  const octets = readFileSync(`${DOSSIER_DOCUMENTS}/${params.nom}.pdf`);
  // The editor checks each upload; this guards a file put in the folder by other means.
  if (octets.subarray(0, 5).toString("latin1") !== "%PDF-") {
    throw new Error(`Contenu invalide dans contenu/medias/${params.nom}.pdf\n  ce fichier n'est pas un PDF`);
  }
  return new Response(octets, { headers: { "Content-Type": "application/pdf" } });
};
