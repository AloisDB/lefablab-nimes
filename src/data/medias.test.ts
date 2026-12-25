// The PDFs are served as they are, and the photos leave with the sources: none may say where it was taken.
import { readdirSync, readFileSync } from "node:fs";
import { inflateSync } from "node:zlib";
import { expect, test } from "vitest";

/** A position, as XMP text or as the pointer to EXIF's GPS block (tag 0x8825, one long), in either byte order. */
const POSITION = /GPSLatitude|\x88\x25\0\x04\0\0\0\x01|\x25\x88\x04\0\x01\0\0\0/;

/** The file, and for a PDF what its compressed streams hold. */
function contenu(fichier: string): string {
  const octets = readFileSync(fichier);
  const brut = octets.toString("latin1");
  const flux = fichier.endsWith(".pdf") ? [...brut.matchAll(/(?<!end)stream\r?\n/g)] : [];
  return [
    brut,
    ...flux.map((m) => {
      try {
        return inflateSync(octets.subarray(m.index + m[0].length)).toString("latin1");
      } catch {
        return ""; // not compressed this way: read above as it is
      }
    }),
  ].join("\n");
}

test("aucune photo ni aucun PDF ne dit où il a été pris", () => {
  const fichiers = ["contenu/medias", "src/assets/photos"].flatMap((d) => readdirSync(d).map((f) => `${d}/${f}`));
  expect(fichiers.length).toBeGreaterThan(20);
  expect(fichiers.filter((f) => POSITION.test(contenu(f)))).toEqual([]);
});
