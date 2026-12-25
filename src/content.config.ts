// Collections of contenu/ (docs/conception.md §2): one file per entry, edited from /admin/ (Fiches et réglages).
// A field the editor leaves empty arrives as "" or null and is read as absent (facultatif).
import { defineCollection } from "astro:content";
import { file, glob } from "astro/loaders";
import { z } from "astro/zod";
import { espace, facultatif, heure, image, jour, lienWeb, pdf, POLES, PUBLICS, texte } from "./lib/contenu";
import { sansAncienLien } from "./lib/reservations";

/** An image needs its text alternative. */
const avecAlt = (d: { photo?: string; alt?: string }) => !d.photo || !!d.alt?.trim();
const ALT = { message: "« alt » (description de la photo) est obligatoire quand il y a une photo", path: ["alt"] };

const evenements = defineCollection({
  loader: glob({ base: "./contenu/evenements", pattern: "**/[^_]*.md" }),
  schema: z
    .object({
      titre: texte,
      date: jour,
      /** Absent: the time was not published, and none is invented. */
      debut: facultatif(heure),
      fin: facultatif(heure),
      type: z.enum(["initiation", "stage", "atelier", "club", "evenement"]),
      pole: facultatif(z.enum(POLES)),
      public: z.enum(PUBLICS).default("tous"),
      age: facultatif(z.string().trim()),
      code: facultatif(z.string().trim().max(20)),
      tarif: facultatif(z.string().trim()),
      reserveMembres: z.boolean().default(false),
      places: facultatif(z.number().int().positive()),
      complet: z.boolean().default(false),
      statut: z.enum(["confirme", "a-confirmer", "reporte", "annule"]),
      inscription: z.preprocess(
        sansAncienLien,
        z
          .object({
            mode: z.enum(["reservation", "formulaire", "lien", "sur-place", "contact"]),
            lien: facultatif(lienWeb),
            libelle: facultatif(z.string().trim().max(60)),
          })
          .refine((i) => i.mode !== "lien" || !!i.lien, {
            message: "le lien d'inscription est obligatoire avec le mode « lien »",
            path: ["lien"],
          })
          .default({ mode: "contact" }),
      ),
      animation: facultatif(z.string().trim()),
      lieu: facultatif(z.string().trim()),
      photo: facultatif(image),
      alt: facultatif(z.string()),
      document: facultatif(pdf),
      documentLibelle: facultatif(z.string().trim().max(60)),
    })
    .refine((e) => !e.debut || !e.fin || e.fin > e.debut, {
      message: "l'heure de fin doit suivre l'heure de début",
      path: ["fin"],
    })
    .refine(avecAlt, ALT),
});

const actualites = defineCollection({
  loader: glob({ base: "./contenu/actualites", pattern: "**/[^_]*.md" }),
  schema: z
    .object({
      titre: texte,
      date: jour,
      categorie: z.enum(["vie-asso", "projets", "entreprises", "recrutement", "agenda"]),
      resume: texte.max(240),
      /** Shown first in the slideshow of the home page. */
      aLaUne: z.boolean().default(false),
      photo: facultatif(image),
      alt: facultatif(z.string()),
      document: facultatif(pdf),
      documentLibelle: facultatif(z.string().trim().max(60)),
    })
    .refine(avecAlt, ALT),
});

const projets = defineCollection({
  loader: glob({ base: "./contenu/projets", pattern: "**/[^_]*.md" }),
  schema: z
    .object({
      titre: texte,
      categorie: z.enum(["action", "projet"]),
      periode: facultatif(z.string().trim()),
      resume: texte.max(240),
      photo: facultatif(image),
      alt: facultatif(z.string()),
      partenaires: z.array(texte).default([]),
      ordre: z.number().default(100),
    })
    .refine(avecAlt, ALT),
});

const machines = defineCollection({
  loader: glob({ base: "./contenu/machines", pattern: "**/[^_]*.json" }),
  schema: z
    .object({
      nom: texte,
      pole: z.enum(POLES),
      /** Space of the workshop the machine is shown in (src/data/espaces.ts). */
      espace: z.preprocess((v) => v || "autres", espace),
      modele: facultatif(z.string().trim()),
      resume: texte.max(200),
      description: facultatif(z.string()),
      photo: facultatif(image),
      alt: facultatif(z.string()),
      /** Working area, drawn as a technical-drawing dimension: "1600 × 945 mm". */
      cote: facultatif(z.string().trim().max(40)),
      caracteristiques: z.array(z.object({ libelle: texte, valeur: texte })).default([]),
      tarif: facultatif(z.string().trim()),
      tarifNote: facultatif(z.string().trim()),
      /** Prefix of the workshop codes that train on the machine ("LAS" for #LAS2025). */
      initiation: facultatif(
        z
          .string()
          .trim()
          .regex(/^[A-Z0-9]{2,10}$/, "préfixe en capitales, sans #, par exemple LAS"),
      ),
      habilitation: z.boolean().default(false),
      aConfirmer: z.boolean().default(false),
      ordre: z.number().default(100),
    })
    .refine(avecAlt, ALT),
});

const partenaires = defineCollection({
  // The file holds { partenaires: [...] }: the online editor needs an object at the root.
  loader: file("contenu/partenaires.json", { parser: (text) => JSON.parse(text).partenaires }),
  schema: z.object({
    id: z.string().regex(/^[a-z0-9-]{1,60}$/),
    nom: texte,
    role: facultatif(z.string().trim()),
    /** « membre »: a member company or maker, shown on the network and club pages only, not among the partners. */
    rang: z.enum(["financeur", "partenaire", "reseau", "membre"]),
    /** Card on « Notre réseau de faiseurs » (members who start a business), and in the list of the club's companies. */
    faiseur: z.boolean().default(false),
    club: z.boolean().default(false),
    /** What a maker does, in a few words, and their social networks. */
    activite: facultatif(z.string().trim().max(200)),
    reseaux: z.array(z.object({ nom: texte, url: lienWeb })).default([]),
    /** Omitted when the partner's official address is not confirmed: the name then shows without a link. */
    url: facultatif(lienWeb),
    logo: facultatif(image),
  }),
});

const documents = defineCollection({
  // { documents: [...] } without ids: the PDF file name is the id.
  loader: file("contenu/documents.json", {
    parser: (text) =>
      (JSON.parse(text).documents as { fichier?: string }[]).map((d, i) => ({
        id: String(d.fichier ?? `document-${i + 1}`).replace(/^medias\//, ""),
        ...d,
      })),
  }),
  schema: z.object({
    titre: texte,
    fichier: pdf,
    description: facultatif(z.string().trim()),
    date: facultatif(jour),
  }),
});

export const collections = { evenements, actualites, projets, machines, partenaires, documents };
