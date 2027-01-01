<?php
declare(strict_types=1);

/**
 * Bilder, Dateien und Belege, die laut Datenbank da sein müssten, aber im Speicher fehlen oder unvollständig sind.
 * Gibt Bezeichnungen zurück, die nur Administratoren sehen dürfen.
 */
function fehlende_dateien(): array
{
    $fehlt = [];
    foreach (abfrage('SELECT datei, name FROM medien ORDER BY id') as $bild) {
        if (!is_file(bild_pfad($bild['datei'], 'gross')) || !is_file(bild_pfad($bild['datei'], 'klein'))) {
            $fehlt[] = 'Bild „' . $bild['name'] . '“';
        }
    }
    $da = fn (string $pfad, int $groesse): bool => is_file($pfad) && filesize($pfad) === $groesse;
    foreach (abfrage('SELECT ablage, name, groesse FROM dateien ORDER BY erstellt_am, bezug') as $datei) {
        if (!$da(dateien_ordner() . '/' . $datei['ablage'], $datei['groesse'])) {
            $fehlt[] = 'Datei „' . $datei['name'] . '“';
        }
    }
    if (buchhaltung_da()) {
        foreach (buch_abfrage('SELECT id, ablage, name, groesse FROM belege ORDER BY id') as $beleg) {
            if (!$da(belege_ordner() . '/' . $beleg['ablage'], $beleg['groesse'])) {
                $fehlt[] = 'Beleg ' . $beleg['id'] . ' „' . $beleg['name'] . '“';
            }
        }
    }
    return $fehlt;
}

/** Packt Datenbank, Bilder und Dateien in eine ZIP-Datei im Datenordner und gibt den Pfad zurück. $fehlt: aus fehlende_dateien(), steht dann in der ZIP-Datei. */
function sicherung_erstellen(array $fehlt = []): string
{
    $basis = daten_pfad('sicherung-' . bin2hex(random_bytes(8)));
    $kopie = $basis . '.sqlite';
    $buch = $basis . '-buchhaltung.sqlite';
    $zip = $basis . '.zip';
    // Räumt auch auf, wenn der Download abbricht.
    register_shutdown_function(function () use ($kopie, $buch, $zip): void {
        foreach ([$kopie, $buch, $zip] as $datei) {
            if (is_file($datei)) {
                unlink($datei);
            }
        }
    });

    // VACUUM INTO liefert auch bei gleichzeitigen Änderungen einen sauberen Stand.
    abfrage('VACUUM INTO ?', [$kopie]);
    $archiv = new ZipArchive();
    if ($archiv->open($zip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException('Sicherung kann nicht angelegt werden.');
    }
    $archiv->addFile($kopie, 'website.sqlite');
    if (buchhaltung_da()) {
        buch_abfrage('VACUUM INTO ?', [$buch]);
        $archiv->addFile($buch, 'buchhaltung.sqlite');
        foreach (buch_abfrage('SELECT ablage FROM belege')->fetchAll(PDO::FETCH_COLUMN) as $ablage) {
            if (is_file(belege_ordner() . '/' . $ablage)) {
                $archiv->addFile(belege_ordner() . '/' . $ablage, 'belege/' . $ablage);
            }
        }
    }
    foreach (glob(daten_pfad('medien') . '/*.webp') ?: [] as $bild) {
        $archiv->addFile($bild, 'medien/' . basename($bild));
        $archiv->setCompressionName('medien/' . basename($bild), ZipArchive::CM_STORE);
    }
    foreach (abfrage('SELECT ablage FROM dateien')->fetchAll(PDO::FETCH_COLUMN) as $ablage) {
        if (is_file(dateien_ordner() . '/' . $ablage)) {
            $archiv->addFile(dateien_ordner() . '/' . $ablage, 'dateien/' . $ablage);
        }
    }
    if ($fehlt) {
        $archiv->addFromString('UNVOLLSTAENDIG.txt', "Diese Sicherung ist nicht vollständig. Auf dem Server fehlten oder waren beschädigt:\r\n\r\n- " . implode("\r\n- ", $fehlt) . "\r\n");
    }
    if (!$archiv->close()) {
        throw new RuntimeException('Sicherung kann nicht geschrieben werden.');
    }
    return $zip;
}

function sicherung_senden(string $zip): never
{
    // Die Sitzung freigeben, sonst blockiert ein langer Download den Adminbereich.
    session_write_close();
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $name = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($_SERVER['HTTP_HOST'] ?? '')), '-');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="sicherung-' . $name . '-' . date('Y-m-d-Hi') . '.zip"');
    header('Content-Length: ' . filesize($zip));
    readfile($zip);
    exit;
}

