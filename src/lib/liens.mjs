// Build-time check of the generated site: every internal link, image, video or anchor must lead
// somewhere. Used by the `liensInternes` integration in astro.config.mjs, which fails the build on any miss.

/** Paths served outside the static build: the online editor and the booking pages (PHP), installed next to the site. */
const EXTERNES = ["/admin", "/reserver"];

/**
 * What a target may be: a page or a file of the site, an anchor, a web address, an e-mail address, a phone number
 * or the calendar feed. Anything else (a script behind a link, inline data) stops the build, whatever the Markdown
 * engine let through from a text written in the online editor.
 */
const CIBLE_ACCEPTEE = /^(https?:\/\/|mailto:|tel:|webcal:\/\/|\/(?!\/)|#|$)/i;

/** Every target written in a page: href, src, poster and srcset attributes, in any case (React writes srcSet). */
function attributs(html) {
  const brut = [];
  for (const m of html.matchAll(/\s(?:href|src|poster)="([^"]*)"/gi)) brut.push(m[1]);
  for (const m of html.matchAll(/\s(?:image)?srcset="([^"]*)"/gi))
    brut.push(...m[1].split(",").map((s) => s.trim().split(/\s+/)[0]));
  return brut;
}

/**
 * The site's own address (site in astro.config.mjs), in http or https, with or without www: a link pasted from the
 * old site leads to a page of this build once lefablab.fr points to it, so it is checked as one.
 */
export const ADRESSE_DU_SITE = /^https?:\/\/(?:www\.)?lefablab\.fr(?=[/?#]|$)\/?/i;

/** Internal targets of a page: [{ path, fragment }]. */
export function cibles(html) {
  return attributs(html)
    .map((u) => u.replace(ADRESSE_DU_SITE, "/"))
    .filter((u) => (u.startsWith("/") && !u.startsWith("//")) || u.startsWith("#"))
    .map((u) => {
      const [sansFragment, fragment = ""] = u.split("#");
      return { path: decodeURI(sansFragment.split("?")[0]), fragment: decodeURIComponent(fragment) };
    });
}

/**
 * Broken internal targets of a built site.
 * @param {Map<string, string>} pages HTML by URL path ("/agenda/").
 * @param {Set<string>} fichiers every other file of the build, by URL path ("/favicon.png").
 * @returns {string[]} one line per problem, empty when the site is sound.
 */
export function liensCasses(pages, fichiers) {
  const problemes = [];
  for (const [page, html] of pages) {
    for (const cible of attributs(html)) {
      if (!CIBLE_ACCEPTEE.test(cible))
        problemes.push(
          `page ${page} : lien refusé « ${cible.slice(0, 60)} » : adresse web, e-mail, téléphone ou page du site attendue`,
        );
    }
    for (const { path, fragment } of cibles(html)) {
      const cible = path === "" ? page : path;
      if (EXTERNES.some((p) => cible === p || cible.startsWith(`${p}/`))) continue;
      const html2 = pages.get(cible);
      if (html2 === undefined) {
        if (!fichiers.has(cible))
          problemes.push(`page ${page} : le lien « ${cible} » ne mène à aucune page ni à aucun fichier du site`);
      } else if (fragment && !new RegExp(`\\sid="${fragment.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")}"`).test(html2)) {
        problemes.push(
          `page ${page} : le lien « ${cible}#${fragment} » vise un endroit qui n'existe plus sur la page ${cible}`,
        );
      }
    }
  }
  return [...new Set(problemes)];
}
