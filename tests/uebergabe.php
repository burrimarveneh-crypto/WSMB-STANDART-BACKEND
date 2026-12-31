<?php
declare(strict_types=1);

/* Übergabe: Die DATEV-Datei wird gelesen wie von einem fremden Programm. Was dort auf jedem Konto ankommt, muss zu unseren Büchern passen. */
require __DIR__ . '/../public/app/bootstrap.php';
require __DIR__ . '/../public/app/pdf.php';
require __DIR__ . '/../public/app/tabelle.php';
require __DIR__ . '/buchhilfe.php';

function packen(int $firma, array $zeit, string $art = 'steuerbuero', bool $neu = false): array
{
    $paket = uebergabe_packen(buchfirmen()[$firma], $zeit, $art, $neu);
    $zip = new ZipArchive();
    $zip->open($paket->zip);
    $dateien = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $dateien[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
    }
    $zip->close();
    $paket->aufraeumen();
    ksort($dateien);
    return $dateien;
}

function stapel(array $dateien): array
{
    $saetze = [];
    foreach ($dateien as $name => $inhalt) {
        if (!str_contains($name, 'Buchungsstapel')) {
            continue;
        }
        foreach (array_slice(explode("\r\n", rtrim($inhalt, "\r\n")), 2) as $zeile) {
            $felder = str_getcsv(mb_convert_encoding($zeile, 'UTF-8', 'Windows-1252'), ';', '"', '');
            // Die amtlichen Muster für die Felder, die wir füllen.
            foreach ([0 => '/^(?!0{1,10},00)\d{1,10},\d{2}$/D', 1 => '/^S$/D', 2 => '/^EUR$/D', 6 => '/^(?!0{1,9}$)\d{1,9}$/D', 7 => '/^(?!0{1,9}$)\d{1,9}$/D', 8 => '/^(\d{4})?$/D', 9 => '/^\d{4}$/D', 10 => '~^[\w$&%*+\-/]{0,36}$~D', 13 => '/^.{0,60}$/Du', 113 => '/^0$/D'] as $i => $muster) {
                if (preg_match($muster, $felder[$i]) !== 1 || count($felder) !== 125) {
                    echo 'FEHL Feld ' . ($i + 1) . ': ' . $zeile . "\n";
                }
            }
            $saetze[] = $felder;
        }
    }
    return $saetze;
}

/** Rechnet wie DATEV: brutto, Steuer aus Schlüssel oder Automatik, 40 hebt sie auf. $regeln: Schlüssel => [Satz, Vorsteuerkonto, Umsatzsteuerkonto, Steuer kommt dazu]. */
function datev_rechnen(array $saetze, array $regeln, array $automatik): array
{
    $konten = [];
    $dazu = function (string $konto, int $cent) use (&$konten): void {
        $konten[$konto] = ($konten[$konto] ?? 0) + $cent;
    };
    foreach ($saetze as $satz) {
        $cent = (int) str_replace(',', '', $satz[0]);
        [$soll, $haben, $bu] = [$satz[6], $satz[7], ltrim($satz[8], '0')];
        $dazu($soll, $cent);
        $dazu($haben, -$cent);
        if (isset($automatik[$soll], $automatik[$haben]) && $bu !== '40' || $bu !== '' && $bu !== '40' && (isset($automatik[$soll]) || isset($automatik[$haben]))) {
            echo "FEHL Schlüssel und Automatik zusammen\n";
        }
        $schluessel = $bu !== '' ? $bu : ($automatik[$soll] ?? $automatik[$haben] ?? '');
        if ($schluessel === '' || $schluessel === '40') {
            continue;
        }
        [$satz_wert, $vor, $ust, $kommt_dazu] = $regeln[$schluessel];
        // Das Konto mit der Steuer ist das für Einnahmen oder Ausgaben, nie Bank oder Rechnungen.
        $seite = (int) $soll >= 40000 || (int) $soll === 14000 ? 1 : -1;
        $konto = $seite === 1 ? $soll : $haben;
        if ($kommt_dazu) {
            $steuer = (int) round($cent * $satz_wert / 100);
            $dazu($vor, $seite * $steuer);
            $dazu($ust, -$seite * $steuer);
        } else {
            $steuer = (int) round($cent * $satz_wert / (100 + $satz_wert));
            $dazu($konto, -$seite * $steuer);
            $dazu($vor ?: $ust, $seite * $steuer);
        }
    }
    return $konten;
}

