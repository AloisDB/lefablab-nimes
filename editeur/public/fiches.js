// « Fiches et réglages » (fiches.php): starts Decap CMS with the settings the page hands over in #editeur-fiches, then
// shows the state of the publication every few seconds. A file, not an inline script: the editor's pages forbid
// inline scripts (lib/session.php, Content-Security-Policy). Loaded before decap-cms.js, which runs before
// DOMContentLoaded.
window.CMS_MANUAL_INIT = true;

/** Words Decap 3.18 lacks in French (shown in English, often as screen-reader labels) or gets wrong. */
const FRANCAIS = {
  app: { header: { media: "Médias" } },
  collection: { collectionTop: { viewAsList: "Affichage en liste", viewAsGrid: "Affichage en grille" } },
  editor: {
    editorControl: { field: { widgetLabel: "Champ" } },
    // Our pattern messages end their own sentence.
    editorControlPane: { widget: { regexPattern: "Le champ %{fieldLabel} est mal rempli : %{pattern}" } },
    editorWidgets: {
      markdown: { toggleMode: { rich: "Passer en texte enrichi", markdown: "Passer en Markdown" } },
      // The button's visible word (Decap would add the field's technical name).
      datetime: { setToNow: "Maintenant" },
      object: { expand: "Déplier", collapse: "Replier" },
    },
  },
  mediaLibrary: {
    mediaLibrary: { onDelete: "Voulez-vous vraiment supprimer la ressource sélectionnée ?" },
    // Decap downloads the list's copy: a 400-pixel thumbnail of an image (editeur/lib/depot.php, media_list), an
    // empty file for a PDF. Sent back under the same name, it would replace the original.
    mediaLibraryModal: { close: "Fermer", download: "Télécharger un aperçu" },
  },
  ui: {
    settingsDropdown: { account: "Menu du compte" },
    toast: { missingRequiredField: "Un champ obligatoire est vide : remplissez-le avant de publier." },
  },
};

/** `base` with the leaves of `ajout` written over it. */
function fusion(base, ajout) {
  const r = { ...base };
  for (const [k, v] of Object.entries(ajout)) r[k] = typeof v === "object" ? fusion(base?.[k] ?? {}, v) : v;
  return r;
}

/**
 * The first rule between fields that this entry breaks, among those the site's build checks (src/content.config.ts,
 * src/data/site.ts, and the file loaders that keep one entry per id). Refused at save: otherwise the publication
 * fails, and every later change waits until someone finds the faulty fiche. Undefined: none.
 */
function faute(d) {
  const vide = (v) => !String(v ?? "").trim();
  const doublon = (liste, cle) => {
    const valeurs = (Array.isArray(liste) ? liste : []).map((e) => e?.[cle]).filter(Boolean);
    return valeurs.find((v, i) => valeurs.indexOf(v) !== i);
  };
  const partenaire = doublon(d.partenaires, "id");
  const pdf = doublon(d.documents, "fichier");
  const espace = doublon(d.espaces, "id");
  // !j.rang: an emptied number field saves "".
  const sansCreneau = (d.horaires?.semaine ?? []).find((j) => !j.rang && !(j.creneaux ?? []).length);
  const rangHorsSamedi = (d.horaires?.semaine ?? []).find((j) => j.rang && j.jour !== "samedi");
  // MENU_CARACTERES of src/data/site.ts: from 1200 px, the full menu holds on one line.
  const menu = (d.menu ?? []).reduce((n, l) => n + String(l?.texte ?? "").trim().length, 0);
  return [
    [d.photo && vide(d.alt), "décrivez la photo dans « Description de la photo », ou retirez la photo."],
    [
      d.inscription?.mode === "lien" && vide(d.inscription.lien),
      "donnez le « Lien de la billetterie », ou choisissez une autre façon de s'inscrire.",
    ],
    [d.debut && d.fin && !(d.fin > d.debut), "l'heure de fin doit suivre l'heure de début."],
    [
      (d.horaires?.semaine ?? []).some((j) => (j.creneaux ?? []).some((c) => c.de && c.a && !(c.a > c.de))),
      "un créneau d'ouverture finit avant de commencer (« À » doit suivre « De »).",
    ],
    [
      sansCreneau,
      `le ${sansCreneau?.jour || "jour"} n'a aucun créneau : ajoutez-en un, ou retirez ce jour de la liste s'il ` +
        "n'ouvre plus (fermeture de quelques jours : « Fermetures exceptionnelles »). Seul un samedi qui a un rang dans le mois " +
        "(3 pour le 3e samedi) peut rester sans créneau.",
    ],
    [
      rangHorsSamedi,
      `seul le samedi peut avoir un rang dans le mois : videz « Seulement ce samedi du mois » du ${rangHorsSamedi?.jour || "jour"}.`,
    ],
    [
      (d.fermetures ?? []).some((f) => f.du && f.au && f.au < f.du),
      "une fermeture exceptionnelle finit avant de commencer (« Au » précède « Du »).",
    ],
    [
      partenaire,
      `deux partenaires ont l'identifiant « ${partenaire} » : le site n'en montrerait qu'un. Changez l'un des deux.`,
    ],
    [espace, "le même espace de l'atelier figure deux fois dans la liste : retirez l'un des deux."],
    [
      pdf,
      `${String(pdf).replace(/^medias\//, "")} figure deux fois dans la liste : le site n'en montrerait qu'un. Retirez l'un des deux.`,
    ],
    [
      menu > 115,
      `les noms du menu font ${menu} caractères en tout, 115 au plus : au-delà, le menu ne tient plus sur une ligne. ` +
        "Raccourcissez-en un, ou retirez un lien.",
    ],
  ].find(([oui]) => oui)?.[1];
}

