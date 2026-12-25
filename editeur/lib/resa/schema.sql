-- Bookings of the FabLab (editeur/lib/resa/base.php). Days 'YYYY-MM-DD', times 'YYYY-MM-DD HH:MM', wall clock of Nîmes.
-- Money in cents. Nothing here comes from a payment: the amounts are settled at the FabLab.

-- Companies of the « Club Fabriquer demain » (or any other body): their employees share its hours.
CREATE TABLE structures (
  id INTEGER PRIMARY KEY,
  nom TEXT NOT NULL UNIQUE COLLATE NOCASE
);

CREATE TABLE membres (
  id INTEGER PRIMARY KEY,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  prenom TEXT NOT NULL,
  nom TEXT NOT NULL,
  telephone TEXT NOT NULL DEFAULT '',
  hash TEXT,                               -- password_hash(); null until the link sent by e-mail was used to choose one
  structure_id INTEGER REFERENCES structures (id) ON DELETE SET NULL,
  adhesion_fin TEXT,                       -- last day of the membership, set by the team or by the HelloAsso import
  gratuit INTEGER NOT NULL DEFAULT 0,      -- machines free of charge (agreement with Nîmes Université)
  suspendu INTEGER NOT NULL DEFAULT 0,
  cree TEXT NOT NULL,
  vu TEXT                                  -- last login
);

-- One-time links to choose a password: only the SHA-256 of the link's token is kept. The link proves the address, so
-- nobody opens an account with somebody else's.
CREATE TABLE jetons (
  empreinte TEXT PRIMARY KEY,
  membre_id INTEGER NOT NULL REFERENCES membres (id) ON DELETE CASCADE,
  expire INTEGER NOT NULL
);

-- Memberships known from HelloAsso's export, for the people who have no account yet. One address may have paid for
-- several people: the name tells them apart (membres::personne).
CREATE TABLE adhesions (
  email TEXT NOT NULL COLLATE NOCASE,
  personne TEXT NOT NULL,
  fin TEXT NOT NULL,
  PRIMARY KEY (email, personne)
);

-- Login attempts and account requests of the last hour (keyed hash of the address, never the address itself).
CREATE TABLE essais (
  cle TEXT NOT NULL,
  t INTEGER NOT NULL
);
CREATE INDEX essais_cle ON essais (cle, t);

CREATE TABLE espaces (
  id TEXT PRIMARY KEY,                     -- same names as contenu/reglages/espaces.json: the site links to them
  nom TEXT NOT NULL,
  personnes INTEGER,                       -- people at once in the space, all machines together; null: no limit
  nettoyage INTEGER NOT NULL DEFAULT 0,    -- minutes kept free after each booking, not charged
  ordre INTEGER NOT NULL DEFAULT 10
);

CREATE TABLE tarifs (
  id TEXT PRIMARY KEY,
  nom TEXT NOT NULL,
  heure INTEGER NOT NULL,
  note TEXT NOT NULL DEFAULT '',
  commun INTEGER NOT NULL DEFAULT 0        -- 1: price of the whole workshop, two machines at the same time are paid once
);

CREATE TABLE formations (
  id TEXT PRIMARY KEY,
  nom TEXT NOT NULL,
  code TEXT NOT NULL DEFAULT ''            -- start of the code of its sessions in the site's agenda (#LAS2025 → LAS)
);

CREATE TABLE machines (
  id TEXT PRIMARY KEY,
  espace_id TEXT NOT NULL REFERENCES espaces (id),
  nom TEXT NOT NULL,
  places INTEGER NOT NULL DEFAULT 1,       -- people at once on it
  -- retiree: removed by the team, kept only for its past bookings
  etat TEXT NOT NULL DEFAULT 'ouverte' CHECK (etat IN ('ouverte', 'panne', 'fermee', 'retiree')),
  tarif_id TEXT REFERENCES tarifs (id),
  note TEXT NOT NULL DEFAULT '',
  fiche TEXT NOT NULL DEFAULT '',          -- its page on the site, /machines/<fiche>/
  ordre INTEGER NOT NULL DEFAULT 10
);

-- All the trainings of a machine are required.
CREATE TABLE machine_formations (
  machine_id TEXT NOT NULL REFERENCES machines (id) ON DELETE CASCADE,
  formation_id TEXT NOT NULL REFERENCES formations (id) ON DELETE CASCADE,
  PRIMARY KEY (machine_id, formation_id)
);

CREATE TABLE habilitations (
  membre_id INTEGER NOT NULL REFERENCES membres (id) ON DELETE CASCADE,
  formation_id TEXT NOT NULL REFERENCES formations (id) ON DELETE CASCADE,
  date TEXT NOT NULL,
  par TEXT NOT NULL,                       -- name of the editor's account that validated it
  PRIMARY KEY (membre_id, formation_id)
);

-- Weekly hours open to bookings. A space with hours of its own does not follow the general ones (espace_id null).
CREATE TABLE ouvertures (
  id INTEGER PRIMARY KEY,
  espace_id TEXT REFERENCES espaces (id) ON DELETE CASCADE,
  jour INTEGER NOT NULL CHECK (jour BETWEEN 1 AND 7),
  rang INTEGER CHECK (rang BETWEEN 1 AND 5), -- 3: only the third such day of the month
  de TEXT NOT NULL,
  a TEXT NOT NULL,
  CHECK (de < a)
);

