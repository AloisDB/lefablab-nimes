import { describe, expect, test } from "vitest";
import { liensCasses } from "./liens.mjs";

describe("liensCasses", () => {
  const pages = new Map([
    [
      "/",
      '<a href="/agenda/">Agenda</a> <a href="#haut">Haut</a> <h1 id="haut">x</h1> <img src="/logo.png" srcset="/logo.png 1x, /logo@2x.png 2x">',
    ],
    [
      "/agenda/",
      '<a href="/contact/?sujet=Autre#form">Écrire</a> <a href="/admin/pages.php?page=accueil">Éditeur</a> <a href="/reserver/#bois">Réserver</a>',
    ],
    [
      "/contact/",
      '<form id="form"></form> <a href="https://example.org/">Dehors</a> <a href="mailto:a@example.org">Mail</a>',
    ],
  ]);
  const fichiers = new Set(["/logo.png", "/logo@2x.png"]);

  test("a sound site has no broken target; the editor and outside links are not checked", () => {
    expect(liensCasses(pages, fichiers)).toEqual([]);
  });

  test("refuses a target that is a script or inline data, however it is written", () => {
    const piege = new Map(pages);
    piege.set(
      "/label/",
      '<a href="javascript:alert(1)">x</a> <a href="&#106;avascript:alert(1)">y</a> <img src="data:text/html,x"> <a href="//exemple.org">z</a> <a href="tel:+33400000000">t</a>',
    );
    expect(liensCasses(piege, fichiers)).toEqual([
      "page /label/ : lien refusé « javascript:alert(1) » : adresse web, e-mail, téléphone ou page du site attendue",
      "page /label/ : lien refusé « &#106;avascript:alert(1) » : adresse web, e-mail, téléphone ou page du site attendue",
      "page /label/ : lien refusé « data:text/html,x » : adresse web, e-mail, téléphone ou page du site attendue",
      "page /label/ : lien refusé « //exemple.org » : adresse web, e-mail, téléphone ou page du site attendue",
    ]);
  });

  test("reports a missing page, a missing file and a missing anchor", () => {
    const casse = new Map(pages);
    casse.set(
      "/label/",
      '<a href="/nulle-part/">x</a> <video poster="/affiche.jpg"></video> <a href="/contact/#absent">y</a>',
    );
    expect(liensCasses(casse, fichiers)).toEqual([
      "page /label/ : le lien « /nulle-part/ » ne mène à aucune page ni à aucun fichier du site",
      "page /label/ : le lien « /affiche.jpg » ne mène à aucune page ni à aucun fichier du site",
      "page /label/ : le lien « /contact/#absent » vise un endroit qui n'existe plus sur la page /contact/",
    ]);
  });

  test("reads the image sets React writes in camel case", () => {
    const casse = new Map(pages);
    casse.set(
      "/label/",
      '<link rel="preload" as="image" imageSrcSet="/absente-1.webp 480w"> <img src="/logo.png" srcSet="/absente-2.webp 480w, /logo.png 960w">',
    );
    expect(liensCasses(casse, fichiers)).toEqual([
      "page /label/ : le lien « /absente-1.webp » ne mène à aucune page ni à aucun fichier du site",
      "page /label/ : le lien « /absente-2.webp » ne mène à aucune page ni à aucun fichier du site",
    ]);
  });

  test("checks a link to the site written in full, as pasted from the old site", () => {
    const colle = new Map(pages);
    colle.set(
      "/label/",
      '<a href="https://lefablab.fr/agenda/">a</a> <a href="http://www.lefablab.fr">b</a> <a href="https://lefablab.fr#haut">c</a> ' +
        '<a href="https://lefablab.fr/agenda/atelier-reparation-22-event-7726/">d</a> <a href="http://lefablab.fr/contact/#absent">e</a> ' +
        '<a href="https://lefablab.fr.exemple.org/x/">f</a> <a href="https://exemple.org/lefablab.fr/x/">g</a>',
    );
    expect(liensCasses(colle, fichiers)).toEqual([
      "page /label/ : le lien « /agenda/atelier-reparation-22-event-7726/ » ne mène à aucune page ni à aucun fichier du site",
      "page /label/ : le lien « /contact/#absent » vise un endroit qui n'existe plus sur la page /contact/",
    ]);
  });
});
