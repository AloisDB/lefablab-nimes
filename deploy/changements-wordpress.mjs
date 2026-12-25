#!/usr/bin/env node
// Le FabLab de Nîmes — before the switch (deploy/LISEZMOI.txt, « Bascule »): what changed on the old WordPress
// site since the last copy of its content, read from its public sitemaps (articles and events), and whether contenu/
// already has it; then the files taken over from it that it no longer lists. One request at a time, to the old site
// only; writes nothing.
// Usage, from the project folder: node deploy/changements-wordpress.mjs [date of the last copy, 2026-12-04T11:24+01:00]
import { existsSync, readdirSync } from "node:fs";
import { fileURLToPath, pathToFileURL } from "node:url";

const ANCIEN_SITE = "https://lefablab.fr";
const RACINE = fileURLToPath(new URL("..", import.meta.url));
// Articles and events kept their address (docs/conception.md): /le-blog/<id>/ is contenu/actualites/<id>.md and
// /agenda/<id>/ is contenu/evenements/<id>.md.
export const TYPES = [
  { plan: /wp-sitemap-posts-post-\d+\.xml$/, adresse: /^\/le-blog\/([^/]+)\/$/, dossier: "contenu/actualites" },
  { plan: /wp-sitemap-posts-aw_event-\d+\.xml$/, adresse: /^\/agenda\/([^/]+)\/$/, dossier: "contenu/evenements" },
];

/** Each <loc> of a sitemap or of a sitemap index, with its <lastmod> when there is one. */
export function entrees(xml) {
  return [...xml.matchAll(/<(url|sitemap)>([\s\S]*?)<\/\1>/g)].map(([, , bloc]) => ({
    loc: bloc.match(/<loc>([^<]+)<\/loc>/)?.[1].trim() ?? "",
    lastmod: bloc.match(/<lastmod>([^<]+)<\/lastmod>/)?.[1].trim(),
  }));
}

/** The content id an address of the old site stands for, when it is one of this type's. */
const idDe = (loc, type) => (URL.canParse(loc) ? new URL(loc).pathname.match(type.adresse)?.[1] : undefined);

/** The entries of one sitemap changed after `depuis`, each with its content file and whether that file exists. */
export function changements(xml, type, depuis, existe) {
  return entrees(xml).flatMap(({ loc, lastmod }) => {
    const id = idDe(loc, type);
    if (!id || !lastmod || !(new Date(lastmod) > depuis)) return [];
    const fichier = `${type.dossier}/${id}.md`;
    return [{ loc, lastmod, fichier, present: existe(fichier) }];
  });
}

/** Files taken over from WordPress (their name ends with its post number) whose id no sitemap lists any more. */
export function absents(fichiers, ids) {
  return fichiers.filter((fichier) => {
    const id = fichier.match(/([^/]+)\.md$/)?.[1];
    return id !== undefined && /-(article|event)-\d+$/.test(id) && !ids.has(id);
  });
}

async function lire(url) {
  const reponse = await fetch(url);
  if (!reponse.ok) throw new Error(`${url} : HTTP ${reponse.status}`);
  return reponse.text();
}

async function main() {
  const depuis = new Date(process.argv[2] ?? "2026-12-04T11:24:00+01:00");
  if (Number.isNaN(depuis.getTime())) {
    throw new Error(`date illisible : ${process.argv[2]} (exemple : 2026-12-04T11:24:00+01:00)`);
  }
  const plans = entrees(await lire(`${ANCIEN_SITE}/wp-sitemap.xml`)).map((plan) => plan.loc);
  const trouves = [];
  const disparus = [];
  for (const type of TYPES) {
    const plansDuType = plans.filter((loc) => type.plan.test(loc));
    // Without its sitemaps every file of the type would look removed from WordPress.
    if (plansDuType.length === 0) throw new Error(`aucun plan de site WordPress pour ${type.dossier}`);
    const ids = new Set();
    for (const plan of plansDuType) {
      const xml = await lire(plan);
      trouves.push(...changements(xml, type, depuis, (fichier) => existsSync(`${RACINE}/${fichier}`)));
      for (const { loc } of entrees(xml)) ids.add(idDe(loc, type));
    }
    disparus.push(
      ...absents(
        readdirSync(`${RACINE}/${type.dossier}`).map((nom) => `${type.dossier}/${nom}`),
        ids,
      ),
    );
  }
  const quand = depuis.toLocaleString("fr-FR", { timeZone: "Europe/Paris", dateStyle: "short", timeStyle: "short" });
  console.log(`Ancien site, articles et rendez-vous modifiés depuis le ${quand} : ${trouves.length}`);
  for (const { loc, lastmod, fichier, present } of trouves) {
    console.log(`  ${present ? "à comparer" : "à reprendre"}  ${lastmod}  ${loc}`);
    console.log(`      ${fichier}${present ? "" : " (absent)"}`);
  }
  console.log(
    `Fiches reprises de WordPress qui n’y sont plus (supprimées, dépubliées ou renommées) : ${disparus.length}`,
  );
  for (const fichier of disparus) console.log(`  à vérifier  ${fichier}`);
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch((erreur) => {
    console.error(`✗ ${erreur.message}`);
    process.exit(1);
  });
}
