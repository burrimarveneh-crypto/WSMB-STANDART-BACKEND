<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/tabelle.php';
admin_starten();
anmeldung_verlangen(bereich: 'kunden');
anmeldung_verlangen(bereich: 'herunterladen');

// Dieselben Filter wie in der Liste.
$kunden = kunden_suchen(mb_substr(trim(aus_adresse('suche')), 0, 100), in_array(aus_adresse('status'), KUNDENSTATUS, true) ? aus_adresse('status') : '');
if (!$kunden) {
    weiterleiten('/admin/kunden.php');
}
$zeilen = [['Nummer', ...array_column(kunde_felder(), 0), 'Angelegt']];
foreach ($kunden as $kunde) {
    $zeilen[] = [(string) kundennummer($kunde['id']), ...array_map(fn (string $feld): string => $kunde[$feld], array_keys(kunde_felder())), $kunde['erstellt_am']];
}
$tabelle = tabelle_xlsx(einstellung('kunden_mehrzahl'), $zeilen);
protokollieren('Liste aus der Kundenverwaltung heruntergeladen', 'Anzahl: ' . count($kunden));
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . adresse_aus_text(einstellung('kunden_mehrzahl')) . '-' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . strlen($tabelle));
echo $tabelle;
