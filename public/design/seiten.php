<?php
declare(strict_types=1);

/*
 * Alle Seiten dieser Website. Zu jeder gehört die Datei seiten/SCHLÜSSEL.php mit dem kompletten Inhalt.
 * Der Schlüssel bleibt immer gleich, auch wenn sich Name oder Adresse ändern: Daran hängen Besucherzahlen und Bilder.
 *
 * name          Name im Backend
 * adresse       Teil nach der Domain, leer für die Startseite
 * unter         optional: Schlüssel der übergeordneten Seite, ohne Angabe direkt unter der Startseite
 * titel         optional: Seitentitel, solange im Backend keiner gespeichert ist, sonst gilt der Name
 * beschreibung  optional: ebenso die Beschreibung für Google
 * google        optional: false, um die Seite anfangs von Google auszunehmen
 * termine       optional: true bei der Seite mit terminbuchung(), nur bei einer
 * kundenbereich optional: true bei der Seite mit kundenbereich(), nur bei einer
 * medien        jedes Bild und Logo der Seite: name, datei (in bilder/) und alt (Bildbeschreibung).
 *               In der Seite steht dafür seitenbild('platz').
 *
 * texte         optional: Texte und Listen, die der Kunde im Backend ändern darf: 'feld' => ['Name im Backend', Typ, …].
 *               In der Seite stehen dafür seitentext('feld') und seitenliste('feld'), siehe DESIGN.md.
 *
 * Dies hier ist ein neutrales Beispiel.
 */
return [
    'startseite' => [
        'name' => 'Startseite',
        'adresse' => '',
        'medien' => [
            'titelbild' => ['name' => 'Titelbild', 'datei' => 'beispiel.webp', 'alt' => 'Berge mit Sonne'],
        ],
    ],
    'ueber-uns' => [
        'name' => 'Über uns',
        'adresse' => 'ueber-uns',
        'texte' => [
            'vorstellung' => ['Vorstellung', 'mehrzeilig', 'standard' => 'Hier stellt sich die Firma vor.'],
            'team' => ['Team', 'liste', 'felder' => [
                'name' => ['Name', 'text', 'pflicht' => true],
                'aufgabe' => ['Aufgabe', 'text'],
                'foto' => ['Foto', 'bild'],
            ]],
        ],
    ],
    'neuigkeiten' => [
        'name' => 'Neuigkeiten',
        'adresse' => 'neuigkeiten',
    ],
    'downloads' => [
        'name' => 'Downloads',
        'adresse' => 'downloads',
    ],
    'termine' => [
        'name' => 'Termine',
        'adresse' => 'termine',
        'termine' => true,
    ],
    'kundenbereich' => [
        'name' => 'Kundenbereich',
        'adresse' => 'kundenbereich',
        'kundenbereich' => true,
    ],
    'kontakt' => [
        'name' => 'Kontakt',
        'adresse' => 'kontakt',
    ],
    'impressum' => [
        'name' => 'Impressum',
        'adresse' => 'impressum',
    ],
    'datenschutz' => [
        'name' => 'Datenschutz',
        'adresse' => 'datenschutz',
    ],
];
