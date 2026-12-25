import { describe, expect, test } from "vitest";
import {
  duree,
  formatHeure,
  formatJour,
  instantParis,
  jourParis,
  joursAvant,
  jourValide,
  libelleMois,
  partiesJour,
} from "./dates";

describe("jours et heures écrits en français", () => {
  test("writes a long date, the first of the month as 1er", () => {
    expect(formatJour("2026-12-10")).toBe("jeudi 10 décembre 2026");
    expect(formatJour("2026-12-01")).toBe("mardi 1er décembre 2026");
  });

  test("gives the parts of a date tile", () => {
    expect(partiesJour("2027-01-16")).toEqual({
      jour: "16",
      mois: "janv.",
      moisLong: "janvier",
      joursem: "sam.",
      annee: "2027",
    });
  });

  test("names a month heading", () => {
    expect(libelleMois("2026-12-19")).toBe("Décembre 2026");
  });

  test("prints round hours without minutes", () => {
    expect(formatHeure("10:00")).toBe("10 h");
    expect(formatHeure("18:30")).toBe("18 h 30");
    expect(formatHeure("08:30")).toBe("8 h 30");
  });
});

describe("durée calculée", () => {
  test.each([
    ["18:30", "20:30", "2 h"],
    ["10:30", "13:00", "2 h 30"],
    ["08:30", "15:30", "7 h"],
    ["14:00", "14:45", "45 min"],
    ["18:00", "19:05", "1 h 05"],
  ])("from %s to %s is %s", (debut, fin, attendu) => {
    expect(duree(debut, fin)).toBe(attendu);
  });

  test("is empty when a time is missing or the end comes first", () => {
    expect(duree("18:30", undefined)).toBe("");
    expect(duree(undefined, "20:30")).toBe("");
    expect(duree("20:30", "18:30")).toBe("");
  });
});

describe("Europe/Paris", () => {
  test("a winter wall-clock time is UTC+1, a summer one UTC+2", () => {
    expect(instantParis("2026-12-10", "18:30").toISOString()).toBe("2026-12-10T17:30:00.000Z");
    expect(instantParis("2027-06-19", "10:30").toISOString()).toBe("2027-06-19T08:30:00.000Z");
  });

  test("the day the clocks change keeps the written time", () => {
    expect(instantParis("2027-03-28", "10:00").toISOString()).toBe("2027-03-28T08:00:00.000Z");
    expect(instantParis("2026-10-25", "10:00").toISOString()).toBe("2026-10-25T09:00:00.000Z");
  });

  test("the day in Nîmes is not the UTC day around midnight", () => {
    expect(jourParis(new Date("2026-12-08T23:30:00Z"))).toBe("2026-12-09");
    expect(joursAvant("2026-12-09", new Date("2026-12-08T22:59:00Z"))).toBe(1);
    expect(joursAvant("2026-12-09", new Date("2026-12-08T23:00:00Z"))).toBe(0);
  });
});

describe("jourValide", () => {
  test("accepts real days only", () => {
    expect(jourValide("2026-12-31")).toBe(true);
    expect(jourValide("2026-02-30")).toBe(false);
    expect(jourValide("31/12/2026")).toBe(false);
  });
});
