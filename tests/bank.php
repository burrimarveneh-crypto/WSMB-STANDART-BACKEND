<?php
declare(strict_types=1);

/* Bankumsätze: Dateien lesen, Doppeltes erkennen, zuordnen und vergleichen. Alle Beträge sind von Hand gerechnet. */
require __DIR__ . '/../public/app/bootstrap.php';
require __DIR__ . '/buchhilfe.php';

$camt = function (array $umsaetze, string $iban = 'DE89370400440532013000', array $stand = [], string $art = 'Stmt', string $sts = '<Sts><Cd>BOOK</Cd></Sts>'): string {
    $xml = '';
    foreach ($umsaetze as [$tag, $betrag, $name, $gegen, $zweck, $mehr]) {
        $rein = ($betrag > 0) !== ($mehr === 'rueck');
        [$wer, $acct] = $rein ? ['Dbtr', 'DbtrAcct'] : ['Cdtr', 'CdtrAcct'];
        $xml .= '<Ntry><Amt Ccy="' . ($mehr === 'usd' ? 'USD' : 'EUR') . '">' . sprintf('%d.%02d', intdiv(abs($betrag), 100), abs($betrag) % 100) . '</Amt><CdtDbtInd>' . ($betrag > 0 ? 'CRDT' : 'DBIT') . '</CdtDbtInd>'
            . ($mehr === 'rueck' ? '<RvslInd>true</RvslInd>' : '') . ($mehr === 'vor' ? '<Sts><Cd>PDNG</Cd></Sts>' : $sts) . '<BookgDt><Dt>' . $tag . '</Dt></BookgDt><NtryDtls><TxDtls><Refs><EndToEndId>NOTPROVIDED</EndToEndId></Refs><RltdPties><' . $wer . '><Pty><Nm>' . htmlspecialchars($name) . '</Nm></Pty></' . $wer . '><'
            . $acct . '><Id><IBAN>' . $gegen . '</IBAN></Id></' . $acct . '></RltdPties><RmtInf><Ustrd>' . htmlspecialchars($zweck) . '</Ustrd></RmtInf></TxDtls></NtryDtls></Ntry>';
    }
    foreach ($stand as $tag => $cent) {
        $xml .= '<Bal><Tp><CdOrPrtry><Cd>CLBD</Cd></CdOrPrtry></Tp><Amt Ccy="EUR">' . number_format(abs($cent) / 100, 2, '.', '') . '</Amt><CdtDbtInd>' . ($cent < 0 ? 'DBIT' : 'CRDT') . '</CdtDbtInd><Dt><Dt>' . $tag . '</Dt></Dt></Bal>';
    }
    return '<?xml version="1.0" encoding="UTF-8"?><Document xmlns="urn:iso:std:iso:20022:tech:xsd:camt.053.001.08"><BkToCstmr' . ($art === 'Stmt' ? 'Stmt' : 'AcctRpt') . '><' . $art . '><Acct><Id><IBAN>' . $iban . '</IBAN></Id></Acct>' . $xml . '</' . $art . '></BkToCstmr' . ($art === 'Stmt' ? 'Stmt' : 'AcctRpt') . '></Document>';
};
$datei = function (string $inhalt, string $endung = 'csv'): array {
    file_put_contents($pfad = daten_pfad('probe.' . $endung), $inhalt);
    return bankdatei_lesen($pfad, $endung);
};
$csv = function (string $inhalt) use ($datei): array {
    $gelesen = $datei($inhalt);
    return bankcsv_auszug($gelesen['kopf'], $gelesen['zeilen'], bankspalten_raten($gelesen['kopf']));
};

/* ---------- Lesen ---------- */
ok('Beträge', array_map(bankbetrag(...), ['1.234,56', '-1.234,56 €', '+12', '12,5', '1,234.56', '1234.50', '12,00-', "\u{2212}5,00", '1.234', '1,234', '12,345', 'abc', '', '-']),
    [123456, -123456, 1200, 1250, 123456, 123450, -1200, -500, 123400, null, null, null, null, null]);