function buecher(int $firma, array $jahr): array
{
    $soll = [];
    foreach (saldenliste($firma, $jahr['beginn'], $jahr['beginn'], $jahr['ende']) as $zeile) {
        $soll[$zeile['nummer'] . '0'] = $zeile['soll'] - $zeile['haben'];
    }
    return array_filter($soll);
}

function liste_text(int $firma, array $nummern, array $automatik, array $schluessel): string
{
    $zeilen = array_map(function (array $zeile) use ($nummern, $automatik, $schluessel): string {
        if ($zeile[0] === 'Konto') {
            $zeile[4] = $nummern[$zeile[1]] ?? $zeile[1] . '0';
            $zeile[5] = $automatik[$zeile[1]] ?? '';
        } elseif ($zeile[0] === 'Steuerschlüssel') {
            $zeile[4] = $schluessel[$zeile[1]] ?? '';
        }
        return implode(';', $zeile);
    }, steuerbuero_liste($firma));
    return implode("\r\n", $zeilen);
}

$jahr26 = ['beginn' => '2026-01-01', 'ende' => '2026-12-31', 'gewinn' => 'bilanz', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
[$f, $k, $s, $buche, $zahle] = testfirma('Muster', $jahr26);
$jahr = current(buchjahre($f));
$zeit = ['jahr' => $jahr, 'von' => '2026-01-01', 'bis' => '2026-12-31'];
$einnahme = $buche('einnahme', '2026-01-10', ['konto' => '4000', 'geldkonto' => '1800', 'betrag' => 11900, 'steuer' => 'U19', 'text' => 'Größe „M“; "neu"', 'belegnummer' => 'RE 12.ä']);
$buche('einnahme', '2026-01-11', ['konto' => '4100', 'geldkonto' => '1800', 'betrag' => 10701, 'steuer' => 'U7']);
$buche('ausgabe', '2026-02-10', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 3333, 'steuer' => 'V19']);
$rechnung = $buche('einnahme', '2026-03-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 119000, 'steuer' => 'U19']);
$zahle($rechnung, '2026-03-20', 116620, 2380);
$offen = $buche('einnahme', '2026-04-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 23800, 'steuer' => 'U19']);
$zahlung = $zahle($offen, '2026-05-02', 10000);
$buche('umbuchung', '2026-04-05', ['von' => '1800', 'nach' => '1900', 'betrag' => 5000]);
$buche('fach', '2026-04-06', ['zeilen' => [['6300', 1111, 0, 'V19'], ['6350', 2222, 0, 'V7'], ['6000', 3333, 0, 'V0'], ['1800', 0, 4000, ''], ['1900', 0, 2666, '']]]);
$falsch = $buche('ausgabe', '2026-06-01', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 777, 'steuer' => 'V19']);
buchung_stornieren($f, $falsch);

ok('Ohne Angaben keine DATEV-Datei', array_keys(packen($f, $zeit)), ['Lies-mich.txt', 'Listen/Buchungen.csv', 'Listen/Buchungen.xlsx', 'Listen/Konten.csv', 'Listen/Konten.xlsx', 'Listen/Offene-Rechnungen.csv', 'Listen/Offene-Rechnungen.xlsx']);
ok('Angaben prüfen', array_keys(steuerbuero_pruefen(['berater' => '1000', 'mandant' => '0', 'laenge' => '9', 'rahmen' => '3', 'steuer' => 'x'])[1]), ['mandant', 'laenge', 'rahmen', 'steuer', 'berater']);
$buero = ['berater' => '29098', 'mandant' => '55003', 'laenge' => '5', 'rahmen' => '', 'steuer' => 'fertig'];
[$werte, $fehler] = steuerbuero_pruefen($buero);
steuerbuero_speichern($f, $werte);
ok('Angaben gespeichert', [$fehler, steuerbuero_laden($f)['laenge']], [[], 5]);
$auswahl = uebergabe_auswahl($f, '2026-01-01', '2026-12-31', false);
$fehlt = fn (): array => datev_fehlend($f, $jahr, 'SELECT b.id ' . UEBERGABE_BUCHUNGEN, $auswahl);
ok('Jedes benutzte Konto fehlt, unbenutzte nicht', [count($fehlt()), $fehlt()[0][0]], [count(buecher($f, $jahr)) + 0, 'Konto 1600 Forderungen an Kunden: Nummer beim Steuerbüro fehlt']);
ok('Falsche Listen', [
    steuerbuero_einlesen($f, "Nummer;Name\n1;x")[1],
    meldung(fn () => steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;1800;;18000;\nKonto;9999;;1;")),
    meldung(fn () => steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;1800;;18000;\nKonto;4000;;44000;X9")),
    meldung(fn () => steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;1800;;12;")),
    meldung(fn () => steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nSteuerschlüssel;V19;01.01.2021;40;")),
    buchkonto_laden($f, $k['1800'])['fremdnummer'],
], [
    'In der ersten Zeile fehlt die Spalte „Art“. Nimm die Liste, die du hier herunterlädst.',
    'Zeile 3: Das Konto 9999 gibt es hier nicht. Es wurde nichts eingelesen.',
    'Zeile 3: Bei Automatik geht „ja“ oder das Kürzel eines Steuerschlüssels, zum Beispiel ' . current(steuerschluessel($f))['kennung'] . '. Es wurde nichts eingelesen.',
    'Zeile 2: Die Nummer beim Steuerbüro hat 3 bis 9 Ziffern. Es wurde nichts eingelesen.',
    'Zeile 2: Die 40 setzt das Backend selbst ein, sie ist kein Steuerschlüssel. Es wurde nichts eingelesen.',
    '',
]);
$text = liste_text($f, [], ['4000' => 'U19'], ['V19' => '401', 'V7' => '402', 'U7' => '102', 'U19' => '101', 'E19' => '506', 'U0' => '0']);
ok('Liste einlesen, zweimal ändert nichts', [steuerbuero_einlesen($f, $text)[0] > 60, steuerbuero_einlesen($f, $text), $fehlt()], [true, [0, null], []]);
steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;4100;;;ja");
ok('Leer ändert nichts, nein entfernt', [buchkonto_laden($f, $k['4100'])['fremdnummer'], buchkonto_laden($f, $k['4100'])['automatik'], steuerbuero_einlesen($f, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;4100;;;nein")[0], buchkonto_laden($f, $k['4100'])['automatik']], ['41000', 'ja', 1, '']);

$regeln = ['401' => [19, '31000', '', false], '402' => [7, '31100', '', false], '101' => [19, '', '35000', false], '102' => [7, '', '35100', false], '506' => [19, '31200', '35200', true]];
foreach ($s as $kennung => $id) {
    // Die Steuerkonten im Test kommen aus dem Kontenplan, nicht aus dem Gedächtnis.
    $eigen = ['V19' => '401', 'V7' => '402', 'U19' => '101', 'U7' => '102', 'E19' => '506'][$kennung] ?? null;
    if ($eigen) {
        $nummern = array_flip($k);
        $zeile = steuerschluessel($f)[$id];
        $regeln[$eigen][1] = $zeile['vorsteuerkonto'] ? $nummern[$zeile['vorsteuerkonto']] . '0' : '';
        $regeln[$eigen][2] = $zeile['umsatzsteuerkonto'] ? $nummern[$zeile['umsatzsteuerkonto']] . '0' : '';
    }
}
$vergleich = function (int $firma, array $jahr, array $dateien, array $regeln, array $automatik): array {
    $datev = array_filter(datev_rechnen(stapel($dateien), $regeln, $automatik));
    $buecher = buecher($firma, $jahr);
    ksort($datev);
    ksort($buecher);
    return array_merge(array_diff_assoc($datev, $buecher), array_diff_assoc($buecher, $datev));
};
$dateien = packen($f, $zeit);
$erste = explode("\r\n", $dateien['DATEV/EXTF_Buchungsstapel_2026-01.csv']);
ok('Kopfzeile', preg_replace('/;13;\d{17};/', ';13;ZEIT;', $erste[0]), '"EXTF";700;21;"Buchungsstapel";13;ZEIT;;"";"WSMBDigital";"";29098;55003;20260101;5;20260101;20260131;"Buchungen 20260101-20260131";"";1;0;0;"EUR";;"";;;"";;;"";""');
ok('Satz mit Umlauten und Anführungszeichen', [str_contains($erste[2], mb_convert_encoding('"Größe „M“; ""neu"""', 'Windows-1252', 'UTF-8')), stapel($dateien)[0][10], stapel($dateien)[0][48], count(explode(';', $erste[1]))], [true, 'RE-12-ae', '2026-0001', 125]);
ok('Ein Stapel pro Monat mit Buchungen', count(preg_grep('~^DATEV/EXTF_Buchungsstapel~', array_keys($dateien))), 6);
ok('Fertig gebucht: jedes Konto stimmt', $vergleich($f, $jahr, $dateien, $regeln, ['40000' => '101']), []);
ok('Fertig gebucht: nur 40 oder nichts', array_values(array_unique(array_column(stapel($dateien), 8))), ['0040', '']);
ok('Beschriftungen', [str_contains($dateien['DATEV/EXTF_Kontenbeschriftungen.csv'], '"EXTF";700;20;"Kontenbeschriftungen";3;'), str_contains($dateien['DATEV/EXTF_Kontenbeschriftungen.csv'], "\r\n18000;\"Bank\";\"de-DE\";\"Bank\"\r\n")], [true, true]);

steuerbuero_speichern($f, ['steuer' => 'schluessel'] + $werte);
$dateien = packen($f, $zeit);
ok('DATEV rechnet: jedes Konto stimmt', $vergleich($f, $jahr, $dateien, $regeln, ['40000' => '101']), []);
$saetze = stapel($dateien);
ok('DATEV rechnet: brutto, Automatik ohne Schlüssel', [[$saetze[0][0], $saetze[0][6], $saetze[0][7], $saetze[0][8]], [$saetze[1][0], $saetze[1][8]], [$saetze[2][0], $saetze[2][8]]], [['119,00', '18000', '40000', ''], ['107,01', '0102'], ['33,33', '0401']]);
ok('Kein Hinweis auf fertig gebuchte', str_contains($dateien['Lies-mich.txt'], 'trotzdem fertig'), false);

// Zufällige Buchungen, bei denen viel gerundet und aufgeteilt wird.
mt_srand(46);
$nr = 0;
foreach (range(1, 250) as $i) {
    $zeilen = [];
    $summe = 0;
    foreach (range(1, mt_rand(1, 4)) as $j) {
        [$konto, $schluessel] = [['6300', 'V19'], ['6350', 'V7'], ['6000', 'V0'], ['5000', 'E19'], ['4000', 'U19'], ['4100', 'U7'], ['4000', '']][mt_rand(0, 6)];
        $cent = mt_rand(1, 20000);
        $seite = mt_rand(0, 9) ? ($konto[0] === '4' ? -1 : 1) : ($konto[0] === '4' ? 1 : -1);
        $zeilen[] = [$konto, $seite > 0 ? $cent : 0, $seite > 0 ? 0 : $cent, $schluessel];
        $summe += $seite * $cent;
    }
    $teil = mt_rand(0, abs($summe));
    foreach (array_filter([$teil, abs($summe) - $teil]) as $j => $cent) {
        $zeilen[] = [$j ? '1900' : '1800', $summe < 0 ? $cent : 0, $summe < 0 ? 0 : $cent, ''];
    }
    if (count($zeilen) > 1) {
        $id = $buche('fach', '2026-0' . mt_rand(7, 9) . '-15', ['zeilen' => $zeilen]);
        is_int($id) || exit('FEHL Zufall: ' . json_encode($id, JSON_UNESCAPED_UNICODE));
        $nr++;
    }
}
$dateien = packen($f, $zeit);
ok($nr . ' zufällige Buchungen: jedes Konto stimmt', [$nr > 200, $vergleich($f, $jahr, $dateien, $regeln, ['40000' => '101'])], [true, []]);
ok('Was nicht darstellbar ist, steht als Hinweis da', str_contains($dateien['Lies-mich.txt'], 'trotzdem fertig gebucht'), true);
steuerbuero_speichern($f, $werte);
ok('Zufällige Buchungen fertig gebucht', $vergleich($f, $jahr, packen($f, $zeit), $regeln, ['40000' => '101']), []);

/* ---------- Listen, Belege, Vermerk ---------- */

ok('Offene Rechnungen am Stichtag', [array_column(posten_am($f, '2026-03-10'), 'offen'), array_column(posten_am($f, '2026-04-30'), 'offen'), array_column(posten_am($f, '2026-12-31'), 'offen')], [[119000], [23800], [13800]]);
$zeilen = array_map(fn (string $zeile): array => str_getcsv($zeile, ';', '"', ''), explode("\r\n", trim(substr($dateien['Listen/Buchungen.csv'], 3))));
ok('Liste der Buchungen geht auf', [array_sum(array_map(fn (array $z): int => (int) str_replace(',', '', $z[8]) - (int) str_replace(',', '', $z[9]), array_slice($zeilen, 1))), $zeilen[1][0], $zeilen[1][8]], [0, '2026-0001', '119,00']);
ok('Texte von Fremden werden keine Formel', [csv_sicher('=1+1'), csv_sicher('-2'), csv_sicher('RE-1'), cent_schlicht(-5), cent_schlicht(123456)], ["'=1+1", "'-2", 'RE-1', '-0,05', '1234,56']);
ok('Excel mit Beträgen', str_contains($dateien['Listen/Buchungen.xlsx'], 's="4"><v>119</v>'), true);
$jan = ['von' => '2026-01-01', 'bis' => '2026-01-31'] + $zeit;
$zahl = count(uebergaben($f));
ok('Nur Neues, wenn nichts neu ist', [meldung(fn () => packen($f, $jan, neu: true)), count(uebergaben($f)), glob(daten_pfad('uebergabe-') . '*')], ['Seit der letzten Übergabe kam nichts dazu.', $zahl, []]);
file_put_contents(daten_pfad('beleg.pdf'), "%PDF-1.4\nTest\n%%EOF");
[$beleg] = beleg_aufnehmen($f, daten_pfad('beleg.pdf'), 'Rechnung März.pdf', copy(...));
$neu = $buche('ausgabe', '2026-01-20', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 1190, 'steuer' => 'V19']);
belege_zuordnen($f, [$beleg], $neu);
ok('Später gebucht fällt auf', [uebergaben($f)[0]['dazu'], uebergaben($f)[1]['dazu']], [1, 1]);
$dateien = packen($f, $jan, neu: true);
$nummer = uebergabe_nummer($jahr, buchung_laden($f, $neu)['nummer']);
ok('Nur die neue Buchung mit ihrem Beleg', [count(stapel($dateien)), $dateien['Belege/' . $nummer . '.pdf'] ?? '', str_contains($dateien['Listen/Belege.csv'], 'Rechnung März.pdf')], [2, "%PDF-1.4\nTest\n%%EOF", true]);
ok('Danach ist nichts mehr offen', array_sum(array_column(uebergaben($f), 'dazu')), 0);
$buche('ausgabe', '2026-01-21', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 100, 'steuer' => 'V0'], false);
ok('Entwürfe bleiben draußen', [count(stapel(packen($f, $jan))), str_contains(packen($f, $jan)['Lies-mich.txt'], 'Ein Entwurf ist nicht dabei')], [6, true]);
ok('Vermerk ist unveränderlich', [meldung(fn () => buch_abfrage('UPDATE uebergaben SET anzahl = 1')), meldung(fn () => buch_abfrage('DELETE FROM uebergaben'))], ['Datenbank', 'Datenbank']);
unlink(belege_ordner() . '/' . beleg_laden($f, $beleg)['ablage']);
ok('Fehlender Beleg wird genannt', str_contains(packen($f, $jan)['Lies-mich.txt'], 'fehlt die Datei des Belegs im Speicher: ' . $nummer), true);

/* ---------- Prüfung, Istversteuerung, gleiche Nummern ---------- */

$dateien = packen($f, $jan, 'pruefung');
ok('Paket für die Prüfung', [array_values(preg_grep('/csv$/', array_keys($dateien))), str_contains($dateien['Lies-mich.txt'], '01.01.2026 bis 31.12.2026'), str_contains($dateien['Lies-mich.txt'], 'Alle Prüfsummen wurden'), uebergaben($f)[0]['art']],
    [['Listen/Belege.csv', 'Listen/Buchungen.csv', 'Listen/Konten.csv', 'Listen/Kontenplan.csv', 'Listen/Monate.csv', 'Listen/Offene-Rechnungen.csv', 'Listen/Pruefsummen.csv', 'Listen/Steuerschluessel.csv', 'Listen/Verlauf.csv'], true, true, 'pruefung']);
[$g, $kg, $sg, $buche2, $zahle2] = testfirma('Ist', ['versteuerung' => 'ist'] + $jahr26);
$jahr2 = current(buchjahre($g));
steuerbuero_speichern($g, ['steuer' => 'schluessel'] + $werte);
steuerbuero_einlesen($g, liste_text($g, [], ['4000' => 'U19'], []));
$r = $buche2('einnahme', '2026-01-10', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 11900, 'steuer' => 'U19']);
$zahle2($r, '2026-02-10', 5000);
$dateien = packen($g, ['jahr' => $jahr2] + $zeit);
ok('Istversteuerung wird immer fertig gebucht', [$vergleich($g, $jahr2, $dateien, $regeln, ['40000' => '101']), str_contains($dateien['Lies-mich.txt'], 'Das geht nur bei Sollversteuerung')], [[], true]);
steuerbuero_einlesen($g, "Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;1900;;18000;");
$buche2('umbuchung', '2026-03-05', ['von' => '1800', 'nach' => '1900', 'betrag' => 5000]);
$dateien = packen($g, ['jahr' => $jahr2] + $zeit);
ok('Zusammengelegte Konten', [isset($dateien['DATEV/EXTF_Buchungsstapel_2026-03.csv']), str_contains($dateien['Lies-mich.txt'], 'dieselbe Nummer haben: 2026-0003.')], [false, true]);
$leer = firma_anlegen('Leer', $jahr26, true);
steuerbuero_speichern($leer, $werte);
firma_loeschen($leer);
ok('Leere Firma lässt sich löschen', isset(buchfirmen()[$leer]), false);
ok('Echtheit', buchhaltung_nachrechnen(), []);
echo "Ende\n";
