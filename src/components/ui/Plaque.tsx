// Nameplate riveted on a machine: cut corners, four rivets, mono data. Holds a title, label/value lines, or both.
import type { ReactNode } from "react";

export interface LignePlaque {
  libelle: string;
  valeur: ReactNode;
}

export function Plaque({
  titre,
  lignes = [],
  children,
  className = "",
}: {
  titre?: ReactNode;
  lignes?: LignePlaque[];
  children?: ReactNode;
  className?: string;
}) {
  return (
    <div className={`plaque ${className}`.trim()}>
      <div className="plaque__corps">
        {titre ? <span className="plaque__titre">{titre}</span> : null}
        {lignes.length ? (
          <dl className="plaque__lignes">
            {lignes.map((l) => (
              <div key={l.libelle} style={{ display: "contents" }}>
                <dt>{l.libelle}</dt>
                <dd>{l.valeur}</dd>
              </div>
            ))}
          </dl>
        ) : null}
        {children}
      </div>
    </div>
  );
}
