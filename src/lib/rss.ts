// RSS 2.0 feed of the news (src/pages/le-blog/rss.xml.ts): what the readers of the old site's /feed/ keep receiving.
import { instantParis } from "./dates";
import { fixText } from "./typo.mjs";

export interface RssCanal {
  titre: string;
  description: string;
  /** Absolute address of the news page. */
  lien: string;
  /** Absolute address of the feed itself. */
  flux: string;
}

export interface RssItem {
  titre: string;
  description: string;
  /** Absolute address of the article, also its guid. */
  url: string;
  /** Day of publication in Nîmes, "2026-12-04". */
  jour: string;
}

// Characters XML 1.0 refuses: one pasted in the editor would make readers drop the whole feed.
const INTERDITS = /[\u0000-\u0008\u000B\u000C\u000E-\u001F￾￿]/g;

const xml = (s: string) =>
  s.replace(INTERDITS, "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
const texte = (s: string) => xml(fixText(s));

/** RFC 822 date. Only the day is known: noon in Nîmes keeps that day for readers from UTC−11 to UTC+12. */
export const dateRss = (jour: string) => instantParis(jour, "12:00").toUTCString();

export function buildRss(canal: RssCanal, items: RssItem[]): string {
  const item = (i: RssItem) =>
    `<item><title>${texte(i.titre)}</title><link>${xml(i.url)}</link><guid isPermaLink="true">${xml(i.url)}</guid>` +
    `<pubDate>${dateRss(i.jour)}</pubDate><description>${texte(i.description)}</description></item>`;
  return [
    `<?xml version="1.0" encoding="UTF-8"?>`,
    `<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>`,
    `<title>${texte(canal.titre)}</title><link>${xml(canal.lien)}</link><description>${texte(canal.description)}</description>`,
    `<language>fr</language><atom:link href="${xml(canal.flux)}" rel="self" type="application/rss+xml"/>`,
    ...items.map(item),
    `</channel></rss>`,
    "",
  ].join("\n");
}
