<?php
declare(strict_types=1);

/*
 * Prüft das Design in public/design/ gegen die Regeln aus DESIGN.md.
 * Aufruf im Projektordner: php werkzeuge/design-pruefen.php
 * Braucht die PHP-Erweiterungen pdo_sqlite, mbstring und dom. Benutzt eine leere Wegwerf-Datenbank, nie die echten Daten.
 * FEHLER müssen behoben werden (Rückgabewert 1), HINWEISE sind zu prüfen.
 */

$public = dirname(__DIR__) . '/public';
$design = $public . '/design';

// Unteraufruf: eine einzelne Seite ausgeben. So beeinflussen sich Seiten nicht gegenseitig.
if (($argv[1] ?? '') === '--seite') {
    [, , $schluessel, $ohne_bilder, $zugestimmt] = $argv;
    $_SERVER = ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'pruefung.example', 'REQUEST_URI' => '/'] + $_SERVER;
    require $public . '/app/bootstrap.php';
    require $public . '/app/frontend.php';
    set_exception_handler(function (Throwable $fehler): void {
        fwrite(STDERR, $fehler->getMessage() . ' (' . basename($fehler->getFile()) . ':' . $fehler->getLine() . ')');
        exit(1);
    });
    set_error_handler(function (int $art, string $text, string $datei, int $zeile): never {
        throw new ErrorException($text, 0, $art, $datei, $zeile);
    });
    if ($zugestimmt === '1') {
        $_COOKIE[COOKIE_WAHL] = implode('.', [cookie_fassung(), ...array_keys(dienste_mit_einwilligung())]);
    }
    if ($schluessel === '--liste') {
        $daten = ['seiten' => array_map(fn (array $s): array => $s + ['medien' => []], seiten()), 'formulare' => formulare(),
            'dienste' => array_map(fn (array $d): array => $d['hosts'], array_diff_key(dienste(), dienste_mit_einwilligung())),
            'einwilligung' => array_keys(dienste_mit_einwilligung()), 'funde' => dienste_pruefen()];
        echo json_encode($daten, JSON_THROW_ON_ERROR);
        exit;
    }
    if ($schluessel === '--404') {
        require $public . '/design/nicht-gefunden.php';
        exit;
    }
    $seite = seite_laden($schluessel);
    if ($ohne_bilder === '1') {
        foreach (array_keys($seite['medien']) as $platz) {
            seitenbild_setzen($schluessel, $platz, null);
        }
    }
    seite_ausgeben($seite);
    exit;
}

$fehlend = array_filter(['pdo_sqlite', 'mbstring', 'dom'], fn (string $name): bool => !extension_loaded($name));
if ($fehlend) {
    fwrite(STDERR, 'Es fehlen PHP-Erweiterungen: ' . implode(', ', $fehlend) . "\n");
    exit(2);
}

$fehler = $hinweise = [];
$daten = sys_get_temp_dir() . '/wsmb-pruefung-' . bin2hex(random_bytes(6));
mkdir($daten, 0700);
register_shutdown_function(function () use ($daten): void {
    array_map(unlink(...), glob($daten . '/*') ?: []);
    rmdir($daten);
});

/** Startet den Unteraufruf mit denselben Erweiterungen. Gibt [Ausgabe, Fehlertext oder null] zurück. */
$ausgeben = function (string $seite, bool $ohne_bilder = false, bool $zugestimmt = false) use ($daten): array {
    $befehl = [PHP_BINARY, '-d', 'extension_dir=' . ini_get('extension_dir')];
    foreach (['pdo_sqlite', 'mbstring'] as $name) {
        // Fest eingebaute Erweiterungen melden das doppelte Laden nur, deshalb sind Startmeldungen aus.
        array_push($befehl, '-d', 'extension=' . $name);
    }
    array_push($befehl, '-d', 'display_startup_errors=0', '-d', 'log_errors=0', __FILE__, '--seite', $seite, $ohne_bilder ? '1' : '0', $zugestimmt ? '1' : '0');
    // Dateien statt Leitungen: So kann eine lange Ausgabe nichts blockieren.
    [$aus, $err] = [$daten . '/aus.txt', $daten . '/err.txt'];
    $prozess = proc_open($befehl, [1 => ['file', $aus, 'w'], 2 => ['file', $err, 'w']], $leitungen, null, ['WSMB_DATEN' => $daten] + getenv());
    $status = proc_close($prozess);
    return [(string) file_get_contents($aus), $status === 0 ? null : (trim((string) file_get_contents($err)) ?: 'Unbekannter Fehler')];
};

