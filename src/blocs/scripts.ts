// Browser side of the published site (loaded by src/layouts/Base.astro on every page). The site is static: what
// depends on the day or the hour (opening state, sessions already past) is set here, in Nîmes time.
import { joursAvant } from "../lib/dates";
import { brancherFiltres } from "../lib/filtres";
import { etatOuverture, texteOuverture, type Fermeture, type JourOuvert } from "../lib/horaires";
import { fixText } from "../lib/typo.mjs";
import "./scripts-espaces";

// ---------- Opening state, from the hours of reglages/site.json written into the page ----------

const horaires = document.getElementById("donnees-horaires")?.textContent;
if (horaires) {
  const { semaine, fermetures } = JSON.parse(horaires) as { semaine: JourOuvert[]; fermetures: Fermeture[] };
  const ecrire = () => {
    const o = etatOuverture(semaine, fermetures, new Date());
    for (const el of document.querySelectorAll<HTMLElement>("[data-etat-ouverture]")) {
      // Written after the build's typography pass: its no-break spaces are added here (« 18 h », « · »).
      el.textContent = fixText(texteOuverture(o));
      el.dataset.ouvert = o.ouvert === null ? "agenda" : o.ouvert ? "oui" : "non";
      el.hidden = false;
    }
  };
  ecrire();
  setInterval(ecrire, 60_000);
}

// ---------- Lists of what is to come: hide what is past since the last build, keep the first n ----------

for (const liste of document.querySelectorAll<HTMLElement>("[data-a-venir], [data-seances]")) {
  const garder = Number(liste.dataset.aVenir ?? liste.dataset.seances) || 1;
  let gardes = 0;
  for (const el of liste.querySelectorAll<HTMLElement>(":scope > [data-jour]")) {
    const passe = joursAvant(el.dataset.jour ?? "", new Date()) < 0;
    el.hidden = passe || gardes >= garder;
    if (!el.hidden) gardes++;
  }
  if (gardes === 0) {
    liste.hidden = true;
    const vide = liste.parentElement?.querySelector<HTMLElement>("[data-si-vide]");
    if (vide) vide.hidden = false;
  }
}

// ---------- Filtered lists (agenda, machines, journal): chips kept in the URL ----------

document.querySelectorAll<HTMLElement>("[data-filtres]").forEach(brancherFiltres);

// ---------- Dimension lines drawn once, and pieces that settle in, when they enter the screen ----------

const surveiller = (selecteur: string, classe: string) => {
  const elements = document.querySelectorAll<HTMLElement>(selecteur);
  if (!("IntersectionObserver" in window)) {
    elements.forEach((el) => el.classList.add(classe));
    return;
  }
  const io = new IntersectionObserver(
    (entrees) => {
      for (const e of entrees) {
        if (!e.isIntersecting) continue;
        e.target.classList.add(classe);
        io.unobserve(e.target);
      }
    },
    { rootMargin: "0px 0px -8% 0px" },
  );
  elements.forEach((el) => io.observe(el));
};
surveiller(".cote[data-cote]", "is-tracee");
surveiller("[data-reveal]", "is-visible");
// Module later than 3 s: the safety net already shows some pieces; they stay shown, no fade out and in again.
const montrees = [...document.querySelectorAll<HTMLElement>("[data-reveal]")].filter(
  (el) => getComputedStyle(el).opacity !== "0",
);
montrees.forEach((el) => el.classList.add("is-visible"));
// Watched: the CSS safety net that shows the pieces after 3 s stands down (src/styles/global.css).
document.documentElement.classList.add("js-pret");

// ---------- Announcement window: shown once per visit (this tab only), closed by a click outside too ----------

for (const fenetre of document.querySelectorAll<HTMLDialogElement>("dialog[data-fenetre]")) {
  const cle = `fablab-fenetre-${fenetre.dataset.fenetre}`;
  let vue = false;
  try {
    vue = sessionStorage.getItem(cle) === "1";
  } catch {
    /* storage refused (private browsing): the window shows on each visit */
  }
  // Past its last day (in Nîmes), the window stays closed.
  if (vue || (fenetre.dataset.jusqua && joursAvant(fenetre.dataset.jusqua, new Date()) < 0)) continue;
  // A click on the backdrop closes it; one on its own scrollbar (also aimed at the dialog) does not.
  fenetre.addEventListener("click", (e) => {
    const r = fenetre.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) fenetre.close();
  });
  fenetre.showModal();
  try {
    sessionStorage.setItem(cle, "1");
  } catch {
    /* nothing to remember */
  }
  // One window at a time (Échap would close two at once): a second one opens at the next visit of the page.
  break;
}

// ---------- Comparison tables wider than the screen: the side where offers are hidden fades out ----------

for (const cadre of document.querySelectorAll<HTMLElement>(".b-tableau__cadre")) {
  const marquer = () => {
    const cotes = [
      cadre.scrollLeft > 1 && "gauche",
      cadre.scrollLeft + cadre.clientWidth < cadre.scrollWidth - 1 && "droite",
    ].filter(Boolean);
    if (cotes.length) cadre.dataset.defile = cotes.join(" ");
    else delete cadre.dataset.defile;
  };
  cadre.addEventListener("scroll", marquer, { passive: true });
  // Also called once at the start, and when a phone turns.
  new ResizeObserver(marquer).observe(cadre);
}
