import { execFileSync } from "node:child_process";
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, existsSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import { TYPES, absents, changements, entrees } from "./changements-wordpress.mjs";

const lire = (chemin: string) => readFileSync(new URL(chemin, import.meta.url), "utf8");
const NGINX = lire("./nginx-lefablab.conf");
const POOL = lire("./php-fpm-lefablab.conf");
const INSTALLER = lire("./installer.sh");
/** The value installer.sh gives a setting of its own. */
const defaut = (nom: string) => INSTALLER.match(new RegExp(`^${nom}="\\$\\{${nom}:-([^}]+)\\}"`, "m"))?.[1];
/** A block of nginx-lefablab.conf, from its first line to the brace that closes it at the same depth. */
function bloc(entete: string): string {
  const debut = NGINX.indexOf(`${entete} {\n`);
  if (debut < 0) return "";
  const marge = NGINX.slice(NGINX.lastIndexOf("\n", debut) + 1, debut);
  return NGINX.slice(debut, NGINX.indexOf(`\n${marge}}\n`, debut));
}

/** The old-address map of nginx, read as nginx does: regex patterns, first match wins. */
function regles(conf: string): Array<[RegExp, string]> {
  const bloc = conf.match(/map \$uri \$lefablab_ancienne_adresse \{([\s\S]*?)\n\}/)?.[1] ?? "";
  return bloc
    .split("\n")
    .map((ligne) => ligne.trim())
    .filter((ligne) => ligne && !ligne.startsWith("#") && !ligne.startsWith("default"))
    .map((ligne) => {
      const m = ligne.match(/^(?:"~([^"]+)"|~(\S+))\s+(\S+);$/);
      // nginx refuses a pattern with braces that is not quoted.
      if (!m || (m[2] ?? "").includes("{")) throw new Error(`règle illisible pour nginx : ${ligne}`);
      return [new RegExp(m[1] ?? m[2]), m[3]];
    });
}

function nouvelleAdresse(uri: string): string {
  for (const [motif, valeur] of regles(NGINX)) {
    const g = uri.match(motif);
    if (!g) continue;
    const capture = (nom: string) => (/^\d$/.test(nom) ? g[Number(nom)] : g.groups?.[nom]) ?? "";
    return valeur.replace(/\$([a-z]+|\d)/g, (_, nom: string) => capture(nom));
  }
  return "";
}

const ids = (dossier: string, extension: string) =>
  readdirSync(new URL(`../contenu/${dossier}/`, import.meta.url))
    .filter((nom) => nom.endsWith(extension))
    .map((nom) => nom.slice(0, -extension.length));

