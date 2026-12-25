import { describe, expect, test } from "vitest";
import { aVenir, codeInitiation, dureeSeance, etat, horaire, parMois, passes, type Seance } from "./evenements";

const seance = (date: string, autres: Partial<Seance> = {}): { id: string; data: Seance } => ({
  id: `${date}-${autres.debut ?? "x"}`,
  data: { date, statut: "confirme", complet: false, inscription: { mode: "formulaire" }, ...autres },
});

describe("état écrit en toutes lettres", () => {
  test.each([
    [{}, "places", "Places disponibles"],
    [{ complet: true }, "complet", "Complet"],
    [{ inscription: { mode: "sur-place" as const } }, "libre", "Entrée libre"],
    [{ statut: "a-confirmer" as const, complet: true }, "a-confirmer", "À confirmer"],
    [{ statut: "annule" as const }, "annule", "Annulé"],
    [{ statut: "reporte" as const }, "reporte", "Reporté"],
  ])("%o → %s", (autres, cle, libelle) => {
    expect(etat(seance("2026-12-10", autres).data)).toEqual({ cle, libelle });
  });
});

describe("horaire et durée", () => {
  test("prints start and end, and computes the length", () => {
    const s = { debut: "18:30", fin: "20:30" };
    expect(horaire(s)).toBe("18 h 30 – 20 h 30");
    expect(dureeSeance(s)).toBe("2 h");
  });

  test("never invents a time or a length", () => {
    expect(horaire({})).toBe("");
    expect(horaire({ debut: "18:30" })).toBe("18 h 30");
    expect(dureeSeance({ debut: "18:30" })).toBe("");
  });
});

describe("à venir, passés, par mois", () => {
  const maintenant = new Date("2026-12-10T19:00:00+01:00");
  const liste = [
    seance("2026-12-19", { debut: "10:00" }),
    seance("2026-12-10", { debut: "18:30" }),
    seance("2026-12-08", { debut: "18:30" }),
    seance("2027-01-16", { debut: "10:30" }),
    seance("2026-12-19"),
    seance("2026-12-12", { statut: "annule" }),
    seance("2026-12-01", { statut: "a-confirmer" }),
  ];

  test("keeps today's session and drops cancelled ones, sorted by day then time", () => {
    expect(aVenir(liste, maintenant).map((e) => e.id)).toEqual([
      "2026-12-10-18:30",
      "2026-12-19-x",
      "2026-12-19-10:00",
      "2027-01-16-10:30",
    ]);
  });

  test("past sessions are the confirmed ones before today, most recent first", () => {
    expect(passes(liste, maintenant).map((e) => e.id)).toEqual(["2026-12-08-18:30"]);
  });

  test("a session of today becomes past at midnight in Nîmes, not in UTC", () => {
    const tard = new Date("2026-12-10T23:30:00Z");
    expect(aVenir([seance("2026-12-10")], tard)).toHaveLength(0);
    expect(aVenir([seance("2026-12-10")], new Date("2026-12-10T22:59:00Z"))).toHaveLength(1);
  });

  test("groups by month with a French heading", () => {
    const mois = parMois(aVenir(liste, maintenant));
    expect(mois.map((m) => [m.libelle, m.seances.length])).toEqual([
      ["Décembre 2026", 3],
      ["Janvier 2027", 1],
    ]);
  });
});

describe("séances d'initiation d'une machine", () => {
  test("le code de l'atelier commence par le préfixe de la machine", () => {
    expect(codeInitiation("#LAS2025", "LAS")).toBe(true);
    expect(codeInitiation("MEN25", "men")).toBe(true);
    expect(codeInitiation("#MET26", "MEN")).toBe(false);
    expect(codeInitiation(undefined, "LAS")).toBe(false);
    expect(codeInitiation("#LAS2025", undefined)).toBe(false);
  });
});
