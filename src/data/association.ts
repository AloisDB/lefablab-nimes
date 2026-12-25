// Membership and association facts: contenu/reglages/adhesion.json and association.json (docs/conception.md §2.2,
// §2.3), edited online from /admin/ › Fiches et réglages. Prices are those published by the FabLab: none is invented.
import { z } from "astro/zod";
import { facultatif, lire, texte } from "../lib/contenu";
import adhesion from "../../contenu/reglages/adhesion.json";
import association from "../../contenu/reglages/association.json";

const personne = z.object({ nom: texte, role: texte });

// The steps to membership are a block of the pages (Étapes), written there with their dimension line.
/** Schemas of the two files; the form editor's fields must match them (src/data/fiches.test.ts). */
export const SCHEMA_ADHESION = z.object({
  validite: texte,
  formules: z
    .array(
      z.object({
        id: z.string().regex(/^[a-z0-9-]{1,40}$/, "identifiant en minuscules, sans accent ni espace"),
        nom: texte,
        /** null: « sur devis » or free, as `detail` says. */
        prix: z.preprocess((v) => (v === "" || v === undefined ? null : v), z.number().nonnegative().nullable()),
        unite: facultatif(z.string().trim()),
        public: facultatif(z.string().trim()),
        detail: facultatif(z.string().trim()),
        miseEnAvant: z.boolean().default(false),
      }),
    )
    .min(1),
  avantages: z.array(texte).default([]),
  conditions: z.array(texte).default([]),
});

export const SCHEMA_ASSOCIATION = z.object({
  presentation: texte,
  bureau: z.array(personne).default([]),
  /** Where the list comes from (« CA élu à l'AG du 11 juin 2025 »). */
  bureauMaj: facultatif(z.string().trim()),
  equipe: z.array(personne).default([]),
  chiffres: z.array(z.object({ valeur: texte, libelle: texte, periode: texte })).default([]),
});

const H = lire(SCHEMA_ADHESION, adhesion, "reglages/adhesion.json");
const A = lire(SCHEMA_ASSOCIATION, association, "reglages/association.json");

export const ADHESION = H;
export const ASSOCIATION = A;
