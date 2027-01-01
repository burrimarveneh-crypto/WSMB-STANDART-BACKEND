<?php
declare(strict_types=1);

/* Offene Rechnungen, Istversteuerung, Belege, E-Rechnungen. Aufruf durch belege.sh. Alle erwarteten Beträge sind von Hand gerechnet. */
require 'public/app/bootstrap.php';
require 'tests/buchhilfe.php';

$jahr = ['beginn' => '2025-01-01', 'ende' => '2025-12-31', 'gewinn' => 'bilanz', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
[$firma, $k, $s, $buche, $zahle] = testfirma('Soll', $jahr);
/** Zeilen einer Buchung: [[Konto, Soll, Haben], …] */
$zeilen = fn (int $id): array => array_map(fn (array $z): array => [$z['konto_nummer'], $z['soll'], $z['haben']], buchung_laden(buch_abfrage('SELECT firma FROM buchungen WHERE id = ?', [$id])->fetchColumn(), $id)['zeilen']);
$offen = fn (int $rechnung): int => posten_zu_buchung($rechnung)['offen'];
$salden = fn (int $firma): array => array_filter(array_column(saldenliste($firma, '2025-01-01', '2025-01-01', '2025-12-31'), 'ende', 'nummer'));

/* Zahlungen */
$r = $buche('einnahme', '2025-01-10', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 11900, 'steuer' => 'U19', 'name' => 'Muster', 'faellig' => '2025-01-20']);
$p = posten_zu_buchung($r);
ok('Rechnung steht offen', [$p['art'], $p['name'], $p['faellig'], $p['offen']], ['forderung', 'Muster', '2025-01-20', 11900]);
$z1 = $zahle($r, '2025-01-15', 5000);
ok('Teilzahlung', [$offen($r), $zeilen($z1)], [6900, [['1800', 5000, 0], ['1600', 0, 5000]]]);
$z2 = $zahle($r, '2025-01-18', 6543, 357);
ok('Rest mit 3 % Skonto mindert Einnahme und Steuer', [$offen($r), $zeilen($z2)], [0, [['1800', 6543, 0], ['4000', 300, 0], ['3500', 57, 0], ['1600', 0, 6900]]]);
$a = $buche('ausgabe', '2025-02-01', ['konto' => '6300', 'geldkonto' => '2600', 'betrag' => 23800, 'steuer' => 'V19']);
ok('Skonto beim Einkauf', $zeilen($zahle($a, '2025-02-05', 23324, 476)), [['1800', 0, 23324], ['6300', 0, 400], ['3100', 0, 76], ['2600', 23800, 0]]);
$r2 = $buche('einnahme', '2025-03-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 11900, 'steuer' => 'U19']);
$zahle($r2, '2025-03-02', 12000);
ok('Überzahlung, zu viel zurück, richtig zurück', [$offen($r2), $zahle($r2, '2025-03-03', 12001, 0, true), is_int($zahle($r2, '2025-03-03', 100, 0, true)), $offen($r2)],
    [-100, ['betrag' => 'Zurückzahlen lässt sich höchstens, was vorher bezahlt wurde: 120,00 €.'], true, 0]);
ok('Abzug höher als die Rechnung', $zahle($r2, '2025-03-04', 0, 11901), ['abzug' => 'Der Abzug ist höher als die Rechnung.']);
$r3 = $buche('einnahme', '2025-04-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 1001, 'steuer' => 'U19']);
$teile = [$zahle($r3, '2025-04-02', 0, 333), $zahle($r3, '2025-04-03', 0, 333), $zahle($r3, '2025-04-04', 0, 335)];
$summe = ['4000' => 0, '3500' => 0];
foreach ($teile as $teil) {
    foreach ($zeilen($teil) as [$konto, $soll]) {
        isset($summe[$konto]) ? $summe[$konto] += $soll : null;
    }
}
// 10,01 € brutto: Steuer 1,60, netto 8,41.
ok('Abzüge in drei Teilen heben Einnahme und Steuer genau auf', [$offen($r3), $summe], [0, ['4000' => 841, '3500' => 160]]);

/* Reihenfolge und Storno */
$r4 = $buche('einnahme', '2025-05-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 11900, 'steuer' => 'U19'], false);
$z4 = $zahle($r4, '2025-05-02', 11900, 0, false, false);
ok('Entwürfe zählen als bezahlt, fest nur der Reihe nach', [$offen($r4), str_starts_with(meldung(fn () => buchung_festschreiben($firma, $z4)), 'Schreibe zuerst die Rechnung dazu fest'), meldung(fn () => buchung_verwerfen($firma, $r4))],
    [0, true, 'Zu dieser Rechnung ist schon eine Zahlung eingetragen. Verwirf zuerst die Zahlung.']);
buchung_festschreiben($firma, $r4);
buchung_festschreiben($firma, $z4);
ok('bezahlte Rechnung erst nach der Zahlung stornieren', meldung(fn () => buchung_stornieren($firma, $r4)), 'Zu dieser Rechnung ist eine Zahlung oder ein Abzug gebucht. Storniere zuerst das.');
buchung_stornieren($firma, $z4);
$danach = $offen($r4);
buchung_stornieren($firma, $r4);
ok('Zahlung storniert: wieder offen, Rechnung storniert: weg', [$danach, posten_zu_buchung($r4)], [11900, null]);
ok('Umbuchung auf offene Rechnungen geht nicht', $buche('umbuchung', '2025-05-05', ['von' => '1600', 'nach' => '1800', 'betrag' => 100]), ['von' => 'Zahlungen zu einer Rechnung trägst du unter „Offen“ bei der Rechnung ein.']);
$g = $buche('fach', '2025-06-01', ['zeilen' => [['4000', 1190, 0, 'U19'], ['1600', 0, 1190, '']]]);
ok('Gutschrift an einen Kunden auszahlen', [$offen($g), $zeilen($zahle($g, '2025-06-02', 1190, 0, true)), $offen($g)], [-1190, [['1800', 0, 1190], ['1600', 1190, 0]], 0]);
$liste = posten_summen($firma, 'forderung');
ok('Konto für Forderungen und Liste stimmen überein', [$salden($firma)['1600'] ?? 0, $salden($firma)['2600'] ?? 0, $liste['offen']], [0, 0, 0]);

/* Istversteuerung: 119,00 mit 19 % und 107,00 mit 7 % */
[$ist, $ki, $si, $bi, $zi] = testfirma('Ist', ['gewinn' => 'euer', 'versteuerung' => 'ist'] + $jahr);
$r = $bi('fach', '2025-01-10', ['zeilen' => [['1600', 22600, 0, ''], ['4000', 0, 11900, 'U19'], ['4100', 0, 10700, 'U7']]]);
ok('Steuer wartet auf die Zahlung', [$salden($ist)['3600'], $salden($ist)['3500'] ?? 0], [-2600, 0]);
$zi($r, '2025-01-20', 11300);
ok('halb bezahlt, halbe Steuer fällig', [$salden($ist)['3600'], $salden($ist)['3500'], $salden($ist)['3510']], [-1300, -950, -350]);
$rest = $zi($r, '2025-01-25', 10848, 452);
ok('Rest mit 2 % Skonto', [$salden($ist), $offen($r)], [[1800 => 22148, 3500 => -1862, 3510 => -686, 4000 => -9800, 4100 => -9800], 0]);
$zi($r, '2025-02-01', 10848, 0, true);
ok('Rückzahlung nimmt die Steuer zurück', [$salden($ist)['3500'], $salden($ist)['3510'], $salden($ist)['3600'], $offen($r)], [-950, -350, -1248, 10848]);
$bar = $bi('einnahme', '2025-02-10', ['konto' => '4000', 'geldkonto' => '1800', 'betrag' => 11900, 'steuer' => 'U19']);
ok('sofort bezahlt: Steuer sofort fällig', $zeilen($bar), [['1800', 11900, 0], ['4000', 0, 10000], ['3500', 0, 1900]]);
$drittel = $bi('einnahme', '2025-03-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 1000, 'steuer' => 'U19']);
foreach ([333, 333, 334] as $i => $cent) {
    $zi($drittel, '2025-03-0' . ($i + 2), $cent);
}
// 10,00 € enthalten 1,60 Steuer, davor stehen 9,50 + 19,00 auf dem Konto.
ok('drei Teilzahlungen, kein Cent bleibt auf dem Wartekonto', [$salden($ist)['3600'], $salden($ist)['3500']], [-1248, -950 - 1900 - 160]);
$fall = 0;
mt_srand(7);
for ($i = 0; $i < 60; $i++) {
    $brutto = mt_rand(3, 99999);
    $r = $bi('einnahme', '2025-04-01', ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => $brutto, 'steuer' => 'U19']);
    $vorher = $salden($ist)['3500'];
    $skonto = mt_rand(0, intdiv($brutto, 3));
    $erst = mt_rand(1, $brutto - $skonto - 1);
    $zi($r, '2025-04-02', $erst);
    $zi($r, '2025-04-03', $brutto - $skonto - $erst, $skonto);
    $fall += abs($vorher - $salden($ist)['3500'] - ($brutto - $skonto) * 19 / 119) > 1.0001 || $salden($ist)['3600'] !== -1248 || $offen($r) !== 0 ? 1 : 0;
}
ok('60 zufällige Fälle: Steuer passt zum gezahlten Geld, Wartekonto leer', $fall, 0);
ok('Prüfsummen stimmen', buchhaltung_nachrechnen(), []);

/* E-Rechnungen */
$ubl = fn (string $art, string $brutto, string $steuern): string => '<?xml version="1.0" encoding="UTF-8"?><' . $art . ' xmlns="urn:oasis:names:specification:ubl:schema:xsd:' . $art . '-2" xmlns:c="urn:c" xmlns:b="urn:b"><b:ID>R-77</b:ID><b:IssueDate>2025-03-04</b:IssueDate><b:DueDate>2025-03-24</b:DueDate>
    <b:DocumentCurrencyCode>EUR</b:DocumentCurrencyCode><c:AccountingSupplierParty><c:Party><c:PartyName><b:Name>Kurz</b:Name></c:PartyName><c:PostalAddress><b:StreetName>Ring 3</b:StreetName><b:CityName>Köln</b:CityName><b:PostalZone>50667</b:PostalZone><c:Country><b:IdentificationCode>DE</b:IdentificationCode></c:Country></c:PostalAddress>
    <c:PartyTaxScheme><b:CompanyID>DE 123456789</b:CompanyID><c:TaxScheme><b:ID>VAT</b:ID></c:TaxScheme></c:PartyTaxScheme><c:PartyLegalEntity><b:RegistrationName>Papier &amp; Söhne</b:RegistrationName></c:PartyLegalEntity></c:Party></c:AccountingSupplierParty>
    <c:PaymentMeans><c:PayeeFinancialAccount><b:ID>DE89370400440532013000</b:ID></c:PayeeFinancialAccount></c:PaymentMeans><c:TaxTotal>' . $steuern . '</c:TaxTotal><c:LegalMonetaryTotal><b:TaxInclusiveAmount currencyID="EUR">' . $brutto . '</b:TaxInclusiveAmount></c:LegalMonetaryTotal></' . $art . '>';
$teil = fn (string $kategorie, string $satz, string $netto, string $steuer): string => "<c:TaxSubtotal><b:TaxableAmount>$netto</b:TaxableAmount><b:TaxAmount>$steuer</b:TaxAmount><c:TaxCategory><b:ID>$kategorie</b:ID><b:Percent>$satz</b:Percent></c:TaxCategory></c:TaxSubtotal>";
$einfach = $ubl('Invoice', '119.00', $teil('S', '19', '100.00', '19.00'));
$gelesen = erechnung_auswerten($einfach);
ksort($gelesen);
ok('XRechnung lesen', $gelesen, ['an' => '', 'anschrift' => 'Ring 3, 50667 Köln', 'brutto' => 11900, 'datum' => '2025-03-04', 'faellig' => '2025-03-24', 'gutschrift' => false, 'iban' => 'DE89370400440532013000', 'name' => 'Papier & Söhne', 'nummer' => 'R-77',
    'steuern' => [['S', 1900, 10000, 1900]], 'ustid' => 'DE123456789', 'waehrung' => 'EUR']);
$cii = '<r:CrossIndustryInvoice xmlns:r="urn:r" xmlns:a="urn:a" xmlns:u="urn:u"><r:ExchangedDocument><a:ID>Z-1</a:ID><a:TypeCode>380</a:TypeCode><a:IssueDateTime><u:DateTimeString format="102">20250405</u:DateTimeString></a:IssueDateTime></r:ExchangedDocument><r:SupplyChainTradeTransaction><a:ApplicableHeaderTradeAgreement><a:SellerTradeParty><a:Name>Netz AG</a:Name><a:SpecifiedTaxRegistration><a:ID schemeID="FC">11/22</a:ID></a:SpecifiedTaxRegistration><a:SpecifiedTaxRegistration><a:ID schemeID="VA">DE999999999</a:ID></a:SpecifiedTaxRegistration></a:SellerTradeParty></a:ApplicableHeaderTradeAgreement>
    <a:ApplicableHeaderTradeSettlement><a:InvoiceCurrencyCode>EUR</a:InvoiceCurrencyCode><a:ApplicableTradeTax><a:CalculatedAmount>7.00</a:CalculatedAmount><a:BasisAmount>100.00</a:BasisAmount><a:CategoryCode>S</a:CategoryCode><a:RateApplicablePercent>7.00</a:RateApplicablePercent></a:ApplicableTradeTax><a:SpecifiedTradeSettlementHeaderMonetarySummation><a:GrandTotalAmount>107.00</a:GrandTotalAmount></a:SpecifiedTradeSettlementHeaderMonetarySummation></a:ApplicableHeaderTradeSettlement></r:SupplyChainTradeTransaction></r:CrossIndustryInvoice>';
$ordner = getenv('WSMB_DATEN');
$pdf = fn (string $strom): string => "%PDF-1.7\n1 0 obj\n<</Filter/FlateDecode>>\nstream\n" . gzcompress('nur Text') . "\nendstream\nendobj\n2 0 obj\n<<>>\nstream\r\n" . $strom . "\nendstream\nendobj\n%%EOF";
file_put_contents("$ordner/zug.pdf", $pdf((string) gzcompress($cii)));
file_put_contents("$ordner/roh.pdf", $pdf($cii));
file_put_contents("$ordner/ohne.pdf", $pdf('x'));
$zug = erechnung_lesen("$ordner/zug.pdf", 'pdf');
ok('ZUGFeRD im PDF, gepackt und ungepackt', [$zug['name'], $zug['ustid'], $zug['datum'], $zug['brutto'], $zug['steuern'], erechnung_lesen("$ordner/roh.pdf", 'pdf') === $zug, erechnung_lesen("$ordner/ohne.pdf", 'pdf')],
    ['Netz AG', 'DE999999999', '2025-04-05', 10700, [['S', 700, 10000, 700]], true, null]);
file_put_contents("$ordner/geheim.txt", 'GEHEIM');
$fremd = str_replace(['?>', 'R-77'], ['?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///' . $ordner . '/geheim.txt">]>', '&e;'], $einfach);
ok('Angriffe und Unfug werden nicht gelesen', array_map(erechnung_auswerten(...), [$fremd, mb_convert_encoding(str_replace('UTF-8', 'UTF-16', $fremd), 'UTF-16LE', 'UTF-8'), '<html/>', '', '<Invoice/>', str_replace('119.00', '1e9', $einfach), str_replace('</', '<', $einfach)]), array_fill(0, 7, null));

/* Belege */
$aufnehmen = function (string $name, string $inhalt, int $f) use ($ordner): array {
    file_put_contents("$ordner/$name", $inhalt);
    return beleg_aufnehmen($f, "$ordner/$name", $name, copy(...));
};
[$beleg] = $aufnehmen('rechnung.xml', $einfach, $firma);
ok('dieselbe Datei nur einmal, je Firma', [$aufnehmen('anders.xml', $einfach, $firma), $aufnehmen('x.xml', $einfach, $ist)[1]], [[$beleg, true], false]);
$vorschlag = beleg_vorschlag($firma, beleg_laden($firma, $beleg));
ok('Vorschlag aus der E-Rechnung', [$vorschlag['datum'], $vorschlag['belegnummer'], $vorschlag['betrag'], $vorschlag['steuer'], $vorschlag['faellig'], $vorschlag['name'], isset($vorschlag['zeilen'])],
    ['2025-03-04', 'R-77', 11900, $s['V19'], '2025-03-24', 'Papier & Söhne', false]);
$l = lieferant_speichern($firma, null, ['name' => 'Papier', 'ustid' => 'DE123456789', 'konto' => $k['6300']]);
[$zwei] = $aufnehmen('zwei.xml', $ubl('Invoice', '226.00', $teil('S', '19', '100.00', '19.00') . $teil('S', '7', '100.00', '7.00')), $firma);
$vorschlag = beleg_vorschlag($firma, beleg_laden($firma, $zwei));
[$id, $fehler] = buchung_speichern($firma, null, ['art' => 'fach', 'belegdatum' => $vorschlag['datum'], 'lieferant' => $l, 'zeilen' => array_map(fn (array $z): array => $z + ['soll' => 0, 'haben' => 0], $vorschlag['zeilen'])] + $vorschlag, 'zwei');
ok('zwei Steuersätze ergeben eine fertige Fachbuchung', [$vorschlag['name'], $fehler, $zeilen($id), $offen($id)], ['Papier', [], [['6300', 10000, 0], ['3100', 1900, 0], ['6300', 10000, 0], ['3110', 700, 0], ['2600', 0, 22600]], 22600]);
[$gut] = $aufnehmen('gut.xml', $ubl('CreditNote', '119.00', $teil('S', '19', '100.00', '19.00')), $firma);
$vorschlag = beleg_vorschlag($firma, beleg_laden($firma, $gut));
[$idg] = buchung_speichern($firma, null, ['art' => 'fach', 'belegdatum' => $vorschlag['datum'], 'zeilen' => array_map(fn (array $z): array => $z + ['soll' => 0, 'haben' => 0], $vorschlag['zeilen'])] + $vorschlag, 'gut');
ok('Gutschrift dreht alles um', [$zeilen($idg), $offen($idg)], [[['6300', 0, 10000], ['3100', 0, 1900], ['2600', 11900, 0]], -11900]);
belege_zuordnen($firma, [$zwei], $id);
[$doppelt] = buchung_speichern($firma, null, ['art' => 'ausgabe', 'datum' => '2025-03-05', 'belegdatum' => '2025-03-05', 'belegnummer' => 'R-77', 'text' => 'Noch mal', 'lieferant' => $l, 'konto' => $k['6300'], 'geldkonto' => $k['1800'], 'betrag' => 100, 'steuer' => $s['V0']], 'doppelt');
ok('dieselbe Rechnungsnummer fällt auf', array_column(doppelte_rechnungen($firma, buchung_laden($firma, $doppelt)), 'id'), [$id]);
ok('Beleg am Entwurf', [meldung(fn () => beleg_loeschen($firma, $zwei)), meldung(fn () => belege_zuordnen($ist, [$zwei], $id))], ['Der Beleg gehört zu einem Entwurf. Entferne ihn dort zuerst.', 'Diese Buchung gibt es nicht mehr.']);
buchung_festschreiben($firma, $id);
ok('Beleg an fester Buchung bleibt', [meldung(fn () => beleg_loeschen($firma, $zwei)), meldung(fn () => beleg_loesen($firma, $zwei, $id)), meldung(fn () => buch_db()->exec("DELETE FROM belegzuordnung WHERE beleg = $zwei")), meldung(fn () => buch_db()->exec("UPDATE belege SET pruefsumme = 'x' WHERE id = $zwei"))],
    ['Der Beleg gehört zu einer festen Buchung und muss aufbewahrt werden.', 'Der Beleg gehört zu einer festen Buchung.', 'Datenbank', 'Datenbank']);
$sicherung = buchsicherung_anlegen(buch_db(), 'taeglich');
$ablage = beleg_laden($firma, $beleg)['ablage'];
beleg_loeschen($firma, $beleg);
$weg = is_file(belege_ordner() . '/' . $ablage);
belege_aufraeumen();
buchsicherung_zurueckspielen($sicherung, 'test@example.com');
ok('gelöschter Beleg kommt mit der Sicherung zurück', [$weg, is_file(belege_ordner() . '/' . $ablage), belege_pruefen(true)], [false, true, []]);
file_put_contents(belege_ordner() . '/' . $ablage, 'x', FILE_APPEND);
unlink(belege_ordner() . '/' . beleg_laden($firma, $zwei)['ablage']);
ok('veränderter und fehlender Beleg fallen auf', belege_pruefen(true), ['Soll: Der Beleg ' . $beleg . ' wurde verändert.', 'Soll: Der Beleg ' . $zwei . ' fehlt im Speicher.']);
lieferant_loeschen($firma, lieferant_laden($firma, $l));
ok('Lieferant gelöscht, Buchung und offene Rechnung bleiben', [posten_zu_buchung($id)['name'], posten_zu_buchung($id)['lieferant']], ['Papier', null]);
echo "Ende\n";
