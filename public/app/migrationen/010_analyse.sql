-- Tageszahlen für die ganze Website, nie Angaben zu einzelnen Personen. art: besucher, herkunft, geraet, einstieg,
-- anfrage (wert: Name des Formulars) und fehlt (wert: aufgerufene Adresse, die es nicht gibt).
CREATE TABLE kennzahlen (
    tag TEXT NOT NULL,
    art TEXT NOT NULL,
    wert TEXT NOT NULL,
    anzahl INTEGER NOT NULL,
    PRIMARY KEY (art, tag, wert)
);
INSERT INTO kennzahlen (tag, art, wert, anzahl)
SELECT date(zeit, 'unixepoch', 'localtime'), 'anfrage', formular, COUNT(*) FROM anfragen GROUP BY 1, 3;

-- Alte Adressen, z. B. einer früheren Website. ziel ist der Schlüssel der Seite, damit es auch nach einer Umbenennung stimmt.
CREATE TABLE weiterleitungen (
    alt TEXT PRIMARY KEY,
    ziel TEXT NOT NULL
);

-- Besucher der ganzen Website wurden bisher nicht gezählt. Als Näherung gilt je Tag die Seite mit den meisten Besuchern.
INSERT INTO kennzahlen (tag, art, wert, anzahl)
SELECT tag, 'besucher', '', MAX(besucher) FROM besuche GROUP BY tag HAVING MAX(besucher) > 0;
