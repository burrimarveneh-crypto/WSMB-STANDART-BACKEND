-- Einträge zu den Inhaltsarten aus design/inhalte.php. werte ist JSON: Feld => Text. ab und bis sind Tage (JJJJ-MM-TT) oder leer.
-- AUTOINCREMENT, damit ein alter Link nie auf einen neuen Eintrag zeigt.
CREATE TABLE eintraege (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    art TEXT NOT NULL,
    adresse TEXT NOT NULL,
    werte TEXT NOT NULL,
    sichtbar INTEGER NOT NULL DEFAULT 0,
    ab TEXT NOT NULL DEFAULT '',
    bis TEXT NOT NULL DEFAULT '',
    stellen TEXT NOT NULL DEFAULT '',
    reihenfolge INTEGER NOT NULL DEFAULT 0,
    veroeffentlicht_am INTEGER,
    geaendert_am INTEGER NOT NULL,
    UNIQUE (art, adresse)
);

-- Einstellungen des Kunden zu einer Stelle, z. B. dem Slider auf der Startseite. Ohne Zeile gilt das Design.
CREATE TABLE inhaltsstellen (
    art TEXT NOT NULL,
    stelle TEXT NOT NULL,
    eingeschaltet INTEGER NOT NULL,
    anzahl INTEGER NOT NULL,
    neueste INTEGER NOT NULL,
    PRIMARY KEY (art, stelle)
);

-- Geschützte Dateiablage. bezug sagt, wozu die Datei gehört, z. B. eintrag/12/plan. Pro Bezug gibt es eine Datei.
CREATE TABLE dateien (
    bezug TEXT PRIMARY KEY,
    ablage TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    groesse INTEGER NOT NULL,
    erstellt_am INTEGER NOT NULL
);

-- Wie oft eine Datei heruntergeladen wurde, nur Tageszahlen.
CREATE TABLE abrufe (
    bezug TEXT NOT NULL,
    tag TEXT NOT NULL,
    anzahl INTEGER NOT NULL,
    PRIMARY KEY (bezug, tag)
);

-- Seiten, die nur mit Passwort zu sehen sind.
CREATE TABLE seitenschutz (
    seite TEXT PRIMARY KEY,
    passwort_hash TEXT NOT NULL
);
