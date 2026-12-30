<?php
declare(strict_types=1);

/* Buchungsregeln ohne Browser. Aufruf durch buchhaltung.sh. Alle erwarteten Beträge sind von Hand gerechnet. */
require 'public/app/bootstrap.php';

function benutzer(): array
{
    return ['email' => 'test@example.com'];
}

function ok(string $name, mixed $war, mixed $soll): void
{
    echo $war === $soll ? "OK   $name\n" : "FEHL $name: erwartet " . json_encode($soll, JSON_UNESCAPED_UNICODE) . ', war ' . json_encode($war, JSON_UNESCAPED_UNICODE) . "\n";
}

function meldung(callable $arbeit): string
{
    try {
        $arbeit();
        return 'ging durch';
    } catch (BuchungFehler $fehler) {
        return $fehler->getMessage();
    } catch (PDOException $fehler) {
        return 'Datenbank';
    }
}

$jahr = ['beginn' => '2025-01-01', 'ende' => '2025-12-31', 'gewinn' => 'bilanz', 'umsatzsteuer' => 'normal', 'versteuerung' => 'soll'];
$firma = firma_anlegen('Beispiel', $jahr, true);
naechstes_jahr_anlegen($firma);
$k = array_column(buchkonten($firma), 'id', 'nummer');
$s = array_column(steuerschluessel($firma), 'id', 'kennung') + ['' => 0];
$nr = 0;
/** Bucht und gibt die id zurück, bei Fehlern die Texte. Konten als Nummern, Beträge in Cent. */
$buche = function (string $art, string $tag, array $angaben, bool $fest = true, int $f = 0) use ($firma, $k, $s, &$nr): int|array {
    $nr++;
    foreach (['konto', 'geldkonto', 'von', 'nach'] as $feld) {
        if (isset($angaben[$feld])) {
            $angaben[$feld] = $k[$angaben[$feld]];
        }
    }
    if (isset($angaben['steuer'])) {
        $angaben['steuer'] = $s[$angaben['steuer']];
    }
    foreach ($angaben['zeilen'] ?? [] as $i => [$konto, $soll, $haben, $steuer]) {
        $angaben['zeilen'][$i] = ['konto' => $k[$konto], 'soll' => $soll, 'haben' => $haben, 'steuer' => $s[$steuer], 'text' => ''];
    }
    [$id, $fehler] = buchung_speichern($firma, null, ['art' => $art, 'datum' => $tag, 'belegdatum' => $tag, 'belegnummer' => 'B-' . $nr, 'text' => 'Beispiel ' . $nr] + $angaben, 'test-' . $nr);
    if ($fehler) {
        return $fehler;
    }
    if ($fest) {
        buchung_festschreiben($firma, $id);
    }
    return $id;
};
$ausgabe = fn (string $tag, int $cent, string $konto, string $steuer, string $geld = '1800'): int|array => $buche('ausgabe', $tag, ['konto' => $konto, 'geldkonto' => $geld, 'betrag' => $cent, 'steuer' => $steuer]);
$einnahme = fn (string $tag, int $cent, string $konto, string $steuer, string $geld = '1800'): int|array => $buche('einnahme', $tag, ['konto' => $konto, 'geldkonto' => $geld, 'betrag' => $cent, 'steuer' => $steuer]);
$um = fn (string $tag, int $cent, string $von, string $nach): int|array => $buche('umbuchung', $tag, ['von' => $von, 'nach' => $nach, 'betrag' => $cent]);

/** Zahlung zu der Rechnung, die mit dieser Buchung entstand. */
$zahle = fn (int $rechnung, string $tag, int $cent, int $abzug = 0, bool $rueck = false, bool $fest = true): int|array => $buche('zahlung', $tag, ['posten' => posten_zu_buchung($rechnung)['id'], 'geldkonto' => '1800', 'betrag' => $cent, 'abzug' => $abzug, 'rueck' => $rueck], $fest);

/* Rechnen */
ok('Beträge lesen', array_map(buchbetrag(...), ['119', '119,00', '1.119,00', '119.00', '0,5', '5 €', '1.2.3', '1,234', '-5', 'abc', '', '1.19,00', '1e5']),
    [11900, 11900, 111900, 11900, 50, 500, null, null, null, null, null, null, null]);
