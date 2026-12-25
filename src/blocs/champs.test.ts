import { describe, expect, test } from "vitest";
import { lien, riche, verifier } from "./champs";
import { texteRiche } from "./riche";

const texte = riche("Texte");

describe("texte enrichi : ce que l'éditeur écrit lui-même", () => {
  test.each([
    ["a list typed from « 3. »", '<ol start="3"><li><p>Ranger son poste</p></li></ol>'],
    ["a pasted list counted in letters", '<ol type="a"><li><p>un</p></li><li><p>deux</p></li></ol>'],
    [
      "a link copied with its title",
      '<p><a href="https://fr.wikipedia.org/wiki/Tiers-lieu" title="Tiers-lieu">tiers-lieu</a></p>',
    ],
    ["a phone number", '<p>Tél. : <a href="tel:+33980561408">09 80 56 14 08</a></p>'],
    [
      "a link with what TipTap may keep of a pasted one",
      '<p><a target="_blank" rel="noopener" class="externe" href="/agenda/">agenda</a></p>',
    ],
  ])("accepts %s", (_cas, html) => {
    expect(verifier(html, texte, "texte")).toEqual([]);
  });

  test.each([
    ["a link to a page name", '<p><a href="page.html">x</a></p>', "le lien « page.html » n'est pas accepté"],
    ["a script link", '<p><a href="javascript:alert(1)">x</a></p>', "le lien « javascript:alert(1) »"],
    // The refused tag, then the text that follows it (the accepted tags left out), to find it on the page.
    ["a list start that is not a number", '<ol start="x"><li>a</li></ol>', '« <ol start="x">a »'],
    ["an image", '<p>a<img src="x"></p>', '« <img src="x"> »'],
    ["an attribute the editor never writes", '<p title="x">a</p>', '« <p title="x">a »'],
  ])("refuses %s, and names it", (_cas, html, nomme) => {
    const [erreur] = verifier(html, texte, "texte");
    expect(erreur).toContain(nomme);
    expect(erreur).toContain("seuls le gras");
  });

  test("cuts a long piece in the message", () => {
    const [erreur] = verifier(`<p><a href="page-${"x".repeat(100)}.html">x</a></p>`, texte, "texte");
    expect(erreur).toContain(`le lien « page-${"x".repeat(55)}… »`);
  });

  test("the site keeps the numbering and the phone links", () => {
    const html = '<ol start="3" type="a"><li>c</li></ol><p><a href="tel:+33980561408">09 80 56 14 08</a></p>';
    expect(texteRiche(html)).toBe(html);
    expect(texteRiche('<ol start="3" onclick="x()"><li>c</li></ol><p><a href="https://a.fr" title="A">a</a></p>')).toBe(
      '<ol start="3"><li>c</li></ol><p><a href="https://a.fr">a</a></p>',
    );
    // A link the site does not take keeps its words in the sentence.
    expect(
      texteRiche('<p>Voir <a href="page.html">la page</a> et <a href="javascript:alert(1)">celle-ci</a>.</p>'),
    ).toBe("<p>Voir la page et celle-ci.</p>");
  });
});

// What becomes a link when typed or pasted in a text: src/editeur-pages/collage.test.ts.
describe("liens des boutons", () => {
  test("a button may call a phone number", () => {
    expect(verifier("tel:+33980561408", lien("Lien"), "lien")).toEqual([]);
    expect(verifier("tel :+33980561408", lien("Lien"), "lien")[0]).toContain("https://, mailto:, tel: ou /");
  });
});
