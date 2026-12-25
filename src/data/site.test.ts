import { describe, expect, it } from "vitest";
import reglages from "../../contenu/reglages/site.json";
import { annonceEnCours, nomEnPhrase, SCHEMA_SITE } from "./site";

describe("announcement strip", () => {
  const offre = { visible: true, texte: "Offre", jusqua: "2026-12-31" };

  it("shows until the end of its last day in Nîmes", () => {
    expect(annonceEnCours(offre, new Date("2026-12-31T22:59:00Z"))).toBe(true); // 23:59 in Nîmes
    expect(annonceEnCours(offre, new Date("2026-12-31T23:00:00Z"))).toBe(false); // midnight in Nîmes
  });

  it("shows without a last day, never when unticked", () => {
    expect(annonceEnCours({ visible: true, texte: "Offre" }, new Date("2030-06-01T12:00:00Z"))).toBe(true);
    expect(annonceEnCours({ ...offre, visible: false }, new Date("2026-12-01T12:00:00Z"))).toBe(false);
  });
});

describe("settings saved online before the booking pages", () => {
  it("still build: the address of the former booking tool is left out", () => {
    const lus = SCHEMA_SITE.parse({ ...reglages, reservation: "https://fabmanager.lefablab.fr/" });
    expect(lus).not.toHaveProperty("reservation");
  });
});

describe("site name inside a sentence", () => {
  it("lowers or contracts the article the name starts with", () => {
    expect(nomEnPhrase("Le FabLab de Nîmes")).toBe("le FabLab de Nîmes");
    expect(nomEnPhrase("Le FabLab de Nîmes", true)).toBe("du FabLab de Nîmes");
    expect(nomEnPhrase("Les Ateliers", true)).toBe("des Ateliers");
    expect(nomEnPhrase("La Fabrique", true)).toBe("de la Fabrique");
    expect(nomEnPhrase("L'Usine", true)).toBe("de l’Usine");
    expect(nomEnPhrase("L’Usine")).toBe("l’Usine");
  });

  it("elides « de » before a vowel when the name has no article", () => {
    expect(nomEnPhrase("Atelier 30", true)).toBe("d’Atelier 30");
    expect(nomEnPhrase("FabLab de Nîmes", true)).toBe("de FabLab de Nîmes");
    expect(nomEnPhrase("FabLab de Nîmes")).toBe("FabLab de Nîmes");
    expect(nomEnPhrase("Lesbos Lab", true)).toBe("de Lesbos Lab");
  });
});
