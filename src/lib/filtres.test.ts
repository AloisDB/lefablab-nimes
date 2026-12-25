import { describe, expect, it } from "vitest";
import { avecChoix, correspond, lireChoix, texteCompte } from "./filtres";

describe("list filters", () => {
  it("keeps an item only when it carries every chosen value", () => {
    expect(correspond({ pole: "bois", public: "enfants" }, { pole: "bois", public: "" })).toBe(true);
    expect(correspond({ pole: "bois", public: "enfants" }, { pole: "bois", public: "adultes" })).toBe(false);
    expect(correspond({ pole: "bois" }, { places: "oui" })).toBe(false);
    expect(correspond({}, {})).toBe(true);
  });

  it("reads only the values a chip offers from the URL", () => {
    const permis = new Map([
      ["pole", new Set(["bois", "metal"])],
      ["places", new Set(["oui"])],
    ]);
    expect(lireChoix(new URLSearchParams("?pole=bois&places=oui&x=1"), permis)).toEqual({
      pole: "bois",
      places: "oui",
    });
    expect(lireChoix(new URLSearchParams("?pole=plasma"), permis)).toEqual({ pole: "", places: "" });
  });

  it("writes the choices in the query and keeps the other parameters", () => {
    expect(avecChoix("https://lefablab.fr/agenda/?envoi=ok&pole=bois", { pole: "", public: "enfants" })).toBe(
      "https://lefablab.fr/agenda/?envoi=ok&public=enfants",
    );
    expect(avecChoix("https://lefablab.fr/machines/#x", { pole: "metal" })).toBe(
      "https://lefablab.fr/machines/?pole=metal#x",
    );
  });

  it("words the count", () => {
    const textes = { aucun: "Aucune machine", singulier: "machine", pluriel: "machines" };
    expect(texteCompte(0, textes)).toBe("Aucune machine");
    expect(texteCompte(1, textes)).toBe("1 machine");
    expect(texteCompte(12, textes)).toBe("12 machines");
  });
});
