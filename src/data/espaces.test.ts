import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { expect, test } from "vitest";
import { ESPACES_ATELIER, SCHEMA_ESPACES } from "./espaces";

test("the bureau can add a space of its own, once, under a simple id", () => {
  const avec = (...ids: string[]) =>
    SCHEMA_ESPACES.safeParse({ espaces: [...ESPACES_ATELIER, ...ids.map((id) => ({ id, nom: "Essai" }))] }).success;
  expect(avec("essai")).toBe(true);
  for (const id of ["Bois !", "", "a b", "x".repeat(61)]) expect(avec(id), JSON.stringify(id)).toBe(false);
  expect(avec("essai", "essai")).toBe(false);
});

test("« Réserver » leads each space to its own place in the booking pages, under the same id", () => {
  const depart = fileURLToPath(new URL("../../editeur/lib/resa/depart.php", import.meta.url));
  const ids: string[] = JSON.parse(
    execFileSync("php", ["-r", 'echo json_encode(array_column((require $argv[1])["espaces"], "id"));', depart], {
      encoding: "utf8",
    }),
  );
  const reservables = ESPACES_ATELIER.filter((e) => e.lien);
  expect(reservables.map((e) => e.lien)).toEqual(reservables.map((e) => `/reserver/#${e.id}`));
  // Not each of them: a space the bureau adds is created in the bookings by the team, never in this list of the start.
  expect(reservables.some((e) => ids.includes(e.id))).toBe(true);
});
