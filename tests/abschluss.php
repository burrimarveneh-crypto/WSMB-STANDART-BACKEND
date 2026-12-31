<?php
declare(strict_types=1);

/* Bilanz und Jahresabschluss über zwei Beispieljahre, die Sollwerte sind von Hand gerechnet. Aufruf über abschluss.sh. */
require __DIR__ . '/../public/app/bootstrap.php';
require __DIR__ . '/../public/app/pdf.php';
require __DIR__ . '/buchhilfe.php';

const J24 = ['beginn' => '2024-01-01', 'ende' => '2024-12-31', 'gewinn' => 'bilanz', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
$ein = fn (string $konto, int $cent, string $steuer, string $geld = '1800'): array => ['konto' => $konto, 'geldkonto' => $geld, 'betrag' => $cent, 'steuer' => $steuer];
$um = fn (string $von, string $nach, int $cent): array => ['von' => $von, 'nach' => $nach, 'betrag' => $cent];
$sperren = function (int $firma, string $bis): void {
    foreach (buchmonate($firma) as $id => $monat) {
        if (!$monat['gesperrt'] && $monat['ende'] <= $bis) {
            monat_sperren($firma, $id);
        }
    }
};
$jahr_von = fn (int $firma, string $beginn): array => current(array_filter(buchjahre($firma), fn (array $jahr): bool => $jahr['beginn'] === $beginn));
$zeilen = function (int $firma, array $jahr, string $feld = 'betrag'): array {
    $liste = [];
    foreach (bilanz_berechnen($firma, $jahr)['zeilen'] as $zeile) {
        $liste[$zeile['seite'][0] . ' ' . ($zeile['konto'] ? $zeile['nummer'] : $zeile['name'])] = $zeile[$feld];
    }
    return $liste;
};
$alles = array_keys(ABSCHLUSS_FRAGEN);
$fehlt = fn (int $firma, array $jahr): array => array_column(array_filter(abschluss_punkte($firma, $jahr), fn (array $punkt): bool => !$punkt['gut']), 'name');

/* ---------- Erstes Jahr mit Bilanz ---------- */
[$firma, $k, , $buche, $zahle] = testfirma('Bilanz', J24);
$buche('umbuchung', '2024-01-01', $um('2000', '1800', 1000000));
$rechnung = $buche('einnahme', '2024-03-01', $ein('4000', 595000, 'U19', '1600'));
$zahle($rechnung, '2024-04-01', 238000);
$buche('ausgabe', '2024-05-01', $ein('5000', 119000, 'V19', '2600'));
$buche('ausgabe', '2024-06-01', $ein('6000', 120000, 'V0'));
$buche('ausgabe', '2024-07-01', $ein('1400', 357000, 'V19'));
$buche('umbuchung', '2024-08-01', $um('1800', '2100', 80000));
$buche('ausgabe', '2024-09-01', $ein('6300', 5000, 'V0', '2200'));
$buche('fach', '2024-12-31', ['zeilen' => [['6500', 30000, 0, ''], ['1400', 0, 30000, '']]]);
$buche('umbuchung', '2024-12-31', $um('5000', '1500', 25000));
$buche('umbuchung', '2024-12-31', $um('2400', '6350', 40000));
$buche('umbuchung', '2024-12-31', $um('6000', '1950', 10000));
$j24 = $jahr_von($firma, '2024-01-01');
// Bank: 10.000 + 2.380 - 1.200 - 3.570 - 800. Steuer: 950 - 190 - 570. Gewinn: 5.000 - 1.000 + 250 - 1.200 + 100 - 50 - 300 - 400.
$soll = ['a 1400' => 270000, 'a 1500' => 25000, 'a 1600' => 357000, 'a 1800' => 681000, 'a 1950' => 10000,
    'p 2000' => 1000000, 'p 2100' => -80000, 'p 2200' => 5000, 'p Gewinn oder Verlust des Jahres' => 240000, 'p 2400' => 40000, 'p 2600' => 119000, 'p Umsatzsteuer' => 19000];
ok('Bilanz des ersten Jahres', $zeilen($firma, $j24), $soll);
ok('Beide Seiten gleich, kein Vorjahr', [bilanz_berechnen($firma, $j24)['summen'], bilanz_berechnen($firma, $j24)['vergleich']], [['aktiva' => [1343000, 0], 'passiva' => [1343000, 0]], false]);
$guv = guv_berechnen($firma, $j24);
ok('Gewinn- und Verlustrechnung', [array_map(fn (array $zeile): int => $zeile['summe'][0], $guv['zeilen']), $guv['ergebnis']],
    [['Umsatzerlöse' => 500000, 'Material und Fremdleistungen' => -75000, 'Abschreibungen' => -30000, 'Sonstige betriebliche Aufwendungen' => -155000], [240000, 0]]);

/* ---------- Abschließen ---------- */
ok('Es fehlen die Monate', $fehlt($firma, $j24), ['Alle Monate sind gesperrt', 'Anschaffungen und Abschreibungen', 'Umsatzsteuer', 'Belege']);
ok('Ohne gesperrte Monate geht es nicht', meldung(fn () => jahr_abschliessen($firma, $j24, $alles)), 'Es fehlt noch etwas. Alle Monate sind gesperrt: 12 Monate sind noch offen.');
$sperren($firma, '2024-12-31');
ok('Ohne Bestätigung auch nicht', meldung(fn () => jahr_abschliessen($firma, $j24, ['waren', 'waren', 'x'])), 'Bitte bestätige alle Punkte, die du selbst prüfen musst.');
ok('Danach ist nichts entstanden', [count(buchjahre($firma)), count(abschluesse($firma))], [1, 0]);
jahr_abschliessen($firma, $j24, $alles);
jahr_abschliessen($firma, $j24, $alles);
$j25 = $jahr_von($firma, '2025-01-01');
$abschluss = current(abschluesse($firma));
ok('Ein Abschluss, das nächste Jahr ist da', [count(abschluesse($firma)), $j25['gewinn'], $abschluss['fassung']], [1, 'bilanz', 1]);
$uebertrag = buchung_laden($firma, $abschluss['uebertrag']);
ok('Übertrag am ersten Tag', [$uebertrag['datum'], $uebertrag['status'], array_map(fn (array $z): array => [$z['konto_nummer'], $z['soll'], $z['haben']], $uebertrag['zeilen'])],
    ['2025-01-01', 'fest', [['9800', 240000, 0], ['2000', 0, 240000], ['2100', 0, 80000], ['2000', 80000, 0], ['2200', 5000, 0], ['2000', 0, 5000]]]);
ok('Die Bilanz des alten Jahres bleibt', $zeilen($firma, $j24), $soll);
$neu = $zeilen($firma, $j25);
ok('Neues Jahr: Kapital gesammelt, Rest läuft weiter', [$neu['p 2000'], $neu['p 2100'], $neu['a 1800'], array_key_exists('p Gewinn oder Verlust des Jahres', $neu) ? $neu['p Gewinn oder Verlust des Jahres'] : null], [1165000, 0, 681000, 0]);
ok('Neues Jahr: Vorjahr daneben', $zeilen($firma, $j25, 'vorjahr') == $soll, true);
$liste = saldenliste($firma, '2025-01-01', '2025-01-01', '2025-12-31');
ok('Saldenliste geht auf', [array_sum(array_column($liste, 'ende')), end($liste)], [0, ['id' => null, 'nummer' => '', 'name' => 'Ergebnis früherer Jahre, übertragen', 'art' => 'verrechnung', 'kategorie' => '', 'anfang' => -240000, 'soll' => 240000, 'haben' => 0, 'ende' => 0]]);

/* ---------- Gesperrt ---------- */
$letzter = array_key_last(array_filter(buchmonate($firma), fn (array $monat): bool => (bool) $monat['gesperrt']));
$text = 'Das Geschäftsjahr 2024 ist abgeschlossen. Öffne es zuerst unter „Jahresabschluss“ wieder.';
ok('Monat und Steuereinstellung sind zu', [meldung(fn () => monat_oeffnen($firma, $letzter, 'x')), meldung(fn () => jahr_aendern($firma, $j24, ['gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll']))], [$text, $text]);
ok('Die Datenbank lehnt es auch ab', array_map(fn (string $sql): string => meldung(fn () => buch_abfrage($sql)), ['UPDATE monate SET gesperrt = 0 WHERE id = ' . $letzter, "UPDATE abschluesse SET werte = '{}'", "UPDATE abschluesse SET geoeffnet = 1, werte = '{}'", 'DELETE FROM abschluesse']), array_fill(0, 4, 'Datenbank'));
ok('Übertrag lässt sich nicht einzeln stornieren', meldung(fn () => buchung_stornieren($firma, $abschluss['uebertrag'])), 'Diese Buchung gehört zu einem Jahresabschluss. Öffne das Jahr wieder, dann wird sie storniert.');
$storno = buchung_laden($firma, buchung_stornieren($firma, $buche('ausgabe', '2025-02-01', $ein('6000', 100, 'V0'))));
ok('Im neuen Jahr geht alles', $storno['datum'], '2025-02-01');

/* ---------- Öffnen und neue Fassung ---------- */
$werte = abschluss_werte_laden($firma, $abschluss['id']);
jahr_wieder_oeffnen($firma, $j24, 'Beleg gefunden');
ok('Geöffnet: Übertrag storniert, Monate noch gesperrt', [buchung_stand(buchung_laden($firma, $abschluss['uebertrag'])), count($fehlt($firma, $j24)), $zeilen($firma, $j25)['p Ergebnis früherer Jahre, noch nicht übertragen']], ['Storniert', 3, 240000]);
ok('Zweimal öffnen', meldung(fn () => jahr_wieder_oeffnen($firma, $j24, 'x')), 'Öffnen lässt sich nur das zuletzt abgeschlossene Geschäftsjahr.');
monat_oeffnen($firma, $letzter, 'Beleg');
$buche('ausgabe', '2024-12-30', $ein('6300', 10000, 'V0'));
$sperren($firma, '2024-12-31');
jahr_abschliessen($firma, $j24, $alles);
$zweite = current(abschluesse($firma));
ok('Zweite Fassung, die erste unverändert', [$zweite['fassung'], abschluss_werte_laden($firma, $zweite['id'])['ergebnis'], abschluss_werte_laden($firma, $abschluss['id']) === $werte, $werte['ergebnis'], $zeilen($firma, $j25)['p 2000']], [2, 230000, true, 240000, 1155000]);

/* ---------- Zweites Jahr mit Verlust ---------- */
$zahle($rechnung, '2025-02-10', 357000);
$buche('umbuchung', '2025-01-02', $um('1950', '6000', 10000));
$buche('ausgabe', '2025-03-01', $ein('6350', 60000, 'V0'));
$buche('umbuchung', '2025-03-01', $um('6350', '2400', 40000));
$buche('umbuchung', '2025-04-01', $um('1800', '3900', 19000));
$buche('ausgabe', '2025-05-01', $ein('6200', 1100000, 'V0'));
$buche('umbuchung', '2025-06-01', $um('1800', '9900', 500));
$fest = $buche('umbuchung', '2025-07-01', $um('1800', '2100', 30000));
// Bank: 6.710 + 3.570 - 600 - 190 - 11.000 - 5 - 300 = -1.815.
$zwei = $zeilen($firma, $j25);
ok('Zweites Jahr: überzogene Bank, Verlust, Ungeklärtes', array_filter($zwei), ['a 1400' => 270000, 'a 1500' => 25000, 'a 9900' => 500,
    'p 2000' => 1155000, 'p 2100' => -30000, 'p Gewinn oder Verlust des Jahres' => -1130000, 'p 1800' => 181500, 'p 2600' => 119000]);
ok('Ungeklärtes fällt auf', bilanz_berechnen($firma, $j25)['unklar'], [$k['9900'] => 'Ungeklärt']);
ok('Summen gleich, Vorjahr auch', array_map(fn (array $s): bool => $s === bilanz_berechnen($firma, $j25)['summen']['aktiva'], bilanz_berechnen($firma, $j25)['summen']), ['aktiva' => true, 'passiva' => true]);
ok('Nur das letzte Jahr lässt sich öffnen', [abschluss_letzter($firma)['jahr'], meldung(fn () => jahr_wieder_oeffnen($firma, $j25, 'x'))], [$j24['id'], 'Öffnen lässt sich nur das zuletzt abgeschlossene Geschäftsjahr.']);
$sperren($firma, '2025-12-31');
jahr_abschliessen($firma, $j25, $alles);
$j26 = $jahr_von($firma, '2026-01-01');
ok('Verlust wird abgezogen', array_filter($zeilen($firma, $j26)), ['a 1400' => 270000, 'a 1500' => 25000, 'a 9900' => 500, 'p 2000' => -5000, 'p 1800' => 181500, 'p 2600' => 119000]);
ok('Erst das neuere öffnen', meldung(fn () => jahr_wieder_oeffnen($firma, $j24, 'x')), 'Öffnen lässt sich nur das zuletzt abgeschlossene Geschäftsjahr.');

/* ---------- PDF ---------- */
$letzte = current(abschluesse($firma));
$pdf = abschluss_pdf(abschluss_werte_laden($firma, $letzte['id']), $letzte);
preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $teile);
$inhalt = implode("\n", array_map(fn (string $teil): string => @gzuncompress($teil) ?: $teil, $teile[1]));
preg_match_all('/([\d.-]+) ([\d.-]+) Td \(([^)]*)\)/', $inhalt, $texte);
ok('PDF: Beträge drin, nichts außerhalb der Seite', [substr($pdf, 0, 5), in_array('-11.300,00', $texte[3], true), min($texte[2]) > 30 && max($texte[2]) < 812, min($texte[1]) >= 48], ['%PDF-', true, true, true]);
if ($ablage = getenv('WSMB_PDF')) {
    file_put_contents($ablage . '/bilanz.pdf', $pdf);
}

