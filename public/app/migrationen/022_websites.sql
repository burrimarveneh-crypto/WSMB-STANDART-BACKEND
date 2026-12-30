-- Andere Websites, die dieses Backend im Blick behält. code: Zugang zu deren technischen Angaben, nur zum Lesen.
-- stand: letzte Antwort als JSON. ausfall_seit: 0, solange die Website läuft. gemeldet: was schon per E-Mail rausging.
CREATE TABLE websites (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    adresse TEXT NOT NULL UNIQUE,
    code TEXT NOT NULL,
    angelegt_am INTEGER NOT NULL,
    geprueft_am INTEGER NOT NULL DEFAULT 0,
    ausfall_seit INTEGER NOT NULL DEFAULT 0,
    stand TEXT NOT NULL DEFAULT '{}',
    gemeldet TEXT NOT NULL DEFAULT ''
);