[$liste, $problem] = $ausgeben('--liste');
if ($problem !== null) {
    echo "FEHLER   $problem\n";
    exit(1);
}
['seiten' => $seiten, 'formulare' => $formulare, 'dienste' => $notwendig, 'einwilligung' => $einwilligung, 'funde' => $funde] = json_decode($liste, true);
$adressen = array_map(fn (array $seite): string => '/' . $seite['adresse'], $seiten);
$benutzte_formulare = [];
$ohne_zustimmung = array_merge([], ...array_values($notwendig));
foreach ($funde as $text => $sicher) {
    if ($sicher) {
        $fehler[] = $text;
    } else {
        $hinweise[] = $text;
    }
}
$alles = '';

foreach ([...array_keys($seiten), '--404'] as $schluessel) {
    $name = $schluessel === '--404' ? 'nicht-gefunden.php' : 'seiten/' . $schluessel . '.php';
    $medien = $seiten[$schluessel]['medien'] ?? [];
    [$html, $problem] = $ausgeben((string) $schluessel);
    if ($problem === null && $medien) {
        [$ohne, $problem] = $ausgeben((string) $schluessel, true);
        if ($problem !== null) {
            $problem = 'Funktioniert nicht, wenn im Backend alle Bilder gelöscht sind: ' . $problem;
        } elseif (preg_match('~/design/bilder/(' . implode('|', array_map(fn (array $m): string => preg_quote($m['datei'], '~'), $medien)) . ')~', $ohne, $treffer)) {
            $fehler[] = "$name: Das Bild $treffer[1] bleibt nach dem Löschen im Backend stehen. Nur mit seitenbild() ausgeben.";
        }
    }
    if ($problem === null && $einwilligung) {
        [, $problem] = $ausgeben((string) $schluessel, zugestimmt: true);
        $problem = $problem === null ? null : 'Funktioniert nicht nach der Zustimmung zu allen Diensten: ' . $problem;
    }
    if ($problem !== null) {
        $fehler[] = "$name: $problem";
        continue;
    }
    $alles .= $html;
    if (!str_starts_with(strtolower(ltrim($html)), '<!doctype html>')) {
        $fehler[] = "$name: Am Anfang fehlt <!doctype html>.";
    }
    $dokument = new DOMDocument();
    @$dokument->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR);
    $suche = new DOMXPath($dokument);
    $finde = fn (string $pfad): array => iterator_to_array($suche->query($pfad), false);
    if (count($finde('//title')) !== 1 || !$finde('//link[@rel="stylesheet"][starts-with(@href, "/design/style.css?v=")]')) {
        $fehler[] = "$name: Im <head> muss genau einmal kopfdaten() stehen, ohne eigenen <title>.";
    }
    if (!$finde('/html[@lang]')) {
        $fehler[] = "$name: <html> braucht ein lang-Attribut.";
    }
    $anzahl = count($finde('//h1'));
    if ($anzahl !== 1) {
        $fehler[] = "$name: Es gibt $anzahl Überschriften <h1>, nötig ist genau eine.";
    }
    foreach ($medien as $platz => $medium) {
        if (!str_contains($html, '/design/bilder/' . $medium['datei'])) {
            $fehler[] = "$name: Das Bild „{$platz}“ aus seiten.php kommt nicht vor.";
        }
        if (($medium['alt'] ?? '') === '') {
            $hinweise[] = "$name: Das Bild „{$platz}“ hat keine Bildbeschreibung (alt). Das passt nur für reinen Schmuck.";
        }
    }
    foreach ($finde('//img') as $bild) {
        $quelle = $bild->getAttribute('src');
        if (!$bild->hasAttribute('alt')) {
            $fehler[] = "$name: Dem Bild $quelle fehlt das alt-Attribut.";
        }
        $datei = basename((string) strtok($quelle, '?'));
        if (str_starts_with($quelle, '/design/') && !in_array($datei, array_column($medien, 'datei'), true)) {
            $hinweise[] = "$name: $datei steht nicht in seiten.php und lässt sich im Backend nicht ändern.";
        }
    }
    foreach ($finde('//script[@src]/@src | //link[not(@rel="canonical")]/@href | //img/@src | //iframe/@src | //source/@src | //video/@src') as $quelle) {
        if (preg_match('~^(?:https?:)?//([^/:?#]+)~i', $quelle->value, $treffer)) {
            if (!array_filter($ohne_zustimmung, fn (string $h): bool => $h === $treffer[1] || ($h[0] === '*' && str_ends_with($treffer[1], substr($h, 1))))) {
                $fehler[] = "$name: Lädt ohne Zustimmung von einem fremden Server: {$quelle->value}. Siehe php werkzeuge/dienste.php";
            }
        } elseif (str_starts_with($quelle->value, '/design/') && !is_file($public . strtok($quelle->value, '?'))) {
            $fehler[] = "$name: Die Datei {$quelle->value} gibt es nicht.";
        }
    }
    foreach ($finde('//a/@href') as $ziel) {
        $pfad = preg_split('/[?#]/', $ziel->value)[0];
        if (str_starts_with($ziel->value, '/') && !in_array($pfad, $adressen, true) && !is_file($public . $pfad)) {
            $fehler[] = "$name: Der Link {$ziel->value} führt ins Leere.";
        } elseif ($ziel->value === '' || $ziel->value === '#') {
            $fehler[] = "$name: Es gibt einen Link ohne Ziel.";
        }
    }
    if ($einwilligung) {
        if (count($finde('//*[@id="cookie-banner"]')) !== 1) {
            $fehler[] = "$name: Der Cookie-Banner fehlt oder steht doppelt da. Genau einmal cookie_banner() ausgeben.";
        }
        if (!$finde('//a[contains(@href, "cookies=wahl")]')) {
            $fehler[] = "$name: Der Link „Cookie-Einstellungen“ fehlt. Dafür gibt es cookie_link().";
        }
    }
    foreach (['impressum', 'datenschutz', 'cookies'] as $art) {
        if (in_array('/' . $art, $adressen, true)) {
            if (!$finde('//a[@href="/' . $art . '"][not(ancestor::*[@id="cookie-banner"])]')) {
                $fehler[] = "$name: Der Link auf /$art fehlt. Er muss von jeder Seite aus erreichbar sein.";
            }
            if (($seiten[$schluessel]['adresse'] ?? '') === $art && !$finde('//*[@class="rechtstext"]')) {
                $hinweise[] = "$name: Der Text kommt nicht aus dem Backend. Dafür gibt es rechtstext('$art').";
            }
        }
    }
    foreach ($finde('//form') as $form) {
        if ($form->getAttribute('class') === 'cookie-wahl') {
            continue;
        }
        if ($form->getAttribute('class') !== 'formular') {
            $fehler[] = "$name: Eigenes <form> gefunden. Formulare nur mit formular() ausgeben.";
        } else {
            $benutzte_formulare[] = substr($form->getAttribute('id'), strlen('formular-'));
        }
    }
}

