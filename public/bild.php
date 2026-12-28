<?php
declare(strict_types=1);

// Liefert hochgeladene Bilder aus. Sie liegen außerhalb des öffentlichen Ordners.
require __DIR__ . '/app/voraussetzungen.php';
require __DIR__ . '/app/bootstrap.php';

$datei = $_GET['d'] ?? '';
$groesse = $_GET['g'] ?? 'gross';
$gueltig = is_string($datei) && preg_match('/^[a-f0-9]{24}$/D', $datei)
    && is_string($groesse) && (isset(BILD_GROESSEN[$groesse]) || in_array($groesse, ['symbol', 'teilen'], true));
$pfad = $gueltig ? bild_pfad($datei, ['symbol' => 'klein', 'teilen' => 'gross'][$groesse] ?? $groesse) : '';

header('X-Content-Type-Options: nosniff');
if ($pfad === '' || !is_file($pfad)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Bild nicht gefunden.');
}
// Der Inhalt zu einem Dateinamen ändert sich nie, also darf der Browser ihn dauerhaft behalten.
header('Cache-Control: public, max-age=31536000, immutable');
if ($groesse === 'symbol') {
    header('Content-Type: image/png');
    symbol_ausgeben($pfad);
    exit;
}
if ($groesse === 'teilen') {
    header('Content-Type: image/jpeg');
    teilen_ausgeben($pfad);
    exit;
}
header('Content-Type: image/webp');
header('Content-Length: ' . filesize($pfad));
readfile($pfad);
