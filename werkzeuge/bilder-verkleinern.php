<?php
declare(strict_types=1);

/*
 * Legt zu großen Bildern in public/design/bilder/ kleinere Fassungen für Handys an: ofen.jpg bekommt ofen-600.webp
 * und ofen-1200.webp. seitenbild() bietet sie dem Browser von selbst an. Nach jedem neuen oder geänderten Bild ausführen.
 * Aufruf im Projektordner: php werkzeuge/bilder-verkleinern.php
 * Braucht die PHP-Erweiterungen gd, mbstring und pdo_sqlite. Greift nicht auf die Datenbank zu.
 */
require dirname(__DIR__) . '/public/app/bootstrap.php';
if (!function_exists('imagewebp')) {
    fwrite(STDERR, "Es fehlt die PHP-Erweiterung gd.\n");
    exit(2);
}
ini_set('memory_limit', '768M');
$breiten = array_diff(BILD_GROESSEN, [BILD_GROESSEN['gross']]);
$anzahl = 0;
foreach (glob(dirname(__DIR__) . '/public/design/bilder/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [] as $datei) {
    $name = pathinfo($datei, PATHINFO_FILENAME);
    if (preg_match('/-(' . implode('|', $breiten) . ')$/D', $name)) {
        continue;
    }
    $bild = @imagecreatefromstring((string) file_get_contents($datei));
    if (!$bild) {
        fwrite(STDERR, basename($datei) . " lässt sich nicht lesen.\n");
        continue;
    }
    imagepalettetotruecolor($bild);
    foreach ($breiten as $breite) {
        if (imagesx($bild) > $breite) {
            bild_schreiben($bild, dirname($datei) . "/$name-$breite.webp", $breite);
            echo "$name-$breite.webp\n";
            $anzahl++;
        }
    }
}
echo $anzahl ? "Fertig.\n" : "Kein Bild ist breit genug, nichts zu tun.\n";
