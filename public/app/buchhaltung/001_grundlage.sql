-- Eigene Datenbank daten/buchhaltung.sqlite, getrennt von website.sqlite: Eine zurückgespielte Sicherung der Website ändert keine Buchung.
-- Beträge in Cent, Steuersätze in Hundertstel Prozent (1900 = 19 %), Tage als JJJJ-MM-TT, Zeitpunkte als Sekunden.
CREATE TABLE firmen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    angelegt_am INTEGER NOT NULL
);

-- art und kategorie: siehe BUCHKONTO_ARTEN in kontenplan.php. rolle: wofür das Backend das Konto selbst benutzt, sonst leer.
-- steuer: Kennung des Steuerschlüssels, der beim Buchen vorgeschlagen wird. fremdnummer: Nummer beim Steuerbüro, freiwillig.
CREATE TABLE konten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    nummer TEXT NOT NULL,
    name TEXT NOT NULL,
    art TEXT NOT NULL,
    kategorie TEXT NOT NULL,
    rolle TEXT NOT NULL DEFAULT '',
    steuer TEXT NOT NULL DEFAULT '',
    fremdnummer TEXT NOT NULL DEFAULT '',
    aktiv INTEGER NOT NULL DEFAULT 1,
    UNIQUE (firma, nummer)
);

-- Dieselbe Kennung darf es für verschiedene Zeiträume geben. bis ist leer, solange der Schlüssel gilt.
CREATE TABLE steuerschluessel (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    kennung TEXT NOT NULL,
    name TEXT NOT NULL,
    art TEXT NOT NULL,
    satz INTEGER NOT NULL CHECK (satz BETWEEN 0 AND 10000),
    vorsteuerkonto INTEGER REFERENCES konten (id),
    umsatzsteuerkonto INTEGER REFERENCES konten (id),
    ab TEXT NOT NULL,
    bis TEXT NOT NULL DEFAULT '',
    UNIQUE (firma, kennung, ab)
);

-- Wie das Finanzamt rechnet, gilt pro Geschäftsjahr. gewinn: euer oder bilanz. umsatzsteuer: normal oder klein. versteuerung: soll oder ist.
CREATE TABLE jahre (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    beginn TEXT NOT NULL,
    ende TEXT NOT NULL,
    gewinn TEXT NOT NULL,
    umsatzsteuer TEXT NOT NULL,
    versteuerung TEXT NOT NULL,
    UNIQUE (firma, beginn)
);

CREATE TABLE monate (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    jahr INTEGER NOT NULL REFERENCES jahre (id),
    beginn TEXT NOT NULL,
    ende TEXT NOT NULL,
    gesperrt INTEGER NOT NULL DEFAULT 0,
    UNIQUE (jahr, beginn)
);

-- nummer: fortlaufend pro Geschäftsjahr, folge: fortlaufend pro Firma. Beide erst ab dem Festschreiben.
-- vorgang: Kennung aus dem Formular, damit ein Doppelklick nicht zweimal bucht. eingabe: JSON, wie es eingetippt wurde.
CREATE TABLE buchungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    monat INTEGER NOT NULL REFERENCES monate (id),
    jahr INTEGER NOT NULL REFERENCES jahre (id),
    status TEXT NOT NULL DEFAULT 'entwurf' CHECK (status IN ('entwurf', 'fest')),
    nummer INTEGER,
    folge INTEGER,
    datum TEXT NOT NULL,
    belegdatum TEXT NOT NULL,
    belegnummer TEXT NOT NULL,
    text TEXT NOT NULL,
    storno_zu INTEGER UNIQUE REFERENCES buchungen (id),
    vorgang TEXT NOT NULL UNIQUE,
    eingabe TEXT NOT NULL,
    erstellt_von TEXT NOT NULL,
    erstellt_am INTEGER NOT NULL,
    fest_von TEXT NOT NULL DEFAULT '',
    fest_am INTEGER,
    vorher TEXT NOT NULL DEFAULT '',
    pruefsumme TEXT NOT NULL DEFAULT '',
    UNIQUE (jahr, nummer),
    UNIQUE (firma, folge)
);
CREATE INDEX buchungen_datum ON buchungen (firma, datum, id);

-- schluessel: Steuerschlüssel der Zeile. steuer 1: Diese Zeile hat das Backend als Steuer berechnet. steuerbetrag: Steuer zur Zeile mit dem Nettobetrag.
-- konto_nummer, konto_name und schluessel_text halten fest, wie Konto und Schlüssel beim Buchen hießen.
CREATE TABLE zeilen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    buchung INTEGER NOT NULL REFERENCES buchungen (id),
    position INTEGER NOT NULL,
    konto INTEGER NOT NULL REFERENCES konten (id),
    soll INTEGER NOT NULL DEFAULT 0 CHECK (soll >= 0),
    haben INTEGER NOT NULL DEFAULT 0 CHECK (haben >= 0),
    schluessel INTEGER REFERENCES steuerschluessel (id),
    steuer INTEGER NOT NULL DEFAULT 0,
    steuerbetrag INTEGER NOT NULL DEFAULT 0,
    text TEXT NOT NULL DEFAULT '',
    konto_nummer TEXT NOT NULL,
    konto_name TEXT NOT NULL,
    schluessel_text TEXT NOT NULL DEFAULT '',
    CHECK (soll = 0 OR haben = 0),
    UNIQUE (buchung, position)
);
CREATE INDEX zeilen_konto ON zeilen (konto, buchung);

