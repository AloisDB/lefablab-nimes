// Browser side of the slideshow, of the month calendar and of the sessions registered with a booking account. Loaded with
// src/blocs/scripts.ts on every page; each part does nothing where its elements are missing.
import { jourParis } from "../lib/dates";
import { boutonInscription } from "../lib/reservations";

const boutonsPas = (racine: ParentNode) => [...racine.querySelectorAll<HTMLButtonElement>("button[data-pas]")];

/** Turns an arrow off at the end of its course; a keyboard user on it goes to the other one, not back to the top. */
function bloquer(bouton: HTMLButtonElement, fin: boolean, autre: HTMLButtonElement): void {
  if (fin && document.activeElement === bouton) {
    autre.disabled = false;
    autre.focus({ preventScroll: true });
  }
  bouton.disabled = fin;
}

// ---------- Slideshow: the buttons scroll the strip by one slide; no movement if the visitor asked for none ----------

for (const racine of document.querySelectorAll<HTMLElement>("[data-diaporama]")) {
  const piste = racine.querySelector<HTMLElement>("[data-diaporama-piste]");
  const commandes = racine.querySelector<HTMLElement>("[data-diaporama-boutons]");
  if (!piste || !commandes || piste.children.length < 2) continue;
  const [avant, apres] = boutonsPas(commandes);
  const doux = !matchMedia("(prefers-reduced-motion: reduce)").matches;
  const etat = () => {
    bloquer(avant, piste.scrollLeft < 8, apres);
    bloquer(apres, piste.scrollLeft + piste.clientWidth > piste.scrollWidth - 8, avant);
  };
  for (const b of [avant, apres]) {
    b.addEventListener("click", () => {
      const pas = piste.children[1].getBoundingClientRect().left - piste.children[0].getBoundingClientRect().left;
      piste.scrollBy({ left: Number(b.dataset.pas) * pas, behavior: doux ? "smooth" : "auto" });
    });
  }
  piste.addEventListener("scroll", etat, { passive: true });
  new ResizeObserver(etat).observe(piste);
  commandes.hidden = false;
}

// ---------- Calendar: one month at a time, from the current one (the page may be some days old) ----------

for (const racine of document.querySelectorAll<HTMLElement>("[data-calendrier]")) {
  const mois = [...racine.querySelectorAll<HTMLElement>("[data-mois]")];
  const barre = racine.querySelector<HTMLElement>("[data-calendrier-barre]");
  const courant = racine.querySelector<HTMLElement>("[data-calendrier-courant]");
  if (!barre || !courant || !mois.length) continue;
  const ceMois = jourParis(new Date()).slice(0, 7);
  const premier = Math.max(
    0,
    mois.findIndex((m) => (m.dataset.mois ?? "") >= ceMois),
  );
  // Opens on the first month that has something: at the end of a month, that is the next one.
  const rempli = mois.findIndex((m, n) => n >= premier && m.querySelector("[data-seance]"));
  let i = rempli < 0 ? premier : rempli;
  const [avant, apres] = boutonsPas(barre);
  const montrer = () => {
    mois.forEach((m, n) => (m.hidden = n !== i));
    courant.textContent = mois[i].querySelector("h3")?.textContent?.trim() ?? "";
    bloquer(avant, i <= premier, apres);
    bloquer(apres, i >= mois.length - 1, avant);
  };
  for (const b of [avant, apres]) {
    b.addEventListener("click", () => {
      i = Math.min(mois.length - 1, Math.max(premier, i + Number(b.dataset.pas)));
      montrer();
    });
  }
  racine.classList.add("calendrier--un");
  barre.hidden = false;
  montrer();
}

// ---------- Sessions registered with an account: places left and « Complet », live (editeur/membres/places.php) ----------

interface Places {
  /** null: no limit. */
  restantes: number | null;
  complet: boolean;
}

/** Marks one session as full wherever the page shows it: its state, its button, and what its own page says of it. */
function marquerComplet(el: HTMLElement): void {
  for (const etat of el.querySelectorAll<HTMLElement>(".etat")) {
    etat.className = "etat etat--complet";
    etat.textContent = "Complet";
  }
  if (el.dataset.places) el.dataset.places = "non";
  for (const n of el.querySelectorAll<HTMLElement>("[data-etat-complet], [data-si-complet]")) n.hidden = false;
  for (const n of el.querySelectorAll<HTMLElement>("[data-si-places]")) n.hidden = true;
  // Its first text only: in a list, the title of the session follows for screen readers.
  for (const b of el.querySelectorAll<HTMLElement>("[data-inscrire]"))
    b.firstChild!.nodeValue = boutonInscription(true);
}

const inscriptions = [...document.querySelectorAll<HTMLElement>("[data-seance][data-reservation]")];
if (inscriptions.length) {
  fetch("/reserver/places.php")
    .then((r) => (r.ok ? r.json() : { places: {} }))
    .then(({ places }: { places: Record<string, Places> }) => {
      for (const el of inscriptions) {
        const p = places[el.dataset.seance ?? ""];
        if (p?.complet) marquerComplet(el);
        else if (p?.restantes)
          for (const etat of el.querySelectorAll(".etat--places"))
            etat.textContent = `Encore ${p.restantes} place${p.restantes > 1 ? "s" : ""}`;
      }
      // The agenda's « Places disponibles » filter and its count were drawn before this answer (src/lib/filtres.ts).
      document.dispatchEvent(new Event("places-changees"));
    })
    // Out of reach: the page keeps the state of its sheet, and the booking pages refuse a full session themselves.
    .catch(() => undefined);
}
