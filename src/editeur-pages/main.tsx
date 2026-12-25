// Page editor of the public site (/admin/pages.php): the site's own blocks, edited on the page itself.
// pages.php hands over the addresses in #editeur-reglages (docs/conception.md §3.2); the list of pages comes from
// <site>/donnees-editeur.json, built with the site.
import "@fontsource-variable/jost/wght.css";
import "@fontsource-variable/atkinson-hyperlegible-next/wght.css";
import "@fontsource-variable/atkinson-hyperlegible-next/wght-italic.css";
import "@fontsource-variable/atkinson-hyperlegible-mono/wght.css";
import "./editeur.css";
import {
  cloneElement,
  createContext,
  StrictMode,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
  type ChangeEvent,
  type ReactElement,
  type ReactNode,
} from "react";
import { createRoot } from "react-dom/client";
import { createUsePuck, legacySideBarPlugin, Puck, useGetPuck, type Config, type Data } from "@puckeditor/core";
import { CHAMPS_PAGE, config } from "../blocs/config";
import { definirChampImage, definirChampLien, definirExtensionsRiches } from "../blocs/champs";
import { DONNEES_VIDES, type Donnees, type ImageRef } from "../blocs/donnees";
import { liensInconnus, pageValide } from "../blocs/rendu";
import { appel, nomMedia, type Entree, type Etat, type Reglages } from "./api";
import { CollageRiche, collerSurUneLigne, LienRiche } from "./collage";
import { DICTIONNAIRE } from "./dictionnaire";

const reglages: Reglages = JSON.parse(document.getElementById("editeur-reglages")?.textContent ?? "{}");
const FICHIER = `pages/${reglages.page}.json`;
/** Unpublished changes of this page, kept in this browser until published: a reload or a lapsed session loses nothing. */
const BROUILLON = `lefablab-brouillon:${reglages.page}`;
/** At most one "still working" call per this many ms while editing: real work keeps the session open, an idle tab does not. */
const ACTIVITE_MS = 5 * 60 * 1000;
/** Blocks and page plan stacked in one column: Puck's tab rail cannot be reached with the keyboard, the plan can. */
const PLUGINS = [legacySideBarPlugin()];
const PAGE_SEULE = [{ id: reglages.page, titre: reglages.page, adresse: "" }];
// The home page's title is the FabLab's name (Fiches et réglages): only its description is set here.
const CONFIG: Config =
  reglages.page === "accueil" ? { ...config, root: { fields: { description: CHAMPS_PAGE.description } } } : config;
/** The page's blocks, one after the other: the site's blocks hold no other block. */
const ZONE = "root:default-zone";
const usePuck = createUsePuck();

interface Brouillon {
  /** Version of the page file the changes started from. */
  version: string | null;
  data: Data;
  date: number;
}

function lireBrouillon(): Brouillon | null {
  try {
    const b = JSON.parse(localStorage.getItem(BROUILLON) ?? "null") as Brouillon | null;
    return b && Array.isArray(b.data?.content) ? b : null;
  } catch {
    return null;
  }
}

function ecrireBrouillon(b: Brouillon | null): void {
  try {
    if (b) localStorage.setItem(BROUILLON, JSON.stringify(b));
    else localStorage.removeItem(BROUILLON);
  } catch {
    // Storage refused or full: the warning before leaving the page still protects the work.
  }
}

/** Images offered by the image field and PDFs offered by the link field, and how to add one. */
const Images = createContext<{
  images: Record<string, ImageRef>;
  envoyer: (f: File) => Promise<string>;
  documents: string[];
  envoyerDocument: (f: File) => Promise<string>;
}>({ images: {}, envoyer: async () => "", documents: [], envoyerDocument: async () => "" });

/** Runs an upload for a field: busy flag, readable error, and the new value handed to the field. */
function useEnvoi(envoyer: (f: File) => Promise<string>, onChange: (v: string) => void) {
  const [erreur, setErreur] = useState("");
  const [envoi, setEnvoi] = useState(false);
  const choisir = async (e: ChangeEvent<HTMLInputElement>) => {
    const fichier = e.target.files?.[0];
    e.target.value = "";
    if (!fichier) return;
    setErreur("");
    setEnvoi(true);
    try {
      onChange(await envoyer(fichier));
    } catch (err) {
      setErreur((err as Error).message);
    } finally {
      setEnvoi(false);
    }
  };
  return { erreur, envoi, choisir };
}

