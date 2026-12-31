-- feld bei Konten: Kennzahl der Anlage EÜR, bei Anlagekonten die Art der Abschreibung, bei Steuerkonten „62“ oder „finanzamt“. Leer: nicht festgelegt.
-- feld bei Steuerschlüsseln: Kennzahl der Umsatzsteuer-Voranmeldung. Beides darf sich ändern, auch wenn schon gebucht wurde.
ALTER TABLE konten ADD COLUMN feld TEXT NOT NULL DEFAULT '';
ALTER TABLE steuerschluessel ADD COLUMN feld TEXT NOT NULL DEFAULT '';

-- Wie oft die Firma ihre Umsatzsteuer meldet, pro Kalenderjahr. sonder: Sondervorauszahlung in Cent.
CREATE TABLE ustangaben (
    firma INTEGER NOT NULL REFERENCES firmen (id) ON DELETE CASCADE,
    jahr INTEGER NOT NULL,
    turnus TEXT NOT NULL CHECK (turnus IN ('monat', 'quartal', 'jahr')),
    dauerfrist INTEGER NOT NULL DEFAULT 0,
    sonder INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (firma, jahr)
);

-- Was als abgegeben gemeldet wurde. zeitraum: 2026-03, 2026-Q1 oder 2026. werte: JSON, Kennzahl => Cent. Eine Berichtigung ist eine neue Zeile.
CREATE TABLE ustmeldungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id) ON DELETE CASCADE,
    zeitraum TEXT NOT NULL,
    werte TEXT NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX ustmeldungen_firma ON ustmeldungen (firma, zeitraum, id);
CREATE TRIGGER ustmeldung_fest BEFORE UPDATE ON ustmeldungen BEGIN SELECT RAISE(ABORT, 'Eine Meldung wird nicht geändert.'); END;

-- Anschaffungen. buchung: der Kauf, leer bei älteren. kosten und vorher in Cent, vorher: bis zum Tag vor ab schon abgeschrieben.
-- ab: erster Tag des Geschäftsjahrs, ab dem das Backend rechnet. monate: Nutzungsdauer. satz: bei degressiv in Hundertstel Prozent.
CREATE TABLE anlagen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id) ON DELETE CASCADE,
    konto INTEGER NOT NULL REFERENCES konten (id) ON DELETE CASCADE,
    buchung INTEGER REFERENCES buchungen (id) ON DELETE SET NULL,
    name TEXT NOT NULL,
    datum TEXT NOT NULL,
    kosten INTEGER NOT NULL CHECK (kosten > 0),
    methode TEXT NOT NULL,
    monate INTEGER NOT NULL DEFAULT 0,
    satz INTEGER NOT NULL DEFAULT 0,
    vorher INTEGER NOT NULL DEFAULT 0,
    ab TEXT NOT NULL,
    abgang TEXT NOT NULL DEFAULT ''
);
CREATE INDEX anlagen_firma ON anlagen (firma, datum);
CREATE INDEX anlagen_buchung ON anlagen (buchung);

-- Welche Buchung welche Anschaffung in welchem Geschäftsjahr abschreibt. Die Beträge stehen nur in der Buchung.
CREATE TABLE abschreibungen (
    buchung INTEGER PRIMARY KEY REFERENCES buchungen (id) ON DELETE CASCADE,
    anlage INTEGER NOT NULL REFERENCES anlagen (id) ON DELETE CASCADE,
    jahr INTEGER NOT NULL REFERENCES jahre (id) ON DELETE CASCADE
);
CREATE INDEX abschreibungen_anlage ON abschreibungen (anlage, jahr);

-- Regelmäßige Zahlungen um den Jahreswechsel, die in der EÜR zu einem anderen Geschäftsjahr zählen als dem ihres Datums.
CREATE TABLE euerjahre (
    buchung INTEGER PRIMARY KEY REFERENCES buchungen (id) ON DELETE CASCADE,
    jahr INTEGER NOT NULL REFERENCES jahre (id) ON DELETE CASCADE
);

-- Der mitgelieferte Kontenplan. Nur Konten, die noch so heißen wie ausgeliefert.
CREATE TEMP TABLE neu_konten (nummer TEXT, name TEXT, feld TEXT);
INSERT INTO neu_konten VALUES
    ('1010', 'Software und Lizenzen', '131'), ('1100', 'Grundstücke und Gebäude', '136'), ('1200', 'Maschinen und Werkzeuge', '130'), ('1300', 'Fahrzeuge', '130'), ('1400', 'Einrichtung und Geräte', '130'),
    ('3900', 'Umsatzsteuer an das Finanzamt', 'finanzamt'),
    ('5000', 'Waren und Material', '100'), ('5100', 'Fremdleistungen', '110'), ('5500', 'Löhne und Gehälter', '120'), ('5510', 'Sozialabgaben des Arbeitgebers', '120'), ('5520', 'Fortbildung', '281'),
    ('6000', 'Miete', '150'), ('6010', 'Strom, Gas und Wasser', '151'), ('6020', 'Reinigung und Instandhaltung', '151'), ('6100', 'Kraftstoff und Fahrzeugkosten', '146'), ('6110', 'Kfz-Versicherung und Kfz-Steuer', '145'),
    ('6200', 'Werbung', '224'), ('6210', 'Reisekosten', '221'), ('6220', 'Bewirtung, abziehbar', '175'), ('6225', 'Bewirtung, nicht abziehbar', '165'), ('6230', 'Geschenke', '174'),
    ('6300', 'Büromaterial', '229'), ('6310', 'Telefon und Internet', '280'), ('6320', 'Porto', '229'), ('6330', 'Hosting und Software', '228'), ('6340', 'Kleine Anschaffungen', '132'),
    ('6350', 'Steuerberatung und Buchführung', '194'), ('6360', 'Rechtsberatung', '194'), ('6370', 'Versicherungen', '223'), ('6380', 'Beiträge und Gebühren', '223'), ('6390', 'Kontoführung und Zahlungsdienste', '183'),
    ('6500', 'Abschreibungen', '130'), ('6600', 'Zinsen gezahlt', '234'), ('6700', 'Betriebliche Steuern', '223'), ('6900', 'Sonstige Ausgaben', '183');
