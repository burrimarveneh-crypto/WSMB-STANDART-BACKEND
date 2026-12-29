<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
require __DIR__ . '/../app/frontend.php';
require __DIR__ . '/../app/inhaltsverwaltung.php';
admin_starten();
// Zeigt einen gespeicherten Eintrag so, wie er auf der Website aussehen wird, auch als Entwurf.
$art = art_aus_adresse();
$eintrag = eintrag_laden($art['schluessel'], is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0)
    ?? weiterleiten('/admin/inhalte.php?art=' . $art['schluessel']);
vorschau_eintrag($eintrag['id']);
csp_senden();
ob_start();
seite_ausgeben($art['eigene_seite'] ? eintragsseite($art, $eintrag) : seite_laden($art['seite']));
ob_end_flush();