/** Elements that make a block of their own in pasted HTML; the others flow within a line. */
const BLOCS = new Set([
  "ADDRESS",
  "ARTICLE",
  "ASIDE",
  "BLOCKQUOTE",
  "BODY",
  "DD",
  "DIV",
  "DL",
  "DT",
  "FIGURE",
  "FOOTER",
  "H1",
  "H2",
  "H3",
  "H4",
  "H5",
  "H6",
  "HEADER",
  "HR",
  "LI",
  "MAIN",
  "NAV",
  "OL",
  "P",
  "PRE",
  "SECTION",
  "TABLE",
  "TBODY",
  "TD",
  "TFOOT",
  "TH",
  "THEAD",
  "TR",
  "UL",
]);

/**
 * Pasted HTML (Word, LibreOffice, Google Docs, a web mail) as Decap 3.18's text editor can read it. Decap drops a line
 * break inside a text instead of reading a space (« de la⏎découpe » gave « ladécoupe »), keeps no <div> line, ignores
 * <b>, and takes the blanks between list items, or a <pre>, for text it cannot convert: its Markdown conversion then
 * fails, and nothing pasted or typed afterwards is saved, while the editor still shows it.
 */
function collageNettoye(html) {
  const doc = new DOMParser().parseFromString(html, "text/html");
  const bloc = (n) => n?.nodeType === 1 && BLOCS.has(n.nodeName);
  // At the edge of a block, or beside one: layout, not text.
  const auBord = (n) =>
    bloc(n.previousSibling) || bloc(n.nextSibling) || (bloc(n.parentNode) && (!n.previousSibling || !n.nextSibling));
  // Safari turns the spaces around a link or a bold word into no-break spaces, in these spans: spaces again.
  for (const s of doc.body.querySelectorAll("span.Apple-converted-space"))
    s.replaceWith(s.textContent.replace(/\u00a0/g, " "));
  doc.body.normalize();
  const textes = [];
  for (const marche = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT); marche.nextNode();)
    textes.push(marche.currentNode);
  for (const t of textes) {
    // HTML's own rule: blanks and line breaks make one space. No-break spaces are text.
    t.data = t.data.replace(/[ \t\n\r\f]+/g, " ");
    if (t.data === " " && auBord(t)) t.remove();
  }
  // Last first: a <br> left last by the removal of the next one goes too.
  for (const br of [...doc.body.querySelectorAll("br")].reverse()) {
    if (bloc(br.nextSibling) || (!br.nextSibling && bloc(br.parentNode))) br.remove();
  }
  // Links that lead nowhere on the site: their text only. A pasted document's own anchors (#_Toc…, #heading=…) would
  // stop the publication (no such place on the page), other kinds (file:…) lib/depot.php refuses.
  for (const a of doc.body.querySelectorAll("a")) {
    if (!/^(https?:\/\/|mailto:|tel:|\/(?!\/))/i.test(a.getAttribute("href") ?? "")) a.replaceWith(...a.childNodes);
  }
  // A sub-list set right in its list (Google Docs) belongs to the item before it.
  for (const l of doc.body.querySelectorAll(":is(ul, ol) > :is(ul, ol)")) {
    if (l.previousElementSibling?.nodeName === "LI") l.previousElementSibling.append(l);
  }
  // A line of a web mail is a <div>: a paragraph, like a <pre> (no code block here). Innermost first, so that a <div>
  // of lines keeps its lines.
  for (const d of [...doc.body.querySelectorAll("div, pre")].reverse()) {
    if ([...d.children].some(bloc)) continue;
    const p = doc.createElement("p");
    p.append(...d.childNodes);
    d.replaceWith(p);
  }
  // Text beside blocks (an item's own text before its sub-list, a mail's first line): a paragraph of its own.
  for (const parent of [doc.body, ...doc.body.querySelectorAll("*")]) {
    if (![...parent.children].some(bloc)) continue;
    let suite = [];
    for (const n of [...parent.childNodes, null]) {
      if (n && !bloc(n)) suite.push(n);
      else if (suite.length) {
        const p = doc.createElement(/^[OU]L$/.test(parent.nodeName) ? "li" : "p");
        suite[0].before(p);
        p.append(...suite);
        suite = [];
      }
    }
  }
  for (const b of doc.body.querySelectorAll("b:not([style])")) {
    const gras = doc.createElement("strong");
    gras.append(...b.childNodes);
    b.replaceWith(gras);
  }
  // Empty lines (a mail's <div><br></div>, Word's <p>&nbsp;</p>): paragraphs already part the text.
  for (const p of doc.body.querySelectorAll("p")) if (!p.textContent.trim() && !p.querySelector("img")) p.remove();
  return doc.body.innerHTML;
}