ok('Tage', array_map(banktag(...), ['02.01.26', '2026-01-02', '2.1.2026', '31.02.2026', '02/01/2026', 'morgen']), ['2026-01-02', '2026-01-02', '2026-01-02', null, '2026-01-02', null]);
$a = $datei($camt([['2026-01-05', 11900, 'Müller & Söhne', 'DE02120300000000202051', 'RE 1', ''], ['2026-01-05', -500, 'Bank', '', 'Gebühr', 'vor'], ['2026-01-06', -100, 'X', '', 'Y', 'usd'], ['2026-01-07', 2500, 'Max', 'DE1', 'Rücklastschrift', 'rueck']], stand: ['2026-01-07' => 14400]), 'xml')['auszuege'][0];
ok('CAMT: Umsatz, Vorgemerktes, Währung, Rücklastschrift, Stand', [$a['umsaetze'], $a['vorgemerkt'], $a['fremd'], $a['staende'], $a['iban']], [[
    ['tag' => '2026-01-05', 'betrag' => 11900, 'name' => 'Müller & Söhne', 'iban' => 'DE02120300000000202051', 'zweck' => 'RE 1'], ['tag' => '2026-01-07', 'betrag' => 2500, 'name' => 'Max', 'iban' => '', 'zweck' => 'Rücklastschrift']], 1, 1, ['2026-01-07' => 14400], 'DE89370400440532013000']);
ok('CAMT: älteres Format mit einfachem Stand', count($datei($camt([['2026-01-05', 1, 'A', '', 'B', '']], sts: '<Sts>BOOK</Sts>', art: 'Rpt'), 'xml')['auszuege'][0]['umsaetze']), 1);
ok('fremdes XML und DOCTYPE', [meldung(fn () => $datei('<a/>', 'xml')), meldung(fn () => $datei('<!DOCTYPE x [<!ENTITY a "b">]>' . $camt([]), 'xml'))], array_fill(0, 2, 'Die XML-Datei ist kein Kontoauszug im Format CAMT.'));
$sparkasse = "\"Auftragskonto\";\"Buchungstag\";\"Valutadatum\";\"Buchungstext\";\"Verwendungszweck\";\"Beguenstigter/Zahlungspflichtiger\";\"Kontonummer/IBAN\";\"BIC (SWIFT-Code)\";\"Betrag\";\"Waehrung\";\"Info\"\n"
    . "\"DE89370400440532013000\";\"05.01.26\";\"05.01.26\";\"GUTSCHR. UEBERWEISUNG\";\"RE 1; danke\";\"Müller\";\"DE02120300000000202051\";\"\";\"119,00\";\"EUR\";\"Umsatz gebucht\"\n\"DE89370400440532013000\";\"06.01.26\";\"\";\"KARTE\";\"Tanken\";\"Aral\";\"\";\"\";\"-50,00\";\"EUR\";\"Umsatz vorgemerkt\"\n";
