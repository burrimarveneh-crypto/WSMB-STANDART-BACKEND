-- Umsätze der Bank. konto ist immer ein Konto des Kontenplans mit der Rolle „geld“.
-- iban: leer, solange sie nicht bekannt ist. spalten: JSON, was die Spalten der letzten CSV-Datei bedeuten.
CREATE TABLE bankkonten (
    konto INTEGER PRIMARY KEY REFERENCES konten (id),
    firma INTEGER NOT NULL REFERENCES firmen (id),
    iban TEXT NOT NULL DEFAULT '',
    spalten TEXT NOT NULL DEFAULT ''
);

CREATE TABLE bankdateien (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    konto INTEGER NOT NULL REFERENCES konten (id),
    name TEXT NOT NULL,
    quelle TEXT NOT NULL,
    anzahl INTEGER NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX bankdateien_konto ON bankdateien (konto, id);

-- betrag in Cent, negativ: Geld geht weg. quelle: Art der Datei, denn CSV und CAMT schreiben denselben Umsatz verschieden.
-- ausgelassen: Grund, warum dieser Umsatz nicht gebucht wird.
CREATE TABLE umsaetze (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    konto INTEGER NOT NULL REFERENCES konten (id),
    datei INTEGER NOT NULL REFERENCES bankdateien (id),
    quelle TEXT NOT NULL,
    tag TEXT NOT NULL,
    betrag INTEGER NOT NULL CHECK (betrag <> 0),
    name TEXT NOT NULL DEFAULT '',
    iban TEXT NOT NULL DEFAULT '',
    zweck TEXT NOT NULL DEFAULT '',
    ausgelassen TEXT NOT NULL DEFAULT ''
);
CREATE INDEX umsaetze_konto ON umsaetze (konto, tag, id);
CREATE INDEX umsaetze_datei ON umsaetze (datei);

-- Was die Bank als Kontostand am Ende eines Tages meldet.
CREATE TABLE bankstaende (
    konto INTEGER NOT NULL REFERENCES konten (id),
    tag TEXT NOT NULL,
    stand INTEGER NOT NULL,
    datei INTEGER NOT NULL REFERENCES bankdateien (id),
    PRIMARY KEY (konto, tag)
);

-- Ein Umsatz kann mehrere Buchungen haben, zum Beispiel wenn ein Kunde zwei Rechnungen auf einmal bezahlt.
-- Eine Buchung gehört pro Konto zu höchstens einem Umsatz. Bei einer Umbuchung zwischen zwei Bankkonten sind es also zwei.
CREATE TABLE umsatzbuchungen (
    umsatz INTEGER NOT NULL REFERENCES umsaetze (id),
    buchung INTEGER NOT NULL REFERENCES buchungen (id) ON DELETE CASCADE,
    konto INTEGER NOT NULL REFERENCES konten (id),
    PRIMARY KEY (umsatz, buchung),
    UNIQUE (buchung, konto)
);

-- Wiederkehrendes. bankkonto leer: gilt für alle. enthaelt: Text in Name, IBAN oder Verwendungszweck.
-- art: ausgabe, einnahme oder umbuchung. betrag in Cent ohne Vorzeichen oder leer. steuer: Kennung, leer: wie beim Konto, '-': ohne.
CREATE TABLE bankregeln (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    bankkonto INTEGER REFERENCES konten (id),
    enthaelt TEXT NOT NULL,
    betrag INTEGER,
    art TEXT NOT NULL CHECK (art IN ('ausgabe', 'einnahme', 'umbuchung')),
    konto INTEGER NOT NULL REFERENCES konten (id),
    steuer TEXT NOT NULL DEFAULT '',
    text TEXT NOT NULL
);

-- Was die Bank gemeldet hat, wird nie geändert.
CREATE TRIGGER umsatz_fest BEFORE UPDATE OF firma, konto, datei, quelle, tag, betrag, name, iban, zweck ON umsaetze
BEGIN SELECT RAISE(ABORT, 'Ein Umsatz der Bank ist unveränderlich.'); END;
