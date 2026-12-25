// Blocks of the home page: the first screen (title, the four verbs, a mosaic of annotated photos) and the doors by
// audience laid out as a bento. Sizes and positions are fixed by the design; editors choose words, links and photos.
import { Boutons, boutons, Photo, resume, rempli, Tete, Vide, type Bouton, type Bloc, type Texte } from "./communs";
import { image, lien, liste, texte } from "./champs";
import { Cote } from "../components/ui/Cote";

interface Verbe {
  verbe: Texte;
  detail: Texte;
}

interface PhotoAnnotee {
  photo?: string;
  alt: string;
  legende: string;
  cote: string;
}

export const PremierEcran: Bloc<{
  surtitre: Texte;
  titre: Texte;
  accroche: Texte;
  verbes: Verbe[];
  boutons: Bouton[];
  photos: PhotoAnnotee[];
}> = {
  label: "Premier écran (accueil)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre de la page", { requis: true }),
    accroche: texte("Accroche", { long: true }),
    verbes: liste(
      "Verbes (quatre au plus)",
      { verbe: texte("Verbe", { requis: true }), detail: texte("Précision (petit texte)") },
      { max: 4, resume: resume("verbe"), nouveau: { verbe: "Verbe", detail: "" } },
    ),
    boutons: boutons("Boutons"),
    photos: liste(
      "Photos (une grande puis deux petites)",
      {
        photo: image("Photo"),
        alt: texte("Description de la photo (pour les lecteurs d'écran)", { enLigne: false }),
        legende: texte("Étiquette sur la photo (facultatif)", { enLigne: false }),
        cote: texte("Cote : une vraie mesure ou donnée (facultatif)", { enLigne: false }),
      },
      { min: 1, max: 3, resume: resume("legende"), nouveau: { alt: "", legende: "", cote: "" } },
    ),
  },
  defaultProps: { surtitre: "", titre: "Titre", accroche: "", verbes: [], boutons: [], photos: [] },
  render: ({ id, surtitre, titre, accroche, verbes, boutons: liens, photos, puck }) => (
    <section className="premier" aria-labelledby={`${id}-titre`}>
      <div className="wrap premier__grille">
        <div className="premier__texte">
          {rempli(surtitre) ? <p className="surtitre">{surtitre}</p> : null}
          <h1 id={`${id}-titre`} className="premier__titre">
            {titre}
          </h1>
          {rempli(accroche) ? <p className="premier__accroche">{accroche}</p> : null}
          <Boutons boutons={liens} />
        </div>
        <div className={`premier__mosaique premier__mosaique--${photos.length}`}>
          {photos.map((p, i) => {
            const img = p.photo ? puck.metadata.images[p.photo] : undefined;
            return (
              <figure key={i} className={`premier__photo premier__photo--${i + 1}`}>
                <div className="cadre">
                  {img ? (
                    <Photo
                      image={img}
                      alt={p.alt}
                      sizes={i === 0 ? "(max-width: 959px) 92vw, 34vw" : "(max-width: 959px) 46vw, 18vw"}
                      eager
                      prioritaire={i === 0}
                    />
                  ) : (
                    <Vide puck={puck} texte="Choisissez une photo." />
                  )}
                  {p.legende ? <span className="premier__legende mono">{p.legende}</span> : null}
                </div>
                {p.cote ? <Cote valeur={p.cote} vertical={i === 0} className="premier__cote" /> : null}
              </figure>
            );
          })}
        </div>
      </div>
      {verbes.length ? (
        <div className="wrap">
          <ul className="premier__verbes" role="list">
            {verbes.map((v, i) => (
              <li key={i}>
                <span className="premier__verbe">{v.verbe}</span>
                {rempli(v.detail) ? <span className="premier__detail mono">{v.detail}</span> : null}
              </li>
            ))}
          </ul>
        </div>
      ) : null}
    </section>
  ),
};

interface Porte {
  titre: Texte;
  texte: Texte;
  lien: string;
  lienTexte: Texte;
  cote: string;
  photo?: string;
  alt: string;
}

/** Doors by audience: four places to start, of different sizes (the first is the largest and may hold a photo). */
export const Portes: Bloc<{ surtitre: Texte; titre: Texte; portes: Porte[] }> = {
  label: "Portes par public (bento)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    portes: liste(
      "Portes (la première est la plus grande)",
      {
        titre: texte("Titre", { requis: true }),
        texte: texte("Texte", { long: true }),
        lien: lien("Lien", { requis: true }),
        lienTexte: texte("Texte du lien", { requis: true }),
        cote: texte("Cote : une vraie donnée (horaire, prix…) (facultatif)", { enLigne: false }),
        photo: image("Photo (première porte seulement)"),
        alt: texte("Description de la photo", { enLigne: false }),
      },
      {
        min: 2,
        max: 4,
        resume: resume("titre"),
        nouveau: { titre: "Public", texte: "", lien: "/", lienTexte: "En savoir plus", cote: "", alt: "" },
      },
    ),
  },
  defaultProps: { surtitre: "", titre: "Par où commencer ?", portes: [] },
  render: ({ id, surtitre, titre, portes, puck }) => (
    <section className="bande fond-papier portes" aria-labelledby={`${id}-titre`}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <ul className={`portes__grille portes__grille--${portes.length}`} role="list">
          {portes.map((p, i) => {
            const img = i === 0 && p.photo ? puck.metadata.images[p.photo] : undefined;
            return (
              <li key={i} className={`porte porte--${i + 1} piece carte-lien${img ? " porte--photo" : ""}`} data-reveal>
                {img ? (
                  <div className="porte__photo">
                    <Photo image={img} alt={p.alt} sizes="(max-width: 860px) 92vw, 50vw" />
                  </div>
                ) : null}
                <div className="porte__corps">
                  <h3 className="porte__titre">{p.titre}</h3>
                  {rempli(p.texte) ? <p>{p.texte}</p> : null}
                  {p.cote ? <Cote valeur={p.cote} /> : null}
                  <a className="carte-lien__lien lien-fleche porte__lien" href={p.lien}>
                    {p.lienTexte}
                  </a>
                </div>
              </li>
            );
          })}
        </ul>
      </div>
    </section>
  ),
};
