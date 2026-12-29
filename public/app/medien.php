<?php
declare(strict_types=1);

const BILD_MAX_BYTES = 15 * 1024 * 1024;
const BILD_MAX_PUNKTE = 40_000_000;
const BILD_GROESSEN = ['gross' => 2000, 'mittel' => 1200, 'klein' => 600];
const SYMBOL_GROESSE = 192;

function bild_pfad(string $datei, string $groesse): string
{
    return daten_pfad('medien') . '/' . $datei . '-' . $groesse . '.webp';
}

function bild_adresse(array $bild, string $groesse = 'gross'): string
{
    return '/bild.php?d=' . $bild['datei'] . '&g=' . $groesse;
}

function bild_finden(int|string|null $id): ?array
{
    return abfrage('SELECT * FROM medien WHERE id = ?', [(int) $id])->fetch() ?: null;
}

function alle_bilder(): array
{
    return abfrage('SELECT * FROM medien ORDER BY id DESC')->fetchAll();
}

/** Bild für die Vorschau beim Teilen, als JPG, weil nicht alle Programme WebP zeigen. */
function teilen_ausgeben(string $pfad): void
{
    $bild = imagecreatefromwebp($pfad);
    [$breite, $hoehe] = [imagesx($bild), imagesy($bild)];
    // Größter mittiger Ausschnitt im Format 1200 × 630.
    $faktor = min($breite / 1200, $hoehe / 630);
    [$b, $h] = [max(1, (int) (1200 * $faktor)), max(1, (int) (630 * $faktor))];
    $ziel = imagecreatetruecolor(1200, 630);
    imagefill($ziel, 0, 0, imagecolorallocate($ziel, 255, 255, 255));
    imagecopyresampled($ziel, $bild, 0, 0, intdiv($breite - $b, 2), intdiv($hoehe - $h, 2), 1200, 630, $b, $h);
    imagejpeg($ziel, null, 85);
}

/** Quadratisches PNG für den Browser-Tab. Andere Formate bekommen einen durchsichtigen Rand. */
function symbol_ausgeben(string $pfad): void
{
    $bild = imagecreatefromwebp($pfad);
    $faktor = SYMBOL_GROESSE / max(imagesx($bild), imagesy($bild));
    $breite = max(1, (int) round(imagesx($bild) * $faktor));
    $hoehe = max(1, (int) round(imagesy($bild) * $faktor));
    $ziel = imagecreatetruecolor(SYMBOL_GROESSE, SYMBOL_GROESSE);
    imagealphablending($ziel, false);
    imagesavealpha($ziel, true);
    imagefill($ziel, 0, 0, imagecolorallocatealpha($ziel, 0, 0, 0, 127));
    imagecopyresampled(
        $ziel, $bild, intdiv(SYMBOL_GROESSE - $breite, 2), intdiv(SYMBOL_GROESSE - $hoehe, 2), 0, 0,
        $breite, $hoehe, imagesx($bild), imagesy($bild)
    );
    imagepng($ziel);
}

/** Attribute, mit denen der Browser selbst die passende Größe lädt. $fassungen: [Breite => Adresse], die größte zuletzt. */
function bild_fassungen(array $fassungen, string $sizes): string
{
    $breite = array_key_last($fassungen);
    $liste = array_map(fn (int $b, string $adresse): string => $adresse . ' ' . $b . 'w', array_keys($fassungen), $fassungen);
    return ' srcset="' . e(implode(', ', $liste)) . '" sizes="' . e($sizes ?: '(max-width: ' . $breite . 'px) 100vw, ' . $breite . 'px') . '"';
}

/** Fertiges img-Element. Ohne Bildbeschreibung gilt das Bild als Schmuck. Große Bilder gibt es zusätzlich kleiner für Handys. */
function bild_html(array $bild, string $groesse = 'gross', string $klasse = '', string $sizes = ''): string
{
    $breite = min($bild['breite'], BILD_GROESSEN[$groesse]);
    $fassungen = [];
    foreach ($groesse === 'klein' ? [] : ['klein', 'mittel', 'gross'] as $fassung) {
        if (BILD_GROESSEN[$fassung] < $breite && is_file(bild_pfad($bild['datei'], $fassung))) {
            $fassungen[BILD_GROESSEN[$fassung]] = bild_adresse($bild, $fassung);
        }
    }
    return '<img src="' . e(bild_adresse($bild, $groesse)) . '"' . ($fassungen ? bild_fassungen($fassungen + [$breite => bild_adresse($bild, $groesse)], $sizes) : '') . ' alt="' . e($bild['alt']) . '" width="' . $breite
        . '" height="' . max(1, (int) round($bild['hoehe'] * $breite / $bild['breite'])) . '" loading="lazy"'
        . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . '>';
}

