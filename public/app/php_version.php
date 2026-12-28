<?php
declare(strict_types=1);

/*
 * Wie lange die PHP-Version des Servers noch Sicherheitsupdates bekommt. Jedes Jahr im Herbst erscheint eine neue:
 * erst mit tests/alle.sh prüfen, dann hier eintragen. Quelle: php.net/supported-versions.php
 */
const PHP_UPDATES_BIS = ['8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31', '8.6' => '2030-12-31'];
/** So viele Tage vorher warnt das Backend. */
const PHP_VORWARNUNG = 180;
/** Ohne sie läuft die Website, aber nicht alles: Erweiterung => was dann fehlt. */
const PHP_ERWEITERUNGEN = [
    'gd' => 'Bilder hochladen', 'exif' => 'Handyfotos richtig herum drehen', 'zip' => 'Sicherung herunterladen',
    'openssl' => 'E-Mails verschicken', 'zlib' => 'Analyse als PDF',
];

/** ['gut' => bool, 'schild' => kurzer Text, 'text' => Erklärung] */
function php_zustand(string $version = PHP_VERSION, ?int $jetzt = null): array
{
    $zweig = implode('.', array_slice(explode('.', $version), 0, 2));
    $bis = PHP_UPDATES_BIS[$zweig] ?? null;
    if ($bis === null) {
        return ['gut' => false, 'schild' => 'Nicht getestet',
            'text' => 'Mit PHP ' . $zweig . ' wurde diese Version von ' . PRODUKT . ' nicht getestet. Empfohlen ist PHP ' . php_empfohlen() . '.'];
    }
    $datum = date('d.m.Y', strtotime($bis));
    $tage = (int) floor((strtotime($bis . ' 23:59:59') - ($jetzt ?? time())) / 86400);
    return match (true) {
        $tage < 0 => ['gut' => false, 'schild' => 'Veraltet',
            'text' => 'PHP ' . $zweig . ' bekommt seit dem ' . $datum . ' keine Sicherheitsupdates mehr. Stelle in der Verwaltung des Hostings eine neuere Version ein.'],
        $tage <= PHP_VORWARNUNG => ['gut' => false, 'schild' => 'Läuft bald aus',
            'text' => 'PHP ' . $zweig . ' bekommt nur noch bis zum ' . $datum . ' Sicherheitsupdates. Stelle vorher in der Verwaltung des Hostings eine neuere Version ein.'],
        default => ['gut' => true, 'schild' => 'Aktuell', 'text' => 'PHP ' . $zweig . ' bekommt bis zum ' . $datum . ' Sicherheitsupdates.'],
    };
}

/** Die getesteten Versionen, z. B. „8.3 bis 8.6“. */
function php_empfohlen(): string
{
    $zweige = array_map(strval(...), array_keys(PHP_UPDATES_BIS));
    return reset($zweige) . ' bis ' . end($zweige);
}

/** Was wegen fehlender Erweiterungen nicht geht: [Erweiterung => Funktion]. */
function php_erweiterungen_fehlen(): array
{
    return array_filter(PHP_ERWEITERUNGEN, fn (string $name): bool => !extension_loaded($name), ARRAY_FILTER_USE_KEY);
}
