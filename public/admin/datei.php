<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
// Datei eines Eintrags für Benutzer des Backends, auch solange der Eintrag noch nicht zu sehen ist.
$id = is_string($_GET['eintrag'] ?? null) ? (int) $_GET['eintrag'] : 0;
$feld = is_string($_GET['feld'] ?? null) ? $_GET['feld'] : '';
$art = abfrage('SELECT art FROM eintraege WHERE id = ?', [$id])->fetchColumn();
if ($art === false) {
    anmeldung_verlangen();
    weiterleiten('/admin/');
}
$bereich = BEREICH_INHALT . $art;
// Fehlt die Inhaltsart im Design, gibt es kein Recht dazu. Dann kommen nur Administratoren an die Datei.
$bekannt = in_array($bereich, inhaltsbereiche(), true);
anmeldung_verlangen(nur_admin: !$bekannt, bereich: $bekannt ? $bereich : []);
anmeldung_verlangen(bereich: 'herunterladen');
$datei = datei_finden(dateibezug($id, $feld)) ?? weiterleiten('/admin/inhalt.php?art=' . $art . '&id=' . $id);
datei_senden($datei);
