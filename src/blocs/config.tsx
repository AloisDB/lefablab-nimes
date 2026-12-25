// The page editor's set of blocks, shared by the editor (src/editeur-pages) and the site build (src/blocs/rendu.tsx).
import type { Config } from "@puckeditor/core";
import { PremierEcran, Portes } from "./accueil";
import {
  DernieresActualites,
  Formules,
  HorairesAcces,
  MachinesALaUne,
  Partenaires,
  ProchainsRendezVous,
  TableauTarifs,
} from "./atelier";
import { BandeBouton, BandePhoto, Chiffres, DocumentPdf, Etapes } from "./bandes";
import { texte } from "./champs";
import { Activites, Diaporama, Frise, Rubriques } from "./espaces";
import { Fenetre } from "./fenetre";
import { BandeauPage, Section } from "./pages";
import { TableauComparatif } from "./tableau";
import { BlocTexte, Cartes, Citation, DeuxColonnes, Questions, Tuiles } from "./textes";

export const BLOCS = {
  PremierEcran,
  BandeauPage,
  Texte: BlocTexte,
  Cartes,
  Tuiles,
  Etapes,
  Questions,
  TableauComparatif,
  DeuxColonnes,
  BandePhoto,
  BandeBouton,
  Citation,
  DocumentPdf,
  Fenetre,
  Portes,
  Rubriques,
  Activites,
  Frise,
  ProchainsRendezVous,
  MachinesALaUne,
  TableauTarifs,
  Formules,
  DernieresActualites,
  Diaporama,
  HorairesAcces,
  Chiffres,
  Partenaires,
  Section,
};

export type NomBloc = keyof typeof BLOCS;

/** Settings of the page itself (root of contenu/pages/<id>.json); src/data/pages.ts reads them, its own values as fallback. */
export const CHAMPS_PAGE = {
  titre: texte("Titre de la page (onglet du navigateur, résultats de recherche)", { enLigne: false }),
  description: texte("Description (texte sous le titre dans les résultats de recherche et les partages)", {
    long: true,
    enLigne: false,
  }),
};

export const config = {
  root: { fields: CHAMPS_PAGE },
  components: BLOCS,
  categories: {
    mise: {
      title: "Mise en page",
      components: [
        "PremierEcran",
        "BandeauPage",
        "Texte",
        "Cartes",
        "Tuiles",
        "Etapes",
        "Questions",
        "TableauComparatif",
        "DeuxColonnes",
        "BandePhoto",
        "BandeBouton",
        "Citation",
        "DocumentPdf",
        "Fenetre",
        "Portes",
        "Rubriques",
        "Activites",
        "Frise",
      ],
    },
    site: {
      title: "Contenus du site (Fiches et réglages)",
      components: [
        "ProchainsRendezVous",
        "MachinesALaUne",
        "TableauTarifs",
        "Formules",
        "DernieresActualites",
        "Diaporama",
        "HorairesAcces",
        "Chiffres",
        "Partenaires",
        "Section",
      ],
    },
  },
} as unknown as Config;