/**
 * Nimmt ein hochgeladenes Bild an. Es wird immer neu gezeichnet: Versteckter Code
 * und Metadaten wie der Aufnahmeort bleiben dabei zurück.
 * Gibt einen Fehlertext oder null zurück.
 */
function bild_aufnehmen(string $quelle, string $name): ?string
{
    if (filesize($quelle) > BILD_MAX_BYTES) {
        return 'ist größer als 15 MB.';
    }
    $info = @getimagesize($quelle);
    $lesen = match ($info[2] ?? null) {
        IMAGETYPE_JPEG => imagecreatefromjpeg(...),
        IMAGETYPE_PNG => imagecreatefrompng(...),
        IMAGETYPE_WEBP => imagecreatefromwebp(...),
        default => null,
    };
    if ($lesen === null) {
        return 'ist kein JPG-, PNG- oder WebP-Bild.';
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > BILD_MAX_PUNKTE) {
        return 'hat zu viele Bildpunkte (höchstens 40 Megapixel).';
    }
    ini_set('memory_limit', '768M');
    $bild = @$lesen($quelle);
    if (!$bild) {
        return 'ist beschädigt oder wird nicht unterstützt.';
    }
    imagepalettetotruecolor($bild);
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $drehung = match ((int) ((@exif_read_data($quelle) ?: [])['Orientation'] ?? 1)) {
            3 => 180, 6 => 270, 8 => 90, default => 0,
        };
        $bild = $drehung ? imagerotate($bild, $drehung, 0) : $bild;
    }

    $ordner = daten_pfad('medien');
    if (!is_dir($ordner) && !mkdir($ordner, 0700) && !is_dir($ordner)) {
        throw new RuntimeException('Medienordner kann nicht angelegt werden.');
    }
    $datei = bin2hex(random_bytes(12));
    try {
        foreach (BILD_GROESSEN as $groesse => $max) {
            // Die mittlere Größe nur, wenn sie sich von der kleinen unterscheidet.
            if ($groesse !== 'mittel' || imagesx($bild) > BILD_GROESSEN['klein']) {
                bild_schreiben($bild, bild_pfad($datei, $groesse), $max);
            }
        }
        $name = mb_substr(mb_scrub(pathinfo($name, PATHINFO_FILENAME)), 0, 100) ?: 'Bild';
        abfrage(
            'INSERT INTO medien (datei, name, breite, hoehe, erstellt_am) VALUES (?, ?, ?, ?, ?)',
            [$datei, $name, imagesx($bild), imagesy($bild), time()]
        );
    } catch (Throwable $fehler) {
        bilddateien_loeschen($datei);
        throw $fehler;
    }
    return null;
}

/** Speichert ein Bild als WebP, höchstens $max Pixel breit. */
function bild_schreiben(GdImage $bild, string $pfad, int $max): void
{
    $breite = min($max, imagesx($bild));
    $hoehe = max(1, (int) round(imagesy($bild) * $breite / imagesx($bild)));
    $ziel = imagecreatetruecolor($breite, $hoehe);
    imagealphablending($ziel, false);
    imagesavealpha($ziel, true);
    imagecopyresampled($ziel, $bild, 0, 0, 0, 0, $breite, $hoehe, imagesx($bild), imagesy($bild));
    if (!imagewebp($ziel, $pfad, 85)) {
        throw new RuntimeException('Bild kann nicht gespeichert werden.');
    }
}

/** Tägliche Aufgabe: Bilder aus früheren Versionen bekommen die mittlere Größe, pro Lauf höchstens 20 Sekunden lang. */
function bilder_ergaenzen(): void
{
    $ende = time() + 20;
    foreach (abfrage('SELECT datei FROM medien WHERE breite > ?', [BILD_GROESSEN['klein']])->fetchAll(PDO::FETCH_COLUMN) as $datei) {
        [$quelle, $ziel] = [bild_pfad($datei, 'gross'), bild_pfad($datei, 'mittel')];
        if (is_file($ziel) || !is_file($quelle)) {
            continue;
        }
        if (time() >= $ende) {
            return;
        }
        ini_set('memory_limit', '768M');
        // Erst fertig schreiben, dann umbenennen, damit niemand eine halbe Datei bekommt.
        $bild = @imagecreatefromwebp($quelle);
        if ($bild) {
            bild_schreiben($bild, $ziel . '.neu', BILD_GROESSEN['mittel']);
            rename($ziel . '.neu', $ziel);
        }
    }
}

function bilddateien_loeschen(string $datei): void
{
    foreach (array_keys(BILD_GROESSEN) as $groesse) {
        if (is_file(bild_pfad($datei, $groesse))) {
            unlink(bild_pfad($datei, $groesse));
        }
    }
}

