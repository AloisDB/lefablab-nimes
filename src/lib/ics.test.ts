import { describe, expect, test } from "vitest";
import { buildCalendar, escapeText, foldLine, resume, type IcsEvent } from "./ics";

const base: IcsEvent = {
  uid: "initiation-laser-event-1",
  titre: "Initiation à la découpe laser",
  accroche: "Machine, logiciel; exercice",
  jour: "2026-12-17",
  debut: "19:00",
  statut: "a-confirmer",
  lieu: "Le FabLab, Nîmes",
  url: "https://lefablab.fr/agenda/initiation-laser-event-1/",
};
const stamp = new Date("2026-11-19T08:00:00Z");

describe("escapeText", () => {
  test("escapes commas, semicolons, backslashes and newlines", () => {
    expect(escapeText("a,b;c\\d\ne")).toBe("a\\,b\\;c\\\\d\\ne");
  });
});

describe("foldLine", () => {
  test("keeps short lines intact", () => {
    expect(foldLine("SUMMARY:court")).toBe("SUMMARY:court");
  });

  test("folds long lines at 75 octets with a leading space", () => {
    const folded = foldLine("DESCRIPTION:" + "é".repeat(80));
    const parts = folded.split("\r\n");
    expect(parts.length).toBeGreaterThan(1);
    for (const p of parts) expect(new TextEncoder().encode(p).length).toBeLessThanOrEqual(75);
    expect(parts.slice(1).every((p) => p.startsWith(" "))).toBe(true);
  });
});

describe("buildCalendar", () => {
  test("wraps events in a VCALENDAR with CRLF line endings", () => {
    const ics = buildCalendar([base], { name: "FabLab", stamp });
    expect(ics.startsWith("BEGIN:VCALENDAR\r\n")).toBe(true);
    expect(ics.trimEnd().endsWith("END:VCALENDAR")).toBe(true);
    expect(ics.includes("\n") && !/[^\r]\n/.test(ics)).toBe(true);
  });

  test("writes a timed event in UTC, with no end time when none is published", () => {
    const ics = buildCalendar([base], { name: "FabLab", stamp });
    expect(ics).toContain("DTSTART:20261217T180000Z");
    expect(ics).not.toContain("DTEND");
    expect(ics).toContain("UID:initiation-laser-event-1@lefablab.fr");
    expect(ics).toContain("STATUS:TENTATIVE");
    expect(ics).toContain("SUMMARY:Initiation à la découpe laser");
    expect(ics).toContain("LOCATION:Le FabLab\\, Nîmes");
  });

  test("converts summer times with the summer offset", () => {
    const ics = buildCalendar([{ ...base, jour: "2027-06-19", debut: "10:30", fin: "13:00" }], { name: "x", stamp });
    expect(ics).toContain("DTSTART:20270619T083000Z");
    expect(ics).toContain("DTEND:20270619T110000Z");
  });

  test("writes an all-day event when the start time is unknown", () => {
    const ics = buildCalendar([{ ...base, uid: "galon", jour: "2026-11-24", debut: undefined, statut: "confirme" }], {
      name: "FabLab",
      stamp,
    });
    expect(ics).toContain("DTSTART;VALUE=DATE:20261124");
    expect(ics).toContain("DTEND;VALUE=DATE:20261125");
    expect(ics).toContain("STATUS:CONFIRMED");
  });

  test("uses the explicit end when given", () => {
    const ics = buildCalendar([{ ...base, fin: "20:30" }], { name: "x", stamp });
    expect(ics).toContain("DTEND:20261217T193000Z");
  });

  test("writes no end before the start", () => {
    expect(buildCalendar([{ ...base, fin: "18:00" }], { name: "x", stamp })).not.toContain("DTEND");
  });
});

describe("resume", () => {
  test("keeps the text of links, drops their address and the Markdown marks", () => {
    const md =
      "## Au programme\n\nAvec **[Célia Lautard, artisane](https://tisserlescartes.fr/)** :\n\n- couture\n- _broderie_ " +
      "![photo](/medias/a.jpg)\n\n> Inscription sur <https://exemple.fr/inscription> (club_arduino)";
    expect(resume(md, 300)).toBe(
      "Au programme Avec Célia Lautard, artisane : couture broderie Inscription sur https://exemple.fr/inscription (club_arduino)",
    );
  });

  test("keeps escaped characters", () => {
    expect(resume("Tarif \\*réduit\\* 1\\. étape", 100)).toBe("Tarif *réduit* 1. étape");
  });

  test("cuts a long text after the last whole word that fits, with an ellipsis", () => {
    const texte = "Venez découvrir la découpe laser, puis fabriquez votre propre objet.";
    expect(resume(texte, 40)).toBe("Venez découvrir la découpe laser, puis…");
    expect(resume(texte, 40).length).toBeLessThanOrEqual(40);
    expect(resume(texte, 35)).toBe("Venez découvrir la découpe laser…");
    expect(resume("Venez découvrir", 16)).toBe("Venez découvrir");
  });

  test("cuts a single long word within the limit", () => {
    expect(resume("a".repeat(50), 10)).toBe(`${"a".repeat(9)}…`);
  });
});
