// Opening hours of the FabLab (contenu/reglages/site.json: horaires, fermetures): the status of the utility bar
// (« Ouvert · jusqu'à 18 h », « Fermé · réouverture mardi 10 h ») and the summary of the footer and the blocks.
// Pure and Astro-free: the site is static, so the status is computed again in the visitor's browser.
import {
  ecartJours,
  enMinutes,
  formatHeure,
  formatJourMois,
  jourParis,
  jourPlus,
  jourSemaine,
  minutesParis,
  nomJour,
} from "./dates";

export const JOURS = ["lundi", "mardi", "mercredi", "jeudi", "vendredi", "samedi", "dimanche"] as const;
export type NomJour = (typeof JOURS)[number];

export interface Creneau {
  de: string;
  a: string;
  note?: string;
}
export interface JourOuvert {
  jour: NomJour;
  /** Only that week of the month: 3 for « le 3e samedi du mois ». Absent: every week. */
  rang?: number;
  /** None: open that day, at hours only the agenda gives (none is invented here). */
  creneaux: Creneau[];
}
export interface Fermeture {
  du: string;
  au: string;
  motif?: string;
}

export interface Ouverture {
  /** null on an opening day whose hours only the agenda gives: the site cannot say open or closed. */
  ouvert: boolean | null;
  /** « jusqu'à 18 h », « réouverture mardi 10 h »; "" when no opening is known in the next weeks. */
  detail: string;
  /** Note of the current or next slot (« sans rendez-vous »). */
  note?: string;
  /** Reason of an exceptional closure in progress. */
  motif?: string;
}

/** How far ahead the next opening is searched (a long summer closure fits). */
const HORIZON_JOURS = 70;

const nomDe = (jour: string): NomJour => JOURS[(jourSemaine(jour) + 6) % 7];

const ferme = (jour: string, fermetures: readonly Fermeture[]) => fermetures.find((f) => f.du <= jour && jour <= f.au);

/** Rules of `jour`: those of its weekday, every week or for its rank in the month (days 15 to 21: the 3rd). */
const reglesDu = (jour: string, semaine: readonly JourOuvert[]) =>
  semaine.filter((j) => j.jour === nomDe(jour) && (!j.rang || j.rang === Math.ceil(Number(jour.slice(8, 10)) / 7)));

/** On the Saturday of the month, its line of the hours (phraseSamedi), unless a closure covers it: without hours of its
 *  own, the day is not said to be open. */
export const ouvertureDuMois = (jour: string, semaine: readonly JourOuvert[], fermetures: readonly Fermeture[]) =>
  ferme(jour, fermetures) ? undefined : phraseSamedi(reglesDu(jour, semaine));

const creneauxDu = (jour: string, semaine: readonly JourOuvert[]) =>
  reglesDu(jour, semaine)
    .flatMap((j) => j.creneaux)
    .sort((a, b) => a.de.localeCompare(b.de));

/** An opening day whose hours only the agenda gives. */
const sansHoraires = (jour: string, semaine: readonly JourOuvert[]) =>
  reglesDu(jour, semaine).some((j) => j.creneaux.length === 0);

const AGENDA = "horaires dans l'agenda";

/** « aujourd'hui », « demain », « mardi », « mardi 5 janvier ». */
function quand(jour: string, aujourdhui: string): string {
  const n = ecartJours(aujourdhui, jour);
  if (n === 0) return "aujourd'hui";
  if (n === 1) return "demain";
  return n < 7 ? nomJour(jour) : `${nomJour(jour)} ${formatJourMois(jour)}`;
}

/** Is the FabLab open at `maintenant` (Nîmes time), and until when, or when does it open again? */
export function etatOuverture(
  semaine: readonly JourOuvert[],
  fermetures: readonly Fermeture[],
  maintenant: Date,
): Ouverture {
  const aujourdhui = jourParis(maintenant);
  const minute = minutesParis(maintenant);
  const fermeture = ferme(aujourdhui, fermetures);
  if (!fermeture) {
    // Hours known only from the agenda: neither « Ouvert » at night nor « Fermé » during a session.
    if (sansHoraires(aujourdhui, semaine)) return { ouvert: null, detail: `aujourd'hui, ${AGENDA}` };
    const enCours = creneauxDu(aujourdhui, semaine).find((c) => enMinutes(c.de) <= minute && minute < enMinutes(c.a));
    if (enCours) return { ouvert: true, detail: `jusqu'à ${formatHeure(enCours.a)}`, note: enCours.note };
  }
  for (let i = 0; i <= HORIZON_JOURS; i++) {
    const jour = jourPlus(aujourdhui, i);
    if (ferme(jour, fermetures)) continue;
    if (i > 0 && sansHoraires(jour, semaine))
      return { ouvert: false, detail: `réouverture ${quand(jour, aujourdhui)}, ${AGENDA}`, motif: fermeture?.motif };
    const prochain = creneauxDu(jour, semaine).find((c) => i > 0 || enMinutes(c.de) > minute);
    if (prochain) {
      const virgule = ecartJours(aujourdhui, jour) >= 7 ? "," : "";
      return {
        ouvert: false,
        detail: `réouverture ${quand(jour, aujourdhui)}${virgule} ${formatHeure(prochain.de)}`,
        note: prochain.note,
        motif: fermeture?.motif,
      };
    }
  }
  return { ouvert: false, detail: "", motif: fermeture?.motif };
}

