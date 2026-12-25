// Shared behaviour of the two forms posted to /contact.php. The pages are static and the handler
// answers with a redirect, so without this a failed send would come back with empty fields.

/**
 * Keeps what the visitor typed for the length of the tab session: restored when the handler redirects back with
 * ?envoi=erreur, forgotten after a success. Also blocks a second send while the first one is on its way, and fills
 * the time trap.
 */
export function garderSaisie(form: HTMLFormElement | null, key: string): void {
  if (!form) return;
  const envoi = new URLSearchParams(location.search).get("envoi");
  try {
    if (envoi === "erreur") {
      const saved: Record<string, string> = JSON.parse(sessionStorage.getItem(key) ?? "{}");
      for (const [name, value] of Object.entries(saved)) {
        const field = form.elements.namedItem(name);
        if (field instanceof HTMLInputElement && field.type === "checkbox") field.checked = value === "oui";
        else if (
          field instanceof HTMLInputElement ||
          field instanceof HTMLTextAreaElement ||
          field instanceof HTMLSelectElement
        )
          field.value = value;
      }
    } else if (envoi === "ok") {
      sessionStorage.removeItem(key);
    }
  } catch {
    /* storage refused (private browsing): the form simply comes back empty */
  }

  form.addEventListener("submit", () => {
    const saved: Record<string, string> = {};
    for (const field of form.querySelectorAll<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>("[name]")) {
      // Never keep the bot traps; the consent box must be ticked again on purpose.
      if (["t", "site_web", "accord", "formulaire"].includes(field.name)) continue;
      saved[field.name] =
        field instanceof HTMLInputElement && field.type === "checkbox" ? (field.checked ? "oui" : "") : field.value;
    }
    try {
      sessionStorage.setItem(key, JSON.stringify(saved));
    } catch {
      /* see above */
    }
    // Time trap of contact.php: seconds spent on the page, measured by the browser alone, so that a clock set wrong
    // on the device changes nothing. Written now: the form data is collected after this event.
    const t = form.elements.namedItem("t");
    if (t instanceof HTMLInputElement) t.value = String(Math.floor(performance.now() / 1000));
    // Disabled after the browser has collected the form data, so the button's own value is not lost.
    const button = form.querySelector<HTMLButtonElement>("button[type=submit]");
    setTimeout(() => button && (button.disabled = true));
  });
}

/**
 * Shows the outcome the handler sent the visitor back with (?envoi=ok|erreur&motif=…, MessagesEnvoi.astro), focused
 * so that it is read out, and marks the field it names as the one to correct.
 */
export function afficherEnvoi(form: HTMLFormElement | null): void {
  const params = new URLSearchParams(location.search);
  const envoi = params.get("envoi");
  if (!form || (envoi !== "ok" && envoi !== "erreur")) return;
  const voulu = envoi === "erreur" ? (params.get("motif") ?? "erreur") : "ok";
  // An unknown motif (an old or edited link) gets the general message.
  const message =
    form.querySelector<HTMLElement>(`[data-envoi="${CSS.escape(voulu)}"]`) ??
    form.querySelector<HTMLElement>(`[data-envoi="${envoi}"]`);
  if (!message) return;
  message.hidden = false;
  // Centred in view: an address without its #target (an old link) lands at the top of the page.
  message.scrollIntoView({ block: "center" });
  message.focus({ preventScroll: true });
  const champ = message.dataset.champ ? form.elements.namedItem(message.dataset.champ) : null;
  if (champ instanceof HTMLElement) {
    champ.setAttribute("aria-invalid", "true");
    champ.setAttribute("aria-describedby", message.id);
    champ.addEventListener("input", () => champ.removeAttribute("aria-invalid"), { once: true });
  }
}