-- Dauerhaft, anders als das Protokoll der Website. alt und neu sind JSON.
CREATE TABLE verlauf (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL,
    zeit INTEGER NOT NULL,
    wer TEXT NOT NULL,
    aktion TEXT NOT NULL,
    was TEXT NOT NULL,
    alt TEXT NOT NULL DEFAULT '',
    neu TEXT NOT NULL DEFAULT '',
    vorher TEXT NOT NULL,
    pruefsumme TEXT NOT NULL
);
CREATE INDEX verlauf_firma ON verlauf (firma, id);

-- Ab hier lehnt die Datenbank selbst ab, was nicht sein darf, egal welche Stelle im Programm es versucht.
CREATE TRIGGER verlauf_fest BEFORE UPDATE ON verlauf BEGIN SELECT RAISE(ABORT, 'Der Verlauf der Buchhaltung ist unveränderlich.'); END;
CREATE TRIGGER verlauf_bleibt BEFORE DELETE ON verlauf BEGIN SELECT RAISE(ABORT, 'Der Verlauf der Buchhaltung ist unveränderlich.'); END;

CREATE TRIGGER buchung_als_entwurf BEFORE INSERT ON buchungen WHEN NEW.status <> 'entwurf'
BEGIN SELECT RAISE(ABORT, 'Eine Buchung beginnt als Entwurf.'); END;
CREATE TRIGGER buchung_fest BEFORE UPDATE ON buchungen WHEN OLD.status = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER buchung_bleibt BEFORE DELETE ON buchungen WHEN OLD.status = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER zeile_neu BEFORE INSERT ON zeilen WHEN (SELECT status FROM buchungen WHERE id = NEW.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER zeile_fest BEFORE UPDATE ON zeilen WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest' OR (SELECT status FROM buchungen WHERE id = NEW.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;
CREATE TRIGGER zeile_bleibt BEFORE DELETE ON zeilen WHEN (SELECT status FROM buchungen WHERE id = OLD.buchung) = 'fest'
BEGIN SELECT RAISE(ABORT, 'Eine feste Buchung ist unveränderlich.'); END;

CREATE TRIGGER buchung_festschreiben BEFORE UPDATE ON buchungen WHEN OLD.status = 'entwurf' AND NEW.status = 'fest'
BEGIN
    SELECT RAISE(ABORT, 'Soll und Haben sind nicht gleich.')
        WHERE (SELECT COUNT(*) < 2 OR SUM(soll) <> SUM(haben) OR SUM(soll) = 0 FROM zeilen WHERE buchung = NEW.id);
    SELECT RAISE(ABORT, 'Der Monat ist gesperrt oder passt nicht zum Datum.')
        WHERE NOT EXISTS (SELECT 1 FROM monate JOIN jahre ON jahre.id = monate.jahr WHERE monate.id = NEW.monat AND gesperrt = 0
            AND NEW.datum BETWEEN monate.beginn AND monate.ende AND jahre.id = NEW.jahr AND jahre.firma = NEW.firma);
    SELECT RAISE(ABORT, 'Ein Konto gehört zu einer anderen Firma.')
        WHERE EXISTS (SELECT 1 FROM zeilen JOIN konten ON konten.id = zeilen.konto WHERE buchung = NEW.id AND konten.firma <> NEW.firma);
    SELECT RAISE(ABORT, 'Nummer oder Prüfsumme fehlt.') WHERE NEW.nummer IS NULL OR NEW.folge IS NULL OR NEW.pruefsumme = '';
END;

CREATE TRIGGER monat_sperren BEFORE UPDATE ON monate WHEN NEW.gesperrt = 1 AND EXISTS (SELECT 1 FROM buchungen WHERE monat = NEW.id AND status = 'entwurf')
BEGIN SELECT RAISE(ABORT, 'In diesem Monat gibt es noch Entwürfe.'); END;
CREATE TRIGGER konto_benutzt BEFORE UPDATE ON konten
    WHEN (NEW.nummer <> OLD.nummer OR NEW.art <> OLD.art OR NEW.firma <> OLD.firma) AND EXISTS (SELECT 1 FROM zeilen WHERE konto = OLD.id)
BEGIN SELECT RAISE(ABORT, 'Das Konto ist schon benutzt.'); END;
CREATE TRIGGER schluessel_benutzt BEFORE UPDATE ON steuerschluessel
    WHEN (NEW.kennung <> OLD.kennung OR NEW.art <> OLD.art OR NEW.satz <> OLD.satz OR NEW.firma <> OLD.firma OR NEW.ab <> OLD.ab
        OR NEW.vorsteuerkonto IS NOT OLD.vorsteuerkonto OR NEW.umsatzsteuerkonto IS NOT OLD.umsatzsteuerkonto)
        AND EXISTS (SELECT 1 FROM zeilen WHERE schluessel = OLD.id)
BEGIN SELECT RAISE(ABORT, 'Der Steuerschlüssel ist schon benutzt.'); END;
CREATE INDEX zeilen_schluessel ON zeilen (schluessel);
