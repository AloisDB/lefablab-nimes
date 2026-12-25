// The forms of « Fiches et réglages » (editeur/lib/configuration.php, Decap CMS) and the schemas the site build checks
// (src/content.config.ts, src/data/*.ts) must never drift apart: same field names, same choices in the lists, and a
// field the form lets the bureau leave empty must not stop the publication.
import { execFileSync } from "node:child_process";
import { readdirSync, readFileSync } from "node:fs";
import { basename } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it, test, vi } from "vitest";
import { z } from "astro/zod";
import { collections } from "../content.config";
import { lire, pdf, texte } from "../lib/contenu";
import { SCHEMA_ADHESION, SCHEMA_ASSOCIATION } from "./association";
import { ESPACES_ATELIER, SCHEMA_ESPACES } from "./espaces";
import { MENU_CARACTERES, SCHEMA_SITE } from "./site";
import reglages from "../../contenu/reglages/site.json";

vi.mock("astro:content", () => ({ defineCollection: (c: unknown) => c }));

interface Champ {
  name: string;
  widget: string;
  required?: boolean;
  fields?: Champ[];
  field?: Champ;
  options?: (string | { value: string })[];
  summary?: string;
  pattern?: [string, string];
  choose_url?: boolean;
  min?: number;
  max?: number;
  hint?: string;
}
interface Collection {
  name: string;
  fields?: Champ[];
  files?: { name: string; fields: Champ[] }[];
  identifier_field?: string;
  sortable_fields?: string[];
  summary?: string;
}

/** The configuration exactly as the editor hands it to Decap. */
const php = fileURLToPath(new URL("../../editeur/lib/configuration.php", import.meta.url));
const config: { collections: Collection[] } = JSON.parse(
  execFileSync(
    "php",
    [
      "-r",
      // With the spaces as the bureau last wrote them, as editeur/public/fiches.php gives them.
      'require $argv[1]; echo json_encode(configuration::get("https://lefablab.fr/admin/api.php", "https://lefablab.fr", json_decode($argv[2], true)));',
      php,
      JSON.stringify(ESPACES_ATELIER.map((e) => ({ label: e.nom, value: e.id }))),
    ],
    {
      encoding: "utf8",
    },
  ),
);

const schema = (nom: keyof typeof collections) => (collections[nom] as unknown as { schema: z.ZodType }).schema;
/** Decap collection, or "collection/file" for a single file. */
const SCHEMAS: Record<string, z.ZodType> = {
  evenements: schema("evenements"),
  actualites: schema("actualites"),
  machines: schema("machines"),
  projets: schema("projets"),
  // Both files hold { <name>: [...] }; the loaders read the list.
  "documents/documents": z.object({ documents: z.array(schema("documents")) }),
  "partenaires/partenaires": z.object({ partenaires: z.array(schema("partenaires")) }),
  "reglages/site": SCHEMA_SITE,
  "reglages/adhesion": SCHEMA_ADHESION,
  "reglages/association": SCHEMA_ASSOCIATION,
  "reglages/espaces": SCHEMA_ESPACES,
};

interface Def {
  type: string;
  innerType?: z.ZodType;
  out?: z.ZodType;
  shape?: Record<string, z.ZodType>;
  element?: z.ZodType;
  entries?: Record<string, string>;
  checks?: { _zod: { def: { check: string; minimum?: number; maximum?: number } } }[];
}
/** The schema under its optional, default and preprocess wrappers. */
function def(s: z.ZodType): Def {
  const d = s._zod.def as unknown as Def;
  if (d.innerType) return def(d.innerType);
  if (d.type === "pipe" && d.out) return def(d.out);
  return d;
}

