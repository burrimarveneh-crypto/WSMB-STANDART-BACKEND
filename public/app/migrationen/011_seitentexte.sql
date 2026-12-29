-- Texte und Listen, die das Design zum Bearbeiten freigibt. Ohne Eintrag gilt der Text aus dem Design.
-- Bei Listen ist wert eine JSON-Liste, jeder Eintrag mit einer festen id.
CREATE TABLE seitentexte (
    seite TEXT NOT NULL,
    feld TEXT NOT NULL,
    wert TEXT NOT NULL,
    PRIMARY KEY (seite, feld)
);
