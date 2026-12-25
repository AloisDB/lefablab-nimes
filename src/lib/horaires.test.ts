import { describe, expect, test } from "vitest";
import {
  etatOuverture,
  fermeturesAVenir,
  ouvertureDuMois,
  phraseSamedi,
  resumeHoraires,
  texteOuverture,
  type JourOuvert,
} from "./horaires";

// The week published on lefablab.fr (communiqué du 30/11/2026): Tuesday to Friday, mornings by appointment.
const creneaux = [
  { de: "10:00", a: "13:00", note: "sur rendez-vous" },
  { de: "14:00", a: "18:00", note: "sans rendez-vous" },
];
const semaine: JourOuvert[] = (["mardi", "mercredi", "jeudi", "vendredi"] as const).map((jour) => ({ jour, creneaux }));
const statut = (iso: string, fermetures = [] as { du: string; au: string; motif?: string }[]) =>
  texteOuverture(etatOuverture(semaine, fermetures, new Date(iso)));

describe("statut d'ouverture (heure de Nîmes)", () => {
  test("open on a Tuesday afternoon, until 18 h, without appointment", () => {
    const o = etatOuverture(semaine, [], new Date("2026-12-08T15:00:00+01:00"));
    expect(o).toEqual({ ouvert: true, detail: "jusqu'à 18 h", note: "sans rendez-vous" });
  });

  test("open by appointment in the morning", () => {
    expect(etatOuverture(semaine, [], new Date("2026-12-08T10:00:00+01:00")).note).toBe("sur rendez-vous");
    expect(statut("2026-12-08T10:00:00+01:00")).toBe("Ouvert · jusqu'à 13 h · sur rendez-vous");
  });

  test("closed at lunch time, opening again the same day", () => {
    expect(statut("2026-12-08T13:30:00+01:00")).toBe("Fermé · réouverture aujourd'hui 14 h");
  });

  test("closing time itself is closed: Friday 18 h points to Tuesday", () => {
    expect(statut("2026-12-11T18:00:00+01:00")).toBe("Fermé · réouverture mardi 10 h");
  });

  test("Monday points to tomorrow", () => {
    expect(statut("2026-12-07T09:00:00+01:00")).toBe("Fermé · réouverture demain 10 h");
  });

  test("uses the day in Nîmes, not the device's: 23:30 UTC on Tuesday is already Wednesday", () => {
    expect(statut("2026-12-08T23:30:00Z")).toBe("Fermé · réouverture aujourd'hui 10 h");
  });

  test("summer time: 16:30 UTC in July is 18:30 in Nîmes, closed", () => {
    const july = [{ jour: "mardi" as const, creneaux: [{ de: "08:30", a: "13:30" }] }];
    expect(texteOuverture(etatOuverture(july, [], new Date("2027-07-06T11:00:00Z")))).toBe("Ouvert · jusqu'à 13 h 30");
    expect(texteOuverture(etatOuverture(july, [], new Date("2027-07-06T11:30:00Z")))).toBe(
      "Fermé · réouverture mardi 13 juillet, 8 h 30",
    );
  });

  test("an exceptional closure wins over the week and gives its reason", () => {
    const noel = [{ du: "2026-12-19", au: "2027-01-04", motif: "fêtes de fin d'année" }];
    const o = etatOuverture(semaine, noel, new Date("2026-12-22T15:00:00+01:00"));
    expect(o.ouvert).toBe(false);
    expect(o.motif).toBe("fêtes de fin d'année");
    expect(texteOuverture(o)).toBe("Fermé · réouverture mardi 5 janvier, 10 h");
  });

  test("a closure starting tomorrow does not close today", () => {
    expect(statut("2026-12-18T15:00:00+01:00", [{ du: "2026-12-19", au: "2027-01-04" }])).toBe(
      "Ouvert · jusqu'à 18 h · sans rendez-vous",
    );
  });

  test("says only « Fermé » when nothing opens in the coming weeks", () => {
    expect(texteOuverture(etatOuverture([], [], new Date("2026-12-08T15:00:00+01:00")))).toBe("Fermé");
  });
});

