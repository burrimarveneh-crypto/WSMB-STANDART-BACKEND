<?php
declare(strict_types=1);

/*
 * Datenbank der Buchhaltung. Sie liegt getrennt von der Website in daten/buchhaltung.sqlite, damit eine zurückgespielte Sicherung
 * oder ein zurückgenommenes Update keine Buchung ändert. Sie entsteht erst, wenn jemand den Bereich öffnet.
 * Migrationen liegen in buchhaltung/ und dürfen nur ergänzen: Nach einem zurückgenommenen Update arbeitet die alte Version damit weiter.
 */

const BUCHSICHERUNG_TAGE = 30;
const BUCHSICHERUNG_ARTEN = ['taeglich' => 'täglich', 'update' => 'vor einem Update', 'zurueck' => 'vor dem Zurückspielen'];

function buchhaltung_da(): bool
{
    return is_file(daten_pfad('buchhaltung.sqlite'));
}

function buch_db(): PDO
{
    static $db = null;
    if ($db === null) {
        $db = new PDO('sqlite:' . daten_pfad('buchhaltung.sqlite'), null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA busy_timeout = 5000');
        $db->exec('PRAGMA foreign_keys = ON');
        buch_migrieren($db);
    }
    return $db;
}

function buch_abfrage(string $sql, array $werte = []): PDOStatement
{
    $anweisung = buch_db()->prepare($sql);
    $anweisung->execute($werte);
    return $anweisung;
}

function buch_migrieren(PDO $db): void
{
    $dateien = glob(__DIR__ . '/buchhaltung/*.sql') ?: [];
    sort($dateien);
    $version = fn (): int => (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($version() >= (int) basename((string) end($dateien))) {
        return;
    }
    $sperre = fopen(daten_pfad('buchhaltung.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX)) {
        throw new RuntimeException('Die Buchhaltung kann nicht aktualisiert werden.');
    }
    if ($version() > 0 && $version() < (int) basename((string) end($dateien))) {
        buchsicherung_anlegen($db, 'update');
    }
    transaktion($db, function () use ($db, $dateien, $version): void {
        $stand = $version();
        foreach ($dateien as $datei) {
            if ((int) basename($datei) > $stand) {
                $db->exec((string) file_get_contents($datei));
                $db->exec('PRAGMA user_version = ' . (int) basename($datei));
            }
        }
    });
    fclose($sperre);
}

/* ---------- Sicherungen ---------- */

function buchsicherungen_ordner(): string
{
    $ordner = daten_pfad('sicherungen-buchhaltung');
    if (!is_dir($ordner) && !mkdir($ordner, 0700) && !is_dir($ordner)) {
        throw new RuntimeException('Ordner für Sicherungen der Buchhaltung kann nicht angelegt werden.');
    }
    return $ordner;
}

/** Gibt den Dateinamen zurück. */
function buchsicherung_anlegen(PDO $db, string $art): string
{
    return datenbank_sichern($db, buchsicherungen_ordner(), $art);
}

/** Alle Sicherungen, die neueste zuerst: [Dateiname => ['zeit' => …, 'art' => …]]. */
function buchsicherungen(): array
{
    return sicherungen_in(buchsicherungen_ordner(), BUCHSICHERUNG_ARTEN);
}

/** Tägliche Aufgabe: sichern und alte Sicherungen löschen. Die erste jedes Monats bleibt ein Jahr, die vor dem Zurückspielen für immer. */
function buchhaltung_sichern(): void
{
    if (!buchhaltung_da()) {
        return;
    }
    buchsicherung_anlegen(buch_db(), 'taeglich');
    $monate = [];
    foreach (array_reverse(buchsicherungen(), true) as $name => $sicherung) {
        $monat = date('Y-m', $sicherung['zeit']);
        $grenze = isset($monate[$monat]) ? BUCHSICHERUNG_TAGE : 366;
        $monate[$monat] = true;
        if ($sicherung['art'] !== 'zurueck' && $sicherung['zeit'] < time() - $grenze * 86400) {
            unlink(buchsicherungen_ordner() . '/' . $name);
        }
    }
}

/** Ersetzt die ganze Buchhaltung durch eine Sicherung. Der Stand davor bleibt für immer als Sicherung liegen, und jede Firma bekommt einen Eintrag im Verlauf. */
function buchsicherung_zurueckspielen(string $name, string $wer): void
{
    if (!isset(buchsicherungen()[$name])) {
        throw new InvalidArgumentException('Diese Sicherung gibt es nicht.');
    }
    $db = buch_db();
    $fest = fn (): array => buch_abfrage("SELECT firma, COUNT(*) FROM buchungen WHERE status = 'fest' GROUP BY firma")->fetchAll(PDO::FETCH_KEY_PAIR);
    $vorher = $fest();
    $abzug = buchsicherung_anlegen($db, 'zurueck');
    datenbank_ersetzen($db, buchsicherungen_ordner() . '/' . $name);
    buch_migrieren($db);
    belege_zurueckholen();
    $jetzt = $fest();
    transaktion($db, function () use ($vorher, $jetzt, $abzug, $name, $wer): void {
        foreach (buch_abfrage('SELECT id FROM firmen')->fetchAll(PDO::FETCH_COLUMN) as $firma) {
            verlauf_schreiben($firma, 'Sicherung zurückgespielt', 'Buchhaltung', ['feste Buchungen' => $vorher[$firma] ?? 0, 'abgelegt als' => $abzug],
                ['feste Buchungen' => $jetzt[$firma] ?? 0, 'aus' => $name], $wer);
        }
    });
}
