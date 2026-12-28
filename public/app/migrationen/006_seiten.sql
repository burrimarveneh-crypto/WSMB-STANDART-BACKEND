-- Welche Seiten es gibt, steht im Design. Hier liegt nur, was im Backend geändert wurde.
CREATE TABLE seiten (
    schluessel TEXT PRIMARY KEY,
    titel TEXT NOT NULL,
    beschreibung TEXT NOT NULL,
    google INTEGER NOT NULL
);

-- Ohne Eintrag gilt das Bild aus dem Design. medium NULL: Das Bild wurde von der Seite gelöscht.
CREATE TABLE seitenmedien (
    seite TEXT NOT NULL,
    platz TEXT NOT NULL,
    medium INTEGER REFERENCES medien (id) ON DELETE CASCADE,
    PRIMARY KEY (seite, platz)
);

CREATE TABLE besuche (
    seite TEXT NOT NULL,
    tag TEXT NOT NULL,
    besucher INTEGER NOT NULL,
    aufrufe INTEGER NOT NULL,
    PRIMARY KEY (seite, tag)
);

-- Nur für den laufenden Tag, siehe besuche.php.
CREATE TABLE besucher_heute (
    seite TEXT NOT NULL,
    kennung TEXT NOT NULL,
    PRIMARY KEY (seite, kennung)
);
CREATE TABLE besucher_salz (
    tag TEXT PRIMARY KEY,
    salz TEXT NOT NULL
);

-- Der Titel für Google steht jetzt bei jeder Seite selbst, die Farben stehen im Design.
DELETE FROM einstellungen WHERE schluessel IN ('seo_titel', 'farbe_primaer', 'farbe_akzent');
