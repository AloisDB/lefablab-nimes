// The month grid of the « Calendrier » section: which months to draw, and where each day falls (Monday first). Pure.
import { jourPlus, jourSemaine } from "./dates";

export interface JourCalendrier {
  /** "2027-01-16". */
  jour: string;
  numero: number;
  /** 1 (Monday) to 7 (Sunday). */
  colonne: number;
}

/** The days of a month ("2027-01"). */
export function joursDuMois(mois: string): JourCalendrier[] {
  const jours: JourCalendrier[] = [];
  for (let jour = `${mois}-01`; jour.startsWith(mois); jour = jourPlus(jour, 1)) {
    const numero = Number(jour.slice(8));
    jours.push({ jour, numero, colonne: ((jourSemaine(jour) + 6) % 7) + 1 });
  }
  return jours;
}

/** Every month from one day's to another's, both included: ["2026-12", "2027-01"]. */
export function moisEntre(debut: string, fin: string): string[] {
  const mois = [debut.slice(0, 7)];
  while (mois.at(-1)! < fin.slice(0, 7)) mois.push(jourPlus(`${mois.at(-1)}-28`, 7).slice(0, 7));
  return mois;
}