function ChampImage({
  value,
  onChange,
  label,
}: {
  value: string | undefined;
  onChange: (v: string) => void;
  label?: string;
}) {
  const { images, envoyer } = useContext(Images);
  const { erreur, envoi, choisir } = useEnvoi(envoyer, onChange);
  return (
    <fieldset className="ed-images">
      <legend>{label}</legend>
      <p className="ed-images__aide">
        Seulement des personnes qui ont donné leur accord ; pour un mineur, accord écrit des parents.
      </p>
      <div className="ed-images__liste" role="radiogroup" aria-label={label}>
        <button
          type="button"
          role="radio"
          aria-checked={!value}
          className="ed-images__aucune"
          onClick={() => onChange("")}
        >
          Aucune
        </button>
        {Object.entries(images).map(([cle, img]) => (
          <button
            key={cle}
            type="button"
            role="radio"
            aria-checked={value === cle}
            title={cle}
            onClick={() => onChange(cle)}
          >
            <img src={img.src} alt={cle} loading="lazy" />
          </button>
        ))}
      </div>
      <label className="ed-images__envoi">
        <span aria-live="polite">{envoi ? "Envoi en cours…" : "Envoyer une image (JPEG, PNG ou WebP)"}</span>
        <input
          type="file"
          accept="image/png,image/jpeg,image/webp,image/avif,image/gif"
          onChange={choisir}
          disabled={envoi}
        />
      </label>
      {erreur ? (
        <p className="ed-erreur" role="alert">
          {erreur}
        </p>
      ) : null}
    </fieldset>
  );
}
definirChampImage((props) => <ChampImage {...props} />);

function ChampLien({
  value,
  onChange,
  label,
  id,
}: {
  value?: string;
  onChange: (v: string) => void;
  label: string;
  id: string;
}) {
  const { documents, envoyerDocument } = useContext(Images);
  const { erreur, envoi, choisir } = useEnvoi(envoyerDocument, onChange);
  return (
    <div className="ed-champ-lien">
      <label htmlFor={id}>{label}</label>
      <input id={id} type="text" value={value ?? ""} onChange={(e) => onChange(e.target.value.trim())} />
      {documents.length ? (
        <select
          aria-label="Choisir un PDF du site"
          value=""
          onChange={(e) => e.target.value && onChange(e.target.value)}
        >
          <option value="">Ou un PDF du site…</option>
          {documents.map((d) => (
            <option key={d} value={d}>
              {d.replace("/documents/", "")}
            </option>
          ))}
        </select>
      ) : null}
      <label className="ed-images__envoi">
        <span aria-live="polite">{envoi ? "Envoi en cours…" : "Envoyer un PDF (public, 10 Mo au plus)"}</span>
        <input type="file" accept="application/pdf,.pdf" onChange={choisir} disabled={envoi} />
      </label>
      {erreur ? (
        <p className="ed-erreur" role="alert">
          {erreur}
        </p>
      ) : null}
    </div>
  );
}
definirChampLien((props) => <ChampLien {...props} />);
definirExtensionsRiches([CollageRiche, LienRiche]);

function lireFichier(fichier: File): Promise<string> {
  return new Promise((resolve, reject) => {
    const lecteur = new FileReader();
    lecteur.onload = () => resolve(String(lecteur.result));
    lecteur.onerror = () => reject(new Error("Fichier illisible."));
    lecteur.readAsDataURL(fichier);
  });
}

/** Enter on a block of the list, or a click or a tap on it, adds it after the selected block (or at the end): Puck
 *  itself only adds by dragging, which a keyboard cannot do and a finger does badly (WCAG 2.5.7). */
