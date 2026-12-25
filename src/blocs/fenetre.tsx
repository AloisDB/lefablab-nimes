// Announcement window: opens over the page on arrival (once per visit), closes with its button, Échap or a click outside.
import {
  Boutons,
  Photo,
  Riche,
  resume,
  champsBouton,
  STYLES_BOUTON,
  type Bouton,
  type Texte,
  type Bloc,
} from "./communs";
import { choix, date, image, liste, riche, texte } from "./champs";
import { joursAvant } from "../lib/dates";

// The window is a small card: a plain or outlined button, no bare link.
const boutonFenetre = {
  ...champsBouton,
  style: choix(
    "Style",
    STYLES_BOUTON.filter((s) => s.value !== "discret"),
  ),
};

export const Fenetre: Bloc<{
  titre: Texte;
  texte: unknown;
  boutons: Bouton[];
  photo?: string;
  alt: string;
  jusqua?: string;
}> = {
  label: "Fenêtre d'annonce (s'ouvre à l'arrivée sur la page)",
  fields: {
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte"),
    boutons: liste("Boutons", boutonFenetre, {
      max: 2,
      resume: resume("texte"),
      nouveau: { texte: "En savoir plus", lien: "/", style: "principal" },
    }),
    photo: image("Photo"),
    alt: texte("Description de la photo (pour les lecteurs d'écran)"),
    jusqua: date("Afficher jusqu'au (inclus ; vide : sans date de fin)"),
  },
  defaultProps: { titre: "Annonce", texte: "", boutons: [], alt: "", jusqua: "" },
  render: ({ id, titre, texte: corps, boutons, photo, alt, jusqua, puck }) => {
    // Past its last day, the site leaves it out (the nightly build); the browser covers the hours before that build.
    if (!puck.isEditing && jusqua && joursAvant(jusqua, new Date()) < 0) return null;
    // Lazy: the photo of a window that stays closed (already seen, past) is never downloaded.
    const contenu = (
      <>
        <Photo
          image={photo ? puck.metadata.images[photo] : undefined}
          alt={alt}
          sizes="(max-width: 640px) 92vw, 560px"
          className="b-fenetre__photo"
        />
        <div className="b-fenetre__corps">
          <p className="surtitre">À la une</p>
          <h2 id={`${id}-titre`}>{titre}</h2>
          <Riche valeur={corps} />
          <Boutons boutons={boutons} />
        </div>
      </>
    );
    // In the editor the window is drawn in place, so it can be changed like any block.
    if (puck.isEditing)
      return (
        <section className="b-fenetre b-fenetre--edition" aria-labelledby={`${id}-titre`}>
          {contenu}
        </section>
      );
    return (
      <dialog className="b-fenetre" aria-labelledby={`${id}-titre`} data-fenetre={id} data-jusqua={jusqua || undefined}>
        <form method="dialog" className="b-fenetre__fermer">
          <button type="submit" aria-label="Fermer l'annonce">
            ×
          </button>
        </form>
        {contenu}
      </dialog>
    );
  },
};
