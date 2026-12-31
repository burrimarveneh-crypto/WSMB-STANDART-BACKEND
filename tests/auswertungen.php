<?php
declare(strict_types=1);

/* Umsatzsteuer, EÜR und Abschreibungen mit einem Beispieljahr, die Sollwerte sind von Hand gerechnet. Aufruf über auswertungen.sh. */
require __DIR__ . '/../public/app/bootstrap.php';
require __DIR__ . '/buchhilfe.php';

const J26 = ['beginn' => '2026-01-01', 'ende' => '2026-12-31', 'gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
$sortiert = function (array $werte): array {
    ksort($werte);
    return $werte;
};
$ust = fn (int $firma, string $von, string $bis, int $sonder = 0): array => $sortiert(umsatzsteuer_berechnen($firma, $von, $bis, $sonder)['werte']);
$bar = fn (string $konto, int $cent, string $steuer, string $geld = '1800'): array => ['konto' => $konto, 'geldkonto' => $geld, 'betrag' => $cent, 'steuer' => $steuer];

/* ---------- Sollversteuerung ---------- */
[$firma, $k, $s, $buche, $zahle] = testfirma('Soll', J26);
$buche('einnahme', '2026-01-10', $bar('4000', 119050, 'U19'));
$buche('ausgabe', '2026-01-02', $bar('6000', 50000, 'V0'));
$buche('ausgabe', '2026-01-15', $bar('6300', 11900, 'V19'));
$falsch = $buche('ausgabe', '2026-01-16', $bar('6300', 1190, 'V19'));
buchung_stornieren($firma, $falsch);
$rechnung = $buche('einnahme', '2026-02-05', $bar('4000', 238000, 'U19', '1600'));
$buche('einnahme', '2026-02-06', $bar('4300', 30000, 'UEL'));
$buche('ausgabe', '2026-03-05', $bar('6330', 10000, 'D19'));
$buche('ausgabe', '2026-03-06', $bar('5000', 20000, 'E19'));
$einkauf = $buche('ausgabe', '2026-03-20', $bar('5100', 59500, 'V19', '2600'));
$zahle($rechnung, '2026-04-10', 119000);
$laptop = $buche('ausgabe', '2026-04-15', $bar('1400', 238000, 'V19'));
$zahle($rechnung, '2026-05-10', 116620, 2380);
$zahle($einkauf, '2026-06-01', 29750);
$buche('umbuchung', '2026-06-02', ['von' => '1800', 'nach' => '3140', 'betrag' => 4200]);
$buche('umbuchung', '2026-06-10', ['von' => '1800', 'nach' => '3900', 'betrag' => 10000]);
$buche('ausgabe', '2026-07-01', $bar('6210', 5000, 'V0', '2200'));
$buche('umbuchung', '2026-07-02', ['von' => '1800', 'nach' => '2100', 'betrag' => 40000]);
$buche('fach', '2026-01-01', ['zeilen' => [['1800', 500000, 0, ''], ['9000', 0, 500000, '']]]);

ok('Soll: Januar, Cent fallen weg, Storno hebt auf', $ust($firma, '2026-01-01', '2026-01-31'), [66 => 1900, 81 => 100000, 83 => 17100]);
ok('Soll: Rechnung zählt sofort, Dienstleistung in die EU', $ust($firma, '2026-02-01', '2026-02-28'), [21 => 30000, 81 => 200000, 83 => 38000]);
ok('Soll: Steuerschuld des Empfängers und Waren aus der EU', $ust($firma, '2026-03-01', '2026-03-31'), [46 => 10000, 47 => 1900, 61 => 3800, 66 => 9500, 67 => 1900, 83 => -9500, 89 => 20000]);
ok('Soll: Zahlung ändert nichts, Skonto mindert, Einfuhr', $ust($firma, '2026-04-01', '2026-06-30'), [62 => 4200, 66 => 38000, 81 => -2000, 83 => -42580]);
ok('Sondervorauszahlung wird abgezogen', $ust($firma, '2026-01-01', '2026-01-31', 5000), [39 => 5000, 66 => 1900, 81 => 100000, 83 => 12100]);
$jahr = current(buchjahre($firma));
ok('Abschreibung fehlt noch in der Liste', array_column(anlagen_fehlend($firma), 'betrag'), [200000]);
$kauf = anlagen_fehlend($firma)[0];
[$werte, $fehler] = anlage_pruefen($firma, ['name' => 'Laptop', 'datum' => '2026-04-15', 'kosten' => '2.000,00', 'methode' => 'linear', 'jahre' => '5'], null, $kauf);
ok('Anschaffung prüfen', [$fehler, $werte['monate'], $werte['ab']], [[], 60, '2026-01-01']);
$anlage = anlage_speichern($firma, null, $werte);
ok('Aufgenommen und ein Entwurf, kein zweiter', [anlagen_fehlend($firma), abschreibungen_anlegen($firma, $jahr), abschreibungen_anlegen($firma, $jahr)], [[], 1, 0]);
ok('Entwurf zählt noch nicht in der EÜR', euer_berechnen($firma, $jahr)['felder'][130] ?? 0, 0);
foreach (buchentwuerfe($firma) as $entwurf) {
    buchung_festschreiben($firma, $entwurf['id']);
}
$euer = euer_berechnen($firma, $jahr);
// 112: 1000,42 + 1000,00 + 980,00. 140: 190,08 + 190,00 + 186,20. 185: 19,00 + 47,50 + 380,00 + 42,00. 130: neun Monate von 400,00.
ok('EÜR: ganzes Beispieljahr', $sortiert($euer['felder']), [100 => 20000, 103 => 30000, 110 => 25000, 112 => 298042, 122 => 40000, 123 => 5000, 130 => 30000, 140 => 56628, 150 => 50000, 185 => 48850, 186 => 10000, 221 => 5000, 228 => 10000, 229 => 10000]);
ok('EÜR: Summen und Gewinn', [$euer['einnahmen'], $euer['ausgaben'], $euer['gewinn']], [384670, 208850, 175820]);
ok('EÜR: keine Hinweise', $euer['hinweise'], ['konten' => [], 'offen' => [], 'ohne_wirkung' => []]);
ok('Gewinn nach Buchungen', erfolg_summen($firma, [['2026-01-01', '2026-06-30'], ['2026-07-01', '2026-12-31']])[$k['4000']], [298042, 0]);

/* ---------- Abgegeben ---------- */
$angaben = ustangaben($firma, 2026);
$zeiten = ustzeitraeume(2026, $angaben);
ok('Quartale mit Frist', [array_keys($zeiten), $zeiten['2026-Q1']['faellig'], $zeiten['2026-Q3']['bis']], [['2026-Q1', '2026-Q2', '2026-Q3', '2026-Q4', 2026], '2026-04-10', '2026-09-30']);
ustangaben_speichern($firma, 2026, ['turnus' => 'monat', 'dauerfrist' => 1, 'sonder' => 5000]);
$zeiten = ustzeitraeume(2026, ustangaben($firma, 2026));
// Der 10.05. und der 10.10. liegen 2026 auf einem Wochenende.
ok('Monate mit Dauerfrist, Wochenende, Sondervorauszahlung nur im Dezember', [count($zeiten), $zeiten['2026-01']['faellig'], $zeiten['2026-03']['faellig'], $zeiten['2026-08']['faellig'], $zeiten['2026-11']['sonder'], $zeiten['2026-12']['sonder'], ustangaben($firma, 2027)],
    [13, '2026-03-10', '2026-05-11', '2026-10-12', 0, 5000, ['turnus' => 'monat', 'dauerfrist' => 1, 'sonder' => 0]]);
$januar = $zeiten['2026-01'];
$gesehen = ustwerte_summe(umsatzsteuer_berechnen($firma, $januar['von'], $januar['bis'])['werte']);
ok('Andere Werte als gesehen', meldung(fn () => ustmeldung_speichern($firma, '2026-01', $januar, str_repeat('0', 64))), 'Die Werte haben sich gerade geändert. Bitte vergleiche sie noch einmal.');
ustmeldung_speichern($firma, '2026-01', $januar, $gesehen);
ustmeldung_speichern($firma, '2026-01', $januar, $gesehen);
$stand = fn (): string => ustzeitraum_stand($januar, ustmeldungen($firma, '2026-01')[0], umsatzsteuer_berechnen($firma, $januar['von'], $januar['bis'])['werte'])['text'];
ok('Einmal vermerkt, unverändert', [count(ustmeldungen($firma, '2026-01')), $stand()], [1, 'Abgegeben']);
$buche('ausgabe', '2026-01-20', $bar('6300', 11900, 'V19'));
ok('Danach etwas gebucht', $stand(), 'Geändert');
ok('Meldung lässt sich nicht ändern', meldung(fn () => buch_abfrage("UPDATE ustmeldungen SET werte = '{}'")), 'Datenbank');

/* ---------- Istversteuerung ---------- */
[$ist, , , $buche2, $zahle2] = testfirma('Ist', ['versteuerung' => 'ist'] + J26);
$offen = $buche2('einnahme', '2026-02-05', $bar('4000', 238000, 'U19', '1600'));
$frei = $buche2('einnahme', '2026-02-06', $bar('4200', 10000, 'U0', '1600'));
$buche2('einnahme', '2026-02-07', $bar('4300', 7000, 'UEL', '1600'));
ok('Ist: Rechnung zählt nicht, außer Dienstleistung in die EU', $ust($ist, '2026-02-01', '2026-02-28'), [21 => 7000, 83 => 0]);
$zahle2($offen, '2026-04-10', 119000);
$zahlung = $zahle2($offen, '2026-05-10', 116620, 2380);
$zahle2($frei, '2026-05-11', 4000);
ok('Ist: Teilzahlung', $ust($ist, '2026-04-01', '2026-04-30'), [81 => 100000, 83 => 19000]);
ok('Ist: Rest mit Skonto, steuerfreier Umsatz anteilig', $ust($ist, '2026-05-01', '2026-05-31'), [48 => 4000, 81 => 98000, 83 => 18620]);
$euer = euer_berechnen($ist, current(buchjahre($ist)));
ok('Ist: EÜR wie bei Soll nach Geld', $sortiert($euer['felder']), [103 => 4000, 112 => 198000, 140 => 37620]);
buchung_stornieren($ist, $zahlung);
ok('Ist: stornierte Zahlung zählt nirgends', [$ust($ist, '2026-05-01', '2026-05-31'), $sortiert(euer_berechnen($ist, current(buchjahre($ist)))['felder'])], [[48 => 4000, 83 => 0], [103 => 4000, 112 => 100000, 140 => 19000]]);

/* ---------- Kleinunternehmer ---------- */
[$klein, , , $buche3] = testfirma('Klein', ['umsatzsteuer' => 'klein'] + J26);
$buche3('einnahme', '2026-01-10', $bar('4200', 50000, 'U0'));
$buche3('ausgabe', '2026-01-11', $bar('6330', 10000, 'D19'));
ok('Klein: schuldet nur die Steuer aus dem Ausland', $ust($klein, '2026-01-01', '2026-12-31'), [46 => 10000, 47 => 1900, 48 => 50000, 83 => 1900]);
ok('Klein: EÜR', $sortiert(euer_berechnen($klein, current(buchjahre($klein)))['felder']), [111 => 50000, 228 => 10000]);

/* ---------- Unklares ---------- */
[$unklar, $ku, , $buche4] = testfirma('Unklar', J26);
$ohne = $buche4('fach', '2026-01-05', ['zeilen' => [['1800', 11900, 0, ''], ['4000', 0, 10000, ''], ['3500', 0, 1900, '']]]);
buch_abfrage("UPDATE steuerschluessel SET feld = '' WHERE firma = ? AND kennung = 'R19'", [$unklar]);
$alt = $buche4('ausgabe', '2026-01-06', $bar('6330', 10000, 'R19'));
$buche4('fach', '2026-12-31', ['zeilen' => [['3500', 1900, 0, ''], ['3900', 0, 1900, '']]]);
ok('Buchungen ohne Schlüssel und Schlüssel ohne Zeile fallen auf', array_keys(umsatzsteuer_berechnen($unklar, '2026-01-01', '2026-12-31')['unklar']), [$ohne, $alt]);
$lohn = $buche4('fach', '2026-01-31', ['zeilen' => [['5500', 300000, 0, ''], ['1800', 0, 200000, ''], ['2700', 0, 100000, '']]]);
$buche4('fach', '2026-02-01', ['zeilen' => [['6600', 1000, 0, ''], ['2500', 9000, 0, ''], ['1800', 0, 10000, '']]]);
buch_abfrage("UPDATE konten SET feld = '' WHERE id = ?", [$ku['5500']]);
$euer = euer_berechnen($unklar, current(buchjahre($unklar)));
ok('EÜR: Umbuchung auf das Finanzamt zählt nicht, Lohn zum Teil offen', [$sortiert($euer['felder']), $euer['hinweise']], [[103 => 10000, 183 => 300000, 228 => 10000, 234 => 1000], ['konten' => [$ku['5500']], 'offen' => [$lohn], 'ohne_wirkung' => [$ku['3500'] => -1900]]]);

/* ---------- Jahreswechsel ---------- */
[$wechsel, , , $buche5] = testfirma('Wechsel', J26);
naechstes_jahr_anlegen($wechsel);
[$j27, $j26] = array_values(buchjahre($wechsel));
$buche5('ausgabe', '2026-12-10', $bar('6000', 50000, 'V0'));
$frueh = $buche5('ausgabe', '2026-12-28', $bar('6000', 60000, 'V0'));
$spaet = $buche5('umbuchung', '2027-01-08', ['von' => '1800', 'nach' => '3900', 'betrag' => 7000]);
$buche5('ausgabe', '2027-01-11', $bar('6000', 70000, 'V0'));
$felder = fn (array $jahr): array => $sortiert(euer_berechnen($wechsel, $jahr)['felder']);
ok('Vorgeschlagen wird nur um den Jahreswechsel', [array_keys(euer_berechnen($wechsel, $j26)['wechsel']), array_keys(euer_berechnen($wechsel, $j27)['wechsel'])], [[$frueh, $spaet], [$frueh, $spaet]]);
ok('Ohne Entscheidung zählt der Tag', [$felder($j26), $felder($j27)], [[150 => 110000], [150 => 70000, 186 => 7000]]);
euer_jahr_waehlen($wechsel, $frueh, $j27['id']);
euer_jahr_waehlen($wechsel, $spaet, $j26['id']);
ok('Entschieden', [$felder($j26), $felder($j27)], [[150 => 50000, 186 => 7000], [150 => 130000]]);
euer_jahr_waehlen($wechsel, $frueh, $j26['id']);
ok('Zurückgenommen', $felder($j27), [150 => 70000]);
$mitte = $buche5('ausgabe', '2026-06-01', $bar('6000', 100, 'V0'));
ok('Mitten im Jahr geht es nicht', meldung(fn () => euer_jahr_waehlen($wechsel, $mitte, $j27['id'])), 'Diese Zahlung kann nicht zu diesem Jahr zählen.');

/* ---------- Abschreibungen ---------- */
$plan = function (array $anlage, int $jahre = 12): array {
    $anlage += ['monate' => 0, 'satz' => 0, 'vorher' => 0, 'abgang' => ''];
    $wert = $anlage['kosten'];
    $reihe = [];
    for ($jahr = (int) substr($anlage['datum'], 0, 4); $wert > 0 && count($reihe) < $jahre; $jahr++) {
        [$betrag, $rest] = abschreibung_berechnen($anlage, ['beginn' => $jahr . '-01-01', 'ende' => $jahr . '-12-31'], $wert);
        $reihe[] = $rest ? [$betrag, $rest] : $betrag;
        $wert -= $betrag + $rest;
    }
    return $reihe;
};
ok('Linear ab Oktober, geht genau auf', $plan(['kosten' => 100000, 'methode' => 'linear', 'monate' => 36, 'datum' => '2026-10-20']), [8333, 33333, 33333, 25001]);
// 30 % von 10.000,00, dann vom Rest. Ab dem achten Jahr ist der gleichmäßige Rest höher.
ok('Degressiv mit Wechsel', $plan(['kosten' => 1000000, 'methode' => 'degressiv', 'monate' => 120, 'satz' => 3000, 'datum' => '2026-01-05']), [300000, 210000, 147000, 102900, 72030, 50421, 35295, 27451, 27452, 27451]);
ok('Sammelposten ohne Monate, Abgang egal', $plan(['kosten' => 50001, 'methode' => 'sammel', 'datum' => '2026-12-30', 'abgang' => '2027-02-01']), [10000, 10000, 10000, 10000, 10001]);
ok('Computer sofort, Grundstück nie', [$plan(['kosten' => 300000, 'methode' => 'digital', 'datum' => '2026-12-30']), $plan(['kosten' => 100, 'methode' => 'keine', 'datum' => '2026-01-01'], 2)], [[300000], [0, 0]]);
ok('Verkauf im Juni des zweiten Jahrs', $plan(['kosten' => 120000, 'methode' => 'linear', 'monate' => 48, 'datum' => '2026-07-01', 'abgang' => '2027-06-15']), [15000, [15000, 90000]]);

$pruefe = function (string $methode, string $preis, string $tag, string $konto = '1400', array $mehr = []) use ($wechsel): array {
    $k = array_column(buchkonten($wechsel), 'id', 'nummer');
    [$werte, $fehler] = anlage_pruefen($wechsel, $mehr + ['name' => 'X', 'konto' => (string) $k[$konto], 'datum' => $tag, 'kosten' => $preis, 'methode' => $methode, 'jahre' => '8', 'satz' => ''], null, null);
    return [$werte, implode(' ', $fehler)];
};
ok('Grenzen', array_map(fn (array $f): string => $f[1], [$pruefe('sofort', '800', '2026-02-01'), $pruefe('sofort', '800,01', '2026-02-01'), $pruefe('sammel', '250', '2026-02-01'), $pruefe('sammel', '1.000', '2026-02-01'), $pruefe('degressiv', '5.000', '2025-06-30'), $pruefe('sofort', '100', '2026-02-01', '1010'), $pruefe('linear', '100', '2099-01-01')]),
    ['', 'Sofort ganz geht nur bis 800,00 € ohne Vorsteuer.', 'Ein Sammelposten geht nur über 250,00 € bis 1.000,00 €.', '', 'Das ist nur für Käufe vom 01.07.2025 bis 31.12.2027 erlaubt.', 'Das geht nur bei beweglichen Dingen. Für Software gibt es „Computer oder Software, sofort ganz“.', 'Dieser Tag liegt in der Zukunft.']);
ok('Degressiv höchstens das Dreifache', [$pruefe('degressiv', '5.000', '2026-02-01')[0]['satz'], $pruefe('degressiv', '5.000', '2026-02-01', '1400', ['jahre' => '20'])[0]['satz'], $pruefe('degressiv', '5.000', '2026-02-01', '1400', ['jahre' => '20', 'satz' => '16'])[1]], [3000, 1500, 'Bei dieser Nutzungsdauer sind höchstens 15 % erlaubt.']);
$sammel = anlage_speichern($wechsel, null, $pruefe('sammel', '500', '2026-02-01')[0]);
ok('Sammelposten gilt für alle im Jahr', [str_contains($pruefe('sofort', '600', '2026-03-01')[1], 'ein Sammelposten'), $pruefe('sofort', '200', '2026-03-01')[1], $pruefe('linear', '2.000', '2026-03-01')[1]], [true, '', '']);
$alt = anlage_speichern($wechsel, null, $pruefe('linear', '9.600', '2023-01-15', '1300', ['vorher' => '3.600'])[0]);
$verkauft = anlage_speichern($wechsel, null, $pruefe('linear', '960', '2026-02-01', '1010')[0]);
anlage_abgang($wechsel, anlagen($wechsel)[$verkauft], '2026-05-31');
$eintrag = fn (array $jahr, int $id): array => array_values(array_intersect_key(anlagen_jahr($wechsel, $jahr)[$id] ?? [], array_flip(['anfang', 'zugang', 'abschreibung', 'abgang', 'ende'])));
ok('Verzeichnis: älterer Kauf, Verkauf', [$eintrag($j26, $alt), $eintrag($j27, $alt), $eintrag($j26, $verkauft), $eintrag($j27, $verkauft)], [[600000, 0, 120000, 0, 480000], [480000, 0, 120000, 0, 360000], [0, 96000, 4000, 92000, 0], []]);
ok('Erst das Jahr davor', meldung(fn () => abschreibungen_anlegen($wechsel, $j27)), 'Für 2026 fehlen noch Abschreibungen. Lege zuerst die an.');
ok('Drei Entwürfe', abschreibungen_anlegen($wechsel, $j26), 3);
ok('Abgang mit Restwert auf eigenem Konto', buch_abfrage("SELECT b.datum, konto_nummer, soll, haben FROM zeilen JOIN buchungen AS b ON b.id = zeilen.buchung JOIN abschreibungen AS a ON a.buchung = b.id WHERE anlage = ? ORDER BY position", [$verkauft])->fetchAll(PDO::FETCH_NUM),
    [['2026-05-31', '6510', 4000, 0], ['2026-05-31', '6550', 92000, 0], ['2026-05-31', '1010', 0, 96000]]);
ok('Gebucht: nicht mehr ändern oder löschen', [meldung(fn () => anlage_speichern($wechsel, anlagen($wechsel)[$alt], ['name' => 'Y'])), meldung(fn () => anlage_loeschen($wechsel, anlagen($wechsel)[$alt])), meldung(fn () => anlage_abgang($wechsel, anlagen($wechsel)[$alt], '2026-06-01'))],
    ['Dafür ist schon eine Abschreibung gebucht. Verwirf oder storniere sie zuerst.', 'Dafür gibt es schon eine Abschreibung. Die Anschaffung bleibt deshalb in der Liste.', 'Für dieses Geschäftsjahr ist die Abschreibung schon gebucht. Verwirf oder storniere sie zuerst.']);
$gebucht = anlagen($wechsel)[$alt]['gebucht'][$j26['id']]['buchung'];
buchung_festschreiben($wechsel, $gebucht);
buchung_stornieren($wechsel, $gebucht);
ok('Nach einem Storno neu', [abschreibungen_anlegen($wechsel, $j26), count(anlagen($wechsel)[$alt]['gebucht'])], [1, 1]);
buchung_verwerfen($wechsel, anlagen($wechsel)[$alt]['gebucht'][$j26['id']]['buchung']);
ok('Entwurf verworfen: fehlt wieder', anlagen_jahr($wechsel, $j26)[$alt]['fehlt'], true);

/* ---------- Kontenplan und Schlüssel ---------- */
$konto = buchkonten($firma)[$k['6000']];
ok('Zeile passt zur Art', [array_keys(buchkonto_pruefen($firma, ['feld' => '112'] + $konto, $konto)[1]), buchkonto_pruefen($firma, ['feld' => '151'] + $konto, $konto)[1]], [['feld'], []]);
$u19 = steuerschluessel($firma)[$s['U19']];
$als_text = ['satz' => '19', 'umsatzsteuerkonto' => (string) $u19['umsatzsteuerkonto']] + $u19;
ok('Kennzahl passt zum Satz und lässt sich auch benutzt ändern', [array_keys(steuerschluessel_pruefen($firma, ['feld' => '86'] + $als_text, $u19)[1]), steuerschluessel_pruefen($firma, ['feld' => '35'] + $als_text, $u19)[1]], [['feld'], []]);
$fehlend = array_filter(array_merge(array_column(KONTENPLAN, 5), []), fn (string $feld): bool => !isset(EUER_FELDER[$feld]) && !in_array($feld, ['62', 'finanzamt', 'vorraete', 'kapital', 'privat', 'ergebnis'], true));
ok('Alle Zeilen im Kontenplan gibt es', $fehlend, []);
ok('Leere Firma lässt sich mit allem löschen', meldung(function (): void {
    [$weg] = testfirma('Weg', J26);
    $konto = array_column(buchkonten($weg), 'id', 'nummer')['1400'];
    ustangaben_speichern($weg, 2026, ['turnus' => 'jahr', 'dauerfrist' => 0, 'sonder' => 0]);
    anlage_speichern($weg, null, ['konto' => $konto, 'name' => 'X', 'datum' => '2026-01-01', 'kosten' => 100000, 'methode' => 'linear', 'monate' => 12, 'ab' => '2026-01-01']);
    abschreibungen_anlegen($weg, current(buchjahre($weg)));
    firma_loeschen($weg);
}), 'ging durch');
ok('Prüfsummen stimmen', buchhaltung_nachrechnen(), []);

/* ---------- Firma aus einer älteren Version ---------- */
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$dateien = glob(__DIR__ . '/../public/app/buchhaltung/*.sql');
foreach (array_slice($dateien, 0, 3) as $datei) {
    $db->exec((string) file_get_contents($datei));
}
$db->exec("INSERT INTO firmen (id, name, angelegt_am) VALUES (1, 'Alt', 0), (2, 'Leer', 0), (3, 'Eigener', 0)");
$neue = ['3140', '4700', '6510', '6520', '6540', '6550', '6710', '1950', '2950', '9800'];
foreach (KONTENPLAN as $nummer => $angaben) {
    if (!in_array((string) $nummer, $neue, true)) {
        $db->prepare('INSERT INTO konten (firma, nummer, name, art, kategorie, rolle, steuer) VALUES (1, ?, ?, ?, ?, ?, ?)')->execute([$nummer, ...array_slice($angaben, 0, 5)]);
    }
}
$db->exec("INSERT INTO konten (firma, nummer, name, art, kategorie) VALUES (3, '6000', 'Etwas anderes', 'aufwand', 'Räume')");
foreach (array_diff_key(STEUERSCHLUESSEL, array_flip(['D19', 'UEL', 'UDL', 'U13'])) as $kennung => [$name, $art, $satz]) {
    $db->prepare("INSERT INTO steuerschluessel (firma, kennung, name, art, satz, ab) VALUES (1, ?, ?, ?, ?, '2021-01-01')")->execute([$kennung, $name, $art, $satz]);
}
$db->exec("INSERT INTO jahre (id, firma, beginn, ende, gewinn, umsatzsteuer, versteuerung) VALUES (1, 1, '2026-01-01', '2026-12-31', 'euer', 'normal', 'soll');
    INSERT INTO monate (id, jahr, beginn, ende) VALUES (1, 1, '2026-01-01', '2026-01-31');
    INSERT INTO buchungen (id, firma, monat, jahr, datum, belegdatum, belegnummer, text, vorgang, eingabe, erstellt_von, erstellt_am) VALUES (1, 1, 1, 1, '2026-01-01', '2026-01-01', '', '', 'v', '{}', '', 0);
    INSERT INTO zeilen (buchung, position, konto, soll, schluessel, konto_nummer, konto_name) VALUES (1, 1, 1, 100, (SELECT id FROM steuerschluessel WHERE kennung = 'UEU'), '', '')");
foreach (array_slice($dateien, 3) as $datei) {
    $db->exec((string) file_get_contents($datei));
}
$paare = fn (string $sql): array => $db->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
$soll_konten = $soll_schluessel = [];
foreach (KONTENPLAN as $nummer => $angaben) {
    $soll_konten[$nummer] = $angaben[0] . '|' . $angaben[1] . '|' . $angaben[2] . '|' . $angaben[3] . '|' . $angaben[4] . '|' . ($angaben[5] ?? '');
}
foreach (STEUERSCHLUESSEL as $kennung => $angaben) {
    $soll_schluessel[$kennung] = $angaben[5] ?? '';
}
ksort($soll_schluessel);
ok('Alte Firma bekommt dieselben Konten wie eine neue', $paare("SELECT nummer, name || '|' || art || '|' || kategorie || '|' || rolle || '|' || steuer || '|' || feld FROM konten WHERE firma = 1 ORDER BY nummer"), $soll_konten);
ok('Benutzter Schlüssel bleibt offen, die anderen sind festgelegt', $paare('SELECT kennung, feld FROM steuerschluessel WHERE firma = 1 ORDER BY kennung'), array_replace($soll_schluessel, ['UEU' => '']));
ok('Eigener Kontenplan bleibt, wie er ist', $paare('SELECT nummer, feld FROM konten WHERE firma <> 1'), [6000 => '']);
echo "Ende\n";
