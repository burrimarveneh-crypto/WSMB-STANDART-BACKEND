<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kunden');
anmeldung_verlangen(bereich: 'herunterladen');

$kunde = kunde_aus_adresse();
if (!akte_vollstaendig_sichtbar($kunde)) {
    weiterleiten(kunde_adresse($kunde['id'], 'datenschutz'));
}
$dateien = kundendateien($kunde['id']);
foreach (vertraege_laden($kunde['id']) as $vertrag) {
    $dateien[] = datei_finden(vertrag_bezug($vertrag['id']));
}
$zip = daten_pfad('auskunft-' . bin2hex(random_bytes(8)) . '.zip');
// Räumt auch auf, wenn der Download abbricht.
register_shutdown_function(function () use ($zip): void {
    if (is_file($zip)) {
        unlink($zip);
    }
});
$archiv = new ZipArchive();
if ($archiv->open($zip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
    throw new RuntimeException('Die Auskunft kann nicht angelegt werden.');
}
$namen = [];
foreach (array_values(array_filter($dateien)) as $nummer => $datei) {
    // Mit Nummer, damit gleiche Namen sich nicht überschreiben.
    $namen[] = $name = sprintf('%02d ', $nummer + 1) . $datei['name'];
    $archiv->addFile(dateien_ordner() . '/' . $datei['ablage'], 'Dateien/' . $name);
}
foreach (rechnungen_laden('kunde = ?', [$kunde['id']]) as $rechnung) {
    $archiv->addFromString('Rechnungen/' . rechnung_dateiname($rechnung, 'pdf'), rechnung_pdf($rechnung['inhalt']));
}
$archiv->addFromString('Auskunft.html', auskunft_html($kunde, anfragen_zum_kunden($kunde), $namen));
if (!$archiv->close()) {
    throw new RuntimeException('Die Auskunft kann nicht geschrieben werden.');
}
akte_protokollieren('Auskunft heruntergeladen', $kunde['id']);
session_write_close();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="Auskunft-' . kundennummer($kunde['id']) . '-' . date('Y-m-d') . '.zip"');
header('Content-Length: ' . filesize($zip));
readfile($zip);
