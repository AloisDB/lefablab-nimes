// Shared list filters (agenda, machines, journal): chips are buttons with aria-pressed, one value per key, kept in
// the URL (?pole=bois&public=enfants); the count of what is shown is announced (aria-live) and a group with
// nothing left to show is hidden. Markup: root [data-filtres]; chips button[data-filtre=<key>][data-valeur=<v>];
// items [data-item] carrying data-<key>; groups [data-groupe]; count [data-compte] with data-aucun,
// data-singulier and data-pluriel; empty message [data-vide]; « show everything » button [data-tout].
// An item with data-jour is also hidden once its day is past (the page may be older than today).
import { joursAvant } from "./dates";

export type Choix = Record<string, string>;

/** An item passes when it carries the chosen value of every key chosen. */
export function correspond(donnees: Readonly<Record<string, string | undefined>>, choix: Choix): boolean {
  return Object.entries(choix).every(([cle, valeur]) => !valeur || donnees[cle] === valeur);
}

/** The choices found in the URL, keeping only the values a chip offers (an old or edited link shows everything). */
export function lireChoix(params: URLSearchParams, permis: ReadonlyMap<string, ReadonlySet<string>>): Choix {
  const choix: Choix = {};
  for (const [cle, valeurs] of permis) {
    const v = params.get(cle) ?? "";
    choix[cle] = valeurs.has(v) ? v : "";
  }
  return choix;
}

/** The same address with the choices in its query (empty choices removed), other parameters kept. */
export function avecChoix(adresse: string, choix: Choix): string {
  const url = new URL(adresse);
  for (const [cle, valeur] of Object.entries(choix)) {
    if (valeur) url.searchParams.set(cle, valeur);
    else url.searchParams.delete(cle);
  }
  return url.href;
}

/** « 3 machines », « 1 machine », « Aucune machine » (texts written in the page). */
export function texteCompte(n: number, textes: { aucun?: string; singulier?: string; pluriel?: string }): string {
  if (n === 0) return textes.aucun ?? "0";
  return `${n} ${(n > 1 ? textes.pluriel : textes.singulier) ?? ""}`.trim();
}

export function brancherFiltres(racine: HTMLElement): void {
  const boutons = [...racine.querySelectorAll<HTMLButtonElement>("button[data-filtre]")];
  const items = [...racine.querySelectorAll<HTMLElement>("[data-item]")];
  const groupes = [...racine.querySelectorAll<HTMLElement>("[data-groupe]")];
  const compte = racine.querySelector<HTMLElement>("[data-compte]");
  const vide = racine.querySelector<HTMLElement>("[data-vide]");
  const permis = new Map<string, Set<string>>();
  for (const b of boutons) {
    const cle = b.dataset.filtre ?? "";
    permis.set(cle, (permis.get(cle) ?? new Set()).add(b.dataset.valeur ?? ""));
  }
  const choix = lireChoix(new URLSearchParams(location.search), permis);
  const maintenant = new Date();

  const appliquer = () => {
    let n = 0;
    for (const item of items) {
      const passe = item.dataset.jour ? joursAvant(item.dataset.jour, maintenant) < 0 : false;
      const visible = !passe && correspond(item.dataset, choix);
      item.hidden = !visible;
      if (visible) n++;
    }
    for (const g of groupes) g.hidden = !g.querySelector("[data-item]:not([hidden])");
    for (const b of boutons) b.setAttribute("aria-pressed", String(choix[b.dataset.filtre ?? ""] === b.dataset.valeur));
    if (compte) compte.textContent = texteCompte(n, compte.dataset);
    if (vide) vide.hidden = n > 0;
  };

  const changer = (nouveau: Choix) => {
    Object.assign(choix, nouveau);
    history.replaceState(history.state, "", avecChoix(location.href, choix));
    appliquer();
  };

  for (const b of boutons) {
    b.addEventListener("click", () => {
      const cle = b.dataset.filtre ?? "";
      changer({ [cle]: choix[cle] === b.dataset.valeur ? "" : (b.dataset.valeur ?? "") });
    });
  }
  for (const tout of racine.querySelectorAll<HTMLButtonElement>("[data-tout]")) {
    tout.addEventListener("click", () => {
      changer(Object.fromEntries(Object.keys(choix).map((cle) => [cle, ""])));
      // The button hides with its block: keyboard and screen reader users go back to the filters, not to the top.
      boutons[0]?.focus();
    });
  }
  document.addEventListener("places-changees", appliquer);
  appliquer();
}
