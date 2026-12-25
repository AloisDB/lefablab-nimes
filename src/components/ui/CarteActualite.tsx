// A news card: photo (3:2), category tag, date, title, summary. « grande » for the lead story of a bento.
import type { ActualiteResume } from "../../blocs/donnees";
import { Etiquette } from "./Etiquette";

export function CarteActualite({ a, grande = false, sizes }: { a: ActualiteResume; grande?: boolean; sizes?: string }) {
  return (
    <article className={`actu piece carte-lien${grande ? " actu--grande" : ""}${a.photo ? "" : " actu--sans-photo"}`}>
      {a.photo ? (
        <div className="cadre cadre--3-2 actu__photo">
          <img
            src={a.photo.src}
            srcSet={a.photo.srcset}
            sizes={
              sizes ??
              (grande ? "(max-width: 860px) 92vw, 50vw" : "(max-width: 759px) 92vw, (max-width: 1099px) 46vw, 25vw")
            }
            width={a.photo.width}
            height={a.photo.height}
            alt={a.alt ?? ""}
            loading="lazy"
            decoding="async"
          />
        </div>
      ) : null}
      <div className="actu__corps">
        <p className="actu__meta">
          <Etiquette fond="lilas">{a.categorieLabel}</Etiquette>
          <time className="mono" dateTime={a.date}>
            {a.dateTexte}
          </time>
        </p>
        <h3 className="actu__titre">
          <a className="carte-lien__lien" href={`/le-blog/${a.id}/`}>
            {a.titre}
          </a>
        </h3>
        <p className="actu__resume">{a.resume}</p>
      </div>
    </article>
  );
}
