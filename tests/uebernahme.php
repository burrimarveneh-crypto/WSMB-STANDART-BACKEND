<?php
declare(strict_types=1);

/* Übernahme aus „Zahlung“ und Umstellung einer älteren Datenbank. Aufruf durch belege.sh. */
require 'public/app/bootstrap.php';
require 'tests/buchhilfe.php';

$j = date('Y');
$heute = date('Y-m-d');
// Eine Datenbank von vor den Belegen: ohne Posten, das Wartekonto noch ohne Verwendung.
$alt = new PDO('sqlite:' . daten_pfad('buchhaltung.sqlite'));
$alt->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$alt->exec((string) file_get_contents('public/app/buchhaltung/001_grundlage.sql'));
$alt->exec("PRAGMA user_version = 1; INSERT INTO firmen (id, name, angelegt_am) VALUES (1, 'Alt', 1);
    INSERT INTO jahre (id, firma, beginn, ende, gewinn, umsatzsteuer, versteuerung) VALUES (1, 1, '2024-01-01', '2024-12-31', 'euer', 'normal', 'ist'); INSERT INTO monate (id, jahr, beginn, ende) VALUES (1, 1, '2024-01-01', '2024-01-31');
    INSERT INTO konten (id, firma, nummer, name, art, kategorie, rolle) VALUES (1, 1, '1600', 'F', 'aktiv', 'Forderungen', 'forderung'), (2, 1, '4000', 'E', 'ertrag', 'Einnahmen', ''), (3, 1, '3600', 'W', 'steuer', 'Umsatzsteuer', '');
    INSERT INTO buchungen (id, firma, monat, jahr, datum, belegdatum, belegnummer, text, vorgang, eingabe, erstellt_von, erstellt_am) VALUES (1, 1, 1, 1, '2024-01-05', '2024-01-05', 'A1', 'Alt', 'v1', '{}', 'x', 1);
    INSERT INTO zeilen (buchung, position, konto, soll, haben, konto_nummer, konto_name) VALUES (1, 1, 1, 500, 0, '1600', 'F'), (1, 2, 2, 0, 500, '4000', 'E')");
$alt = null;
ok('alte Datenbank bekommt offene Rechnungen', [posten_zu_buchung(1)['offen'], posten_zu_buchung(1)['nummer'], buchkonto_laden(1, 3)['rolle'], (int) buch_db()->query('PRAGMA user_version')->fetchColumn()], [500, 'A1', 'ust-offen', (int) basename((string) max(glob('public/app/buchhaltung/*.sql')))]);

[$firma, $k, , $buche] = testfirma('Ist', ['beginn' => "$j-01-01", 'ende' => "$j-12-31", 'gewinn' => 'euer', 'umsatzsteuer' => 'normal', 'versteuerung' => 'ist']);
abfrage('INSERT INTO konten (name, inhaber, strasse, plz, ort, iban, umsatzsteuer) VALUES (?, ?, ?, ?, ?, ?, ?)', ['Eins', 'Eva', 'Ring 3', '20095', 'Hamburg', 'DE89370400440532013000', UMSATZSTEUER_NORMAL]);
abfrage("INSERT INTO kunden (status, art, vorname, nachname, email, strasse, plz, ort, erstellt_am, geaendert_am) VALUES ('Aktiv', 'Privatperson', 'Max', 'Muster', 'max@example.com', 'Weg 1', '10115', 'Berlin', 1, 1)");
/** Eine ausgestellte Rechnung über 119,00 € mit 19 %. */
$rechnung = function (int $nr, string $datum = '', ?int $storno_zu = null) use ($j, $heute): int {
    $vor = $storno_zu ? -1 : 1;
    $inhalt = ['satz' => 19, 'netto' => $vor * 10000, 'steuer' => $vor * 1900, 'brutto' => $vor * 11900, 'empfaenger' => ['name' => 'Max Muster']] + ($storno_zu ? ['storno' => ['nummer' => 'R' . $storno_zu, 'datum' => $heute]] : []);
    abfrage('INSERT INTO rechnungen (nummer, jahr, laufend, kunde, konto, storno_zu, datum, faellig, bis, summe, inhalt) VALUES (?, ?, ?, 1, 1, ?, ?, ?, ?, ?, ?)',
        ['R' . $nr, $j, $nr, $storno_zu, $datum ?: $heute, $heute, $heute, $vor * 11900, json_encode($inhalt)]);
    return (int) db()->lastInsertId();
};
$zahlung = fn (int $rechnung, int $cent, string $art = 'Überweisung', string $stripe = '') => abfrage('INSERT INTO zahlungen (rechnung, tag, betrag, art, wer, zeit, stripe_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [$rechnung, $heute, $cent, $art, 'x', time(), $stripe]);
$abbuchung = fn (int $rechnung, string $stripe, int $test) => abfrage("INSERT INTO abbuchungen (rechnung, betrag, status, schluessel, stripe_id, test, zeit) VALUES (?, 11900, 'bezahlt', ?, ?, ?, 1)", [$rechnung, 'x' . $stripe, $stripe, $test]);
$buchungen = fn (string $nummer): array => array_map(fn (array $z): string => implode(' ', $z), buch_abfrage("SELECT konto_nummer, soll, haben FROM zeilen JOIN buchungen ON buchungen.id = buchung WHERE firma = ? AND belegnummer = ? ORDER BY buchung, position", [$firma, $nummer])->fetchAll());
$anzahl = fn (): int => (int) buch_abfrage('SELECT COUNT(*) FROM buchungen WHERE firma = ?', [$firma])->fetchColumn();
$texte = fn (): array => array_column(uebernahme_stand()['probleme'], 'text');

buchungen_uebernehmen();
ok('ohne Einstellung passiert nichts', $anzahl(), 0);
$rechnung(1);
$rechnung(2);
$rechnung(3, '', 2);
$zahlung(1, 5000);
$zahlung(1, 6900, 'Bar');
$vor = $rechnung(4, "$j-01-01");
abfrage("UPDATE rechnungen SET datum = ? WHERE id = ?", [($j - 1) . '-12-30', $vor]);
$zahlung($vor, 11900);
$test = $rechnung(5);
$abbuchung($test, 'pi_test', 1);
$zahlung($test, 11900, 'Abbuchung (Test)', 'pi_test');
$zahlung($test, -11900, 'Rückzahlung', 're_test');
$echt = $rechnung(6);
$abbuchung($echt, 'pi_echt', 0);
$zahlung($echt, 11900, 'Abbuchung', 'pi_echt');
uebernahme_speichern($firma, 1, ['ab' => "$j-01-01"] + array_map(fn (array $feld): int => $k[$feld[2]], UEBERNAHME_KONTEN));
buchungen_uebernehmen();
ok('alles übernommen, nichts fest', [$texte(), $anzahl(), (int) buch_abfrage("SELECT COUNT(*) FROM buchungen WHERE status = 'fest'")->fetchColumn()], [[], 9, 0]);
// Rechnung mit wartender Steuer, dann 50,00 per Bank und 69,00 bar: 19,00 * 50 / 119 = 7,98.
ok('Rechnung mit zwei Zahlungen', $buchungen('R1'), ['1600 11900 0', '4000 0 10000', '3600 0 1900', '1800 5000 0', '1600 0 5000', '3600 798 0', '3500 0 798', '1700 6900 0', '1600 0 6900', '3600 1102 0', '3500 0 1102']);
ok('Stornorechnung hebt alles auf', $buchungen('R3'), ['4000 10000 0', '3600 1900 0', '1600 0 11900']);
ok('Zahlung zu einer Rechnung von vorher ist die Einnahme', $buchungen('R4'), ['1800 11900 0', '4000 0 10000', '3500 0 1900']);
ok('Test bei Stripe ist kein Geld', $buchungen('R5'), ['1600 11900 0', '4000 0 10000', '3600 0 1900']);
ok('Abbuchung ist Geld unterwegs', array_slice($buchungen('R6'), 3), ['9100 11900 0', '1600 0 11900', '3600 1900 0', '3500 0 1900']);
buchungen_uebernehmen();
ok('zweiter Lauf legt nichts doppelt an', $anzahl(), 9);
ok('Akte des Kunden kennt die Buchungen', count(posten_zu_kunde(1)), 4);
$ids = array_column(buch_abfrage("SELECT id, belegnummer FROM buchungen WHERE firma = ?", [$firma])->fetchAll(), 'id', 'belegnummer');
buchung_verwerfen($firma, $ids['R3']);
buchungen_uebernehmen();
$ohne = $anzahl();
uebernahme_wiederholen($firma);
buchungen_uebernehmen();
ok('Verworfenes kommt erst auf Wunsch wieder', [$ohne, $anzahl()], [8, 9]);

/* Gebühren: Stripe ist nachgestellt */
stripe_schluessel_speichern(1, 'rk_test_gut1234567890');
file_put_contents(getenv('WSMB_ST') . '/stand.json', json_encode(['nummer' => 9, 'payment_intents' => ['pi_echt' => ['id' => 'pi_echt', 'latest_charge' => ['balance_transaction' => null]]], 'einmalig' => []]));
buchungen_uebernehmen();
$mit_testschluessel = is_file(getenv('WSMB_ST') . '/aufrufe');
stripe_schluessel_speichern(1, 'rk_live_gut1234567890');
buchungen_uebernehmen();
$frueh = $anzahl();
file_put_contents(getenv('WSMB_ST') . '/stand.json', json_encode(['nummer' => 9, 'payment_intents' => ['pi_echt' => ['id' => 'pi_echt', 'latest_charge' => ['balance_transaction' => ['fee' => 35, 'currency' => 'eur', 'created' => time()]]]], 'einmalig' => []]));
buchungen_uebernehmen();
$aufrufe = count(file(getenv('WSMB_ST') . '/aufrufe'));
buchungen_uebernehmen();
ok('Gebühr erst, wenn sie feststeht, und einmal', [$mit_testschluessel, $frueh, $anzahl(), $buchungen('pi_echt'), $aufrufe === count(file(getenv('WSMB_ST') . '/aufrufe'))], [false, 9, 10, ['6390 35 0', '9100 0 35'], true]);
$neu = $rechnung(7);
$abbuchung($neu, 'pi_neu', 0);
$zahlung($neu, 11900, 'Abbuchung', 'pi_neu');
stripe_schluessel_speichern(1, 'rk_live_falsch');
buchungen_uebernehmen();
ok('ohne Recht bei Stripe: Hinweis ohne Schlüssel, Zahlung trotzdem da', [count($texte()), str_starts_with($texte()[0], 'Gebühren von Stripe: '), str_contains($texte()[0], 'rk_live'), $anzahl()], [1, true, false, 12]);
stripe_schluessel_speichern(1, '');
buchungen_uebernehmen();

/* Gelöschte Zahlungen und Hindernisse */
foreach (['R6'] as $nummer) {
    foreach (buch_abfrage('SELECT id FROM buchungen WHERE firma = ? AND belegnummer = ? ORDER BY id', [$firma, $nummer])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        buchung_festschreiben($firma, $id);
    }
}
abfrage("DELETE FROM zahlungen WHERE stripe_id IN ('pi_echt', 'pi_neu')");
buchungen_uebernehmen();
ok('gelöschte Zahlung: Entwurf weg, feste Buchung wird gemeldet', [$anzahl(), count($texte()), str_contains($texte()[0], 'unter „Zahlung“ gelöscht')], [11, 1, true]);
buchung_stornieren($firma, buch_abfrage("SELECT id FROM buchungen WHERE firma = ? AND belegnummer = 'R6' AND storno_zu IS NULL ORDER BY id DESC", [$firma])->fetchColumn());
buch_abfrage('UPDATE konten SET aktiv = 0 WHERE id = ?', [$k['4000']]);
$rechnung(8);
buchungen_uebernehmen();
$gesperrt = $texte();
buch_abfrage('UPDATE konten SET aktiv = 1 WHERE id = ?', [$k['4000']]);
buchungen_uebernehmen();
ok('was nicht geht, wird gemeldet und später nachgeholt', [$gesperrt, $texte(), count($buchungen('R8'))], [['Rechnung R8: Das Konto 4000 ist abgeschaltet.'], [], 3]);
ok('Verlauf nennt den Automaten, nicht den Benutzer', buch_abfrage("SELECT DISTINCT erstellt_von FROM buchungen WHERE firma = ? AND vorgang LIKE 'uebernahme-%'", [$firma])->fetchAll(PDO::FETCH_COLUMN), ['Automatisch']);
echo "Ende\n";
