-- Fremde Server, die der Browser beim Ansehen der eigenen Website blockiert hat. Meldungen kommen nur von Geräten,
-- auf denen man sich im Backend angemeldet hat. Gespeichert wird nichts über Personen.
CREATE TABLE blockierte_server (
    host TEXT PRIMARY KEY,
    seite TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
