// Workshops, courses, clubs and events (contenu/evenements/*.md): what is to come, what is past, the month headings
// of the agenda, the computed length and the written state of a session. Pure: the collection is read in
// src/data/collections.ts, and the browser reuses joursAvant() to hide a session past since the last build.
import { duree, enMinutes, formatHeure, joursAvant, libelleMois } from "./dates";

export type Statut = "confirme" | "a-confirmer" | "reporte" | "annule";
export type TypeEvenement = "initiation" | "stage" | "atelier" | "club" | "evenement";
export type ModeInscription = "reservation" | "formulaire" | "lien" | "sur-place" | "contact";

/** The fields of an event this module reads (front matter of contenu/evenements/<id>.md). */
export interface Seance {
  date: string;
  debut?: string;
  fin?: string;
  statut: Statut;
  complet: boolean;
  places?: number;
  inscription: { mode: ModeInscription };
}

export const TYPE_LABEL: Record<TypeEvenement, string> = {
  initiation: "Initiation",
  stage: "Stage",
  atelier: "Atelier",
  club: "Club",
  evenement: "Événement",
};

export type CleEtat = "places" | "complet" | "libre" | "a-confirmer" | "reporte" | "annule";

/** State written in full on every card (never carried by colour alone). */
export function etat(s: Seance): { cle: CleEtat; libelle: string } {
  if (s.statut === "annule") return { cle: "annule", libelle: "Annulé" };
  if (s.statut === "reporte") return { cle: "reporte", libelle: "Reporté" };
  if (s.statut === "a-confirmer") return { cle: "a-confirmer", libelle: "À confirmer" };
  if (s.complet) return { cle: "complet", libelle: "Complet" };
  if (s.inscription.mode === "sur-place") return { cle: "libre", libelle: "Entrée libre" };
  return { cle: "places", libelle: "Places disponibles" };
}

/** A session teaches a machine when its code starts with the machine's initiation prefix (#LAS2025 → LAS). */
export const codeInitiation = (code: string | undefined, prefixe: string | undefined): boolean =>
  !!code && !!prefixe && code.replace(/^#/, "").toUpperCase().startsWith(prefixe.toUpperCase());

/** « 18 h 30 – 20 h 30 », « 18 h 30 » (no end published), "" (no time published: none is invented). */
export function horaire(s: Pick<Seance, "debut" | "fin">): string {
  if (!s.debut) return "";
  return s.fin && enMinutes(s.fin) > enMinutes(s.debut)
    ? `${formatHeure(s.debut)} – ${formatHeure(s.fin)}`
    : formatHeure(s.debut);
}

export const dureeSeance = (s: Pick<Seance, "debut" | "fin">): string => duree(s.debut, s.fin);

/** Day then start time; a session without a time comes first in its day. */
export const ordreSeances = (a: Pick<Seance, "date" | "debut">, b: Pick<Seance, "date" | "debut">): number =>
  a.date.localeCompare(b.date) || (a.debut ?? "").localeCompare(b.debut ?? "");

/** Sessions still to come in Nîmes (today included), neither postponed nor cancelled, soonest first. */
export function aVenir<T extends { data: Seance }>(liste: readonly T[], maintenant: Date): T[] {
  return liste
    .filter(
      (e) =>
        joursAvant(e.data.date, maintenant) >= 0 && (e.data.statut === "confirme" || e.data.statut === "a-confirmer"),
    )
    .sort((a, b) => ordreSeances(a.data, b.data));
}

/** Sessions held before today, most recent first. */
export function passes<T extends { data: Seance }>(liste: readonly T[], maintenant: Date): T[] {
  return liste
    .filter((e) => joursAvant(e.data.date, maintenant) < 0 && e.data.statut === "confirme")
    .sort((a, b) => ordreSeances(b.data, a.data));
}

/** Sessions grouped by month, in the order given: [{ cle: "2026-12", libelle: "Décembre 2026", seances }]. */
export function parMois<T extends { data: Pick<Seance, "date"> }>(
  liste: readonly T[],
): { cle: string; libelle: string; seances: T[] }[] {
  const mois: { cle: string; libelle: string; seances: T[] }[] = [];
  for (const e of liste) {
    const cle = e.data.date.slice(0, 7);
    const dernier = mois.at(-1);
    if (dernier?.cle === cle) dernier.seances.push(e);
    else mois.push({ cle, libelle: libelleMois(e.data.date), seances: [e] });
  }
  return mois;
}