/** Merkt sich, wann zuletzt jemand eine Sicherung heruntergeladen hat. */
function sicherung_geladen_merken(): void
{
    abfrage(
        "INSERT INTO einstellungen (schluessel, wert) VALUES ('sicherung_geladen', ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert",
        [(string) time()]
    );
}

/** Hochgeladene Dateien stecken nur in der heruntergeladenen Sicherung. Deshalb einmal im Monat daran erinnern. */
function sicherung_erinnern(): bool
{
    // Belege gibt es ebenfalls nur dort.
    $belege = buchhaltung_da() ? (int) buch_abfrage('SELECT MIN(zeit) FROM belege')->fetchColumn() : 0;
    $dateien = (int) abfrage('SELECT MIN(erstellt_am) FROM dateien')->fetchColumn();
    $seit = max((int) abfrage("SELECT wert FROM einstellungen WHERE schluessel = 'sicherung_geladen'")->fetchColumn(),
        $dateien && $belege ? min($dateien, $belege) : $dateien + $belege);
    return $dateien + $belege > 0 && $seit < time() - SICHERUNG_ERINNERN_TAGE * 86400;
}

/* ---------- Automatische Sicherungen der Datenbank ---------- */

const SICHERUNG_ERINNERN_TAGE = 30;
const SICHERUNG_TAGE = 14;
const SICHERUNG_ARTEN = ['taeglich' => 'täglich', 'update' => 'vor einem Update', 'zurueck' => 'vor dem Zurückspielen'];

function sicherungen_ordner(): string
{
    $ordner = daten_pfad('sicherungen');
    if (!is_dir($ordner) && !mkdir($ordner, 0700) && !is_dir($ordner)) {
        throw new RuntimeException('Ordner für Sicherungen kann nicht angelegt werden.');
    }
    return $ordner;
}

/** Gibt den Dateinamen zurück. */
function sicherung_anlegen(PDO $db, string $art): string
{
    return datenbank_sichern($db, sicherungen_ordner(), $art);
}

/** Schreibt eine Kopie der Datenbank in den Ordner und gibt den Dateinamen zurück. */
function datenbank_sichern(PDO $db, string $ordner, string $art): string
{
    $ziel = $ordner . '/' . date('Y-m-d-His') . '-' . $art . '.sqlite';
    $neu = $ziel . '.' . bin2hex(random_bytes(4)) . '.neu';
    try {
        $db->prepare('VACUUM INTO ?')->execute([$neu]);
        chmod($neu, 0600);
        if (!rename($neu, $ziel)) {
            throw new RuntimeException('Sicherung kann nicht gespeichert werden.');
        }
        return basename($ziel);
    } finally {
        if (is_file($neu)) {
            unlink($neu);
        }
    }
}

/** Alle Sicherungen, die neueste zuerst: [Dateiname => ['zeit' => …, 'art' => …]]. */
function sicherungen(): array
{
    return sicherungen_in(sicherungen_ordner(), SICHERUNG_ARTEN);
}

function sicherungen_in(string $ordner, array $arten): array
{
    $liste = [];
    foreach (glob($ordner . '/*.sqlite') ?: [] as $pfad) {
        if (preg_match('/^(\d{4}-\d\d-\d\d-\d{6})-([a-z]+)\.sqlite$/D', basename($pfad), $teile) && isset($arten[$teile[2]])) {
            $liste[basename($pfad)] = [
                'zeit' => DateTimeImmutable::createFromFormat('Y-m-d-His', $teile[1])->getTimestamp(),
                'art' => $teile[2],
            ];
        }
    }
    krsort($liste);
    return $liste;
}

