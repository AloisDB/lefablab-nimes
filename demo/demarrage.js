// The page every address of the tool answers with until the service worker is there (demo/service.js): installs it, then
// asks for the same address again.
const etat = document.querySelector("[data-etat]");
const dire = (texte) => (etat.textContent = texte);
const ESSAIS = "demo-essais";
const AILLEURS = `Ouvrez cette adresse dans Safari, Chrome, Edge ou Firefox : ${location.href} La démonstration ne marche ni à l’intérieur d’une autre application (Messenger, Instagram…), ni en navigation privée.`;

async function installer() {
  if (location.pathname.startsWith("/demo/ouverture")) return location.replace("/demo/");
  if (!("serviceWorker" in navigator)) return dire(AILLEURS);
  // Installed, and yet this page shows again and again: the browser does not let it answer.
  const passages = (sessionStorage.getItem(ESSAIS) ?? "").split(",").filter((t) => Number(t) > Date.now() - 30_000);
  if (passages.length > 2) {
    sessionStorage.removeItem(ESSAIS);
    return dire(AILLEURS);
  }
  const inscription = await navigator.serviceWorker.register("/demo-service.js", { scope: "/" });
  const nouveau = inscription.installing ?? inscription.waiting ?? inscription.active;
  await new Promise((ok, non) => {
    const suivre = () => {
      if (nouveau.state === "activated") ok();
      if (nouveau.state === "redundant") non(new Error("installation refusée"));
    };
    nouveau.addEventListener("statechange", suivre);
    suivre();
  });
  sessionStorage.setItem(ESSAIS, [...passages, Date.now()].join());
  location.reload();
}

installer().catch((erreur) => {
  console.error(erreur);
  dire("Le téléchargement n’a pas abouti. Vérifiez la connexion, puis rechargez la page.");
});
