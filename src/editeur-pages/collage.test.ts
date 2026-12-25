// @vitest-environment happy-dom
import { Editor } from "@tiptap/core";
import { Document } from "@tiptap/extension-document";
import { Paragraph } from "@tiptap/extension-paragraph";
import { Text } from "@tiptap/extension-text";
import { describe, expect, test, vi } from "vitest";
import { CollageRiche, collerSurUneLigne, LienRiche, lienAuto, nettoyerCollage } from "./collage";

// What Word for Mac puts on the clipboard for a bulleted list (two items) and the empty paragraph after it.
const PUCE = (texte: string, niveau = 1) =>
  `<p class=MsoListParagraphCxSpMiddle style='text-indent:-18.0pt;mso-list:l0 level${niveau} lfo1'><![if !supportLists]>` +
  `<span style='font-family:Symbol'>·<span style='font:7.0pt "Times New Roman"'>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; </span></span>` +
  `<![endif]>${texte}<o:p></o:p></p>`;
// Word for Windows: real comments, and the marker in a span styled mso-list:Ignore.
const NUMERO = (marque: string, texte: string) =>
  `<p class=MsoListParagraph style='mso-list:l1 level1 lfo2'><!--[if !supportLists]--><span style='mso-list:Ignore'>${marque}` +
  `<span style='font:7.0pt "Times New Roman"'>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; </span></span><!--[endif]-->${texte}<o:p></o:p></p>`;
const sansEspaces = (html: string) => html.replace(/\s*\n\s*/g, "");

describe("collage dans un texte enrichi", () => {
  test("a Word bulleted list becomes a list, without the bullets, spaces and empty paragraph", () => {
    const html = `<html><body><div class=WordSection1>${PUCE("Présentation de la machine")}\n${PUCE("Consignes")}\n<p class=MsoNormal><o:p>&nbsp;</o:p></p></div></body></html>`;
    expect(sansEspaces(nettoyerCollage(html))).toBe(
      '<div class="WordSection1"><ul><li>Présentation de la machine</li><li>Consignes</li></ul></div>',
    );
  });

  test("a Word numbered list keeps its numbering, and a deeper level nests in the item above", () => {
    const html =
      NUMERO("3.", "Préparer son fichier") +
      NUMERO("4.", "Lancer la découpe") +
      PUCE("Vérifier le focus", 2) +
      NUMERO("5.", "Ranger");
    expect(sansEspaces(nettoyerCollage(html))).toBe(
      '<ol start="3"><li>Préparer son fichier</li><li>Lancer la découpe<ul><li>Vérifier le focus</li></ul></li><li>Ranger</li></ol>',
    );
  });

  test("a list counted in letters, and two lists apart stay apart", () => {
    const html = `${NUMERO("a)", "un")}${NUMERO("b)", "deux")}<p>Entre les deux.</p>${PUCE("autre")}`;
    expect(sansEspaces(nettoyerCollage(html))).toBe(
      '<ol type="a"><li>un</li><li>deux</li></ol><p>Entre les deux.</p><ul><li>autre</li></ul>',
    );
  });

  test("Google Docs: the empty paragraphs go, the real lists stay as they are", () => {
    const html =
      '<b style="font-weight:normal;" id="docs-internal-guid-1"><p dir="ltr"><span>Un</span></p><br><p dir="ltr"><span><br></span></p><ol><li dir="ltr"><p dir="ltr"><span>a</span></p></li></ol></b>';
    expect(nettoyerCollage(html)).toBe(
      '<b style="font-weight:normal;" id="docs-internal-guid-1"><p dir="ltr"><span>Un</span></p><br><ol><li dir="ltr"><p dir="ltr"><span>a</span></p></li></ol></b>',
    );
  });

  test("an ordinary paste is left as it came, single non-breaking spaces included", () => {
    const html =
      '<meta charset="utf-8"><p>Le <strong>FabLab</strong>&nbsp;: <a href="https://www.helloasso.com/">billetterie</a></p>';
    expect(nettoyerCollage(html)).toBe(html);
    expect(nettoyerCollage("<p>Prix :&nbsp;&nbsp;&nbsp;&nbsp;10&nbsp;€</p>")).toBe("<p>Prix : 10&nbsp;€</p>");
  });

  test("a link to the site copied from the old one keeps only its page", () => {
    expect(
      nettoyerCollage(
        '<p><a href="https://www.lefablab.fr/agenda/atelier-reparation-22-event-7726/#inscription">atelier</a>, ' +
          '<a href="http://lefablab.fr">accueil</a>, <a href="https://lefablab.fr.exemple.org/x/">ailleurs</a></p>',
      ),
    ).toBe(
      '<p><a href="/agenda/atelier-reparation-22-event-7726/#inscription">atelier</a>, <a href="/">accueil</a>, ' +
        '<a href="https://lefablab.fr.exemple.org/x/">ailleurs</a></p>',
    );
  });

  test("a link that leads nowhere on the site keeps only its words", () => {
    expect(nettoyerCollage('<p>Voir le <a href="#_Toc1">programme</a>.</p>')).toBe("<p>Voir le programme.</p>");
    expect(
      nettoyerCollage(
        '<p><a href="#heading=h.x">suite</a>, <a href="page.html">page</a>, <a href="//exemple.org">ailleurs</a>, ' +
          '<a href="/agenda/">agenda</a>, <a href="tel:+33980561408">téléphone</a></p>',
      ),
    ).toBe('<p>suite, page, ailleurs, <a href="/agenda/">agenda</a>, <a href="tel:+33980561408">téléphone</a></p>');
  });
});

