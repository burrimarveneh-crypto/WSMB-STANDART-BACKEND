<?php
// Was der Kunde im Backend laufend veröffentlicht. Jede Inhaltsart bekommt dort einen eigenen Menüpunkt. Erklärung in DESIGN.md.
return [
    'neuigkeiten' => [
        'name' => 'Neuigkeiten',
        'eintrag' => 'Neuigkeit',
        'seite' => 'neuigkeiten',
        'eigene_seite' => true,
        'felder' => [
            'titel' => ['Titel', 'text', 'pflicht' => true, 'max' => 80],
            'tag' => ['Datum der Veranstaltung', 'datum', 'hilfe' => 'Nur ausfüllen, wenn es um einen Termin geht.'],
            'text' => ['Text', 'formatiert', 'pflicht' => true],
            'bild' => ['Bild', 'bild'],
            'anhang' => ['Anhang', 'datei'],
        ],
        'stellen' => [
            'slider' => ['name' => 'Slider auf der Startseite', 'anzahl' => 5],
        ],
    ],
    'downloads' => [
        'name' => 'Downloads',
        'eintrag' => 'Datei',
        'seite' => 'downloads',
        'sortierung' => 'hand',
        'felder' => [
            'name' => ['Name', 'text', 'pflicht' => true],
            'hinweis' => ['Hinweis', 'text', 'hilfe' => 'Zum Beispiel, ab wann die Datei gilt.'],
            'datei' => ['Datei', 'datei', 'pflicht' => true],
        ],
    ],
];
