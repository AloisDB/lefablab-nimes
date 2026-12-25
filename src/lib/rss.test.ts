import { describe, expect, test } from "vitest";
import { buildRss, dateRss } from "./rss";

const canal = {
  titre: "Actualités du FabLab de Nîmes",
  description: "Un espace de fabrication",
  lien: "https://lefablab.fr/le-blog/",
  flux: "https://lefablab.fr/le-blog/rss.xml",
};
const article = {
  titre: "Robots & makers : <le> retour",
  description: "Un « grand » succès\u0007 !",
  url: "https://lefablab.fr/le-blog/robots-article-1/",
  jour: "2026-12-04",
};

describe("dateRss", () => {
  test("gives the day at noon in Nîmes, in winter and in summer", () => {
    expect(dateRss("2026-12-04")).toBe("Fri, 04 Dec 2026 11:00:00 GMT");
    expect(dateRss("2026-07-03")).toBe("Fri, 03 Jul 2026 10:00:00 GMT");
  });
});

describe("buildRss", () => {
  const rss = buildRss(canal, [
    article,
    { ...article, titre: "Plus ancien", url: "https://lefablab.fr/le-blog/b/", jour: "2026-11-30" },
  ]);

  test("is an RSS 2.0 channel that names itself", () => {
    expect(rss.startsWith('<?xml version="1.0" encoding="UTF-8"?>\n<rss version="2.0"')).toBe(true);
    expect(rss).toContain("<title>Actualités du FabLab de Nîmes</title><link>https://lefablab.fr/le-blog/</link>");
    expect(rss).toContain(
      '<atom:link href="https://lefablab.fr/le-blog/rss.xml" rel="self" type="application/rss+xml"/>',
    );
    expect(rss.trimEnd().endsWith("</channel></rss>")).toBe(true);
  });

  test("gives each article its title, link, guid, date and summary, in the order given", () => {
    const items = rss.match(/<item>.*?<\/item>/g) ?? [];
    expect(items).toHaveLength(2);
    expect(items[0]).toContain('<guid isPermaLink="true">https://lefablab.fr/le-blog/robots-article-1/</guid>');
    expect(items[0]).toContain("<pubDate>Fri, 04 Dec 2026 11:00:00 GMT</pubDate>");
    expect(items[1]).toContain("<title>Plus ancien</title>");
  });

  test("escapes markup, drops what XML refuses and keeps French spacing", () => {
    expect(rss).toContain("<title>Robots &amp; makers : &lt;le&gt; retour</title>");
    expect(rss).toContain("<description>Un « grand » succès !</description>");
    expect(rss).not.toContain("\u0007");
  });
});