/** true, wenn die letzte Sicherung zu alt ist. Dann stimmt etwas nicht, zum Beispiel ist der Speicher voll. */
function sicherung_fehlt(): bool
{
    $neueste = current(sicherungen());
    return !$neueste || $neueste['zeit'] < time() - 2 * 86400;
}

/** Die neueste Sicherung bleibt immer erhalten, egal wie alt sie ist. */
function sicherungen_aufraeumen(): void
{
    foreach (array_slice(sicherungen(), 1, null, true) as $name => $sicherung) {
        if ($sicherung['zeit'] < time() - SICHERUNG_TAGE * 86400) {
            unlink(sicherungen_ordner() . '/' . $name);
        }
    }
    // Reste von abgebrochenen Läufen.
    foreach (glob(sicherungen_ordner() . '/*.neu') ?: [] as $rest) {
        if (filemtime($rest) < time() - 86400) {
            unlink($rest);
        }
    }
}

/**
 * Ersetzt alle Inhalte durch den Stand einer Sicherung, ganz oder gar nicht. Vorher wird der jetzige Stand gesichert.
 * Danach sind alle abgemeldet: Sonst könnten alte Sitzungen und Zugangslinks wieder gelten.
 * Ein abgebrochenes Update nimmt mit $nach_update nur seine eigenen Änderungen zurück. Dann bleibt man angemeldet, und die
 * Datenbank wird nicht wieder angepasst: In migrationen/ liegen zu dem Zeitpunkt noch die Dateien der neuen Version.
 */
function sicherung_zurueckspielen(string $name, bool $nach_update = false): void
{
    if (!isset(sicherungen()[$name])) {
        throw new InvalidArgumentException('Diese Sicherung gibt es nicht.');
    }
    $db = db();
    sicherung_anlegen($db, 'zurueck');
    datenbank_ersetzen($db, sicherungen_ordner() . '/' . $name, function () use ($nach_update): void {
        if (!$nach_update) {
            abfrage(
                'UPDATE benutzer SET sitzungsversion = ? + id, einladung_hash = NULL, einladung_bis = NULL',
                [random_int(1000000, 1000000000000)]
            );
        }
    });
    if (!$nach_update) {
        // Die Sicherung kann von einer älteren Version stammen.
        migrieren($db);
    }
    alle_einstellungen(true);
    bilder_zurueckholen();
    dateien_zurueckholen();
}

/** Ersetzt den ganzen Inhalt einer Datenbank durch den einer Sicherung, ganz oder gar nicht. $danach läuft noch in derselben Transaktion. */
function datenbank_ersetzen(PDO $db, string $sicherung, ?callable $danach = null): void
{
    $db->exec('PRAGMA foreign_keys = OFF');
    $db->prepare('ATTACH DATABASE ? AS sicherung')->execute([$sicherung]);
    try {
        if ($db->query('PRAGMA sicherung.integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException('Die Sicherung ist beschädigt.');
        }
        transaktion($db, function () use ($db, $danach): void {
            $tabellen = "type = 'table' AND name NOT LIKE 'sqlite_%'";
            foreach ($db->query("SELECT name FROM main.sqlite_master WHERE $tabellen")->fetchAll(PDO::FETCH_COLUMN) as $tabelle) {
                $db->exec('DROP TABLE main."' . $tabelle . '"');
            }
            foreach ($db->query("SELECT name, sql FROM sicherung.sqlite_master WHERE $tabellen")->fetchAll() as $tabelle) {
                $db->exec($tabelle['sql']);
                $db->exec('INSERT INTO main."' . $tabelle['name'] . '" SELECT * FROM sicherung."' . $tabelle['name'] . '"');
            }
            foreach ($db->query("SELECT sql FROM sicherung.sqlite_master WHERE type <> 'table' AND sql IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $sql) {
                $db->exec($sql);
            }
            $db->exec('PRAGMA main.user_version = ' . (int) $db->query('PRAGMA sicherung.user_version')->fetchColumn());
            if ($danach) {
                $danach();
            }
        });
    } finally {
        $db->exec('DETACH DATABASE sicherung');
        $db->exec('PRAGMA foreign_keys = ON');
    }
}
