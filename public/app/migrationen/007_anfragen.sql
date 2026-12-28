-- inhalt ist eine Liste aus {name, typ, wert}. So bleiben alte Anfragen lesbar, wenn sich das Formular ändert.
CREATE TABLE anfragen (
    id INTEGER PRIMARY KEY,
    formular TEXT NOT NULL,
    seite TEXT NOT NULL,
    inhalt TEXT NOT NULL,
    stempel TEXT NOT NULL UNIQUE,
    zeit INTEGER NOT NULL,
    gelesen INTEGER NOT NULL DEFAULT 0,
    mail_fehler TEXT NOT NULL DEFAULT ''
);

-- Bremse gegen Massenversand. Enthält keine IP-Adressen, nur verschlüsselte Kennungen der letzten Stunde.
CREATE TABLE formular_versuche (
    kennung TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
