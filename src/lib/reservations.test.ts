import { describe, expect, test } from "vitest";
import type { Seance } from "./evenements";
import { boutonInscription, donneesReservations, lienSeance, sansAncienLien } from "./reservations";

const maintenant = new Date("2026-12-24T12:00:00+01:00");
const evenement = (id: string, date: string, autres: Partial<Seance> = {}) => ({
  id,
  data: {
    titre: "Initiation à la découpe laser",
    date,
    reserveMembres: true,
    statut: "confirme" as const,
    complet: false,
    inscription: { mode: "reservation" as const },
    ...autres,
  },
});
const ids = (liste: ReturnType<typeof evenement>[]) =>
  donneesReservations(liste, [], maintenant).seances.map((s) => s.id);

describe("reservations.json, read by the booking pages", () => {
  test("gives a session in the shape seances::ligne() reads", () => {
    const e = evenement("las-15", "2027-01-28", { debut: "18:30", fin: "20:30", places: 12 });
    const { seances } = donneesReservations([{ ...e, data: { ...e.data, code: "#LAS2025" } }], [], maintenant);
    expect(JSON.parse(JSON.stringify(seances))).toEqual([
      {
        id: "las-15",
        titre: "Initiation à la découpe laser",
        date: "2027-01-28",
        debut: "18:30",
        fin: "20:30",
        code: "#LAS2025",
        places: 12,
        complet: false,
        membres: true,
        statut: "confirme",
      },
    ]);
  });

  test("says null for a time, a code or a number of places that is not published", () => {
    expect(donneesReservations([evenement("a", "2027-01-28")], [], maintenant).seances[0]).toMatchObject({
      debut: null,
      fin: null,
      code: null,
      places: null,
    });
  });

  test("keeps the sessions registered with an account only, cancelled ones included: their members are told", () => {
    expect(
      ids([
        evenement("compte", "2027-01-28"),
        evenement("annulee", "2027-01-29", { statut: "annule" }),
        evenement("formulaire", "2027-01-30", { inscription: { mode: "formulaire" } }),
        evenement("billetterie", "2027-01-31", { inscription: { mode: "lien" } }),
      ]),
    ).toEqual(["compte", "annulee"]);
  });

  test("keeps a past session sixty days, the time to say who came", () => {
    expect(ids([evenement("ancienne", "2026-10-24"), evenement("recente", "2026-10-25")])).toEqual(["recente"]);
  });

  test("gives the closures of the settings", () => {
    const { fermetures } = donneesReservations(
      [],
      [
        { du: "2026-12-24", au: "2027-01-02", motif: "Fêtes" },
        { du: "2027-05-14", au: "2027-05-14" },
      ],
      maintenant,
    );
    expect(fermetures).toEqual([
      { du: "2026-12-24", au: "2027-01-02", motif: "Fêtes" },
      { du: "2027-05-14", au: "2027-05-14", motif: "" },
    ]);
  });
});

describe("registration with an account", () => {
  test("the button leads to the session, or to its waiting list once full", () => {
    expect(lienSeance("las-15")).toBe("/reserver/seance.php?id=las-15");
    expect(boutonInscription(false)).toBe("S’inscrire");
    expect(boutonInscription(true)).toBe("Rejoindre la liste d’attente");
  });

  test("an event that links to the former booking tool is registered with an account", () => {
    for (const lien of ["https://fabmanager.lefablab.fr/#!/trainings/cnc-bois", "http://fabmanager.lefablab.fr"])
      expect(sansAncienLien({ mode: "lien", lien, libelle: "Réserver" })).toEqual({ mode: "reservation" });
  });

  test("any other registration stays as written", () => {
    for (const i of [
      { mode: "lien", lien: "https://www.helloasso.com/x" },
      { mode: "lien", lien: "https://fabmanager.lefablab.fr.exemple.org/" },
      { mode: "formulaire", lien: "https://fabmanager.lefablab.fr/" },
      { mode: "lien" },
      undefined,
      null,
    ])
      expect(sansAncienLien(i)).toBe(i);
  });
});