function AjoutSansGlisser({ annoncer }: { annoncer: (message: string) => void }) {
  const getPuck = useGetPuck();
  useEffect(() => {
    const ajouter = (element: Element) => {
      const type = element.querySelector("[data-bloc]")?.getAttribute("data-bloc");
      if (!type) return false;
      const { appState, dispatch } = getPuck();
      const choisi = appState.ui.itemSelector;
      const index = choisi?.zone === ZONE ? choisi.index + 1 : appState.data.content.length;
      dispatch({
        type: "insert",
        componentType: type,
        destinationIndex: index,
        destinationZone: ZONE,
        recordHistory: true,
      });
      dispatch({ type: "setUi", ui: { itemSelector: { index, zone: ZONE } } });
      annoncer(
        `Bloc « ${config.components[type]?.label ?? type} » ajouté : ses réglages sont dans la colonne de droite.`,
      );
      return true;
    };
    const touche = (e: KeyboardEvent) => {
      const cible = e.target as Element;
      if (e.key !== "Enter" || !cible.matches?.("[data-puck-drawer-item]") || !ajouter(cible)) return;
      e.preventDefault();
      e.stopPropagation();
    };
    // The second click of a double click adds nothing more; the click ending a drag is cancelled by the drag library.
    const clic = (e: MouseEvent) => {
      const element = (e.target as Element).closest?.("[data-puck-drawer-item]");
      if (element && !e.defaultPrevented && e.detail < 2) ajouter(element);
    };
    // Capture: before the drag library, which would start a keyboard drag that cannot reach the page.
    document.addEventListener("keydown", touche, true);
    document.addEventListener("click", clic);
    return () => {
      document.removeEventListener("keydown", touche, true);
      document.removeEventListener("click", clic);
    };
  }, [getPuck, annoncer]);
  return null;
}

/** « Monter » and « Descendre », over the settings of the selected block: Puck only moves a block by dragging it. */
function Deplacer({ index, annoncer }: { index: number; annoncer: (message: string) => void }) {
  const getPuck = useGetPuck();
  const nombre = usePuck((s) => s.appState.data.content.length);
  const deplacer = (pas: number) => {
    const { appState, dispatch } = getPuck();
    const vers = index + pas;
    if (vers < 0 || vers >= appState.data.content.length) return;
    const type = appState.data.content[index].type;
    dispatch({
      type: "reorder",
      sourceIndex: index,
      destinationIndex: vers,
      destinationZone: ZONE,
      recordHistory: true,
    });
    dispatch({ type: "setUi", ui: { itemSelector: { index: vers, zone: ZONE } } });
    annoncer(
      `Bloc « ${config.components[type]?.label ?? type} » déplacé en position ${vers + 1} sur ${appState.data.content.length}.`,
    );
  };
  // aria-disabled, not disabled: the button keeps the focus when the block reaches the top or the bottom.
  return (
    <div className="ed-deplacer" role="group" aria-label="Place du bloc dans la page">
      <button type="button" aria-disabled={index === 0} onClick={() => deplacer(-1)}>
        Monter
      </button>
      <button type="button" aria-disabled={index >= nombre - 1} onClick={() => deplacer(1)}>
        Descendre
      </button>
    </div>
  );
}

/** Puts the paste handling of texts typed in the page on the preview frame, where those texts are. */
function CollageDansLaPage({ document: doc, children }: { document?: Document; children: ReactNode }) {
  useEffect(() => {
    doc?.addEventListener("paste", collerSurUneLigne, true);
    return () => doc?.removeEventListener("paste", collerSurUneLigne, true);
  }, [doc]);
  return <>{children}</>;
}