ok('Steuer runden', [steuer_im_brutto(11900, 1900), steuer_im_brutto(999, 1900), steuer_im_brutto(1, 1900), steuer_im_brutto(10700, 700), steuer_auf_netto(5000, 1900), steuer_auf_netto(3, 1900)], [1900, 160, 0, 700, 950, 1]);
$schlecht = 0;
for ($brutto = 1; $brutto <= 30000; $brutto++) {
    foreach ([1900, 700, 1600, 500] as $satz) {
        $schlecht += abs(steuer_im_brutto($brutto, $satz) - $brutto * $satz / (10000 + $satz)) > 0.5000001 ? 1 : 0;
    }
}
ok('Steuer weicht nie mehr als einen halben Cent ab', $schlecht, 0);

/* Beispieljahr */
$um('2025-01-02', 1000000, '2200', '1800');
$rechnung = $einnahme('2025-01-15', 119000, '4000', 'U19', '1600');
$zahle($rechnung, '2025-01-20', 119000);
$buero = $ausgabe('2025-02-03', 11900, '6300', 'V19');
$ausgabe('2025-02-05', 5000, '6330', 'R19');
$ware = $ausgabe('2025-03-10', 20000, '5000', 'E19', '2600');
$zahle($ware, '2025-03-20', 20000);
$einnahme('2025-04-15', 10700, '4100', 'U7', '1700');
$ausgabe('2025-05-01', 50000, '6000', 'V0');
$ausgabe('2025-06-12', 238000, '1400', 'V19');
$um('2025-06-30', 5700, '1700', '1800');
$buche('fach', '2025-07-01', ['zeilen' => [['6300', 5950, 0, 'V19'], ['5000', 1070, 0, 'V7'], ['1800', 0, 7020, '']]]);
$buche('fach', '2025-12-31', ['zeilen' => [['6500', 33333, 0, ''], ['1400', 0, 33333, '']]]);
$liste = fn (string $von, string $bis, string $beginn = '2025-01-01'): array => saldenliste($firma, $beginn, $von, $bis);
$ende = fn (array $liste): array => array_filter(array_column($liste, 'ende', 'nummer'));
ok('Beispieljahr: jeder Endsaldo', $ende($liste('2025-01-01', '2025-12-31')), [1400 => 166667, 1700 => 5000, 1800 => 792780, 2200 => -1000000, 3100 => 40850, 3110 => 70, 3120 => 3800, 3130 => 950,
    3500 => -19000, 3510 => -700, 3520 => -3800, 3530 => -950, 4000 => -100000, 4100 => -10000, 5000 => 21000, 6000 => 50000, 6300 => 15000, 6330 => 5000, 6500 => 33333]);
$geht_auf = function (array $liste): array {
    return [array_sum(array_column($liste, 'anfang')), array_sum(array_column($liste, 'soll')) - array_sum(array_column($liste, 'haben')), array_sum(array_column($liste, 'ende'))];
};
ok('Liste geht für Jahr, Quartal und Folgejahr auf', [$geht_auf($liste('2025-01-01', '2025-12-31')), $geht_auf($liste('2025-04-01', '2025-06-30')), $geht_auf($liste('2026-01-01', '2026-12-31', '2026-01-01'))], [[0, 0, 0], [0, 0, 0], [0, 0, 0]]);
$folge = $liste('2026-01-01', '2026-12-31', '2026-01-01');
ok('Im Folgejahr beginnen Einnahmen und Ausgaben bei null', [end($folge)['ende'], array_column($folge, 'anfang', 'nummer')['1800'], count(array_filter($folge, konto_erfolg(...)))], [14333, 792780, 0]);
$blatt = kontenblatt(buchkonto_laden($firma, $k['1800']), '2025-01-01', '2025-02-01', '2025-06-30', 100, 0);
ok('Kontenblatt Bank mit laufendem Saldo', [$blatt[0], array_column($blatt[1], 'saldo'), $blatt[2], $blatt[3]], [1119000, [1107100, 1102100, 1082100, 1032100, 794100, 799800], 6, 799800]);
$teil = kontenblatt(buchkonto_laden($firma, $k['1800']), '2025-01-01', '2025-02-01', '2025-06-30', 2, 2);
ok('zweite Seite beginnt mit dem Übertrag', [$teil[0], array_column($teil[1], 'saldo'), $teil[1][0]['gegenkonten']], [1102100, [1082100, 1032100], '2600']);
ok('Einnahmen wachsen im Haben', kontenblatt(buchkonto_laden($firma, $k['4000']), '2025-01-01', '2025-01-01', '2025-12-31', 10, 0)[3], 100000);