/* ---------- EÜR ---------- */
[$euer, , , $buche2, $zahle2] = testfirma('EUER', ['gewinn' => 'euer', 'versteuerung' => 'ist'] + J24);
$offen = $buche2('einnahme', '2024-11-01', $ein('4000', 119000, 'U19', '1600'));
$zahle2($offen, '2024-12-01', 59500);
$buche2('ausgabe', '2024-12-28', $ein('6000', 50000, 'V0'));
$buche2('umbuchung', '2024-12-01', $um('1800', '2100', 5000));
$j = $jahr_von($euer, '2024-01-01');
$sperren($euer, '2024-12-31');
jahr_abschliessen($euer, $j, []);
$werte = abschluss_werte_laden($euer, current(abschluesse($euer))['id']);
ok('EÜR im Abschluss', [$werte['euer'], $werte['ergebnis'], isset($werte['bilanz'])], [[['ein', 112, 'Einnahmen mit Umsatzsteuer, ohne die Steuer', 50000], ['ein', 140, 'Vereinnahmte Umsatzsteuer', 9500], ['aus', 150, 'Miete und Pacht für Räume', 50000], ['privat', 122, 'Private Entnahmen', 5000]], 9500, false]);
$n = $jahr_von($euer, '2025-01-01');
ok('Der Übertrag zählt in keiner EÜR', [euer_berechnen($euer, $n)['felder'], euer_berechnen($euer, $n)['hinweise']], [[], ['konten' => [], 'offen' => [], 'ohne_wirkung' => []]]);
$frueh = $buche2('ausgabe', '2025-01-03', $ein('6000', 700, 'V0'));
ok('Jahreswechsel: das abgeschlossene Jahr ist zu', [meldung(fn () => euer_jahr_waehlen($euer, $frueh, $j['id'])), euer_berechnen($euer, $j)['felder'][150]], [$text, 50000]);
if ($ablage) {
    file_put_contents($ablage . '/euer.pdf', abschluss_pdf($werte, current(abschluesse($euer))));
}

