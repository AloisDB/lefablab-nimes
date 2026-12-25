import { afterEach, describe, expect, test, vi } from "vitest";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import accueil from "../../contenu/pages/accueil.json";
import club from "../../contenu/pages/club-fabriquer-demain.json";
import { PAGES_PUCK } from "../data/pages";
import type { Champ } from "./champs";
import { BLOCS, type NomBloc } from "./config";
import { DONNEES_VIDES, type Donnees, type SeanceResume, type MachineResume } from "./donnees";
import { liensInconnus, Page, pageValide } from "./rendu";
import { texteRiche } from "./riche";
import { rangerCases, TableauComparatif } from "./tableau";

const page = (content: unknown[]) => ({ root: { props: {} }, content });
const texte = (props: Record<string, unknown>) => ({
  type: "Texte",
  props: { id: "t1", surtitre: "", titre: "Titre", texte: "", boutons: [], fond: "papier", ...props },
});
const fenetre = (props: Record<string, unknown>) => ({
  type: "Fenetre",
  props: { id: "f1", titre: "Annonce", texte: "", boutons: [], alt: "", jusqua: "", ...props },
});
const dessiner = (content: unknown[], donnees: Donnees = DONNEES_VIDES) =>
  renderToStaticMarkup(createElement(Page, { page: page(content) as Parameters<typeof Page>[0]["page"], donnees }));

const FICHIERS = import.meta.glob("../../contenu/pages/*.json", { eager: true, import: "default" });

describe("texte enrichi", () => {
  test("keeps bold, italics, lists and safe links", () => {
    const html =
      '<p><strong>Gras</strong> <em>it</em> <a href="/agenda/">agenda</a> <a href="mailto:a@b.fr">mail</a></p><ul><li>un</li></ul>';
    expect(texteRiche(html)).toBe(html);
  });

  test("removes scripts, events, styles and dangerous links at build time", () => {
    const html = texteRiche(
      '<p onclick="x()" style="color:red">ok<script>alert(1)</script><a href="javascript:alert(1)">x</a><img src=x onerror=y></p>',
    );
    // The link goes, its text stays.
    expect(html).toBe("<p>okx</p>");
  });
});

describe("pages de l'éditeur", () => {
  test("every page of src/data/pages.ts has its file, and every file its entry", () => {
    const ids = Object.keys(FICHIERS)
      .map((f) =>
        f
          .split("/")
          .pop()!
          .replace(/\.json$/, ""),
      )
      .sort();
    expect(ids).toEqual(PAGES_PUCK.map((p) => p.id).sort());
  });

  test("addresses are unique and end with a slash", () => {
    const adresses = PAGES_PUCK.map((p) => p.adresse);
    expect(new Set(adresses).size).toBe(adresses.length);
    for (const a of adresses) expect(a).toMatch(/^\/([a-z0-9-]+\/)?$/);
  });
});