describe("old WordPress addresses (nginx map)", () => {
  it.each([
    ["/agenda/2026-12/atelier-reparation-24-event-7733/", "/agenda/atelier-reparation-24-event-7733/"],
    ["/agenda/2027-01/", "/agenda/"],
    ["/agenda/evenements-passes/", "/agenda/"],
    ["/agenda/atelier-formation/", "/agenda/"],
    ["/les-evenements-par-lieu/le-fablab/", "/agenda/"],
    ["/stage-d-ete-deviens-un-bricoleur-ecolo-du-20-au-22-juillet-2022/", "/agenda/"],
    ["/le-blog/actu/", "/le-blog/"],
    ["/le-blog/page/2/", "/le-blog/"],
    ["/auteur/com/", "/le-blog/"],
    ["/archives-du-blog/2019/", "/le-blog/"],
    ["/actions-et-projets/projets/", "/actions-et-projets/"],
    ["/les-realisations/precious-plastic-action-1649/", "/actions-et-projets/precious-plastic-action-1649/"],
    ["/actions/covid19/", "/actions-et-projets/covid19-action-1656/"],
    ["/les-outils-par-categorie/decoupe-laser/", "/machines/"],
    ["/feed/", "/le-blog/rss.xml"],
    ["/le-blog/feed/", "/le-blog/rss.xml"],
    ["/feed/atom/", "/le-blog/rss.xml"],
    ["/agenda/feed/", "/agenda/"],
    ["/event/feed/", "/agenda/"],
    ["/commentaires/feed/", "/le-blog/rss.xml"],
    ["/comments/feed/", "/le-blog/rss.xml"],
    ["/wp-sitemap.xml", "/sitemap-index.xml"],
    ["/wp-sitemap-posts-aw_event-1.xml", "/sitemap-index.xml"],
    ["/sitemap_index.xml", "/sitemap-index.xml"],
    [
      "/wp-content/uploads/2020/07/2017-06-21-statuts-les-incroyables-possibles.pdf",
      "/documents/statuts-les-incroyables-possibles-2017.pdf",
    ],
  ])("%s → %s", (ancienne, nouvelle) => {
    expect(nouvelleAdresse(ancienne)).toBe(nouvelle);
  });

  it("leaves past workshops that were not taken over in 404 (no « soft 404 » to the agenda)", () => {
    expect(nouvelleAdresse("/agenda/participez-au-developpement-du-fablab-event-342/")).toBe("");
    expect(nouvelleAdresse("/tag/fablab/")).toBe("");
  });

  it("never captures an address of the new site", () => {
    const adresses = [
      ...ids("actualites", ".md").map((id) => `/le-blog/${id}/`),
      ...ids("evenements", ".md").flatMap((id) => [`/agenda/${id}/`, `/agenda/${id}.ics`]),
      ...ids("projets", ".md").map((id) => `/actions-et-projets/${id}/`),
      ...ids("machines", ".json").map((id) => `/machines/${id}/`),
      ...ids("pages", ".json").map((id) => `/${id}/`),
      ...ids("medias", ".pdf").map((nom) => `/documents/${nom}.pdf`),
      ...[
        "/",
        "/admin/reservations/",
        "/reserver/",
        "/reserver/machine.php",
        "/agenda/",
        "/le-blog/",
        "/le-blog/rss.xml",
        "/agenda.ics",
        "/sitemap-index.xml",
        "/sitemap-0.xml",
      ],
    ];
    expect(adresses.filter((adresse) => nouvelleAdresse(adresse) !== "")).toEqual([]);
  });

  it("sends the statutes to a document the site publishes", () => {
    const statuts = new URL("../contenu/medias/statuts-les-incroyables-possibles-2017.pdf", import.meta.url);
    expect(existsSync(statuts)).toBe(true);
  });
});