// Slate, under Decap, takes a paste from the paste event in Safari and from the beforeinput that follows elsewhere: it
// gets the cleaned HTML the same way. A scripted beforeinput loses its data in Safari: it goes only when nobody took
// the paste, and plain text when nobody took it either.
document.addEventListener(
  "paste",
  (e) => {
    const cible = e.target?.nodeType === Node.TEXT_NODE ? e.target.parentElement : e.target;
    const corps = e.isTrusted && cible?.closest?.("[data-slate-editor]");
    const html = corps && e.clipboardData?.getData("text/html");
    // A copy made in this editor is read back as Decap wrote it.
    if (!html || html.includes("data-slate-fragment")) return;
    e.preventDefault();
    e.stopImmediatePropagation();
    const texte = e.clipboardData.getData("text/plain");
    const donnees = new DataTransfer();
    donnees.setData("text/html", collageNettoye(html));
    donnees.setData("text/plain", texte);
    const options = { bubbles: true, cancelable: true };
    if (
      corps.dispatchEvent(new ClipboardEvent("paste", { ...options, clipboardData: donnees })) &&
      corps.dispatchEvent(
        new InputEvent("beforeinput", { ...options, inputType: "insertFromPaste", dataTransfer: donnees }),
      )
    ) {
      document.execCommand("insertText", false, texte);
    }
  },
  true,
);

document.addEventListener("DOMContentLoaded", () => {
  const config = JSON.parse(document.getElementById("editeur-fiches").textContent);
  // The editor's own login is the sign-in: skip Decap's one-button screen.
  try {
    localStorage.setItem("decap-cms-user", JSON.stringify({ backendName: "proxy" }));
  } catch {
    // Storage refused: Decap shows its button, one more click.
  }
  window.CMS.registerLocale("fr", fusion(window.CMS.getLocale("fr"), FRANCAIS));
  window.CMS.registerEventListener({
    name: "preSave",
    handler: ({ entry }) => {
      const message = faute(entry.get("data").toJS());
      // No name: Decap shows the error as text, which would otherwise start with « Error: ».
      if (message) throw Object.assign(new Error(message), { name: "" });
    },
  });
  // Decap tells a change from the entry as it was loaded, not as it was saved: undoing a change just published would
  // read as « no change » and could not be published. Its own switch (core 3.21) reloads the list after each save.
  const proxy = window.CMS.getBackend("proxy");
  const init = proxy.init;
  proxy.init = (...args) => Object.assign(init(...args), { reloadEntriesAfterPersist: true });
  window.CMS.init({ config });

  const etat = document.getElementById("editeur-etat");
  const texte = document.getElementById("editeur-etat-texte");
  async function lireEtat() {
    try {
      const reponse = await fetch(config.backend.proxy_url, {
        method: "POST",
        headers: { "Content-Type": "application/json; charset=utf-8" },
        body: JSON.stringify({ action: "etat", params: {} }),
      });
      const e = await reponse.json();
      if (!reponse.ok) throw new Error(e.error || `erreur ${reponse.status}`);
      etat.dataset.etat = e.etat;
      const quand = e.date ? new Date(e.date).toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" }) : "";
      etat.querySelector("pre")?.remove();
      if (e.etat === "attente")
        texte.textContent = "Publication en cours : le site sera à jour dans une minute environ.";
      else if (e.etat === "ok") texte.textContent = `Site à jour (publié le ${quand}).`;
      else if (e.etat === "erreur") {
        texte.textContent = `La dernière publication a échoué (${quand}) : le site en ligne n'a pas changé. Corrigez, puis enregistrez de nouveau.`;
        const detail = document.createElement("pre");
        detail.textContent = e.message;
        etat.append(detail);
      } else texte.textContent = "Aucune publication depuis l'installation de l'éditeur.";
    } catch (erreur) {
      etat.dataset.etat = "erreur";
      texte.textContent = `État de la publication illisible : ${erreur.message}`;
    }
  }
  lireEtat();
  setInterval(lireEtat, 6000);
});
