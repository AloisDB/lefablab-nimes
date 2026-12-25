// iCalendar (RFC 5545) export for "add to my calendar" buttons and the agenda subscription feed.

import { instantParis } from "./dates";

export interface IcsEvent {
  uid: string;
  titre: string;
  accroche: string;
  /** Day in Nîmes, "2026-12-10". */
  jour: string;
  /** Wall-clock times in Nîmes ("18:30"); no start = all-day entry (a time is never invented). */
  debut?: string;
  fin?: string;
  statut: "confirme" | "a-confirmer" | "reporte" | "annule";
  lieu?: string;
  url: string;
}

const CRLF = "\r\n";
const MAX_OCTETS = 75;

/**
 * Plain-text summary of a Markdown body, for calendars and search engines (versIcs, the session page): links keep
 * their text, Markdown marks go, and a longer text is cut after the last whole word that fits, with "…".
 */
export function resume(markdown: string, max: number): string {
  const texte = markdown
    .replace(/!\[[^\]]*\]\([^)]*\)/g, "")
    .replace(/\[([^\]]*)\]\([^)]*\)/g, "$1")
    .replace(/<((?:https?:\/\/|mailto:)[^>\s]+)>/g, "$1")
    .replace(/^[ \t]*(?:#{1,6}|>|[-+*])[ \t]+/gm, "")
    // Emphasis marks, unless escaped; an underscore inside a word (club_arduino) stays.
    .replace(/(?<!\\)(?:\*+|\b_+|_+\b|`)/g, "")
    .replace(/\\([\\`*_{}[\]()#+\-.!>|~])/g, "$1")
    .replace(/\s+/g, " ")
    .trim();
  if (texte.length <= max) return texte;
  const espace = texte.lastIndexOf(" ", max - 1);
  const coupe = espace > 0 ? texte.slice(0, espace) : texte.slice(0, max - 1);
  return `${coupe.replace(/[\s,;:.!?'’«(–-]+$/u, "")}…`;
}

export function escapeText(value: string): string {
  return value.replace(/\\/g, "\\\\").replace(/;/g, "\\;").replace(/,/g, "\\,").replace(/\r?\n/g, "\\n");
}

/** Fold a content line at 75 octets without splitting a UTF-8 character. */
export function foldLine(line: string): string {
  const enc = new TextEncoder();
  if (enc.encode(line).length <= MAX_OCTETS) return line;
  const out: string[] = [];
  let current = "";
  let size = 0;
  for (const ch of line) {
    const n = enc.encode(ch).length;
    const limit = out.length === 0 ? MAX_OCTETS : MAX_OCTETS - 1; // continuation lines start with a space
    if (size + n > limit) {
      out.push(current);
      current = "";
      size = 0;
    }
    current += ch;
    size += n;
  }
  out.push(current);
  return out.map((part, i) => (i === 0 ? part : " " + part)).join(CRLF);
}

function utcStamp(d: Date): string {
  return d
    .toISOString()
    .replace(/[-:]/g, "")
    .replace(/\.\d{3}/, "");
}

function nextDay(yyyymmdd: string): string {
  const y = Number(yyyymmdd.slice(0, 4));
  const m = Number(yyyymmdd.slice(4, 6)) - 1;
  const d = Number(yyyymmdd.slice(6, 8));
  const next = new Date(Date.UTC(y, m, d + 1));
  return next.toISOString().slice(0, 10).replace(/-/g, "");
}

const STATUS: Record<IcsEvent["statut"], string> = {
  confirme: "CONFIRMED",
  "a-confirmer": "TENTATIVE",
  reporte: "CANCELLED",
  annule: "CANCELLED",
};

function vevent(e: IcsEvent, stamp: Date): string[] {
  const lines = ["BEGIN:VEVENT", `UID:${e.uid}@lefablab.fr`, `DTSTAMP:${utcStamp(stamp)}`];
  if (e.debut) {
    lines.push(`DTSTART:${utcStamp(instantParis(e.jour, e.debut))}`);
    // No end published, none invented: without DTEND the entry is a point in time (RFC 5545 §3.6.1).
    if (e.fin && e.fin > e.debut) lines.push(`DTEND:${utcStamp(instantParis(e.jour, e.fin))}`);
  } else {
    const day = e.jour.replace(/-/g, "");
    lines.push(`DTSTART;VALUE=DATE:${day}`, `DTEND;VALUE=DATE:${nextDay(day)}`);
  }
  lines.push(
    `SUMMARY:${escapeText(e.titre)}`,
    `DESCRIPTION:${escapeText(`${e.accroche}\n\n${e.url}`)}`,
    `URL:${e.url}`,
    `STATUS:${STATUS[e.statut]}`,
  );
  if (e.lieu) lines.push(`LOCATION:${escapeText(e.lieu)}`);
  lines.push("END:VEVENT");
  return lines;
}

export function buildCalendar(events: IcsEvent[], opts: { name: string; stamp?: Date }): string {
  const stamp = opts.stamp ?? new Date();
  const lines = [
    "BEGIN:VCALENDAR",
    "VERSION:2.0",
    "PRODID:-//Le FabLab de Nimes//Agenda//FR",
    "CALSCALE:GREGORIAN",
    "METHOD:PUBLISH",
    `X-WR-CALNAME:${escapeText(opts.name)}`,
    "X-WR-TIMEZONE:Europe/Paris",
    "REFRESH-INTERVAL;VALUE=DURATION:P1D",
    ...events.flatMap((e) => vevent(e, stamp)),
    "END:VCALENDAR",
  ];
  return lines.map(foldLine).join(CRLF) + CRLF;
}