foreach (array_diff(array_keys($formulare), $benutzte_formulare) as $formular) {
    $fehler[] = "formulare.php: Das Formular „{$formular}“ steht auf keiner Seite.";
}
if (!$formulare) {
    $hinweise[] = 'Es gibt kein Kontaktformular.';
}
if ($einwilligung) {
    foreach (['impressum', 'datenschutz', 'cookies'] as $adresse) {
        if (!in_array('/' . $adresse, $adressen, true)) {
            $fehler[] = "seiten.php: Die Seite /$adresse fehlt. Der Cookie-Banner verweist darauf.";
        }
    }
}
foreach (['impressum' => 'Impressum', 'datenschutz' => 'Datenschutzerklärung'] as $adresse => $name) {
    if (!in_array('/' . $adresse, $adressen, true)) {
        $hinweise[] = "Es gibt keine Seite /$adresse ($name).";
    }
}
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($design, FilesystemIterator::SKIP_DOTS)) as $datei) {
    $kurz = str_replace('\\', '/', substr((string) $datei, strlen($design) + 1));
    $inhalt = in_array($datei->getExtension(), ['css', 'js', 'php'], true) ? (string) file_get_contents((string) $datei) : '';
    if ($datei->getExtension() === 'css' && preg_match('~(@import|url\()\s*["\']?((https?:)?//[^"\')\s]+)~i', $inhalt, $treffer)) {
        $fehler[] = "$kurz: Lädt von einem fremden Server: $treffer[2]";
    }
    if ($datei->getExtension() === 'php' && preg_match('/\$_(GET|POST|REQUEST|COOKIE|FILES)\b|\b(abfrage|db|transaktion)\s*\(/', $inhalt, $treffer)) {
        $fehler[] = "$kurz: $treffer[0] gehört nicht ins Design. Nur die Funktionen aus DESIGN.md verwenden.";
    }
    if (preg_match('~^seiten/([^/]+)\.php$~', $kurz, $treffer) && !isset($seiten[$treffer[1]])) {
        $fehler[] = "$kurz: Die Seite steht nicht in seiten.php.";
    }
}

foreach (array_unique($fehler) as $text) {
    echo "FEHLER   $text\n";
}
foreach (array_unique($hinweise) as $text) {
    echo "HINWEIS  $text\n";
}
echo $fehler ? "\n" . count(array_unique($fehler)) . " Fehler gefunden.\n" : "\nKeine Fehler, " . count($seiten) . " Seiten geprüft.\n";
exit($fehler ? 1 : 0);
