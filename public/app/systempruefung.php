<?php
declare(strict_types=1);

const SPEICHER_KNAPP = 200 * 1024 * 1024;

/** Größenangabe aus der php.ini in Bytes, z. B. „128M“. -1 heißt unbegrenzt. */
function ini_bytes(string $name): int
{
    return (int) ini_parse_quantity((string) ini_get($name) ?: '0');
}

function groesse(float $bytes): string
{
    [$teiler, $einheit] = $bytes >= 1024 ** 3 ? [1024 ** 3, 'GB'] : [1024 ** 2, 'MB'];
    return number_format($bytes / $teiler, 1, ',', '.') . ' ' . $einheit;
}

/** Größe aller Dateien im Datenordner. */
function belegter_speicher(): int
{
    $bytes = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(daten_pfad(), FilesystemIterator::SKIP_DOTS)) as $datei) {
        $bytes += $datei->isFile() ? $datei->getSize() : 0;
    }
    return $bytes;
}

/** Alle Prüfungen: [in Ordnung, Name, Erklärung]. PHP-Version und Sicherungen haben auf der Seite eigene Karten. */
function system_pruefen(): array
{
    $punkte = [];
    foreach (PHP_ERWEITERUNGEN as $name => $wofuer) {
        $da = extension_loaded($name);
        $punkte[] = [$da, 'Erweiterung ' . $name, $da ? $wofuer : 'Fehlt. Ohne sie geht nicht: ' . $wofuer . '. Einschalten in der Verwaltung des Hostings.'];
    }
    $schreibbar = is_writable(daten_pfad());
    $punkte[] = [$schreibbar, 'Datenordner', $schreibbar ? 'Beschreibbar, belegt sind ' . groesse(belegter_speicher()) . '.' : 'Nicht beschreibbar. Neue Inhalte lassen sich nicht speichern.'];
    // Manche Anbieter sperren diese Abfrage. Der Wert gilt für den ganzen Server, nicht für den eigenen Tarif.
    $frei = function_exists('disk_free_space') ? @disk_free_space(daten_pfad()) : false;
    if ($frei !== false) {
        $punkte[] = [$frei >= SPEICHER_KNAPP, 'Freier Speicherplatz', groesse($frei) . ' auf dem Server. Wie viel dein Tarif erlaubt, steht im Hosting.'];
    }
    $antwort = abfrage('PRAGMA quick_check')->fetchColumn();
    $punkte[] = [$antwort === 'ok', 'Datenbank', $antwort === 'ok' ? 'Ohne Fehler.' : 'Beschädigt. Spiele am besten die letzte Sicherung zurück.'];
    $grenzen = array_filter([ini_bytes('upload_max_filesize'), ini_bytes('post_max_size')], fn (int $wert): bool => $wert > 0);
    $grenze = $grenzen ? min($grenzen) : BILD_MAX_BYTES;
    $punkte[] = [$grenze >= BILD_MAX_BYTES, 'Hochladen', $grenze >= BILD_MAX_BYTES ? 'Bilder bis 15 MB sind möglich.'
        : 'Der Server erlaubt nur ' . groesse($grenze) . '. Erhöhe upload_max_filesize und post_max_size im Hosting auf mindestens 16 MB.'];
    $mail = mail_einstellungen() !== null;
    $punkte[] = [$mail, 'E-Mail-Versand', $mail ? 'Eingerichtet.' : 'Nicht eingerichtet. Neue Anfragen werden nicht per E-Mail gemeldet.'];
    return $punkte;
}
