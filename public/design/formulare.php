<?php
declare(strict_types=1);

/*
 * Formulare dieser Website. In der Seite steht dafür formular('schlüssel').
 * Feld: [Beschriftung, Typ, weitere Angaben], Einzelheiten in DESIGN.md.
 *
 * Dies hier ist ein neutrales Beispiel.
 */
return [
    'kontakt' => [
        'name' => 'Kontaktformular',
        'knopf' => 'Nachricht senden',
        'danke' => 'Danke für deine Nachricht! Wir melden uns so schnell wie möglich.',
        'felder' => [
            'name' => ['Name', 'text', 'pflicht' => true, 'autocomplete' => 'name'],
            'email' => ['E-Mail', 'email', 'pflicht' => true],
            'telefon' => ['Telefon', 'telefon'],
            'nachricht' => ['Nachricht', 'mehrzeilig', 'pflicht' => true],
        ],
    ],
];
