<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen();

// Nicht ist_admin(): Das ist in der Ansicht des Kunden false, und dann käme man nicht mehr zurück.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $benutzer['rolle'] === 'admin') {
    if (eingabe('aktion') === 'beenden') {
        unset($_SESSION['kundenansicht']);
        weiterleiten('/admin/benutzer.php');
    }
    $_SESSION['kundenansicht'] = true;
}
weiterleiten('/admin/');