$s = $csv(mb_convert_encoding($sparkasse, 'Windows-1252', 'UTF-8'));
ok('CSV der Sparkasse', [$s['umsaetze'], $s['vorgemerkt'], $s['iban']], [[['tag' => '2026-01-05', 'betrag' => 11900, 'name' => 'Müller', 'iban' => 'DE02120300000000202051', 'zweck' => 'RE 1; danke']], 1, 'DE89370400440532013000']);
$dkb = "\"Girokonto\";\"DE89370400440532013000\"\n\"Zeitraum:\";\"01.01.2026 - 31.01.2026\"\n\"\"\n\"Buchungsdatum\";\"Wertstellung\";\"Status\";\"Zahlungspflichtige*r\";\"Zahlungsempfänger*in\";\"Verwendungszweck\";\"Umsatztyp\";\"IBAN\";\"Betrag (€)\"\n\"06.01.26\";\"06.01.26\";\"Gebucht\";\"Ich\";\"Aral\";\"Tanken\";\"Ausgang\";\"\";\"-50,00 €\"\n\"05.01.26\";\"05.01.26\";\"Gebucht\";\"Müller\";\"Ich\";\"RE 1\";\"Eingang\";\"\";\"119\"\n";
ok('CSV mit Vorspann und zwei Namensspalten', array_map(fn (array $u): array => [$u['tag'], $u['betrag'], $u['name']], $csv($dkb)['umsaetze']), [['2026-01-06', -5000, 'Aral'], ['2026-01-05', 11900, 'Müller']]);
$volksbank = "Buchungstag;Name Zahlungsbeteiligter;Verwendungszweck;Betrag;Waehrung;Saldo nach Buchung\n03.02.2026;A;x;-10,00;EUR;90,00\n03.02.2026;B;y;20,00;EUR;100,00\n01.02.2026;C;z;80,00;EUR;80,00\n;;Summe;;;90,00\n";
ok('CSV mit Kontostand, neueste zuerst', [$csv($volksbank)['staende'], count($csv($volksbank)['umsaetze'])], [['2026-02-03' => 9000], 3]);
ok('Stände, die nicht aufgehen, zählen nicht', $csv(str_replace('100,00', '101,00', $volksbank))['staende'], []);
$soll = "Datum,Text,Soll,Haben\n2026-01-02,Miete,500.00,\n2026-01-03,Kunde,,1000.00\n";
$g = $datei($soll);
ok('CSV mit Soll und Haben, Spalten von Hand', [bankspalten_problem(bankspalten_raten($g['kopf'])), array_column(bankcsv_auszug($g['kopf'], $g['zeilen'], ['tag', 'zweck', 'soll', 'haben'])['umsaetze'], 'betrag')], ['Wähle mindestens den Verwendungszweck oder einen Namen aus.', [-50000, 100000]]);
ok('unklare Auswahl', [bankspalten_problem(['tag', 'zweck']) !== null, bankspalten_problem(['tag', 'betrag', 'soll', 'haben', 'zweck']) !== null, bankspalten_problem(['tag', 'soll', 'zweck']) !== null, bankspalten_problem(['tag', 'betrag', 'zweck', 'zweck'])], [true, true, true, null]);
ok('unlesbarer Betrag bricht ab', meldung(fn () => $csv("Buchungstag;Verwendungszweck;Betrag\n02.01.2026;x;zwölf\n")), 'Zeile 2: Der Betrag lässt sich nicht lesen. Es wurde nichts eingelesen.');
$zip = new ZipArchive();
$zip->open(daten_pfad('p.zip'), ZipArchive::CREATE);
$zip->addFromString('1.xml', $camt([['2026-01-05', 100, 'A', '', 'B', '']]));
$zip->addFromString('2.xml', $camt([['2026-01-06', 200, 'A', '', 'B', '']]));
$zip->close();
ok('ZIP mit mehreren Auszügen', count(bankdatei_lesen(daten_pfad('p.zip'), 'zip')['auszuege']), 2);

/* ---------- Einlesen ---------- */
[$firma, $k, $s, $buche, $zahle] = testfirma('Bank', ['beginn' => '2026-01-01', 'ende' => '2026-12-31', 'gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll']);
$bank = $k['1800'];
$lies = fn (array $umsaetze, array $stand = [], int|null $konto = null, string $iban = 'DE89370400440532013000') => bankauszuege_einlesen($firma, $konto ?? $bank, $datei($camt($umsaetze, $iban, $stand), 'xml')['auszuege'], 'auszug.xml');
$kurz = fn (array $z): array => [$z['neu'], $z['schon'], $z['alt']];
ok('Bankkonten ohne Kasse', array_column(bankkonten($firma), 'nummer'), ['1800', '1810']);
$zwei = [['2026-01-05', -500, 'Bäcker', '', 'Brot', ''], ['2026-01-05', -500, 'Bäcker', '', 'Brot', '']];
ok('zwei gleiche an einem Tag sind zwei', $kurz($lies($zwei)), [2, 0, 0]);
ok('noch einmal eingelesen, dann ein dritter', [$kurz($lies($zwei)), $kurz($lies([...$zwei, $zwei[0]]))], [[0, 2, 0], [1, 2, 0]]);
ok('vor dem ersten Geschäftsjahr', $kurz($lies([['2025-12-31', 100, 'Alt', '', '', '']])), [0, 0, 1]);
$auszug = $csv("Buchungstag;Name;Verwendungszweck;Betrag\n05.01.2026;BAECKER;BROT VOM 5.;-5,00\n05.01.2026;BAECKER;BROT VOM 5.;-5,00\n05.01.2026;BAECKER;BROT VOM 5.;-5,00\n05.01.2026;Kiosk;Zeitung;-5,00\n");
ok('dieselben Umsätze als CSV kommen nicht doppelt', $kurz(bankauszuege_einlesen($firma, $bank, [$auszug], 'a.csv')), [1, 3, 0]);
ok('und als CSV noch einmal', $kurz(bankauszuege_einlesen($firma, $bank, [$auszug], 'a.csv')), [0, 4, 0]);
ok('fremde IBAN, IBAN eines anderen Kontos', [meldung(fn () => $lies([['2026-01-05', 1, 'A', '', '', '']], iban: 'DE02120300000000202051')), meldung(fn () => $lies([['2026-01-05', 1, 'A', '', '', '']], [], $k['1810']))],
    ['Diese Datei gehört zu einem anderen Konto, nämlich DE02 1203 0000 0000 2020 51.', 'Diese Datei gehört zum Konto „Bank“. Wähle es aus und lies sie noch einmal ein.']);