/** Field names a summary or a sort refers to: « {{date | date('DD/MM/YYYY')}} — {{titre}} » → date, titre. */
const references = (texte = "") => [...texte.matchAll(/{{\s*([A-Za-z]\w*)/g)].map((m) => m[1]);

/** Decap writes an optional field left empty as "" or null, or leaves it out. */
const vides = (c: Champ) => (["boolean", "list", "object"].includes(c.widget) ? [undefined] : [undefined, "", null]);

function memesChamps(champs: Champ[], s: z.ZodType, ou: string) {
  const forme = def(s).shape;
  expect(forme, `${ou} : objet attendu dans le schéma`).toBeDefined();
  const noms = champs.map((c) => c.name).filter((n) => n !== "body"); // body: the Markdown text, not the front matter
  expect([...noms].sort(), ou).toEqual(Object.keys(forme!).sort());
  for (const c of champs) if (c.name !== "body") memeChamp(c, forme![c.name], `${ou}.${c.name}`);
}

function memeChamp(c: Champ, s: z.ZodType, ou: string) {
  if (c.required === false) {
    for (const v of vides(c))
      expect(s.safeParse(v).success, `${ou} laissé vide (${JSON.stringify(v)}) refusé par le site`).toBe(true);
  }
  const d = def(s);
  // A list of choices drawn from the content (the spaces of the workshop) has no enumeration to compare with.
  if (c.widget === "select" && d.entries) {
    const valeurs = (c.options ?? []).map((o) => (typeof o === "string" ? o : o.value));
    expect([...valeurs].sort(), `${ou} : choix`).toEqual(Object.values(d.entries).sort());
  }
  if (c.widget === "object") memesChamps(c.fields ?? [], s, ou);
  if (c.widget === "list") {
    expect(d.type, `${ou} : liste attendue dans le schéma`).toBe("array");
    // A list the form lets the bureau save must be one the build takes: same least and most items.
    const borne = (nom: string) => d.checks?.map((k) => k._zod.def).find((k) => k.check === nom);
    expect([c.min, c.max], `${ou} : nombre d'éléments`).toEqual([
      borne("min_length")?.minimum,
      borne("max_length")?.maximum,
    ]);
    if (c.fields) {
      memesChamps(c.fields, d.element!, `${ou}[]`);
      for (const r of references(c.summary))
        expect(
          c.fields.map((f) => f.name),
          `${ou} : résumé`,
        ).toContain(r);
    } else expect(def(d.element!).type, `${ou}[] : texte attendu`).toBe("string");
  }
}

/** The settings in place, changed by `modifier`. */
const site = (modifier: (s: z.input<typeof SCHEMA_SITE>) => void) => {
  const s = structuredClone(reglages) as z.input<typeof SCHEMA_SITE>; // JSON reads "jour" as any string
  modifier(s);
  return s;
};

describe("forms of the online editor (Fiches et réglages)", () => {
  const formulaires = config.collections.flatMap((c) =>
    c.files
      ? c.files.map((f) => ({ cle: `${c.name}/${f.name}`, fields: f.fields, c }))
      : [{ cle: c.name, fields: c.fields ?? [], c }],
  );

  it("cover every schema of the content, and only those", () => {
    expect(formulaires.map((f) => f.cle).sort()).toEqual(Object.keys(SCHEMAS).sort());
  });

  for (const { cle, fields, c } of formulaires) {
    it(`${cle}: same fields as the site's schema`, () => {
      memesChamps(fields, SCHEMAS[cle], cle);
      const noms = fields.map((f) => f.name);
      for (const r of [c.identifier_field, ...(c.sortable_fields ?? []), ...references(c.summary)].filter(Boolean)) {
        expect(noms, `${cle} : résumé, tri ou identifiant`).toContain(r);
      }
    });
  }
});

describe("reglages/site: what the form lets the bureau type, the build takes, and only that", () => {
  const champs = config.collections.find((c) => c.name === "reglages")!.files!.find((f) => f.name === "site")!.fields;
  const champ = (liste: string, nom: string) =>
    champs.find((f) => f.name === liste)!.fields!.find((f) => f.name === nom)!;
  type Site = z.input<typeof SCHEMA_SITE>;
  const LIENS: [string, boolean][] = [
    ["/", true],
    ["/agenda/", true],
    ["/contact/?sujet=visite", true],
    ["/le-lieu/#acces", true],
    ["https://www.helloasso.com/associations/les-incroyables-possibles", true],
    ["//exemple.fr/", false],
    ["http://lefablab.fr/", false],
    ["javascript:alert(1)", false],
    ["mailto:maker@lefablab.fr", false],
    ["agenda/", false],
    ["https://", false],
    ["/le lieu/", false],
    [" /agenda/", false],
  ];
  const REGLES: [string, string, (s: Site, v: string) => void, [string, boolean][]][] = [
    ["menu", "lien", (s, v) => (s.menu[0].lien = v), LIENS],
    ["piedDePage", "lien", (s, v) => (s.piedDePage[0].lien = v), LIENS],
    ["annonce", "lien", (s, v) => (s.annonce = { ...s.annonce, lien: v }), LIENS],
    // The subject becomes the e-mail's subject, which public/contact.php cuts at 80 characters.
    [
      "sujetsContact",
      "texte",
      (s, v) => (s.sujetsContact[0].texte = v),
      [
        ["x".repeat(80), true],
        ["x".repeat(81), false],
      ],
    ],
    [
      "sujetsContact",
      "cle",
      (s, v) => (s.sujetsContact[0].cle = v),
      [
        ["devis", true],
        ["club-2027", true],
        ["Devis", false],
        ["devis entreprise", false],
        ["x".repeat(31), false],
      ],
    ],
  ];
  for (const [liste, nom, poser, valeurs] of REGLES) {
    it(`${liste}.${nom}`, () => {
      const motif = new RegExp(champ(liste, nom).pattern![0]);
      for (const [v, valable] of valeurs) {
        expect(motif.test(v), `formulaire : ${JSON.stringify(v)}`).toBe(valable);
        expect(SCHEMA_SITE.safeParse(site((s) => poser(s, v))).success, `fabrication : ${JSON.stringify(v)}`).toBe(
          valable,
        );
      }
    });
  }

  it("menu: the form gives the length the build allows (the save refuses more: rules between fields below)", () => {
    expect(champs.find((f) => f.name === "menu")!.hint).toContain(`${MENU_CARACTERES} caractères`);
  });
});

/** Every field of the forms, lists and objects included. */
const tousLesChamps = (champs: Champ[]): Champ[] =>
  champs.flatMap((c) => [c, ...tousLesChamps(c.fields ?? []), ...(c.field ? tousLesChamps([c.field]) : [])]);
const champs = tousLesChamps(
  config.collections.flatMap((c) => [...(c.fields ?? []), ...(c.files ?? []).flatMap((f) => f.fields)]),
);

test("a machine's sheet offers the spaces of the workshop, and the page shows each of them", () => {
  const choix = config.collections.find((c) => c.name === "machines")!.fields!.find((c) => c.name === "espace")!;
  const valeurs = choix.options!.map((o) => (typeof o === "string" ? o : o.value));
  expect([...valeurs].sort()).toEqual([...new Set([...ESPACES_ATELIER.map((e) => e.id), "autres"])].sort());
});

describe("images and PDFs in the forms", () => {
  const contenu = fileURLToPath(new URL("../../contenu/", import.meta.url));
  /** The PDFs the content already links: the list of documents, and the news items and events. */
  const enPlace = [
    ...(
      JSON.parse(readFileSync(`${contenu}documents.json`, "utf8")) as { documents: { fichier: string }[] }
    ).documents.map((d) => d.fichier),
    ...["actualites", "evenements"].flatMap((dossier) =>
      readdirSync(`${contenu}${dossier}`)
        .filter((f) => f.endsWith(".md"))
        .map(
          (f) =>
            readFileSync(`${contenu}${dossier}/${f}`, "utf8")
              .split("---")[1]
              ?.match(/^document:\s*"?([^"\n]+?)"?\s*$/m)?.[1],
        )
        .filter((v): v is string => !!v),
    ),
  ];

  it("only take files sent from the editor (no « Insérer depuis une adresse web »)", () => {
    const fichiers = champs.filter((c) => c.widget === "file" || c.widget === "image");
    expect(fichiers.length).toBeGreaterThan(3);
    for (const c of fichiers) expect(c.choose_url, `${c.name} : choose_url`).toBe(false);
  });

  it("let every PDF already in the content be saved again (Decap tests the pattern on the file name alone)", () => {
    const pdfs = champs.filter((c) => c.widget === "file");
    expect(enPlace.length).toBeGreaterThan(3);
    for (const c of pdfs) {
      expect(c.pattern, `${c.name} : pattern`).toBeDefined();
      for (const v of enPlace) {
        expect(new RegExp(c.pattern![0]).test(basename(v)), `${c.name} refuse ${v}`).toBe(true);
        expect(pdf.safeParse(v).success, `le site refuse ${v}`).toBe(true);
      }
      expect(new RegExp(c.pattern![0]).test("programme.pdf.exe"), `${c.name} : autre chose qu'un PDF`).toBe(false);
    }
  });
});

describe("rules between fields, refused at save (editeur/public/fiches.js, preSave)", () => {
  const source = readFileSync(fileURLToPath(new URL("../../editeur/public/fiches.js", import.meta.url)), "utf8");
  // The browser script, run with a stand-in page: only its rules are kept.
  const faute = new Function("window", "document", `${source}\nreturn faute;`)({}, { addEventListener() {} }) as (
    d: unknown,
  ) => string | undefined;

  const atelier = { titre: "Atelier réparation", date: "2026-12-19", type: "atelier", statut: "confirme" };
  const CAS: [string, z.ZodType, unknown, boolean][] = [
    ["photo sans description", SCHEMAS.evenements, { ...atelier, photo: "medias/a.jpg" }, false],
    [
      "description faite d'espaces",
      SCHEMAS.actualites,
      { titre: "T", date: "2026-12-04", categorie: "projets", resume: "R", photo: "medias/a.jpg", alt: "  " },
      false,
    ],
    [
      "photo décrite",
      SCHEMAS.machines,
      { nom: "Laser", pole: "numerique", resume: "R", photo: "medias/a.jpg", alt: "La découpeuse laser" },
      true,
    ],
    ["billetterie sans lien", SCHEMAS.evenements, { ...atelier, inscription: { mode: "lien", lien: "" } }, false],
    [
      "billetterie avec lien",
      SCHEMAS.evenements,
      { ...atelier, inscription: { mode: "lien", lien: "https://www.helloasso.com/" } },
      true,
    ],
    [
      "inscription avec un compte",
      SCHEMAS.evenements,
      { ...atelier, inscription: { mode: "reservation", lien: "", libelle: "" } },
      true,
    ],
    ["fin avant le début", SCHEMAS.evenements, { ...atelier, debut: "20:00", fin: "18:00" }, false],
    ["fin à l'heure du début", SCHEMAS.evenements, { ...atelier, debut: "18:00", fin: "18:00" }, false],
    ["début seul", SCHEMAS.evenements, { ...atelier, debut: "18:00", fin: "" }, true],
    [
      "créneau inversé",
      SCHEMA_SITE,
      site((s) => (s.horaires.semaine[0].creneaux = [{ de: "13:00", a: "10:00" }])),
      false,
    ],
    ["jour de chaque semaine sans créneau", SCHEMA_SITE, site((s) => (s.horaires.semaine[0].creneaux = [])), false],
    // The form's number field, emptied, saves "".
    [
      "rang vidé, sans créneau",
      SCHEMA_SITE,
      site((s) => (s.horaires.semaine[0] = { jour: "mardi", rang: "", creneaux: [] })),
      false,
    ],
    [
      "3e samedi sans créneau",
      SCHEMA_SITE,
      site((s) => (s.horaires.semaine[0] = { jour: "samedi", rang: 3, creneaux: [] })),
      true,
    ],
    // Only a Saturday has a line of the hours for its week of the month: the header alone would say « Ouvert ».
    [
      "1er mercredi du mois",
      SCHEMA_SITE,
      site((s) => (s.horaires.semaine[0] = { jour: "mercredi", rang: 1, creneaux: [{ de: "18:00", a: "21:00" }] })),
      false,
    ],
    ["fermeture inversée", SCHEMA_SITE, site((s) => (s.fermetures = [{ du: "2026-12-24", au: "2026-12-20" }])), false],
    ["fermeture d'un jour", SCHEMA_SITE, site((s) => (s.fermetures = [{ du: "2026-12-24", au: "2026-12-24" }])), true],
    [
      "menu à la longueur permise",
      SCHEMA_SITE,
      site((s) => (s.menu = [{ texte: "x".repeat(MENU_CARACTERES), lien: "/" }])),
      true,
    ],
    [
      "menu trop long pour une ligne",
      SCHEMA_SITE,
      site((s) => (s.menu = [{ texte: "x".repeat(MENU_CARACTERES + 1), lien: "/" }])),
      false,
    ],
    ["réglages en place", SCHEMA_SITE, reglages, true],
  ];
  for (const [nom, schema, donnees, valable] of CAS) {
    it(`${nom}: ${valable ? "saved" : "refused"}, as the build decides`, () => {
      expect(schema.safeParse(donnees).success, "fabrication").toBe(valable);
      expect(faute(donnees) === undefined, "enregistrement").toBe(valable);
    });
  }

  it("refuses two partners with one id, and one PDF listed twice: the site would keep only one", () => {
    const partenaire = { nom: "N", rang: "partenaire" };
    expect(
      faute({
        partenaires: [
          { ...partenaire, id: "a" },
          { ...partenaire, id: "b" },
        ],
      }),
    ).toBeUndefined();
    expect(
      faute({
        partenaires: [
          { ...partenaire, id: "a" },
          { ...partenaire, id: "a" },
        ],
      }),
    ).toContain("« a »");
    expect(
      faute({
        documents: [
          { titre: "A", fichier: "medias/a.pdf" },
          { titre: "B", fichier: "medias/a.pdf" },
        ],
      }),
    ).toContain("a.pdf");
    expect(
      faute({ partenaires: ["Région Occitanie", "Région Occitanie"] }),
      "partenaires d'un projet : des noms",
    ).toBeUndefined();
  });
});

describe("messages of a failed publication", () => {
  it("are in French, zod's own included", () => {
    expect(() =>
      lire(
        z.object({ nom: texte, statut: z.enum(["confirme", "annule"]) }),
        { nom: " ", statut: "x" },
        "machines/essai.json",
      ),
    ).toThrow(/Contenu invalide dans contenu\/machines\/essai\.json\n  nom : Trop petit.*\n  statut : Option invalide/);
  });
});
