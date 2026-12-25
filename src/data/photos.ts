// Images: photos owned by the code (src/assets/photos, real photos published by the FabLab on lefablab.fr) and
// images managed in the online editor (contenu/medias: machine photos, partner logos, news pictures).
import type { ImageMetadata } from "astro";
import decoupeLaserTete from "../assets/photos/decoupe-laser-tete.jpg";
import cncCrocodile from "../assets/photos/cnc-crocodile.jpg";
import stagePlancheADecouper from "../assets/photos/stage-planche-a-decouper.jpg";

/** Built-in photos, offered to the page editor as "photos/<clé>". */
export const PHOTOS: Record<string, ImageMetadata> = {
  // Head of the 160 W laser cutter (lefablab.fr, 2019).
  "decoupe-laser-tete": decoupeLaserTete,
  // Wooden crocodile milled on the large CNC router (lefablab.fr, 2021).
  "cnc-crocodile": cncCrocodile,
  // Participants of the cutting-board woodworking course with their boards (lefablab.fr, November 2026).
  "stage-planche-a-decouper": stagePlancheADecouper,
};

const medias = import.meta.glob<ImageMetadata>("../../contenu/medias/*.{png,jpg,jpeg,webp,avif,gif}", {
  eager: true,
  import: "default",
});
/** Every uploaded image by file name. */
export const parNom = new Map(Object.entries(medias).map(([chemin, image]) => [chemin.split("/").pop(), image]));

/** Image picked in the editor ("medias/photo.jpg"); undefined when the field is empty or the file is gone. */
export function media(ref: string | undefined): ImageMetadata | undefined {
  return ref ? parNom.get(ref.split("/").pop()) : undefined;
}
