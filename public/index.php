<?php
declare(strict_types=1);

// Gehört zum Kern: findet zu jeder Adresse die passende Seite. Seiten und Aussehen stehen in design/.
require __DIR__ . '/app/voraussetzungen.php';
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/frontend.php';
require __DIR__ . '/app/besuche.php';

// Ein laufendes Update ruft jede Seite einmal auf. Das soll weder umgeleitet noch gezählt werden.
if (!ist_kernpruefung()) {
    auf_hauptadresse_leiten();
}
$pfad = rawurldecode((string) strtok($_SERVER['REQUEST_URI'], '?'));
$adresse = strtolower(trim($pfad, '/'));

if ($adresse === 'sitemap.xml') {
    sitemap_ausgeben();
    exit;
}
if ($adresse === 'robots.txt') {
    robots_ausgeben();
    exit;
}
if (preg_match('~^kalender/([0-9a-f]{40})$~D', $adresse, $teile) && kalenderabo_ausliefern($teile[1])) {
    exit;
}
if (wartung_aktiv() && vorschau_restzeit() === 0 && !ist_kernpruefung()) {
    wartungsseite_ausgeben($adresse);
    tagesaufgaben_anstossen();
    exit;
}
if ($adresse === 'cookie-wahl') {
    cookie_wahl_annehmen();
}
if ($adresse === 'blockiert') {
    blockiert_melden();
}
if (preg_match('~^dateien/(\d{1,9})/([a-z][a-z0-9_]*)$~D', $adresse, $teile)) {
    // Gibt es die Datei nicht oder ist sie geschützt, geht es unten mit der Fehlerseite weiter.
    eintragsdatei_ausliefern((int) $teile[1], $teile[2]);
}
$seite = seite_nach_adresse($adresse === 'index.php' ? '' : $adresse) ?? seite_zu_eintrag($adresse);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
// Änderungen sollen sofort sichtbar sein und jeder Besuch gezählt werden.
header('Cache-Control: no-cache, private');
csp_senden();
if (!$seite && ($neu = weiterleitung_finden($adresse)) !== null) {
    header('Location: ' . $neu, true, 301);
    exit;
}
if (!$seite) {
    fehlaufruf_zaehlen($adresse);
    http_response_code(404);
    header('X-Robots-Tag: noindex');
    require __DIR__ . '/design/nicht-gefunden.php';
    exit;
}
// Jede Seite hat genau eine Adresse: /Kontakt/ führt auf /kontakt.
if ($pfad !== '/' . $seite['adresse']) {
    header('Location: /' . $seite['adresse'], true, 301);
    exit;
}
if (!seite_bei_google($seite)) {
    header('X-Robots-Tag: noindex, nofollow');
}
if (!seite_offen($seite['schluessel'])) {
    schutz_ausgeben($seite);
    exit;
}
kundenbereich_annehmen($seite);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    formular_annehmen($seite);
    buchung_annehmen($seite);
}
// Erst sammeln, dann senden: Geht unterwegs etwas schief, erscheint eine ordentliche Fehlerseite.
ob_start();
seite_ausgeben($seite);
ob_end_flush();
if (ist_kernpruefung()) {
    exit;
}
// Die Seite nach dem Absenden eines Formulars oder einer Cookie-Auswahl ist kein neuer Besuch, ebenso die Schritte einer Terminbuchung und im Kundenbereich.
if (!array_intersect_key($_GET, array_flip(['gesendet', 'cookies', 'zeit', 'blatt', 'termin', 'schritt', 'teil', 'kuendigen']))) {
    besuch_zaehlen($seite['zaehlen'] ?? $seite['schluessel']);
}
tagesaufgaben_anstossen();
