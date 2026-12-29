<?php
declare(strict_types=1);

/*
 * Tauscht bei einem Update die Dateien des Kerns auf dem Server aus. Den Ablauf steuert update.php.
 * Läuft gerade ein Austausch, treffen Besucher auf halb neue Dateien. Deshalb hält kernwechsel_abwarten() sie ganz am Anfang
 * jedes Aufrufs an. Diese Datei benutzt aus demselben Grund nichts aus anderen Dateien außer meldungsseite.php.
 *
 * In daten/kern/ liegen währenddessen: neu/ und alt/ (je eine vollständige Kopie des Kerns) und wechsel.json.
 */

/** Danach gilt ein Austausch als abgebrochen und wird beim nächsten Aufruf zu Ende gebracht. */
const KERNWECHSEL_DAUER = 10 * 60;

function kern_ordner(string $datei = ''): string
{
    return (getenv('WSMB_DATEN') ?: dirname(__DIR__, 2) . '/daten') . '/kern' . ($datei === '' ? '' : '/' . $datei);
}

/** true, wenn dieser Aufruf vom laufenden Update selbst kommt und die Website prüft. */
function ist_kernpruefung(?bool $setzen = null): bool
{
    static $pruefung = false;
    return $pruefung = $setzen ?? $pruefung;
}

/** Läuft vor allem anderen. Im Normalfall sieht das nur nach, ob es eine Datei gibt. */
function kernwechsel_abwarten(): void
{
    $datei = kern_ordner('wechsel.json');
    if (PHP_SAPI === 'cli' || !is_file($datei)) {
        return;
    }
    $wechsel = json_decode((string) @file_get_contents($datei), true);
    if (is_array($wechsel) && hash_equals($wechsel['schluessel'], (string) ($_SERVER['HTTP_X_KERNPRUEFUNG'] ?? ''))) {
        ist_kernpruefung(true);
        header('X-Kernversion: ' . VERSION);
        return;
    }
    if (is_array($wechsel) && time() - $wechsel['seit'] > KERNWECHSEL_DAUER) {
        $sperre = fopen(kern_ordner('wechsel.sperre'), 'c');
        if ($sperre && flock($sperre, LOCK_EX | LOCK_NB) && is_file($datei)) {
            kern_einsetzen($wechsel['ziel']);
            unlink($datei);
        }
    }
    meldungsseite_kopf(503);
    header('Retry-After: 30');
    header('Refresh: 5');
    echo meldungsseite_html('Gleich geht es weiter', 'Diese Website wird gerade aktualisiert. Die Seite lädt sich von selbst neu.');
    exit;
}

/** Hält alle anderen Aufrufe an. $ziel (neu oder alt) wird eingesetzt, falls der Austausch abbricht. */
function kernwechsel_vormerken(string $schluessel, string $ziel): void
{
    $datei = kern_ordner('wechsel.json');
    kern_datei_schreiben($datei, json_encode(['seit' => time(), 'schluessel' => $schluessel, 'ziel' => $ziel], JSON_THROW_ON_ERROR));
}

/** Pfade des Kerns im öffentlichen Ordner. Das Design und der ganze Ordner sind nie dabei. */
function kern_pfade(string $wurzel): array
{
    $zeilen = @file($wurzel . '/public/app/kernpfade.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    return array_values(array_filter(
        array_map(trim(...), $zeilen),
        fn (string $pfad): bool => preg_match('~^public(/[A-Za-z0-9._-]+)+$~D', $pfad) && !str_contains($pfad, '..') && !preg_match('~^public/design(/|$)~i', $pfad)
    ));
}

/** Alle Dateien unter den Pfaden, relativ zu $wurzel. */
function kern_dateien(string $wurzel, array $pfade): array
{
    $dateien = [];
    foreach ($pfade as $pfad) {
        if (is_file("$wurzel/$pfad")) {
            $dateien[] = $pfad;
        } elseif (is_dir("$wurzel/$pfad")) {
            $inhalt = array_map(fn (string $name): string => "$pfad/$name", array_diff(scandir("$wurzel/$pfad") ?: [], ['.', '..']));
            array_push($dateien, ...kern_dateien($wurzel, $inhalt));
        }
    }
    return $dateien;
}

/** Erst vollständig schreiben, dann austauschen: So gibt es nie eine halbe Datei. */
function kern_datei_schreiben(string $ziel, string $inhalt): void
{
    if (!is_dir(dirname($ziel)) && !@mkdir(dirname($ziel), 0755, true) && !is_dir(dirname($ziel))) {
        throw new RuntimeException('Ein Ordner kann nicht angelegt werden: ' . basename(dirname($ziel)));
    }
    $neu = $ziel . '.neu';
    $fertig = @file_put_contents($neu, $inhalt) === strlen($inhalt);
    // Windows tauscht die gerade laufende Datei nicht aus, lässt sie aber überschreiben.
    $fertig = $fertig && (@rename($neu, $ziel) || @copy($neu, $ziel));
    if (is_file($neu)) {
        unlink($neu);
    }
    if (!$fertig) {
        throw new RuntimeException('Eine Datei kann nicht geschrieben werden: ' . basename($ziel));
    }
}

/** Macht den Kern auf dem Server gleich mit daten/kern/$stand (neu oder alt). Lässt sich beliebig oft wiederholen. */
function kern_einsetzen(string $stand): void
{
    $quelle = kern_ordner($stand === 'neu' ? 'neu' : 'alt');
    // Der öffentliche Ordner heißt auf dem Server anders, zum Beispiel public_html.
    $ort = fn (string $datei): string => dirname(__DIR__) . substr($datei, strlen('public'));
    $soll = kern_dateien($quelle, kern_pfade($quelle));
    if (!in_array('public/app/bootstrap.php', $soll, true)) {
        throw new RuntimeException('Der Kern in daten/kern ist unvollständig.');
    }
    foreach ($soll as $datei) {
        $inhalt = (string) file_get_contents("$quelle/$datei");
        if (!is_file($ort($datei)) || file_get_contents($ort($datei)) !== $inhalt) {
            kern_datei_schreiben($ort($datei), $inhalt);
        }
    }
    // Was nur im anderen Stand vorkommt, gibt es nicht mehr.
    $anderer = kern_ordner($stand === 'neu' ? 'alt' : 'neu');
    foreach (array_diff(kern_dateien($anderer, kern_pfade($anderer)), $soll) as $datei) {
        if (is_file($ort($datei))) {
            unlink($ort($datei));
        }
        @rmdir(dirname($ort($datei)));
    }
    clearstatcache();
    if (function_exists('opcache_invalidate')) {
        foreach ($soll as $datei) {
            if (str_ends_with($datei, '.php')) {
                @opcache_invalidate($ort($datei), true);
            }
        }
    }
}
