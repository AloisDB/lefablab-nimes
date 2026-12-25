// Blocks drawn from the workshop's shared data (Fiches et réglages): sessions, machines, prices, membership, news,
// opening hours and access, partners. The editor places them and sets their headings; the data stays in one place.
import {
  Bande,
  Boutons,
  boutons,
  champFond,
  rempli,
  Riche,
  Tete,
  Vide,
  type Bouton,
  type Bloc,
  type Fond,
  type Texte,
} from "./communs";
import { lien, nombre, riche, texte } from "./champs";
import type { Donnees, FormuleResume } from "./donnees";
import { etatOuverture, texteOuverture } from "../lib/horaires";
import { formatJour } from "../lib/dates";
import { POLE_LABEL, POLES } from "../lib/contenu";
import { CarteActualite } from "../components/ui/CarteActualite";
import { CarteMachine } from "../components/ui/CarteMachine";
import { Cote } from "../components/ui/Cote";
import { LigneSeance } from "../components/ui/LigneSeance";
import { Picto } from "../components/ui/PastillePole";

/** The band's button in the heading, on the right. */
const action = (liens: Bouton[]) => (liens.length ? <Boutons boutons={liens} className="actions" /> : undefined);

export const ProchainsRendezVous: Bloc<{
  surtitre: Texte;
  titre: Texte;
  nombre: number;
  bouton: Bouton[];
  fond: Fond;
}> = {
  label: "Prochains rendez-vous (agenda)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    nombre: nombre("Nombre de rendez-vous", 1, 8),
    bouton: boutons("Bouton", 1, "secondaire"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "Agenda", titre: "Prochains rendez-vous", nombre: 4, bouton: [], fond: "papier" },
  render: ({ id, surtitre, titre, nombre: n, bouton, fond, puck }) => {
    // The browser hides what is past since the build, and a page can be a day old (nightly rebuild): every session
    // of the first day comes on top of the n shown, so n are still there the next day.
    const { aVenir } = puck.metadata;
    const liste = aVenir.slice(0, n + aVenir.filter((s) => s.date === aVenir[0]?.date).length);
    if (!liste.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} action={action(bouton)} />
          <Vide
            puck={puck}
            texte={
              liste.length ? "" : "Aucun rendez-vous à venir dans l'agenda : la bande ne s'affiche pas sur le site."
            }
          />
          <ol className="seances" role="list" data-seances={n}>
            {liste.map((s, i) => (
              <LigneSeance key={s.id} s={s} cachee={i >= n} />
            ))}
          </ol>
          {/* Shown once every session of the page is past: an older page cannot tell whether the agenda is empty. */}
          <p className="seances__vide" data-si-vide hidden>
            Les prochaines dates sont annoncées dans <a href="/agenda/">l’agenda</a>.
          </p>
        </div>
      </Bande>
    );
  },
};

export const MachinesALaUne: Bloc<{
  surtitre: Texte;
  titre: Texte;
  chapo: Texte;
  nombre: number;
  bouton: Bouton[];
  fond: Fond;
}> = {
  label: "Machines à la une (premières fiches machines)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    chapo: texte("Chapô", { long: true }),
    nombre: nombre("Nombre de machines (dans l'ordre des fiches)", 2, 6),
    bouton: boutons("Bouton", 1, "secondaire"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "Le parc", titre: "Les machines", chapo: "", nombre: 3, bouton: [], fond: "papier" },
  render: ({ id, surtitre, titre, chapo, nombre: n, bouton, fond, puck }) => {
    const liste = puck.metadata.machines.slice(0, n);
    if (!liste.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} chapo={chapo} action={action(bouton)} />
          <Vide puck={puck} texte={liste.length ? "" : "Aucune fiche machine pour l'instant."} />
          <ul className="machines" role="list">
            {liste.map((m) => (
              <li key={m.id} data-reveal>
                <CarteMachine m={m} />
              </li>
            ))}
          </ul>
        </div>
      </Bande>
    );
  },
};

