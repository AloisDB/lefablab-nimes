// A machine card shaped like its nameplate: photo (4:3), pole chip, name and model, a real dimension line, the
// riveted plate with its main data and price, then what it takes to use it: the next initiation (hidden by the
// browser once past) or the training rule. Used by « Machines à la une » and the machine catalogue.
import type { MachineResume } from "../../blocs/donnees";
import { formatJourMois, nomJour } from "../../lib/dates";
import { Cote } from "./Cote";
import { EtatAtelier } from "./EtatAtelier";
import { PastillePole, Picto } from "./PastillePole";
import { Plaque, type LignePlaque } from "./Plaque";

function Initiation({ m }: { m: MachineResume }) {
  if (!m.habilitation) return null;
  const regle = m.initiation
    ? "Initiation obligatoire, prochaine date annoncée dans l'agenda"
    : "Formation obligatoire avant tout usage en autonomie";
  const dates = m.initiations ?? [];
  if (!dates.length) return <p className="machine__initiation">{regle}</p>;
  return (
    <div className="machine__initiation">
      <ul className="machine__dates" role="list" data-a-venir="1">
        {dates.map((d, i) => (
          <li
            key={d.id}
            data-jour={d.date}
            data-seance={d.reservation && d.id}
            data-reservation={d.reservation}
            hidden={i > 0 || undefined}
          >
            <a href={`/agenda/${d.id}/`}>
              Prochaine initiation : {nomJour(d.date)} {formatJourMois(d.date)}
            </a>
            {d.etat.cle !== "places" ? (
              <EtatAtelier cle={d.etat.cle} libelle={d.etat.libelle} />
            ) : d.reservation ? (
              <span className="etat etat--complet" data-etat-complet="" hidden>
                Complet
              </span>
            ) : null}
          </li>
        ))}
      </ul>
      <p data-si-vide hidden>
        {regle}
      </p>
    </div>
  );
}

export function CarteMachine({
  m,
  titre = "h3",
  sizes = "(max-width: 700px) 92vw, (max-width: 1100px) 46vw, 30vw",
}: {
  m: MachineResume;
  titre?: "h3" | "h4";
  sizes?: string;
}) {
  const H = titre;
  const lignes: LignePlaque[] = [
    ...m.caracteristiques.slice(0, 3),
    ...(m.tarif ? [{ libelle: "Tarif", valeur: m.tarif }] : []),
  ];
  return (
    <article className={`machine piece carte-lien pole-${m.pole}`}>
      <div className="cadre cadre--4-3 machine__photo">
        {m.photo ? (
          <img
            src={m.photo.src}
            srcSet={m.photo.srcset}
            sizes={sizes}
            width={m.photo.width}
            height={m.photo.height}
            alt={m.alt ?? ""}
            loading="lazy"
            decoding="async"
          />
        ) : (
          <span className="machine__sans-photo" aria-hidden="true">
            <Picto pole={m.pole} />
          </span>
        )}
      </div>
      <div className="machine__corps">
        <PastillePole pole={m.pole} />
        <H className="machine__nom">
          <a className="carte-lien__lien" href={`/machines/${m.id}/`}>
            {m.nom}
          </a>
        </H>
        {m.modele ? <p className="machine__modele mono">{m.modele}</p> : null}
        <p className="machine__resume">{m.resume}</p>
        {m.cote ? <Cote valeur={m.cote} /> : null}
        {lignes.length ? <Plaque lignes={lignes} className="machine__plaque" /> : null}
        {m.aConfirmer ? <p className="machine__note">Caractéristiques à confirmer par l'équipe.</p> : null}
        <Initiation m={m} />
      </div>
    </article>
  );
}
