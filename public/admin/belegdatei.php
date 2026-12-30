<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
anmeldung_verlangen(bereich: 'herunterladen');
$beleg = beleg_laden($firma['id'], (int) aus_adresse('id')) ?? weiterleiten('/admin/belege.php');
// Neben dem Formular steht der Beleg in einem Rahmen auf derselben Website.
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'");
datei_senden($beleg, ordner: belege_ordner());
