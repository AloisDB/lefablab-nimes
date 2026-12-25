// The editable content lives in contenu/ (edited online from /admin/). Each data module validates its file here at
// build time: a faulty entry stops the publication with a readable message instead of reaching the site.
import { z } from "astro/zod";
import { jourValide } from "./dates";

// zod's own messages (length, option, format) reach the bureau through a failed publication: write them in French.
z.config(z.locales.fr());

/** Parses a content file with its schema; throws one line per problem, naming the file and the field. */
export function lire<T extends z.ZodType>(schema: T, data: unknown, fichier: string): z.infer<T> {
  const result = schema.safeParse(data);
  if (result.success) return result.data;
  const problemes = result.error.issues.map((i) => `${i.path.join(".") || "(racine)"} : ${i.message}`);
  throw new Error(`Contenu invalide dans contenu/${fichier}\n  ${problemes.join("\n  ")}`);
}

/** The online editor saves an optional field left empty as "" (or null): read it as absent. */
export const facultatif = <T extends z.ZodType>(schema: T) =>
  z.preprocess((v) => (v === "" || v === null ? undefined : v), schema.optional());

export const texte = z.string().trim().min(1);

/** A link to a web page: z.url() alone would accept javascript: and data: addresses. */
export const lienWeb = z.url({ protocol: /^https?$/ });

/** "AAAA-MM-JJ" naming a real day; YAML hands a bare date over as a Date (UTC midnight). */
export const jour = z.preprocess(
  (v) => (v instanceof Date && !Number.isNaN(v.getTime()) ? v.toISOString().slice(0, 10) : v),
  z.string().refine(jourValide, "date attendue (AAAA-MM-JJ)"),
);

/** "18:30" (24 h clock). */
export const heure = z.string().regex(/^([01]\d|2[0-3]):[0-5]\d$/, "heure attendue (HH:MM)");

/** An image uploaded in the editor. Same rule as the page editor's image field (src/blocs/champs.ts). */
export const IMAGE_MEDIA = /^medias\/[A-Za-z0-9][A-Za-z0-9._-]{0,199}\.(png|jpe?g|webp|avif|gif)$/;
export const image = z.string().regex(IMAGE_MEDIA, "image envoyée depuis l'éditeur attendue (medias/…)");

/** A PDF uploaded in the editor ("medias/cp.pdf"). Same name rule as the editor (lib/depot.php). */
export const CHEMIN_DOCUMENT = /^medias\/[A-Za-z0-9][A-Za-z0-9._-]{0,99}\.pdf$/;
export const pdf = z.string().regex(CHEMIN_DOCUMENT, "un PDF envoyé depuis l'éditeur est attendu (medias/….pdf)");

/** The four poles of the workshop (docs/conception.md §2): each has a colour and a pictogram. */
export const POLES = ["numerique", "bois-metal", "textile", "reparation"] as const;
export type Pole = (typeof POLES)[number];
export const POLE_LABEL: Record<Pole, string> = {
  numerique: "Numérique",
  "bois-metal": "Bois et métal",
  textile: "Textile",
  reparation: "Réparation",
};

/** Id of a space of the shared workshop, that a machine's sheet names (« autres »: none). The bureau adds its own in
 *  reglages/espaces.json; the booking pages use the same ids. */
export const espace = z.string().regex(/^[a-z0-9-]{1,60}$/, "identifiant en minuscules, chiffres et tirets");

export const PUBLICS = ["tous", "adultes", "enfants", "femmes", "familles"] as const;
export type Public = (typeof PUBLICS)[number];
export const PUBLIC_LABEL: Record<Public, string> = {
  tous: "Tout public",
  adultes: "Adultes",
  enfants: "Enfants",
  femmes: "Brico Girls · non mixte",
  familles: "En famille",
};

export const CATEGORIE_ACTUALITE = {
  "vie-asso": "Vie de l'asso",
  projets: "Projets",
  entreprises: "Entreprises",
  recrutement: "Recrutement",
  agenda: "Agenda",
} as const;

export const CATEGORIE_PROJET = { action: "Action", projet: "Projet" } as const;
