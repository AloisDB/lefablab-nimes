// Pole chip: the pole's colour and its pictogram, with its name written (colour is never the only cue).
import { POLE_LABEL, type Pole } from "../../lib/contenu";

/** Hand-drawn 24 × 24 pictograms, stroked in the pole's ink. */
const PICTOS: Record<Pole, string> = {
  // Print nozzle over printed layers.
  numerique: "M8.5 3h7v4.5L13.5 10h-3L8.5 7.5z M12 10v2.5 M5 16h14 M6.5 19h11 M5 22h14",
  // Saw: blade with its teeth, and the handle.
  "bois-metal":
    "M2.5 9h12v4.5h-12z M2.5 13.5l1.3 1.8 1.3-1.8 1.3 1.8 1.3-1.8 1.3 1.8 1.3-1.8 1.3 1.8 1.3-1.8 M14.5 7.5h4a2 2 0 0 1 2 2v3.5a2 2 0 0 1-2 2h-4 M16.5 10.5h2v2h-2z",
  // Spool of thread.
  textile: "M6.5 3.5h11 M6.5 20.5h11 M8 3.5v17 M16 3.5v17 M8 7.5l8 2.5 M8 11.5l8 2.5 M8 15.5l8 2.5",
  // Open-end wrench.
  reparation:
    "M14.5 3.2a4.6 4.6 0 0 0-3.9 6.2L3.6 16.4a1.9 1.9 0 0 0 2.7 2.7l7-7a4.6 4.6 0 0 0 6.2-3.9l-2.6 1.3-2.2-1.1-.3-2.4z",
};

export function Picto({ pole }: { pole: Pole }) {
  return (
    <svg
      viewBox="0 0 24 24"
      aria-hidden="true"
      focusable="false"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.7"
      strokeLinecap="round"
      strokeLinejoin="round"
    >
      <path d={PICTOS[pole]} />
    </svg>
  );
}

export function PastillePole({ pole, className = "" }: { pole: Pole; className?: string }) {
  return (
    <span className={`pastille pole-${pole} ${className}`.trim()}>
      <Picto pole={pole} />
      {POLE_LABEL[pole]}
    </span>
  );
}
