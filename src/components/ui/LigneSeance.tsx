// One session as a compact row: date tile, type and time, title, pole and audience, state written in full. Used by
// the « Prochains rendez-vous » block and the agenda. data-jour lets the browser hide it once the day is past; with
// data-reservation it writes the places left, « Complet », and turns the button to the waiting list.
import type { SeanceResume } from "../../blocs/donnees";
import { boutonInscription, lienSeance } from "../../lib/reservations";
import { EtatAtelier } from "./EtatAtelier";
import { Etiquette } from "./Etiquette";
import { PastillePole } from "./PastillePole";
import { TuileDate } from "./TuileDate";

/** Still open to sign-ups or free entry: what « Places disponibles seulement » keeps. */
export const placesOuvertes = (s: SeanceResume): boolean => s.etat.cle === "places" || s.etat.cle === "libre";

export function LigneSeance({ s, titre = "h3", cachee }: { s: SeanceResume; titre?: "h3" | "h4"; cachee?: boolean }) {
  const H = titre;
  const quand = [s.typeLabel, s.horaire, s.duree].filter(Boolean).join(" · ");
  return (
    <li
      className="seance piece carte-lien"
      data-item
      data-jour={s.date}
      data-seance={s.id}
      data-reservation={s.reservation}
      data-pole={s.pole ?? ""}
      data-public={s.public}
      data-type={s.type}
      data-places={placesOuvertes(s) ? "oui" : "non"}
      hidden={cachee || undefined}
    >
      <TuileDate jour={s.date} />
      <div className="seance__corps">
        <p className="seance__quand mono">{quand}</p>
        <H className="seance__titre">
          <a className="carte-lien__lien" href={`/agenda/${s.id}/`}>
            {s.titre}
          </a>
        </H>
        <p className="seance__infos">
          {s.pole ? <PastillePole pole={s.pole} /> : null}
          <span>
            {s.publicLabel}
            {s.age ? ` · ${s.age}` : ""}
          </span>
          {s.code ? <Etiquette fond="sable">#{s.code.replace(/^#/, "")}</Etiquette> : null}
        </p>
      </div>
      <div className="seance__etat">
        <EtatAtelier cle={s.etat.cle} libelle={s.etat.libelle} />
        {s.tarif ? <span className="seance__tarif mono">{s.tarif}</span> : null}
        {s.reserveMembres ? <span className="seance__membres">Réservé aux membres</span> : null}
        {s.reservation ? (
          <a className="lien-fleche" href={lienSeance(s.id)} data-inscrire>
            {boutonInscription(s.etat.cle === "complet")}
            <span className="visually-hidden"> : {s.titre}</span>
          </a>
        ) : null}
      </div>
    </li>
  );
}
