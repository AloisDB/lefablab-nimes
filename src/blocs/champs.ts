// Fields of the page editor's blocks. Each helper returns a Puck field and tags it with what the site build checks
// (metadata.regle): a field is described once, and the editor's form and the check before publication follow it.
import { createElement } from "react";
import type { Field } from "@puckeditor/core";
import { jourValide } from "../lib/dates";
import { BALISES, LIEN_SUR } from "./riche";

export type Genre = "texte" | "riche" | "lien" | "image" | "date" | "choix" | "nombre" | "oui-non" | "liste";
type Regle = {
  regle: Genre;
  requis?: boolean;
  valeurs?: readonly (string | number | boolean)[];
  min?: number;
  max?: number;
};
export type Champ = Field & { metadata?: Regle };

/** How the editor draws the image field: set by the editor (src/editeur-pages), never used by the site build. */
let champImage:
  ((props: { value: string | undefined; onChange: (v: string) => void; label?: string }) => unknown) | null = null;
export function definirChampImage(render: typeof champImage): void {
  champImage = render;
}

/** Same for the link field, which the editor gives a list of the site's PDFs and an upload button. */
type RenduLien = (props: { value?: string; onChange: (v: string) => void; label: string; id: string }) => unknown;
let champLien: RenduLien | null = null;
export function definirChampLien(render: RenduLien): void {
  champLien = render;
}

/** Extensions of the rich text fields (their link, the cleaning of what is pasted): set by the editor, never used by
 *  the site build. */
type ExtensionsRiches = NonNullable<Extract<Field, { type: "richtext" }>["tiptap"]>["extensions"];
let extensionsRiches: ExtensionsRiches = [];
export function definirExtensionsRiches(extensions: ExtensionsRiches): void {
  extensionsRiches = extensions;
}

/** `enLigne: false`: changed in the side panel only, so the block receives the plain text (to test if it is empty). */
export const texte = (label: string, opts: { requis?: boolean; long?: boolean; enLigne?: boolean } = {}): Champ => ({
  type: opts.long ? "textarea" : "text",
  label,
  contentEditable: opts.enLigne ?? true,
  metadata: { regle: "texte", requis: opts.requis },
});

/** Bold, italics, links, lists, subheadings and quotes: nothing that changes the look of the site. */
export const riche = (label: string): Champ => ({
  type: "richtext",
  label,
  contentEditable: true,
  options: {
    heading: { levels: [2, 3] },
    code: false,
    codeBlock: false,
    horizontalRule: false,
    textAlign: false,
    // Puck's own link can only be configured, and its paste rule replaces the address of a pasted link by the one in
    // its words: the editor gives the fields its own link (LienRiche, src/editeur-pages/collage.ts) in the extensions.
    link: false,
  },
  // Read when the editor draws the field, once main.tsx has set them.
  get tiptap() {
    return { extensions: extensionsRiches };
  },
  metadata: { regle: "riche" },
});

/** `aide`: what to give, after the label (by default the three kinds of link accepted). */
export const lien = (label: string, opts: { requis?: boolean; aide?: string } = {}): Champ => {
  const libelle = `${label} (${opts.aide ?? "https://…, mailto:…, tel:… ou /page/"})`;
  return {
    type: "custom",
    label: libelle,
    render: (props: { value?: string; onChange: (v: string) => void; id: string }) =>
      (champLien ? champLien({ ...props, label: libelle }) : null) as never,
    metadata: { regle: "lien", requis: opts.requis },
  };
};

export const image = (label: string): Champ => ({
  type: "custom",
  label,
  render: (props) => (champImage ? champImage({ ...props, label }) : null) as never,
  metadata: { regle: "image" },
});

/** A day, stored "AAAA-MM-JJ", picked in the browser's calendar; empty when it is left out. */
export const date = (label: string): Champ => ({
  type: "custom",
  label,
  render: ({ value, onChange, id }: { value?: string; onChange: (v: string) => void; id: string }) =>
    createElement(
      "label",
      { className: "ed-date", htmlFor: id },
      label,
      createElement("input", {
        id,
        type: "date",
        value: value ?? "",
        onChange: (e: { target: { value: string } }) => onChange(e.target.value),
      }),
    ) as never,
  metadata: { regle: "date" },
});

export const choix = <T extends string>(
  label: string,
  options: readonly { label: string; value: T }[],
  opts: { requis?: boolean } = {},
): Champ => ({
  type: "select",
  label,
  options: [...options],
  metadata: { regle: "choix", valeurs: options.map((o) => o.value), requis: opts.requis },
});

export const nombre = (label: string, min: number, max: number): Champ => ({
  type: "number",
  label,
  min,
  max,
  metadata: { regle: "nombre", min, max },
});

export const ouiNon = (label: string): Champ => ({
  type: "radio",
  label,
  options: [
    { label: "Oui", value: true },
    { label: "Non", value: false },
  ],
  metadata: { regle: "oui-non" },
});

export const liste = (
  label: string,
  champs: Record<string, Champ>,
  opts: {
    min?: number;
    max?: number;
    resume?: (item: Record<string, unknown>) => string;
    nouveau?: Record<string, unknown>;
  } = {},
): Champ => ({
  type: "array",
  label,
  arrayFields: champs,
  min: opts.min,
  max: opts.max,
  defaultItemProps: opts.nouveau,
  getItemSummary: (item: Record<string, unknown>, i?: number) => opts.resume?.(item) || `Élément ${(i ?? 0) + 1}`,
  metadata: { regle: "liste", min: opts.min, max: opts.max },
});

