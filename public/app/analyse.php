<?php
declare(strict_types=1);

/* Auswertung der ganzen Website. Die Adminseite und das PDF zeigen dieselben Daten. */
require_once __DIR__ . '/besuche.php';

const WOCHENTAGE = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
/** Unter so vielen Besuchern sagen Anteile und Vergleiche wenig aus. */
const ANALYSE_MINDESTENS = 30;

function analyse_daten(string $zeitraum): array
{
    [$von, $bis, $vorher_von, $vorher_bis] = zeitraum_grenzen($zeitraum);
    $aufrufe = fn (string $a, string $b): int => (int) abfrage('SELECT SUM(aufrufe) FROM besuche WHERE tag BETWEEN ? AND ?', [$a, $b])->fetchColumn();
    $name = fn (int|string $schluessel): string => seiten()[$schluessel]['name'] ?? eintragsname((string) $schluessel) ?? $schluessel . ' (gelöscht)';

    $seiten = [];
    foreach (abfrage('SELECT seite, SUM(aufrufe) FROM besuche WHERE tag BETWEEN ? AND ? GROUP BY seite ORDER BY 2 DESC, seite', [$von, $bis])->fetchAll(PDO::FETCH_KEY_PAIR) as $schluessel => $anzahl) {
        $seiten[$name($schluessel)] = $anzahl;
    }
    $einstieg = [];
    foreach (kennzahl_werte('einstieg', $von, $bis) as $schluessel => $anzahl) {
        $einstieg[$name($schluessel)] = $anzahl;
    }
    $wochentage = array_fill_keys([...array_slice(WOCHENTAGE, 1), WOCHENTAGE[0]], 0);
    foreach (abfrage("SELECT strftime('%w', tag), SUM(anzahl) FROM kennzahlen WHERE art = 'besucher' AND tag BETWEEN ? AND ? GROUP BY 1", [$von, $bis])->fetchAll(PDO::FETCH_KEY_PAIR) as $tag => $anzahl) {
        $wochentage[WOCHENTAGE[(int) $tag]] = $anzahl;
    }
    $punkte = seo_pruefen();
    // Verglichen wird nur mit einem Zeitraum, in dem von Anfang an gezählt wurde.
    $beginn = abfrage("SELECT MIN(tag) FROM kennzahlen WHERE art = 'besucher'")->fetchColumn();
    $vergleichbar = $beginn && $beginn <= $vorher_von;
    $daten = [
        'zeitraum' => $zeitraum,
        'von' => $von,
        'bis' => $bis,
        'verlauf' => besuche_auswerten(GANZE_WEBSITE, $zeitraum),
        'besucher' => kennzahl_summe('besucher', $von, $bis),
        'aufrufe' => $aufrufe($von, $bis),
        'anfragen' => kennzahl_summe('anfrage', $von, $bis),
        'vorher' => !$vergleichbar ? ['besucher' => 0, 'aufrufe' => 0, 'anfragen' => 0] : [
            'besucher' => kennzahl_summe('besucher', $vorher_von, $vorher_bis),
            'aufrufe' => $aufrufe($vorher_von, $vorher_bis),
            'anfragen' => kennzahl_summe('anfrage', $vorher_von, $vorher_bis),
        ],
        'seiten' => $seiten,
        'herkunft' => kennzahl_werte('herkunft', $von, $bis),
        'geraete' => kennzahl_werte('geraet', $von, $bis),
        'einstieg' => $einstieg,
        'wochentage' => array_sum($wochentage) ? $wochentage : [],
        'formulare' => kennzahl_werte('anfrage', $von, $bis),
        'fehlt' => fehlende_adressen(),
        'seo_gesamt' => count($punkte),
        'seo_offen' => array_values(array_filter($punkte, fn (array $punkt): bool => !$punkt[0])),
    ];
    return $daten + ['erkenntnisse' => analyse_erkenntnisse($daten)];
}

/** Die Kennzahlen für die Kästen oben: [Name, Wert, Veränderung oder leer]. */
function analyse_kennzahlen(array $d): array
{
    // Ohne gezählte Besucher im Zeitraum davor gibt es nichts zu vergleichen.
    $vergleich = fn (string $was): string => $d['vorher']['besucher'] === 0 ? '' : veraenderung($d[$was], $d['vorher'][$was]);
    return [
        ['Besucher', zahl($d['besucher']), $vergleich('besucher')],
        ['Seitenaufrufe', zahl($d['aufrufe']), $vergleich('aufrufe')],
        ['Seiten pro Besucher', $d['besucher'] ? number_format($d['aufrufe'] / $d['besucher'], 1, ',', '.') : '–', ''],
        ['Anfragen', zahl($d['anfragen']), $vergleich('anfragen')],
    ];
}

