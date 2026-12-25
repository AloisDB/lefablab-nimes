// Shared data of the site (agenda, key figures, partners, photos) for the page editor's preview. Public data only:
// the same as the published pages show.
import type { APIRoute } from "astro";
import { donneesSite } from "../blocs/donnees-site";

export const GET: APIRoute = async () =>
  new Response(JSON.stringify(await donneesSite()), { headers: { "Content-Type": "application/json; charset=utf-8" } });
