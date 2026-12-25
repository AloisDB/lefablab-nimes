// Astro components of the « Section du site » block (src/blocs/sections.ts), by name.
import type { NomSection } from "../blocs/sections";
import Agenda from "./sections/Agenda.astro";
import Calendrier from "./sections/Calendrier.astro";
import Faiseurs from "./sections/Faiseurs.astro";
import Laboratoire from "./sections/Laboratoire.astro";
import Suivre from "./sections/Suivre.astro";
import Machines from "./sections/Machines.astro";
import Actualites from "./sections/Actualites.astro";
import Projets from "./sections/Projets.astro";
import BureauEquipe from "./sections/BureauEquipe.astro";
import PartenairesDetail from "./sections/PartenairesDetail.astro";
import Contact from "./sections/Contact.astro";
import Documents from "./sections/Documents.astro";

export const COMPOSANTS: Record<NomSection, (props: { nom: NomSection; surtitre: string; titre: string }) => unknown> =
  {
    agenda: Agenda,
    calendrier: Calendrier,
    "machines-catalogue": Machines,
    faiseurs: Faiseurs,
    "club-entreprises": Faiseurs,
    "actualites-liste": Actualites,
    "projets-liste": Projets,
    "projets-laboratoire": Laboratoire,
    equipe: BureauEquipe,
    "bureau-equipe": BureauEquipe,
    "partenaires-detail": PartenairesDetail,
    financeurs: PartenairesDetail,
    suivre: Suivre,
    "contact-formulaire": Contact,
    "documents-liste": Documents,
  };
