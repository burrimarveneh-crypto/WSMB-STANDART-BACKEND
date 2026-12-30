<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kundenbereich');

// Öffnet den Kundenbereich so, wie ihn der Kunde sieht. Nur zum Ansehen und nur, wenn der Benutzer auch hier alles davon sehen darf.
$kunde = kunde_aus_adresse();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !kundenbereich_aktiv() || !darf_kundenansicht($kunde['id'])) {
    weiterleiten(kunde_adresse($kunde['id'], 'kundenbereich'));
}
kundensitzung_beginnen($kunde['id'], null);
weiterleiten('/' . kundenbereich_seite()['adresse']);
