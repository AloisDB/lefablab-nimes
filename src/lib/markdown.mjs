// Markdown written in the online editor is content, never code. The editor (/admin/) lives at the same address as
// the site, so a script slipped into an event page could act on a logged-in administrator's session: a text holding raw HTML,
// or a link that does not lead to a web page, an e-mail address, a phone number or the site itself, stops the build.
// Same rule at save time in editeur/lib/depot.php.

const LIEN_SUR = /^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i;
const AUTOLIEN = /<(?:https?:\/\/|mailto:)[^\s<>]+>/gi;

/** What is wrong with a Markdown text written in the editor, or null when it is plain content. */
export function codeDansMarkdown(texte) {
  // "<https://…>" and "<mailto:…>": what the online editor writes for a link whose text is its own address.
  if (/<\s*[/!?]?\s*[a-z]/i.test(texte.replace(AUTOLIEN, "")))
    return "le code HTML n'est pas accepté (gardez du texte simple)";
  // Inline links and images "](destination", and anything that can be a reference definition "]: destination",
  // wherever it stands: a definition also works inside a quote or a list, or with an escaped bracket in its name.
  for (const m of texte.matchAll(/\]\(\s*<?([^)\s>]*)|\]:\s*<?(\S*)/g)) {
    const destination = m[1] ?? m[2] ?? "";
    if (!LIEN_SUR.test(destination)) {
      return `lien non accepté : ${destination.slice(0, 60)} (écrivez les liens sous la forme [texte](https://…))`;
    }
  }
  return null;
}

/**
 * Sätteri plugin (markdown.processor in astro.config.mjs): the headings of a text start at h2, right under the h1 of
 * its page, whatever level the text gives them. Texts taken from WordPress start at ###, which left a gap in the
 * outline that screen readers follow (WCAG 1.3.1). A factory: each text gets its own count.
 */
export function titresSousLeH1() {
  let ecart = 0;
  return {
    name: "titres-sous-le-h1",
    /** @param {any} racine */
    before(racine) {
      let haut = 7;
      /** @param {any} n */
      const voir = (n) => {
        if (n.type === "element" && /^h[1-6]$/.test(n.tagName)) haut = Math.min(haut, Number(n.tagName[1]));
        for (const enfant of n.children ?? []) voir(enfant);
      };
      voir(racine);
      ecart = haut < 7 ? haut - 2 : 0;
    },
    element: {
      filter: ["h1", "h2", "h3", "h4", "h5", "h6"],
      /** @param {any} titre @param {any} ctx */
      visit(titre, ctx) {
        if (ecart) ctx.setField(titre, "tagName", `h${Math.min(6, Number(titre.tagName[1]) - ecart)}`);
      },
    },
  };
}

/** Letters and figures only: what a text says, whatever its apostrophes, punctuation, Markdown or link addresses. */
const lettres = (/** @type {string} */ texte) =>
  texte
    .replace(/\]\([^)]*\)|<[^>]*>/g, "")
    .toLowerCase()
    .replace(/[^\p{L}\p{N}]+/gu, "");

/**
 * Whether a text already says its summary. Articles taken from WordPress have the start of their text as summary,
 * often cut short (« … »): their page shows it once, in the text. The summary still serves lists and search engines.
 * @param {string} resume @param {string} corps
 */
export function resumeDansLeTexte(resume, corps) {
  const debut = lettres(resume.replace(/…\s*$/, "")).slice(0, 60);
  return debut !== "" && lettres(corps).includes(debut);
}