describe("server files that must agree", () => {
  it("lets the browser complete redirects on https://lefablab.fr (nginx listens on 8080 behind Caddy)", () => {
    expect(NGINX).toMatch(/^\s*absolute_redirect off;$/m);
  });

  it("serves PHP through the FabLab's own pool, run by the installer's web user", () => {
    const socket = POOL.match(/^listen = (\S+)$/m)?.[1];
    expect(socket).toBe("/run/php/lefablab.sock");
    const passages = NGINX.match(/fastcgi_pass unix:(\S+);/g);
    // The editor, its api.php, the bookings and /contact.php.
    expect(passages).toEqual(Array(4).fill(`fastcgi_pass unix:${socket};`));
    expect(POOL).toMatch(new RegExp(`^user = ${defaut("WEB_USER")}$`, "m"));
  });

  it("keeps PHP out of the shared /tmp, where another account could take the contact form's counters' place", () => {
    expect(POOL).toMatch(/^php_admin_value\[open_basedir\] = \/srv\/lefablab\/$/m);
    expect(defaut("TMP_DIR")).toMatch(/^\/srv\/lefablab\/\w+$/);
    for (const reglage of ["sys_temp_dir", "upload_tmp_dir"]) {
      expect(POOL).toContain(`\nphp_admin_value[${reglage}] = ${defaut("TMP_DIR")}\n`);
    }
  });

  it("takes 64 MB at /admin/api.php only, the one page that receives images and PDFs", () => {
    expect(bloc("location = /admin/api.php")).toContain("client_max_body_size 64m;");
    expect(bloc("location ^~ /admin/")).toMatch(/^ {8}client_max_body_size 3m;$/m); // a CSV of 2 MB at most
    expect(NGINX.match(/client_max_body_size \S+;/g)?.sort()).toEqual(
      ["3m", "64k", "64k", "64m"].map((taille) => `client_max_body_size ${taille};`),
    );
    expect(POOL).toMatch(/^php_admin_value\[post_max_size\] = 64M$/m);
  });

  it("keeps PHP's messages in a log of their own, without addresses, for six months", () => {
    expect(POOL).toContain(`\nphp_admin_value[error_log] = ${defaut("PHP_LOG")}\n`);
    expect(POOL).toMatch(/^php_admin_flag\[display_errors\] = off$/m);
    // What nginx itself writes in error.log holds whole addresses, one-time links included. A PHP that is stopped is
    // of level "crit" (connect() failed (2: No such file or directory)): only "alert" keeps it out.
    for (const dossier of ["admin", "reserver"]) {
      expect(bloc(`location ^~ /${dossier}/`)).toMatch(
        /^ {8}error_log \/var\/log\/nginx\/lefablab\/error\.log alert;$/m,
      );
    }
  });

  it("logs this site where the installer's six-month rotation looks", () => {
    const dossier = defaut("LOG_DIR");
    expect(NGINX).toContain(`access_log ${dossier}/access.log lefablab;`);
    expect(INSTALLER.match(/^\trotate 183$/gm)).toHaveLength(2); // nginx's logs, PHP's
    // logrotate only looks at the age of the old copies on a day it rotates: an empty log rotates too.
    expect(INSTALLER.match(/^\tifempty$/gm)).toHaveLength(2);
    expect(INSTALLER).not.toContain("notifempty");
    // After each rotation nginx's workers (www-data) reopen the logs themselves: unable to enter the folder, they
    // would write on in the rotated file for ever, past the six months.
    expect(INSTALLER).toContain('install -d -m 0750 -o root -g www-data "$LOG_DIR"');
  });

  it("never logs the parameters of an address, nor where a visitor of the editor or the bookings comes from", () => {
    // One log line as nginx writes it: the format's variables, through the maps (first regex that matches, else default).
    const valeur = (nom: string, v: Record<string, string>): string => {
      const [, source, corps] = NGINX.match(new RegExp(`map \\$(\\w+) \\$${nom} \\{\\n([\\s\\S]*?)\\n\\}`)) ?? [];
      if (!source) return v[nom] ?? "";
      const rendre = (r: string) => (r.startsWith("$") ? valeur(r.slice(1), v) : r.replaceAll('"', ""));
      const entree = valeur(source, v);
      for (const [, motif, resultat] of corps.matchAll(/^\s*"?~(\S+?)"?\s+(\S+);$/gm)) {
        const m = entree.match(new RegExp(motif));
        if (m) return m.groups?.[resultat.slice(1)] ?? rendre(resultat);
      }
      return rendre(corps.match(/default (\S+);/)?.[1] ?? "");
    };
    const format = (NGINX.match(/log_format lefablab ([^;]+);/)?.[1] ?? "").matchAll(/'([^']*)'/g);
    const modele = [...format].map((m) => m[1]).join("");
    const ligne = (request_uri: string, http_referer = "", uri = request_uri.split("?")[0]) => {
      const v = { uri, request_uri, http_referer, request_method: "GET", status: "200" };
      return modele.replace(/\$(\w+)/g, (_, nom: string) => valeur(nom, v));
    };
    const lien = "https://lefablab.fr/reserver/motdepasse.php?jeton=secret";
    expect(ligne("/reserver/motdepasse.php?jeton=secret", lien)).toContain('"GET /reserver/motdepasse.php ');
    for (const [adresse, origine] of [
      ["/reserver/motdepasse.php?jeton=secret", lien],
      ["/admin/invitation.php?jeton=secret", "https://lefablab.fr/admin/"],
      ["/admin/reservations/membres.php?q=secret", "https://lefablab.fr/admin/reservations/membres.php?q=secret"],
    ]) {
      expect(ligne(adresse, origine)).not.toContain("secret");
      expect(ligne(adresse, origine)).toContain(' "-" "'); // no page of origin
    }
    // Not found: nginx then answers with another file, whose address $uri becomes.
    expect(ligne("/reserver/absente.php", "https://lefablab.fr/reserver/seances.php", "/404.html")).toContain(' "-" "');
    // From those pages to the site (their footer leads to « Confidentialité »): the page, without its parameters.
    expect(ligne("/confidentialite/", lien)).toContain('"https://lefablab.fr/reserver/motdepasse.php"');
    expect(ligne("/agenda/", "https://exemple.org/page")).toContain('"https://exemple.org/page"');
    expect(ligne("/agenda/")).toContain(' "-" "');
    // error.log always writes whole addresses: the refusals of limit_req stay out of it.
    expect(NGINX).toMatch(/^ {4}limit_req_log_level notice;$/m);
  });

  it("limits each visitor on every PHP page, not on the styles, fonts and images", () => {
    const [entete, serveur] = NGINX.split(/^server \{$/m);
    expect(entete).toMatch(/^limit_req_zone \$lefablab_visiteur zone=lefablab_pages:1m rate=10r\/s;$/m);
    expect(serveur).toMatch(/^ {4}limit_req_status 429;$/m);
    for (const dossier of ["admin", "reserver"]) {
      expect(serveur).toContain(
        `location ~ ^/${dossier}/(?<lefablab_script>.+\\.php)$ {\n            limit_req zone=lefablab_pages burst=40 nodelay;\n`,
      );
    }
    for (const page of ["/admin/api.php", "/contact.php"]) {
      expect(bloc(`location = ${page}`)).toMatch(/^\s+limit_req zone=lefablab_pages burst=40 nodelay;$/m);
    }
    expect(NGINX.match(/limit_req zone=/g)).toHaveLength(NGINX.match(/fastcgi_pass /g)!.length);
  });

  it("counts an IPv6 visitor by /64, as the PHP pages do (session::reseau)", () => {
    const corps = NGINX.match(/map \$binary_remote_addr \$lefablab_visiteur \{\n([\s\S]*?)\n\}/)?.[1] ?? "";
    expect(corps).toMatch(/^ {4}default \$binary_remote_addr;$/m);
    const [, motif, nom] = corps.match(/^ {4}"~(.+)" \$(\w+);$/m) ?? [];
    // $binary_remote_addr: 4 bytes in IPv4, 16 in IPv6; one character for each byte, as nginx matches them.
    const cle = (...octets: number[]) => {
      const adresse = String.fromCharCode(...octets);
      return adresse.match(new RegExp(motif))?.groups?.[nom] ?? adresse;
    };
    const ipv6 = (reseau: number, ...hote: number[]) =>
      cle(0x20, 0x01, 0x0d, 0xb8, 0, 0, 0, reseau, ...Array(8 - hote.length).fill(0), ...hote);
    expect(ipv6(1, 1)).toHaveLength(8);
    expect(ipv6(1, 0xff, 0xff, 0x0a, 0, 0, 0, 0, 6)).toBe(ipv6(1, 1)); // 0x0a: a line end like any other byte
    expect(ipv6(2, 1)).not.toBe(ipv6(1, 1));
    expect(cle(192, 0, 2, 10)).toHaveLength(4);
    // ::ffff:192.0.2.1, an IPv4 address: its /64 would be everybody's.
    const mappee = (dernier: number) => cle(...Array(10).fill(0), 0xff, 0xff, 192, 0, 2, dernier);
    expect(mappee(1)).not.toBe(mappee(2));
    // That map runs after the choice of the location and before the page: its captures replace $1. Only a named one
    // still holds the page's name when nginx gives it to PHP.
    expect(NGINX).not.toMatch(/\$\d/);
  });

  it("asks browsers to check pages again at each visit, not to keep them for a guessed time", () => {
    expect(NGINX).toMatch(/location \/ \{\s*expires epoch;/);
    expect(NGINX).toMatch(/location ~ \\\.ics\$ \{[^}]*expires epoch;/);
  });

  it("names each address to adapt once, under two different names", () => {
    expect(lire("./Caddyfile").match(/ADRESSE_DU_BACKEND/g)).toHaveLength(2); // the comment, then reverse_proxy
    expect(NGINX.match(/set_real_ip_from (\S+);/)?.[1]).toBe("ADRESSE_DE_CADDY");
    expect(lire("./Caddyfile")).not.toContain("192.168.1.X");
  });

  it("gives up on a mail server that does not answer, and tries again every two minutes", () => {
    expect(lire("./LISEZMOI.txt").match(/^defaults$[\s\S]*?^```$/m)?.[0]).toMatch(/^timeout 10$/m);
    expect(INSTALLER).toMatch(/^\*\/2 \* \* \* \* \$WEB_USER .* entretien /m);
  });

  it("delivers both guides, named where the administrator reads", () => {
    for (const [guide, livre] of [
      ["guide-editeur.md", "GUIDE-EDITEUR.md"],
      ["guide-reservations.md", "GUIDE-RESERVATIONS.md"],
    ]) {
      expect(existsSync(new URL(`../docs/${guide}`, import.meta.url))).toBe(true);
      expect(lire("./deploy.sh")).toContain(`rsync -a docs/${guide} "$STAGE/${livre}"`);
      expect(lire("./LISEZMOI.txt")).toContain(livre);
      expect(INSTALLER).toContain(livre);
    }
  });

  it("rebuilds the site each night, so that the agenda follows the date", () => {
    expect(INSTALLER).toContain("7 0 * * * $BUILD_USER bash $SOURCE_DIR/deploy/publier.sh --jour");
  });
});

describe("installer's server setup, run as installer.sh runs it (direct call under set -euo pipefail)", () => {
  const debut = INSTALLER.indexOf("server_setup() {");
  const fonction = INSTALLER.slice(debut, INSTALLER.indexOf("\ninstallation\n", debut));
  // root's commands stubbed: sudo runs the command as is, install only makes the folder (-d) or an empty file.
  const script = [
    "set -euo pipefail",
    'sudo() { shift 2; "$@"; }',
    'install() { if [[ "$1" == -d ]]; then mkdir -p "${@: -1}"; else : > "${@: -1}"; fi; }',
    fonction,
  ];
  const lancer = (t: string) =>
    execFileSync("bash", ["-c", [...script, "server_setup"].join("\n")], {
      env: {
        PATH: "/usr/bin:/bin",
        LOG_DIR: join(t, "log"),
        LOGROTATE: join(t, "logrotate"),
        PHP_LOG: join(t, "php", "php.log"),
        TMP_DIR: join(t, "tmp"),
        MSMTP_CONF: join(t, "msmtprc"),
        BACKUP_DIR: join(t, "sauvegardes"),
        CRON_BACKUP: join(t, "cron"),
        NGINX_SITES: join(t, "sites-enabled"),
        LIVE_MARK: join(t, "en-service"),
        CONTENT_DIR: "/srv/lefablab/contenu",
        DATA_DIR: "/srv/lefablab/editeur-donnees",
        EDITEUR_DIR: "/srv/lefablab/editeur",
        WEB_USER: "lefablab-web",
        PHP: "php",
      },
      stdio: "pipe",
    });

  it("writes the nightly backup on the first install, then keeps the off-server copy at each update", () => {
    const t = mkdtempSync(join(tmpdir(), "lefablab-"));
    writeFileSync(join(t, "en-service"), "");
    const cron = () => readFileSync(join(t, "cron"), "utf8");
    lancer(t); // no backup schedule yet: the installer must not stop there
    expect(cron()).toMatch(/^40 3 \* \* \* root bash \/srv\/lefablab\/editeur\/outils\/sauvegarde\.sh /m);
    // An empty value without quotes makes the cron of Debian 12 and Ubuntu 24.04 ignore the whole file.
    expect(cron()).toMatch(/^COPIE_DISTANTE=""$/m);
    // The administrator writes the value as LISEZMOI.txt shows it, without quotes; updates keep it, quoted once.
    writeFileSync(join(t, "cron"), cron().replace(/^COPIE_DISTANTE=""$/m, "COPIE_DISTANTE=sauve@autre:/copies/"));
    lancer(t);
    lancer(t);
    expect(cron()).toMatch(/^COPIE_DISTANTE="sauve@autre:\/copies\/"$/m);
  });

  it("makes PHP's log and temporary folder, even without the editor, and never empties the log at an update", () => {
    const t = mkdtempSync(join(tmpdir(), "lefablab-"));
    lancer(t);
    expect(existsSync(join(t, "tmp"))).toBe(true);
    expect(readFileSync(join(t, "php/php.log"), "utf8")).toBe("");
    expect(readFileSync(join(t, "logrotate"), "utf8")).toContain(`\n${join(t, "php/php.log")} {\n`);
    writeFileSync(join(t, "php/php.log"), "message");
    lancer(t);
    expect(readFileSync(join(t, "php/php.log"), "utf8")).toBe("message");
  });
});

describe("nightly backup (editeur/outils/sauvegarde.sh)", () => {
  it("drops journal lines past six months and trash past 30 days, even when nobody saves, and leaves thumbnails out", () => {
    const t = mkdtempSync(join(tmpdir(), "lefablab-"));
    const contenu = join(t, "contenu");
    for (const dossier of ["bin", "contenu/.corbeille", "contenu/.vignettes"])
      mkdirSync(join(t, dossier), { recursive: true });
    // root's sudo stubbed: « sudo -u <user> <command…> » runs the command as is.
    writeFileSync(join(t, "bin/sudo"), '#!/bin/sh\nshift 2\nexec "$@"\n', { mode: 0o755 });
    const ilYa = (jours: number) => new Date(Date.now() - jours * 86_400_000).toISOString().slice(0, 19);
    // The journal's lines start as PHP's date('c'); trash names with AAAAMMJJ-HHMMSS.
    const [vieux, recent] = [ilYa(200), ilYa(10)];
    writeFileSync(
      join(contenu, ".journal"),
      `${vieux}+01:00\tAncien\tmodifier\tx\n${recent}+01:00\tRécent\tmodifier\ty\n`,
    );
    const nom = (iso: string) => iso.replace(/[-:]/g, "").replace("T", "-");
    const [jete, garde] = [`${nom(ilYa(40))}-abcd-medias-vieux.png`, `${nom(ilYa(5))}-abcd-medias-recent.png`];
    for (const f of [jete, garde]) writeFileSync(join(contenu, ".corbeille", f), "");
    writeFileSync(join(contenu, ".vignettes", "photo.jpg"), "");
    writeFileSync(join(contenu, "page.md"), "texte");
    execFileSync("bash", [fileURLToPath(new URL("../editeur/outils/sauvegarde.sh", import.meta.url))], {
      env: {
        PATH: `${join(t, "bin")}:/usr/bin:/bin`,
        CONTENT_DIR: contenu,
        DATA_DIR: join(t, "donnees"),
        BACKUP_DIR: join(t, "sauvegardes"),
        WEB_USER: "lefablab-web",
      },
      stdio: "pipe",
    });
    expect(readFileSync(join(contenu, ".journal"), "utf8")).toBe(`${recent}+01:00\tRécent\tmodifier\ty\n`);
    expect(readdirSync(join(contenu, ".corbeille"))).toEqual([garde]);
    const [sauvegarde] = readdirSync(join(t, "sauvegardes"));
    const archive = execFileSync("tar", ["-tzf", join(t, "sauvegardes", sauvegarde, "contenu.tar.gz")], {
      encoding: "utf8",
    });
    expect(archive).toContain("./page.md");
    expect(archive).toContain("./.journal");
    expect(archive).not.toContain(".vignettes");
  });
});

describe("publication job (publier.sh)", () => {
  it("installs the packages again after a failed npm ci, whatever the lock file says", () => {
    const t = mkdtempSync(join(tmpdir(), "lefablab-"));
    for (const dossier of ["bin", "source", "fabrication/node_modules", "contenu", "site", "historique"]) {
      mkdirSync(join(t, dossier), { recursive: true });
    }
    writeFileSync(join(t, "source/package-lock.json"), "nouvelle version");
    writeFileSync(join(t, "fabrication/.paquets-installes"), "version précédente");
    // npm ci empties node_modules before it downloads anything; here the registry cannot be reached.
    writeFileSync(join(t, "bin/npm"), "#!/bin/sh\nrm -rf node_modules\nexit 1\n", { mode: 0o755 });
    execFileSync("bash", [fileURLToPath(new URL("./publier.sh", import.meta.url)), "--force"], {
      env: {
        PATH: `${join(t, "bin")}:${dirname(process.execPath)}:/usr/bin:/bin`,
        SOURCE_DIR: join(t, "source"),
        WORK_DIR: join(t, "fabrication"),
        CONTENT_DIR: join(t, "contenu"),
        SITE_DIR: join(t, "site"),
        HISTORY_DIR: join(t, "historique"),
      },
    });
    expect(readFileSync(join(t, "contenu/.publication.json"), "utf8")).toContain('"etat":"erreur"');
    // Back on the previous ZIP, whose lock file is the marker's, node_modules is still empty: npm ci must run.
    expect(existsSync(join(t, "fabrication/.paquets-installes"))).toBe(false);
  });

  it("tells the editor what to fix, without Astro's hints, stack or the server's paths", () => {
    const echec = (journal: (travail: string) => string) => {
      const t = mkdtempSync(join(tmpdir(), "lefablab-"));
      for (const dossier of ["bin", "source", "fabrication", "contenu", "site", "historique"])
        mkdirSync(join(t, dossier));
      writeFileSync(join(t, "source/package-lock.json"), "{}");
      writeFileSync(join(t, "fabrication/.paquets-installes"), "{}"); // packages already installed: no npm ci
      writeFileSync(join(t, "bin/npx"), `#!/bin/sh\ncat <<'FIN'\n${journal(join(t, "fabrication"))}\nFIN\nexit 1\n`, {
        mode: 0o755,
      });
      execFileSync("bash", [fileURLToPath(new URL("./publier.sh", import.meta.url)), "--force"], {
        env: {
          PATH: `${join(t, "bin")}:${dirname(process.execPath)}:/usr/bin:/bin`,
          SOURCE_DIR: join(t, "source"),
          WORK_DIR: join(t, "fabrication"),
          CONTENT_DIR: join(t, "contenu"),
          SITE_DIR: join(t, "site"),
          HISTORY_DIR: join(t, "historique"),
        },
      });
      return JSON.parse(readFileSync(join(t, "contenu/.publication.json"), "utf8")).message;
    };
    const pile = (travail: string) =>
      `  Hint:\n    See https://docs.astro.build/.\n  Location:\n    ${travail}/contenu/evenements/x.md:0:0\n` +
      `  Stack trace:\n    at getEntryData (file://${travail}/node_modules/astro/dist/content/utils.js:123:22)`;
    expect(
      echec(
        (travail) =>
          `[InvalidContentEntryDataError] evenements → x data does not match collection schema.\n\n  fin: l'heure de fin doit suivre l'heure de début\n\n${pile(travail)}`,
      ),
    ).toBe("La fiche evenements/x est mal remplie :\n\n  fin: l'heure de fin doit suivre l'heure de début");
    expect(
      echec(
        (travail) => `12:00:00 [ERROR] Fichier illisible : ${travail}/contenu/reglages/site.json\n${pile(travail)}`,
      ),
    ).toBe("12:00:00 [ERROR] Fichier illisible : contenu/reglages/site.json");
    expect(echec(() => "Killed")).toMatch(/^La fabrication du site a échoué : prévenir l’administrateur/);
  });
});

describe("changes on the old WordPress site before the switch", () => {
  const url = (id: string, lastmod: string) =>
    `<url><loc>https://lefablab.fr/agenda/${id}/</loc><lastmod>${lastmod}</lastmod></url>`;
  const plan = `<?xml version="1.0"?><urlset>
    ${url("vieil-atelier-event-342", "2018-06-18T14:47:02+02:00")}
    ${url("stage-kids-3d-event-8148", "2026-12-04T14:32:13+01:00")}
    ${url("initiation-couture-event-8101", "2026-12-04T12:18:03+01:00")}
  </urlset>`;

  it("reads sitemaps and sitemap indexes", () => {
    const loc = "https://lefablab.fr/wp-sitemap-posts-post-1.xml";
    const index = `<sitemapindex><sitemap><loc>${loc}</loc></sitemap></sitemapindex>`;
    expect(entrees(index)).toEqual([{ loc, lastmod: undefined }]);
    expect(entrees(plan)).toHaveLength(3);
  });

  it("lists what changed after the last copy, with the content file to create or compare", () => {
    const evenements = TYPES.find((type) => type.dossier === "contenu/evenements")!;
    const presents = new Set(["contenu/evenements/initiation-couture-event-8101.md"]);
    const depuis = new Date("2026-12-04T11:24:00+01:00");
    const trouves = changements(plan, evenements, depuis, (f: string) => presents.has(f));
    expect(trouves.map(({ fichier, present }) => [fichier, present])).toEqual([
      ["contenu/evenements/stage-kids-3d-event-8148.md", false],
      ["contenu/evenements/initiation-couture-event-8101.md", true],
    ]);
  });

  it("lists the files taken over from WordPress that it no longer has (deleted, unpublished or renamed)", () => {
    const ids = new Set(["stage-kids-3d-event-8148", "vieil-atelier-event-342"]);
    const fichiers = [
      "contenu/evenements/stage-kids-3d-event-8148.md",
      "contenu/evenements/atelier-annule-event-8150.md",
      "contenu/evenements/cree-dans-le-nouvel-editeur.md",
    ];
    expect(absents(fichiers, ids)).toEqual(["contenu/evenements/atelier-annule-event-8150.md"]);
  });
});
