-- zeiten ist JSON: Wochentag (1 = Montag) => [[von, bis], …]. abo: geheimer Teil der Adresse für das Kalender-Abo, leer heißt aus.
CREATE TABLE kalender (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    zeiten TEXT NOT NULL,
    abo TEXT NOT NULL DEFAULT ''
);
INSERT INTO kalender (name, zeiten) VALUES ('Kalender', '{"1":[["09:00","17:00"]],"2":[["09:00","17:00"]],"3":[["09:00","17:00"]],"4":[["09:00","17:00"]],"5":[["09:00","17:00"]]}');

-- dauer, pause und takt in Minuten, vorlauf in Stunden, voraus in Tagen.
CREATE TABLE terminarten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    beschreibung TEXT NOT NULL DEFAULT '',
    dauer INTEGER NOT NULL,
    pause INTEGER NOT NULL DEFAULT 0,
    takt INTEGER NOT NULL,
    ort TEXT NOT NULL,
    ort_angabe TEXT NOT NULL DEFAULT '',
    vorlauf INTEGER NOT NULL,
    voraus INTEGER NOT NULL,
    online INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE terminart_kalender (
    terminart INTEGER NOT NULL REFERENCES terminarten (id) ON DELETE CASCADE,
    kalender INTEGER NOT NULL REFERENCES kalender (id) ON DELETE CASCADE,
    PRIMARY KEY (terminart, kalender)
);

-- Auch gesperrte Zeiten stehen hier. Dort heißt kalender NULL: gilt für alle.
-- titel, ort und pause sind Kopien der Terminart, damit spätere Änderungen daran nichts verschieben.
-- wunsch: neuer Beginn, um den der Besucher gebeten hat. folge zählt Änderungen für die Kalenderdatei.
CREATE TABLE termine (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    status TEXT NOT NULL,
    kalender INTEGER REFERENCES kalender (id) ON DELETE SET NULL,
    terminart INTEGER REFERENCES terminarten (id) ON DELETE SET NULL,
    kunde INTEGER REFERENCES kunden (id) ON DELETE SET NULL,
    titel TEXT NOT NULL,
    beginn INTEGER NOT NULL,
    ende INTEGER NOT NULL,
    pause INTEGER NOT NULL DEFAULT 0,
    wunsch INTEGER,
    ort TEXT NOT NULL DEFAULT '',
    ort_angabe TEXT NOT NULL DEFAULT '',
    name TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    telefon TEXT NOT NULL DEFAULT '',
    nachricht TEXT NOT NULL DEFAULT '',
    notiz TEXT NOT NULL DEFAULT '',
    stempel TEXT UNIQUE,
    folge INTEGER NOT NULL DEFAULT 0,
    erinnert INTEGER NOT NULL DEFAULT 0,
    mail_fehler TEXT NOT NULL DEFAULT '',
    erstellt_am INTEGER NOT NULL
);
CREATE INDEX termine_beginn ON termine (beginn);
CREATE INDEX termine_ende ON termine (ende);
