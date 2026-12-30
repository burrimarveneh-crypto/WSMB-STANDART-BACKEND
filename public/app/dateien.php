<?php
declare(strict_types=1);

/*
 * Geschützte Dateiablage in daten/dateien, außerhalb des öffentlichen Ordners. Auf dem Server heißt jede Datei nur nach
 * einer Zufallszahl. Wer sie bekommt, entscheidet immer der Code, der datei_senden() aufruft.
 */
const DATEI_MAX_BYTES = 50 * 1024 * 1024;
/** Endung => [Art für datei_inhalt_passt(), Typ für den Browser]. */
const DATEI_TYPEN = [
    'pdf' => ['pdf', 'application/pdf'],
    'docx' => ['zip', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    'xlsx' => ['zip', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
    'pptx' => ['zip', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
    'odt' => ['zip', 'application/vnd.oasis.opendocument.text'],
    'ods' => ['zip', 'application/vnd.oasis.opendocument.spreadsheet'],
    'odp' => ['zip', 'application/vnd.oasis.opendocument.presentation'],
    'doc' => ['office', 'application/msword'],
    'xls' => ['office', 'application/vnd.ms-excel'],
    'ppt' => ['office', 'application/vnd.ms-powerpoint'],
    'zip' => ['zip', 'application/zip'],
    'jpg' => ['jpg', 'image/jpeg'],
    'jpeg' => ['jpg', 'image/jpeg'],
    'png' => ['png', 'image/png'],
    'webp' => ['webp', 'image/webp'],
    'txt' => ['text', 'text/plain; charset=utf-8'],
    'csv' => ['text', 'text/csv; charset=utf-8'],
];
/** Diese Dateien zeigt der Browser direkt an, alle anderen lädt er herunter. */
const DATEI_ANZEIGEN = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

function dateien_ordner(string $unter = ''): string
{
    $ordner = daten_pfad('dateien') . ($unter === '' ? '' : '/' . $unter);
    if (!is_dir($ordner) && !mkdir($ordner, 0700, true) && !is_dir($ordner)) {
        throw new RuntimeException('Der Ordner für Dateien kann nicht angelegt werden.');
    }
    return $ordner;
}

function dateiendung(string $name): string
{
    return strtolower(pathinfo($name, PATHINFO_EXTENSION));
}

function datei_finden(string $bezug): ?array
{
    return abfrage('SELECT * FROM dateien WHERE bezug = ?', [$bezug])->fetch() ?: null;
}

/** Passt der Anfang der Datei zu ihrer Endung? So lässt sich kein Programm als PDF ausgeben. */
function datei_inhalt_passt(string $pfad, string $art): bool
{
    $anfang = (string) file_get_contents($pfad, length: 1024);
    return match ($art) {
        'pdf' => str_contains($anfang, '%PDF-'),
        'zip' => str_starts_with($anfang, "PK\x03\x04"),
        'office' => str_starts_with($anfang, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
        'jpg' => str_starts_with($anfang, "\xFF\xD8\xFF"),
        'png' => str_starts_with($anfang, "\x89PNG\r\n\x1A\n"),
        'webp' => str_starts_with($anfang, 'RIFF') && substr($anfang, 8, 4) === 'WEBP',
        'text' => !str_contains($anfang, "\0"),
        'xml' => !str_contains($anfang, "\0") && preg_match('/^(\xEF\xBB\xBF)?\s*</', $anfang) === 1,
        default => false,
    };
}

/** Größte erlaubte Datei. Oft lässt der Server weniger zu als wir. */
function datei_hoechstgroesse(): int
{
    $grenzen = array_map(fn (string $name): int => (int) ini_parse_quantity((string) ini_get($name) ?: '0'), ['upload_max_filesize', 'post_max_size']);
    return min(DATEI_MAX_BYTES, ...array_filter($grenzen, fn (int $wert): bool => $wert > 0));
}

/**
 * Prüft eine Datei aus einem Formularfeld. Gibt [Angaben oder null, Fehlertext oder null] zurück.
 * Beides null heißt: Es wurde keine Datei ausgewählt.
 */
function datei_aus_formular(string $feld): array
{
    $datei = $_FILES[$feld] ?? null;
    if (!is_array($datei) || !is_string($datei['name'] ?? null) || $datei['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    $problem = datei_problem($datei, DATEI_TYPEN);
    return $problem === null ? [$datei, null] : [null, $problem];
}

/** Warum eine hochgeladene Datei nicht angenommen wird, oder null. $typen: erlaubte Endungen wie in DATEI_TYPEN. */
function datei_problem(array $datei, array $typen): ?string
{
    return match (true) {
        in_array($datei['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), $datei['size'] > DATEI_MAX_BYTES
            => 'Die Datei ist zu groß. Erlaubt sind höchstens ' . datei_groesse(datei_hoechstgroesse()) . '.',
        $datei['error'] !== UPLOAD_ERR_OK, !is_uploaded_file($datei['tmp_name']) => 'Die Datei wurde nicht vollständig übertragen.',
        !isset($typen[dateiendung($datei['name'])]) => 'Diese Art von Datei ist nicht erlaubt.',
        $datei['size'] === 0 => 'Die Datei ist leer.',
        !datei_inhalt_passt($datei['tmp_name'], $typen[dateiendung($datei['name'])][0]) => 'Der Inhalt der Datei passt nicht zu ihrer Endung.',
        default => null,
    };
}

/** Name ohne Zeichen, die in Dateinamen stören. */
function dateiname_saeubern(string $name): string
{
    $rein = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/', ' ', mb_scrub(pathinfo($name, PATHINFO_FILENAME))));
    return (mb_substr($rein, 0, 100) ?: 'Datei') . '.' . dateiendung($name);
}

/** Legt eine geprüfte Datei ab. Eine frühere Datei zum selben Bezug wird ersetzt, eine Freigabe für den Kundenbereich gilt dann nicht mehr. */
function datei_ablegen(string $bezug, array $datei): void
{
    $ablage = bin2hex(random_bytes(16));
    if (!move_uploaded_file($datei['tmp_name'], dateien_ordner() . '/' . $ablage)) {
        throw new RuntimeException('Die Datei kann nicht gespeichert werden.');
    }
    chmod(dateien_ordner() . '/' . $ablage, 0600);
    $alt = datei_finden($bezug);
    abfrage(
        'INSERT INTO dateien (bezug, ablage, name, groesse, erstellt_am) VALUES (?, ?, ?, ?, ?) ON CONFLICT (bezug)
         DO UPDATE SET ablage = excluded.ablage, name = excluded.name, groesse = excluded.groesse, erstellt_am = excluded.erstellt_am, freigegeben = 0',
        [$bezug, $ablage, dateiname_saeubern($datei['name']), $datei['size'], time()]
    );
    if ($alt) {
        datei_weglegen($alt['ablage']);
    }
}

/** Zeigt eine Datei aus einer Akte oder das Dokument eines Vertrags im Kundenbereich oder nimmt sie dort weg. */
function datei_freigeben(string $bezug, bool $an): void
{
    abfrage('UPDATE dateien SET freigegeben = ? WHERE bezug = ?', [(int) $an, $bezug]);
}

function datei_loeschen(string $bezug): void
{
    $datei = datei_finden($bezug);
    if ($datei) {
        abfrage('DELETE FROM dateien WHERE bezug = ?', [$bezug]);
        datei_weglegen($datei['ablage']);
    }
}

/** Wie bei Bildern: Gelöschte Dateien bleiben liegen, solange es Sicherungen gibt, in denen sie vorkommen. */
function datei_weglegen(string $ablage): void
{
    $pfad = dateien_ordner() . '/' . $ablage;
    if (is_file($pfad)) {
        touch($pfad);
        rename($pfad, dateien_ordner('geloescht') . '/' . $ablage);
    }
}

/** Nach dem Zurückspielen einer Sicherung: Dateien, die wieder gebraucht werden. */
function dateien_zurueckholen(): void
{
    foreach (abfrage('SELECT ablage FROM dateien')->fetchAll(PDO::FETCH_COLUMN) as $ablage) {
        $ziel = dateien_ordner() . '/' . $ablage;
        $quelle = dateien_ordner('geloescht') . '/' . $ablage;
        if (!is_file($ziel) && is_file($quelle)) {
            rename($quelle, $ziel);
        }
    }
}

/** Tägliche Aufgabe: Dateien ohne Eintrag weglegen und löschen, was in keiner Sicherung mehr vorkommt. */
function dateien_aufraeumen(): void
{
    $bekannt = array_flip(abfrage('SELECT ablage FROM dateien')->fetchAll(PDO::FETCH_COLUMN));
    foreach (array_filter(glob(dateien_ordner() . '/*') ?: [], is_file(...)) as $pfad) {
        if (!isset($bekannt[basename($pfad)]) && filemtime($pfad) < time() - 86400) {
            datei_weglegen(basename($pfad));
        }
    }
    foreach (glob(dateien_ordner('geloescht') . '/*') ?: [] as $pfad) {
        if (filemtime($pfad) < time() - (SICHERUNG_TAGE + 1) * 86400) {
            unlink($pfad);
        }
    }
}

/** Schickt eine Datei zum Browser. Ob das erlaubt ist, muss vorher geprüft sein. $ordner: die Ablage, wenn es nicht daten/dateien ist. */
function datei_senden(array $datei, bool $vertraulich = true, ?string $ordner = null): never
{
    $pfad = ($ordner ?? dateien_ordner()) . '/' . $datei['ablage'];
    if (!is_file($pfad)) {
        throw new RuntimeException('Eine Datei fehlt in der Ablage.');
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $endung = dateiendung($datei['name']);
    $kennung = '"' . $datei['ablage'] . '"';
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: ' . ($vertraulich ? 'private, no-store' : 'no-cache'));
    if (!$vertraulich) {
        header('ETag: ' . $kennung);
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $kennung) {
            http_response_code(304);
            exit;
        }
    }
    header('Content-Type: ' . (DATEI_TYPEN[$endung][1] ?? 'application/octet-stream'));
    header('Content-Disposition: ' . (in_array($endung, DATEI_ANZEIGEN, true) ? 'inline' : 'attachment')
        . '; filename="' . adresse_aus_text(pathinfo($datei['name'], PATHINFO_FILENAME)) . '.' . $endung . '"; filename*=UTF-8\'\'' . rawurlencode($datei['name']));
    header('Content-Length: ' . $datei['groesse']);
    readfile($pfad);
    exit;
}

function datei_groesse(int $bytes): string
{
    return $bytes < 1024 * 1024 ? max(1, (int) round($bytes / 1024)) . ' KB' : rtrim(rtrim(number_format($bytes / 1024 / 1024, 1, ',', '.'), '0'), ',') . ' MB';
}

/** Aus „Größe & Maß.pdf“ wird „groesse-mass-pdf“: für Adressen und Dateinamen. */
function adresse_aus_text(string $text): string
{
    $text = strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'á' => 'a', 'à' => 'a',
        'â' => 'a', 'å' => 'a', 'ç' => 'c', 'ñ' => 'n', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ø' => 'o', 'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'í' => 'i', 'ì' => 'i', 'î' => 'i']);
    return trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-'), 0, 60), '-') ?: 'eintrag';
}
