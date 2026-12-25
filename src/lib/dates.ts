// Date helpers. Events are written as a calendar day ("2026-12-10") and a wall-clock time in Nîmes ("18:30"); all
// display and every "today" happens in Europe/Paris, so a build or a browser elsewhere prints the same thing.
// No Astro import: also used by the browser (opening status, past events hidden between two builds).

export const TZ = "Europe/Paris";

/** A real calendar day written "AAAA-MM-JJ" (2026-02-30 is refused). */
export function jourValide(v: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return false;
  const d = new Date(`${v}T00:00:00Z`);
  return !Number.isNaN(d.getTime()) && d.toISOString().startsWith(v);
}

/** A calendar day as a UTC midnight Date: safe to format and count with timeZone "UTC". */
const civil = (jour: string): Date => new Date(`${jour}T00:00:00Z`);

const civilFmt = new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", day: "2-digit", timeZone: TZ });
const horlogeFmt = new Intl.DateTimeFormat("en-GB", {
  hour: "2-digit",
  minute: "2-digit",
  hourCycle: "h23",
  timeZone: TZ,
});

/** Day in Nîmes of an instant: "2026-12-10". */
export function jourParis(instant: Date): string {
  return civilFmt.format(instant);
}

/** Minutes since midnight in Nîmes of an instant. */
export function minutesParis(instant: Date): number {
  const [h, m] = horlogeFmt.format(instant).split(":").map(Number);
  return h * 60 + m;
}

/** "18:30" → 1110. */
export const enMinutes = (hhmm: string): number => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));

/** Whole days between two calendar days (b − a). */
export const ecartJours = (a: string, b: string): number => (civil(b).getTime() - civil(a).getTime()) / 86400000;

/** The day `n` days after `jour`. */
export const jourPlus = (jour: string, n: number): string =>
  new Date(civil(jour).getTime() + n * 86400000).toISOString().slice(0, 10);

/** Whole calendar days from `maintenant` to `jour` in Nîmes: 0 = today, 1 = tomorrow, negative = past. */
export const joursAvant = (jour: string, maintenant: Date): number => ecartJours(jourParis(maintenant), jour);

/** 0 = dimanche … 6 = samedi. */
export const jourSemaine = (jour: string): number => civil(jour).getUTCDay();

/** Wall-clock time in Nîmes of an instant, written as if it were UTC (ms). */
function murParis(instant: Date): number {
  const [y, m, d] = civilFmt.format(instant).split("-").map(Number);
  return Date.UTC(y, m - 1, d) + minutesParis(instant) * 60000;
}

/** The instant of a wall-clock time in Nîmes (DST included): what an .ics file and a sort need. */
export function instantParis(jour: string, hhmm = "00:00"): Date {
  const voulu = Date.UTC(
    +jour.slice(0, 4),
    +jour.slice(5, 7) - 1,
    +jour.slice(8, 10),
    +hhmm.slice(0, 2),
    +hhmm.slice(3, 5),
  );
  // Paris is UTC+1 or UTC+2: correct a first guess by the offset seen at that instant (twice, for DST days).
  let t = voulu - 3600000;
  for (let i = 0; i < 2; i++) t += voulu - murParis(new Date(t));
  return new Date(t);
}

const fmt = (o: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat("fr-FR", { ...o, timeZone: "UTC" });
const longFmt = fmt({ weekday: "long", day: "numeric", month: "long", year: "numeric" });
const joursemFmt = fmt({ weekday: "long" });
const joursemCourtFmt = fmt({ weekday: "short" });
const moisFmt = fmt({ month: "long" });
const moisCourtFmt = fmt({ month: "short" });
const jourMoisFmt = fmt({ day: "numeric", month: "long" });

const premier = (s: string) => s.replace(/(^|\s)1(?= )/, "$11er");

/** "jeudi 10 décembre 2026", "mardi 1er décembre 2026". */
export const formatJour = (jour: string): string => premier(longFmt.format(civil(jour)));

/** "10 décembre", "1er janvier". */
export const formatJourMois = (jour: string): string => premier(jourMoisFmt.format(civil(jour)));

/** "mardi". */
export const nomJour = (jour: string): string => joursemFmt.format(civil(jour));

/** "Décembre 2026": heading of a month in the agenda. */
export function libelleMois(jour: string): string {
  const m = moisFmt.format(civil(jour));
  return `${m[0].toUpperCase()}${m.slice(1)} ${jour.slice(0, 4)}`;
}

/** Parts of a date tile: { jour: "10", mois: "déc.", moisLong: "décembre", joursem: "jeu.", annee: "2026" }. */
export function partiesJour(jour: string) {
  const d = civil(jour);
  return {
    jour: String(d.getUTCDate()),
    mois: moisCourtFmt.format(d),
    moisLong: moisFmt.format(d),
    joursem: joursemCourtFmt.format(d),
    annee: jour.slice(0, 4),
  };
}

/** "18:30" → "18 h 30", "10:00" → "10 h". */
export function formatHeure(hhmm: string): string {
  const h = Number(hhmm.slice(0, 2));
  const m = hhmm.slice(3, 5);
  return m === "00" ? `${h} h` : `${h} h ${m}`;
}

/** Length between two wall-clock times: "2 h", "2 h 30", "45 min"; "" when it cannot be computed. */
export function duree(debut?: string, fin?: string): string {
  if (!debut || !fin) return "";
  const n = enMinutes(fin) - enMinutes(debut);
  if (n <= 0) return "";
  const h = Math.floor(n / 60);
  const m = n % 60;
  if (h === 0) return `${m} min`;
  return m ? `${h} h ${String(m).padStart(2, "0")}` : `${h} h`;
}
