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

// Unteraufruf: Seiten ausgeben. Er arbeitet die Liste ab, bis etwas schiefgeht. Danach macht ein frischer Prozess weiter,
// denn ein Fehler kann auch daher kommen, dass vorher schon eine andere Seite geladen war.
if (($argv[1] ?? '') === '--seiten') {
    $daten = $argv[2];
    $auftraege = unserialize((string) file_get_contents($daten . '/auftrag'), ['allowed_classes' => false]);
    $_SERVER = ['REQUEST_METHOD' => 'GET', 'HTTP_HOST' => 'pruefung.example', 'REQUEST_URI' => '/'] + $_SERVER;
    $nummer = 0;
    $fertig = function (string $html, ?string $problem) use (&$nummer, $daten): void {
        if ($problem === null || $nummer === 0) {
            file_put_contents($daten . '/ergebnis', base64_encode(serialize([$html, $problem])) . "\n", FILE_APPEND);
        }
        $nummer++;
    };
    require $public . '/app/bootstrap.php';
    require $public . '/app/frontend.php';
    $scheitern = function (Throwable $fehler) use (&$fertig): never {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $fertig('', $fehler->getMessage() . ' (' . basename($fehler->getFile()) . ':' . $fehler->getLine() . ')');
        $fertig = null;
        exit(1);
    };
    set_exception_handler($scheitern);
    set_error_handler(function (int $art, string $text, string $datei, int $zeile): never {
        throw new ErrorException($text, 0, $art, $datei, $zeile);
    });
    register_shutdown_function(function () use (&$fertig, &$nummer, $auftraege): void {
        if ($fertig === null || $nummer >= count($auftraege)) {
            return;
        }
        // Hier endete eine Seite mit exit oder mit einem Fehler, den PHP nicht als Ausnahme meldet.
        $fehler = error_get_last();
        $html = '';
        while (ob_get_level() > 0) {
            $html = ob_get_clean() . $html;
        }
        $fertig($html, $fehler ? $fehler['message'] . ' (' . basename($fehler['file']) . ':' . $fehler['line'] . ')' : null);
    });
    foreach ($auftraege as [$schluessel, $ohne_bilder, $zugestimmt, $texte]) {
        ob_start();
        seite_rendern($public, $schluessel, (bool) $ohne_bilder, (bool) $zugestimmt, $texte);
        $html = '';
        while (ob_get_level() > 0) {
            $html = ob_get_clean() . $html;
        }
        $fertig($html, null);
    }
    exit;
}

/** Eine Seite in einem bestimmten Zustand ausgeben. $texte: '' unverändert, 'leer' oder 'probe' (überall auffällige Werte). */
function seite_rendern(string $public, string $schluessel, bool $ohne_bilder, bool $zugestimmt, string $texte): void
{
    unset($_COOKIE[COOKIE_WAHL]);
    if ($zugestimmt) {
        $_COOKIE[COOKIE_WAHL] = implode('.', [cookie_fassung(), ...array_keys(dienste_mit_einwilligung())]);
    }
    if ($schluessel === '--liste') {
        $daten = ['seiten' => array_map(fn (array $s): array => $s + ['medien' => [], 'texte' => []], seiten()), 'formulare' => formulare(),
            'dienste' => array_map(fn (array $d): array => $d['hosts'], array_diff_key(dienste(), dienste_mit_einwilligung())),
            'einwilligung' => array_keys(dienste_mit_einwilligung()), 'funde' => dienste_pruefen()];
        echo json_encode($daten, JSON_THROW_ON_ERROR);
        return;
    }
    texte_setzen($texte);
    if ($schluessel === '--404') {
        require $public . '/design/nicht-gefunden.php';
        return;
    }
    $seite = seite_laden($schluessel);
    foreach (array_keys($seite['medien']) as $platz) {
        $ohne_bilder ? seitenbild_setzen($schluessel, $platz, null) : seitenbild_zuruecksetzen($schluessel, $platz);
    }
    seite_ausgeben($seite);
}

