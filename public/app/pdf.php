<?php
declare(strict_types=1);

/**
 * Schreibt einfache PDF-Dateien ohne fremde Bibliothek: Text, Flächen, Linien und Bilder auf A4.
 * Alle Maße in Punkt, gemessen von links oben. Die Schrift Helvetica bringt jedes PDF-Programm mit, sie kennt
 * die Zeichen von Windows-1252, also Deutsch und die Sprachen Westeuropas.
 */
final class Pdf
{
    public const BREITE = 595.28;
    public const HOEHE = 841.89;

    /** Zeichenbreiten von Helvetica ab dem Leerzeichen, in Tausendstel der Schriftgröße: [normal, fett]. */
    private const BREITEN = [
        [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
            1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
            333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584],
        [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,
            975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,
            333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584],
    ];
    /** Umlaute und Satzzeichen, die eine andere Breite haben als 556: Zeichen => [normal, fett]. */
    private const BESONDERE = [
        'Ä' => [667, 722], 'Ö' => [778, 778], 'Ü' => [722, 722], 'ß' => [611, 611], 'ö' => [556, 611], 'ü' => [556, 611],
        '„' => [333, 500], '“' => [333, 500], '”' => [333, 500], '’' => [222, 278], '‚' => [222, 278], '…' => [1000, 1000], '—' => [1000, 1000],
        '·' => [278, 278], '×' => [584, 584], 'é' => [556, 556], 'É' => [667, 667],
    ];

    private array $seiten = [];
    private array $bilder = [];

    public function __construct(private readonly string $titel)
    {
        $this->neueSeite();
    }

    public function neueSeite(): void
    {
        $this->seiten[] = '';
    }

    public function anzahlSeiten(): int
    {
        return count($this->seiten);
    }

    /** $y ist die Grundlinie der Schrift. $seite nur für nachträgliche Fußzeilen. */
    public function text(float $x, float $y, string $text, float $groesse = 10, bool $fett = false, string $farbe = '#151c2c', ?int $seite = null): void
    {
        $seite ??= array_key_last($this->seiten);
        $zeichen = strtr($this->kodieren($text), ['\\' => '\\\\', '(' => '\(', ')' => '\)', "\r" => ' ', "\n" => ' ']);
        $this->seiten[$seite] .= sprintf("BT /F%d %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $fett ? 2 : 1, $groesse, $this->farbe($farbe), $x, self::HOEHE - $y, $zeichen);
    }

    public function rechteck(float $x, float $y, float $breite, float $hoehe, string $farbe): void
    {
        $this->seiten[array_key_last($this->seiten)] .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $this->farbe($farbe), $x, self::HOEHE - $y - $hoehe, $breite, $hoehe);
    }

    /** $jpeg ist der Inhalt einer JPG-Datei. */
    public function bild(string $jpeg, float $x, float $y, float $breite, float $hoehe): void
    {
        $this->bilder[] = $jpeg;
        $this->seiten[array_key_last($this->seiten)] .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /B%d Do Q\n", $breite, $hoehe, $x, self::HOEHE - $y - $hoehe, count($this->bilder));
    }

    public function textbreite(string $text, float $groesse, bool $fett = false): float
    {
        $art = $fett ? 1 : 0;
        $summe = 0;
        foreach (mb_str_split($text) as $zeichen) {
            $summe += self::BESONDERE[$zeichen][$art] ?? (strlen($zeichen) === 1 ? self::BREITEN[$art][ord($zeichen) - 32] ?? 0 : 556);
        }
        return $summe * $groesse / 1000;
    }

    /** Teilt einen Text in Zeilen. Zu lange Wörter werden getrennt. */
    public function umbrechen(string $text, float $breite, float $groesse, bool $fett = false): array
    {
        $zeilen = [''];
        foreach (preg_split('/\s+/u', trim($text)) as $wort) {
            $letzte = array_key_last($zeilen);
            $versuch = ltrim($zeilen[$letzte] . ' ' . $wort);
            if ($this->textbreite($versuch, $groesse, $fett) <= $breite) {
                $zeilen[$letzte] = $versuch;
                continue;
            }
            if ($zeilen[$letzte] !== '') {
                $zeilen[] = '';
            }
            foreach (mb_str_split($wort) as $zeichen) {
                $letzte = array_key_last($zeilen);
                if ($zeilen[$letzte] !== '' && $this->textbreite($zeilen[$letzte] . $zeichen, $groesse, $fett) > $breite) {
                    $zeilen[] = $zeichen;
                } else {
                    $zeilen[$letzte] .= $zeichen;
                }
            }
        }
        return $zeilen;
    }

