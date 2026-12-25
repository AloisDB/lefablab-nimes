// The collections of contenu/, read once per build and checked beyond their schema (Markdown that would be code,
// a machine that points to no workshop code…). Every list comes out in the order the site shows it.
import { getCollection, type CollectionEntry } from "astro:content";
import { codeDansMarkdown } from "../lib/markdown.mjs";
import { aVenir, ordreSeances, passes, TYPE_LABEL } from "../lib/evenements";
import { resume, type IcsEvent } from "../lib/ics";
import { ADRESSE_LIGNES } from "./site";
import fichierPartenaires from "../../contenu/partenaires.json";

export type Evenement = CollectionEntry<"evenements">;
export type Actualite = CollectionEntry<"actualites">;
export type Projet = CollectionEntry<"projets">;
export type Machine = CollectionEntry<"machines">;
export type Partenaire = CollectionEntry<"partenaires">;
export type Document = CollectionEntry<"documents">;

/** Markdown bodies written in the editor are content, never code (src/lib/markdown.mjs). */
function sansCode<T extends { id: string; body?: string }>(liste: T[], dossier: string): T[] {
  for (const e of liste) {
    const probleme = codeDansMarkdown(e.body ?? "");
    if (probleme) throw new Error(`Contenu invalide dans contenu/${dossier}/${e.id}.md\n  texte : ${probleme}`);
  }
  return liste;
}

export async function evenements(): Promise<Evenement[]> {
  return sansCode(await getCollection("evenements"), "evenements").sort((a, b) => ordreSeances(a.data, b.data));
}

/** Upcoming and past sessions, seen from `maintenant` (the build). */
export async function agenda(maintenant = new Date()) {
  const tous = await evenements();
  return { tous, aVenir: aVenir(tous, maintenant), passes: passes(tous, maintenant) };
}

/** A session as a calendar entry; its place is the workshop unless the card says otherwise. */
export function versIcs(e: Evenement, site: string): IcsEvent {
  const d = e.data;
  return {
    uid: e.id,
    titre: d.titre,
    accroche: [TYPE_LABEL[d.type], d.tarif, resume(e.body ?? "", 280)].filter(Boolean).join(" · "),
    jour: d.date,
    debut: d.debut,
    fin: d.fin,
    statut: d.statut,
    lieu: d.lieu ?? ADRESSE_LIGNES.join(", "),
    url: new URL(`/agenda/${e.id}/`, site).href,
  };
}

/** News, most recent first. */
export async function actualites(): Promise<Actualite[]> {
  return sansCode(await getCollection("actualites"), "actualites").sort(
    (a, b) => b.data.date.localeCompare(a.data.date) || a.id.localeCompare(b.id),
  );
}

export async function projets(): Promise<Projet[]> {
  return sansCode(await getCollection("projets"), "projets").sort(
    (a, b) => a.data.ordre - b.data.ordre || a.data.titre.localeCompare(b.data.titre),
  );
}

export async function machines(): Promise<Machine[]> {
  return (await getCollection("machines")).sort(
    (a, b) => a.data.ordre - b.data.ordre || a.data.nom.localeCompare(b.data.nom),
  );
}

const ORDRE_RANG = ["financeur", "partenaire", "reseau", "membre"];
const POSITION = new Map(fichierPartenaires.partenaires.map((p: { id: string }, i: number) => [p.id, i]));

/** Funders first, then in the order of contenu/partenaires.json. */
export async function partenaires(): Promise<Partenaire[]> {
  return (await getCollection("partenaires")).sort(
    (a, b) =>
      ORDRE_RANG.indexOf(a.data.rang) - ORDRE_RANG.indexOf(b.data.rang) ||
      (POSITION.get(a.id) ?? 0) - (POSITION.get(b.id) ?? 0),
  );
}

/** Public documents, most recent first (undated last, in file order). */
export async function documents(): Promise<Document[]> {
  return [...(await getCollection("documents"))].sort((a, b) => (b.data.date ?? "").localeCompare(a.data.date ?? ""));
}
