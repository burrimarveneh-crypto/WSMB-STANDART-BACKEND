<?php
declare(strict_types=1);

/*
 * Fehler landen wie üblich im Protokoll des Servers. Zusätzlich stehen die letzten in daten/fehler.log, damit man sie
 * im Backend unter „System“ sieht. Dort nur Meldung, Stelle im Code und Seite, nie Eingaben oder Parameter der Adresse.
 */
const FEHLER_TAGE = 30;
const FEHLER_MAX_BYTES = 200_000;
const FEHLER_PRO_AUFRUF = 20;

function fehler_vermerken(Throwable $fehler): void
{
    error_log((string) $fehler);
    fehler_schreiben($fehler->getMessage(), $fehler->getFile(), $fehler->getLine());
}

function fehler_schreiben(string $text, string $datei, int $zeile): void
{
    static $anzahl = 0;
    if (++$anzahl > FEHLER_PRO_AUFRUF) {
        return;
    }
    try {
        $wurzel = dirname(__DIR__, 2);
        $kurz = fn (string $wert): string => str_replace([$wurzel . DIRECTORY_SEPARATOR, $wurzel . '/', '\\'], ['', '', '/'], $wert);
        $seite = PHP_SAPI === 'cli' ? 'Kommandozeile' : (string) strtok($_SERVER['REQUEST_URI'] ?? '', '?');
        $eintrag = [
            'zeit' => time(),
            'text' => mb_strimwidth($kurz(mb_scrub(strtok($text, "\n") ?: 'Unbekannter Fehler')), 0, 300, '…'),
            'ort' => $kurz($datei) . ':' . $zeile,
            'seite' => mb_strimwidth(mb_scrub($seite), 0, 100, '…'),
        ];
        $ziel = daten_pfad('fehler.log');
        if (is_file($ziel) && filesize($ziel) > FEHLER_MAX_BYTES) {
            fehler_behalten(fn (array $alt, int $platz, int $gesamt): bool => $platz >= intdiv($gesamt, 2));
        }
        file_put_contents($ziel, json_encode($eintrag, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
    } catch (Throwable) {
        // Das Vermerken darf nie selbst einen Fehler auslösen.
    }
}

/** Alle gespeicherten Fehler, der älteste zuerst. */
function fehler_lesen(): array
{
    $datei = daten_pfad('fehler.log');
    $zeilen = is_file($datei) ? file($datei, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] : [];
    return array_values(array_filter(
        array_map(fn (string $zeile): mixed => json_decode($zeile, true), $zeilen),
        fn (mixed $eintrag): bool => is_array($eintrag) && isset($eintrag['zeit'], $eintrag['text'], $eintrag['ort'], $eintrag['seite'])
    ));
}

/** Gleiche Fehler zusammengefasst, der neueste zuerst. */
function letzte_fehler(int $hoechstens = 20): array
{
    $liste = [];
    foreach (array_reverse(fehler_lesen()) as $eintrag) {
        $schluessel = $eintrag['ort'] . '|' . $eintrag['text'];
        $liste[$schluessel] ??= $eintrag + ['anzahl' => 0];
        $liste[$schluessel]['anzahl']++;
    }
    return array_slice(array_values($liste), 0, $hoechstens);
}

/** Behält nur Einträge, für die $regel(Eintrag, Platz, Gesamtzahl) true ergibt. */
function fehler_behalten(callable $regel): void
{
    $alle = fehler_lesen();
    $rest = array_filter($alle, fn (array $eintrag, int $platz): bool => $regel($eintrag, $platz, count($alle)), ARRAY_FILTER_USE_BOTH);
    file_put_contents(
        daten_pfad('fehler.log'),
        implode('', array_map(fn (array $e): string => json_encode($e, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n", $rest)),
        LOCK_EX
    );
}

/** Tägliche Aufgabe. */
function alte_fehler_loeschen(): void
{
    if (is_file(daten_pfad('fehler.log'))) {
        fehler_behalten(fn (array $eintrag): bool => $eintrag['zeit'] >= time() - FEHLER_TAGE * 86400);
    }
}

function fehlerseite_zeigen(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $text = 'Die Seite kann gerade nicht angezeigt werden. Bitte in ein paar Minuten noch einmal versuchen.';
    if (headers_sent()) {
        echo '<p>' . $text . '</p>';
        return;
    }
    meldungsseite_kopf(500);
    $admin = str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/admin/');
    echo meldungsseite_html('Da ist etwas schiefgelaufen', $text, '<p><a href="' . ($admin ? '/admin/">Zur Übersicht' : '/">Zur Startseite') . '</a></p>');
}

set_exception_handler(function (Throwable $fehler): void {
    fehler_vermerken($fehler);
    fehlerseite_zeigen();
    exit(255);
});

// Warnungen und Hinweise behandelt PHP danach wie gewohnt. Mit @ unterdrückte bleiben außen vor.
set_error_handler(function (int $art, string $text, string $datei, int $zeile): bool {
    if (error_reporting() & $art) {
        fehler_schreiben($text, $datei, $zeile);
    }
    return false;
});

// Abbrüche, die keine Ausnahme auslösen, zum Beispiel zu wenig Arbeitsspeicher.
register_shutdown_function(function (): void {
    $fehler = error_get_last();
    if ($fehler && in_array($fehler['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
        fehler_schreiben($fehler['message'], $fehler['file'], $fehler['line']);
        fehlerseite_zeigen();
    }
});