/* ---------- Sonderfälle ---------- */
[$leer, $kl, , $buche3] = testfirma('Leer', ['beginn' => '2024-07-01'] + J24);
$x = $jahr_von($leer, '2024-07-01');
$sperren($leer, '2024-12-31');
ok('Leeres Jahr', meldung(fn () => jahr_abschliessen($leer, $x, $alles)), 'Es fehlt noch etwas. Es gibt feste Buchungen: In diesem Jahr ist nichts fest gebucht.');
naechstes_jahr_anlegen($leer);
$buche3('ausgabe', '2025-01-05', $ein('6000', 100, 'V0'));
ok('Das Jahr davor muss zu sein', in_array('Das Jahr davor ist abgeschlossen', $fehlt($leer, $jahr_von($leer, '2025-01-01')), true), true);

[$ohne, $ko, , $buche4] = testfirma('Ohne Konto', J24);
$buche4('ausgabe', '2024-01-05', $ein('6000', 100, 'V0'));
buch_abfrage("UPDATE konten SET feld = '' WHERE id = ?", [$ko['2000']]);
$o = $jahr_von($ohne, '2024-01-01');
$sperren($ohne, '2024-12-31');
ok('Kapitalkonto fehlt: nichts bleibt halb', [meldung(fn () => jahr_abschliessen($ohne, $o, $alles)), count(buchjahre($ohne)), count(abschluesse($ohne))], ['Im Kontenplan fehlt ein Konto mit der Zeile „Eigenkapital, nimmt den Gewinn auf“.', 1, 0]);
buch_abfrage("UPDATE konten SET feld = 'kapital' WHERE id = ?", [$ko['2300']]);
naechstes_jahr_anlegen($ohne);
$sperren($ohne, '2025-01-31');
jahr_abschliessen($ohne, $o, $alles);
ok('Januar schon gesperrt: im Februar, auf das gewählte Konto', buch_abfrage('SELECT datum, konto_nummer, soll, haben FROM zeilen JOIN buchungen ON buchungen.id = buchung WHERE buchung = ? ORDER BY position', [current(abschluesse($ohne))['uebertrag']])->fetchAll(PDO::FETCH_NUM), [['2025-02-01', '9800', 0, 100], ['2025-02-01', '2300', 100, 0]]);
ok('Januar: noch nicht übertragen', $zeilen($ohne, $jahr_von($ohne, '2025-01-01')), ['p 2300' => -100, 'p Gewinn oder Verlust des Jahres' => 0, 'p 1800' => 100]);
ok('Rückbuchung in einer großen Transaktion', meldung(function (): void {
    transaktion(buch_db(), function (): void {
        firma_anlegen('Halb', J24, false);
        throw new BuchungFehler('Abbruch');
    });
}) . (in_array('Halb', array_column(buchfirmen(), 'name'), true) ? ' da' : ' weg'), 'Abbruch weg');
ok('Prüfsummen stimmen', buchhaltung_nachrechnen(), []);
echo "Ende\n";
