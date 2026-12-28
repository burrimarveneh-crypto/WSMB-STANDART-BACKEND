-- Leistungen und Referenzen sind vorerst entfallen.
DROP TABLE leistungen;
DROP TABLE referenzen;
DELETE FROM einstellungen WHERE schluessel IN ('bereich_leistungen', 'bereich_referenzen');

ALTER TABLE benutzer ADD COLUMN darstellung TEXT NOT NULL DEFAULT 'hell';