/**
 * Gelöschte Bilder sind sofort nicht mehr abrufbar. Die Dateien bleiben so lange liegen, wie es Sicherungen gibt,
 * in denen sie noch vorkommen.
 */
function bilddateien_weglegen(string $datei): void
{
    $ordner = daten_pfad('medien/geloescht');
    if (!is_dir($ordner) && !mkdir($ordner, 0700, true) && !is_dir($ordner)) {
        throw new RuntimeException('Ordner für gelöschte Bilder kann nicht angelegt werden.');
    }
    foreach (array_keys(BILD_GROESSEN) as $groesse) {
        $pfad = bild_pfad($datei, $groesse);
        if (is_file($pfad)) {
            touch($pfad);
            rename($pfad, $ordner . '/' . basename($pfad));
        }
    }
}

/** Nach dem Zurückspielen einer Sicherung: Dateien, die wieder gebraucht werden. */
function bilder_zurueckholen(): void
{
    foreach (abfrage('SELECT datei FROM medien')->fetchAll(PDO::FETCH_COLUMN) as $datei) {
        foreach (array_keys(BILD_GROESSEN) as $groesse) {
            $ziel = bild_pfad($datei, $groesse);
            $quelle = daten_pfad('medien/geloescht') . '/' . basename($ziel);
            if (!is_file($ziel) && is_file($quelle)) {
                rename($quelle, $ziel);
            }
        }
    }
}

/** Räumt Dateien weg, zu denen es kein Bild mehr gibt, und löscht, was in keiner Sicherung mehr vorkommt. */
function bilder_aufraeumen(): void
{
    $bekannt = array_flip(abfrage('SELECT datei FROM medien')->fetchAll(PDO::FETCH_COLUMN));
    foreach (glob(daten_pfad('medien') . '/*-klein.webp') ?: [] as $pfad) {
        $datei = basename($pfad, '-klein.webp');
        // Ganz neue Dateien gehören vielleicht zu einem Bild, das gerade hochgeladen wird.
        if (!isset($bekannt[$datei]) && filemtime($pfad) < time() - 86400) {
            bilddateien_weglegen($datei);
        }
    }
    foreach (glob(daten_pfad('medien/geloescht') . '/*.webp') ?: [] as $pfad) {
        if (filemtime($pfad) < time() - (SICHERUNG_TAGE + 1) * 86400) {
            unlink($pfad);
        }
    }
}

/** Wo ein Bild benutzt wird. Benutzte Bilder lassen sich nicht löschen. */
function bild_verwendung(int $id): array
{
    $orte = [];
    foreach (abfrage('SELECT seite, platz FROM seitenmedien WHERE medium = ?', [$id]) as $ort) {
        $seite = seiten()[$ort['seite']] ?? null;
        if (isset($seite['medien'][$ort['platz']])) {
            $orte[] = 'Seite „' . $seite['name'] . '“: ' . $seite['medien'][$ort['platz']]['name'];
        }
    }
    // Alle Einstellungen vom Typ „bild“, damit keine vergessen wird.
    $werte = alle_einstellungen(true);
    foreach (einstellungs_felder() as $schluessel => $feld) {
        if ($feld[1] === 'bild' && $werte[$schluessel] === (string) $id) {
            $orte[] = $feld[0];
        }
    }
    return [...$orte, ...bild_in_listen($id), ...bild_in_eintraegen($id)];
}

/** Nimmt alle Dateien aus dem Formularfeld bilder[] an. Gibt [Anzahl, Fehlertexte] zurück. */
function bilder_hochladen(): array
{
    $fehler = [];
    $dateien = $_FILES['bilder'] ?? null;
    $anzahl = 0;
    if (!is_array($dateien['name'] ?? null)) {
        $dateien = ['name' => []];
    }
    foreach ($dateien['name'] as $i => $name) {
        $status = $dateien['error'][$i];
        if ($status === UPLOAD_ERR_NO_FILE || !is_string($name)) {
            continue;
        }
        $problem = match (true) {
            $status === UPLOAD_ERR_INI_SIZE, $status === UPLOAD_ERR_FORM_SIZE => 'ist größer als erlaubt.',
            $status !== UPLOAD_ERR_OK, !is_uploaded_file($dateien['tmp_name'][$i]) => 'wurde nicht vollständig übertragen.',
            default => bild_aufnehmen($dateien['tmp_name'][$i], $name),
        };
        if ($problem === null) {
            $anzahl++;
        } else {
            $fehler[] = mb_scrub($name) . ' ' . $problem;
        }
    }
    if ($anzahl > 0) {
        protokollieren('Bilder hochgeladen', 'Anzahl: ' . $anzahl);
    } elseif (!$fehler) {
        $fehler[] = 'Bitte wähle mindestens ein Bild aus.';
    }
    return [$anzahl, $fehler];
}
