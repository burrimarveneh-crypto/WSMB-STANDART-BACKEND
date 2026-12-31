<?php
declare(strict_types=1);

/*
 * Schreibt eine einfache Excel-Datei (XLSX) ohne Bibliothek. Alle Texte stehen als Text darin: Excel rechnet nichts
 * davon aus und führt nichts aus, auch wenn jemand in ein Formular =… eingibt.
 */

/** $zeilen: Liste von Zeilen, die erste ist die Überschrift. Ganze Zahlen (int) werden als Zeitpunkt ausgegeben, Kommazahlen (float) als Zahl, mit $betraege immer mit zwei Stellen. */
function tabelle_xlsx(string $name, array $zeilen, bool $betraege = false): string
{
    $x = fn (string $text): string => htmlspecialchars(
        mb_substr((string) preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text)), 0, 32000),
        ENT_XML1 | ENT_QUOTES,
        'UTF-8'
    );
    $spalten = max(array_map(count(...), $zeilen));
    $blatt = '';
    foreach (array_values($zeilen) as $nummer => $zeile) {
        $blatt .= '<row r="' . ($nummer + 1) . '">';
        foreach (array_values($zeile) as $i => $wert) {
            $zelle = spaltenname($i) . ($nummer + 1);
            // Excel zählt Tage seit dem 30.12.1899 in Ortszeit.
            $blatt .= match (true) {
                is_int($wert) => '<c r="' . $zelle . '" s="2"><v>' . sprintf('%.6F', ($wert + (int) date('Z', $wert)) / 86400 + 25569) . '</v></c>',
                is_float($wert) => '<c r="' . $zelle . '"' . ($betraege ? ' s="4"' : '') . '><v>' . $wert . '</v></c>',
                default => '<c r="' . $zelle . '" s="' . ($nummer === 0 ? 1 : 3) . '" t="inlineStr"><is><t xml:space="preserve">' . $x($wert) . '</t></is></c>',
            };
        }
        $blatt .= '</row>';
    }
    $kopf = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $paket = 'http://schemas.openxmlformats.org/package/2006/';
    $art = 'application/vnd.openxmlformats-officedocument.spreadsheetml.';
    return zip_schreiben([
        '[Content_Types].xml' => $kopf . '<Types xmlns="' . $paket . 'content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="' . $art . 'sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="' . $art . 'worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="' . $art . 'styles+xml"/></Types>',
        '_rels/.rels' => $kopf . '<Relationships xmlns="' . $paket . 'relationships"><Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
        'xl/workbook.xml' => $kopf . '<workbook xmlns="' . $main . '" xmlns:r="' . $rel . '"><sheets><sheet name="' . $x(mb_substr((string) preg_replace('~[\\\\/?*:\[\]]~', ' ', $name), 0, 31))
            . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => $kopf . '<Relationships xmlns="' . $paket . 'relationships"><Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
        'xl/styles.xml' => $kopf . '<styleSheet xmlns="' . $main . '"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd\.mm\.yyyy\ hh:mm"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="left" vertical="top"/></xf>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment vertical="top"/></xf></cellXfs></styleSheet>',
        'xl/worksheets/sheet1.xml' => $kopf . '<worksheet xmlns="' . $main . '"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols><col min="1" max="' . $spalten . '" width="24" customWidth="1"/></cols><sheetData>' . $blatt . '</sheetData><autoFilter ref="A1:' . spaltenname($spalten - 1) . count($zeilen) . '"/></worksheet>',
    ]);
}

/** 0 => A, 25 => Z, 26 => AA. */
function spaltenname(int $nummer): string
{
    $name = '';
    for ($rest = $nummer + 1; $rest > 0; $rest = intdiv($rest - 1, 26)) {
        $name = chr(65 + ($rest - 1) % 26) . $name;
    }
    return $name;
}

/** ZIP-Datei ohne Kompression: [Dateiname => Inhalt]. So geht es auch ohne die Erweiterung zip. */
function zip_schreiben(array $dateien): string
{
    $daten = $verzeichnis = '';
    $zeit = getdate();
    $dos = pack('vv', $zeit['hours'] << 11 | $zeit['minutes'] << 5 | intdiv($zeit['seconds'], 2), ($zeit['year'] - 1980) << 9 | $zeit['mon'] << 5 | $zeit['mday']);
    foreach ($dateien as $name => $inhalt) {
        $angaben = pack('vvv', 20, 0x0800, 0) . $dos . pack('VVVvv', crc32($inhalt), strlen($inhalt), strlen($inhalt), strlen($name), 0);
        $verzeichnis .= "PK\x01\x02" . pack('v', 20) . $angaben . pack('vvvVV', 0, 0, 0, 0, strlen($daten)) . $name;
        $daten .= "PK\x03\x04" . $angaben . $name . $inhalt;
    }
    return $daten . $verzeichnis . "PK\x05\x06" . pack('vvvvVVv', 0, 0, count($dateien), count($dateien), strlen($verzeichnis), strlen($daten), 0);
}
