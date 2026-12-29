<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/analyse.php';
require __DIR__ . '/../app/pdf.php';
admin_starten();
anmeldung_verlangen(bereich: 'analysen');
anmeldung_verlangen(bereich: 'herunterladen');

$zeitraum = is_string($_GET['zeitraum'] ?? null) && isset(ZEITRAEUME[$_GET['zeitraum']]) ? $_GET['zeitraum'] : '30';
$pdf = analyse_pdf(analyse_daten($zeitraum));
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="Website-Analyse-' . date('Y-m-d') . '.pdf"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