describe("page stockée", () => {
  test("accepts the home page shipped with the site", () => {
    expect(pageValide(accueil, "accueil.json").content).toHaveLength(accueil.content.length);
  });

  test.each(Object.entries(FICHIERS))("accepts %s", (fichier, brut) => {
    expect(() => pageValide(brut, fichier)).not.toThrow();
  });

  test("refuses a site section that does not exist", () => {
    const brut = page([{ type: "Section", props: { id: "s", section: "inconnue", surtitre: "", titre: "" } }]);
    expect(() => pageValide(brut, "x.json")).toThrow("valeur non prévue");
  });

  test.each([
    ["an unknown block", page([{ type: "Iframe", props: { id: "x" } }]), "type de bloc inconnu"],
    ["an unknown field", page([texte({ couleur: "red" })]), "propriété « couleur » inconnue"],
    ["a free colour instead of a background", page([texte({ fond: "#ff0000" })]), "valeur non prévue"],
    [
      "a missing required field",
      page([
        {
          type: "BandeauPage",
          props: {
            id: "b",
            rubrique: "R",
            titre: "",
            chapo: "",
            complement: "aucun",
            boutons: [],
            alt: "",
            cote: "",
            fond: "papier",
          },
        },
      ]),
      "obligatoire",
    ],
    ["a script in rich text", page([texte({ texte: "<p>a</p><script>alert(1)</script>" })]), "seuls le gras"],
    ["an HTML comment in rich text", page([texte({ texte: "<p>a</p><!-- x -->" })]), "seuls le gras"],
    ["an image in rich text", page([texte({ texte: '<p><img src="x"></p>' })]), "seuls le gras"],
    [
      "a javascript: link in rich text",
      page([texte({ texte: '<p><a href="javascript:alert(1)">x</a></p>' })]),
      "seuls le gras",
    ],
    [
      "a javascript: button link",
      page([texte({ boutons: [{ texte: "x", lien: "javascript:alert(1)", style: "principal" }] })]),
      "un lien commence par",
    ],
    [
      "a button link with a space before it",
      page([texte({ boutons: [{ texte: "x", lien: " /agenda/", style: "principal" }] })]),
      "sans espace",
    ],
    [
      "an unexpected button style",
      page([texte({ boutons: [{ texte: "x", lien: "/", style: "rouge" }] })]),
      "valeur non prévue",
    ],
    [
      "an image outside the media folder",
      page([
        {
          type: "BandePhoto",
          props: {
            id: "p",
            surtitre: "",
            titre: "T",
            texte: "",
            boutons: [],
            photo: "../../etc/passwd",
            alt: "",
            cote: "",
            cotePhoto: "gauche",
            fond: "papier",
          },
        },
      ]),
      "image introuvable",
    ],
    [
      "more sessions than the block allows",
      page([
        {
          type: "ProchainsRendezVous",
          props: { id: "r", surtitre: "", titre: "T", nombre: 40, bouton: [], fond: "papier" },
        },
      ]),
      "nombre entre",
    ],
    ["two blocks with the same id", page([texte({}), texte({})]), "en double"],
    [
      "a PDF block without its PDF, in words that ask for a PDF",
      page([
        {
          type: "DocumentPdf",
          props: { id: "d", titre: "T", description: "", fichier: "", bouton: "Lire", fond: "papier" },
        },
      ]),
      "« PDF (choisir dans la liste ou envoyer un fichier) » est obligatoire",
    ],
    ["an id that would break the page", page([texte({ id: 'a" onmouseover="x' })]), "identifiant"],
    ["an end date that is not a date", page([fenetre({ jusqua: "31/12/2026" })]), "date attendue"],
    ["an end date that does not exist", page([fenetre({ jusqua: "2026-02-30" })]), "date attendue"],
  ])("refuses %s, saying where", (_cas, brut, message) => {
    expect(() => pageValide(brut, "contenu/pages/test.json")).toThrow(message);
    expect(() => pageValide(brut, "contenu/pages/test.json")).toThrow("contenu/pages/test.json");
  });
});

describe("liens internes de l'éditeur", () => {
  const adresses = ["/", "/agenda/", "/adherer/"];
  const bouton = (lien: string) => ({ texte: "Aller", lien, style: "principal" });

  test("accepts pages of the site, anchors, files, the editor and the booking pages", () => {
    const brut = page([
      texte({
        texte: '<p><a href="/adherer/#formules">x</a> <a href="/admin/">y</a> <a href="/reserver/#bois">z</a></p>',
        boutons: [bouton("/agenda/?public=familles"), bouton("/documents/cp.pdf")],
      }),
    ]);
    expect(liensInconnus(pageValide(brut, "x.json"), adresses)).toEqual([]);
  });

  test("names the block and the link that leads nowhere", () => {
    const brut = page([texte({ texte: '<p><a href="/nulle-part/">x</a></p>', boutons: [bouton("/agenda")] })]);
    expect(liensInconnus(pageValide(brut, "x.json"), adresses)).toEqual([
      "bloc 1 (Titre et texte) : le lien « /nulle-part/ » ne mène à aucune page du site",
      "bloc 1 (Titre et texte) : le lien « /agenda » ne mène à aucune page du site (écrire « /agenda/ »)",
    ]);
  });

  test("checks nothing while the site's addresses are unknown", () => {
    const brut = page([texte({ boutons: [bouton("/nulle-part/")] })]);
    expect(liensInconnus(pageValide(brut, "x.json"), [])).toEqual([]);
  });
});

