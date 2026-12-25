import { describe, expect, it } from "vitest";
import { frenchSpacing } from "./typo.mjs";

describe("frenchSpacing", () => {
  it("binds French punctuation to the previous word", () => {
    expect(frenchSpacing("<h2>Le FabLab de Nîmes : un grand atelier</h2>")).toBe(
      "<h2>Le FabLab de Nîmes : un grand atelier</h2>",
    );
    expect(frenchSpacing("<p>Prêt ? Oui !</p>")).toBe("<p>Prêt ? Oui !</p>");
    expect(frenchSpacing("<p>« Membre fondateur »</p>")).toBe("<p>« Membre fondateur »</p>");
  });

  it("keeps a bullet with the word before it", () => {
    expect(frenchSpacing("<p>Apprendre • Fabriquer</p>")).toBe("<p>Apprendre • Fabriquer</p>");
  });

  it("leaves tags, attributes, scripts and styles alone", () => {
    const html = '<a title="a : b" href="/x?y=1">x</a><script>const a = b ? c : d;</script><style>a:hover{}</style>';
    expect(frenchSpacing(html)).toBe(html);
  });

  it("does not touch times, URLs or numbers", () => {
    const html = "<p>19:30 https://lefablab.fr 3:2</p>";
    expect(frenchSpacing(html)).toBe(html);
  });

  // "_" stands for a no-break space in the expected text.
  const insecables = (s: string) => s.replace(/_/g, "\u00a0");

  it("keeps times, time ranges and durations whole, and never starts a line with a middle dot", () => {
    expect(frenchSpacing("<p>Initiation · 18 h 30 – 20 h 30 · 2 h</p>")).toBe(
      insecables("<p>Initiation_· 18_h_30_–\u2060_20_h_30_· 2_h</p>"),
    );
    expect(frenchSpacing("<p>Ouvert · jusqu'à 18 h · sans rendez-vous</p>")).toBe(
      insecables("<p>Ouvert_· jusqu’à 18_h_· sans rendez-vous</p>"),
    );
    expect(frenchSpacing("<p>Mar. – ven. · 14 h – 18 h, 45 min, les 10 heures</p>")).toBe(
      insecables("<p>Mar. – ven._· 14_h_–\u2060_18_h, 45_min, les 10_heures</p>"),
    );
  });

  it("keeps « T-shirts » whole", () => {
    expect(frenchSpacing("<p>Flocage de T-shirts, un t-shirt</p>")).toBe(
      "<p>Flocage de T-\u2060shirts, un t-\u2060shirt</p>",
    );
    const html = "<p>Un short, un T-34, prêt-shirt</p>";
    expect(frenchSpacing(html)).toBe(html);
  });

  it("keeps sizes, prices and phone numbers whole", () => {
    expect(frenchSpacing("<p>1600 × 945 mm, 3 m × 1,2 m</p>")).toBe(insecables("<p>1600_×_945_mm, 3_m_×_1,2_m</p>"));
    expect(frenchSpacing("<p>25 €/h, 50 % du temps, 160 W</p>")).toBe(
      insecables("<p>25_€/h, 50_% du temps, 160_W</p>"),
    );
    expect(frenchSpacing('<a href="tel:+33980561408">09 80 56 14 08</a> ou 04 66 00 00 00')).toBe(
      insecables('<a href="tel:+33980561408">09_80_56_14_08</a> ou 04_66_00_00_00'),
    );
  });

  it("keeps thousands whole, with a narrow no-break space", () => {
    expect(frenchSpacing("<p>1 050 €, plus de 1 000 heures, 2 000 pour la Semaine, (1 500 000 points/s)</p>")).toBe(
      insecables("<p>1 050_€, plus de 1 000_heures, 2 000 pour la Semaine, (1 500 000 points/s)</p>"),
    );
    expect(frenchSpacing("<p>SIRET 831 104 716 00020</p>")).toBe("<p>SIRET 831 104 716 00020</p>");
  });

  it("leaves words that only begin like a unit, and other numbers, alone", () => {
    const html =
      "<p>2 mois, 3 machines, 10 gobelets, 2026 30 places, en 2025 100 enfants, laser CO2 160w, 1600h, x2h</p>";
    expect(frenchSpacing(html)).toBe(html);
  });

  it("binds an age to its years and a file to its weight", () => {
    expect(frenchSpacing("<p>Dès 8 ans, ou 1 an d’adhésion</p>")).toBe(
      insecables("<p>Dès 8_ans, ou 1_an d’adhésion</p>"),
    );
    expect(frenchSpacing("<p>PDF, 414 Ko · PDF, 8,7 Mo</p>")).toBe(insecables("<p>PDF, 414_Ko_· PDF, 8,7_Mo</p>"));
  });

  it("separates ? ! : typed glued to the word, but never touches ; nor addresses", () => {
    expect(frenchSpacing("<p>Que voulez-vous réparer? Super!!! Prix: 20 €</p>")).toBe(
      insecables("<p>Que voulez-vous réparer\u202f? Super\u202f!!! Prix_: 20_€</p>"),
    );
    const html = "<p>Papier &amp; Co, lefablab.fr/?p=12, index.php?id=3, https://lefablab.fr, 19:30</p>";
    expect(frenchSpacing(html)).toBe(html);
  });

  it("writes the typographic apostrophe in text, never in attributes or code", () => {
    expect(frenchSpacing("<h2>De l&#39;idée à l'objet</h2><p>aujourd&#x27;hui</p>")).toBe(
      "<h2>De l’idée à l’objet</h2><p>aujourd’hui</p>",
    );
    const html = `<img alt="l'atelier"><code>don't</code><p>'Fab' et l'</p>`;
    expect(frenchSpacing(html)).toBe(html);
  });

  it("writes times « 10 h 30 », as the site does", () => {
    expect(frenchSpacing("<p>10h30 à 12h, 7h, 24h/24</p>")).toBe(insecables("<p>10_h_30 à 12_h, 7_h, 24_h/24</p>"));
  });
});
