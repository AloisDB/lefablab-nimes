// Sections of the site drawn from shared data (Fiches et réglages) or holding forms and scripts. The page editor
// places them with the « Section du site » block and may change their headings; the site draws them with their
// Astro component (src/components/sections.ts). Headings left empty fall back to the ones below.

export interface DefSection {
  /** Name in the editor's list. */
  label: string;
  /** Where its content is changed, shown in the editor. */
  ou: string;
  surtitre: string;
  titre: string;
}

export const SECTIONS = {
  agenda: {
    label: "Agenda : ateliers à venir par mois, avec filtres",
    ou: "Fiches et réglages › Agenda",
    surtitre: "Mois par mois",
    titre: "Tous les rendez-vous",
  },
  calendrier: {
    label: "Agenda : le calendrier du mois",
    ou: "Fiches et réglages › Agenda",
    surtitre: "Calendrier",
    titre: "Les prochaines dates",
  },
  "machines-catalogue": {
    label: "Atelier partagé : les espaces et leurs machines",
    ou: "Fiches et réglages › Réglages › L'atelier partagé, et Fiches et réglages › Machines",
    surtitre: "Espace par espace",
    titre: "Les espaces et leurs machines",
  },
  faiseurs: {
    label: "Réseau de faiseurs : les fiches des entrepreneurs adhérents",
    ou: "Fiches et réglages › Partenaires (case « Fiche sur la page “Réseau de faiseurs” »)",
    surtitre: "Le réseau",
    titre: "Les entrepreneurs adhérents",
  },
  "club-entreprises": {
    label: "Club : les entreprises adhérentes",
    ou: "Fiches et réglages › Partenaires (case « Entreprise adhérente du club »)",
    surtitre: "Le club aujourd'hui",
    titre: "Les entreprises adhérentes",
  },
  "actualites-liste": {
    label: "Actualités : la liste des articles",
    ou: "Fiches et réglages › Actualités",
    surtitre: "Le journal de l'atelier",
    titre: "Toutes les actualités",
  },
  "projets-liste": {
    label: "Actions et projets : la liste",
    ou: "Fiches et réglages › Actions et projets",
    surtitre: "Ce que nous menons",
    titre: "Actions et projets",
  },
  "projets-laboratoire": {
    label: "Laboratoire : les projets, un par ligne",
    ou: "Fiches et réglages › Actions et projets (catégorie « Projet »)",
    surtitre: "Recherche et expérimentation",
    titre: "Nos projets",
  },
  equipe: {
    label: "Contact : l'équipe et l'organisation de l'association",
    ou: "Fiches et réglages › Réglages › L'association",
    surtitre: "Qui vous accueille",
    titre: "L'équipe et l'association",
  },
  "bureau-equipe": {
    label: "Le FabLab : bureau et équipe",
    ou: "Fiches et réglages › Réglages › L'association",
    surtitre: "Qui fait vivre le lieu",
    titre: "Le bureau et l'équipe",
  },
  "partenaires-detail": {
    label: "Partenaires : fiches détaillées avec logo",
    ou: "Fiches et réglages › Partenaires",
    surtitre: "Ils nous soutiennent",
    titre: "Financeurs et partenaires",
  },
  financeurs: {
    label: "Financeurs : fiches détaillées avec logo",
    ou: "Fiches et réglages › Partenaires (rang « Financeur »)",
    surtitre: "Ils rendent ces projets possibles",
    titre: "Nos financeurs",
  },
  suivre: {
    label: "Réseaux sociaux et newsletter",
    ou: "Fiches et réglages › Réglages › Le FabLab (réseaux sociaux, lettre d'information)",
    surtitre: "Garder le contact",
    titre: "Nous suivre",
  },
  "contact-formulaire": {
    label: "Contact : formulaire et coordonnées",
    ou: "Fiches et réglages › Réglages › Le FabLab (adresse, e-mail, téléphone, réseaux)",
    surtitre: "Nous écrire",
    titre: "Envoyer un message",
  },
  "documents-liste": {
    label: "Documents : la liste des PDF publics",
    ou: "Fiches et réglages › Documents PDF",
    surtitre: "À lire en ligne",
    titre: "Documents publics",
  },
} satisfies Record<string, DefSection>;

export type NomSection = keyof typeof SECTIONS;