describe("fenêtre d'annonce", () => {
  test("accepts an end date, or none", () => {
    expect(() => pageValide(page([fenetre({ jusqua: "2026-12-31" })]), "x.json")).not.toThrow();
    expect(() => pageValide(page([fenetre({ jusqua: "" })]), "x.json")).not.toThrow();
  });

  // Built at noon in Nîmes on the given day.
  const le = (jour: string) => vi.useFakeTimers({ toFake: ["Date"], now: new Date(`${jour}T11:00:00Z`) });
  afterEach(() => {
    vi.useRealTimers();
  });

  test("gives the browser its last day, and none when it shows without end", () => {
    le("2026-12-04");
    expect(dessiner([fenetre({ jusqua: "2026-12-31" })])).toContain('data-jusqua="2026-12-31"');
    expect(dessiner([fenetre({ jusqua: "" })])).not.toContain("data-jusqua");
  });

  test("is left out of the site after its last day, still drawn in the editor", () => {
    le("2026-12-31");
    expect(dessiner([fenetre({ jusqua: "2026-12-31" })])).toContain("<dialog");
    le("2027-01-01");
    expect(dessiner([fenetre({ jusqua: "2026-12-31" })])).toBe("");
    const render = BLOCS.Fenetre.render as unknown as (p: object) => Parameters<typeof renderToStaticMarkup>[0];
    const edition = renderToStaticMarkup(
      render({ ...fenetre({ jusqua: "2026-12-31" }).props, puck: { metadata: DONNEES_VIDES, isEditing: true } }),
    );
    expect(edition).toContain("b-fenetre--edition");
  });

  test("its photo waits for the window to open: lazy, no high priority, no preload", () => {
    const donnees = {
      ...DONNEES_VIDES,
      images: { "medias/annonce.jpg": { src: "/annonce.jpg", width: 1600, height: 900 } },
    };
    const html = dessiner([fenetre({ photo: "medias/annonce.jpg", alt: "Atelier" })], donnees);
    expect(html).toContain('loading="lazy"');
    expect(html).not.toMatch(/fetchpriority|rel="preload"/i);
  });
});

// Shared data as the build hands it over, for the blocks that draw from it.
const seance = (id: string, date: string, extra: Partial<SeanceResume> = {}): SeanceResume => ({
  id,
  titre: `Atelier ${id}`,
  date,
  horaire: "18 h 30 – 20 h 30",
  duree: "2 h",
  type: "initiation",
  typeLabel: "Initiation",
  public: "adultes",
  publicLabel: "Adultes",
  reserveMembres: true,
  etat: { cle: "places", libelle: "Places disponibles" },
  ...extra,
});
const machine = (id: string, extra: Partial<MachineResume> = {}): MachineResume => ({
  id,
  nom: `Machine ${id}`,
  pole: "numerique",
  espace: "autres",
  resume: "Résumé.",
  caracteristiques: [],
  habilitation: true,
  aConfirmer: false,
  ...extra,
});
const DONNEES: Donnees = {
  ...DONNEES_VIDES,
  aVenir: [
    seance("a", "2026-12-10", { code: "#LAS2025", pole: "numerique" }),
    seance("b", "2026-12-12", { etat: { cle: "complet", libelle: "Complet" } }),
    seance("c", "2026-12-19"),
  ],
  machines: [
    machine("laser", { tarif: "25 €/h", pole: "numerique" }),
    machine("scie", { pole: "bois-metal", tarif: "7 €/h" }),
    machine("scanner", { pole: "numerique" }),
  ],
  adhesion: {
    validite: "Un an de date à date",
    formules: [
      { id: "particulier", nom: "Particulier", prix: 40, unite: "par an", miseEnAvant: true },
      { id: "etudiant", nom: "Étudiant", prix: 0, miseEnAvant: false },
      { id: "structure", nom: "Structure", prix: null, detail: "Sur devis", miseEnAvant: false },
    ],
    avantages: [],
    conditions: [],
    lien: "https://www.helloasso.com/",
  },
  horaires: {
    semaine: [{ jour: "mardi", creneaux: [{ de: "14:00", a: "18:00" }] }],
    lignes: [{ jours: "Mardi", creneaux: [{ de: "14:00", a: "18:00", texte: "14 h – 18 h" }] }],
    fermetures: [{ du: "2026-12-24", au: "2027-01-04" }],
  },
};

