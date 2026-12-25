// Bands: photo and text, call to action, three measured steps, key figures, a PDF document.
import {
  Bande,
  Boutons,
  boutons,
  champFond,
  Photo,
  Riche,
  resume,
  rempli,
  Tete,
  Vide,
  type Bouton,
  type Bloc,
  type Fond,
  type Texte,
} from "./communs";
import { choix, image, lien, liste, riche, texte } from "./champs";
import { Cote } from "../components/ui/Cote";

export const BandePhoto: Bloc<{
  surtitre: Texte;
  titre: Texte;
  texte: unknown;
  boutons: Bouton[];
  photo?: string;
  alt: string;
  cote: string;
  cotePhoto: "gauche" | "droite";
  fond: Fond;
}> = {
  label: "Bande avec photo (format 4:3)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte"),
    boutons: boutons("Boutons"),
    photo: image("Photo (format 4:3)"),
    alt: texte("Description de la photo (pour les lecteurs d'écran)", { enLigne: false }),
    cote: texte("Cote sous la photo : une vraie mesure ou donnée (facultatif)", { enLigne: false }),
    cotePhoto: choix("Photo", [
      { label: "À gauche", value: "gauche" },
      { label: "À droite", value: "droite" },
    ]),
    fond: champFond(),
  },
  defaultProps: {
    surtitre: "",
    titre: "Titre",
    texte: "",
    boutons: [],
    alt: "",
    cote: "",
    cotePhoto: "gauche",
    fond: "papier",
  },
  render: ({ id, surtitre, titre, texte: corps, boutons: liens, photo, alt, cote, cotePhoto, fond, puck }) => {
    const img = photo ? puck.metadata.images[photo] : undefined;
    return (
      <Bande id={id} fond={fond}>
        <div className={`wrap b-photo b-photo--${cotePhoto}`}>
          <figure className="b-photo__figure" data-reveal>
            <div className="cadre cadre--4-3">
              {img ? (
                <Photo image={img} alt={alt} sizes="(max-width: 899px) 92vw, 46vw" />
              ) : (
                <Vide puck={puck} texte="Choisissez une photo." />
              )}
            </div>
            {cote ? <Cote valeur={cote} /> : null}
          </figure>
          <div className="b-photo__texte" data-reveal>
            <Tete id={id} surtitre={surtitre} titre={titre} />
            <Riche valeur={corps} />
            <Boutons boutons={liens} />
          </div>
        </div>
      </Bande>
    );
  },
};

export const BandeBouton: Bloc<{ titre: Texte; texte: unknown; boutons: Bouton[]; fond: Fond }> = {
  label: "Bande d'appel avec boutons",
  fields: {
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte"),
    boutons: boutons("Boutons"),
    fond: champFond(),
  },
  defaultProps: { titre: "Titre", texte: "", boutons: [], fond: "violet-nuit" },
  render: ({ id, titre, texte: corps, boutons: liens, fond }) => (
    <Bande id={id} fond={fond} serree>
      <div className="wrap b-appel" data-reveal>
        <div>
          <h2 id={`${id}-titre`}>{titre}</h2>
          <Riche valeur={corps} />
        </div>
        <Boutons boutons={liens} className="actions b-appel__actions" />
      </div>
    </Bande>
  ),
};

interface Etape {
  titre: Texte;
  texte: Texte;
  cote: string;
}

/** « Comment ça marche » in measured steps: each step carries a dimension line with a real value. */
export const Etapes: Bloc<{ surtitre: Texte; titre: Texte; etapes: Etape[]; boutons: Bouton[]; fond: Fond }> = {
  label: "Étapes cotées (comment ça marche)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    etapes: liste(
      "Étapes",
      {
        titre: texte("Titre de l'étape", { requis: true }),
        texte: texte("Texte", { long: true }),
        cote: texte("Cote : une vraie donnée (prix, durée, horaire…)", { enLigne: false }),
      },
      { min: 2, max: 5, resume: resume("titre"), nouveau: { titre: "Étape", texte: "", cote: "" } },
    ),
    boutons: boutons("Boutons"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Comment ça marche", etapes: [], boutons: [], fond: "sable" },
  render: ({ id, surtitre, titre, etapes, boutons: liens, fond }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <ol className={`b-etapes b-etapes--${etapes.length}`} role="list">
          {etapes.map((e, i) => (
            <li key={i} className="b-etape" data-reveal>
              <span className="b-etape__num" aria-hidden="true">
                {i + 1}
              </span>
              <h3>{e.titre}</h3>
              {rempli(e.texte) ? <p>{e.texte}</p> : null}
              {e.cote ? <Cote valeur={e.cote} className="b-etape__cote" /> : null}
            </li>
          ))}
        </ol>
        <Boutons boutons={liens} />
      </div>
    </Bande>
  ),
};

export const Chiffres: Bloc<{ surtitre: Texte; titre: Texte; fond: Fond }> = {
  label: "Chiffres clés (réglages de l'association)",
  fields: { surtitre: texte("Surtitre"), titre: texte("Titre", { requis: true }), fond: champFond() },
  defaultProps: { surtitre: "", titre: "Le FabLab en chiffres", fond: "violet-nuit" },
  render: ({ id, surtitre, titre, fond, puck }) => {
    const chiffres = puck.metadata.chiffres;
    if (!chiffres.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} />
          <Vide puck={puck} texte={chiffres.length ? "" : "Aucun chiffre dans les réglages de l'association."} />
          <dl className="b-chiffres">
            {chiffres.map((c) => (
              <div key={c.libelle} data-reveal>
                <dt>{c.libelle}</dt>
                <dd>
                  <span className="b-chiffres__valeur">{c.valeur}</span>
                  {c.periode ? <span className="mono b-chiffres__periode">{c.periode}</span> : null}
                </dd>
              </div>
            ))}
          </dl>
        </div>
      </Bande>
    );
  },
};

/** A PDF of the site, opened in the browser's viewer in the same tab (docs/conception.md §3.6). */
export const DocumentPdf: Bloc<{ titre: Texte; description: Texte; fichier: string; bouton: Texte; fond: Fond }> = {
  label: "Document PDF (s'ouvre dans le navigateur)",
  fields: {
    titre: texte("Titre du document", { requis: true }),
    description: texte("Description", { long: true }),
    fichier: lien("PDF", { requis: true, aide: "choisir dans la liste ou envoyer un fichier" }),
    bouton: texte("Texte du bouton", { requis: true }),
    fond: champFond(),
  },
  defaultProps: { titre: "Document", description: "", fichier: "", bouton: "Lire le PDF", fond: "papier" },
  render: ({ id, titre, description, fichier, bouton, fond }) => (
    <Bande id={id} fond={fond} serree>
      <div className="wrap">
        <article className="b-pdf piece" data-reveal>
          <span className="b-pdf__icone mono" aria-hidden="true">
            PDF
          </span>
          <div className="b-pdf__texte">
            <h2 id={`${id}-titre`}>{titre}</h2>
            {rempli(description) ? <p>{description}</p> : null}
          </div>
          {fichier ? (
            <a className="btn" href={fichier}>
              {bouton}
            </a>
          ) : null}
        </article>
      </div>
    </Bande>
  ),
};
