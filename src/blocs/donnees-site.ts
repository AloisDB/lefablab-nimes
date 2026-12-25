// The site's shared data, in the form the page editor's blocks read (src/blocs/donnees.ts), with optimised images.
// Computed once per build: by the pages drawn from contenu/pages/*.json and by /donnees-editeur.json.
import { getImage } from "astro:assets";
import type { ImageMetadata } from "astro";
import { formatJourMois } from "../lib/dates";
import { codeInitiation, dureeSeance, etat, horaire, TYPE_LABEL } from "../lib/evenements";
import { resumeHoraires } from "../lib/horaires";
import { CATEGORIE_ACTUALITE, PUBLIC_LABEL } from "../lib/contenu";
import { actualites, agenda, machines, partenaires, projets } from "../data/collections";
import { ADHESION, ASSOCIATION } from "../data/association";
import { media, parNom, PHOTOS } from "../data/photos";
import { adresseDocument, DOCUMENTS } from "../data/documents";
import { PAGES_PUCK } from "../data/pages";
import { ADRESSE_LIGNES, FERMETURES, HELLOASSO, HORAIRES, lienTelephone, SITE } from "../data/site";
import type { Donnees, ImageRef } from "./donnees";

type Options = { widths: number[] } | { height: number; densities: number[] };

async function optimisee(src: ImageMetadata, options: Options): Promise<ImageRef> {
  const img = await getImage({ src, ...options } as Parameters<typeof getImage>[0]);
  return {
    src: img.src,
    srcset: img.srcSet.attribute || undefined,
    width: Number(img.attributes.width) || undefined,
    height: Number(img.attributes.height) || undefined,
  };
}

const photo = (src: ImageMetadata) => optimisee(src, { widths: [480, 800, 1200] });
/** An uploaded image ("medias/photo.jpg"), optimised; undefined when the field is empty. Also used by the sections. */
export const imageMedia = async (ref?: string): Promise<ImageRef | undefined> => {
  const src = media(ref);
  return src ? photo(src) : undefined;
};

/** The members' cards: makers who start a business, or companies of the club (contenu/partenaires.json). */
export const fiches = async (genre: "faiseur" | "club") =>
  Promise.all(
    (await partenaires())
      .filter(({ data: p }) => p[genre])
      .map(async ({ data: p }) => {
        const logo = media(p.logo);
        return { ...p, logo: logo && (await optimisee(logo, { height: 96, densities: [1, 2] })) };
      }),
  );

// Static pages of the site, by their URL ("/", "/mentions-legales/"); pages of the editor and entries are added below.
const PAGES = Object.keys(import.meta.glob("../pages/**/*.astro"))
  .map((f) =>
    f
      .replace(/^\.\.\/pages/, "")
      .replace(/(index)?\.astro$/, "")
      .replace(/([^/])$/, "$1/"),
  )
  .filter((u) => !u.includes("[") && u !== "/404/");

let cache: Promise<Donnees> | undefined;

/** Same object for every page of one build. */
export function donneesSite(): Promise<Donnees> {
  cache ??= calculer();
  return cache;
}

async function calculer(): Promise<Donnees> {
  const { tous, aVenir } = await agenda();
  const listeMachines = await machines();
  const listeActualites = await actualites();
  const listeProjets = await projets();

  const images: Record<string, ImageRef> = {};
  for (const [cle, src] of Object.entries(PHOTOS)) images[`photos/${cle}`] = await photo(src);
  for (const [nom, src] of parNom) if (nom) images[`medias/${nom}`] = await photo(src);

  const seances = aVenir.map(({ id, data: e }) => ({
    id,
    titre: e.titre,
    date: e.date,
    horaire: horaire(e),
    duree: dureeSeance(e),
    type: e.type,
    typeLabel: TYPE_LABEL[e.type],
    pole: e.pole,
    public: e.public,
    publicLabel: PUBLIC_LABEL[e.public],
    age: e.age,
    code: e.code,
    tarif: e.tarif,
    reserveMembres: e.reserveMembres,
    places: e.places,
    etat: etat(e),
    reservation: e.inscription.mode === "reservation" || undefined,
  }));

  return {
    aVenir: seances,
    machines: await Promise.all(
      listeMachines.map(async ({ id, data: m }) => ({
        id,
        nom: m.nom,
        pole: m.pole,
        espace: m.espace,
        modele: m.modele,
        resume: m.resume,
        cote: m.cote,
        caracteristiques: m.caracteristiques,
        tarif: m.tarif,
        tarifNote: m.tarifNote,
        initiation: m.initiation,
        initiations: seances
          .filter((s) => s.type === "initiation" && codeInitiation(s.code, m.initiation))
          .slice(0, 3)
          .map((s) => ({ id: s.id, date: s.date, etat: s.etat, reservation: s.reservation })),
        habilitation: m.habilitation,
        aConfirmer: m.aConfirmer,
        photo: await imageMedia(m.photo),
        alt: m.alt,
      })),
    ),
    actualites: await Promise.all(
      listeActualites.map(async ({ id, data: a }) => ({
        id,
        titre: a.titre,
        date: a.date,
        dateTexte: `${formatJourMois(a.date)} ${a.date.slice(0, 4)}`,
        categorie: a.categorie,
        categorieLabel: CATEGORIE_ACTUALITE[a.categorie],
        resume: a.resume,
        aLaUne: a.aLaUne,
        photo: await imageMedia(a.photo),
        alt: a.alt,
      })),
    ),
    adhesion: { ...ADHESION, lien: HELLOASSO.adhesion },
    horaires: {
      semaine: HORAIRES.semaine,
      lignes: resumeHoraires(HORAIRES.semaine),
      samedi: HORAIRES.samedi,
      note: HORAIRES.note,
      fermetures: FERMETURES,
    },
    contact: {
      adresse: ADRESSE_LIGNES,
      telephone: SITE.telephone,
      telephoneLien: lienTelephone(SITE.telephone),
      email: SITE.email,
      itineraire: SITE.itineraire,
      acces: SITE.acces,
    },
    abonnementAgenda: new URL("/agenda.ics", SITE.url).href.replace(/^https?:/, "webcal:"),
    chiffres: ASSOCIATION.chiffres,
    partenaires: await Promise.all(
      (await partenaires())
        .filter((p) => p.data.rang !== "membre")
        .map(async ({ data: p }) => {
          const logo = media(p.logo);
          return {
            nom: p.nom,
            role: p.role,
            url: p.url,
            rang: p.rang,
            logo: logo ? await optimisee(logo, { height: 64, densities: [1, 2] }) : undefined,
          };
        }),
    ),
    images,
    adresses: [
      ...new Set([
        ...PAGES,
        ...PAGES_PUCK.map((p) => p.adresse),
        ...tous.map((e) => `/agenda/${e.id}/`),
        ...listeMachines.map((m) => `/machines/${m.id}/`),
        ...listeActualites.map((a) => `/le-blog/${a.id}/`),
        ...listeProjets.map((p) => `/actions-et-projets/${p.id}/`),
      ]),
    ],
    documents: DOCUMENTS.map((f) => adresseDocument(f)),
    pages: PAGES_PUCK.map(({ id, titre, adresse }) => ({ id, titre, adresse })),
  };
}