/** The editor's messages (if any) above the state of the publication, read again every 6 s and when `relire` changes. */
function EtatPublication({ message, relire, children }: { message: string; relire: number; children?: ReactNode }) {
  const [etat, setEtat] = useState<Etat | null>(null);
  // A failed read (expired session, server down) says nothing about the publication itself.
  const [illisible, setIllisible] = useState("");
  useEffect(() => {
    const lire = () =>
      appel<Etat>(reglages.api, "etat", {})
        .then((e) => {
          setEtat(e);
          setIllisible("");
        })
        .catch((e: Error) => setIllisible(e.message));
    lire();
    const minuteur = setInterval(lire, 6000);
    return () => clearInterval(minuteur);
  }, [relire]);
  // The plaque is fixed over the bottom of the editor: its height (--ed-etat-h in editeur.css) keeps as much room at the
  // end of the columns under it, so that no focused item ends up behind it.
  const plaque = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const el = plaque.current;
    if (!el) return;
    const mesure = new ResizeObserver(() =>
      document.documentElement.style.setProperty("--ed-etat-h", `${el.offsetHeight}px`),
    );
    mesure.observe(el);
    return () => mesure.disconnect();
  }, []);
  const quand = etat?.date
    ? new Date(etat.date).toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" })
    : "";
  const texte = illisible
    ? `État de la publication illisible : ${illisible}`
    : etat?.etat === "attente"
      ? "Publication en cours : le site sera à jour dans une minute environ."
      : etat?.etat === "ok"
        ? `Site à jour (publié le ${quand}).`
        : etat?.etat === "erreur"
          ? `La dernière publication a échoué${quand ? ` (${quand})` : ""} : le site en ligne n'a pas changé.`
          : "";
  // Not atomic (role=status is): screen readers say what changed, not the whole plaque with the draft's buttons.
  return (
    <div
      ref={plaque}
      className="ed-etat"
      role="status"
      aria-atomic="false"
      data-etat={illisible ? "illisible" : etat?.etat}
    >
      {children}
      {message ? <p>{message}</p> : null}
      {texte ? <p>{texte}</p> : null}
      {!illisible && etat?.etat === "erreur" && etat.message ? <pre>{etat.message}</pre> : null}
    </div>
  );
}