export const TableauTarifs: Bloc<{ surtitre: Texte; titre: Texte; texte: unknown; fond: Fond }> = {
  label: "Tableau des tarifs (fiches machines)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte sous le tableau"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "Tarifs", titre: "Tarifs des machines", texte: "", fond: "papier" },
  render: ({ id, surtitre, titre, texte: corps, fond, puck }) => {
    const avecTarif = puck.metadata.machines.filter((m) => m.tarif);
    if (!avecTarif.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} />
          <Vide puck={puck} texte={avecTarif.length ? "" : "Aucune fiche machine n'a de tarif."} />
          <div className="tarifs" data-reveal>
            <table>
              <caption className="visually-hidden">{titre}</caption>
              <thead>
                <tr>
                  <th scope="col">Machine ou poste</th>
                  <th scope="col">Tarif</th>
                  <th scope="col">Conditions</th>
                </tr>
              </thead>
              {POLES.map((pole) => {
                const lignes = avecTarif.filter((m) => m.pole === pole);
                if (!lignes.length) return null;
                return (
                  <tbody key={pole} className={`pole-${pole}`}>
                    <tr className="tarifs__pole">
                      <th scope="rowgroup" colSpan={3}>
                        <Picto pole={pole} />
                        {POLE_LABEL[pole]}
                      </th>
                    </tr>
                    {lignes.map((m) => (
                      <tr key={m.id}>
                        <th scope="row">
                          <a href={`/machines/${m.id}/`}>{m.nom}</a>
                        </th>
                        <td className="mono tarifs__prix">
                          {m.tarif}
                          {m.tarifNote ? <span className="tarifs__note-mobile">{m.tarifNote}</span> : null}
                        </td>
                        <td>{m.tarifNote}</td>
                      </tr>
                    ))}
                  </tbody>
                );
              })}
            </table>
          </div>
          <Riche valeur={corps} className="tarifs__note" />
        </div>
      </Bande>
    );
  },
};

function Prix({ f }: { f: FormuleResume }) {
  if (f.prix === null) return <span className="formule__prix formule__prix--texte">{f.detail}</span>;
  return (
    <span className="formule__prix">
      <span className="formule__montant">
        {f.prix === 0
          ? "Gratuit"
          : `${f.prix.toLocaleString("fr-FR", { minimumFractionDigits: Number.isInteger(f.prix) ? 0 : 2 })} €`}
      </span>
      {f.unite ? <span className="formule__unite mono">{f.unite}</span> : null}
    </span>
  );
}

export const Formules: Bloc<{
  surtitre: Texte;
  titre: Texte;
  chapo: Texte;
  avantages: Texte;
  regles: Texte;
  fond: Fond;
}> = {
  label: "Formules d'adhésion (réglages de l'adhésion)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    chapo: texte("Chapô", { long: true }),
    // Side panel only: an inline field named like puck.metadata.adhesion.avantages would replace that list in the editor.
    avantages: texte("Titre de la liste « ce que donne l'adhésion »", { enLigne: false }),
    regles: texte("Titre de la liste des règles du lieu", { enLigne: false }),
    fond: champFond(),
  },
  defaultProps: {
    surtitre: "Adhésion",
    titre: "Devenir membre",
    chapo: "",
    avantages: "Ce que donne l'adhésion",
    regles: "Les règles du lieu",
    fond: "papier",
  },
  render: ({ id, surtitre, titre, chapo, avantages, regles, fond, puck }) => {
    const a = puck.metadata.adhesion;
    if (!a.formules.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} chapo={chapo} />
          <Vide puck={puck} texte={a.formules.length ? "" : "Aucune formule dans les réglages de l'adhésion."} />
          <ul className="formules" role="list">
            {a.formules.map((f) => (
              <li key={f.id} className={`formule${f.miseEnAvant ? " formule--avant" : ""}`} data-reveal>
                <h3 className="formule__nom">{f.nom}</h3>
                <Prix f={f} />
                {f.public ? <p className="formule__public">{f.public}</p> : null}
                {f.detail && f.prix !== null ? <p className="formule__detail">{f.detail}</p> : null}
              </li>
            ))}
          </ul>
          <div className="formules__pied">
            {a.avantages.length ? (
              <div>
                {rempli(avantages) ? <h3>{avantages}</h3> : null}
                <ul className="liste-cochee">
                  {a.avantages.map((t) => (
                    <li key={t}>{t}</li>
                  ))}
                </ul>
              </div>
            ) : null}
            <div className="formules__adherer">
              {a.conditions.length ? (
                <div>
                  {rempli(regles) ? <h3>{regles}</h3> : null}
                  <ul className="formules__conditions">
                    {a.conditions.map((t) => (
                      <li key={t}>{t}</li>
                    ))}
                  </ul>
                </div>
              ) : null}
              {a.validite ? <Cote valeur={a.validite} /> : null}
              {a.lien ? (
                <a className="btn" href={a.lien} rel="noopener">
                  Adhérer sur HelloAsso
                </a>
              ) : null}
            </div>
          </div>
        </div>
      </Bande>
    );
  },
};