$dateien = bankdateien($bank);
bankdatei_zuruecknehmen($firma, $bank, $dateien[0]['id']);
ok('Einlesen zurücknehmen', [count($dateien), umsaetze_offen($firma)], [3, 3]);
ok('ein Umsatz bleibt, wie ihn die Bank gemeldet hat', meldung(fn () => buch_abfrage('UPDATE umsaetze SET betrag = 1')), 'Datenbank');
foreach (bankdateien($bank) as $eine) {
    bankdatei_zuruecknehmen($firma, $bank, $eine['id']);
}

/* ---------- Zuordnen ---------- */
$offen = fn (int $konto = 0): array => array_column(umsaetze_laden($konto ?: $bank, 'offen', '', 100, 0)[0], null, 'name');
$vor = fn (string $name): array => array_map(fn (array $v): array => [explode('-', $v['schluessel'])[0], $v['sicher']], umsatz_vorschlaege(bank_kontext($firma, $bank), $offen()[$name]));
$nimm = fn (string $name, int $welcher = 0): ?string => umsatz_vorschlag_umsetzen($kt = bank_kontext($firma, $bank), $offen()[$name], umsatz_vorschlaege($kt, $offen()[$name])[$welcher]);
$rechnung = fn (string $tag, int $cent, string $name, string $nummer): int|array => $buche('einnahme', $tag, ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => $cent, 'steuer' => 'U19', 'name' => $name, 'belegnummer' => $nummer]);
$r1 = $rechnung('2026-02-01', 11900, 'Müller GmbH', 'RE-2026-001');
$r2 = $rechnung('2026-02-01', 23800, 'Otto Klein', 'RE-2026-002');
$r3 = $rechnung('2026-02-02', 10000, 'Eva Groß', 'RE-2026-003');
$r4 = $rechnung('2026-02-02', 20000, 'Eva Groß', 'RE-2026-004');
$r5 = $rechnung('2026-02-03', 50000, 'Skonto AG', 'RE-2026-005');
$e1 = $buche('ausgabe', '2026-02-03', ['konto' => '6300', 'geldkonto' => '2600', 'betrag' => 5950, 'steuer' => 'V19', 'name' => 'Papier Schmidt', 'belegnummer' => 'P-77812']);
$hand = $buche('ausgabe', '2026-02-10', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 1190, 'steuer' => 'V19'], false);
ok('Einlesen für die Zuordnung', $kurz($lies([
    ['2026-02-10', 11900, 'MUELLER GMBH', '', 'Rechnung RE 2026 / 001', ''], ['2026-02-10', 23800, 'Otto Klein', '', 'Danke', ''], ['2026-02-11', 30000, 'E. Gross', '', 'RE2026003 und RE2026004', ''],
    ['2026-02-11', 49000, 'Skonto AG', '', 'RE-2026-005 abzgl. 2 %', ''], ['2026-02-12', -5950, 'Papier Schmidt', '', 'P-77812', ''], ['2026-02-12', -1190, 'Kartenzahlung', '', 'Laden', ''],
    ['2026-02-13', -80000, 'Hausverwaltung Nord', '', 'Miete Februar', ''], ['2026-02-13', 777, 'Unbekannt', '', 'RE-2026-0011', ''], ['2026-02-14', -20000, 'Eigenes Konto', '', 'Übertrag', ''],
], ['2026-02-14' => 100000])), [9, 0, 0]);
ok('Nummer und Betrag, Name und Betrag, zwei auf einmal, Skonto', [$vor('MUELLER GMBH'), $vor('Otto Klein'), $vor('E. Gross')[0], $vor('Skonto AG')], [[['posten', true]], [['posten', true]], ['sammel', true], [['skonto', false], ['posten', false]]]);
ok('Verbindlichkeit, schon Gebuchtes, Unbekanntes', [$vor('Papier Schmidt')[0], $vor('Kartenzahlung'), $vor('Hausverwaltung Nord'), $vor('Unbekannt')], [['posten', true], [['buchung', true]], [], []]);
bankregel_speichern($firma, null, ['bankkonto' => null, 'enthaelt' => 'Haus-Verwaltung', 'betrag' => null, 'art' => 'ausgabe', 'konto' => $k['6300'], 'steuer' => '-', 'text' => 'Miete']);
bankregel_speichern($firma, null, ['bankkonto' => $bank, 'enthaelt' => 'übertrag', 'betrag' => null, 'art' => 'umbuchung', 'konto' => $k['1810'], 'steuer' => '', 'text' => 'Auf das zweite Konto']);
ok('Regeln greifen', [$vor('Hausverwaltung Nord'), $vor('Eigenes Konto')], [[['regel', true]], [['regel', true]]]);
ok('Skonto übernehmen', [$nimm('Skonto AG'), posten_zu_buchung($r5)['offen']], [null, 0]);
ok('alle sicheren auf einmal, nur bis zum gesehenen Umsatz', [umsaetze_sichere_buchen($firma, $bank, $offen()['MUELLER GMBH']['id']), umsaetze_sichere_buchen($firma, $bank, PHP_INT_MAX)], [[1, null], [6, null]]);
ok('nichts ist fest, nur Unbekanntes bleibt', [array_keys($offen()), (int) buch_abfrage("SELECT COUNT(*) FROM buchungen WHERE vorgang LIKE 'bank-%' AND status = 'fest'")->fetchColumn()], [['Unbekannt'], 0]);
ok('Rechnungen sind bezahlt', array_map(fn (int $id): int => (int) (posten_zu_buchung($id)['offen']), [$r1, $r2, $r3, $r4, $e1]), [0, 0, 0, 0, 0]);
$zeilen = fn (string $text): array => array_map(fn (array $z): string => $z['konto_nummer'] . ' ' . $z['soll'] . ' ' . $z['haben'], buch_abfrage('SELECT zeilen.* FROM zeilen JOIN buchungen ON buchungen.id = buchung WHERE buchungen.text = ? ORDER BY buchung, position', [$text])->fetchAll());
ok('Miete ohne Steuer, Umbuchung richtig herum', [$zeilen('Miete'), $zeilen('Auf das zweite Konto')], [['6300 80000 0', '1800 0 80000'], ['1810 20000 0', '1800 0 20000']]);
// Bank: 119 + 238 + 300 + 490 - 59,50 - 11,90 - 800 - 200 = 75,60. Offen 7,77. Gemeldet 1.000,00, es fehlen 916,63.
ok('Vergleich mit dem Kontostand', bank_vergleich($bank), ['tag' => '2026-02-14', 'stand' => 100000, 'gebucht' => 7560, 'offen' => 777, 'offene' => 1, 'fehlt' => 91663]);
$buche('umbuchung', '2026-01-01', ['von' => '9000', 'nach' => '1800', 'betrag' => 91663]);
ok('mit Anfangsbestand geht es auf', bank_vergleich($bank)['fehlt'], 0);
$lies([['2026-02-14', 20000, 'Übertrag', '', 'Von Bank', '']], [], $k['1810'], 'DE02120300000000202051');
$gegen = umsatz_vorschlaege(bank_kontext($firma, $k['1810']), $offen($k['1810'])['Übertrag']);
ok('Umbuchung passt auch zum anderen Konto', [$gegen[0]['schluessel'][0] . $gegen[0]['sicher'], umsatz_vorschlag_umsetzen(bank_kontext($firma, $k['1810']), $offen($k['1810'])['Übertrag'], $gegen[0]), umsaetze_offen($firma)], ['b1', null, 1]);

