// « Ajouter à mon agenda » of one session: /agenda/<id>.ics.
import type { APIRoute, GetStaticPaths } from "astro";
import { buildCalendar } from "../../lib/ics";
import { evenements, versIcs, type Evenement } from "../../data/collections";
import { SITE } from "../../data/site";

// Cancelled sessions too (STATUS:CANCELLED): the bureau cancels rather than deletes, and a link to the file must
// not break the publication then; the session's page no longer offers it.
export const getStaticPaths = (async () =>
  (await evenements()).map((e) => ({ params: { id: e.id }, props: { e } }))) satisfies GetStaticPaths;

export const GET: APIRoute = ({ props, site }) => {
  const e = props.e as Evenement;
  const corps = buildCalendar([versIcs(e, String(site ?? SITE.url))], { name: e.data.titre });
  return new Response(corps, { headers: { "Content-Type": "text/calendar; charset=utf-8" } });
};