export const DernieresActualites: Bloc<{
  surtitre: Texte;
  titre: Texte;
  nombre: number;
  bouton: Bouton[];
  fond: Fond;
}> = {
  label: "Dernières actualités (bento)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    nombre: nombre("Nombre d'articles", 3, 5),
    bouton: boutons("Bouton", 1, "secondaire"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "Le journal de l'atelier", titre: "Actualités", nombre: 4, bouton: [], fond: "lilas" },
  render: ({ id, surtitre, titre, nombre: n, bouton, fond, puck }) => {
    const liste = puck.metadata.actualites.slice(0, n);
    if (!liste.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap">
          <Tete id={id} surtitre={surtitre} titre={titre} action={action(bouton)} />
          <Vide puck={puck} texte={liste.length ? "" : "Aucune actualité pour l'instant."} />
          <ul className={`actus actus--${liste.length}`} role="list">
            {liste.map((a, i) => (
              <li key={a.id} data-reveal>
                <CarteActualite a={a} grande={i === 0} />
              </li>
            ))}
          </ul>
        </div>
      </Bande>
    );
  },
};

/** Opening state as the editor shows it; on the site the browser writes it (src/blocs/scripts.ts). */
function EtatOuverture({ donnees, enEdition }: { donnees: Donnees; enEdition: boolean }) {
  const texteEtat =
    enEdition && donnees.horaires.semaine.length
      ? texteOuverture(etatOuverture(donnees.horaires.semaine, donnees.horaires.fermetures, new Date()))
      : "";
  return (
    <p className="ouverture" data-etat-ouverture="" hidden={!texteEtat || undefined}>
      {texteEtat}
    </p>
  );
}

export const HorairesAcces: Bloc<{ surtitre: Texte; titre: Texte; texte: unknown; fond: Fond }> = {
  label: "Horaires et accès (réglages du site)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    texte: riche("Texte (facultatif)"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "Venir au FabLab", titre: "Horaires et accès", texte: "", fond: "sable" },
  render: ({ id, surtitre, titre, texte: corps, fond, puck }) => {
    const { horaires, contact } = puck.metadata;
    return (
      <Bande id={id} fond={fond}>
        <div className="wrap acces">
          <div className="acces__horaires">
            <Tete id={id} surtitre={surtitre} titre={titre} />
            <EtatOuverture donnees={puck.metadata} enEdition={puck.isEditing} />
            <Vide puck={puck} texte={horaires.lignes.length ? "" : "Aucun horaire dans les réglages du site."} />
            <dl className="horaires">
              {horaires.lignes.map((l) => (
                <div key={l.jours}>
                  <dt>{l.jours}</dt>
                  <dd>
                    {l.creneaux.map((c) => (
                      <span key={c.texte} className="horaires__creneau">
                        <span className="mono">{c.texte}</span>
                        {c.note ? <span className="horaires__note">{c.note}</span> : null}
                      </span>
                    ))}
                  </dd>
                </div>
              ))}
              {horaires.samedi ? (
                <div>
                  <dt>Samedi</dt>
                  <dd>{horaires.samedi}</dd>
                </div>
              ) : null}
            </dl>
            {horaires.note ? <p className="acces__note">{horaires.note}</p> : null}
            {horaires.fermetures.length ? (
              <ul className="fermetures" role="list" data-a-venir="99">
                {horaires.fermetures.map((f) => (
                  <li key={f.du} data-jour={f.au}>
                    <strong>Fermeture exceptionnelle</strong>{" "}
                    {f.du === f.au ? `le ${formatJour(f.du)}` : `du ${formatJour(f.du)} au ${formatJour(f.au)}`}
                    {f.motif ? ` : ${f.motif}` : ""}
                  </li>
                ))}
              </ul>
            ) : null}
            <Riche valeur={corps} />
          </div>
          <address className="acces__lieu plaque">
            <div className="plaque__corps">
              <span className="plaque__titre">Adresse</span>
              <p className="acces__adresse">
                {contact.adresse.map((l) => (
                  <span key={l}>{l}</span>
                ))}
              </p>
              {contact.acces ? <p className="acces__bus">{contact.acces}</p> : null}
              <dl className="plaque__lignes">
                {contact.telephone ? (
                  <>
                    <dt>Tél.</dt>
                    <dd>
                      <a href={contact.telephoneLien}>{contact.telephone}</a>
                    </dd>
                  </>
                ) : null}
                {contact.email ? (
                  <>
                    <dt>E-mail</dt>
                    <dd>
                      <a href={`mailto:${contact.email}`}>
                        {/* A narrow plate breaks the address after « @ », never inside a word. */}
                        {contact.email.split("@")[0]}@<wbr />
                        {contact.email.split("@")[1]}
                      </a>
                    </dd>
                  </>
                ) : null}
              </dl>
              {contact.itineraire ? (
                <a className="lien-fleche acces__itineraire" href={contact.itineraire} rel="noopener">
                  Itinéraire
                </a>
              ) : null}
            </div>
          </address>
        </div>
      </Bande>
    );
  },
};

