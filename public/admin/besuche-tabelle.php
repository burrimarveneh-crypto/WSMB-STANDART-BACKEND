<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
require __DIR__ . '/../app/tabelle.php';
admin_starten();
// Die Tabelle unter dem Diagramm für Excel: mit seite für eine Seite, sonst für die ganze Website.
$seite = is_string($_GET['seite'] ?? null) ? $_GET['seite'] : GANZE_WEBSITE;
anmeldung_verlangen(bereich: $seite === GANZE_WEBSITE ? 'analysen' : 'seiten');
anmeldung_verlangen(bereich: 'herunterladen');
if ($seite !== GANZE_WEBSITE && !isset(seiten()[$seite])) {
    weiterleiten('/admin/seiten.php');
}
$zeitraum = is_string($_GET['zeitraum'] ?? null) && isset(ZEITRAEUME[$_GET['zeitraum']]) ? $_GET['zeitraum'] : '30';

$zeilen = [[$zeitraum === 'jahr' ? 'Monat' : 'Tag', 'Besucher', 'Aufrufe']];
foreach (array_reverse(besuche_auswerten($seite, $zeitraum)) as $zeile) {
    $zeilen[] = [
        $zeitraum === 'jahr' ? $zeile['name'] : (new DateTimeImmutable($zeile['abschnitt']))->format('d.m.Y'),
        (float) $zeile['besucher'],
        (float) $zeile['aufrufe'],
    ];
}
$tabelle = tabelle_xlsx('Besucher', $zeilen);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Besucher-' . ($seite === GANZE_WEBSITE ? '' : adresse_aus_text(seiten()[$seite]['name']) . '-') . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . strlen($tabelle));
echo $tabelle;
