-- Zugang eines Menschen zu einer Akte. Er gilt nur, solange seine E-Mail-Adresse in der Akte steht.
CREATE TABLE kundenzugaenge (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    email TEXT NOT NULL,
    gesperrt INTEGER NOT NULL DEFAULT 0,
    erstellt_am INTEGER NOT NULL,
    zuletzt INTEGER,
    UNIQUE (kunde, email)
);

-- browser: Hash des Cookies, mit dem der Code angefordert wurde. absender: verschlüsselte IP-Adresse, nur für die Bremse.
-- Auch für unbekannte Adressen entsteht eine Zeile, dann ist code leer.
CREATE TABLE zugangscodes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    browser TEXT NOT NULL,
    code TEXT NOT NULL,
    absender TEXT NOT NULL,
    versuche INTEGER NOT NULL DEFAULT 0,
    zeit INTEGER NOT NULL
);

-- zugang ist NULL, wenn sich jemand aus dem Backend die Ansicht des Kunden ansieht.
CREATE TABLE kundensitzungen (
    token TEXT PRIMARY KEY,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    zugang INTEGER REFERENCES kundenzugaenge (id) ON DELETE CASCADE,
    bis INTEGER NOT NULL
);

-- Eingereichte Kündigungen. text ist der Wortlaut und wird nie geändert. ergebnis: leer (offen), eingetragen oder abgelegt.
-- ende: berechneter letzter Vertragstag, leer bei einer Kündigung aus wichtigem Grund.
CREATE TABLE kuendigungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    vertrag INTEGER REFERENCES vertraege (id) ON DELETE SET NULL,
    text TEXT NOT NULL,
    email TEXT NOT NULL,
    ende TEXT NOT NULL DEFAULT '',
    eingang INTEGER NOT NULL,
    ergebnis TEXT NOT NULL DEFAULT '',
    mail_fehler TEXT NOT NULL DEFAULT ''
);
CREATE INDEX kuendigungen_kunde ON kuendigungen (kunde);

-- datei: bezug einer Datei aus der Akte oder leer.
CREATE TABLE kundennachrichten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    vom_kunden INTEGER NOT NULL,
    wer TEXT NOT NULL,
    text TEXT NOT NULL,
    datei TEXT NOT NULL DEFAULT '',
    zeit INTEGER NOT NULL,
    gelesen INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX kundennachrichten_kunde ON kundennachrichten (kunde);

-- Vorgeschlagene Kontaktdaten, werte ist JSON. Pro Akte gilt nur der letzte Vorschlag.
CREATE TABLE kundenaenderungen (
    kunde INTEGER PRIMARY KEY REFERENCES kunden (id) ON DELETE CASCADE,
    werte TEXT NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL
);

-- 1: Der Kunde sieht die Datei in seinem Bereich.
ALTER TABLE dateien ADD COLUMN freigegeben INTEGER NOT NULL DEFAULT 0;