/* ---------- Teile, Lösen, Storno ---------- */
$u = $offen()['Unbekannt'];
$teil = $buche('einnahme', '2026-02-13', ['konto' => '4200', 'geldkonto' => '1800', 'betrag' => 700, 'steuer' => ''], false);
$zuviel = $buche('einnahme', '2026-02-13', ['konto' => '4200', 'geldkonto' => '1800', 'betrag' => 78, 'steuer' => ''], false);
umsatz_verbinden($firma, $u['id'], $teil);
ok('Rest bleibt offen, zu viel und falsche Richtung gehen nicht', [umsatz_laden($firma, $u['id'])['rest'], meldung(fn () => umsatz_verbinden($firma, $u['id'], $zuviel)), meldung(fn () => umsatz_verbinden($firma, $u['id'], $hand)), str_starts_with((string) umsatz_problem(umsatz_laden($firma, $u['id']), -5), 'Hier ist Geld')],
    [77, 'Die Buchung ist höher als der Umsatz. Davon sind noch 0,77 € offen.', 'Diese Buchung gehört schon zu einem anderen Umsatz.', true]);
buchung_verwerfen($firma, $teil);
ok('verworfener Entwurf gibt den Umsatz frei', umsatz_laden($firma, $u['id'])['rest'], 777);
umsatz_auslassen($firma, $u, 'Privat');
ok('ausgelassen zählt nicht als offen', [umsaetze_offen($firma), umsatz_laden($firma, $u['id'])['ausgelassen'], bank_vergleich($bank)['fehlt']], [0, 'Privat', 777 - 78]);
buchung_verwerfen($firma, $zuviel);
$miete = (int) buch_abfrage("SELECT id FROM buchungen WHERE text = 'Miete'")->fetchColumn();
buchung_festschreiben($firma, $miete);
buchung_stornieren($firma, $miete);
ok('nach einem Storno ist der Umsatz wieder offen', [umsaetze_offen($firma), bank_vergleich($bank)['gebucht'] === 91663 + 7560 + 80000], [1, true]);
ok('und lässt sich neu buchen', [$nimm('Hausverwaltung Nord'), umsaetze_offen($firma)], [null, 0]);
umsatz_loesen($firma, $u2 = (int) buch_abfrage("SELECT id FROM umsaetze WHERE name = 'Otto Klein'")->fetchColumn(), umsatz_buchungen($u2)[0]['id']);
ok('gelöst: die Buchung wird wieder vorgeschlagen', $vor('Otto Klein')[0], ['buchung', true]);
ok('Datei mit Gebuchtem lässt sich nicht zurücknehmen', meldung(fn () => bankdatei_zuruecknehmen($firma, $bank, bankdateien($bank)[0]['id'])), 'Aus dieser Datei sind schon Umsätze gebucht. Löse zuerst ihre Buchungen.');

