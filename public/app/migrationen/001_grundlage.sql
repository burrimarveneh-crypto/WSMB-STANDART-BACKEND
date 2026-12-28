CREATE TABLE benutzer (
    id INTEGER PRIMARY KEY,
    email TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    passwort_hash TEXT NOT NULL,
    sitzungsversion INTEGER NOT NULL DEFAULT 1,
    erstellt_am INTEGER NOT NULL,
    letzter_login INTEGER
);

CREATE TABLE anmeldeversuche (
    id INTEGER PRIMARY KEY,
    ip TEXT NOT NULL,
    email TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX idx_anmeldeversuche_zeit ON anmeldeversuche (zeit);

CREATE TABLE einstellungen (
    schluessel TEXT PRIMARY KEY,
    wert TEXT NOT NULL
);
