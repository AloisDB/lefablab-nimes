// Identity, hours, links and legal facts of the FabLab: single source for every page. Read from
// contenu/reglages/site.json (docs/conception.md §2.1), which the board edits online (/admin/ › Fiches et réglages).
import { z } from "astro/zod";
import { facultatif, heure, jour, lienWeb, lire, texte } from "../lib/contenu";
import { joursAvant } from "../lib/dates";
import { JOURS, phraseSamedi } from "../lib/horaires";
import reglages from "../../contenu/reglages/site.json";

/** Where a link set here may lead: a page of the site (/…) or an https:// address. Same rule in the form (LIEN_OU_PAGE). */
const lienOuPage = z.string().regex(/^(https:\/\/\S+|\/(?!\/)\S*)$/, "lien https:// ou page du site (/…)");
const lienNomme = z.object({ texte, lien: lienOuPage });

/** From 1200 px the full menu holds on its line with nine names, 115 characters in all (src/styles/layout.css). */
export const MENU_CARACTERES = 115;

/** Strip under the header, on every page. */
const annonce = z
  .object({
    // Defaults too: the form editor leaves an unticked box or an empty text out of the file it saves.
    visible: z.boolean().default(false),
    texte: z.string().trim().max(160).default(""),
    lienTexte: facultatif(z.string().trim().max(40)),
    lien: facultatif(lienOuPage),
    // Last day shown, in Nîmes (inclusive); empty: no end. Same field as the announcement window block.
    jusqua: facultatif(jour),
  })
  .refine((a) => !a.visible || a.texte.length > 0, {
    message: "le texte est obligatoire quand l'annonce est visible",
    path: ["texte"],
  })
  .default({ visible: false, texte: "" });

/** Whether the strip shows at `maintenant`: ticked, and its last day (in Nîmes) not past. */
export const annonceEnCours = (a: z.infer<typeof annonce>, maintenant: Date): boolean =>
  a.visible && (!a.jusqua || joursAvant(a.jusqua, maintenant) >= 0);

const creneau = z
  .object({ de: heure, a: heure, note: facultatif(z.string().trim()) })
  .refine((c) => c.a > c.de, { message: "l'heure de fermeture doit suivre l'heure d'ouverture", path: ["a"] });

/** Schema of reglages/site.json; the form editor's fields must match it (src/data/fiches.test.ts). */
export const SCHEMA_SITE = z.object({
  nom: texte,
  structure: texte,
  slogan: texte,
  url: lienWeb,
  email: z.email(),
  telephone: texte,
  adresse: z.object({
    lieu: facultatif(z.string().trim()),
    rue: texte,
    codePostal: z.string().regex(/^\d{5}$/, "code postal à 5 chiffres"),
    ville: texte,
  }),
  itineraire: facultatif(lienWeb),
  acces: facultatif(z.string().trim()),
  horaires: z.object({
    // rang: one week of the month only (3: « le 3e samedi »); no slot: open that day at the agenda's hours.
    semaine: z.array(
      z
        .object({
          jour: z.enum(JOURS),
          rang: facultatif(z.number().int().min(1).max(5)),
          creneaux: z.array(creneau).default([]),
        })
        // Emptying the slots does not close a weekly day: the site would say it is open, at the agenda's hours.
        .refine((j) => j.rang !== undefined || j.creneaux.length > 0, {
          message:
            "un jour ouvert chaque semaine a au moins un créneau (seul un samedi qui a un rang dans le mois peut n'en avoir aucun)",
          path: ["creneaux"],
        })
        // A day with a rank has its line in the hours only as « Samedi » (phraseSamedi): any other day would make the
        // header say « Ouvert » with no line of the hours to show it.
        .refine((j) => j.rang === undefined || j.jour === "samedi", {
          message: "seul le samedi peut avoir un rang dans le mois",
          path: ["rang"],
        }),
    ),
    note: facultatif(z.string().trim()),
  }),
  fermetures: z
    .array(
      z
        .object({ du: jour, au: jour, motif: facultatif(z.string().trim()) })
        .refine((f) => f.au >= f.du, { message: "la fin de la fermeture précède son début", path: ["au"] }),
    )
    .default([]),
  reseaux: z.array(z.object({ nom: texte, url: lienWeb })).default([]),
  newsletter: facultatif(lienWeb),
  newsletterTexte: facultatif(z.string().trim()),
  helloasso: z.object({ adhesion: lienWeb, dons: facultatif(lienWeb) }),
  annonce,
  // Main navigation, on its own line under the « Adhésion » and « Réserver une machine » buttons.
  menu: z
    .array(lienNomme)
    .min(1)
    .max(9)
    .refine((m) => m.reduce((n, l) => n + l.texte.length, 0) <= MENU_CARACTERES, {
      message: `les noms du menu font plus de ${MENU_CARACTERES} caractères en tout : le menu ne tiendrait plus sur une ligne`,
    }),
  // Column « Le FabLab » of the footer; the legal links stay in the code, with the legal pages.
  piedDePage: z.array(lienNomme).min(1),
  // The text is the e-mail's subject (80 characters at most, public/contact.php); the key lets a link pick it
  // (/contact/?sujet=devis).
  sujetsContact: z
    .array(
      z.object({
        texte: texte.max(80),
        cle: facultatif(z.string().regex(/^[a-z0-9-]{1,30}$/, "minuscules, chiffres et tirets")),
      }),
    )
    .min(1),
  legal: z.object({
    rna: texte,
    siret: texte,
    fondation: texte,
    siege: texte,
    directeurPublication: texte,
    hebergeur: texte,
    hebergeurContact: facultatif(z.string().trim()),
  }),
});

const R = lire(SCHEMA_SITE, reglages, "reglages/site.json");

export const SITE = R;
export const HORAIRES = { ...R.horaires, samedi: phraseSamedi(R.horaires.semaine) };
export const FERMETURES = R.fermetures;
export const ANNONCE = R.annonce;
export const HELLOASSO = R.helloasso;
/** Booking pages of the members (editeur/membres/), installed next to the site; a space is at #<its id>. */
export const LIEN_RESERVATION = "/reserver/";
/** Social links, in the bureau's order. */
export const LIENS_RESEAUX = R.reseaux;
export const LEGAL = R.legal;

/** « Site EERIE, 69 rue Georges Besse, 30900 Nîmes » as lines. */
export const ADRESSE_LIGNES = [R.adresse.lieu, R.adresse.rue, `${R.adresse.codePostal} ${R.adresse.ville}`].filter(
  (l): l is string => !!l,
);

/** "09 80 56 14 08" → "tel:+33980561408". */
export const lienTelephone = (n: string): string => `tel:${n.replace(/\D/g, "").replace(/^0/, "+33")}`;

const CONTRACTION: Record<string, string> = { Le: "du", Les: "des", La: "de la" };

/**
 * The site name inside a sentence (it is editable, with or without an article): « le FabLab de Nîmes », or after
 * « de » with the French contraction: « du FabLab de Nîmes », « des … », « de la … », « de l’… », « d’… », « de … ».
 */
export function nomEnPhrase(nom: string, apresDe = false): string {
  const article = /^(Les?|La) (.+)$/su.exec(nom);
  if (article) return `${apresDe ? CONTRACTION[article[1]] : article[1].toLowerCase()} ${article[2]}`;
  const elision = /^L['’](.+)$/su.exec(nom);
  if (elision) return `${apresDe ? "de " : ""}l’${elision[1]}`;
  if (!apresDe) return nom;
  return /^[aeiouyàâéèêëîïôûœ]/iu.test(nom) ? `d’${nom}` : `de ${nom}`;
}
