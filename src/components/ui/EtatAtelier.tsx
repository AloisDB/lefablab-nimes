// State of a session written in full: Places disponibles, Complet (hatched), Entrée libre, À confirmer, Annulé, Reporté.
import type { CleEtat } from "../../lib/evenements";

export function EtatAtelier({ cle, libelle, className = "" }: { cle: CleEtat; libelle: string; className?: string }) {
  return <span className={`etat etat--${cle} ${className}`.trim()}>{libelle}</span>;
}
