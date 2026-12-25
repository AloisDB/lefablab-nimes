// Date tile of a session: weekday, day, month, on sand framed with serge.
import { partiesJour } from "../../lib/dates";

export function TuileDate({ jour, className = "" }: { jour: string; className?: string }) {
  const p = partiesJour(jour);
  return (
    <time className={`tuile-date ${className}`.trim()} dateTime={jour}>
      <span className="tuile-date__joursem">{p.joursem}</span>
      <span className="tuile-date__jour">{p.jour}</span>
      <span className="tuile-date__mois">{p.mois}</span>
    </time>
  );
}
