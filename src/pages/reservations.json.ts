// What the booking pages (/reserver/) read from the site: the sessions registered with an account and the closures.
// Public data only, already shown in the agenda and the opening hours.
import type { APIRoute } from "astro";
import { evenements } from "../data/collections";
import { FERMETURES } from "../data/site";
import { donneesReservations } from "../lib/reservations";

export const GET: APIRoute = async () =>
  new Response(JSON.stringify(donneesReservations(await evenements(), FERMETURES, new Date())), {
    headers: { "Content-Type": "application/json; charset=utf-8" },
  });