describe("le 3e samedi du mois (reglages/site.json : rang 3, horaires dans l'agenda)", () => {
  const avecSamedi: JourOuvert[] = [...semaine, { jour: "samedi", rang: 3, creneaux: [] }];
  const etat = (iso: string, s = avecSamedi, f = [] as { du: string; au: string }[]) =>
    texteOuverture(etatOuverture(s, f, new Date(iso)));

  test("on the 3rd Saturday, neither open nor closed: its hours are not invented, the agenda gives them", () => {
    expect(etat("2026-12-19T15:00:00+01:00")).toBe("Aujourd'hui, horaires dans l'agenda");
    expect(etat("2027-01-16T23:30:00+01:00")).toBe("Aujourd'hui, horaires dans l'agenda");
    expect(etatOuverture(avecSamedi, [], new Date("2026-12-19T06:30:00+01:00")).ouvert).toBeNull();
  });

  test("the evening before points to it", () => {
    expect(etat("2026-12-18T19:00:00+01:00")).toBe("Fermé · réouverture demain, horaires dans l'agenda");
  });

  test("the other Saturdays stay closed", () => {
    expect(etat("2026-12-12T15:00:00+01:00")).toBe("Fermé · réouverture mardi 10 h");
    expect(etat("2026-12-26T15:00:00+01:00")).toBe("Fermé · réouverture mardi 10 h");
  });

  test("a closure covers it like any other day", () => {
    expect(etat("2026-12-18T19:00:00+01:00", avecSamedi, [{ du: "2026-12-19", au: "2027-01-04" }])).toBe(
      "Fermé · réouverture mardi 5 janvier, 10 h",
    );
  });

  test("with hours given, the rank keeps them to that Saturday", () => {
    const heures: JourOuvert[] = [...semaine, { jour: "samedi", rang: 3, creneaux: [{ de: "10:00", a: "17:00" }] }];
    expect(etat("2026-12-19T11:00:00+01:00", heures)).toBe("Ouvert · jusqu'à 17 h");
    expect(etat("2026-12-12T11:00:00+01:00", heures)).toBe("Fermé · réouverture mardi 10 h");
  });

  test("the weekly summary leaves it to its own line, written from the same rank as the status", () => {
    expect(resumeHoraires(avecSamedi).map((l) => l.jours)).toEqual(["Du mardi au vendredi"]);
    expect(phraseSamedi(avecSamedi)).toBe("Le 3e samedi du mois, voir l'agenda");
    expect(phraseSamedi([...semaine, { jour: "samedi", rang: 1, creneaux: [] }])).toBe(
      "Le 1er samedi du mois, voir l'agenda",
    );
  });

  test("its line gives its hours when it has some, and is absent without such a Saturday", () => {
    const heures: JourOuvert[] = [
      ...semaine,
      {
        jour: "samedi",
        rang: 3,
        creneaux: [
          { de: "14:00", a: "17:00" },
          { de: "10:00", a: "12:00", note: "sur rendez-vous" },
        ],
      },
      { jour: "samedi", rang: 1, creneaux: [] },
    ];
    expect(phraseSamedi(heures)).toBe(
      "Le 1er samedi du mois, voir l'agenda ; le 3e samedi du mois, 10 h – 12 h (sur rendez-vous) et 14 h – 17 h",
    );
    expect(phraseSamedi(semaine)).toBeUndefined();
    expect(phraseSamedi([...semaine, { jour: "samedi", creneaux }])).toBeUndefined();
  });
});

describe("résumé de la semaine", () => {
  test("groups the days that share the same slots", () => {
    expect(resumeHoraires(semaine)).toEqual([
      {
        jours: "Du mardi au vendredi",
        creneaux: [
          { de: "10:00", a: "13:00", texte: "10 h – 13 h", note: "sur rendez-vous" },
          { de: "14:00", a: "18:00", texte: "14 h – 18 h", note: "sans rendez-vous" },
        ],
      },
    ]);
  });

  test("keeps different days apart and writes pairs with « et »", () => {
    const lignes = resumeHoraires([
      { jour: "jeudi", creneaux: [{ de: "14:00", a: "18:00" }] },
      { jour: "mardi", creneaux: [{ de: "14:00", a: "20:00" }] },
      { jour: "mercredi", creneaux: [{ de: "14:00", a: "18:00" }] },
    ]);
    expect(lignes.map((l) => l.jours)).toEqual(["Mardi", "Mercredi et jeudi"]);
  });
});

test("lists closures in progress or to come", () => {
  const f = [
    { du: "2026-08-01", au: "2026-08-31" },
    { du: "2026-12-19", au: "2027-01-04" },
  ];
  expect(fermeturesAVenir(f, "2026-12-20")).toEqual([f[1]]);
});

test("the monthly Saturday is announced in the calendar, except during a closure", () => {
  const avecSamedi: JourOuvert[] = [...semaine, { jour: "samedi", rang: 3, creneaux: [] }];
  expect(ouvertureDuMois("2027-01-16", avecSamedi, [])).toBe("Le 3e samedi du mois, voir l'agenda");
  expect(ouvertureDuMois("2027-01-09", avecSamedi, [])).toBeUndefined();
  expect(ouvertureDuMois("2027-01-15", avecSamedi, [])).toBeUndefined();
  expect(ouvertureDuMois("2027-01-16", avecSamedi, [{ du: "2027-01-11", au: "2027-01-16" }])).toBeUndefined();
});
