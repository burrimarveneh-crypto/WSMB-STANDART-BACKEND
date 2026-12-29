-- Kundenverwaltung. AUTOINCREMENT, damit eine Kundennummer (1000 + id) nie zweimal vergeben wird.
CREATE TABLE kunden (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    status TEXT NOT NULL,
    art TEXT NOT NULL,
    firma TEXT NOT NULL DEFAULT '',
    vorname TEXT NOT NULL DEFAULT '',
    nachname TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    telefon TEXT NOT NULL DEFAULT '',
    mobil TEXT NOT NULL DEFAULT '',
    strasse TEXT NOT NULL DEFAULT '',
    plz TEXT NOT NULL DEFAULT '',
    ort TEXT NOT NULL DEFAULT '',
    land TEXT NOT NULL DEFAULT '',
    erstellt_am INTEGER NOT NULL,
    geaendert_am INTEGER NOT NULL
);

CREATE TABLE ansprechpartner (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    funktion TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    telefon TEXT NOT NULL DEFAULT ''
);
CREATE INDEX ansprechpartner_kunde ON ansprechpartner (kunde);

-- anfrage: Nummer der Anfrage, aus der die Notiz stammt. Die Anfrage selbst kann inzwischen gelöscht sein.
CREATE TABLE kundennotizen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    text TEXT NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL,
    geaendert_am INTEGER,
    angeheftet INTEGER NOT NULL DEFAULT 0,
    anfrage INTEGER
);
CREATE INDEX kundennotizen_kunde ON kundennotizen (kunde);

-- betrag in Cent. Tage stehen als JJJJ-MM-TT, Laufzeiten in Monaten, 0 heißt keine.
-- ende steht nur bei einer Kündigung fest, sonst wird es berechnet. gemeldet: Termin, an den zuletzt per E-Mail erinnert wurde.
CREATE TABLE vertraege (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    titel TEXT NOT NULL,
    beginn TEXT NOT NULL,
    betrag INTEGER,
    rhythmus TEXT NOT NULL DEFAULT '',
    mindestlaufzeit INTEGER NOT NULL DEFAULT 0,
    danach TEXT NOT NULL,
    verlaengerung INTEGER NOT NULL DEFAULT 0,
    frist INTEGER NOT NULL DEFAULT 0,
    frist_einheit TEXT NOT NULL DEFAULT 'Monate',
    zum_monatsende INTEGER NOT NULL DEFAULT 0,
    bemerkung TEXT NOT NULL DEFAULT '',
    gekuendigt_am TEXT NOT NULL DEFAULT '',
    gekuendigt_von TEXT NOT NULL DEFAULT '',
    ende TEXT NOT NULL DEFAULT '',
    gemeldet TEXT NOT NULL DEFAULT ''
);
CREATE INDEX vertraege_kunde ON vertraege (kunde);

-- werte ist JSON mit den Feldern des Vertragsformulars. Bestehende Verträge hängen nicht daran.
CREATE TABLE vertragsvorlagen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    werte TEXT NOT NULL
);
