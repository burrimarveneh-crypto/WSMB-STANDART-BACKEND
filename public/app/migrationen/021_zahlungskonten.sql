-- Konten, auf die Kunden zahlen, jedes mit eigenen Angaben für die Rechnung. name ist nur im Backend zu sehen.
-- sepa, karte, einzug_frist: automatisches Abbuchen über Stripe. Der Schlüssel dafür liegt in daten/stripe.json.
CREATE TABLE konten (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    inhaber TEXT NOT NULL,
    strasse TEXT NOT NULL,
    plz TEXT NOT NULL,
    ort TEXT NOT NULL,
    telefon TEXT NOT NULL DEFAULT '',
    email TEXT NOT NULL DEFAULT '',
    steuernummer TEXT NOT NULL DEFAULT '',
    ustid TEXT NOT NULL DEFAULT '',
    iban TEXT NOT NULL,
    umsatzsteuer TEXT NOT NULL,
    sepa INTEGER NOT NULL DEFAULT 1,
    karte INTEGER NOT NULL DEFAULT 1,
    einzug_frist TEXT NOT NULL DEFAULT '3 Tage'
);

CREATE TABLE rechnungsvorlagen (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    konto INTEGER NOT NULL REFERENCES konten (id),
    frist TEXT NOT NULL,
    einleitung TEXT NOT NULL DEFAULT '',
    schluss TEXT NOT NULL DEFAULT ''
);

-- konto leer: das Konto der Vorlage.
ALTER TABLE vertraege ADD COLUMN konto INTEGER REFERENCES konten (id);
ALTER TABLE vertraege ADD COLUMN vorlage INTEGER REFERENCES rechnungsvorlagen (id);
ALTER TABLE rechnungen ADD COLUMN konto INTEGER REFERENCES konten (id) ON DELETE SET NULL;
ALTER TABLE einzuege ADD COLUMN konto INTEGER REFERENCES konten (id);

-- Nummer des Kunden bei Stripe, je Konto eine andere.
CREATE TABLE stripe_kunden (
    kunde INTEGER NOT NULL REFERENCES kunden (id) ON DELETE CASCADE,
    konto INTEGER NOT NULL REFERENCES konten (id) ON DELETE CASCADE,
    nummer TEXT NOT NULL,
    PRIMARY KEY (kunde, konto)
);

-- Angaben, die bisher in den Einstellungen für Rechnungen standen, werden zum ersten Konto.
INSERT INTO konten (name, inhaber, strasse, plz, ort, telefon, email, steuernummer, ustid, iban, umsatzsteuer)
    SELECT 'Konto 1', COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'rechnung_name'), ''), COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'strasse'), ''),
        COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'plz'), ''), COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'ort'), ''),
        COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'telefon'), ''), COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'email'), ''),
        COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'rechnung_steuernummer'), ''), COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'ust_id'), ''),
        wert, COALESCE((SELECT wert FROM einstellungen WHERE schluessel = 'rechnung_umsatzsteuer'), 'Mit Umsatzsteuer')
    FROM einstellungen WHERE schluessel = 'rechnung_iban' AND wert <> '';
UPDATE vertraege SET konto = (SELECT MIN(id) FROM konten) WHERE rechnung_naechste <> '';
UPDATE rechnungen SET konto = (SELECT MIN(id) FROM konten);
DELETE FROM einstellungen WHERE schluessel IN ('rechnung_name', 'rechnung_steuernummer', 'rechnung_iban', 'rechnung_umsatzsteuer', 'zahlung_sepa', 'zahlung_karte', 'zahlung_frist');
