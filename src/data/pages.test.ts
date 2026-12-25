import { describe, expect, test, vi } from "vitest";
import { avecReglages, pagePuck } from "./pages";

// A page file whose title was changed in the editor and whose description was left blank.
vi.mock("../../contenu/pages/documents.json", () => ({
  default: { root: { props: { titre: "Titre changé", description: " " } }, content: [] },
}));

const PAGE = { id: "x", titre: "Titre", adresse: "/x/", description: "Description." };

describe("titre et description des pages", () => {
  test("takes the title and description set in the page editor, trimmed", () => {
    expect(avecReglages(PAGE, { titre: " Nouveau titre ", description: "Nouvelle description." })).toEqual({
      ...PAGE,
      titre: "Nouveau titre",
      description: "Nouvelle description.",
    });
  });

  test("keeps the values of src/data/pages.ts when the editor's are missing, blank or not text", () => {
    expect(avecReglages(PAGE, {})).toEqual(PAGE);
    expect(avecReglages(PAGE, { titre: "  ", description: 42 })).toEqual(PAGE);
  });

  test("the site reads them in the page's file", () => {
    expect(pagePuck("documents").titre).toBe("Titre changé");
    expect(pagePuck("documents").description).toMatch(/^Les documents publics/);
  });
});