function veraenderung(int $jetzt, int $vorher): string
{
    if ($vorher === 0) {
        return $jetzt === 0 ? '' : 'vorher 0';
    }
    $prozent = (int) round(($jetzt - $vorher) / $vorher * 100);
    return $prozent === 0 ? 'wie vorher' : ($prozent > 0 ? '+' : '–') . zahl(abs($prozent)) . ' % zu vorher';
}

function anteil(int $teil, int $ganzes): int
{
    return $ganzes === 0 ? 0 : (int) round($teil / $ganzes * 100);
}

/** Das Wichtigste in ganzen Sätzen, nach festen Regeln aus den Zahlen abgeleitet. */
function analyse_erkenntnisse(array $d): array
{
    if ($d['besucher'] === 0) {
        return ['In diesem Zeitraum wurden noch keine Besucher gezählt.'];
    }
    $saetze = [];
    if ($d['besucher'] < ANALYSE_MINDESTENS) {
        $saetze[] = 'Bisher gibt es nur wenige Besucher. Anteile und Vergleiche können deshalb zufällig sein.';
    }
    if ($d['vorher']['besucher'] >= ANALYSE_MINDESTENS) {
        $prozent = (int) round(($d['besucher'] / $d['vorher']['besucher'] - 1) * 100);
        $saetze[] = match (true) {
            $prozent >= 10 => "Es kamen $prozent % mehr Besucher als im gleich langen Zeitraum davor.",
            $prozent <= -10 => 'Es kamen ' . abs($prozent) . ' % weniger Besucher als im gleich langen Zeitraum davor.',
            default => 'Die Zahl der Besucher ist etwa gleich geblieben.',
        };
    }
    if ($d['seiten']) {
        $saetze[] = 'Am häufigsten wird „' . array_key_first($d['seiten']) . '“ angesehen, mit ' . anteil(reset($d['seiten']), $d['aufrufe']) . ' % aller Aufrufe.';
    }
    $bekannt = array_diff_key($d['herkunft'], ['Direkt oder unbekannt' => 1, 'Andere' => 1]);
    if ($bekannt) {
        $saetze[] = 'Die wichtigste bekannte Quelle ist ' . array_key_first($bekannt) . ' mit ' . anteil(reset($bekannt), array_sum($d['herkunft'])) . ' % der Besucher.';
    }
    if ($d['geraete']) {
        $handy = anteil($d['geraete']['Handy'] ?? 0, array_sum($d['geraete']));
        $saetze[] = $handy >= 50 ? "$handy % der Besucher nutzen ein Handy. Die Darstellung dort ist also besonders wichtig." : "$handy % der Besucher nutzen ein Handy.";
    }
    $saetze[] = $d['anfragen'] === 0
        ? 'Über die Formulare kam keine Anfrage.'
        : 'Auf 100 Besucher kommen rechnerisch ' . number_format($d['anfragen'] / $d['besucher'] * 100, 1, ',', '.') . ' Anfragen.';
    if ($d['fehlt']) {
        $saetze[] = 'Besucher rufen Adressen auf, die es nicht gibt. Eine Weiterleitung unter SEO behebt das.';
    }
    return $saetze;
}

/** Listen für Seite und PDF: [Überschrift, Werte, Hinweis bei leerer Liste]. */
function analyse_listen(array $d): array
{
    return [
        ['Beliebteste Seiten', $d['seiten'], 'Noch keine Aufrufe.'],
        ['Woher die Besucher kommen', $d['herkunft'], 'Noch keine Angaben.'],
        ['Hier beginnen die Besuche', $d['einstieg'], 'Noch keine Angaben.'],
        ['Geräte', $d['geraete'], 'Noch keine Angaben.'],
        ['Besucher nach Wochentag', $d['wochentage'], 'Noch keine Angaben.'],
        ['Anfragen nach Formular', $d['formulare'], 'Noch keine Anfragen.'],
    ];
}

/** Höchstens $anzahl Zeilen, der Rest als „Übrige“. */
function analyse_kuerzen(array $werte, int $anzahl): array
{
    if (count($werte) <= $anzahl) {
        return $werte;
    }
    return array_slice($werte, 0, $anzahl - 1, true) + ['Übrige' => array_sum(array_slice($werte, $anzahl - 1))];
}

/* ---------- PDF ---------- */

