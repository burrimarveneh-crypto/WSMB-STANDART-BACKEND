<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
// Datei aus einer Akte (kunde und datei) oder das Dokument eines Vertrags (vertrag).
$vertrag = (int) aus_adresse('vertrag');
anmeldung_verlangen(bereich: $vertrag ? 'vertraege' : 'kunden');
anmeldung_verlangen(bereich: 'herunterladen');
$datei = datei_finden($vertrag ? vertrag_bezug($vertrag) : kundendatei_bezug((int) aus_adresse('kunde'), aus_adresse('datei'))) ?? weiterleiten('/admin/kunden.php');
datei_senden($datei);
