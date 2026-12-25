// Rich text of the page editor (bold, italics, links, lists, subheadings): stored as HTML by the editor, and kept
// to that short list here. Anything else (scripts, styles, images, events, other link schemes) is removed when the
// site is built, whatever the stored content says. The editor refuses the same things when a page is saved
// (editeur/lib/depot.php), so an editor sees the problem at once.
import sanitizeHtml from "sanitize-html";

/** Tags the rich text may contain. Kept in step with depot.php (RICH_TAGS). */
export const BALISES = ["p", "br", "strong", "em", "u", "s", "a", "ul", "ol", "li", "h2", "h3", "blockquote"] as const;

/** Links: web pages, e-mail, phone numbers, or a page or anchor of this site. Same rule as src/lib/markdown.mjs. */
export const LIEN_SUR = /^(https?:\/\/|mailto:|tel:|\/(?!\/)|#)/i;

export function texteRiche(html: string): string {
  return sanitizeHtml(html, {
    allowedTags: [...BALISES],
    // A numbered list keeps where it starts ("3.") and how it counts (a, b, c or i, ii, iii), as the editor shows it.
    allowedAttributes: { a: ["href"], ol: ["start", "type"] },
    allowedSchemes: ["http", "https", "mailto", "tel"],
    allowProtocolRelative: false,
    // Links leaving the site open in the same tab, like every other link of the site. A link the site does not take
    // (a script, a page name without its "/") leaves its text behind, not a dead link nor a hole in the sentence.
    exclusiveFilter: (frame) => (frame.tag === "a" && !LIEN_SUR.test(frame.attribs.href ?? "") ? "excludeTag" : false),
    nonTextTags: ["script", "style", "textarea", "option", "noscript"],
  }).trim();
}
