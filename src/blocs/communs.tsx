// Pieces shared by the blocks: rich text, photo, buttons, bounded backgrounds, headings, and the context every
// block receives. The choices left to editors are bounded (docs/conception.md §4): four backgrounds, fixed image
// ratios, three button styles; never a free colour or size.
import type { ReactNode } from "react";
import type { Donnees, ImageRef } from "./donnees";
import { texteRiche } from "./riche";
import { choix, lien, liste, texte, type Champ } from "./champs";

/** What Puck hands every block besides its fields; the site build hands the same (src/blocs/rendu.tsx). */
export interface Contexte {
  id: string;
  puck: { metadata: Donnees; isEditing: boolean };
}

/** A block: its fields (checked again at build time), its starting values, and how it draws. Puck adds the id. */
export interface Bloc<P> {
  label: string;
  fields: { [K in keyof P]-?: Champ };
  defaultProps: P;
  render: (props: P & Contexte) => ReactNode;
  /** Editor only: run by Puck after every change, before it is applied, to keep the props consistent. */
  resolveData?: (data: { props: P & { id: string } }) => { props: Partial<P> };
  /** Editor only: the fields drawn from the props (labels naming the block's own items). */
  resolveFields?: (data: { props: P }, params: { fields: { [K in keyof P]-?: Champ } }) => { [K in keyof P]-?: Champ };
}

/** A text field: a string on the site, an inline-editable node in the editor. */
export type Texte = ReactNode;

/** Plain text of a field, to test whether it is empty (inline fields are nodes in the editor). */
export const rempli = (t: unknown): boolean => (typeof t === "string" ? t.trim() !== "" : !!t);

/** Rich text: stored HTML on the site, filtered here; the editor's own inline editor while editing. */
export function Riche({ valeur, className }: { valeur: unknown; className?: string }) {
  if (typeof valeur === "string") {
    const html = texteRiche(valeur);
    return html ? <div className={`riche ${className ?? ""}`} dangerouslySetInnerHTML={{ __html: html }} /> : null;
  }
  return valeur ? <div className={`riche ${className ?? ""}`}>{valeur as ReactNode}</div> : null;
}

/** An image at its block's fixed ratio (set by the CSS of its frame); `prioritaire` (default: `eager`) fetches it first. */
export function Photo({
  image,
  alt,
  sizes,
  className,
  eager,
  prioritaire = eager,
}: {
  image?: ImageRef;
  alt: string;
  sizes: string;
  className?: string;
  eager?: boolean;
  prioritaire?: boolean;
}) {
  if (!image) return null;
  return (
    <img
      src={image.src}
      srcSet={image.srcset}
      sizes={image.srcset ? sizes : undefined}
      width={image.width}
      height={image.height}
      alt={alt}
      loading={eager ? "eager" : "lazy"}
      fetchPriority={prioritaire ? "high" : undefined}
      decoding="async"
      className={className}
    />
  );
}

// ---------- Backgrounds ----------

export type Fond = "papier" | "sable" | "lilas" | "violet-nuit";
export const FONDS = [
  { label: "Papier (clair)", value: "papier" },
  { label: "Sable", value: "sable" },
  { label: "Lilas", value: "lilas" },
  { label: "Violet nuit (sombre)", value: "violet-nuit" },
] as const;
export const champFond = (label = "Fond") => choix(label, FONDS);

/** A full-width band on one of the four backgrounds, labelled by its title. */
export function Bande({
  id,
  fond,
  className = "",
  serree,
  titre = true,
  children,
}: {
  id: string;
  fond: Fond;
  className?: string;
  serree?: boolean;
  titre?: boolean;
  children: ReactNode;
}) {
  return (
    <section
      className={`bande${serree ? " bande--serree" : ""} fond-${fond} ${className}`.trim()}
      aria-labelledby={titre ? `${id}-titre` : undefined}
    >
      {children}
    </section>
  );
}

/** Heading of a band: mono kicker, title, optional lead and action on the right. */
export function Tete({
  id,
  surtitre,
  titre,
  chapo,
  action,
  niveau = 2,
}: {
  id: string;
  surtitre?: Texte;
  titre: Texte;
  chapo?: Texte;
  action?: ReactNode;
  niveau?: 1 | 2;
}) {
  const H = niveau === 1 ? "h1" : "h2";
  return (
    <div className={`tete${action ? " tete--ligne" : ""}`}>
      {rempli(surtitre) ? <p className="surtitre">{surtitre}</p> : null}
      <H id={`${id}-titre`}>{titre}</H>
      {rempli(chapo) ? <p className="chapo">{chapo}</p> : null}
      {action ? <div className="tete__action">{action}</div> : null}
    </div>
  );
}

// ---------- Buttons ----------

export type StyleBouton = "principal" | "secondaire" | "discret";
export interface Bouton {
  texte: Texte;
  lien: string;
  style: StyleBouton;
}

export const STYLES_BOUTON = [
  { label: "Principal (violet plein)", value: "principal" },
  { label: "Secondaire (contour)", value: "secondaire" },
  { label: "Discret (lien souligné)", value: "discret" },
] as const;

export const champsBouton = {
  texte: texte("Texte du bouton", { requis: true }),
  lien: lien("Lien", { requis: true }),
  style: choix("Style", STYLES_BOUTON),
};

/** List of buttons, `max` at most. */
export const boutons = (label: string, max = 2, style: StyleBouton = "principal"): Champ =>
  liste(label, champsBouton, { max, resume: resume("texte"), nouveau: { texte: "En savoir plus", lien: "/", style } });

export function Boutons({ boutons, className = "actions" }: { boutons?: Bouton[]; className?: string }) {
  if (!boutons?.length) return null;
  return (
    <div className={className}>
      {boutons.map((b, i) => (
        <a
          key={i}
          className={`btn btn--${b.style}`}
          href={b.lien}
          rel={/^https?:/.test(b.lien) ? "noopener" : undefined}
        >
          {b.texte}
        </a>
      ))}
    </div>
  );
}

/** Summary of a list item in the editor's side panel. */
export const resume = (cle: string) => (item: Record<string, unknown>) =>
  typeof item[cle] === "string" ? (item[cle] as string) : "";

/** Shown in the editor where a block draws from data that is still empty; nothing on the site. */
export function Vide({ puck, texte: message }: { puck: Contexte["puck"]; texte: string }) {
  return puck.isEditing && message ? <p className="b-vide">{message}</p> : null;
}
