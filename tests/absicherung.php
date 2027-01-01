<?php
declare(strict_types=1);

/* Was schiefgehen könnte, ohne dass es jemand merkt: doppelte Rechnungen, falsche Firma, alte Zahlen, die sich ändern. Aufruf durch buchhaltung.sh. */
require 'public/app/bootstrap.php';
require 'tests/buchhilfe.php';

const J25 = ['beginn' => '2025-01-01', 'ende' => '2025-12-31', 'gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
$salden = fn (int $firma): array => array_column(saldenliste($firma, '2025-01-01', '2025-01-01', '2025-12-31'), 'ende', 'nummer');
$lieferant = fn (int $firma, string $name, int $konto): int => lieferant_speichern($firma, null, ['name' => $name, 'anschrift' => '', 'ustid' => '', 'iban' => '', 'konto' => $konto, 'steuer' => 'V19']);
$kauf = fn (array $mehr = []): array => $mehr + ['konto' => '6300', 'geldkonto' => '2600', 'betrag' => 11900, 'steuer' => 'V19'];
$verkauf = fn (array $mehr = []): array => $mehr + ['konto' => '4000', 'geldkonto' => '1600', 'betrag' => 11900, 'steuer' => 'U19'];
$bedenken = fn (int $firma, int $id): array => array_column(buchung_bedenken($firma, buchung_laden($firma, $id)), 0);

/* ---------- Bank ---------- */
[$f, $k, , $buche] = testfirma('Bank', J25);
$l = $lieferant($f, 'Telekom', $k['6300']);
$buche('ausgabe', '2025-01-10', $kauf(['betrag' => 5950, 'belegnummer' => 'T-123456', 'name' => 'Telekom', 'lieferant' => $l]));
bankregel_speichern($f, null, ['bankkonto' => null, 'enthaelt' => 'telekom', 'betrag' => null, 'art' => 'ausgabe', 'konto' => $k['6300'], 'steuer' => '', 'text' => 'Telefon']);
$lies = fn (string $tag, int $betrag, string $zweck): array => bankauszuege_einlesen($f, $k['1800'], [['iban' => '', 'quelle' => 'test', 'umsaetze' => [['tag' => $tag, 'betrag' => $betrag, 'name' => 'Telekom', 'iban' => '', 'zweck' => $zweck]], 'staende' => [], 'vorgemerkt' => 0, 'fremd' => 0]], 'x');
$vorschlaege = fn (): array => array_map(fn (array $v): array => [strtok($v['schluessel'], '-'), $v['sicher']], umsatz_vorschlaege(bank_kontext($f, $k['1800']), umsaetze_laden($k['1800'], 'offen', '', 10, 0)[0][0]));
$lies('2025-01-20', -5950, 'Januar');
ok('offene Rechnung geht vor Regel', array_slice($vorschlaege(), 0, 2), [['posten', true], ['regel', false]]);
umsaetze_sichere_buchen($f, $k['1800'], PHP_INT_MAX);
array_map(fn (array $entwurf) => buchung_festschreiben($f, $entwurf['id']), buchentwuerfe($f));
ok('Ausgabe nur einmal, nichts mehr offen', [$salden($f)[6300], $salden($f)[2600] ?? 0], [5000, 0]);
$lies('2025-02-20', -5950, 'Februar');
ok('ohne offene Rechnung gilt die Regel wieder', $vorschlaege()[0], ['regel', true]);
foreach (['1801' => 'Sparkasse Köln', '1802' => 'Raiffeisenkasse', '1803' => 'Barkasse Laden'] as $nummer => $name) {
    buchkonto_speichern($f, null, ['nummer' => (string) $nummer, 'name' => $name, 'rolle' => 'geld'] + array_diff_key(buchkonto_laden($f, $k['1800']), ['id' => 1]));
}
ok('Sparkasse ist ein Bankkonto, Barkasse nicht', array_values(array_intersect(array_column(bankkonten($f), 'nummer'), ['1700', '1801', '1802', '1803'])), ['1801', '1802']);

/* ---------- Doppelte Rechnungen ---------- */
[$f, $k, , $buche] = testfirma('Doppelt', J25);
$l = $lieferant($f, 'Müller', $k['6300']);
$erste = $buche('ausgabe', '2025-01-10', $kauf(['belegnummer' => 'RE-7', 'name' => 'Müller', 'lieferant' => $l]));
$zahl = fn (array $angaben, string $art = 'ausgabe'): int => count(doppelte_rechnungen($f, buchung_laden($f, $buche($art, '2025-02-10', $angaben, false))));
ok('andere Schreibweise ist dieselbe Nummer', array_map(belegnummer_schlicht(...), ['RE-7', 're 7', 'RE/7', 'ohne', '']), ['RE7', 'RE7', 'RE7', '', '']);
ok('anderer Lieferant ist nicht doppelt', $zahl($kauf(['belegnummer' => 'RE-7', 'name' => 'Schulz', 'lieferant' => $lieferant($f, 'Schulz', $k['6300'])])), 0);
ok('derselbe Lieferant mit anderer Schreibweise', $zahl($kauf(['belegnummer' => 're 7', 'name' => 'Müller', 'lieferant' => $l])), 1);
$verkauft = $buche('einnahme', '2025-01-10', $verkauf(['belegnummer' => '2025-1', 'name' => 'Anna']));
ok('eigene Rechnungsnummer gibt es nur einmal', $zahl($verkauf(['belegnummer' => '2025/1', 'name' => 'Bert', 'betrag' => 500]), 'einnahme'), 1);
buchung_stornieren($f, $verkauft);
ok('storniert zählt nicht', $zahl($verkauf(['belegnummer' => '2025-1', 'name' => 'Anna']), 'einnahme'), 1);

/* ---------- Übernahme ---------- */
[$f, $k, , $buche] = testfirma('Nummern', J25);
$eigene = $buche('einnahme', '2025-01-10', $verkauf(['belegnummer' => '7', 'name' => 'Richtig']));
ok('eine Rechnung mit der Nummer und dem Betrag', uebernahme_posten($f, '7', 11900)['buchung'], $eigene);
ok('anderer Betrag wird nicht geraten', is_string(uebernahme_posten($f, '7', 5000)), true);
$buche('einnahme', '2025-01-11', $verkauf(['belegnummer' => '7', 'name' => 'Anderer']));
ok('zwei mit derselben Nummer werden nicht geraten', is_string(uebernahme_posten($f, '7', 11900)), true);
uebernahme_merken($f, 'rechnung:7', $eigene);
ok('die selbst übernommene ist es sicher', uebernahme_posten($f, '7', 11900)['name'], 'Richtig');
ok('unbekannte Nummer', uebernahme_posten($f, '8', 11900), null);

/* ---------- Empfänger einer E-Rechnung ---------- */
$gmbh = testfirma('Sonnenschein Garten GmbH', J25)[0];
$andere = testfirma('Berg Verwaltung GmbH', J25)[0];
ok('Empfänger lesen', [
    erechnung_auswerten('<Invoice><ID>1</ID><AccountingSupplierParty><Party/></AccountingSupplierParty><LegalMonetaryTotal><TaxInclusiveAmount>1</TaxInclusiveAmount></LegalMonetaryTotal><AccountingCustomerParty><Party><PartyName><Name>Kurz</Name></PartyName><PartyLegalEntity><RegistrationName>Berg GmbH</RegistrationName></PartyLegalEntity></Party></AccountingCustomerParty></Invoice>')['an'],
    erechnung_auswerten('<CrossIndustryInvoice><ExchangedDocument><ID>1</ID></ExchangedDocument><SupplyChainTradeTransaction><ApplicableHeaderTradeSettlement><SpecifiedTradeSettlementHeaderMonetarySummation><GrandTotalAmount>1</GrandTotalAmount></SpecifiedTradeSettlementHeaderMonetarySummation></ApplicableHeaderTradeSettlement><ApplicableHeaderTradeAgreement><SellerTradeParty/><BuyerTradeParty><Name>Garten GmbH</Name></BuyerTradeParty></ApplicableHeaderTradeAgreement></SupplyChainTradeTransaction></CrossIndustryInvoice>')['an'],
], ['Berg GmbH', 'Garten GmbH']);
$an = fn (int $firma, ?array $daten): string => (string) beleg_empfaenger_problem($firma, $daten);
ok('richtig adressiert oder unbekannt', [$an($gmbh, ['an' => 'SONNENSCHEIN Garten']), $an($gmbh, ['an' => '']), $an($gmbh, []), $an($gmbh, null)], ['', '', '', '']);
ok('gehört zur anderen Firma', str_contains($an($gmbh, ['an' => 'Berg Verwaltung GmbH']), 'Gehört sie zu „Berg Verwaltung GmbH“?'), true);
ok('gehört zu keiner Firma', str_contains($an($gmbh, ['an' => 'Fremd AG']), 'Gehört sie wirklich hierher?'), true);

/* ---------- Alte Zahlen ändern sich nicht ---------- */
[$f, $k, $s, $buche] = testfirma('Wechsel', ['umsatzsteuer' => 'klein'] + J25);
$alt = $buche('einnahme', '2025-03-10', ['konto' => '4200', 'geldkonto' => '1800', 'betrag' => 10000, 'steuer' => 'U0']);
$jahr = fn (): array => current(buchjahre($f));
$neu = ['gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
$vorher = euer_berechnen($f, $jahr())['felder'];
ok('Umsatzsteuer nicht rückwirkend', [meldung(fn () => jahr_aendern($f, $jahr(), $neu)), $jahr()['umsatzsteuer']], ['In diesem Zeitraum ist schon fest gebucht oder ein Monat gesperrt. Die Umsatzsteuer lässt sich erst ab ' . tag_text('2025-04-01') . ' ändern.', 'klein']);
jahr_aendern($f, $jahr(), $neu, '2025-04-01');
ok('ab April gilt das Neue, davor das Alte', array_map(fn (string $tag): string => buchmonat_zum_tag($f, $tag)['umsatzsteuer'], ['2025-01-01', '2025-03-31', '2025-04-01', '2025-12-31']), ['klein', 'klein', 'normal', 'normal']);
ok('alte Einnahmen bleiben in ihrer Zeile', euer_berechnen($f, $jahr())['felder'], $vorher);
$buche('einnahme', '2025-04-10', ['konto' => '4000', 'geldkonto' => '1800', 'betrag' => 11900, 'steuer' => 'U19']);
ok('neue Einnahmen kommen in die andere', euer_berechnen($f, $jahr())['felder'], $vorher + ['112' => 10000, '140' => 1900]);
ok('DATEV rechnet dann nicht selbst', [jahr_steuer_gemischt($jahr()), datev_rechnet_steuer(['steuer' => 'schluessel'], $jahr())], [true, false]);
monat_sperren($f, current(array_filter(buchmonate($f), fn (array $m): bool => $m['beginn'] === '2025-01-01'))['id']);
buchung_stornieren($f, $alt);
ok('nach dem Storno zählt nur noch, was gilt', jahr_steuer_frei_ab($jahr()), '2025-05-01');
$konto = buchkonto_laden($f, $k['1800']);
$pruefe = fn (array $anders, array $konto): array => array_keys(buchkonto_pruefen($f, $anders + $konto, $konto)[1]);
ok('benutztes Konto behält Verwendung und Kategorie', [$pruefe(['rolle' => ''], $konto), $pruefe(['name' => 'Neuer Name'], $konto), $pruefe(['kategorie' => 'Rechnungsabgrenzung'], $konto)], [['rolle'], [], ['kategorie']]);
$ausgaben = buchkonto_laden($f, $k['6300']);
$buche('ausgabe', '2025-05-10', $kauf());
ok('bei Ausgaben ordnet die Kategorie nur die Anzeige', $pruefe(['kategorie' => 'Personal'], $ausgaben), []);
ok('Zeile ist frei, solange das Jahr offen ist', $pruefe(['feld' => '151'], $ausgaben), []);
foreach (buchmonate($f) as $monat) {
    $monat['gesperrt'] || monat_sperren($f, $monat['id']);
}
jahr_abschliessen($f, $jahr(), array_keys(ABSCHLUSS_FRAGEN));
ok('nach dem Abschluss nicht mehr', [$pruefe(['feld' => '151'], $ausgaben), $pruefe(['kategorie' => 'Personal'], $ausgaben)], [['feld'], ['kategorie']]);

/* ---------- Skonto auf eine Anschaffung ---------- */
[$f, $k, , $buche, $zahle] = testfirma('Anlage', J25);
$einrichtung = current(array_filter(buchkonten($f), fn (array $eines): bool => $eines['rolle'] === 'anlage' && $eines['feld'] !== '131'))['nummer'];
$r = $buche('ausgabe', '2025-01-10', $kauf(['konto' => (string) $einrichtung, 'betrag' => 1190000]));
foreach (['Eins' => '6000', 'Zwei' => '4000'] as $name => $preis) {
    [$werte, $fehler] = anlage_pruefen($f, ['name' => $name, 'datum' => '2025-01-10', 'kosten' => $preis, 'methode' => 'linear', 'jahre' => '1', 'satz' => ''], null, current(anlagen_fehlend($f)));
    $fehler ? ok('Anschaffung', $fehler, []) : anlage_speichern($f, null, $werte);
}
$jahr = current(buchjahre($f));
$zahle($r, '2025-01-20', 1166200, 23800);
ok('Skonto mindert beide Anschaffungen anteilig', array_column(anlagen_jahr($f, $jahr), 'zugang'), [588000, 392000]);
abschreibungen_anlegen($f, $jahr);
array_map(fn (array $entwurf) => buchung_festschreiben($f, $entwurf['id']), buchentwuerfe($f));
ok('Konto ist danach genau leer', [$salden($f)[$einrichtung], array_column(anlagen_jahr($f, $jahr), 'ende')], [0, [0, 0]]);
$r = $buche('ausgabe', '2025-02-10', $kauf(['konto' => (string) $einrichtung, 'betrag' => 59500]));
[$werte] = anlage_pruefen($f, ['name' => 'Drei', 'datum' => '2025-02-10', 'kosten' => '500', 'methode' => 'sofort', 'jahre' => '', 'satz' => ''], null, current(anlagen_fehlend($f)));
anlage_speichern($f, null, $werte);
abschreibungen_anlegen($f, $jahr);
array_map(fn (array $entwurf) => buchung_festschreiben($f, $entwurf['id']), buchentwuerfe($f));
$punkt = fn (): bool => current(array_filter(abschluss_punkte($f, $jahr), fn (array $eintrag): bool => $eintrag['name'] === 'Buchwerte'))['gut'];
$davor = $punkt();
$zahle($r, '2025-03-01', 58310, 1190);
ok('zu viel abgeschrieben fällt beim Abschluss auf', [$davor, $punkt()], [true, false]);

/* ---------- Vor dem Festschreiben ---------- */
[$f, $k, , $buche] = testfirma('Fest', J25);
$id = $buche('einnahme', '2025-01-10', $verkauf(), false);
$gesehen = entwurf_pruefsumme(buchung_laden($f, $id));
ok('Übersicht und Buchung kennen dieselbe Prüfsumme', entwurf_pruefsumme(buchentwuerfe($f)[0]), $gesehen);
$eingabe = buchung_laden($f, $id)['eingabe'];
buchung_speichern($f, $id, ['betrag' => 99900] + $eingabe + ['datum' => '2025-01-10', 'belegdatum' => '2025-01-10', 'belegnummer' => '', 'text' => 'x'], 'anders');
ok('inzwischen geändert wird nicht fest', [meldung(fn () => buchung_festschreiben($f, $id, $gesehen)), buchung_laden($f, $id)['status']], ['Dieser Entwurf wurde inzwischen geändert. Sieh ihn dir noch einmal an.', 'entwurf']);
buchung_festschreiben($f, $id, entwurf_pruefsumme(buchung_laden($f, $id)));
ok('was man gesehen hat schon', buchung_laden($f, $id)['status'], 'fest');
ok('gewöhnliche Buchung ohne Rückfrage', $bedenken($f, $buche('einnahme', '2025-01-11', $verkauf(), false)), []);
$id = $buche('einnahme', '2025-01-11', $verkauf(), false);
buchung_speichern($f, $id, ['belegdatum' => '2015-01-11'] + buchung_laden($f, $id)['eingabe'] + ['datum' => '2025-01-11', 'belegnummer' => '', 'text' => 'x'], 'alt');
ok('Belegdatum vor Jahren', count($bedenken($f, $id)), 1);
$j = (int) date('Y') + 1;
[$f, , , $buche] = testfirma('Zukunft', ['beginn' => "$j-01-01", 'ende' => "$j-12-31"] + J25);
ok('Datum in der Zukunft', $bedenken($f, $buche('einnahme', "$j-12-31", $verkauf(), false)), ['Das Datum liegt in der Zukunft: ' . tag_text("$j-12-31") . '.']);
echo "Ende\n";
