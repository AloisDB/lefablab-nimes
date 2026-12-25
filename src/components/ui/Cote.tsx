// Dimension line of a technical drawing, |◄── 1600 × 945 mm ──►|. It always carries a real value (a working area,
// a length, a price): the decoration comes from the content. Drawn once when it enters the screen (src/blocs/scripts.ts).
export function Cote({
  valeur,
  vertical = false,
  className = "",
}: {
  valeur: string;
  vertical?: boolean;
  className?: string;
}) {
  return (
    <span className={`cote${vertical ? " cote--v" : ""} ${className}`.trim()} data-cote="">
      <span className="cote__demi" aria-hidden="true" />
      <span className="cote__valeur">{valeur}</span>
      <span className="cote__demi" aria-hidden="true" />
    </span>
  );
}
