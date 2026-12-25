// Site side of the page editor: checks a stored page (contenu/pages/*.json) and draws its blocks with the site's data.
import { Fragment, type ReactNode } from "react";
import type { Champ } from "./champs";
import { verifierObjet } from "./champs";
import { BLOCS, type NomBloc } from "./config";
import type { Donnees } from "./donnees";

export interface BlocStocke {
  type: NomBloc;
  props: Record<string, unknown> & { id: string };
}
export interface PageStockee {
  root: { props?: Record<string, unknown> };
  content: BlocStocke[];
}

const ID_SUR = /^[A-Za-z0-9_-]{1,80}$/;

/** The page if it is sound; otherwise an error listing every problem, so the build stops before anything goes online. */
export function pageValide(brut: unknown, fichier: string): PageStockee {
  const erreurs: string[] = [];
  const page = brut as Partial<PageStockee> & { zones?: Record<string, unknown[]> };
  if (!page || typeof page !== "object" || !Array.isArray(page.content)) {
    throw new Error(`Contenu invalide dans ${fichier} : la page n'a pas de liste de blocs.`);
  }
  if (page.zones && Object.values(page.zones).some((z) => Array.isArray(z) && z.length)) {
    erreurs.push("blocs imbriqués non prévus");
  }
  const ids = new Set<string>();
  page.content.forEach((bloc, i) => {
    const ou = `bloc ${i + 1}`;
    if (!bloc || typeof bloc !== "object" || !(bloc.type in BLOCS)) {
      erreurs.push(`${ou} : type de bloc inconnu (${String(bloc?.type)})`);
      return;
    }
    const props = (bloc.props ?? {}) as Record<string, unknown>;
    const id = props.id;
    if (typeof id !== "string" || !ID_SUR.test(id) || ids.has(id))
      erreurs.push(`${ou} (${bloc.type}) : identifiant manquant ou en double`);
    else ids.add(id);
    const champs = BLOCS[bloc.type].fields as Record<string, Champ>;
    erreurs.push(...verifierObjet(props, champs).map((e) => `${ou} (${BLOCS[bloc.type].label}) : ${e}`));
  });
  if (erreurs.length) throw new Error(`Contenu invalide dans ${fichier} :\n- ${erreurs.join("\n- ")}`);
  return { root: page.root ?? {}, content: page.content };
}

/** Internal links of a value: link fields ("/agenda/") and links inside rich text (href="/agenda/"). */
function liensDe(valeur: unknown): string[] {
  if (typeof valeur === "string") {
    if (/^\/(?!\/)\S*$/.test(valeur)) return [valeur];
    return [...valeur.matchAll(/href="(\/(?!\/)[^"]*)"/g)].map((m) => m[1]);
  }
  if (Array.isArray(valeur)) return valeur.flatMap(liensDe);
  if (valeur && typeof valeur === "object") return Object.values(valeur).flatMap(liensDe);
  return [];
}

/**
 * Links of a page that lead to no page of the site, checked in the editor before publishing (the build checks
 * them all again). Files (a dot in the last segment), the editor (/admin/) and the booking pages (/reserver/) are left to
 * the build; no addresses, no check.
 */
export function liensInconnus(page: PageStockee, adresses: string[]): string[] {
  if (adresses.length === 0) return [];
  const connues = new Set(adresses);
  return page.content.flatMap((bloc, i) =>
    [...new Set(liensDe(bloc.props))].flatMap((lien) => {
      const chemin = lien.split(/[?#]/)[0];
      if (connues.has(chemin) || /\.[a-z0-9]+$/i.test(chemin) || /^\/(admin|reserver)(\/|$)/.test(chemin)) return [];
      const conseil = connues.has(`${chemin}/`) ? ` (écrire « ${chemin}/ »)` : "";
      return [
        `bloc ${i + 1} (${BLOCS[bloc.type].label}) : le lien « ${lien} » ne mène à aucune page du site${conseil}`,
      ];
    }),
  );
}

/** Draws the blocks of a checked page, exactly as the editor shows them. */
export function Page({ page, donnees }: { page: PageStockee; donnees: Donnees }): ReactNode {
  return page.content.map((bloc) => {
    const render = BLOCS[bloc.type].render as unknown as (props: Record<string, unknown>) => ReactNode;
    return (
      <Fragment key={bloc.props.id}>
        {render({ ...bloc.props, puck: { metadata: donnees, isEditing: false } })}
      </Fragment>
    );
  });
}
