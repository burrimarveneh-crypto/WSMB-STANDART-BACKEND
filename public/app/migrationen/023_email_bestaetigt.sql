-- Zeitpunkt, zu dem jemand bewiesen hat, dass ihm das Postfach gehört. 0: noch nicht, auch bei allen bisherigen Konten.
ALTER TABLE benutzer ADD COLUMN email_bestaetigt INTEGER NOT NULL DEFAULT 0;

-- Codes, die gerade unterwegs sind. email ist die Adresse, die bestätigt wird. Ist sie neu, gilt bis dahin die alte.
CREATE TABLE emailcodes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    benutzer_id INTEGER NOT NULL REFERENCES benutzer (id) ON DELETE CASCADE,
    email TEXT NOT NULL,
    code TEXT NOT NULL,
    versuche INTEGER NOT NULL DEFAULT 0,
    zeit INTEGER NOT NULL
);
CREATE INDEX idx_emailcodes_benutzer ON emailcodes (benutzer_id);
