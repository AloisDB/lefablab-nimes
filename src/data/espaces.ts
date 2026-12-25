// The spaces of « Notre atelier partagé » (contenu/reglages/espaces.json, edited online): what one does there, the
// rules of use, the training it takes, who looks after it and where to book. The machines of a space are the sheets
// that name it (contenu/machines/*.json › espace).
import { z } from "astro/zod";
import { espace, facultatif, lire, texte } from "../lib/contenu";
import espaces from "../../contenu/reglages/espaces.json";
import { LIEN_RESERVATION } from "./site";

/** Schema of reglages/espaces.json; the form editor's fields must match it (src/data/fiches.test.ts). */
export const SCHEMA_ESPACES = z.object({
  espaces: z
    .array(
      z.object({
        id: espace,
        nom: texte,
        texte: facultatif(z.string().trim()),
        fonctionnement: z.array(texte).default([]),
        formation: facultatif(z.string().trim()),
        referents: facultatif(z.string().trim()),
        reservable: z.boolean().default(false),
      }),
    )
    .min(1, "au moins un espace")
    .refine((l) => new Set(l.map((e) => e.id)).size === l.length, { message: "le même espace figure deux fois" }),
});

export const ESPACES_ATELIER = lire(SCHEMA_ESPACES, espaces, "reglages/espaces.json").espaces.map((e) => ({
  ...e,
  /** Its own place in the booking pages: same ids there (src/data/espaces.test.ts). */
  lien: e.reservable ? `${LIEN_RESERVATION}#${e.id}` : undefined,
}));
