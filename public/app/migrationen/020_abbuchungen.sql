-- einzug_an 1: Der Kunde darf für diesen Vertrag die Zahlung einrichten, danach wird abgebucht.
ALTER TABLE vertraege ADD COLUMN einzug_an INTEGER NOT NULL DEFAULT 0;
-- einzug 1: Auf der Rechnung steht, dass abgebucht wird.
ALTER TABLE rechnungen ADD COLUMN einzug INTEGER NOT NULL DEFAULT 0;
-- Zahlung, Rückzahlung oder Rückgabe bei Stripe (pi_, re_ oder pyr_, dp_), sonst leer.
ALTER TABLE zahlungen ADD COLUMN stripe_id TEXT NOT NULL DEFAULT '';
CREATE UNIQUE INDEX zahlungen_stripe ON zahlungen (stripe_id) WHERE stripe_id <> '';

-- Vom Kunden eingerichtete Zahlung. sitzung: noch nicht abgeschlossene Einrichtung bei Stripe. mittel: Zahlungsmittel bei Stripe, leer bis zum Abschluss.
-- anzeige: die letzten vier Stellen. gestoppt: Grund, warum nicht mehr abgebucht wird, oder leer.
CREATE TABLE einzuege (
    vertrag INTEGER PRIMARY KEY REFERENCES vertraege (id) ON DELETE CASCADE,
    sitzung TEXT NOT NULL DEFAULT '',
    mittel TEXT NOT NULL DEFAULT '',
    art TEXT NOT NULL DEFAULT '',
    anzeige TEXT NOT NULL DEFAULT '',
    eingerichtet_am INTEGER,
    gestoppt TEXT NOT NULL DEFAULT ''
);

-- status: geplant, laeuft, erfolgreich, fehlgeschlagen, zurueck. betrag in Cent. test 1: ohne echtes Geld.
CREATE TABLE abbuchungen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    rechnung INTEGER NOT NULL REFERENCES rechnungen (id) ON DELETE CASCADE,
    betrag INTEGER NOT NULL,
    status TEXT NOT NULL,
    schluessel TEXT NOT NULL UNIQUE,
    stripe_id TEXT NOT NULL DEFAULT '',
    grund TEXT NOT NULL DEFAULT '',
    test INTEGER NOT NULL,
    zeit INTEGER NOT NULL
);
CREATE INDEX abbuchungen_rechnung ON abbuchungen (rechnung);
-- Zu einer Rechnung läuft nie mehr als eine Abbuchung.
CREATE UNIQUE INDEX abbuchungen_offen ON abbuchungen (rechnung) WHERE status IN ('geplant', 'laeuft');
