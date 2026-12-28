CREATE TABLE medien (
    id INTEGER PRIMARY KEY,
    datei TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    alt TEXT NOT NULL DEFAULT '',
    breite INTEGER NOT NULL,
    hoehe INTEGER NOT NULL,
    erstellt_am INTEGER NOT NULL
);

CREATE TABLE leistungen (
    id INTEGER PRIMARY KEY,
    titel TEXT NOT NULL,
    kurztext TEXT NOT NULL DEFAULT '',
    beschreibung TEXT NOT NULL DEFAULT '',
    preis TEXT NOT NULL DEFAULT '',
    sichtbar INTEGER NOT NULL DEFAULT 1,
    position INTEGER NOT NULL
);

CREATE TABLE referenzen (
    id INTEGER PRIMARY KEY,
    titel TEXT NOT NULL,
    kunde TEXT NOT NULL DEFAULT '',
    beschreibung TEXT NOT NULL DEFAULT '',
    link TEXT NOT NULL DEFAULT '',
    bild_id INTEGER REFERENCES medien (id),
    sichtbar INTEGER NOT NULL DEFAULT 1,
    position INTEGER NOT NULL
);
