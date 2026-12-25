// Calls to the editor's API (editeur/public/api.php): same protocol and checks as the form editor (Decap proxy).
export interface Reglages {
  /** api.php address, with the session key. */
  api: string;
  /** Address of the public site, without trailing slash. */
  site: string;
  /** Page being edited: contenu/pages/<page>.json. */
  page: string;
  /** Other screens of the editor: its home and the form editor (fiches). */
  liens?: { accueil?: string; fiches?: string };
}

export async function appel<T>(api: string, action: string, params: Record<string, unknown>): Promise<T> {
  const reponse = await fetch(api, {
    method: "POST",
    headers: { "Content-Type": "application/json; charset=utf-8" },
    body: JSON.stringify({ action, params }),
  });
  const corps = await reponse.json().catch(() => ({ error: `réponse illisible de l'éditeur (${reponse.status})` }));
  if (!reponse.ok) throw new Error((corps as { error?: string }).error ?? `erreur ${reponse.status}`);
  return corps as T;
}

export interface Entree {
  data: string | null;
  file: { path: string; id: string | null };
}

export interface Etat {
  etat: "inconnu" | "attente" | "ok" | "erreur";
  date?: string;
  message?: string;
}

/** Name an uploaded file gets in contenu/medias: lower case, no accents or spaces, made unique by the time. */
export function nomMedia(
  nom: string,
  maintenant = Date.now(),
  extensions = ["png", "jpg", "jpeg", "webp", "avif", "gif"],
): string | null {
  const point = nom.lastIndexOf(".");
  const ext = nom.slice(point + 1).toLowerCase();
  if (point < 0 || !extensions.includes(ext)) return null;
  const base =
    nom
      .slice(0, point)
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "")
      .slice(0, 60) || "image";
  return `medias/${base}-${maintenant.toString(36)}.${ext}`;
}
