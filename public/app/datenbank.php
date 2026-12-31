<?php
declare(strict_types=1);

/**
 * Ordner für Datenbank, Sitzungen und Uploads. Er liegt neben dem öffentlichen
 * Ordner, weil Hostinger public_html bei jeder Veröffentlichung ersetzt.
 */
function daten_pfad(string $datei = ''): string
{
    static $ordner = null;
    if ($ordner === null) {
        $ordner = getenv('WSMB_DATEN') ?: dirname(__DIR__, 2) . '/daten';
        if (!is_dir($ordner) && !mkdir($ordner, 0700, true) && !is_dir($ordner)) {
            throw new RuntimeException('Datenordner kann nicht angelegt werden: ' . $ordner);
        }
    }
    return $datei === '' ? $ordner : $ordner . '/' . $datei;
}

function db(): PDO
{
    static $db = null;
    if ($db === null) {
        $db = new PDO('sqlite:' . daten_pfad('website.sqlite'), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('PRAGMA foreign_keys = ON');
        migrieren($db);
    }
    return $db;
}

/** Führt $arbeit exklusiv aus: ganz oder gar nicht. */
function transaktion(PDO $db, callable $arbeit): mixed
{
    // Läuft schon eine, gehört die Arbeit dazu. Geht etwas schief, macht die äußere alles rückgängig.
    // Selbst gemerkt, weil PDO vor PHP 8.4 eine mit exec() begonnene Transaktion nicht erkennt.
    static $laufend = new WeakMap();
    if (isset($laufend[$db])) {
        return $arbeit();
    }
    $db->exec('BEGIN IMMEDIATE');
    $laufend[$db] = true;
    try {
        $ergebnis = $arbeit();
        $db->exec('COMMIT');
        return $ergebnis;
    } catch (Throwable $fehler) {
        $db->exec('ROLLBACK');
        throw $fehler;
    } finally {
        unset($laufend[$db]);
    }
}

/** Spielt neue Dateien aus migrationen/ ein. Die Nummer im Dateinamen ist die Version. */
function migrieren(PDO $db): void
{
    $dateien = glob(__DIR__ . '/migrationen/*.sql') ?: [];
    sort($dateien);
    $neueste = (int) basename((string) end($dateien));
    $version = fn (): int => (int) $db->query('PRAGMA user_version')->fetchColumn();

    if ($version() >= $neueste) {
        return;
    }
    // Nur einer aktualisiert, alle anderen warten. Vorher wird der alte Stand gesichert.
    $sperre = fopen(daten_pfad('update.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX)) {
        throw new RuntimeException('Die Datenbank kann nicht aktualisiert werden.');
    }
    if ($version() > 0 && $version() < $neueste) {
        sicherung_anlegen($db, 'update');
    }
    transaktion($db, function () use ($db, $dateien, $version): void {
        $stand = $version();
        foreach ($dateien as $datei) {
            $nummer = (int) basename($datei);
            if ($nummer > $stand) {
                $db->exec((string) file_get_contents($datei));
                $db->exec('PRAGMA user_version = ' . $nummer);
            }
        }
    });
    fclose($sperre);
}

function abfrage(string $sql, array $werte = []): PDOStatement
{
    $anweisung = db()->prepare($sql);
    $anweisung->execute($werte);
    return $anweisung;
}
