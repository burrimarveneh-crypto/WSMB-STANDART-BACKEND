-- Abgeschlossene Geschäftsjahre. werte: JSON mit allem, was im Abschluss steht. Das PDF entsteht nur daraus.
-- uebertrag: die Buchung im neuen Jahr, die Gewinn und Privates ins Eigenkapital bringt. geoeffnet: Zeitpunkt, ab dem dieser Abschluss nicht mehr gilt.
CREATE TABLE abschluesse (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    jahr INTEGER NOT NULL REFERENCES jahre (id),
    fassung INTEGER NOT NULL,
    werte TEXT NOT NULL,
    uebertrag INTEGER REFERENCES buchungen (id),
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL,
    geoeffnet INTEGER,
    geoeffnet_von TEXT NOT NULL DEFAULT '',
    grund TEXT NOT NULL DEFAULT '',
    UNIQUE (jahr, fassung)
);
CREATE UNIQUE INDEX abschluss_gilt ON abschluesse (jahr) WHERE geoeffnet IS NULL;

CREATE TRIGGER abschluss_fest BEFORE UPDATE ON abschluesse WHEN OLD.geoeffnet IS NOT NULL OR NEW.geoeffnet IS NULL OR NEW.id <> OLD.id OR NEW.firma <> OLD.firma OR NEW.jahr <> OLD.jahr
    OR NEW.fassung <> OLD.fassung OR NEW.werte <> OLD.werte OR NEW.uebertrag IS NOT OLD.uebertrag OR NEW.wer <> OLD.wer OR NEW.zeit <> OLD.zeit
BEGIN SELECT RAISE(ABORT, 'Ein Abschluss ist unveränderlich.'); END;
CREATE TRIGGER abschluss_bleibt BEFORE DELETE ON abschluesse BEGIN SELECT RAISE(ABORT, 'Ein Abschluss ist unveränderlich.'); END;
CREATE TRIGGER monat_abgeschlossen BEFORE UPDATE ON monate WHEN OLD.gesperrt = 1 AND NEW.gesperrt = 0 AND EXISTS (SELECT 1 FROM abschluesse WHERE jahr = OLD.jahr AND geoeffnet IS NULL)
BEGIN SELECT RAISE(ABORT, 'Das Geschäftsjahr ist abgeschlossen.'); END;

-- Neue Konten und Zuordnungen für den mitgelieferten Kontenplan.
UPDATE konten SET feld = 'vorraete' WHERE nummer = '1500' AND name = 'Warenbestand' AND art = 'aktiv' AND feld = '';
UPDATE konten SET feld = 'kapital' WHERE nummer = '2000' AND name = 'Eigenkapital' AND art = 'passiv' AND feld = '';
UPDATE konten SET feld = 'privat' WHERE nummer IN ('2100', '2200') AND name IN ('Private Entnahmen', 'Private Einlagen') AND art = 'passiv' AND feld = '';
CREATE TEMP TABLE neu_konten (nummer TEXT, name TEXT, art TEXT, kategorie TEXT, feld TEXT);
INSERT INTO neu_konten VALUES
    ('1950', 'Im Voraus bezahlte Kosten', 'aktiv', 'Rechnungsabgrenzung', ''),
    ('2950', 'Im Voraus erhaltene Einnahmen', 'passiv', 'Rechnungsabgrenzung', ''),
    ('9800', 'Übertrag des Gewinns', 'verrechnung', 'Verrechnung', 'ergebnis');
INSERT INTO konten (firma, nummer, name, art, kategorie, feld)
    SELECT firma, n.nummer, n.name, n.art, n.kategorie, n.feld FROM neu_konten AS n
    JOIN konten AS k ON k.nummer = '6500' AND k.name = 'Abschreibungen'
    WHERE NOT EXISTS (SELECT 1 FROM konten AS da WHERE da.firma = k.firma AND da.nummer = n.nummer) ORDER BY firma, n.nummer;
DROP TABLE neu_konten;
