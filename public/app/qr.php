<?php
declare(strict_types=1);

/*
 * Kleiner QR-Code-Erzeuger (Byte-Modus, Fehlerkorrektur L, Version 1 bis 10).
 * Selbst gebaut, damit das Zwei-Faktor-Geheimnis nie an einen fremden Dienst geht.
 */

/** Gibt ein SVG zurück oder null, wenn der Text zu lang ist (über 271 Zeichen). */
function qr_svg(string $text): ?string
{
    $punkte = qr_matrix($text);
    if ($punkte === null) {
        return null;
    }
    $groesse = count($punkte) + 8;
    $pfad = '';
    foreach ($punkte as $y => $zeile) {
        foreach ($zeile as $x => $dunkel) {
            if ($dunkel) {
                $pfad .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h1v1h-1z';
            }
        }
    }
    return '<svg class="qr" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $groesse . ' ' . $groesse
        . '" shape-rendering="crispEdges" role="img" aria-label="QR-Code für die Authenticator-App">'
        . '<path fill="#fff" d="M0 0h' . $groesse . 'v' . $groesse . 'H0z"/><path fill="#000" d="' . $pfad . '"/></svg>';
}

/** Reed-Solomon-Prüfbytes für einen Datenblock. */
function qr_pruefbytes(array $daten, int $anzahl): array
{
    $mal = function (int $a, int $b): int {
        $ergebnis = 0;
        for ($i = 7; $i >= 0; $i--) {
            $ergebnis = ($ergebnis << 1) ^ (($ergebnis >> 7) * 0x11d);
            $ergebnis ^= (($b >> $i) & 1) * $a;
        }
        return $ergebnis;
    };
    $teiler = array_fill(0, $anzahl, 0);
    $teiler[$anzahl - 1] = 1;
    $wurzel = 1;
    for ($i = 0; $i < $anzahl; $i++) {
        for ($j = 0; $j < $anzahl; $j++) {
            $teiler[$j] = $mal($teiler[$j], $wurzel) ^ ($teiler[$j + 1] ?? 0);
        }
        $wurzel = $mal($wurzel, 2);
    }
    $rest = array_fill(0, $anzahl, 0);
    foreach ($daten as $byte) {
        $faktor = $byte ^ array_shift($rest);
        $rest[] = 0;
        foreach ($teiler as $i => $wert) {
            $rest[$i] ^= $mal($wert, $faktor);
        }
    }
    return $rest;
}

function qr_formatbits(int $maske): int
{
    $daten = 1 << 3 | $maske;
    $rest = $daten;
    for ($i = 0; $i < 10; $i++) {
        $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
    }
    return ($daten << 10 | $rest) ^ 0x5412;
}

function qr_versionsbits(int $version): int
{
    $rest = $version;
    for ($i = 0; $i < 12; $i++) {
        $rest = ($rest << 1) ^ (($rest >> 11) * 0x1f25);
    }
    return $version << 12 | $rest;
}