describe("blocs alimentés par les fiches", () => {
  test("slideshow: its photos wait for the reader to come near, no preload", () => {
    const actualite = {
      id: "a1",
      titre: "Article",
      date: "2026-12-01",
      dateTexte: "1er décembre 2026",
      categorie: "projets",
      categorieLabel: "Projets",
      resume: "",
      aLaUne: true,
      photo: { src: "/photo.webp", width: 800, height: 533 },
      alt: "Une photo",
    };
    const diaporama = { type: "Diaporama", props: { ...BLOCS.Diaporama.defaultProps, id: "d1" } };
    const html = dessiner([diaporama], { ...DONNEES_VIDES, actualites: [actualite, { ...actualite, id: "a2" }] });
    expect(html.match(/<img[^>]*loading="lazy"/g)).toHaveLength(2);
    expect(html).not.toMatch(/fetchpriority|rel="preload"/i);
  });

  test("every block draws with its starting values, on the site and in the editor, with or without data", () => {
    for (const [nom, bloc] of Object.entries(BLOCS) as [NomBloc, (typeof BLOCS)[NomBloc]][]) {
      const props = { ...(bloc.defaultProps as object), id: `x-${nom}` };
      for (const donnees of [DONNEES_VIDES, DONNEES]) {
        for (const isEditing of [false, true]) {
          const render = bloc.render as unknown as (p: object) => Parameters<typeof renderToStaticMarkup>[0];
          expect(
            () => renderToStaticMarkup(render({ ...props, puck: { metadata: donnees, isEditing } })),
            `${nom}`,
          ).not.toThrow();
          expect(
            renderToStaticMarkup(render({ ...props, puck: { metadata: donnees, isEditing } })),
            `${nom}: no empty notice`,
          ).not.toContain('<p class="b-vide"></p>');
        }
      }
    }
  });

  // Puck walks all the props of a block, puck.metadata included, with the block's own fields: an inline field named
  // like a key of the data the block reads turns that data into an editable text in the editor. Like Puck, the walk
  // goes through objects and stops at arrays, which it only enters for an array field of the same name.
  const collisions = (bloc: { fields?: object; defaultProps?: object; render: unknown }) => {
    const lues = new Set<string>();
    const metadata = new Proxy(DONNEES, {
      get(cible, cle) {
        if (typeof cle === "string") lues.add(cle);
        return Reflect.get(cible, cle);
      },
    });
    const render = bloc.render as (p: object) => Parameters<typeof renderToStaticMarkup>[0];
    renderToStaticMarkup(render({ ...bloc.defaultProps, id: "x", puck: { metadata, isEditing: true } }));
    const cles = new Set<string>();
    const parcourir = (v: unknown): void => {
      if (!v || typeof v !== "object" || Array.isArray(v)) return;
      for (const [k, x] of Object.entries(v)) {
        cles.add(k);
        parcourir(x);
      }
    };
    for (const k of lues) {
      if (!Object.hasOwn(DONNEES, k)) continue;
      cles.add(k);
      parcourir(DONNEES[k as keyof Donnees]);
    }
    return Object.entries(bloc.fields ?? {})
      .filter(([k, champ]) => {
        const { contentEditable, type } = champ as { contentEditable?: boolean; type?: string };
        return cles.has(k) && (contentEditable || type === "array" || type === "object");
      })
      .map(([k]) => k);
  };

  test("no inline field is named like a key of the data its block reads", () => {
    const temoin = {
      fields: { avantages: { type: "text", contentEditable: true } },
      render: ({ puck }: { puck: { metadata: Donnees } }) =>
        createElement("p", null, puck.metadata.adhesion.avantages.length),
    };
    expect(collisions(temoin)).toEqual(["avantages"]);
    const touches = Object.entries(BLOCS)
      .map(([nom, bloc]) => [nom, collisions(bloc as never)] as const)
      .filter(([, champs]) => champs.length);
    expect(Object.fromEntries(touches)).toEqual({});
  });

  test("next sessions: n rows shown, one more kept hidden for the browser, each with its day", () => {
    const html = dessiner(
      [
        {
          type: "ProchainsRendezVous",
          props: { id: "r", surtitre: "", titre: "Agenda", nombre: 2, bouton: [], fond: "papier" },
        },
      ],
      DONNEES,
    );
    expect(html.match(/<li class="seance/g)).toHaveLength(3);
    expect(html.match(/data-jour="2026-12-19"[^>]*hidden/)).not.toBeNull();
    expect(html).toContain('data-seances="2"');
    expect(html).toContain("#LAS2025");
    expect(html).not.toContain("##");
    expect(html).toContain("Complet");
  });

  test("next sessions: every session of the first day kept on top, and an empty state that claims nothing", () => {
    const donnees = { ...DONNEES, aVenir: [seance("x", "2026-12-08"), seance("y", "2026-12-08"), ...DONNEES.aVenir] };
    const html = dessiner(
      [
        {
          type: "ProchainsRendezVous",
          props: { id: "r", surtitre: "", titre: "Agenda", nombre: 2, bouton: [], fond: "papier" },
        },
      ],
      donnees,
    );
    // A page a day old hides both sessions of the 8th and still has two to show.
    expect(html.match(/<li class="seance/g)).toHaveLength(4);
    expect(html.match(/<li class="seance[^>]*hidden/g)).toHaveLength(2);
    expect(html).toMatch(/data-si-vide[^>]*hidden[^>]*>[^<]*<a href="\/agenda\/">/);
  });

  test("next sessions: nothing on the site when the agenda is empty", () => {
    expect(
      dessiner([
        {
          type: "ProchainsRendezVous",
          props: { id: "r", surtitre: "", titre: "Agenda", nombre: 2, bouton: [], fond: "papier" },
        },
      ]),
    ).toBe("");
  });

  test("price table: only machines with a price, grouped by pole", () => {
    const html = dessiner(
      [{ type: "TableauTarifs", props: { id: "t", surtitre: "", titre: "Tarifs", texte: "", fond: "papier" } }],
      DONNEES,
    );
    expect(html).toContain("25 €/h");
    expect(html).toContain("7 €/h");
    expect(html).not.toContain("Machine scanner");
    expect(html.indexOf("Numérique")).toBeLessThan(html.indexOf("Bois et métal"));
  });

  test("membership: a price, « Gratuit » for zero, the detail when there is no price", () => {
    const html = dessiner(
      [
        {
          type: "Formules",
          props: { id: "f", surtitre: "", titre: "Adhérer", chapo: "", avantages: "", fond: "papier" },
        },
      ],
      DONNEES,
    );
    expect(html).toContain("40 €");
    expect(html).toContain("Gratuit");
    expect(html).toContain("Sur devis");
    expect(html).toContain('href="https://www.helloasso.com/"');
  });

  test("membership: the rules have their heading, the length of a membership sits by the button", () => {
    const donnees = { ...DONNEES, adhesion: { ...DONNEES.adhesion, conditions: ["Avoir une assurance."] } };
    const html = dessiner(
      [
        {
          type: "Formules",
          props: {
            id: "f",
            surtitre: "",
            titre: "Adhérer",
            chapo: "",
            avantages: "",
            regles: "Les règles du lieu",
            fond: "papier",
          },
        },
      ],
      donnees,
    );
    expect(html).toContain('<h3>Les règles du lieu</h3><ul class="formules__conditions">');
    expect(html.indexOf("Un an de date à date")).toBeGreaterThan(html.indexOf("Avoir une assurance."));
    expect(html.indexOf("Un an de date à date")).toBeLessThan(html.indexOf("helloasso"));
  });

  test("hours: the opening state is left to the browser on the site, closures carry their last day", () => {
    const html = dessiner(
      [{ type: "HorairesAcces", props: { id: "h", surtitre: "", titre: "Horaires", texte: "", fond: "sable" } }],
      DONNEES,
    );
    expect(html).toMatch(/data-etat-ouverture="" hidden=""/);
    expect(html).toContain('data-jour="2027-01-04"');
    expect(html).toContain("14 h – 18 h");
  });
});

describe("rendu", () => {
  test("draws the blocks with their texts, and filters rich text again even if the check was skipped", () => {
    const html = dessiner([
      texte({ titre: "Bonjour", texte: '<p>Salut <a href="https://lefablab.fr" onclick="x()">site</a></p>' }),
    ]);
    expect(html).toContain('<h2 id="t1-titre">Bonjour</h2>');
    expect(html).toContain('<a href="https://lefablab.fr">site</a>');
    expect(html).not.toContain("onclick");
  });
});

describe("tableau comparatif", () => {
  const tableau = (props: Record<string, unknown>) => ({
    type: "TableauComparatif",
    props: {
      id: "f",
      surtitre: "",
      titre: "Les formules",
      texte: "",
      entete: "",
      unite: "par an",
      note: "",
      fond: "papier",
      ...props,
    },
  });
  const colonnes = [
    { cle: "c1", nom: "Bronze", prix: "350 €", accroche: "", avant: false },
    { cle: "c2", nom: "Or", prix: "1 050 €", accroche: "La plus complète", avant: true },
  ];

  test("one column per offer, a row header per service, the offer put forward marked down its column", () => {
    const html = dessiner([
      tableau({
        colonnes,
        lignes: [{ intitule: "Découpe laser", precision: "160 W", c1: "5 h", c2: "12 h", c3: "oublié", c4: "" }],
      }),
    ]);
    // Scrolls from the keyboard; a group, not a second landmark named like its band.
    expect(html).toContain(
      '<div class="b-tableau__cadre" role="group" aria-labelledby="f-titre" tabindex="0" data-reveal="true"><table class="b-tableau" aria-labelledby="f-titre" style="--colonnes:2">',
    );
    expect(html).toContain('<span class="b-tableau__prix">1 050 €</span><span class="b-tableau__unite">par an</span>');
    expect(html).toContain(
      '<th scope="row">Découpe laser<span class="b-tableau__precision">160 W</span></th><td>5 h</td><td class="b-tableau__avant">12 h</td></tr>',
    );
    // A case no offer holds is not drawn; an empty first header still names its column for screen readers.
    expect(html).not.toContain("oublié");
    expect(html).toContain('<span class="visually-hidden">Prestation</span>');
  });

  test("refuses fewer than two offers, or an offer without its place in the rows", () => {
    expect(() => pageValide(page([tableau({ colonnes: colonnes.slice(0, 1), lignes: [] })]), "x.json")).toThrow(
      "entre 2 et 4",
    );
    expect(() =>
      pageValide(page([tableau({ colonnes: [colonnes[0], { ...colonnes[1], cle: "" }], lignes: [] })]), "x.json"),
    ).toThrow("obligatoire");
  });

  describe("each case stays under its offer, whatever the editor does to the list of offers", () => {
    type Props = Parameters<NonNullable<typeof TableauComparatif.resolveFields>>[0]["props"];
    type Offre = Props["colonnes"][number];
    const stocke = club.content.find((b) => b.type === "TableauComparatif")!.props as unknown as Props & { id: string };
    const echappe = (s: unknown) => renderToStaticMarkup(createElement("i", null, s as string)).slice(3, -4);
    // What the page shows, left to right: each offer's name and its cases from top to bottom.
    const vu = (props: Props) => {
      const html = dessiner([{ type: "TableauComparatif", props }]);
      const noms = [...html.matchAll(/<span class="b-tableau__nom">([^<]*)</g)].map((m) => m[1]);
      const lignes = [...html.split("<tbody>")[1].matchAll(/<tr>(.*?)<\/tr>/g)].map((m) =>
        [...m[1].matchAll(/<td[^>]*>([^<]*)<\/td>/g)].map((c) => c[1]),
      );
      return noms.map((nom, j) => [nom, lignes.map((l) => l[j])]);
    };
    const avant = Object.fromEntries(vu(stocke)) as Record<string, string[]>;
    // The editor's own gestures on the list: delete, duplicate (the copy goes before the original), move, add.
    const supprimer = (p: Props, nom: string) =>
      rangerCases({ ...p, colonnes: p.colonnes.filter((c) => c.nom !== nom) });
    const nouvelle = { nom: "Formule", prix: "", accroche: "", avant: false } as unknown as Offre;

    test("the club's page is drawn as before: Bronze, Argent and Or each over their own cases", () => {
      expect(vu(stocke)).toEqual([
        ["Bronze", stocke.lignes.map((l) => echappe(l.c1))],
        ["Argent", stocke.lignes.map((l) => echappe(l.c2))],
        ["Or", stocke.lignes.map((l) => echappe(l.c3))],
      ]);
      expect(avant.Or.slice(0, 3)).toEqual(["5", "12 h", "20 h"]);
      // Opened in the editor, it needs no change, so it is not taken for an unpublished edit.
      expect(rangerCases(stocke)).toEqual(stocke);
    });

    test("deleting an offer keeps the others' cases, and its own never come back under a new offer", () => {
      const sansArgent = supprimer(stocke, "Argent");
      expect(vu(sansArgent)).toEqual([
        ["Bronze", avant.Bronze],
        ["Or", avant.Or],
      ]);
      const ajout = rangerCases({ ...sansArgent, colonnes: [...sansArgent.colonnes, nouvelle] });
      expect(vu(ajout)).toEqual([
        ["Bronze", avant.Bronze],
        ["Or", avant.Or],
        ["Formule", avant.Bronze.map(() => "")],
      ]);
      expect(JSON.stringify(ajout)).not.toContain("4 places par apéro");
    });

    test("a duplicated offer starts with its original's cases, then each has its own; moved, they follow", () => {
      let p = supprimer(stocke, "Argent");
      p = rangerCases({ ...p, colonnes: [p.colonnes[0], ...p.colonnes] });
      p = rangerCases({ ...p, colonnes: [p.colonnes[2], p.colonnes[0], p.colonnes[1]] });
      expect(vu(p)).toEqual([
        ["Or", avant.Or],
        ["Bronze", avant.Bronze],
        ["Bronze", avant.Bronze],
      ]);
      const copie = p.colonnes[2].cle;
      const change = { ...p, lignes: p.lignes.map((l, i) => (i === 0 ? { ...l, [copie]: "2" } : l)) };
      expect(vu(change).map(([nom, cases]) => [nom, cases[0]])).toEqual([
        ["Or", "5"],
        ["Bronze", "1"],
        ["Bronze", "2"],
      ]);
      // Nothing is left in a place that no offer holds.
      const libres = ["c1", "c2", "c3", "c4"].filter(
        (k) => !p.colonnes.some((c) => c.cle === k),
      ) as (keyof (typeof p.lignes)[number])[];
      expect(libres).toEqual(["c4"]);
      for (const l of p.lignes) for (const k of libres) expect(l[k]).toBe("");
    });

    test("offers stored before they had a place keep the cases drawn under them", () => {
      const ancien = {
        ...stocke,
        colonnes: stocke.colonnes.map((c) => ({ ...c, cle: undefined })),
      } as unknown as Props;
      expect(rangerCases(ancien)).toEqual(stocke);
      expect(TableauComparatif.resolveData!({ props: { ...ancien, id: "formules" } as never }).props).toEqual(stocke);
    });

    test("in the editor, a row's cases are named after their offers and in their order; the place stays hidden", () => {
      const p = rangerCases({ ...stocke, colonnes: [stocke.colonnes[2], stocke.colonnes[0], stocke.colonnes[1]] });
      const champs = TableauComparatif.resolveFields!({ props: p }, { fields: TableauComparatif.fields });
      const sous = (champ: Champ) => Object.entries((champ as { arrayFields: Record<string, Champ> }).arrayFields);
      expect(sous(champs.lignes).map(([k, c]) => [k, c.label])).toEqual([
        ["intitule", "Intitulé"],
        ["precision", "Précision (facultatif)"],
        ["c3", "Or"],
        ["c1", "Bronze"],
        ["c2", "Argent"],
      ]);
      expect(Object.fromEntries(sous(champs.colonnes)).cle.visible).toBe(false);
    });
  });
});
