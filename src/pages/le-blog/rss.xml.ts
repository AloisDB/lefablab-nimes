// News feed (RSS 2.0), announced on every page (src/layouts/Base.astro). The old site's /feed/ addresses lead here
// (deploy/nginx-lefablab.conf): its subscribers keep receiving the news.
import type { APIRoute } from "astro";
import { actualites } from "../../data/collections";
import { nomEnPhrase, SITE } from "../../data/site";
import { buildRss } from "../../lib/rss";

// The most recent articles only (the old feed gave ten): a reader takes the new ones and keeps what it already has.
const DERNIERS = 20;

export const GET: APIRoute = async ({ site }) => {
  const adresse = (chemin: string) => new URL(chemin, site ?? SITE.url).href;
  const articles = (await actualites()).slice(0, DERNIERS);
  const corps = buildRss(
    {
      titre: `Actualités ${nomEnPhrase(SITE.nom, true)}`,
      description: SITE.slogan,
      lien: adresse("/le-blog/"),
      flux: adresse("/le-blog/rss.xml"),
    },
    articles.map((a) => ({
      titre: a.data.titre,
      description: a.data.resume,
      url: adresse(`/le-blog/${a.id}/`),
      jour: a.data.date,
    })),
  );
  return new Response(corps, { headers: { "Content-Type": "application/rss+xml; charset=utf-8" } });
};