function analyse_pdf(array $d): string
{
    $tag = fn (string $datum): string => (new DateTimeImmutable($datum))->format('d.m.Y');
    $firma = einstellung('firmenname');
    $pdf = new Pdf('Website-Analyse ' . $firma);
    [$blau, $blass, $leise, $grund, $linie] = ['#0b57d0', '#a3c0f2', '#55607a', '#eef1f7', '#d2d9e6'];
    $links = 48;
    $breite = Pdf::BREITE - 2 * $links;
    $unten = Pdf::HOEHE - 62;
    $y = 48.0;

    // Kopf
    if ($logo = analyse_logo()) {
        [$jpeg, $b, $h] = $logo;
        $faktor = min(150 / $b, 46 / $h);
        $pdf->bild($jpeg, Pdf::BREITE - $links - $b * $faktor, $y, $b * $faktor, $h * $faktor);
    }
    $pdf->text($links, $y + 18, 'Website-Analyse', 22, true);
    $pdf->text($links, $y + 38, $pdf->kuerzen($firma, 320, 12, true), 12, true);
    $pdf->text($links, $y + 54, $tag($d['von']) . ' bis ' . $tag($d['bis']) . ' (' . ZEITRAEUME[$d['zeitraum']] . ')', 10, false, $leise);
    $y += 76;

    // Kennzahlen
    $kaesten = analyse_kennzahlen($d);
    $kasten = ($breite - 3 * 10) / 4;
    foreach ($kaesten as $i => [$name, $wert, $dazu]) {
        $x = $links + $i * ($kasten + 10);
        $pdf->rechteck($x, $y, $kasten, 66, $grund);
        $pdf->text($x + 10, $y + 18, $name, 9, false, $leise);
        $pdf->text($x + 10, $y + 41, $wert, 19, true);
        $pdf->text($x + 10, $y + 56, $dazu, 8.5, false, $leise);
    }
    $y += 66;

    $platz = function (float $hoehe) use (&$y, $pdf, $unten): void {
        if ($y + $hoehe > $unten) {
            $pdf->neueSeite();
            $y = 40.0;
        }
    };
    $titel = function (string $text, float $folgt = 40) use (&$y, $pdf, $links, $breite, $linie, $platz): void {
        $platz(36 + $folgt);
        $pdf->text($links, $y + 28, $text, 13, true);
        $pdf->rechteck($links, $y + 35, $breite, .75, $linie);
        $y += 46;
    };
    $punkt = function (string $text, string $dazu = '') use (&$y, $pdf, $links, $breite, $blau, $leise, $platz): void {
        $zeilen = $pdf->umbrechen($text, $breite - 14, 10, $dazu !== '');
        $mehr = $dazu === '' ? [] : $pdf->umbrechen($dazu, $breite - 14, 9.5);
        $platz(14 * (count($zeilen) + count($mehr)) + 4);
        $pdf->rechteck($links, $y + 4, 4, 4, $blau);
        foreach ($zeilen as $zeile) {
            $pdf->text($links + 14, $y + 9, $zeile, 10, $dazu !== '');
            $y += 14;
        }
        foreach ($mehr as $zeile) {
            $pdf->text($links + 14, $y + 9, $zeile, 9.5, false, $leise);
            $y += 13;
        }
        $y += 4;
    };

    $titel('Das Wichtigste');
    array_map($punkt, $d['erkenntnisse']);

    // Verlauf
    $titel('Besucher und Aufrufe im Verlauf', 145);
    $hoehe = 96;
    if (max(array_column($d['verlauf'], 'besucher')) > 0) {
        // Wie auf der Seite: Der blasse Balken reicht bis zu den Aufrufen, davor steht der blaue mit den Besuchern.
        $achse = achsenwerte(max(...array_column($d['verlauf'], 'besucher'), ...array_column($d['verlauf'], 'aufrufe')));
        $rand = $pdf->textbreite(zahl($achse[0]), 8.5) + 8;
        $schritt = ($breite - $rand) / count($d['verlauf']);
        foreach ([['Besucher', $blau, 0], ['Aufrufe', $blass, 70]] as [$name, $farbe, $x]) {
            $pdf->rechteck($links + $x, $y, 7, 7, $farbe);
            $pdf->text($links + $x + 11, $y + 7, $name, 8.5, false, $leise);
        }
        $y += 20;
        foreach ($achse as $wert) {
            $z = $y + $hoehe - $wert / $achse[0] * $hoehe;
            $pdf->text($links + $rand - 6 - $pdf->textbreite(zahl($wert), 8.5), $z + 3, zahl($wert), 8.5, false, $leise);
            $pdf->rechteck($links + $rand, $z, $breite - $rand, .5, $linie);
        }
        foreach ($d['verlauf'] as $i => $zeile) {
            foreach (['aufrufe' => $blass, 'besucher' => $blau] as $was => $farbe) {
                $balken = $zeile[$was] / $achse[0] * $hoehe;
                $b = min($schritt * .7, 26);
                $pdf->rechteck($links + $rand + ($i + .5) * $schritt - $b / 2, $y + $hoehe - $balken, $b, $balken, $farbe);
            }
        }
        $pdf->rechteck($links + $rand, $y + $hoehe, $breite - $rand, .75, $leise);
        $ende = end($d['verlauf'])['name'];
        $pdf->text($links + $rand, $y + $hoehe + 13, $d['verlauf'][0]['name'], 8.5, false, $leise);
        $pdf->text($links + $breite - $pdf->textbreite($ende, 8.5), $y + $hoehe + 13, $ende, 8.5, false, $leise);
        $y += $hoehe + 20;
    } else {
        $pdf->text($links, $y + 9, 'In diesem Zeitraum gab es noch keine Besucher.', 10, false, $leise);
        $y += 18;
    }

    // Listen, immer zwei nebeneinander
    $spalte = ($breite - 26) / 2;
    foreach (array_chunk(analyse_listen($d), 2) as $paar) {
        $paar = array_map(fn (array $liste): array => [$liste[0], analyse_kuerzen($liste[1], 8), $liste[2]], $paar);
        $zeilen = max(1, ...array_map(fn (array $liste): int => count($liste[1]), $paar));
        $platz(46 + $zeilen * 23);
        foreach ($paar as $i => [$name, $werte, $leer]) {
            $x = $links + $i * ($spalte + 26);
            $pdf->text($x, $y + 28, $name, 12, true);
            $pdf->rechteck($x, $y + 35, $spalte, .75, $linie);
            $z = $y + 46;
            if (!$werte) {
                $pdf->text($x, $z + 8, $leer, 9.5, false, $leise);
            }
            $summe = array_sum($werte);
            foreach ($werte as $text => $anzahl) {
                $zahl = zahl($anzahl) . '  (' . anteil($anzahl, $summe) . ' %)';
                $pdf->text($x, $z + 8, $pdf->kuerzen((string) $text, $spalte - 80, 9.5), 9.5);
                $pdf->text($x + $spalte - $pdf->textbreite($zahl, 9.5), $z + 8, $zahl, 9.5, false, $leise);
                $pdf->rechteck($x, $z + 13, $spalte, 3.5, $grund);
                $pdf->rechteck($x, $z + 13, $summe ? $spalte * $anzahl / $summe : 0, 3.5, $blau);
                $z += 23;
            }
        }
        $y += 46 + $zeilen * 23;
    }

    // SEO
    $offen = count($d['seo_offen']);
    $titel('SEO-Check: ' . ($d['seo_gesamt'] - $offen) . ' von ' . $d['seo_gesamt'] . ' Punkten erfüllt');
    if (!$offen) {
        $punkt('Alle Punkte sind erledigt.');
    }
    foreach ($d['seo_offen'] as [, $name, $text]) {
        $punkt($name, $text);
    }
    if ($d['fehlt']) {
        $titel('Aufgerufen, aber nicht vorhanden (letzte 30 Tage)');
        foreach (array_slice($d['fehlt'], 0, 10, true) as $adresse => $anzahl) {
            $punkt('/' . $adresse, zahl($anzahl) . '-mal aufgerufen');
        }
    }

    // Erklärung und Fußzeilen
    $platz(50);
    $y += 14;
    foreach ($pdf->umbrechen(ANALYSE_ERKLAERUNG, $breite, 8.5) as $zeile) {
        $pdf->text($links, $y + 8, $zeile, 8.5, false, $leise);
        $y += 12;
    }
    for ($i = 0; $i < $pdf->anzahlSeiten(); $i++) {
        $rechts = 'Seite ' . ($i + 1) . ' von ' . $pdf->anzahlSeiten();
        $pdf->text($links, Pdf::HOEHE - 30, $pdf->kuerzen('Erstellt am ' . date('d.m.Y') . ' für ' . basis_adresse(), 380, 8.5), 8.5, false, $leise, $i);
        $pdf->text(Pdf::BREITE - $links - $pdf->textbreite($rechts, 8.5), Pdf::HOEHE - 30, $rechts, 8.5, false, $leise, $i);
    }
    return $pdf->ausgeben();
}

const ANALYSE_ERKLAERUNG = 'Gezählt wird ohne Cookies und ohne fremde Dienste. Wer an zwei Tagen kommt, zählt zweimal. Suchmaschinen und Geräte, auf denen man sich im Backend angemeldet hat, zählen nicht mit.';

/** Das Logo der Firma als [JPG, Breite, Höhe] auf weißem Grund oder null. */
function analyse_logo(): ?array
{
    $logo = bild_finden(einstellung('logo'));
    $bild = $logo ? @imagecreatefromwebp(bild_pfad($logo['datei'], 'klein')) : false;
    if (!$bild) {
        return null;
    }
    [$b, $h] = [imagesx($bild), imagesy($bild)];
    $weiss = imagecreatetruecolor($b, $h);
    imagefill($weiss, 0, 0, imagecolorallocate($weiss, 255, 255, 255));
    imagecopy($weiss, $bild, 0, 0, 0, 0, $b, $h);
    ob_start();
    imagejpeg($weiss, null, 92);
    return [(string) ob_get_clean(), $b, $h];
}
