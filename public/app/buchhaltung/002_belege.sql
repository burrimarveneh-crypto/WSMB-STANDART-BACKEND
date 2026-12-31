-- Lieferanten. konto und steuer (Kennung des Schlüssels) schlägt das Backend bei der nächsten Rechnung vor. frist: Tage bis zur Fälligkeit.
CREATE TABLE lieferanten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    name TEXT NOT NULL COLLATE NOCASE,
    anschrift TEXT NOT NULL DEFAULT '',
    ustid TEXT NOT NULL DEFAULT '',
    iban TEXT NOT NULL DEFAULT '',
    konto INTEGER REFERENCES konten (id) ON DELETE SET NULL,
    steuer TEXT NOT NULL DEFAULT '',
    frist INTEGER NOT NULL DEFAULT 14,
    UNIQUE (firma, name)
);

-- Dateien liegen als ablage in daten/belege. daten: JSON aus einer E-Rechnung, sonst leer. Dieselbe Datei gibt es pro Firma nur einmal.
CREATE TABLE belege (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    ablage TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    groesse INTEGER NOT NULL,
    pruefsumme TEXT NOT NULL,
    daten TEXT NOT NULL DEFAULT '',
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL,
    UNIQUE (firma, pruefsumme)
);

CREATE TABLE belegzuordnung (
    beleg INTEGER NOT NULL REFERENCES belege (id),
    buchung INTEGER NOT NULL REFERENCES buchungen (id),
    PRIMARY KEY (beleg, buchung)
);
CREATE INDEX belegzuordnung_buchung ON belegzuordnung (buchung);

-- Rechnungen, die über ein Konto für Forderungen oder Verbindlichkeiten laufen. Entsteht mit der Buchung.
-- art: forderung oder verbindlichkeit. betrag in Cent, negativ bei einer Gutschrift. kunde: Akte in website.sqlite, deshalb ohne Verweis.
CREATE TABLE posten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    buchung INTEGER NOT NULL UNIQUE REFERENCES buchungen (id),
    art TEXT NOT NULL CHECK (art IN ('forderung', 'verbindlichkeit')),
    konto INTEGER NOT NULL REFERENCES konten (id),
    lieferant INTEGER REFERENCES lieferanten (id) ON DELETE SET NULL,
    kunde INTEGER,
    name TEXT NOT NULL DEFAULT '',
    nummer TEXT NOT NULL DEFAULT '',
    datum TEXT NOT NULL,
    faellig TEXT NOT NULL,
    betrag INTEGER NOT NULL
);
CREATE INDEX posten_firma ON posten (firma, art, faellig);

-- Zahlungen dazu. betrag: gezahltes Geld, negativ bei einer Rückzahlung. abzug: Skonto oder Gutschrift.
CREATE TABLE ausgleich (
    buchung INTEGER PRIMARY KEY REFERENCES buchungen (id),
    posten INTEGER NOT NULL REFERENCES posten (id),
    betrag INTEGER NOT NULL,
    abzug INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX ausgleich_posten ON ausgleich (posten);

-- Welches Konto aus „Zahlung“ zu welcher Firma gehört. zahlungskonto: id in website.sqlite. ab: erster Tag, der übernommen wird. Die Spalten danach sind Konten der Firma.
CREATE TABLE uebernahmen (
    zahlungskonto INTEGER PRIMARY KEY,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    ab TEXT NOT NULL,
    bank INTEGER NOT NULL REFERENCES konten (id),
    kasse INTEGER NOT NULL REFERENCES konten (id),
    unterwegs INTEGER NOT NULL REFERENCES konten (id),
    gebuehren INTEGER NOT NULL REFERENCES konten (id),
    erloes19 INTEGER NOT NULL REFERENCES konten (id),
    erloes7 INTEGER NOT NULL REFERENCES konten (id),
    erloes0 INTEGER NOT NULL REFERENCES konten (id)
);

-- Was schon übernommen ist, damit nichts zweimal kommt, auch nicht nach dem Verwerfen. buchung leer: verworfen oder mit grund ausgelassen.
CREATE TABLE uebernommen (
    firma INTEGER NOT NULL REFERENCES firmen (id),
    schluessel TEXT NOT NULL,
    buchung INTEGER REFERENCES buchungen (id) ON DELETE SET NULL,
    grund TEXT NOT NULL DEFAULT '',
    zeit INTEGER NOT NULL,
    PRIMARY KEY (firma, schluessel)
);
CREATE INDEX uebernommen_buchung ON uebernommen (buchung);
CREATE INDEX buchungen_belegnummer ON buchungen (firma, belegnummer);

-- Ein Beleg zu einer festen Buchung bleibt, wie er ist.
CREATE TRIGGER beleg_fest BEFORE UPDATE ON belege WHEN EXISTS (SELECT 1 FROM belegzuordnung JOIN buchungen ON buchungen.id = buchung WHERE beleg = OLD.id AND status = 'fest')
BEGIN SELECT RAISE(ABORT, 'Der Beleg gehört zu einer festen Buchung.'); END;
CREATE TRIGGER beleg_bleibt BEFORE DELETE ON belege WHEN EXISTS (SELECT 1 FROM belegzuordnung JOIN buchungen ON buchungen.id = buchung WHERE beleg = OLD.id AND status = 'fest')
BEGIN SELECT RAISE(ABORT, 'Der Beleg gehört zu einer festen Buchung.'); END;
CREATE TRIGGER zuordnung_fest BEFORE UPDATE ON belegzuordnung BEGIN SELECT RAISE(ABORT, 'Eine Zuordnung wird nicht geändert.'); END;
CREATE TRIGGER zuordnung_bleibt BEFORE DELETE ON belegzuordnung WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Der Beleg gehört zu einer festen Buchung.'); END;
CREATE TRIGGER ausgleich_fest BEFORE UPDATE ON ausgleich WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER ausgleich_bleibt BEFORE DELETE ON ausgleich WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER posten_fest BEFORE UPDATE ON posten WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
    AND (NEW.buchung <> OLD.buchung OR NEW.betrag <> OLD.betrag OR NEW.konto <> OLD.konto OR NEW.art <> OLD.art)
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER posten_bleibt BEFORE DELETE ON posten WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;

UPDATE konten SET rolle = 'ust-offen' WHERE nummer = '3600' AND kategorie = 'Umsatzsteuer' AND rolle = '';
-- Rechnungen, die schon vorher auf einem solchen Konto standen.
INSERT INTO posten (firma, buchung, art, konto, nummer, datum, faellig, betrag)
    SELECT b.firma, b.id, k.rolle, MIN(k.id), b.belegnummer, b.belegdatum, b.belegdatum, SUM(CASE k.rolle WHEN 'forderung' THEN soll - haben ELSE haben - soll END)
    FROM buchungen AS b JOIN zeilen ON zeilen.buchung = b.id JOIN konten AS k ON k.id = zeilen.konto
    WHERE k.rolle IN ('forderung', 'verbindlichkeit') AND b.storno_zu IS NULL AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id)
    GROUP BY b.id HAVING COUNT(DISTINCT k.id) = 1 AND SUM(soll - haben) <> 0;
