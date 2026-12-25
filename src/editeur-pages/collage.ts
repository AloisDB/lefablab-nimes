// What is pasted into the page editor, made into what the editor writes itself. Rich text: Word's lists become real
// lists, not paragraphs starting with "·" and non-breaking spaces (screen readers announce a list, WCAG 1.3.1), and the
// empty paragraphs of Word and Google Docs go, and so do the address of the site in its own links and the links that
// lead nowhere on it; a pasted link keeps its address (LienRiche). Texts typed in the page itself: Puck drops the line
// breaks of a paste, which glued two words together ("mail⏎suite" saved as "mailsuite").
import { Extension, PasteRule } from "@tiptap/core";
import { Link } from "@tiptap/extension-link";
import { ADRESSE_DU_SITE } from "../lib/liens.mjs";

/** A paragraph of a Word list: style "mso-list:l0 level2 lfo1", the level of the item in the list. */
const NIVEAU_WORD = /mso-list:\s*l\d+\s+level(\d+)/i;
/** A numbered item's marker: "1.", "3)", "a.", "(i)"; anything else (·, o, §, •) is a bullet. */
const NUMERO = /^\(?(\d{1,9}|[a-z]|[ivxlc]+)[.)]$/i;

/** Takes Word's list marker out of a paragraph, and returns it ("·", "1."). */
function retirerMarque(p: Element): string {
  const noeuds = [...p.childNodes];
  const commentaire = (n: Node, motif: RegExp) => n.nodeType === Node.COMMENT_NODE && motif.test((n as Comment).data);
  // Between <!--[if !supportLists]--> and <!--[endif]--> (Word for Mac writes <![if !supportLists]>, read as the same
  // comment), or in a span styled mso-list:Ignore.
  const debut = noeuds.findIndex((n) => commentaire(n, /if !supportLists/i));
  const fin = noeuds.findIndex((n, i) => i > debut && commentaire(n, /endif/i));
  const marque =
    debut >= 0 && fin > debut
      ? noeuds.slice(debut, fin + 1)
      : [...p.querySelectorAll("span")].filter((s) => /mso-list:\s*ignore/i.test(s.getAttribute("style") ?? ""));
  const texte = marque
    .filter((n) => n.nodeType !== Node.COMMENT_NODE)
    .map((n) => n.textContent ?? "")
    .join("");
  for (const n of marque) n.remove();
  return texte.trim();
}

function nouvelleListe(doc: Document, marque: string): HTMLElement {
  const numero = NUMERO.exec(marque)?.[1];
  const liste = doc.createElement(numero ? "ol" : "ul");
  // The first marker says how the list counts: from 3 ("3."), or in letters ("a.", "A.") or roman numerals ("i.").
  if (numero && /^\d+$/.test(numero) && Number(numero) !== 1) liste.setAttribute("start", String(Number(numero)));
  else if (numero && /^[ai]$/i.test(numero)) liste.setAttribute("type", numero);
  return liste;
}

/** Word's list paragraphs into lists, nested by level; true when there were some. */
function listesWord(doc: Document): boolean {
  let racine: Element | null = null;
  let ouvertes: HTMLElement[] = [];
  let trouve = false;
  for (const p of [...doc.body.querySelectorAll("p")]) {
    const niveau = Number(NIVEAU_WORD.exec(p.getAttribute("style") ?? "")?.[1] ?? 0);
    if (!niveau) continue;
    trouve = true;
    const marque = retirerMarque(p);
    // Right after the list being built: same list, at most one level deeper than its deepest open level.
    const suite = racine !== null && p.previousElementSibling === racine;
    const profondeur = suite ? Math.min(niveau, ouvertes.length + 1) : 1;
    ouvertes = suite ? ouvertes.slice(0, profondeur) : [];
    if (ouvertes.length < profondeur) {
      const liste = nouvelleListe(doc, marque);
      const parent = ouvertes.at(-1)?.lastElementChild;
      if (parent) {
        parent.append(liste);
      } else {
        p.before(liste);
        racine = liste;
      }
      ouvertes = [...ouvertes, liste];
    }
    const element = doc.createElement("li");
    element.append(...p.childNodes);
    ouvertes.at(-1)?.append(element);
    p.remove();
  }
  return trouve;
}

