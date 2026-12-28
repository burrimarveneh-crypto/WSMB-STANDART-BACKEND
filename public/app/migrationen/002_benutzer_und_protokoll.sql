ALTER TABLE benutzer ADD COLUMN rolle TEXT NOT NULL DEFAULT 'redakteur' CHECK (rolle IN ('admin', 'redakteur'));
ALTER TABLE benutzer ADD COLUMN aktiv INTEGER NOT NULL DEFAULT 1;
ALTER TABLE benutzer ADD COLUMN totp_geheimnis TEXT;
ALTER TABLE benutzer ADD COLUMN totp_letzter_schritt INTEGER NOT NULL DEFAULT 0;
ALTER TABLE benutzer ADD COLUMN einladung_hash TEXT;
ALTER TABLE benutzer ADD COLUMN einladung_bis INTEGER;

-- Bisher gab es nur das eine Konto aus der Ersteinrichtung.
UPDATE benutzer SET rolle = 'admin';

CREATE TABLE notfallcodes (
    id INTEGER PRIMARY KEY,
    benutzer_id INTEGER NOT NULL REFERENCES benutzer (id) ON DELETE CASCADE,
    code_hash TEXT NOT NULL
);
CREATE INDEX idx_notfallcodes_benutzer ON notfallcodes (benutzer_id);

-- Ohne Fremdschlüssel: Einträge bleiben erhalten, wenn ein Konto gelöscht wird.
CREATE TABLE protokoll (
    id INTEGER PRIMARY KEY,
    zeit INTEGER NOT NULL,
    wer TEXT NOT NULL,
    aktion TEXT NOT NULL,
    details TEXT NOT NULL DEFAULT '',
    ip TEXT NOT NULL
);
CREATE INDEX idx_protokoll_zeit ON protokoll (zeit);