/** One line of the status: « Ouvert · jusqu'à 18 h · sans rendez-vous », « Fermé · réouverture mardi 10 h »,
 *  « Aujourd'hui, horaires dans l'agenda ». */
export function texteOuverture(o: Ouverture): string {
  if (o.ouvert === null) return majuscule(o.detail);
  // The note of the slot in progress matters: a visitor must not come in the morning without an appointment.
  return [o.ouvert ? "Ouvert" : "Fermé", o.detail, o.ouvert ? o.note : ""].filter(Boolean).join(" · ");
}

export interface LigneHoraires {
  /** « Du mardi au vendredi », « Mardi et mercredi », « Samedi ». */
  jours: string;
  creneaux: { de: string; a: string; texte: string; note?: string }[];
}

const majuscule = (s: string) => `${s[0].toUpperCase()}${s.slice(1)}`;

/** Weekly hours grouped by runs of consecutive days with the same slots, Monday first. A Saturday of one week in the
 *  month has its own line (phraseSamedi). */
export function resumeHoraires(semaine: readonly JourOuvert[]): LigneHoraires[] {
  const tries = semaine
    .filter((j) => !j.rang && j.creneaux.length)
    .sort((a, b) => JOURS.indexOf(a.jour) - JOURS.indexOf(b.jour));
  const cle = (j: JourOuvert) => JSON.stringify([...j.creneaux].sort((a, b) => a.de.localeCompare(b.de)));
  const groupes: JourOuvert[][] = [];
  for (const j of tries) {
    const dernier = groupes.at(-1);
    const precedent = dernier?.at(-1);
    if (
      dernier &&
      precedent &&
      cle(precedent) === cle(j) &&
      JOURS.indexOf(j.jour) === JOURS.indexOf(precedent.jour) + 1
    )
      dernier.push(j);
    else groupes.push([j]);
  }
  return groupes.map((g) => {
    const premier = g[0].jour;
    const dernier = g[g.length - 1].jour;
    const jours =
      g.length === 1
        ? majuscule(premier)
        : g.length === 2
          ? `${majuscule(premier)} et ${dernier}`
          : `Du ${premier} au ${dernier}`;
    return {
      jours,
      creneaux: [...g[0].creneaux]
        .sort((a, b) => a.de.localeCompare(b.de))
        .map((c) => ({ de: c.de, a: c.a, texte: `${formatHeure(c.de)} – ${formatHeure(c.a)}`, note: c.note })),
    };
  });
}

/**
 * The line « Samedi » of the hours, written from the rank that also sets the status, so the two never disagree:
 * « Le 3e samedi du mois, voir l'agenda », « Le 1er samedi du mois, 10 h – 17 h ». Undefined: no such Saturday.
 * Only a Saturday may have a rank (SCHEMA_SITE in src/data/site.ts): the footer and the « Horaires » block label
 * this line « Samedi ». To open another day once a month, label each line by its day first.
 */
export function phraseSamedi(semaine: readonly JourOuvert[]): string | undefined {
  const phrases = semaine
    .filter((j) => j.jour === "samedi" && j.rang)
    .sort((a, b) => a.rang! - b.rang!)
    .map((j) => {
      const heures = [...j.creneaux]
        .sort((a, b) => a.de.localeCompare(b.de))
        .map((c) => `${formatHeure(c.de)} – ${formatHeure(c.a)}${c.note ? ` (${c.note})` : ""}`);
      return `le ${j.rang === 1 ? "1er" : `${j.rang}e`} samedi du mois, ${heures.length ? heures.join(" et ") : "voir l'agenda"}`;
    });
  return phrases.length ? majuscule(phrases.join(" ; ")) : undefined;
}

/** Closures still to come or in progress on `jour`, soonest first. */
export const fermeturesAVenir = (fermetures: readonly Fermeture[], jour: string): Fermeture[] =>
  fermetures.filter((f) => f.au >= jour).sort((a, b) => a.du.localeCompare(b.du));