/* Festschreiben, Nummern, Sperren */
ok('Nummern ohne Lücke', buch_abfrage("SELECT COUNT(*), MIN(nummer), MAX(nummer) FROM buchungen WHERE status = 'fest'")->fetch(PDO::FETCH_NUM), [13, 1, 13]);
$offen = $buche('fach', '2025-08-01', ['zeilen' => [['6300', 100, 0, ''], ['1800', 0, 90, '']]], false);
ok('unausgeglichen bleibt Entwurf', [meldung(fn () => buchung_festschreiben($firma, $offen)), buchung_laden($firma, $offen)['status']], ['Soll und Haben sind nicht gleich. So lässt sich nicht festschreiben.', 'entwurf']);
ok('auch die Datenbank prüft Soll und Haben', meldung(fn () => buch_abfrage("UPDATE buchungen SET status = 'fest', nummer = 99, folge = 99, pruefsumme = 'x' WHERE id = ?", [$offen])), 'Datenbank');
ok('Entwurf zählt nirgends mit', $ende($liste('2025-01-01', '2025-12-31'))[6300], 15000);
$zeile = (int) buch_abfrage('SELECT MIN(id) FROM zeilen WHERE buchung = ?', [$buero])->fetchColumn();
$verboten = ["UPDATE buchungen SET text = 'x' WHERE id = $buero", "UPDATE buchungen SET status = 'entwurf' WHERE id = $buero", "DELETE FROM buchungen WHERE id = $buero", "UPDATE zeilen SET soll = 1 WHERE id = $zeile",
    "DELETE FROM zeilen WHERE id = $zeile", "UPDATE zeilen SET buchung = $offen WHERE id = $zeile", "INSERT INTO zeilen (buchung, position, konto, soll, konto_nummer, konto_name) VALUES ($buero, 9, {$k['1800']}, 5, '', '')",
    'DELETE FROM verlauf', "UPDATE verlauf SET wer = 'x'", "UPDATE konten SET nummer = '7' WHERE nummer = '6300'", "UPDATE steuerschluessel SET satz = 1 WHERE kennung = 'V19'", "DELETE FROM konten WHERE nummer = '6300'"];
ok('Datenbank lehnt Änderungen an Festem ab', array_unique(array_map(fn (string $sql): string => meldung(fn () => buch_db()->exec($sql)), $verboten)), ['Datenbank']);
ok('Entwurf nach dem Festschreiben unveränderlich', [meldung(fn () => buchung_speichern($firma, $buero, buchung_laden($firma, $buero)['eingabe'], 'neu')), meldung(fn () => buchung_verwerfen($firma, $buero))],
    ['Dieser Entwurf lässt sich nicht mehr ändern.', 'Dieser Entwurf lässt sich nicht mehr verwerfen.']);
$eingabe = ['art' => 'umbuchung', 'datum' => '2025-09-01', 'belegdatum' => '2025-09-01', 'belegnummer' => '', 'text' => 'Doppelt', 'von' => $k['1800'], 'nach' => $k['1700'], 'betrag' => 100];
ok('Doppelklick bucht einmal', buchung_speichern($firma, null, $eingabe, 'gleich')[0] === ($doppelt = buchung_speichern($firma, null, $eingabe, 'gleich')[0]), true);
buchung_verwerfen($firma, $doppelt);
$monate = array_values(buchmonate($firma));
ok('Monate nur der Reihe nach', meldung(fn () => monat_sperren($firma, $monate[1]['id'])), 'Monate werden der Reihe nach gesperrt.');
for ($i = 0; $i < 7; $i++) {
    monat_sperren($firma, $monate[$i]['id']);
}
ok('mit Entwurf nicht sperrbar', meldung(fn () => monat_sperren($firma, $monate[7]['id'])), 'In diesem Monat gibt es noch Entwürfe. Schreibe sie zuerst fest oder verwirf sie.');
ok('im gesperrten Monat wird nichts gebucht', $ausgabe('2025-02-10', 100, '6320', 'V0'), ['datum' => 'Der Monat Februar 2025 ist gesperrt.']);
ok('ohne Geschäftsjahr wird nichts gebucht', $ausgabe('2027-02-10', 100, '6320', 'V0'), ['datum' => 'Für dieses Datum gibt es kein Geschäftsjahr.']);