/** Pasted HTML, cleaned as said above; returned as it came when there is nothing to clean. */
export function nettoyerCollage(html: string): string {
  const doc = new DOMParser().parseFromString(html, "text/html");
  let change = listesWord(doc);
  // <o:p>: Word's paragraph ends, holding a non-breaking space in its empty paragraphs.
  for (const o of [...doc.body.getElementsByTagName("o:p")]) {
    o.remove();
    change = true;
  }
  // Runs of non-breaking spaces: Word's way of placing text, never wanted on the site.
  const marcheur = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT);
  for (let n = marcheur.nextNode() as Text | null; n; n = marcheur.nextNode() as Text | null) {
    const net = n.data.replace(/[  ]* [  ]* [  ]*/g, " ");
    if (net !== n.data) {
      n.data = net;
      change = true;
    }
  }
  for (const p of [...doc.body.querySelectorAll("p")]) {
    if (!p.textContent?.trim()) {
      p.remove();
      change = true;
    }
  }
  // A link to the site copied from the old one keeps only its page ("/agenda/"), as the editor writes it: it then leads
  // to this site wherever it is shown, and a fiche it cites cannot be deleted under it. A link that leads nowhere on
  // the site keeps only its words, as in the fiches (fiches.js): a pasted document's own anchors (#_Toc…, #heading=…)
  // would stop the publication, Publier refuses a page name without its "/", and no button here takes a link off.
  for (const a of [...doc.body.querySelectorAll("a")]) {
    const href = a.getAttribute("href") ?? "";
    if (ADRESSE_DU_SITE.test(href)) a.setAttribute("href", href.replace(ADRESSE_DU_SITE, "/"));
    else if (!/^(https?:\/\/|mailto:|tel:|\/(?!\/))/i.test(href)) a.replaceWith(...a.childNodes);
    else continue;
    change = true;
  }
  return change ? doc.body.innerHTML : html;
}

/** Given to every rich text field of the page editor (definirExtensionsRiches in main.tsx). */
export const CollageRiche = Extension.create({
  name: "collageRiche",
  transformPastedHTML: (html: string) => nettoyerCollage(html),
});

/** What becomes a link when typed or pasted as text: a full address (https://…) or an e-mail. TipTap's default also
 *  links bare names ("helloasso.com", "lefablab.fr/agenda"), in http. */
export const lienAuto = (url: string): boolean =>
  /^(https?:\/\/|mailto:)/i.test(url) || /^[^\s@/:]+@[^\s@/:]+\.[^\s@/:]+$/.test(url);

/** The link of the rich text fields, in place of Puck's (same set as main.tsx). TipTap's paste rule, which links the
 *  addresses written in a pasted text, also gave a pasted link the address written in its words: <a href="https://
 *  www.helloasso.com/associations/…">https://www.helloasso.com</a> led to HelloAsso's home page. Links are left be. */
export const LienRiche = Link.extend({
  addPasteRules() {
    return (this.parent?.() ?? []).map(
      (regle) =>
        new PasteRule({
          find: regle.find,
          // undefined, not null: null would also undo the links made for the other addresses of the same paste.
          handler: (props) =>
            props.state.doc.rangeHasMark(props.range.from, props.range.to, this.type)
              ? undefined
              : regle.handler(props),
        }),
    );
  },
}).configure({
  openOnClick: false,
  defaultProtocol: "https",
  shouldAutoLink: lienAuto,
  HTMLAttributes: { rel: null, target: null },
});

/** Paste listener of the preview frame: in a text typed in the page itself, line breaks become spaces, as the site
 *  shows them. Inline rich text is left to TipTap. */
export function collerSurUneLigne(e: ClipboardEvent): void {
  const cible = e.target as Node | null;
  const element = cible?.nodeType === Node.ELEMENT_NODE ? (cible as Element) : cible?.parentElement;
  const champ = element?.closest('[class*="_InlineTextField"]');
  const texte = e.clipboardData?.getData("text/plain") ?? "";
  if (!champ || !/[\r\n]/.test(texte)) return;
  e.preventDefault();
  // execCommand: the browser's own insertion, undoable, which fires the input event that Puck saves from.
  champ.ownerDocument.execCommand("insertText", false, texte.replace(/\s*[\r\n]+\s*/g, " ").trim());
}
