// Text blocks: free text, cards, tiles, questions, two columns, quote. Each sits on one of the four backgrounds.
import {
  Bande,
  Boutons,
  boutons,
  champFond,
  Riche,
  resume,
  rempli,
  Tete,
  type Bouton,
  type Bloc,
  type Fond,
  type Texte,
} from "./communs";
import { lien, liste, riche, texte } from "./champs";

export const BlocTexte: Bloc<{ surtitre: Texte; titre: Texte; texte: unknown; boutons: Bouton[]; fond: Fond }> = {
  label: "Titre et texte",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre"),
    texte: riche("Texte"),
    boutons: boutons("Boutons"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Titre", texte: "<p>Votre texte.</p>", boutons: [], fond: "papier" },
  render: ({ id, surtitre, titre, texte: corps, boutons: liens, fond }) => (
    <Bande id={id} fond={fond} titre={rempli(titre)} serree>
      <div className="wrap b-texte" data-reveal>
        {rempli(titre) ? <Tete id={id} surtitre={surtitre} titre={titre} /> : null}
        <Riche valeur={corps} />
        <Boutons boutons={liens} />
      </div>
    </Bande>
  ),
};

interface Carte {
  titre: Texte;
  texte: Texte;
  lien: string;
}

export const Cartes: Bloc<{ surtitre: Texte; titre: Texte; texte: unknown; cartes: Carte[]; fond: Fond }> = {
  label: "Cartes avec lien (1 à 8)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte d'introduction"),
    cartes: liste(
      "Cartes",
      {
        titre: texte("Titre", { requis: true }),
        texte: texte("Texte", { long: true }),
        lien: lien("Lien", { requis: true }),
      },
      { min: 1, max: 8, resume: resume("titre"), nouveau: { titre: "Nouvelle carte", texte: "", lien: "/" } },
    ),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Titre", texte: "", cartes: [], fond: "papier" },
  render: ({ id, surtitre, titre, texte: corps, cartes, fond }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <Riche valeur={corps} className="b-intro" />
        <ul className="b-cartes" role="list">
          {cartes.map((c, i) => (
            <li key={i} className="b-carte piece carte-lien" data-reveal>
              <span className="b-carte__num mono" aria-hidden="true">
                {String(i + 1).padStart(2, "0")}
              </span>
              <h3>
                <a className="carte-lien__lien" href={c.lien}>
                  {c.titre}
                </a>
              </h3>
              {rempli(c.texte) ? <p>{c.texte}</p> : null}
              <span className="b-carte__fleche" aria-hidden="true" />
            </li>
          ))}
        </ul>
      </div>
    </Bande>
  ),
};

interface Tuile {
  titre: Texte;
  texte: Texte;
}

export const Tuiles: Bloc<{ surtitre: Texte; titre: Texte; tuiles: Tuile[]; fond: Fond }> = {
  label: "Tuiles (mot en gras et texte)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    tuiles: liste(
      "Tuiles",
      { titre: texte("Mot en gras", { requis: true }), texte: texte("Texte", { long: true }) },
      { min: 1, max: 9, resume: resume("titre"), nouveau: { titre: "Titre", texte: "" } },
    ),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Titre", tuiles: [], fond: "sable" },
  render: ({ id, surtitre, titre, tuiles, fond }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <ul className="b-tuiles" role="list">
          {tuiles.map((t, i) => (
            <li key={i} data-reveal>
              <strong>{t.titre}</strong>
              {rempli(t.texte) ? <p>{t.texte}</p> : null}
            </li>
          ))}
        </ul>
      </div>
    </Bande>
  ),
};

interface Question {
  question: Texte;
  reponse: unknown;
}

export const Questions: Bloc<{ surtitre: Texte; titre: Texte; questions: Question[]; fond: Fond }> = {
  label: "Questions fréquentes",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    questions: liste(
      "Questions",
      { question: texte("Question", { requis: true }), reponse: riche("Réponse") },
      {
        min: 1,
        max: 20,
        resume: resume("question"),
        nouveau: { question: "Nouvelle question ?", reponse: "<p>Réponse.</p>" },
      },
    ),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Questions fréquentes", questions: [], fond: "papier" },
  render: ({ id, surtitre, titre, questions, fond, puck }) => (
    <Bande id={id} fond={fond}>
      <div className="wrap b-questions">
        <Tete id={id} surtitre={surtitre} titre={titre} />
        <div className="b-faq">
          {questions.map((q, i) => (
            // Open while editing, so the answers can be changed in place.
            <details key={i} open={puck.isEditing || undefined}>
              <summary>{q.question}</summary>
              <Riche valeur={q.reponse} />
            </details>
          ))}
        </div>
      </div>
    </Bande>
  ),
};

interface Colonne {
  titre: Texte;
  sousTitre: Texte;
  texte: unknown;
  boutons: Bouton[];
}

export const DeuxColonnes: Bloc<{ colonnes: Colonne[]; fond: Fond }> = {
  label: "Deux ou trois colonnes",
  fields: {
    colonnes: liste(
      "Colonnes",
      {
        titre: texte("Titre", { requis: true }),
        sousTitre: texte("Sous-titre"),
        texte: riche("Texte"),
        boutons: boutons("Boutons", 2, "secondaire"),
      },
      { min: 1, max: 3, resume: resume("titre"), nouveau: { titre: "Titre", sousTitre: "", texte: "", boutons: [] } },
    ),
    fond: champFond(),
  },
  defaultProps: { colonnes: [], fond: "papier" },
  render: ({ id, colonnes, fond }) => (
    <Bande id={id} fond={fond} titre={false} serree>
      <div className={`wrap b-colonnes b-colonnes--${colonnes.length}`}>
        {colonnes.map((c, i) => (
          <div key={i} className="b-colonne" data-reveal>
            <h2>{c.titre}</h2>
            {rempli(c.sousTitre) ? <p className="surtitre">{c.sousTitre}</p> : null}
            <Riche valeur={c.texte} />
            <Boutons boutons={c.boutons} />
          </div>
        ))}
      </div>
    </Bande>
  ),
};

export const Citation: Bloc<{ citation: Texte; auteur: Texte; role: Texte; fond: Fond }> = {
  label: "Citation",
  fields: {
    citation: texte("Citation (mots exacts de la personne)", { long: true, requis: true }),
    auteur: texte("Qui parle", { requis: true }),
    role: texte("Son rôle"),
    fond: champFond(),
  },
  defaultProps: { citation: "Citation.", auteur: "Prénom Nom", role: "", fond: "lilas" },
  render: ({ id, citation, auteur, role, fond }) => (
    <Bande id={id} fond={fond} titre={false} serree>
      <figure className="wrap b-citation" data-reveal>
        <blockquote>
          <p>{citation}</p>
        </blockquote>
        <figcaption>
          <strong>{auteur}</strong>
          {rempli(role) ? <span className="mono">{role}</span> : null}
        </figcaption>
      </figure>
    </Bande>
  ),
};