/* Stornieren */
$storno = buchung_laden($firma, $gegen = buchung_stornieren($firma, $buero));
ok('Storno aus gesperrtem Monat kommt in den nächsten offenen', [$storno['datum'], $storno['belegdatum'], array_column($storno['zeilen'], 'haben', 'konto_nummer'), buchung_stand(buchung_laden($firma, $buero))],
    ['2025-08-01', '2025-02-03', [6300 => 10000, 3100 => 1900, 1800 => 0], 'Storniert']);
ok('zweimal stornieren ergibt eine Gegenbuchung', buchung_stornieren($firma, $buero), $gegen);
ok('Storno und Entwurf lassen sich nicht stornieren', [meldung(fn () => buchung_stornieren($firma, $gegen)), meldung(fn () => buchung_stornieren($firma, $offen))], array_fill(0, 2, 'Diese Buchung lässt sich nicht stornieren.'));
ok('nach dem Storno ist der Betrag weg', $ende($liste('2025-01-01', '2025-12-31'))[6300], 5000);
ok('nur der letzte Monat lässt sich öffnen', [meldung(fn () => monat_oeffnen($firma, $monate[0]['id'], 'x')), meldung(fn () => monat_oeffnen($firma, $monate[6]['id'], 'Beleg vergessen'))], ['Öffnen lässt sich nur der zuletzt gesperrte Monat.', 'ging durch']);

/* Steuer und Konten */
ok('falsche Steuer', [$ausgabe('2025-10-01', 100, '6300', 'U19'), $einnahme('2025-10-01', 100, '4000', 'V19'), $buche('fach', '2025-10-01', ['zeilen' => [['1800', 100, 0, 'V19'], ['1700', 0, 100, '']]])],
    [['steuer' => 'Der Steuerschlüssel U19 passt nicht zum Konto 6300.'], ['steuer' => 'Der Steuerschlüssel V19 passt nicht zum Konto 4000.'], ['zeile0' => 'Der Steuerschlüssel V19 passt nicht zum Konto 1800.']]);
$v19 = steuerschluessel($firma)[$s['V19']];
steuerschluessel_speichern($firma, $v19, ['bis' => '2025-12-31'] + array_diff_key($v19, ['id' => 1, 'firma' => 1]));
ok('abgelaufener Schlüssel gilt nur für alte Tage', [is_int($ausgabe('2025-12-31', 11900, '6300', 'V19')), $ausgabe('2026-01-01', 11900, '6300', 'V19')], [true, ['steuer' => 'Der Steuerschlüssel V19 gilt an diesem Tag nicht.']]);
$porto = buchkonto_laden($firma, $k['6320']);
buchkonto_speichern($firma, $porto, array_intersect_key($porto, ['nummer' => 1, 'name' => 1, 'art' => 1, 'kategorie' => 1, 'rolle' => 1, 'steuer' => 1, 'fremdnummer' => 1]), false);
ok('abgeschaltetes Konto', $ausgabe('2025-10-01', 100, '6320', 'V0'), ['konto' => 'Das Konto 6320 ist abgeschaltet.']);
$klein = firma_anlegen('Klein', ['beginn' => '2025-07-15', 'ende' => '2025-12-31', 'gewinn' => 'euer', 'umsatzsteuer' => 'klein', 'versteuerung' => 'ist'], true);
$kk = array_column(buchkonten($klein), 'id', 'nummer');
$ks = array_column(steuerschluessel($klein), 'id', 'kennung');
$kleine = fn (string $steuer): array => buchung_berechnen($klein, ['art' => 'ausgabe', 'datum' => '2025-07-15', 'konto' => $kk['6330'], 'geldkonto' => $kk['1800'], 'betrag' => 10000, 'steuer' => $ks[$steuer]]);
ok('Kleinunternehmer ohne Vorsteuer', $kleine('V19')[1], ['steuer' => 'Kleinunternehmer buchen ohne Umsatzsteuer und Vorsteuer.']);
ok('Kleinunternehmer schuldet die Steuer aus dem Ausland', array_map(fn (array $z): array => [$z['konto_nummer'], $z['soll'], $z['haben']], $kleine('R19')[0]), [['6330', 10000, 0], ['6330', 1900, 0], ['3530', 0, 1900], ['1800', 0, 10000]]);
ok('Konten einer anderen Firma', array_keys(buchung_berechnen($klein, ['art' => 'umbuchung', 'datum' => '2025-07-15', 'von' => $k['1800'], 'nach' => $kk['1700'], 'betrag' => 1])[1]), ['von']);
ok('Rumpfjahr und abweichendes Jahr', [count(buchmonate($klein)), jahr_problem('2025-07-01', '2026-06-30'), jahr_problem('2025-07-15', '2026-07-31'), jahr_problem('2025-01-01', '2025-12-30')],
    [6, null, 'Ein Geschäftsjahr hat höchstens zwölf Monate.', 'Ein Geschäftsjahr endet am letzten Tag eines Monats.']);