/* ---------- Unsicheres bleibt unsicher ---------- */
$rechnung('2026-03-01', 5000, 'Anna Weber', 'RE-2026-010');
$rechnung('2026-03-01', 5000, 'Bernd Weber', 'RE-2026-011');
$buche('ausgabe', '2026-03-05', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 2000, 'steuer' => ''], false);
$lies([['2026-03-02', 5000, 'Weber', '', 'Rechnung', ''], ['2026-03-05', -2000, 'Laden A', '', '', ''], ['2026-03-05', -2000, 'Laden B', '', '', ''], ['2026-03-06', 6000, 'Bernd Weber', '', 'RE-2026-011', '']]);
ok('gleiche Beträge entscheidet nie das Backend', [array_unique(array_column($vor('Weber'), 1)), $vor('Laden A'), $vor('Laden B'), $vor('Bernd Weber')], [[false], [['buchung', false]], [['buchung', false]], [['posten', false]]]);
$geschafft = umsaetze_sichere_buchen($firma, $bank, PHP_INT_MAX);
ok('nichts davon wird von selbst gebucht', [$geschafft, umsaetze_offen($firma)], [[1, null], 4]);

$buche('ausgabe', '2026-05-01', ['konto' => '6300', 'geldkonto' => '1800', 'betrag' => 80000, 'steuer' => ''], false);
$lies([['2026-05-29', -80000, 'Hausverwaltung Nord', '', 'Miete Juni', '']]);
ok('die Miete vom Vormonat verdrängt die Regel nicht', $vor('Hausverwaltung Nord')[0], ['regel', true]);

