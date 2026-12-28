<?php
/*
 * Prüft den Server, bevor irgendetwas anderes geladen wird. Diese Datei muss auch altes PHP lesen können,
 * deshalb hier nur einfache Schreibweisen ohne Typen verwenden.
 */

const PHP_MINDESTENS = '8.3.0';

/** Gibt eine Erklärung zurück oder '', wenn alles da ist. */
function voraussetzung_fehlt($version, $erweiterungen)
{
    if (version_compare($version, PHP_MINDESTENS, '<')) {
        return 'Eingestellt ist PHP ' . $version . ', nötig ist PHP 8.3 oder neuer. Die Version lässt sich in der Verwaltung des Hostings ändern.';
    }
    $fehlt = array_diff(array('pdo_sqlite', 'mbstring'), array_map('strtolower', $erweiterungen));
    return $fehlt ? 'Diese PHP-Erweiterungen fehlen: ' . implode(', ', $fehlt) . '. Sie lassen sich in der Verwaltung des Hostings einschalten.' : '';
}

$voraussetzung = voraussetzung_fehlt(PHP_VERSION, get_loaded_extensions());
if ($voraussetzung !== '') {
    if (PHP_SAPI === 'cli') {
        echo $voraussetzung . "\n";
        exit(1);
    }
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Gerade nicht erreichbar</title><h1>Diese Website ist gerade nicht erreichbar</h1>'
        . '<p>Bitte versuche es später noch einmal.</p><p>Für den Betreiber: ' . htmlspecialchars($voraussetzung) . '</p></html>';
    exit;
}
unset($voraussetzung);
