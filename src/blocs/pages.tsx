// Blocks of the inner pages: the page banner, and the placeholder of a section drawn from shared data.
import {
  Bande,
  Boutons,
  boutons,
  champFond,
  Photo,
  rempli,
  type Bouton,
  type Bloc,
  type Fond,
  type Texte,
} from "./communs";
import { choix, image, texte } from "./champs";
import { SECTIONS, type NomSection } from "./sections";
import { Cote } from "../components/ui/Cote";

/** Calendar subscription and legend of the states, under the agenda's banner. */
function AbonnementAgenda({ lien }: { lien: string }) {
  return (
    <div className="b-abonnement">
      <a className="btn btn--secondaire" href={lien}>
        S'abonner à l'agenda
      </a>
      <a className="b-abonnement__alt" href="/agenda.ics">
        ou télécharger le fichier .ics
      </a>
    </div>
  );
}

export const BandeauPage: Bloc<{
  rubrique: Texte;
  titre: Texte;
  chapo: Texte;
  complement: "aucun" | "adhesion" | "agenda";
  boutons: Bouton[];
  photo?: string;
  alt: string;
  cote: string;
  fond: Fond;
}> = {
  label: "Bandeau de page (titre de la page)",
  fields: {
    rubrique: texte("Rubrique (petit texte au-dessus du titre)", { requis: true }),
    titre: texte("Titre de la page", { requis: true }),
    chapo: texte("Chapô", { long: true }),
    complement: choix("Sous le chapô", [
      { label: "Rien de plus", value: "aucun" },
      { label: "Bouton « Adhérer sur HelloAsso » et validité de l'adhésion", value: "adhesion" },
      { label: "Abonnement à l'agenda (.ics)", value: "agenda" },
    ]),
    boutons: boutons("Boutons"),
    photo: image("Photo (format 3:2, à droite)"),
    alt: texte("Description de la photo (pour les lecteurs d'écran)", { enLigne: false }),
    cote: texte("Cote sous la photo : une vraie mesure ou donnée (facultatif)", { enLigne: false }),
    fond: champFond(),
  },
  defaultProps: {
    rubrique: "Rubrique",
    titre: "Titre de la page",
    chapo: "",
    complement: "aucun",
    boutons: [],
    alt: "",
    cote: "",
    fond: "papier",
  },
  render: ({ id, rubrique, titre, chapo, complement, boutons: liens, photo, alt, cote, fond, puck }) => {
    const img = photo ? puck.metadata.images[photo] : undefined;
    return (
      <Bande id={id} fond={fond} className={`b-bandeau${img ? " b-bandeau--photo" : ""}`} serree>
        <div className="wrap b-bandeau__grille">
          <div className="b-bandeau__texte">
            <p className="surtitre">{rubrique}</p>
            <h1 id={`${id}-titre`}>{titre}</h1>
            {rempli(chapo) ? <p className="chapo">{chapo}</p> : null}
            {complement === "adhesion" && puck.metadata.adhesion.lien ? (
              <div className="actions">
                <a className="btn" href={puck.metadata.adhesion.lien} rel="noopener">
                  Adhérer sur HelloAsso
                </a>
                <p className="b-bandeau__note">{puck.metadata.adhesion.validite}</p>
              </div>
            ) : null}
            {complement === "agenda" ? <AbonnementAgenda lien={puck.metadata.abonnementAgenda} /> : null}
            <Boutons boutons={liens} />
          </div>
          {img ? (
            <figure className="b-bandeau__figure">
              <div className="cadre cadre--3-2">
                <Photo image={img} alt={alt} sizes="(max-width: 899px) 92vw, 43vw" eager />
              </div>
              {cote ? <Cote valeur={cote} /> : null}
            </figure>
          ) : null}
        </div>
      </Bande>
    );
  },
};

const NOMS = Object.keys(SECTIONS) as NomSection[];

/** On the site this block is replaced by the section itself (src/components/PageBlocs.astro); the editor shows a card. */
export const Section: Bloc<{ section: NomSection; surtitre: Texte; titre: Texte }> = {
  label: "Section du site (contenu dans Fiches et réglages)",
  fields: {
    section: choix(
      "Section",
      NOMS.map((n) => ({ label: SECTIONS[n].label, value: n })),
      { requis: true },
    ),
    surtitre: texte("Surtitre (vide : celui d'origine)", { enLigne: false }),
    titre: texte("Titre (vide : celui d'origine)", { enLigne: false }),
  },
  defaultProps: { section: "agenda", surtitre: "", titre: "" },
  render: ({ section, surtitre, titre }) => {
    const def = SECTIONS[section] ?? SECTIONS.agenda;
    return (
      <section className="bande bande--serree fond-papier">
        <div className="wrap b-section-fixe">
          <p className="surtitre">{surtitre || def.surtitre || def.label}</p>
          <h2>{titre || def.titre || def.label}</h2>
          <p>
            Section du site : <strong>{def.label}</strong>. Son contenu se modifie dans <strong>{def.ou}</strong> ; ici,
            on la déplace ou on change son titre. Elle s'affiche en entier sur le site.
          </p>
        </div>
      </section>
    );
  },
};