-- Closed from du to au: everything, one space or one machine. origine 'site': copied from the site's own closures.
CREATE TABLE fermetures (
  id INTEGER PRIMARY KEY,
  espace_id TEXT REFERENCES espaces (id) ON DELETE CASCADE,
  machine_id TEXT REFERENCES machines (id) ON DELETE CASCADE,
  du TEXT NOT NULL,
  au TEXT NOT NULL,
  motif TEXT NOT NULL DEFAULT '',
  origine TEXT NOT NULL DEFAULT 'equipe',
  CHECK (du < au)
);

CREATE TABLE reservations (
  id INTEGER PRIMARY KEY,
  membre_id INTEGER REFERENCES membres (id) ON DELETE CASCADE, -- null: erased since, what they paid still counts
  machine_id TEXT NOT NULL REFERENCES machines (id),
  debut TEXT NOT NULL,
  fin TEXT NOT NULL,
  annulee TEXT,                            -- when it was cancelled; null: it holds
  par TEXT NOT NULL DEFAULT '',            -- team account that booked it for the member; '': the member
  presence INTEGER,                        -- 1 came, 0 did not come, null not told
  reglement TEXT NOT NULL DEFAULT 'a-regler' CHECK (reglement IN ('a-regler', 'regle', 'forfait', 'gratuit')),
  montant INTEGER,                         -- cents, once settled; before that it is worked out (reglements::montant)
  -- The price it was made at. heure null: the machine had none yet, today's one counts. No key on tarif_id: a price that
  -- is removed later stays the one of its bookings.
  tarif_id TEXT,
  heure INTEGER,
  commun INTEGER NOT NULL DEFAULT 0,
  forfait_id INTEGER REFERENCES forfaits (id) ON DELETE SET NULL,
  cree TEXT NOT NULL,
  CHECK (debut < fin)
);
CREATE INDEX reservations_machine ON reservations (machine_id, debut);
CREATE INDEX reservations_membre ON reservations (membre_id, debut);

-- Hours paid in advance (10 hours of workshop, a company's yearly package), used by the bookings settled 'forfait':
-- one person's, or shared by the members of a structure.
CREATE TABLE forfaits (
  id INTEGER PRIMARY KEY,
  membre_id INTEGER REFERENCES membres (id) ON DELETE CASCADE,
  structure_id INTEGER REFERENCES structures (id) ON DELETE CASCADE,
  tarif_id TEXT NOT NULL REFERENCES tarifs (id),
  minutes INTEGER NOT NULL CHECK (minutes > 0),
  du TEXT NOT NULL,
  au TEXT,                                 -- last day; null: no end
  par TEXT NOT NULL,
  CHECK ((membre_id IS NULL) <> (structure_id IS NULL))
);

-- « Tell me if it gets free »: one e-mail when a booking that covers this time is cancelled.
CREATE TABLE alertes (
  membre_id INTEGER NOT NULL REFERENCES membres (id) ON DELETE CASCADE,
  machine_id TEXT NOT NULL REFERENCES machines (id) ON DELETE CASCADE,
  debut TEXT NOT NULL,
  PRIMARY KEY (membre_id, machine_id, debut)
);

-- Sessions of the site's agenda booked here (seances::synchroniser copies them from the published site).
CREATE TABLE seances (
  id TEXT PRIMARY KEY,                     -- name of the event in contenu/evenements/
  titre TEXT NOT NULL,
  debut TEXT NOT NULL,
  fin TEXT NOT NULL,
  heure INTEGER NOT NULL DEFAULT 1,        -- 0: the time is not published yet
  code TEXT NOT NULL DEFAULT '',
  places INTEGER,
  complet INTEGER NOT NULL DEFAULT 0,      -- « Complet » ticked by hand in the agenda
  membres INTEGER NOT NULL DEFAULT 1,      -- 1: members of the association only
  statut TEXT NOT NULL DEFAULT 'confirme',
  retiree INTEGER NOT NULL DEFAULT 0       -- 1: no longer in the agenda
);

CREATE TABLE inscriptions (
  seance_id TEXT NOT NULL REFERENCES seances (id) ON DELETE CASCADE,
  membre_id INTEGER NOT NULL REFERENCES membres (id) ON DELETE CASCADE,
  etat TEXT NOT NULL CHECK (etat IN ('inscrit', 'attente', 'annule')),
  rang INTEGER NOT NULL,                   -- order of arrival, for the waiting list
  presence INTEGER,
  cree TEXT NOT NULL,
  PRIMARY KEY (seance_id, membre_id)
);

-- E-mails to send: written with the change they tell about, sent just after, tried again if the mail server is down.
CREATE TABLE courriers (
  id INTEGER PRIMARY KEY,
  destinataire TEXT NOT NULL,
  sujet TEXT NOT NULL,
  corps TEXT NOT NULL,
  cree TEXT NOT NULL,
  essais INTEGER NOT NULL DEFAULT 0,
  prochain INTEGER NOT NULL DEFAULT 0      -- not before this time: a send in progress is not sent twice
);

CREATE TABLE reglages (
  cle TEXT PRIMARY KEY,
  valeur TEXT NOT NULL
);
