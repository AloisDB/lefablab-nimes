// Announcement strip past its last day in Nîmes but not rebuilt since: it goes before it is painted, so nothing jumps.
// Classic script right after the strip (src/components/layout/Header.astro); a file, not inline, for the site's CSP.
// Same test as joursAvant (src/lib/dates.ts), which a script outside the bundle cannot import.
(function () {
  var bande = document.querySelector(".annonce[data-jusqua]");
  var jour = new Intl.DateTimeFormat("en-CA", {
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    timeZone: "Europe/Paris",
  });
  if (bande && jour.format(new Date()) > bande.getAttribute("data-jusqua")) bande.remove();
})();