const RANGS = [
  { rang: "financeur", titre: "Financeurs" },
  { rang: "partenaire", titre: "Partenaires" },
  { rang: "reseau", titre: "Réseaux" },
] as const;

export const Partenaires: Bloc<{ surtitre: Texte; titre: Texte; lienTexte: Texte; lien: string; fond: Fond }> = {
  label: "Logos des partenaires (liste des partenaires)",
  fields: {
    surtitre: texte("Surtitre"),
    titre: texte("Titre", { requis: true }),
    lienTexte: texte("Texte du lien en dessous"),
    lien: lien("Lien en dessous"),
    fond: champFond(),
  },
  defaultProps: { surtitre: "", titre: "Ils soutiennent le FabLab", lienTexte: "", lien: "", fond: "papier" },
  render: ({ id, surtitre, titre, lienTexte, lien: href, fond, puck }) => {
    const tous = puck.metadata.partenaires;
    if (!tous.length && !puck.isEditing) return <></>;
    return (
      <Bande id={id} fond={fond} serree>
        <div className="wrap partenaires">
          <Tete id={id} surtitre={surtitre} titre={titre} />
          <Vide puck={puck} texte={tous.length ? "" : "Aucun partenaire dans la liste."} />
          {RANGS.map(({ rang, titre: nomRang }) => {
            const liste = tous.filter((p) => p.rang === rang);
            if (!liste.length) return null;
            return (
              <div key={rang} className="partenaires__rang">
                <h3 className="partenaires__titre mono">{nomRang}</h3>
                <ul role="list">
                  {liste.map((p) => {
                    const contenu = p.logo ? (
                      <img
                        src={p.logo.src}
                        srcSet={p.logo.srcset}
                        width={p.logo.width}
                        height={p.logo.height}
                        alt={p.nom}
                        loading="lazy"
                        decoding="async"
                      />
                    ) : (
                      <span className="partenaires__nom">{p.nom}</span>
                    );
                    return (
                      <li key={p.nom}>
                        {p.url ? (
                          <a href={p.url} rel="noopener" title={p.role}>
                            {contenu}
                          </a>
                        ) : (
                          <span title={p.role}>{contenu}</span>
                        )}
                      </li>
                    );
                  })}
                </ul>
              </div>
            );
          })}
          {rempli(lienTexte) && href ? (
            <p className="partenaires__tous">
              <a className="lien-fleche" href={href}>
                {lienTexte}
              </a>
            </p>
          ) : null}
        </div>
      </Bande>
    );
  },
};
