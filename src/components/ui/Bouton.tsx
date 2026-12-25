// Button-looking link. Links leaving the site open in the same tab, like every link of the site.
import type { ReactNode } from "react";

export type Variante = "principal" | "secondaire" | "discret";

export function Bouton({
  href,
  variante = "principal",
  children,
  className = "",
}: {
  href: string;
  variante?: Variante;
  children: ReactNode;
  className?: string;
}) {
  return (
    <a
      className={`btn btn--${variante} ${className}`.trim()}
      href={href}
      rel={/^https?:/.test(href) ? "noopener" : undefined}
    >
      {children}
    </a>
  );
}
