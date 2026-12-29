<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/tabelle.php';
admin_starten();
anmeldung_verlangen(bereich: 'anfragen');
anmeldung_verlangen(bereich: 'herunterladen');

// Dieselben Filter wie in der Liste. Jede Beschriftung aus den Formularen wird eine Spalte.
$suche = is_string($_GET['suche'] ?? null) ? mb_substr(trim(mb_scrub($_GET['suche'])), 0, 100) : '';
$anfragen = anfragen_suchen($suche, ($_GET['zeigen'] ?? '') === 'neue');
if (!$anfragen) {
    weiterleiten('/admin/anfragen.php');
}
$spalten = [];
foreach ($anfragen as $anfrage) {
    $spalten += array_fill_keys(array_column($anfrage['inhalt'], 'name'), '');
}
$zeilen = [['Eingegangen', 'Gelesen', 'Formular', 'Seite', ...array_map(strval(...), array_keys($spalten))]];
foreach ($anfragen as $anfrage) {
    $werte = $spalten;
    foreach ($anfrage['inhalt'] as $feld) {
        // Zwei Felder mit derselben Beschriftung teilen sich eine Spalte.
        $werte[$feld['name']] = trim($werte[$feld['name']] . "\n" . anfrage_anzeigewert($feld));
    }
    $zeilen[] = [$anfrage['zeit'], $anfrage['gelesen'] ? 'Ja' : 'Nein', $anfrage['formular'], seiten()[$anfrage['seite']]['name'] ?? $anfrage['seite'], ...array_values($werte)];
}
$tabelle = tabelle_xlsx('Anfragen', $zeilen);
protokollieren('Anfragen heruntergeladen', 'Anzahl: ' . count($anfragen));
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Anfragen-' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . strlen($tabelle));
echo $tabelle;