UPDATE konten SET feld = COALESCE((SELECT feld FROM neu_konten AS n WHERE n.nummer = konten.nummer AND n.name = konten.name), '');
DROP TABLE neu_konten;

CREATE TEMP TABLE neu_konten (nummer TEXT, name TEXT, art TEXT, kategorie TEXT, steuer TEXT, feld TEXT);
INSERT INTO neu_konten VALUES
    ('3140', 'Einfuhrumsatzsteuer', 'steuer', 'Vorsteuer', '', '62'),
    ('4700', 'Verkauf von Anschaffungen', 'ertrag', 'Sonstige Erträge', 'U19', '102'),
    ('6510', 'Abschreibungen auf Software', 'aufwand', 'Abschreibungen', '', '131'),
    ('6520', 'Abschreibungen auf Gebäude', 'aufwand', 'Abschreibungen', '', '136'),
    ('6540', 'Auflösung Sammelposten', 'aufwand', 'Abschreibungen', '', '137'),
    ('6550', 'Restwert verkaufter Anschaffungen', 'aufwand', 'Abschreibungen', '', '135'),
    ('6710', 'Gewerbesteuer', 'aufwand', 'Steuern', 'V0', '168');
INSERT INTO konten (firma, nummer, name, art, kategorie, steuer, feld)
    SELECT firma, n.nummer, n.name, n.art, n.kategorie, n.steuer, n.feld FROM neu_konten AS n
    JOIN konten AS k ON k.nummer = '6500' AND k.name = 'Abschreibungen'
    WHERE NOT EXISTS (SELECT 1 FROM konten AS da WHERE da.firma = k.firma AND da.nummer = n.nummer) ORDER BY firma, n.nummer;
DROP TABLE neu_konten;

UPDATE steuerschluessel SET feld = CASE
    WHEN art = 'vorsteuer' THEN '66' WHEN art = 'umsatzsteuer' AND satz = 1900 THEN '81' WHEN art = 'umsatzsteuer' AND satz = 700 THEN '86' WHEN art = 'umsatzsteuer' THEN '35'
    WHEN art = 'eu' AND satz = 1900 THEN '89' WHEN art = 'eu' AND satz = 700 THEN '93' WHEN art = 'eu' THEN '95' WHEN kennung = 'U0' AND art = 'frei' THEN '48' ELSE '' END;
-- Diese drei meinten bisher Waren und Dienstleistungen zugleich. Sind sie schon benutzt, bleibt offen, was gemeint war.
UPDATE steuerschluessel SET name = 'Rechnung ohne Steuer, Firma außerhalb der EU oder Bauleistung', feld = '84' WHERE kennung = 'R19' AND art = 'empfaenger' AND NOT EXISTS (SELECT 1 FROM zeilen WHERE schluessel = steuerschluessel.id);
UPDATE steuerschluessel SET name = 'Waren an Firmen in der EU', feld = '41' WHERE kennung = 'UEU' AND art = 'frei' AND NOT EXISTS (SELECT 1 FROM zeilen WHERE schluessel = steuerschluessel.id);
UPDATE steuerschluessel SET name = 'Waren nach außerhalb der EU', feld = '43' WHERE kennung = 'UDR' AND art = 'frei' AND NOT EXISTS (SELECT 1 FROM zeilen WHERE schluessel = steuerschluessel.id);

CREATE TEMP TABLE neu_schluessel (vorlage TEXT, kennung TEXT, name TEXT, feld TEXT);
INSERT INTO neu_schluessel VALUES
    ('R19', 'D19', 'Dienstleistung von einer Firma in der EU 19 %', '46'),
    ('UEU', 'UEL', 'Dienstleistung an Firmen in der EU', '21'),
    ('UDR', 'UDL', 'Dienstleistung an Firmen außerhalb der EU', '45'),
    ('U0', 'U13', 'Rechnung ohne Steuer, der Kunde schuldet sie', '60');
INSERT INTO steuerschluessel (firma, kennung, name, art, satz, vorsteuerkonto, umsatzsteuerkonto, ab, bis, feld)
    SELECT s.firma, n.kennung, n.name, s.art, s.satz, s.vorsteuerkonto, s.umsatzsteuerkonto, s.ab, s.bis, n.feld FROM neu_schluessel AS n JOIN steuerschluessel AS s ON s.kennung = n.vorlage AND s.art IN ('frei', 'empfaenger')
    WHERE NOT EXISTS (SELECT 1 FROM steuerschluessel AS da WHERE da.firma = s.firma AND da.kennung = n.kennung) ORDER BY s.firma, s.id;
DROP TABLE neu_schluessel;
