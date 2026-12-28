CREATE TABLE gemerkte_geraete (
    id INTEGER PRIMARY KEY,
    benutzer_id INTEGER NOT NULL REFERENCES benutzer (id) ON DELETE CASCADE,
    token_hash TEXT NOT NULL UNIQUE,
    sitzungsversion INTEGER NOT NULL,
    gueltig_bis INTEGER NOT NULL
);
