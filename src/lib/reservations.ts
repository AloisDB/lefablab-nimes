// Sessions registered with a booking account (inscription « reservation »): the file the booking pages read
// (/reservations.json → seances::synchroniser, editeur/lib/resa/seances.php) and the button that leads there. Pure;
// the browser reuses boutonInscription() (src/blocs/scripts-espaces.ts).
import { joursAvant } from "./dates";
import type { Seance } from "./evenements";
import type { Fermeture } from "./horaires";

/** A past session stays in the file this long: the team still says who came and validates the trainings. */
const JOURS_PASSES = 60;

interface SeanceInscrite extends Seance {
  titre: string;
  code?: string;
  reserveMembres: boolean;
}

export function donneesReservations(
  evenements: readonly { id: string; data: SeanceInscrite }[],
  fermetures: readonly Fermeture[],
  maintenant: Date,
) {
  return {
    seances: evenements
      .filter(({ data: d }) => d.inscription.mode === "reservation" && joursAvant(d.date, maintenant) >= -JOURS_PASSES)
      .map(({ id, data: d }) => ({
        id,
        titre: d.titre,
        date: d.date,
        debut: d.debut ?? null,
        fin: d.fin ?? null,
        code: d.code ?? null,
        places: d.places ?? null,
        complet: d.complet,
        membres: d.reserveMembres,
        statut: d.statut,
      })),
    fermetures: fermetures.map(({ du, au, motif }) => ({ du, au, motif: motif ?? "" })),
  };
}

export const lienSeance = (id: string): string => `/reserver/seance.php?id=${id}`;

/** Curly apostrophes, as the build sets them everywhere: the browser writes this text too. */
export const boutonInscription = (complet: boolean): string =>
  complet ? "Rejoindre la liste d’attente" : "S’inscrire";

/** An event put online with a link to the former booking tool is registered with an account, like the new ones. */
export const sansAncienLien = (inscription: unknown): unknown => {
  const { mode, lien } = (inscription ?? {}) as { mode?: unknown; lien?: unknown };
  return mode === "lien" && /^https?:\/\/fabmanager\.lefablab\.fr(?=[/?#]|$)/i.test(String(lien))
    ? { mode: "reservation" }
    : inscription;
};
