-- Die übernommenen Fassungen. Nur sie erscheinen auf der Website, nie ein ungeprüfter Entwurf.
CREATE TABLE rechtstexte (
    art TEXT PRIMARY KEY,
    inhalt TEXT NOT NULL,
    fassung TEXT NOT NULL,
    zeit INTEGER NOT NULL
);