/* ---------- Zahlung in der Bank und unter „Zahlung“ ---------- */
abfrage("INSERT INTO konten (id, name, inhaber, strasse, plz, ort, iban, umsatzsteuer) VALUES (1, 'Eins', 'E', 'S', '1', 'O', 'DE89370400440532013000', ?)", [UMSATZSTEUER_NORMAL]);
abfrage("INSERT INTO kunden (id, status, art, vorname, nachname, email, erstellt_am, geaendert_am) VALUES (1, 'Aktiv', 'Privatperson', 'Max', 'Muster', 'm@example.com', 1, 1)");
abfrage("INSERT INTO rechnungen (id, nummer, jahr, laufend, kunde, konto, datum, faellig, bis, summe, inhalt) VALUES (1, 'Z-20261', 2026, 1, 1, 1, '2026-04-01', '2026-04-15', '2026-04-30', 11900, ?)", [json_encode(['satz' => 19, 'empfaenger' => ['name' => 'Max Muster']])]);
uebernahme_speichern($firma, 1, ['ab' => '2026-01-01'] + array_map(fn (array $feld): int => $k[$feld[2]], UEBERNAHME_KONTEN));
buchungen_uebernehmen(false);
$lies([['2026-04-10', 11900, 'Max Muster', '', 'Z-20261', '']]);
$nimm('Max Muster');
$vorher = (int) buch_abfrage('SELECT COUNT(*) FROM buchungen')->fetchColumn();
abfrage("INSERT INTO zahlungen (rechnung, betrag, tag, art, stripe_id, wer, zeit) VALUES (1, 11900, '2026-04-11', 'Überweisung', '', 'x', 5)");
buchungen_uebernehmen(false);
ok('eine Überweisung wird nicht zweimal gebucht', [(int) buch_abfrage('SELECT COUNT(*) FROM buchungen')->fetchColumn() - $vorher, uebernahme_stand()['probleme'], (int) buch_abfrage("SELECT COUNT(buchung) FROM uebernommen WHERE schluessel LIKE 'zahlung:%'")->fetchColumn()], [0, [], 1]);
ok('Auskunft an den Kunden nennt den Umsatz', array_column(umsaetze_zu_kunde(1), 'zweck'), ['Z-20261']);

/* ---------- Menge und Löschen ---------- */
[$f2, $k2] = testfirma('Groß', ['beginn' => '2026-01-01', 'ende' => '2026-12-31', 'gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'ist']);
$viele = ['iban' => '', 'quelle' => 'camt.053', 'staende' => [], 'vorgemerkt' => 0, 'fremd' => 0, 'umsaetze' => array_map(fn (int $i): array => ['tag' => date('Y-m-d', strtotime('2026-01-01') + ($i % 360) * 86400), 'betrag' => $i + 1, 'name' => 'Kunde ' . $i, 'iban' => '', 'zweck' => 'Nr. ' . $i], range(0, 14999))];
$start = microtime(true);
bankauszuege_einlesen($f2, $k2['1800'], [$viele], 'x');
$liste = umsaetze_laden($k2['1800'], 'offen', '', 50, 0);
$kontext = bank_kontext($f2, $k2['1800']);
foreach ($liste[0] as $eins) {
    umsatz_vorschlaege($kontext, $eins);
}
$dauer = microtime(true) - $start;
ok('15.000 Umsätze einlesen und anzeigen', [$liste[1], $dauer < 5 ?: round($dauer, 1)], [15000, true]);
firma_loeschen($f2);
ok('Firma samt Umsätzen löschen', array_map(fn (string $t): int => (int) buch_abfrage('SELECT COUNT(*) FROM ' . $t . ' WHERE firma = ?', [$f2])->fetchColumn(), ['umsaetze', 'bankdateien', 'bankkonten']), [0, 0, 0]);
ok('Prüfsummen stimmen', buchhaltung_nachrechnen(), []);
echo "Ende\n";