    /** Kürzt einen Text auf eine Zeile. */
    public function kuerzen(string $text, float $breite, float $groesse, bool $fett = false): string
    {
        if ($this->textbreite($text, $groesse, $fett) <= $breite) {
            return $text;
        }
        while ($text !== '' && $this->textbreite($text . '…', $groesse, $fett) > $breite) {
            $text = mb_substr($text, 0, -1);
        }
        return $text . '…';
    }

    /** Die fertige Datei. */
    public function ausgeben(): string
    {
        $anzahl = count($this->seiten);
        // Reihenfolge: 1 Katalog, 2 Seitenbaum, 3 und 4 Schriften, 5 Angaben zur Datei, dann Bilder, dann je Seite zwei Objekte.
        $erste_seite = 6 + count($this->bilder);
        $kinder = $bildliste = '';
        for ($i = 0; $i < $anzahl; $i++) {
            $kinder .= ($erste_seite + 2 * $i) . ' 0 R ';
        }
        foreach (array_keys($this->bilder) as $i) {
            $bildliste .= '/B' . ($i + 1) . ' ' . (6 + $i) . ' 0 R ';
        }
        $schrift = fn (string $name): string => "<< /Type /Font /Subtype /Type1 /BaseFont /$name /Encoding /WinAnsiEncoding >>";
        $objekte = [
            '<< /Type /Catalog /Pages 2 0 R /Lang (de-DE) /ViewerPreferences << /DisplayDocTitle true >> >>',
            "<< /Type /Pages /Count $anzahl /Kids [ $kinder] >>",
            $schrift('Helvetica'),
            $schrift('Helvetica-Bold'),
            '<< /Title <' . bin2hex("\xFE\xFF" . mb_convert_encoding($this->titel, 'UTF-16BE', 'UTF-8')) . '> /Producer (' . PRODUKT . ') /CreationDate (D:' . date('YmdHis') . ') >>',
        ];
        foreach ($this->bilder as $jpeg) {
            [$breite, $hoehe] = getimagesizefromstring($jpeg);
            $objekte[] = "<< /Type /XObject /Subtype /Image /Width $breite /Height $hoehe /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
                . strlen($jpeg) . " >>\nstream\n" . $jpeg . "\nendstream";
        }
        foreach ($this->seiten as $i => $inhalt) {
            $objekte[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << %s>> >> /Contents %d 0 R >>',
                self::BREITE, self::HOEHE, $bildliste, $erste_seite + 2 * $i + 1);
            $gepackt = gzcompress($inhalt);
            $objekte[] = '<< /Filter /FlateDecode /Length ' . strlen($gepackt) . " >>\nstream\n" . $gepackt . "\nendstream";
        }
        $datei = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $stellen = '';
        foreach ($objekte as $i => $objekt) {
            $stellen .= sprintf("%010d 00000 n \n", strlen($datei));
            $datei .= ($i + 1) . " 0 obj\n" . $objekt . "\nendobj\n";
        }
        $anfang = strlen($datei);
        $gesamt = count($objekte) + 1;
        return $datei . "xref\n0 $gesamt\n0000000000 65535 f \n" . $stellen
            . "trailer\n<< /Size $gesamt /Root 1 0 R /Info 5 0 R >>\nstartxref\n$anfang\n%%EOF\n";
    }

    private function kodieren(string $text): string
    {
        // Pfeile und Emojis kennt die Schrift nicht.
        return mb_convert_encoding(strtr($text, ['→' => '->']), 'Windows-1252', 'UTF-8');
    }

    private function farbe(string $hex): string
    {
        [$rot, $gruen, $blau] = array_map(hexdec(...), str_split(substr($hex, 1), 2));
        return sprintf('%.3F %.3F %.3F', $rot / 255, $gruen / 255, $blau / 255);
    }
}
