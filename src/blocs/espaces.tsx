// Blocks of the specification of December 2026: the slideshow of the news, the two-column rows that lead to each
// space of the FabLab, the activity cards (who, what, when, where, how, how much) and the timeline.
import { Bande, boutons, Boutons, champFond, Photo, resume, rempli, Tete, Vide } from "./communs";
import type { Bloc, Bouton, Fond, Texte } from "./communs";
import { choix, image, lien, liste, nombre, ouiNon, texte } from "./champs";
import type { ActualiteResume } from "./donnees";
import { Etiquette } from "../components/ui/Etiquette";

// ---------- Slideshow of the news ----------

function Diapo({ a }: { a: ActualiteResume }) {
  return (
    <li className={`diapo carte-lien${a.photo ? "" : " diapo--sans-photo traits"}`} data-diapo="">
      {a.photo ? (
        <div className="diapo__photo">
          <Photo image={a.photo} alt={a.alt ?? ""} sizes="(max-width: 860px) 92vw, 55vw" />
        </div>
      ) : null}
      <div className="diapo__corps">
        <p className="actu__meta">
          <Etiquette fond="jaune">{a.categorieLabel}</Etiquette>
          <time className="mono" dateTime={a.date}>
            {a.dateTexte}
          </time>
        </p>
        <h3 className="diapo__titre">
          <a className="carte-lien__lien" href={`/le-blog/${a.id}/`}>
            {a.titre}
          </a>
        </h3>
        <p>{a.resume}</p>
      </div>
    </li>
  );
}

/** A strip one swipes; the two buttons are switched on by the browser (src/blocs/scripts-espaces.ts). No autoplay. */
export const Diaporama: Bloc<{ surtitre: Texte; titre: Texte; nombre: number; bouton: Bouton[]; fond: Fond }> = {
  label: "Diaporama des actualités",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    nombre: nombre("Nombre d'actualités (celles « À la une » d'abord)", 2, 8),
    bouton: boutons("Bouton", 1, "secondaire"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Actualités", nombre: 5, bouton: [], fond: "papier" },
  render: ({ id, surtitre, titre, nombre: n, bouton, fond, puck }) => {
    const toutes = puck.metadata.actualites;
    const liste = [...toutes.filter((a) => a.aLaUne), ...toutes.filter((a) => !a.aLaUne)].slice(0, n);
    if (!liste.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond} serree>
        <div className="wrap" data-diaporama="">
          <Tete
            id={id}
            surtitre={surtitre}
            titre={titre}
            action={
              <div className="diaporama__commandes">
                <span className="diaporama__boutons" hidden data-diaporama-boutons="">
                  <button type="button" className="btn btn--secondaire btn--rond" data-pas="-1">
                    <span aria-hidden="true">←</span>
                    <span className="visually-hidden">Actualité précédente</span>
                  </button>
                  <button type="button" className="btn btn--secondaire btn--rond" data-pas="1">
                    <span aria-hidden="true">→</span>
                    <span className="visually-hidden">Actualité suivante</span>
                  </button>
                </span>
                <Boutons boutons={bouton} />
              </div>
            }
          />
          <Vide puck={puck} texte={liste.length ? "" : "Aucune actualité pour l'instant."} />
          <ul className="diaporama" role="list" data-diaporama-piste="">
            {liste.map((a) => (
              <Diapo key={a.id} a={a} />
            ))}
          </ul>
        </div>
      </Bande>
    );
  },
};

// ---------- Rows that lead to the spaces ----------

interface Rubrique {
  titre: Texte;
  texte: Texte;
  largeur: "moitie" | "entiere";
  couleur: "violet" | "sable" | "lilas" | "bleu-ciel" | "jaune" | "papier";
  photo?: string;
  alt: string;
  boutons: Bouton[];
}

const LARGEURS = [
  { label: "Une colonne sur deux", value: "moitie" },
  { label: "Toute la ligne", value: "entiere" },
] as const;
const COULEURS = [
  { label: "Violet", value: "violet" },
  { label: "Beige", value: "sable" },
  { label: "Lilas", value: "lilas" },
  { label: "Bleu clair", value: "bleu-ciel" },
  { label: "Jaune", value: "jaune" },
  { label: "Papier", value: "papier" },
] as const;

export const Rubriques: Bloc<{ surtitre: Texte; titre: Texte; chapo: Texte; rubriques: Rubrique[] }> = {
  label: "Rubriques en lignes et colonnes",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    chapo: texte("Introduction", { long: true }),
    rubriques: liste(
      "Rubriques",
      {
        titre: texte("Titre", { requis: true }),
        texte: texte("Texte", { long: true }),
        largeur: choix("Largeur", LARGEURS),
        couleur: choix("Couleur", COULEURS),
        photo: image("Photo (facultative)"),
        alt: texte("Description de la photo", { enLigne: false }),
        boutons: boutons("Boutons"),
      },
      {
        min: 1,
        max: 10,
        resume: resume("titre"),
        nouveau: { titre: "Rubrique", texte: "", largeur: "moitie", couleur: "sable", alt: "", boutons: [] },
      },
    ),
  },
  defaultProps: { surtitre: "", titre: "Les espaces du FabLab", chapo: "", rubriques: [] },
  render: ({ id, surtitre, titre, chapo, rubriques, puck }) => (
    <Bande id={id} fond="papier">
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} chapo={chapo} />
        <ul className="rubriques" role="list">
          {rubriques.map((r, i) => {
            const img = r.photo ? puck.metadata.images[r.photo] : undefined;
            return (
              <li
                key={i}
                className={`rubrique rubrique--${r.largeur} rubrique--${r.couleur}${r.couleur === "violet" ? " fond-violet-nuit" : ""}${img ? " rubrique--photo" : r.couleur === "violet" ? " traits" : ""}`}
              >
                {img ? (
                  <div className="rubrique__photo">
                    <Photo image={img} alt={r.alt} sizes="(max-width: 860px) 92vw, 46vw" />
                  </div>
                ) : null}
                <div className="rubrique__corps">
                  <h3 className="rubrique__titre">{r.titre}</h3>
                  {rempli(r.texte) ? <p>{r.texte}</p> : null}
                  <Boutons boutons={r.boutons} />
                </div>
              </li>
            );
          })}
        </ul>
      </div>
    </Bande>
  ),
};