function Editeur() {
  const [page, setPage] = useState<Data | null>(null);
  const [version, setVersion] = useState<string | null>(null);
  const [donnees, setDonnees] = useState<Donnees>(DONNEES_VIDES);
  const [ajoutees, setAjoutees] = useState<Record<string, ImageRef>>({});
  const [pdfAjoutes, setPdfAjoutes] = useState<string[]>([]);
  const [message, setMessage] = useState("");
  const [erreur, setErreur] = useState("");
  const [modifiee, setModifiee] = useState(false);
  const [relire, setRelire] = useState(0);
  // A draft found at opening: taken back when it starts from the version on the server, offered otherwise.
  const [brouillon, setBrouillon] = useState<(Brouillon & { repris: boolean }) | null>(null);
  // Puck keeps its own copy of the page: a new key starts it again on another one (draft taken or dropped).
  const [cle, setCle] = useState(0);
  const publiee = useRef<string>("");
  const activite = useRef(Date.now());

  useEffect(() => {
    appel<Entree>(reglages.api, "getEntry", { path: FICHIER })
      .then((e) => {
        const enLigne: Data = e.data ? JSON.parse(e.data) : { root: { props: {} }, content: [] };
        publiee.current = JSON.stringify(enLigne);
        const b = lireBrouillon();
        const repris = b?.version === e.file.id;
        setPage(repris ? b.data : enLigne);
        setModifiee(repris);
        setBrouillon(b ? { ...b, repris } : null);
        setVersion(e.file.id);
      })
      .catch((e: Error) => setErreur(`Page illisible : ${e.message}`));
    // Shared data of the site (agenda, key figures…), written by the last publication.
    fetch(`${reglages.site}/donnees-editeur.json`, { cache: "no-store" })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then(setDonnees)
      .catch(() =>
        setMessage(
          "Agenda, chiffres et photos du site indisponibles : l'aperçu les montre vides, la page publiée les aura.",
        ),
      );
  }, []);

  useEffect(() => {
    if (!modifiee) return;
    const prevenir = (e: BeforeUnloadEvent) => e.preventDefault();
    addEventListener("beforeunload", prevenir);
    return () => removeEventListener("beforeunload", prevenir);
  }, [modifiee]);

  // Names Puck leaves out (preview frame, zoom list), put back whenever Puck draws them again.
  useEffect(() => {
    const nommer = () => {
      document.querySelector("iframe#preview-frame:not([title])")?.setAttribute("title", "Aperçu de la page");
      document
        .querySelector("select[class*='ViewportControls-zoomSelect']:not([aria-label])")
        ?.setAttribute("aria-label", "Zoom de l'aperçu");
    };
    const observateur = new MutationObserver(nommer);
    observateur.observe(document.body, { childList: true, subtree: true });
    return () => observateur.disconnect();
  }, []);

  const changer = (data: Data) => {
    const identique = JSON.stringify(data) === publiee.current;
    setModifiee(!identique);
    ecrireBrouillon(identique ? null : { version, data, date: Date.now() });
    if (!identique && Date.now() - activite.current > ACTIVITE_MS) {
      activite.current = Date.now();
      // Failures need no handling here: the state line reads the session every 6 s and says when it has lapsed.
      appel(reglages.api, "etat", { actif: true }).catch(() => undefined);
    }
  };

  const remplacer = (data: Data, nonPubliee: boolean) => {
    setPage(data);
    setModifiee(nonPubliee);
    setCle((c) => c + 1);
  };

  const reprendre = () => {
    if (!brouillon) return;
    ecrireBrouillon({ version, data: brouillon.data, date: Date.now() });
    setBrouillon({ ...brouillon, repris: true });
    remplacer(brouillon.data, true);
  };

  const abandonner = () => {
    ecrireBrouillon(null);
    setBrouillon(null);
    remplacer(JSON.parse(publiee.current) as Data, false);
  };

  const envoyer = async (fichier: File) => {
    const chemin = nomMedia(fichier.name);
    if (!chemin) throw new Error("Format non pris en charge : JPEG, PNG, WebP, AVIF ou GIF.");
    const url = await lireFichier(fichier);
    await appel(reglages.api, "persistMedia", {
      asset: { path: chemin, content: url.split(",")[1], encoding: "base64" },
    });
    setAjoutees((a) => ({ ...a, [chemin]: { src: url } }));
    return chemin;
  };

  const envoyerDocument = async (fichier: File) => {
    const chemin = nomMedia(fichier.name, Date.now(), ["pdf"]);
    if (!chemin) throw new Error("Seuls les fichiers PDF sont acceptés ici.");
    const url = await lireFichier(fichier);
    await appel(reglages.api, "persistMedia", {
      asset: { path: chemin, content: url.split(",")[1], encoding: "base64" },
    });
    const adresse = chemin.replace(/^medias\//, "/documents/");
    setPdfAjoutes((d) => [...d, adresse]);
    return adresse;
  };

  const publier = async (data: Data) => {
    setMessage("");
    // Fresh list of the site's pages: an event added in the other editor since this one opened is a page now.
    const adresses = await fetch(`${reglages.site}/donnees-editeur.json`, { cache: "no-store" })
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((d: Partial<Donnees>) => d.adresses ?? [])
      .catch(() => donnees.adresses ?? []);
    try {
      const inconnus = liensInconnus(pageValide(data, FICHIER), adresses);
      if (inconnus.length) throw new Error(`Contenu invalide dans ${FICHIER} :\n- ${inconnus.join("\n- ")}`);
    } catch (e) {
      setMessage((e as Error).message.replace(`Contenu invalide dans ${FICHIER} :`, "À corriger avant de publier :"));
      return;
    }
    const garde = lireBrouillon()
      ? " Vos modifications restent gardées dans ce navigateur : elles seront proposées à la réouverture de la page."
      : "";
    try {
      // Someone else published this page since it was opened: do not overwrite their work.
      const actuelle = await appel<Entree>(reglages.api, "getEntry", { path: FICHIER });
      if (actuelle.file.id !== version) {
        setMessage(
          `Quelqu'un d'autre a publié cette page entre-temps. Rechargez la page pour repartir de sa version.${garde}`,
        );
        return;
      }
      const raw = `${JSON.stringify(data, null, 2)}\n`;
      await appel(reglages.api, "persistEntry", { dataFiles: [{ path: FICHIER, raw }], assets: [] });
      const relue = await appel<Entree>(reglages.api, "getEntry", { path: FICHIER });
      publiee.current = JSON.stringify(data);
      ecrireBrouillon(null);
      setBrouillon(null);
      setVersion(relue.file.id);
      setModifiee(false);
      setMessage("Page enregistrée.");
      setRelire((n) => n + 1);
    } catch (e) {
      setMessage(`Publication refusée : ${(e as Error).message}${garde}`);
    }
  };

  const pages = donnees.pages.length ? donnees.pages : PAGE_SEULE;
  const courante = pages.find((p) => p.id === reglages.page);
  const adresse = courante?.adresse || (reglages.page === "accueil" ? "/" : `/${reglages.page}/`);
  // Made once per page list: new overrides would make Puck draw its header again and lose the focus (Publier).
  const overrides = useMemo(
    () => ({
      headerActions: ({ children }: { children: ReactNode }) => (
        <>
          <select
            className="ed-pages"
            aria-label="Page à modifier"
            value={reglages.page}
            onChange={(e) => location.assign(`pages.php?page=${encodeURIComponent(e.target.value)}`)}
          >
            {pages.map((p) => (
              <option key={p.id} value={p.id}>
                {p.titre}
              </option>
            ))}
          </select>
          <a className="ed-lien" href={`${reglages.site}${adresse}`} target="_blank" rel="noopener">
            Voir la page
          </a>
          <a className="ed-lien" href={reglages.liens?.fiches ?? "fiches.php"}>
            Fiches et réglages
          </a>
          <a className="ed-lien" href={reglages.liens?.accueil ?? "./"}>
            Accueil de l'éditeur
          </a>
          {/* Puck's own Publier button, drawn as a <span> unless it gets a type: a real button reaches the keyboard. */}
          {cloneElement(children as ReactElement<{ type?: string }>, { type: "button" })}
        </>
      ),
      drawerItem: ({ children, name }: { children: ReactNode; name: string }) => <div data-bloc={name}>{children}</div>,
      fields: ({
        children,
        itemSelector,
      }: {
        children: ReactNode;
        itemSelector?: { index: number; zone?: string } | null;
      }) => (
        <>
          {itemSelector?.zone === ZONE ? <Deplacer index={itemSelector.index} annoncer={setMessage} /> : null}
          {children}
        </>
      ),
      iframe: ({ children, document: doc }: { children: ReactNode; document?: Document }) => (
        <CollageDansLaPage document={doc}>{children}</CollageDansLaPage>
      ),
      puck: ({ children }: { children: ReactNode }) => (
        <>
          {children}
          <AjoutSansGlisser annoncer={setMessage} />
        </>
      ),
    }),
    [pages, adresse],
  );

  if (erreur) return <p className="ed-erreur ed-plein">{erreur}</p>;
  if (!page) return <p className="ed-plein">Chargement de la page…</p>;
  const images = { ...donnees.images, ...ajoutees };
  return (
    <Images.Provider
      value={{ images, envoyer, documents: [...(donnees.documents ?? []), ...pdfAjoutes], envoyerDocument }}
    >
      <Puck
        key={cle}
        config={CONFIG}
        data={page}
        metadata={{ ...donnees, images }}
        dictionary={DICTIONNAIRE}
        headerTitle={`Page « ${courante?.titre ?? reglages.page} »`}
        onChange={changer}
        onPublish={publier}
        plugins={PLUGINS}
        viewports={[
          { width: 375, height: "auto", label: "Téléphone", icon: "Smartphone" },
          { width: 768, height: "auto", label: "Tablette", icon: "Tablet" },
          { width: 1440, height: "auto", label: "Ordinateur", icon: "Monitor" },
        ]}
        overrides={overrides}
      />
      <EtatPublication message={message} relire={relire}>
        {brouillon ? (
          <p className="ed-brouillon">
            {brouillon.repris
              ? `Modifications non publiées reprises (faites dans ce navigateur le ${quandBrouillon(brouillon.date)}). `
              : `Des modifications non publiées faites dans ce navigateur le ${quandBrouillon(brouillon.date)} n'ont pas été reprises : quelqu'un a publié cette page depuis. `}
            <button type="button" onClick={brouillon.repris ? abandonner : reprendre}>
              {brouillon.repris ? "Revenir à la version publiée" : "Les reprendre quand même"}
            </button>
            {brouillon.repris ? null : (
              <button type="button" onClick={abandonner}>
                Les effacer
              </button>
            )}
          </p>
        ) : null}
      </EtatPublication>
    </Images.Provider>
  );
}

const quandBrouillon = (date: number) =>
  new Date(date).toLocaleString("fr-FR", { dateStyle: "short", timeStyle: "short" });

const racine = document.getElementById("editeur");
if (racine) {
  createRoot(racine).render(
    <StrictMode>
      <Editeur />
    </StrictMode>,
  );
}