ok('Firma mit festen Buchungen bleibt', [meldung(fn () => firma_loeschen($firma)), meldung(fn () => firma_loeschen($klein)), count(buchfirmen())], ['Für diese Firma gibt es feste Buchungen. Sie muss aufbewahrt werden.', 'ging durch', 1]);

/* Einlesen */
$csv = "Nummer;Name;Art;Nummer beim Steuerbüro\n6300;Doppelt;Aufwand;\n7001;Sprudel & Söhne;Aufwandskonto;4650\n";
ok('Kontenplan einlesen', [kontenplan_einlesen($firma, $csv), array_column(buchkonten($firma), 'fremdnummer', 'nummer')['7001']], [[1, 1, null], '4650']);
$vorher = count(buchkonten($firma));
ok('ein Fehler, nichts eingelesen', [str_starts_with(meldung(fn () => kontenplan_einlesen($firma, "Nummer;Name;Art\n7002;Gut;Aufwand\n7003;Schlecht;Quatsch\n")), 'Zeile 3, Art: '), count(buchkonten($firma)) === $vorher], [true, true]);

/* Echtheit und Sicherung */
ok('Prüfsummen stimmen', buchhaltung_nachrechnen(), []);
$sicherung = buchsicherung_anlegen(buch_db(), 'taeglich');
$bestand = $ende($liste('2025-01-01', '2025-12-31'));
$um('2025-11-01', 777, '1800', '1700');
buchsicherung_zurueckspielen($sicherung, 'test@example.com');
ok('Sicherung zurückgespielt, mit Sperren und Eintrag', [$ende($liste('2025-01-01', '2025-12-31')) === $bestand, buchhaltung_nachrechnen(), meldung(fn () => buch_db()->exec('DELETE FROM verlauf')),
    buch_abfrage('SELECT aktion FROM verlauf ORDER BY id DESC LIMIT 1')->fetchColumn(), count(array_filter(buchsicherungen(), fn (array $s): bool => $s['art'] === 'zurueck'))], [true, [], 'Datenbank', 'Sicherung zurückgespielt', 1]);
$website = sicherung_anlegen(db(), 'taeglich');
$um('2025-11-01', 555, '1800', '1700');
$anzahl = (int) buch_abfrage('SELECT COUNT(*) FROM buchungen')->fetchColumn();
sicherung_zurueckspielen($website);
ok('Sicherung der Website ändert keine Buchung', (int) buch_abfrage('SELECT COUNT(*) FROM buchungen')->fetchColumn(), $anzahl);
$ordner = buchsicherungen_ordner();
foreach (['2020-03-01-010000-taeglich', '2020-03-02-010000-zurueck', date('Y-m-01-000001', strtotime('first day of -3 months')) . '-taeglich', date('Y-m-02-000001', strtotime('first day of -3 months')) . '-taeglich'] as $name) {
    touch($ordner . '/' . $name . '.sqlite');
}
buchhaltung_sichern();
ok('alte Sicherungen: Monatserste und „zurueck“ bleiben', array_map(fn (string $n): bool => is_file($ordner . '/' . $n . '.sqlite'), ['2020-03-01-010000-taeglich', '2020-03-02-010000-zurueck',
    date('Y-m-01-000001', strtotime('first day of -3 months')) . '-taeglich', date('Y-m-02-000001', strtotime('first day of -3 months')) . '-taeglich']), [false, true, true, false]);
// Jemand ändert die Datei am Backend vorbei und entfernt dafür die Sperre.
buch_db()->exec('DROP TRIGGER zeile_fest');
buch_db()->exec("UPDATE zeilen SET soll = soll + 1 WHERE id = (SELECT MIN(id) FROM zeilen WHERE buchung = $rechnung AND soll > 0)");
buchhaltung_pruefen();
ok('Änderung am Backend vorbei fällt auf', [count(buchpruefung_stand()['probleme']), str_contains(buchpruefung_stand()['probleme'][0], 'Ab Buchung Nummer 2 ')], [1, true]);
