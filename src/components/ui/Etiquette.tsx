// Category tag shaped like a luggage tag (news category, audience, workshop code).
import type { ReactNode } from "react";

export type FondEtiquette = "papier" | "sable" | "lilas" | "jaune" | "bleu-ciel";

export function Etiquette({
  children,
  fond = "papier",
  className = "",
}: {
  children: ReactNode;
  fond?: FondEtiquette;
  className?: string;
}) {
  return (
    <span className={`etiquette ${className}`.trim()} style={{ ["--etiquette-fond" as string]: `var(--${fond})` }}>
      {children}
    </span>
  );
}
