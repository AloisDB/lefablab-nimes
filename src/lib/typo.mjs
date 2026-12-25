// French typography for generated HTML: a no-break space before « : ; ? ! » and inside « guillemets »,
// so punctuation never starts a line, and inside times, sizes and phone numbers, so they never break; the
// typographic apostrophe, and « 10 h 30 » for « 10h30 ». Only visible text is touched (not tags, attributes,
// scripts, styles or code).

const NBSP = " ";
const NNBSP = " "; // narrow no-break space, used before ; ? ! as in French print
const GLUON = "\u2060"; // word joiner: no line break after a dash (even before a no-break space) or a hyphen

/** Also used in the browser, for the opening state it writes (src/blocs/scripts.ts). @param {string} text */
export function fixText(text) {
  return (
    text
      .replace(/ +:(?=\s|$)/g, `${NBSP}:`)
      .replace(/ +([;?!])/g, `${NNBSP}$1`)
      // Also when typed glued to the word (« réparer? », « Prix: »), but never « ; », which ends entities (&amp;).
      .replace(/([\p{L}\d])([?!]+)(?=\s|$)/gu, `$1${NNBSP}$2`)
      .replace(/(\p{L}):(?=\s|$)/gu, `$1${NBSP}:`)
      .replace(/« +/g, `«${NBSP}`)
      .replace(/ +»/g, `${NBSP}»`)
      .replace(/ +([•·])/g, `${NBSP}$1`) // "Ouvert · jusqu'à 18 h": a line never starts with a dot or a bullet
      // The typographic apostrophe, as in the texts taken from WordPress; Astro writes the straight one &#39;.
      .replace(/(\p{L})(?:'|&#39;|&#x27;)(?=\p{L})/gu, "$1’")
      .replace(/\b(\d{1,2})h(\d\d)?\b/g, (_, h, mn) => (mn ? `${h}${NBSP}h${NBSP}${mn}` : `${h}${NBSP}h`))
      // Thousands kept whole, with the narrow space of French print (« 1 050 », « 1 500 000 »); a figure glued to a
      // word or a longer number (« CO2 160 », « 2025 100 ») is no thousands group.
      .replace(/(^|[^\p{L}\d.,])(\d{1,3}(?: \d{3})+)(?!\d)/gu, (_, avant, n) => avant + n.replace(/ /g, NNBSP))
      // A figure stays with its unit, a time with its minutes, the two ends of a time range or a size together,
      // a phone number whole: « 18 h 30 – 20 h 30 », « 1600 × 945 mm », « 09 80 56 14 08 ».
      .replace(
        /(\d) +(?=(?:heures?|minutes?|min|h|ans?|mm|cm|km|m|kg|g|kW|W|Ko|Mo|Go)(?![\p{L}\d])|[€%])/gu,
        `$1${NBSP}`,
      )
      .replace(/(\d\u00A0h) +(?=\d\d(?!\d))/g, `$1${NBSP}`)
      .replace(/(\d\u00A0h(?:\u00A0\d\d)?) +– +(?=\d)/g, `$1${NBSP}–${GLUON}${NBSP}`)
      .replace(/ +× +(?=\d)/g, `${NBSP}×${NBSP}`)
      .replace(/(^|\P{L})([Tt])-(?=shirts?\b)/gu, `$1$2-${GLUON}`)
      .replace(/(^|\D)(0\d(?: \d\d){4})(?!\d)/g, (_, avant, tel) => avant + tel.replace(/ /g, NBSP))
  );
}

/**
 * @param {string} html
 * @returns {string}
 */
export function frenchSpacing(html) {
  let raw = false; // inside <script>, <style>, <pre>, <code> or <textarea>
  return html
    .split(/(<[^>]*>)/)
    .map((part) => {
      if (part.startsWith("<")) {
        const tag = /^<(\/?)(script|style|pre|code|textarea)\b/i.exec(part);
        if (tag) raw = tag[1] !== "/";
        return part;
      }
      return raw ? part : fixText(part);
    })
    .join("");
}