function qr_matrix(string $text): ?array
{
    // Version => [Codewörter gesamt, Prüfbytes je Block, Blöcke, Positionen der Ausrichtungsmuster]
    $tabelle = [
        1 => [26, 7, 1, []], [44, 10, 1, [6, 18]], [70, 15, 1, [6, 22]], [100, 20, 1, [6, 26]],
        [134, 26, 1, [6, 30]], [172, 18, 2, [6, 34]], [196, 20, 2, [6, 22, 38]], [242, 24, 2, [6, 24, 42]],
        [292, 30, 2, [6, 26, 46]], [346, 18, 4, [6, 28, 50]],
    ];
    $version = null;
    foreach ($tabelle as $nummer => [$gesamt, $pruef, $bloecke, $ausrichtung]) {
        $platz = $gesamt - $pruef * $bloecke;
        $laengenbits = $nummer < 10 ? 8 : 16;
        if (4 + $laengenbits + 8 * strlen($text) <= 8 * $platz) {
            $version = $nummer;
            break;
        }
    }
    if ($version === null) {
        return null;
    }

    // Daten: Modus, Länge, Text, Auffüllung
    $bits = '0100' . str_pad(decbin(strlen($text)), $laengenbits, '0', STR_PAD_LEFT);
    foreach (unpack('C*', $text) ?: [] as $byte) {
        $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
    }
    $bits .= str_repeat('0', min(4, 8 * $platz - strlen($bits)));
    $bits = str_pad($bits, (int) ceil(strlen($bits) / 8) * 8, '0');
    $woerter = array_map(bindec(...), str_split($bits, 8));
    for ($i = 0; count($woerter) < $platz; $i++) {
        $woerter[] = $i % 2 === 0 ? 0xec : 0x11;
    }

    // In Blöcke teilen und verschränken; die kürzeren Blöcke kommen zuerst.
    $daten = $pruefung = [];
    $kurz = intdiv($platz, $bloecke);
    $anzahl_kurz = $bloecke - $platz % $bloecke;
    for ($i = 0, $start = 0; $i < $bloecke; $i++) {
        $laenge = $kurz + ($i >= $anzahl_kurz ? 1 : 0);
        $daten[] = array_slice($woerter, $start, $laenge);
        $pruefung[] = qr_pruefbytes(end($daten), $pruef);
        $start += $laenge;
    }
    $folge = [];
    foreach ([[$daten, $kurz + 1], [$pruefung, $pruef]] as [$gruppen, $laenge]) {
        for ($i = 0; $i < $laenge; $i++) {
            foreach ($gruppen as $gruppe) {
                if (isset($gruppe[$i])) {
                    $folge[] = $gruppe[$i];
                }
            }
        }
    }

    // Feste Muster
    $groesse = 17 + 4 * $version;
    $feld = $fest = array_fill(0, $groesse, array_fill(0, $groesse, false));
    $setze = function (int $x, int $y, bool $dunkel) use (&$feld, &$fest, $groesse): void {
        if ($x >= 0 && $y >= 0 && $x < $groesse && $y < $groesse) {
            $feld[$y][$x] = $dunkel;
            $fest[$y][$x] = true;
        }
    };
    for ($i = 0; $i < $groesse; $i++) {
        $setze(6, $i, $i % 2 === 0);
        $setze($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [$groesse - 4, 3], [3, $groesse - 4]] as [$mx, $my]) {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $abstand = max(abs($dx), abs($dy));
                $setze($mx + $dx, $my + $dy, $abstand !== 2 && $abstand !== 4);
            }
        }
    }
    $letzte = count($ausrichtung) - 1;
    foreach ($ausrichtung as $i => $mx) {
        foreach ($ausrichtung as $j => $my) {
            if (($i === 0 && $j === 0) || ($i === 0 && $j === $letzte) || ($i === $letzte && $j === 0)) {
                continue;
            }
            for ($dy = -2; $dy <= 2; $dy++) {
                for ($dx = -2; $dx <= 2; $dx++) {
                    $setze($mx + $dx, $my + $dy, max(abs($dx), abs($dy)) !== 1);
                }
            }
        }
    }
    if ($version >= 7) {
        $info = qr_versionsbits($version);
        for ($i = 0; $i < 18; $i++) {
            $a = $groesse - 11 + $i % 3;
            $b = intdiv($i, 3);
            $setze($a, $b, (bool) ($info >> $i & 1));
            $setze($b, $a, (bool) ($info >> $i & 1));
        }
    }
    $format = function (int $maske) use ($setze, $groesse): void {
        $info = qr_formatbits($maske);
        $bit = fn (int $i): bool => (bool) ($info >> $i & 1);
        for ($i = 0; $i <= 5; $i++) {
            $setze(8, $i, $bit($i));
        }
        $setze(8, 7, $bit(6));
        $setze(8, 8, $bit(7));
        $setze(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $setze(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $setze($groesse - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $setze(8, $groesse - 15 + $i, $bit($i));
        }
        $setze(8, $groesse - 8, true);
    };
    $format(0);

    // Daten im Zickzack von rechts unten eintragen
    $stelle = 0;
    for ($rechts = $groesse - 1; $rechts >= 1; $rechts -= 2) {
        if ($rechts === 6) {
            $rechts = 5;
        }
        for ($schritt = 0; $schritt < $groesse; $schritt++) {
            for ($j = 0; $j < 2; $j++) {
                $x = $rechts - $j;
                $y = (($rechts + 1) & 2) === 0 ? $groesse - 1 - $schritt : $schritt;
                if (!$fest[$y][$x] && $stelle < count($folge) * 8) {
                    $feld[$y][$x] = (bool) ($folge[$stelle >> 3] >> (7 - ($stelle & 7)) & 1);
                    $stelle++;
                }
            }
        }
    }

    // Die Maske mit den wenigsten störenden Mustern wählen
    $grund = $feld;
    $beste = null;
    $bestwert = PHP_INT_MAX;
    for ($maske = 0; $maske < 8; $maske++) {
        $feld = $grund;
        $format($maske);
        for ($y = 0; $y < $groesse; $y++) {
            for ($x = 0; $x < $groesse; $x++) {
                $feld[$y][$x] = $feld[$y][$x] !== (!$fest[$y][$x] && match ($maske) {
                    0 => ($x + $y) % 2,
                    1 => $y % 2,
                    2 => $x % 3,
                    3 => ($x + $y) % 3,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2,
                    5 => $x * $y % 2 + $x * $y % 3,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2,
                    7 => (($x + $y) % 2 + $x * $y % 3) % 2,
                } === 0);
            }
        }
        $wert = qr_strafpunkte($feld);
        if ($wert < $bestwert) {
            [$beste, $bestwert] = [$feld, $wert];
        }
    }
    return $beste;
}

function qr_strafpunkte(array $feld): int
{
    $groesse = count($feld);
    $punkte = 0;
    $dunkel = 0;
    $zeilen = array_map(fn (array $z): string => implode('', array_map(fn (bool $p): string => $p ? '1' : '0', $z)), $feld);
    $spalten = array_map(fn (int $x): string => implode('', array_map(fn (string $z): string => $z[$x], $zeilen)), range(0, $groesse - 1));
    foreach ([...$zeilen, ...$spalten] as $linie) {
        preg_match_all('/0{5,}|1{5,}/', $linie, $treffer);
        foreach ($treffer[0] as $lauf) {
            $punkte += strlen($lauf) - 2;
        }
        $punkte += 40 * preg_match_all('/(?=10111010000|00001011101)/', $linie);
    }
    foreach ($zeilen as $y => $zeile) {
        $dunkel += substr_count($zeile, '1');
        for ($x = 1; $y > 0 && $x < $groesse; $x++) {
            $vier = $zeile[$x] . $zeile[$x - 1] . $zeilen[$y - 1][$x] . $zeilen[$y - 1][$x - 1];
            $punkte += $vier === '0000' || $vier === '1111' ? 3 : 0;
        }
    }
    return $punkte + 10 * (int) floor(abs($dunkel * 100 / $groesse ** 2 - 50) / 5);
}