function texte_setzen(string $texte): void
{
    abfrage('DELETE FROM seitentexte');
    foreach ($texte === '' ? [] : seiten() as $seite => $angaben) {
        foreach ($angaben['texte'] ?? [] as $name => $feld) {
            $wert = fn (string $kennung, array $f): string => match (true) {
                $texte === 'leer' => '',
                in_array($f[1], ['text', 'mehrzeilig'], true) => 'Probe<wsmb ' . $kennung . '>',
                $f[1] === 'auswahl' => $f['optionen'][0],
                default => ['schalter' => '1', 'datum' => '2026-01-31', 'email' => 'probe@example.com', 'telefon' => '0123 456789', 'url' => 'https://example.com/'][$f[1]] ?? '',
            };
            $eintrag = ['id' => 'a'];
            foreach ($feld['felder'] ?? [] as $unter => $f) {
                $eintrag[$unter] = $wert("$seite.$name.$unter", $f);
            }
            seitentext_speichern((string) $seite, $name, $feld[1] !== 'liste' ? $wert("$seite.$name", $feld) : ($texte === 'leer' ? [] : [$eintrag]));
        }
    }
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

/** Auftrag: [Seite, ohne Bilder, zugestimmt, Texte], Ergebnis: [Ausgabe, Fehlertext oder null]. */
$ergebnisse = [];
$ausfuehren = function (array $auftraege) use ($daten, &$ergebnisse): void {
    $befehl = [PHP_BINARY, '-d', 'extension_dir=' . ini_get('extension_dir')];
    foreach (['pdo_sqlite', 'mbstring'] as $name) {
        // Fest eingebaute Erweiterungen melden das doppelte Laden nur, deshalb sind Startmeldungen aus.
        array_push($befehl, '-d', 'extension=' . $name);
    }
    array_push($befehl, '-d', 'display_startup_errors=0', '-d', 'log_errors=0', __FILE__, '--seiten', $daten);
    while ($auftraege) {
        file_put_contents($daten . '/auftrag', serialize($auftraege));
        file_put_contents($daten . '/ergebnis', '');
        // Dateien statt Leitungen: So kann eine lange Ausgabe nichts blockieren.
        $prozess = proc_open($befehl, [1 => ['file', $daten . '/aus', 'w'], 2 => ['file', $daten . '/err', 'w']], $leitungen, null, ['WSMB_DATEN' => $daten] + getenv());
        if (!$prozess) {
            fwrite(STDERR, "Die Prüfung ist abgebrochen: PHP lässt sich nicht noch einmal starten.\n");
            exit(2);
        }
        proc_close($prozess);
        $antworten = file($daten . '/ergebnis', FILE_IGNORE_NEW_LINES)
            ?: [base64_encode(serialize(['', trim((string) file_get_contents($daten . '/err')) ?: 'Unbekannter Fehler']))];
        foreach ($antworten as $antwort) {
            $ergebnisse[implode('|', array_shift($auftraege))] = unserialize(base64_decode($antwort), ['allowed_classes' => false]);
        }
    }
};
$ausgeben = function (string $seite, bool $ohne_bilder = false, bool $zugestimmt = false, string $texte = '') use (&$ergebnisse): array {
    return $ergebnisse[implode('|', [$seite, (int) $ohne_bilder, (int) $zugestimmt, $texte])];
};

$ausfuehren([['--liste', 0, 0, '']]);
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
$alles = $probe = '';
$pflegbar = (bool) array_filter(array_column($seiten, 'texte'));
$auftraege = [];
foreach ([...array_map(strval(...), array_keys($seiten)), '--404'] as $schluessel) {
    $auftraege[] = [$schluessel, 0, 0, ''];
    if ($seiten[$schluessel]['medien'] ?? []) {
        $auftraege[] = [$schluessel, 1, 0, ''];
    }
    if ($einwilligung) {
        $auftraege[] = [$schluessel, 0, 1, ''];
    }
}
foreach ($pflegbar ? ['leer', 'probe'] : [] as $texte) {
    foreach ([...array_map(strval(...), array_keys($seiten)), '--404'] as $schluessel) {
        $auftraege[] = [$schluessel, 0, 0, $texte];
    }
}
$ausfuehren($auftraege);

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
        $pflegbar = false;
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

foreach ($pflegbar ? [...array_keys($seiten), '--404'] : [] as $schluessel) {
    $name = $schluessel === '--404' ? 'nicht-gefunden.php' : 'seiten/' . $schluessel . '.php';
    foreach (['leer' => 'Funktioniert nicht, wenn im Backend alle Texte und Listen leer sind: ', 'probe' => 'Funktioniert nicht mit geänderten Texten: '] as $art => $vorsatz) {
        [$html, $problem] = $ausgeben((string) $schluessel, texte: $art);
        if ($problem !== null) {
            $fehler[] = "$name: $vorsatz$problem";
        } elseif ($art === 'probe') {
            $probe .= $html;
            if (preg_match('~<wsmb ([a-z0-9_.-]+)>~', $html, $treffer)) {
                $fehler[] = "$name: Der Text „{$treffer[1]}“ wird ohne e() ausgegeben.";
            }
        }
    }
}
foreach ($pflegbar ? $seiten : [] as $schluessel => $seite) {
    foreach ($seite['texte'] as $feld => $angaben) {
        $gesucht = $angaben[1] === 'liste'
            ? array_map(fn (string $unter): array => ["$feld.$unter", $angaben['felder'][$unter][1]], array_keys($angaben['felder'])) : [[$feld, $angaben[1]]];
        foreach ($gesucht as [$kennung, $typ]) {
            if (in_array($typ, ['text', 'mehrzeilig'], true) && !str_contains($probe, "wsmb $schluessel.$kennung")) {
                $fehler[] = "seiten.php: Der Text „{$kennung}“ der Seite „{$schluessel}“ kommt nirgends vor.";
            }
        }
    }
}
if (in_array(true, array_map(fn (string $datei): bool => !preg_match('~-(600|1200)\.webp$~', $datei) && (@getimagesize($datei)[0] ?? 0) > 1200
    && !is_file(preg_replace('~\.\w+$~', '-600.webp', $datei)), glob($design . '/bilder/*') ?: []), true)) {
    $hinweise[] = 'Für große Bilder fehlen kleinere Fassungen für Handys. Dafür gibt es php werkzeuge/bilder-verkleinern.php';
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