describe("liens tapés ou collés", () => {
  test.each(["https://lefablab.fr/agenda/", "http://exemple.org", "mailto:maker@lefablab.fr", "maker@lefablab.fr"])(
    "%s becomes a link",
    (url) => expect(lienAuto(url)).toBe(true),
  );

  // A pasted link whose text is such a name keeps its own address (helloasso.com leading to the association's page).
  test.each(["helloasso.com", "lefablab.fr/agenda", "www.lefablab.fr", "node.js"])("%s stays text", (url) => {
    expect(lienAuto(url)).toBe(false);
  });

  /** HTML pasted into a TipTap editor with the page editor's link and paste cleaning, as it stores it. */
  function collerDansLEditeur(html: string): string {
    const editeur = new Editor({
      extensions: [Document, Paragraph, Text, CollageRiche, LienRiche],
      content: "<p></p>",
    });
    editeur.view.pasteHTML(html);
    const stocke = editeur.getHTML();
    editeur.destroy();
    return stocke;
  }

  test("a pasted link keeps its address, even when its words are another address", () => {
    expect(
      collerDansLEditeur(
        '<p><a href="https://www.helloasso.com/associations/les-incroyables-possibles">https://www.helloasso.com</a> ' +
          '<a href="https://lefablab.fr/agenda/">https://lefablab.fr/agenda/</a></p>',
      ),
    ).toBe(
      '<p><a href="https://www.helloasso.com/associations/les-incroyables-possibles">https://www.helloasso.com</a> ' +
        '<a href="/agenda/">https://lefablab.fr/agenda/</a></p>',
    );
  });

  test("an address written in a pasted text still becomes a link, beside a pasted link", () => {
    expect(
      collerDansLEditeur(
        '<p><a href="https://exemple.org/a/b">exemple.org</a> puis https://exemple.org/c et helloasso.com</p>',
      ),
    ).toBe(
      '<p><a href="https://exemple.org/a/b">exemple.org</a> puis ' +
        '<a href="https://exemple.org/c">https://exemple.org/c</a> et helloasso.com</p>',
    );
  });
});

describe("collage dans un texte modifié dans la page", () => {
  function coller(texte: string, classe = "_InlineTextField_blawx_1") {
    document.body.innerHTML = `<h2><span class="${classe}" contenteditable="plaintext-only">Titre</span></h2>`;
    const champ = document.querySelector("span")!;
    const evenement = new Event("paste", { bubbles: true, cancelable: true }) as ClipboardEvent;
    Object.defineProperty(evenement, "clipboardData", {
      value: { getData: (type: string) => (type === "text/plain" ? texte : "") },
    });
    // happy-dom has no execCommand: what the browser would be asked to insert is enough here.
    const insertion = vi.fn(() => true);
    Object.defineProperty(document, "execCommand", { value: insertion, configurable: true });
    // As the editor puts it on the preview frame's document.
    document.addEventListener("paste", collerSurUneLigne, true);
    champ.firstChild!.dispatchEvent(evenement);
    document.removeEventListener("paste", collerSurUneLigne, true);
    return { evite: evenement.defaultPrevented, appel: insertion.mock.calls[0] };
  }

  test("line breaks become spaces", () => {
    expect(coller("Copié d'un mail\r\nsur deux lignes\n")).toEqual({
      evite: true,
      appel: ["insertText", false, "Copié d'un mail sur deux lignes"],
    });
  });

  test("a paste on one line, or out of a text typed in the page, is left to the browser", () => {
    expect(coller("Une ligne")).toEqual({ evite: false, appel: undefined });
    expect(coller("a\nb", "titre")).toEqual({ evite: false, appel: undefined });
  });
});
