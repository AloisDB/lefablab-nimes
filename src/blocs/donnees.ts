// What the blocks read besides their own fields: the site's shared data (sessions, machines, news, membership,
// hours, partners…), computed when the site is built (src/blocs/donnees-site.ts) and served to the page editor as
// /donnees-editeur.json. Plain JSON only: the same object travels to the editor.
import type { CleEtat, TypeEvenement } from "../lib/evenements";
import type { Pole, Public } from "../lib/contenu";
import type { Fermeture, JourOuvert, LigneHoraires } from "../lib/horaires";

/** An image ready for an <img>: optimised versions on the site, a data: URL for an image just uploaded in the editor. */
export interface ImageRef {
  src: string;
  srcset?: string;
  width?: number;
  height?: number;
}

export interface SeanceResume {
  id: string;
  titre: string;
  /** Day, "2026-12-10". */
  date: string;
  /** « 18 h 30 – 20 h 30 », or "" when no time was published. */
  horaire: string;
  /** Computed length, « 2 h », or "". */
  duree: string;
  type: TypeEvenement;
  typeLabel: string;
  pole?: Pole;
  public: Public;
  publicLabel: string;
  age?: string;
  code?: string;
  tarif?: string;
  reserveMembres: boolean;
  places?: number;
  etat: { cle: CleEtat; libelle: string };
  /** Registered with a booking account (/reserver/): the browser asks how many places are left. */
  reservation?: boolean;
}

export interface MachineResume {
  id: string;
  nom: string;
  pole: Pole;
  espace: string;
  modele?: string;
  resume: string;
  cote?: string;
  caracteristiques: { libelle: string; valeur: string }[];
  tarif?: string;
  tarifNote?: string;
  initiation?: string;
  /** Next initiation sessions of this machine (code starting with `initiation`), soonest first, at most three. */
  initiations?: { id: string; date: string; etat: { cle: CleEtat; libelle: string }; reservation?: boolean }[];
  habilitation: boolean;
  aConfirmer: boolean;
  photo?: ImageRef;
  alt?: string;
}

export interface ActualiteResume {
  id: string;
  titre: string;
  date: string;
  /** « 13 novembre 2026 ». */
  dateTexte: string;
  categorie: string;
  categorieLabel: string;
  resume: string;
  aLaUne: boolean;
  photo?: ImageRef;
  alt?: string;
}

export interface FormuleResume {
  id: string;
  nom: string;
  prix: number | null;
  unite?: string;
  public?: string;
  detail?: string;
  miseEnAvant: boolean;
}

export interface Donnees {
  /** Upcoming sessions, soonest first. */
  aVenir: SeanceResume[];
  /** Machines and workstations, in their `ordre`. */
  machines: MachineResume[];
  /** News, most recent first. */
  actualites: ActualiteResume[];
  adhesion: {
    validite: string;
    formules: FormuleResume[];
    avantages: string[];
    conditions: string[];
    /** HelloAsso membership form. */
    lien: string;
  };
  horaires: { semaine: JourOuvert[]; lignes: LigneHoraires[]; samedi?: string; note?: string; fermetures: Fermeture[] };
  contact: {
    adresse: string[];
    telephone: string;
    telephoneLien: string;
    email: string;
    itineraire?: string;
    acces?: string;
  };
  /** Calendar subscription, on the host of the site's address in the settings: "webcal://lefablab.fr/agenda.ics". */
  abonnementAgenda: string;
  chiffres: { valeur: string; libelle: string; periode: string }[];
  partenaires: { nom: string; role?: string; url?: string; rang: string; logo?: ImageRef }[];
  /** Every image a block may show, by the value its field stores: "medias/photo.jpg" or "photos/cnc-crocodile". */
  images: Record<string, ImageRef>;
  /** Every page of the site ("/", "/agenda/"), for the editor to spot a link that leads nowhere. */
  adresses: string[];
  /** PDFs of the site, by address ("/documents/reglement.pdf"). */
  documents: string[];
  /** Pages of the page editor, for its page list. */
  pages: { id: string; titre: string; adresse: string }[];
}

/** Empty data: what a block sees before the editor has loaded the site's data. */
export const DONNEES_VIDES: Donnees = {
  aVenir: [],
  machines: [],
  actualites: [],
  adhesion: { validite: "", formules: [], avantages: [], conditions: [], lien: "" },
  horaires: { semaine: [], lignes: [], fermetures: [] },
  contact: { adresse: [], telephone: "", telephoneLien: "", email: "" },
  abonnementAgenda: "",
  chiffres: [],
  partenaires: [],
  images: {},
  adresses: [],
  documents: [],
  pages: [],
};
