-- Der Kundenadmin leitet das Team und sieht alles, was für den Kunden freigegeben ist. Mitarbeiter sehen davon nur, was in rechte steht.
ALTER TABLE benutzer ADD COLUMN leitet_team INTEGER NOT NULL DEFAULT 0;
ALTER TABLE benutzer ADD COLUMN rechte TEXT NOT NULL DEFAULT '';

-- Bisherige Redakteure behalten genau das, was sie bis jetzt gesehen haben.
UPDATE benutzer SET rechte = COALESCE(
    (SELECT wert FROM einstellungen WHERE schluessel = 'rechte_redakteur'),
    'anfragen,seiten,analysen,medien'
) WHERE rolle = 'redakteur';