/** Stored image values: an image uploaded in the editor, or one of the site's own photos (src/data/photos.ts). */
export const IMAGE_SURE =
  /^(medias\/[A-Za-z0-9][A-Za-z0-9._-]{0,199}\.(png|jpe?g|webp|avif|gif)|photos\/[a-z0-9-]{1,60})$/;
const BALISE = /<\s*\/?\s*([a-z0-9]+)((?:\s+[a-z-]+\s*=\s*"[^"]*")*)\s*\/?\s*>/gi;

/** Problems of one value against its field, in words an editor understands; [] when it is fine. */
export function verifier(valeur: unknown, champ: Champ, nom: string): string[] {
  const r = champ.metadata;
  if (!r) return [`champ « ${nom} » inconnu de l'éditeur`];
  const vide = valeur === undefined || valeur === null || valeur === "";
  if (vide) return r.requis ? [`« ${champ.label ?? nom} » est obligatoire`] : [];
  const libelle = `« ${champ.label ?? nom} »`;
  switch (r.regle) {
    case "texte":
      return typeof valeur === "string" ? [] : [`${libelle} doit être un texte`];
    case "riche": {
      if (typeof valeur !== "string") return [`${libelle} doit être un texte`];
      // Every "<" that opens a tag must be one of the allowed tags; plain "<" (5 < 10) is fine.
      const sansBalises = valeur.replace(BALISE, (tout, balise: string, attributs: string) =>
        (BALISES as readonly string[]).includes(balise.toLowerCase()) && attributsSurs(balise, attributs) ? "" : tout,
      );
      const reste = /<\s*(!|[/?]?\s*[a-z])/i.exec(sansBalises);
      return reste
        ? [
            `${libelle} : ${fautif(sansBalises.slice(reste.index))} n'est pas accepté (seuls le gras, l'italique, les liens https://, ` +
              "mailto:, tel: ou internes, les listes et les intertitres le sont)",
          ]
        : [];
    }
    case "lien":
      return typeof valeur === "string" && valeur === valeur.trim() && LIEN_SUR.test(valeur)
        ? []
        : [`${libelle} : un lien commence par https://, mailto:, tel: ou / (page du site), sans espace autour`];
    case "image":
      return typeof valeur === "string" && IMAGE_SURE.test(valeur) ? [] : [`${libelle} : image introuvable`];
    case "date":
      return typeof valeur === "string" && jourValide(valeur) ? [] : [`${libelle} : date attendue (jour, mois, année)`];
    case "choix":
      return r.valeurs?.includes(valeur as string) ? [] : [`${libelle} : valeur non prévue`];
    case "nombre":
      return typeof valeur === "number" && valeur >= (r.min ?? -Infinity) && valeur <= (r.max ?? Infinity)
        ? []
        : [`${libelle} : nombre entre ${r.min} et ${r.max} attendu`];
    case "oui-non":
      return typeof valeur === "boolean" ? [] : [`${libelle} : oui ou non attendu`];
    case "liste": {
      if (!Array.isArray(valeur)) return [`${libelle} doit être une liste`];
      if (valeur.length < (r.min ?? 0) || valeur.length > (r.max ?? Infinity)) {
        return [`${libelle} : entre ${r.min ?? 0} et ${r.max} éléments`];
      }
      const sous = (champ as { arrayFields: Record<string, Champ> }).arrayFields;
      return valeur.flatMap((item, i) =>
        item && typeof item === "object"
          ? verifierObjet(item as Record<string, unknown>, sous).map((e) => `${libelle}, élément ${i + 1} : ${e}`)
          : [`${libelle}, élément ${i + 1} illisible`],
      );
    }
  }
}

/** Attributes the editor writes, by tag (any value: /^/): a safe address on a link, and on a numbered list where it
 *  starts (typed "3. ") and how it counts (a, b, c or i, ii, iii in pasted lists). Same rule in depot.php. */
const ATTRIBUTS: Record<string, Record<string, RegExp>> = {
  a: { href: LIEN_SUR, rel: /^/, target: /^/, class: /^/, title: /^/ },
  ol: { start: /^-?\d{1,9}$/, type: /^[1aAiI]$/ },
};

function attributsSurs(balise: string, attributs: string): boolean {
  const permis = ATTRIBUTS[balise.toLowerCase()] ?? {};
  return [...attributs.matchAll(/([a-z-]+)\s*=\s*"([^"]*)"/gi)].every(
    ([, nom, valeur]) => Object.hasOwn(permis, nom.toLowerCase()) && permis[nom.toLowerCase()].test(valeur.trim()),
  );
}

/** The first refused piece of a rich text, as the editor can find it on the page: a link by its address. */
function fautif(reste: string): string {
  const court = (t: string) => (t.length > 60 ? `${t.slice(0, 60)}…` : t);
  const lien = /^<\s*a\s[^>]*?\bhref\s*=\s*"([^"]*)"/i.exec(reste);
  return lien ? `le lien « ${court(lien[1])} »` : `« ${court(reste)} »`;
}

/** Checks the props of a block (or of a list item) against its fields; unknown props are refused. */
export function verifierObjet(props: Record<string, unknown>, champs: Record<string, Champ>): string[] {
  const inconnus = Object.keys(props).filter((k) => k !== "id" && !(k in champs));
  return [
    ...inconnus.map((k) => `propriété « ${k} » inconnue`),
    ...Object.entries(champs).flatMap(([nom, champ]) => verifier(props[nom], champ, nom)),
  ];
}
