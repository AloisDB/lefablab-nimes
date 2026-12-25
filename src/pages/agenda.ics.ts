// Calendar subscription (webcal://lefablab.fr/agenda.ics): every session not cancelled, from 60 days ago onwards.
import type { APIRoute } from "astro";
import { buildCalendar } from "../lib/ics";
import { joursAvant } from "../lib/dates";
import { evenements, versIcs } from "../data/collections";
import { SITE } from "../data/site";

export const GET: APIRoute = async ({ site }) => {
  const maintenant = new Date();
  const liste = (await evenements()).filter(
    (e) => e.data.statut !== "annule" && joursAvant(e.data.date, maintenant) >= -60,
  );
  const corps = buildCalendar(
    liste.map((e) => versIcs(e, String(site ?? SITE.url))),
    { name: `${SITE.nom} · agenda` },
  );
  return new Response(corps, { headers: { "Content-Type": "text/calendar; charset=utf-8" } });
};
