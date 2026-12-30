-- Abrechnung eines Vertrags. rechnung_anker: Tag, von dem aus alle Zeiträume zählen. rechnung_naechste: erster noch nicht abgerechneter Tag.
-- steuer: '19', '7' oder '0'. netto 1: Der Betrag im Vertrag versteht sich ohne Steuer. rechnung_monatlich 1: tägliche und wöchentliche Beträge gesammelt.
ALTER TABLE vertraege ADD COLUMN rechnung_an INTEGER NOT NULL DEFAULT 0;
ALTER TABLE vertraege ADD COLUMN rechnung_anker TEXT NOT NULL DEFAULT '';
ALTER TABLE vertraege ADD COLUMN rechnung_naechste TEXT NOT NULL DEFAULT '';
ALTER TABLE vertraege ADD COLUMN rechnung_voraus INTEGER NOT NULL DEFAULT 1;
ALTER TABLE vertraege ADD COLUMN rechnung_monatlich INTEGER NOT NULL DEFAULT 0;
ALTER TABLE vertraege ADD COLUMN steuer TEXT NOT NULL DEFAULT '19';
ALTER TABLE vertraege ADD COLUMN steuergrund TEXT NOT NULL DEFAULT '';
ALTER TABLE vertraege ADD COLUMN netto INTEGER NOT NULL DEFAULT 0;
ALTER TABLE vertraege ADD COLUMN rechnung_text TEXT NOT NULL DEFAULT '';

-- Ausgestellte Rechnungen und Stornorechnungen. Sie werden nie geändert und erst nach der Aufbewahrungsfrist gelöscht, auch wenn die Akte weg ist.
-- inhalt ist JSON mit allem, was auf der Rechnung steht. xml ist die E-Rechnung oder leer. summe in Cent, bei einer Stornorechnung negativ.
CREATE TABLE rechnungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nummer TEXT NOT NULL UNIQUE,
    jahr INTEGER NOT NULL,
    laufend INTEGER NOT NULL,
    kunde INTEGER REFERENCES kunden (id) ON DELETE SET NULL,
    vertrag INTEGER REFERENCES vertraege (id) ON DELETE SET NULL,
    storno_zu INTEGER UNIQUE REFERENCES rechnungen (id),
    datum TEXT NOT NULL,
    faellig TEXT NOT NULL,
    bis TEXT NOT NULL,
    summe INTEGER NOT NULL,
    inhalt TEXT NOT NULL,
    xml TEXT NOT NULL DEFAULT '',
    verschickt_am INTEGER,
    mail_fehler TEXT NOT NULL DEFAULT '',
    erinnert_am INTEGER,
    UNIQUE (jahr, laufend)
);
CREATE INDEX rechnungen_kunde ON rechnungen (kunde);
CREATE INDEX rechnungen_vertrag ON rechnungen (vertrag);

-- betrag in Cent, negativ bei einer Rückzahlung.
CREATE TABLE zahlungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rechnung INTEGER NOT NULL REFERENCES rechnungen (id) ON DELETE CASCADE,
    tag TEXT NOT NULL,
    betrag INTEGER NOT NULL,
    art TEXT NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX zahlungen_rechnung ON zahlungen (rechnung);
