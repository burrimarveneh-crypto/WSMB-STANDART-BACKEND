-- Übergabe an das Steuerbüro. automatik: Das Konto rechnet bei DATEV die Steuer selbst. Darin steht das Kürzel des passenden Steuerschlüssels, „ja“ für einen anderen Satz.
-- datev: Schlüssel bei DATEV, 1 bis 4 Ziffern. 0 heißt: Dort ist keiner nötig.
ALTER TABLE konten ADD COLUMN automatik TEXT NOT NULL DEFAULT '';
ALTER TABLE steuerschluessel ADD COLUMN datev TEXT NOT NULL DEFAULT '';

-- laenge: Stellen der Sachkonten beim Steuerbüro. steuer: siehe DATEV_STEUER in datev.php.
CREATE TABLE steuerbuero (
    firma INTEGER PRIMARY KEY REFERENCES firmen (id),
    berater TEXT NOT NULL,
    mandant TEXT NOT NULL,
    laenge INTEGER NOT NULL,
    rahmen TEXT NOT NULL DEFAULT '',
    steuer TEXT NOT NULL
);

-- folge: bis zu welcher festen Buchung das Paket reicht. pruefsumme: die der letzten Buchung darin.
CREATE TABLE uebergaben (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    firma INTEGER NOT NULL REFERENCES firmen (id),
    art TEXT NOT NULL CHECK (art IN ('steuerbuero', 'pruefung')),
    von TEXT NOT NULL,
    bis TEXT NOT NULL,
    folge INTEGER NOT NULL,
    anzahl INTEGER NOT NULL,
    datev INTEGER NOT NULL,
    pruefsumme TEXT NOT NULL,
    wer TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX uebergaben_firma ON uebergaben (firma, id);
CREATE TRIGGER uebergabe_fest BEFORE UPDATE ON uebergaben BEGIN SELECT RAISE(ABORT, 'Eine vermerkte Übergabe ist unveränderlich.'); END;
CREATE TRIGGER uebergabe_bleibt BEFORE DELETE ON uebergaben BEGIN SELECT RAISE(ABORT, 'Eine vermerkte Übergabe ist unveränderlich.'); END;
