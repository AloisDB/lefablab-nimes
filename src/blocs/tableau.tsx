// Comparison table: two to four offers side by side (the club's formulas), one row per service.
import { Bande, champFond, Riche, resume, rempli, Tete, type Bloc, type Fond, type Texte } from "./communs";
import { choix, liste, ouiNon, riche, texte, type Champ } from "./champs";

/** Places of a row's cases: each offer holds one (`cle`) for good, whatever its rank among the offers. */
const CASES = ["c1", "c2", "c3", "c4"] as const;
type Case = (typeof CASES)[number];
const estCase = (v: unknown): v is Case => (CASES as readonly unknown[]).includes(v);

interface Colonne {
  cle: Case;
  nom: Texte;
  prix: string;
  accroche: Texte;
  avant: boolean;
}

// shortcut: one field per place (c1…c4) rather than a nested list, simpler to fill in; a fifth offer needs a c5.
interface Ligne {
  intitule: Texte;
  precision: Texte;
  c1: Texte;
  c2: Texte;
  c3: Texte;
  c4: Texte;
}

/**
 * Keeps each offer's cases under it, whatever the editor did to the list of offers (run by Puck after every change).
 * Moved or deleted, an offer keeps its place; a copy takes a free place with its original's cases, a new offer a free
 * one; the cases of a deleted offer are emptied, so they never come back under the next new one. Offers stored
 * before places existed take theirs in order, which is how they were drawn.
 */
export function rangerCases<P extends { colonnes: Colonne[]; lignes: Ligne[] }>(props: P): P {
  const tenues = new Set<Case>();
  // The first offer holding a place keeps it; a second one holding the same place is a copy.
  const garde = props.colonnes.map((c) => {
    if (!estCase(c.cle) || tenues.has(c.cle)) return false;
    tenues.add(c.cle);
    return true;
  });
  const libres = CASES.filter((k) => !tenues.has(k));
  const copies: [Case, Case][] = [];
  const colonnes = props.colonnes.map((c, j) => {
    if (garde[j]) return c;
    const cle = libres.shift() ?? c.cle;
    if (estCase(c.cle)) copies.push([cle, c.cle]);
    return { ...c, cle };
  });
  const prises = new Set(colonnes.map((c) => c.cle));
  const lignes = props.lignes.map((l) => {
    let ligne = l;
    for (const [cle, origine] of copies) ligne = { ...ligne, [cle]: l[origine] };
    for (const k of CASES) if (!prises.has(k) && rempli(ligne[k])) ligne = { ...ligne, [k]: "" };
    return ligne;
  });
  return { ...props, colonnes, lignes };
}

const nomFormule = (nom: Texte, j: number) => (typeof nom === "string" && nom.trim() ? nom.trim() : `Formule ${j + 1}`);

export const TableauComparatif: Bloc<{
  surtitre: Texte;
  titre: Texte;
  texte: unknown;
  entete: string;
  unite: string;
  colonnes: Colonne[];
  lignes: Ligne[];
  note: unknown;
  fond: Fond;
}> = {
  label: "Tableau comparatif (2 à 4 formules)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte d'introduction"),
    entete: texte("En-tête de la première colonne", { enLigne: false }),
    unite: texte("Sous chaque prix (par exemple « par an »)", { enLigne: false }),
    colonnes: liste(
      "Formules (colonnes)",
      {
        // Set by rangerCases, never typed: a new offer gets a free place.
        cle: {
          ...choix(
            "Place de ses cases dans les lignes",
            CASES.map((value) => ({ label: value, value })),
            { requis: true },
          ),
          visible: false,
        },
        nom: texte("Nom", { requis: true }),
        prix: texte("Prix (facultatif)", { enLigne: false }),
        accroche: texte("Accroche (facultatif)"),
        avant: ouiNon("Mettre cette formule en avant"),
      },
      { min: 2, max: 4, resume: resume("nom"), nouveau: { nom: "Formule", prix: "", accroche: "", avant: false } },
    ),
    lignes: liste(
      "Lignes",
      {
        intitule: texte("Intitulé", { requis: true }),
        precision: texte("Précision (facultatif)"),
        // In the editor each case is named after its offer (resolveFields below).
        ...Object.fromEntries(CASES.map((k) => [k, texte(`Case ${k}`)])),
      },
      {
        min: 1,
        max: 20,
        resume: resume("intitule"),
        nouveau: { intitule: "Prestation", precision: "", c1: "", c2: "", c3: "", c4: "" },
      },
    ),
    note: riche("Note sous le tableau"),
    fond: champFond(),
  },
  defaultProps: {
    surtitre: "",
    titre: "Les formules",
    texte: "",
    entete: "",
    unite: "",
    colonnes: [],
    lignes: [],
    note: "",
    fond: "papier",
  },
  resolveData: ({ props }) => ({ props: rangerCases(props) }),
  // A row's form shows one case per offer, named after it and in the offers' order: « Bronze », « Argent », « Or ».
  resolveFields: ({ props }, { fields }) => {
    const lignes = fields.lignes as Champ & { arrayFields: Record<string, Champ> };
    const { intitule, precision } = lignes.arrayFields;
    const cases = props.colonnes.flatMap((c, j) => (estCase(c.cle) ? [[c.cle, texte(nomFormule(c.nom, j))]] : []));
    return { ...fields, lignes: { ...lignes, arrayFields: { intitule, precision, ...Object.fromEntries(cases) } } };
  },
  render: ({ id, surtitre, titre, texte: corps, entete, unite, colonnes, lignes, note, fond }) => {
    const avant = (c: Colonne) => (c.avant ? "b-tableau__avant" : undefined);
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} />
          <Riche valeur={corps} className="b-intro" />
          {/* Focusable: on a narrow phone the table scrolls sideways, also from the keyboard. A group, not a second
              region: the band is already the landmark named by this title. */}
          <div className="b-tableau__cadre" role="group" aria-labelledby={`${id}-titre`} tabIndex={0} data-reveal>
            <table
              className="b-tableau"
              aria-labelledby={`${id}-titre`}
              style={{ ["--colonnes" as string]: colonnes.length }}
            >
              <thead>
                <tr>
                  <th scope="col" className="b-tableau__entete">
                    {entete || <span className="visually-hidden">Prestation</span>}
                  </th>
                  {colonnes.map((c, i) => (
                    <th key={i} scope="col" className={avant(c)}>
                      <span className="b-tableau__nom">{c.nom}</span>
                      {c.prix ? <span className="b-tableau__prix">{c.prix}</span> : null}
                      {c.prix && unite ? <span className="b-tableau__unite">{unite}</span> : null}
                      {rempli(c.accroche) ? <span className="b-tableau__accroche">{c.accroche}</span> : null}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {lignes.map((l, i) => (
                  <tr key={i}>
                    <th scope="row">
                      {l.intitule}
                      {rempli(l.precision) ? <span className="b-tableau__precision">{l.precision}</span> : null}
                    </th>
                    {colonnes.map((c, j) => (
                      <td key={j} className={avant(c)}>
                        {l[c.cle]}
                      </td>
                    ))}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <Riche valeur={note} className="b-tableau__note" />
        </div>
      </Bande>
    );
  },
};
