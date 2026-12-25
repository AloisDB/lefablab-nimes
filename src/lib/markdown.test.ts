import { markdownToHtml } from "satteri";
import { describe, expect, test } from "vitest";
import { codeDansMarkdown, resumeDansLeTexte, titresSousLeH1 } from "./markdown.mjs";

describe("codeDansMarkdown: editor content is never code", () => {
  test.each([
    "<script>alert(1)</script>",
    "Bonjour <img src=x onerror=alert(1)>",
    "Un lien <javascript:alert(1)> automatique",
    "[ici](javascript:alert(1))",
    "[ici]( JaVaScript:alert(1))",
    "[ici](java&#x09;script:alert(1))",
    "[ici](data:text/html,x)",
    "[ici](//exemple.org)",
    "![image](vbscript:x)",
    "[ici][ref]\n\n[ref]: javascript:alert(1)",
    "> [ici][ref]\n>\n> [ref]: javascript:alert(1)",
    "- [ici][ref]\n\n  [ref]: javascript:alert(1)",
    "[ici][a\\]b]\n\n[a\\]b]: javascript:alert(1)",
    "[ici][ref]\n\n[ref]:\njavascript:alert(1)",
    "> [ici][ref]\n>\n> [ref]:\n> javascript:alert(1)",
  ])("refuses %s", (texte) => {
    expect(codeDansMarkdown(texte)).not.toBeNull();
  });

  test.each([
    "Moins de 5 € < 10 €, et <3 pour le réseau.",
    "Les data : un enjeu. Voir [l'agenda](https://lefablab.fr/agenda/), [nous écrire](mailto:maker@lefablab.fr), [adhérer](/adherer/) ou [la fiche](#fiche).",
    "Appelez le [09 80 56 14 08](tel:+33980561408).",
    "## Titre\n\n- un point\n- **gras** et *italique*\n\n> une citation",
    "[ici][ref]\n\n[ref]: https://lefablab.fr/",
    "> [ici][ref]\n>\n> [ref]: https://lefablab.fr/",
    // What the online editor writes for a link whose text is its address.
    "Voir <https://fab.cba.mit.edu/> ou <mailto:maker@lefablab.fr>.",
  ])("accepts plain content: %s", (texte) => {
    expect(codeDansMarkdown(texte)).toBeNull();
  });
});

describe("titresSousLeH1: the headings of a text start under the page's h1", () => {
  // The site's pipeline: Astro's default Sätteri processor, with the plugin (astro.config.mjs).
  const html = async (texte: string) =>
    (await markdownToHtml(texte, { hastPlugins: [titresSousLeH1] })).html.replace(/\n/g, "");

  test("moves texts taken from WordPress, which start at ###, up to h2, keeping their outline", async () => {
    expect(await html("Intro\n\n### Programme\n\n#### Matin\n\n> ### Cité")).toBe(
      "<p>Intro</p><h2>Programme</h2><h3>Matin</h3><blockquote><h2>Cité</h2></blockquote>",
    );
  });

  test("never leaves a second h1 in a page, and keeps h6 the lowest level", async () => {
    expect(await html("# Un\n\n## Deux\n\n###### Six")).toBe("<h2>Un</h2><h3>Deux</h3><h6>Six</h6>");
  });

  test("leaves texts that already start at h2, or have no heading, as they are, each text on its own", async () => {
    expect(await html("### Seul")).toBe("<h2>Seul</h2>");
    expect(await html("## Deux\n\n### Trois")).toBe("<h2>Deux</h2><h3>Trois</h3>");
    expect(await html("Pas de titre.")).toBe("<p>Pas de titre.</p>");
  });
});

describe("resumeDansLeTexte: a summary already in the text is not shown twice", () => {
  test("finds a summary cut short by WordPress, whatever the apostrophes, Markdown and link addresses", () => {
    const corps =
      "Pour la **deuxième année**, le [programme WI-Filles](https://exemple.org/l-x) s’adresse aux filles de 14 à 17 ans.";
    expect(resumeDansLeTexte("Pour la deuxième année, le programme WI-Filles s'adresse aux filles de 14…", corps)).toBe(
      true,
    );
  });

  test("finds it further on, in the second paragraph", () => {
    expect(
      resumeDansLeTexte(
        "L’AG a été l’occasion de faire le bilan.",
        "### Notre AG\n\nMerci à tous.\n\nL'AG a été l'occasion de faire le bilan de l'année.",
      ),
    ).toBe(true);
  });

  test("keeps a summary written apart from the text, and an empty one", () => {
    expect(
      resumeDansLeTexte(
        "Une imprimante résine rejoint l’atelier.",
        "Depuis lundi, la Form 3 est installée au pôle 3D.",
      ),
    ).toBe(false);
    expect(resumeDansLeTexte(" … ", "Un texte.")).toBe(false);
  });
});