// ---------- Activity cards: who, what, when, where, how, how much ----------

const QUESTIONS = [
  ["quoi", "Quoi"],
  ["qui", "Pour qui"],
  ["quand", "Quand"],
  ["ou", "Où"],
  ["comment", "Comment"],
  ["combien", "Combien"],
  ["pourquoi", "Pourquoi"],
] as const;
type Question = (typeof QUESTIONS)[number][0];
type Activite = Record<Question, Texte> & { titre: Texte; reserve: boolean; lien: string; lienTexte: Texte };

export const Activites: Bloc<{ surtitre: Texte; titre: Texte; chapo: Texte; activites: Activite[]; fond: Fond }> = {
  label: "Fiches d'activités (qui, quoi, quand, où, comment, combien)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    chapo: texte("Introduction", { long: true }),
    activites: liste(
      "Activités (une réponse vide n'est pas affichée)",
      {
        titre: texte("Nom", { requis: true }),
        reserve: ouiNon("Réservé aux adhérents"),
        quoi: texte("Quoi", { long: true }),
        qui: texte("Pour qui"),
        quand: texte("Quand"),
        ou: texte("Où"),
        comment: texte("Comment", { long: true }),
        combien: texte("Combien"),
        pourquoi: texte("Pourquoi", { long: true }),
        lien: lien("Lien"),
        lienTexte: texte("Texte du lien"),
      },
      {
        min: 1,
        max: 8,
        resume: resume("titre"),
        nouveau: {
          titre: "Activité",
          reserve: false,
          quoi: "",
          qui: "",
          quand: "",
          ou: "",
          comment: "",
          combien: "",
          pourquoi: "",
          lien: "",
          lienTexte: "",
        },
      },
    ),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Nos activités", chapo: "", activites: [], fond: "papier" },
  render: ({ id, surtitre, titre, chapo, activites, fond }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} chapo={chapo} />
        <ul className={`activites activites--${Math.min(activites.length, 3)}`} role="list">
          {activites.map((a, i) => (
            <li key={i} className="activite">
              <h3 className="activite__titre">{a.titre}</h3>
              {a.reserve ? <p className="activite__reserve">Réservé aux adhérents</p> : null}
              <dl className="activite__reponses">
                {QUESTIONS.filter(([cle]) => rempli(a[cle])).map(([cle, question]) => (
                  <div key={cle}>
                    <dt>{question}</dt>
                    <dd>{a[cle]}</dd>
                  </div>
                ))}
              </dl>
              {a.lien && rempli(a.lienTexte) ? (
                <a className="lien-fleche" href={a.lien}>
                  {a.lienTexte}
                </a>
              ) : null}
            </li>
          ))}
        </ul>
      </div>
    </Bande>
  ),
};

// ---------- Timeline ----------

interface DateFrise {
  date: Texte;
  titre: Texte;
  texte: Texte;
  photo?: string;
  alt: string;
}

export const Frise: Bloc<{ surtitre: Texte; titre: Texte; dates: DateFrise[]; fond: Fond }> = {
  label: "Frise chronologique",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    dates: liste(
      "Dates, de la plus ancienne à la plus récente",
      {
        date: texte("Date", { requis: true }),
        titre: texte("Titre", { requis: true }),
        texte: texte("Texte", { long: true }),
        photo: image("Photo (facultative)"),
        alt: texte("Description de la photo", { enLigne: false }),
      },
      { min: 1, max: 20, resume: resume("date"), nouveau: { date: "2027", titre: "Étape", texte: "", alt: "" } },
    ),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Notre histoire", dates: [], fond: "papier" },
  render: ({ id, surtitre, titre, dates, fond, puck }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <ol className="frise" role="list">
          {dates.map((d, i) => {
            const img = d.photo ? puck.metadata.images[d.photo] : undefined;
            return (
              <li key={i} className={`frise__date${img ? " frise__date--photo" : ""}`}>
                <p className="frise__annee">{d.date}</p>
                <div className="frise__corps">
                  <h3>{d.titre}</h3>
                  {rempli(d.texte) ? <p>{d.texte}</p> : null}
                </div>
                {img ? <Photo image={img} alt={d.alt} sizes="(max-width: 860px) 60vw, 16rem" /> : null}
              </li>
            );
          })}
        </ol>
      </div>
    </Bande>
  ),
};
