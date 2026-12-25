// Pages built with the page editor (contenu/pages/<id>.json, docs/conception.md §1 and §2.10): their address, and the
// title and description the bureau sets in the editor (root of the page file), with the values below when empty.
// A page file without an entry here fails the tests (npm test, src/blocs/blocs.test.ts); the build would skip it.

export interface PagePuck {
  id: string;
  titre: string;
  adresse: string;
  /** Meta description of the page. */
  description: string;
}

const PAGES: PagePuck[] = [
  {
    id: "accueil",
    titre: "Accueil",
    adresse: "/",
    description: "Le FabLab de Nîmes : un grand atelier ouvert à tous pour apprendre, fabriquer, partager et diffuser.",
  },
  {
    id: "centre-d-apprentissage",
    titre: "Centre d'apprentissage",
    adresse: "/centre-d-apprentissage/",
    description: "Initiations, clubs, ateliers et Repaire Café du FabLab de Nîmes, pour tous les niveaux.",
  },
  {
    id: "machines",
    titre: "Notre atelier partagé",
    adresse: "/machines/",
    description: "Les espaces et les machines du FabLab de Nîmes : fonctionnement, tarifs et réservation.",
  },
  {
    id: "agenda",
    titre: "Agenda des ateliers",
    adresse: "/agenda/",
    description: "Initiations, stages, clubs et ateliers du FabLab de Nîmes, mois par mois.",
  },
  {
    id: "adherer",
    titre: "Adhérer",
    adresse: "/adherer/",
    description: "Devenir membre du FabLab de Nîmes : les formules, les étapes et les questions fréquentes.",
  },
  {
    id: "entreprises",
    titre: "Notre entreprise",
    adresse: "/entreprises/",
    description:
      "Prestations de conception et de fabrication du FabLab de Nîmes pour les entreprises et les structures publiques.",
  },
  {
    id: "reseau-de-faiseurs",
    titre: "Réseau de faiseurs",
    adresse: "/reseau-de-faiseurs/",
    description: "Les entrepreneurs et les petites entreprises qui collaborent avec le FabLab de Nîmes.",
  },
  {
    id: "laboratoire",
    titre: "Laboratoire",
    adresse: "/laboratoire/",
    description: "Les projets de recherche du FabLab de Nîmes et leurs financeurs.",
  },
  {
    id: "club-fabriquer-demain",
    titre: "Club Fabriquer demain",
    adresse: "/club-fabriquer-demain/",
    description:
      "Le club entreprises du FabLab de Nîmes : un atelier partagé, des formules annuelles et des rencontres pour les entreprises du Gard.",
  },
  {
    id: "le-blog",
    titre: "Actualités",
    adresse: "/le-blog/",
    description: "Les actualités du FabLab de Nîmes : vie de l'association, projets, recrutements.",
  },
  {
    id: "actions-et-projets",
    titre: "Actions et projets",
    adresse: "/actions-et-projets/",
    description: "Les actions et les projets menés par le FabLab de Nîmes et ses partenaires.",
  },
  {
    id: "le-lieu",
    titre: "Notre histoire",
    adresse: "/le-lieu/",
    description:
      "Le FabLab de Nîmes : l'association Les Incroyables Possibles, le bureau, l'équipe, les partenaires et l'accès.",
  },
  {
    id: "la-charte-d-un-fablab",
    titre: "La charte d'un fablab",
    adresse: "/la-charte-d-un-fablab/",
    description: "La charte d'un fablab, que le FabLab de Nîmes fait sienne.",
  },
  {
    id: "contact",
    titre: "Contact",
    adresse: "/contact/",
    description: "Écrire au FabLab de Nîmes, l'appeler ou venir : horaires, adresse, accès en bus.",
  },
  {
    id: "documents",
    titre: "Documents",
    adresse: "/documents/",
    description: "Les documents publics du FabLab de Nîmes, à lire dans le navigateur.",
  },
];

const FICHIERS = import.meta.glob<{ root?: { props?: Record<string, unknown> } }>("../../contenu/pages/*.json", {
  eager: true,
  import: "default",
});

/** A text set in the page editor, or the fallback when it is missing or blank. */
const reglage = (valeur: unknown, defaut: string): string =>
  typeof valeur === "string" && valeur.trim() ? valeur.trim() : defaut;

/** A page with the title and description set in the editor (root props of its file), its own ones when blank. */
export const avecReglages = (p: PagePuck, props: Record<string, unknown>): PagePuck => ({
  ...p,
  titre: reglage(props.titre, p.titre),
  description: reglage(props.description, p.description),
});

export const PAGES_PUCK: PagePuck[] = PAGES.map((p) =>
  avecReglages(p, FICHIERS[`../../contenu/pages/${p.id}.json`]?.root?.props ?? {}),
);

export const pagePuck = (id: string): PagePuck => {
  const page = PAGES_PUCK.find((p) => p.id === id);
  if (!page) throw new Error(`Page inconnue : ${id} (src/data/pages.ts)`);
  return page;
};
