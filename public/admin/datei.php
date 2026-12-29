<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
// Datei eines Eintrags für Benutzer des Backends, auch solange der Eintrag noch nicht zu sehen ist.
$id = is_string($_GET['eintrag'] ?? null) ? (int) $_GET['eintrag'] : 0;
$feld = is_string($_GET['feld'] ?? null) ? $_GET['feld'] : '';
$bereich = BEREICH_INHALT . abfrage('SELECT art FROM eintraege WHERE id = ?', [$id])->fetchColumn();
if (!in_array($bereich, inhaltsbereiche(), true)) {
    anmeldung_verlangen();
    weiterleiten('/admin/');
}
anmeldung_verlangen(bereich: $bereich);
$datei = datei_finden(dateibezug($id, $feld)) ?? weiterleiten('/admin/inhalt.php?art=' . substr($bereich, strlen(BEREICH_INHALT)) . '&id=' . $id);
datei_senden($datei);
