<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
require __DIR__ . '/../app/pdf.php';
$firma = buch_starten();
anmeldung_verlangen(bereich: 'herunterladen');

// Mit id ein gespeicherter Abschluss, mit jahr der vorläufige Stand.
$abschluss = abschluesse($firma['id'])[(int) aus_adresse('id')] ?? null;
$jahr = buchjahre($firma['id'])[$abschluss['jahr'] ?? (int) aus_adresse('jahr')] ?? weiterleiten('/admin/jahresabschluss.php');
$werte = $abschluss ? abschluss_werte_laden($firma['id'], $abschluss['id']) : abschluss_werte($firma['id'], $jahr, abschluss_punkte($firma['id'], $jahr));
$pdf = abschluss_pdf($werte, $abschluss);
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="Jahresabschluss-' . substr($jahr['ende'], 0, 4) . ($abschluss ? '-Fassung-' . $abschluss['fassung'] : '-vorlaeufig') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
