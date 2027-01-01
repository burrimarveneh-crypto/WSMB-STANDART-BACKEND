<?php
declare(strict_types=1);

/*
 * Kontenplan und Steuerschlüssel der Buchhaltung. Beides steht pro Firma in der Datenbank. Die Listen hier sind nur der Anfang für
 * eine neue Firma. Der Kontenplan ist ein eigener mit eigenen Nummern: Fremde Kontenrahmen wie SKR03 liegen nicht bei, sie lassen sich einlesen.
 */

/** Art => [Name, Seite, auf der das Konto wächst, Kategorien für Bilanz, Gewinn und EÜR]. */
const BUCHKONTO_ARTEN = [
    'aktiv' => ['Vermögen (Aktivkonto)', 'soll', ['Anlagevermögen', 'Umlaufvermögen', 'Rechnungsabgrenzung']],
    'passiv' => ['Schulden und Kapital (Passivkonto)', 'haben', ['Eigenkapital', 'Rückstellungen', 'Verbindlichkeiten', 'Rechnungsabgrenzung']],
    'ertrag' => ['Einnahmen (Ertragskonto)', 'haben', ['Umsatzerlöse', 'Sonstige Erträge']],
    'aufwand' => ['Ausgaben (Aufwandskonto)', 'soll', ['Material und Fremdleistungen', 'Personal', 'Räume', 'Fahrzeuge', 'Werbung und Reisen', 'Büro und Verwaltung', 'Abschreibungen', 'Zinsen', 'Steuern', 'Sonstige Ausgaben']],
    'steuer' => ['Steuerkonto', 'soll', ['Vorsteuer', 'Umsatzsteuer']],
    'verrechnung' => ['Verrechnungskonto', 'soll', ['Verrechnung']],
];
/** Wofür die einfachen Formulare ein Konto anbieten. */
const BUCHKONTO_ROLLEN = [
    '' => 'Keine',
    'geld' => 'Bank oder Kasse',
    'privat' => 'Privat bezahlt oder erhalten',
    'forderung' => 'Kunden haben noch nicht bezahlt',
    'verbindlichkeit' => 'Ich habe noch nicht bezahlt',
    'anlage' => 'Größere Anschaffungen',
    'ust-offen' => 'Umsatzsteuer, die erst mit der Zahlung fällig wird',
];
/** Rolle => dazu passende Arten. */
const ROLLE_ARTEN = ['geld' => ['aktiv', 'passiv'], 'privat' => ['aktiv', 'passiv'], 'forderung' => ['aktiv'], 'verbindlichkeit' => ['passiv'], 'anlage' => ['aktiv'], 'ust-offen' => ['steuer']];

/** Nummer => [Name, Art, Kategorie, Rolle, Steuerschlüssel, Zeile in EÜR oder Abschluss]. Die letzte Angabe steht in kontofelder(). */
const KONTENPLAN = [
    '1010' => ['Software und Lizenzen', 'aktiv', 'Anlagevermögen', 'anlage', 'V19', '131'],
    '1100' => ['Grundstücke und Gebäude', 'aktiv', 'Anlagevermögen', 'anlage', 'V0', '136'],
    '1200' => ['Maschinen und Werkzeuge', 'aktiv', 'Anlagevermögen', 'anlage', 'V19', '130'],
    '1300' => ['Fahrzeuge', 'aktiv', 'Anlagevermögen', 'anlage', 'V19', '130'],
    '1400' => ['Einrichtung und Geräte', 'aktiv', 'Anlagevermögen', 'anlage', 'V19', '130'],
    '1500' => ['Warenbestand', 'aktiv', 'Umlaufvermögen', '', '', 'vorraete'],
    '1600' => ['Forderungen an Kunden', 'aktiv', 'Umlaufvermögen', 'forderung', ''],
    '1700' => ['Kasse', 'aktiv', 'Umlaufvermögen', 'geld', ''],
    '1800' => ['Bank', 'aktiv', 'Umlaufvermögen', 'geld', ''],
    '1810' => ['Zweites Bankkonto', 'aktiv', 'Umlaufvermögen', 'geld', ''],
    '1900' => ['Sonstige Forderungen', 'aktiv', 'Umlaufvermögen', '', ''],
    '1950' => ['Im Voraus bezahlte Kosten', 'aktiv', 'Rechnungsabgrenzung', '', ''],
    '2000' => ['Eigenkapital', 'passiv', 'Eigenkapital', '', '', 'kapital'],
    '2100' => ['Private Entnahmen', 'passiv', 'Eigenkapital', '', '', 'privat'],
    '2200' => ['Private Einlagen', 'passiv', 'Eigenkapital', 'privat', '', 'privat'],
    '2300' => ['Gewinnvortrag', 'passiv', 'Eigenkapital', '', ''],
    '2400' => ['Rückstellungen', 'passiv', 'Rückstellungen', '', ''],
    '2500' => ['Darlehen', 'passiv', 'Verbindlichkeiten', '', ''],
    '2600' => ['Verbindlichkeiten bei Lieferanten', 'passiv', 'Verbindlichkeiten', 'verbindlichkeit', ''],
    '2700' => ['Löhne, Lohnsteuer und Sozialversicherung offen', 'passiv', 'Verbindlichkeiten', '', ''],
    '2900' => ['Sonstige Verbindlichkeiten', 'passiv', 'Verbindlichkeiten', '', ''],
    '2950' => ['Im Voraus erhaltene Einnahmen', 'passiv', 'Rechnungsabgrenzung', '', ''],
    '3100' => ['Vorsteuer 19 %', 'steuer', 'Vorsteuer', '', ''],
    '3110' => ['Vorsteuer 7 %', 'steuer', 'Vorsteuer', '', ''],
    '3120' => ['Vorsteuer aus Einkauf in der EU', 'steuer', 'Vorsteuer', '', ''],
    '3130' => ['Vorsteuer aus Steuerschuld des Empfängers', 'steuer', 'Vorsteuer', '', ''],
    '3140' => ['Einfuhrumsatzsteuer', 'steuer', 'Vorsteuer', '', '', '62'],
    '3500' => ['Umsatzsteuer 19 %', 'steuer', 'Umsatzsteuer', '', ''],
    '3510' => ['Umsatzsteuer 7 %', 'steuer', 'Umsatzsteuer', '', ''],
    '3520' => ['Umsatzsteuer aus Einkauf in der EU', 'steuer', 'Umsatzsteuer', '', ''],
    '3530' => ['Umsatzsteuer aus Steuerschuld des Empfängers', 'steuer', 'Umsatzsteuer', '', ''],
    '3600' => ['Umsatzsteuer noch nicht fällig', 'steuer', 'Umsatzsteuer', 'ust-offen', ''],
    '3900' => ['Umsatzsteuer an das Finanzamt', 'steuer', 'Umsatzsteuer', '', '', 'finanzamt'],
    '4000' => ['Einnahmen 19 %', 'ertrag', 'Umsatzerlöse', '', 'U19'],
    '4100' => ['Einnahmen 7 %', 'ertrag', 'Umsatzerlöse', '', 'U7'],
    '4200' => ['Einnahmen ohne Umsatzsteuer', 'ertrag', 'Umsatzerlöse', '', 'U0'],
    '4300' => ['Einnahmen von Firmen in der EU', 'ertrag', 'Umsatzerlöse', '', 'UEU'],
    '4400' => ['Einnahmen von außerhalb der EU', 'ertrag', 'Umsatzerlöse', '', 'UDR'],
    '4700' => ['Verkauf von Anschaffungen', 'ertrag', 'Sonstige Erträge', '', 'U19', '102'],
    '4800' => ['Zinsen erhalten', 'ertrag', 'Sonstige Erträge', '', 'U0'],
    '4900' => ['Sonstige Einnahmen', 'ertrag', 'Sonstige Erträge', '', 'U0'],
    '5000' => ['Waren und Material', 'aufwand', 'Material und Fremdleistungen', '', 'V19', '100'],
    '5100' => ['Fremdleistungen', 'aufwand', 'Material und Fremdleistungen', '', 'V19', '110'],
    '5500' => ['Löhne und Gehälter', 'aufwand', 'Personal', '', 'V0', '120'],
    '5510' => ['Sozialabgaben des Arbeitgebers', 'aufwand', 'Personal', '', 'V0', '120'],
    '5520' => ['Fortbildung', 'aufwand', 'Personal', '', 'V19', '281'],
    '6000' => ['Miete', 'aufwand', 'Räume', '', 'V0', '150'],
    '6010' => ['Strom, Gas und Wasser', 'aufwand', 'Räume', '', 'V19', '151'],
    '6020' => ['Reinigung und Instandhaltung', 'aufwand', 'Räume', '', 'V19', '151'],
    '6100' => ['Kraftstoff und Fahrzeugkosten', 'aufwand', 'Fahrzeuge', '', 'V19', '146'],
    '6110' => ['Kfz-Versicherung und Kfz-Steuer', 'aufwand', 'Fahrzeuge', '', 'V0', '145'],
    '6200' => ['Werbung', 'aufwand', 'Werbung und Reisen', '', 'V19', '224'],
    '6210' => ['Reisekosten', 'aufwand', 'Werbung und Reisen', '', 'V19', '221'],
    '6220' => ['Bewirtung, abziehbar', 'aufwand', 'Werbung und Reisen', '', 'V19', '175'],
    '6225' => ['Bewirtung, nicht abziehbar', 'aufwand', 'Werbung und Reisen', '', 'V19', '165'],
    '6230' => ['Geschenke', 'aufwand', 'Werbung und Reisen', '', 'V19', '174'],
    '6300' => ['Büromaterial', 'aufwand', 'Büro und Verwaltung', '', 'V19', '229'],
    '6310' => ['Telefon und Internet', 'aufwand', 'Büro und Verwaltung', '', 'V19', '280'],
    '6320' => ['Porto', 'aufwand', 'Büro und Verwaltung', '', 'V0', '229'],
    '6330' => ['Hosting und Software', 'aufwand', 'Büro und Verwaltung', '', 'V19', '228'],
    '6340' => ['Kleine Anschaffungen', 'aufwand', 'Büro und Verwaltung', '', 'V19', '132'],
    '6350' => ['Steuerberatung und Buchführung', 'aufwand', 'Büro und Verwaltung', '', 'V19', '194'],
    '6360' => ['Rechtsberatung', 'aufwand', 'Büro und Verwaltung', '', 'V19', '194'],
    '6370' => ['Versicherungen', 'aufwand', 'Büro und Verwaltung', '', 'V0', '223'],
    '6380' => ['Beiträge und Gebühren', 'aufwand', 'Büro und Verwaltung', '', 'V0', '223'],
    '6390' => ['Kontoführung und Zahlungsdienste', 'aufwand', 'Büro und Verwaltung', '', 'V0', '183'],
    '6500' => ['Abschreibungen', 'aufwand', 'Abschreibungen', '', '', '130'],
    '6510' => ['Abschreibungen auf Software', 'aufwand', 'Abschreibungen', '', '', '131'],
    '6520' => ['Abschreibungen auf Gebäude', 'aufwand', 'Abschreibungen', '', '', '136'],
    '6540' => ['Auflösung Sammelposten', 'aufwand', 'Abschreibungen', '', '', '137'],
    '6550' => ['Restwert verkaufter Anschaffungen', 'aufwand', 'Abschreibungen', '', '', '135'],
    '6600' => ['Zinsen gezahlt', 'aufwand', 'Zinsen', '', 'V0', '234'],
    '6700' => ['Betriebliche Steuern', 'aufwand', 'Steuern', '', 'V0', '223'],
    '6710' => ['Gewerbesteuer', 'aufwand', 'Steuern', '', 'V0', '168'],
    '6900' => ['Sonstige Ausgaben', 'aufwand', 'Sonstige Ausgaben', '', 'V19', '183'],
    '9000' => ['Anfangsbestände', 'verrechnung', 'Verrechnung', '', ''],
    '9100' => ['Geld unterwegs', 'verrechnung', 'Verrechnung', '', ''],
    '9800' => ['Übertrag des Gewinns', 'verrechnung', 'Verrechnung', '', '', 'ergebnis'],
    '9900' => ['Ungeklärt', 'verrechnung', 'Verrechnung', '', ''],
];

/** Art => [Name, Erklärung, gilt beim Einkauf]. */
const STEUERARTEN = [
    'vorsteuer' => ['Vorsteuer', 'Einkauf in Deutschland. Die Steuer steckt im Betrag und kommt auf das Vorsteuerkonto.', true],
    'umsatzsteuer' => ['Umsatzsteuer', 'Verkauf in Deutschland. Die Steuer steckt im Betrag und kommt auf das Umsatzsteuerkonto.', false],
    'eu' => ['Einkauf aus der EU', 'Waren von einer Firma in einem anderen EU-Land. Die Steuer kommt zum Betrag dazu, als Umsatzsteuer und zugleich als Vorsteuer.', true],
    'empfaenger' => ['Steuerschuld des Empfängers', 'Die Rechnung ist ohne Steuer, sie schuldet der Käufer. Die Steuer kommt zum Betrag dazu, als Umsatzsteuer und zugleich als Vorsteuer.', true],
    'ohne' => ['Einkauf ohne Vorsteuer', 'Es wird keine Steuer gebucht.', true],
    'frei' => ['Verkauf ohne Umsatzsteuer', 'Es wird keine Steuer gebucht.', false],
];

/** Kennung => [Name, Art, Satz, Vorsteuerkonto, Umsatzsteuerkonto, Kennzahl der Umsatzsteuer-Voranmeldung]. Die Sätze gelten seit dem 01.01.2021 wieder. */
const STEUERSCHLUESSEL = [
    'V19' => ['Vorsteuer 19 %', 'vorsteuer', 1900, '3100', '', '66'],
    'V7' => ['Vorsteuer 7 %', 'vorsteuer', 700, '3110', '', '66'],
    'V0' => ['Ohne Vorsteuer', 'ohne', 0, '', ''],
    'E19' => ['Waren aus der EU 19 %', 'eu', 1900, '3120', '3520', '89'],
    'E7' => ['Waren aus der EU 7 %', 'eu', 700, '3120', '3520', '93'],
    'D19' => ['Dienstleistung von einer Firma in der EU 19 %', 'empfaenger', 1900, '3130', '3530', '46'],
    'R19' => ['Rechnung ohne Steuer, Firma außerhalb der EU oder Bauleistung', 'empfaenger', 1900, '3130', '3530', '84'],
    'U19' => ['Umsatzsteuer 19 %', 'umsatzsteuer', 1900, '', '3500', '81'],
    'U7' => ['Umsatzsteuer 7 %', 'umsatzsteuer', 700, '', '3510', '86'],
    'U0' => ['Steuerfrei', 'frei', 0, '', '', '48'],
    'UEU' => ['Waren an Firmen in der EU', 'frei', 0, '', '', '41'],
    'UEL' => ['Dienstleistung an Firmen in der EU', 'frei', 0, '', '', '21'],
    'UDR' => ['Waren nach außerhalb der EU', 'frei', 0, '', '', '43'],
    'UDL' => ['Dienstleistung an Firmen außerhalb der EU', 'frei', 0, '', '', '45'],
    'U13' => ['Rechnung ohne Steuer, der Kunde schuldet sie', 'frei', 0, '', '', '60'],
];
const STEUERSCHLUESSEL_AB = '2021-01-01';

/* ---------- Konten ---------- */

/** Alle Konten einer Firma nach Nummer: [id => Konto]. */
function buchkonten(int $firma, bool $nur_aktive = false): array
{
    return array_column(buch_abfrage('SELECT * FROM konten WHERE firma = ?' . ($nur_aktive ? ' AND aktiv = 1' : '') . ' ORDER BY nummer', [$firma])->fetchAll(), null, 'id');
}

function buchkonto_laden(int $firma, int $id): ?array
{
    return buch_abfrage('SELECT * FROM konten WHERE firma = ? AND id = ?', [$firma, $id])->fetch() ?: null;
}

/** Die Seite, auf der das Konto wächst: soll oder haben. */
function konto_seite(array $konto): string
{
    return $konto['kategorie'] === 'Umsatzsteuer' ? 'haben' : BUCHKONTO_ARTEN[$konto['art']][1];
}

function konto_erfolg(array $konto): bool
{
    return in_array($konto['art'], ['ertrag', 'aufwand'], true);
}

function buchkonto_benutzt(int $id): bool
{
    return (bool) buch_abfrage('SELECT EXISTS (SELECT 1 FROM zeilen WHERE konto = ?)', [$id])->fetchColumn();
}

/** Kommt ein Konto oder Steuerschlüssel in festen Buchungen eines abgeschlossenen Geschäftsjahrs vor? */
function in_abschluss(string $spalte, int $id): bool
{
    return (bool) buch_abfrage('SELECT EXISTS (SELECT 1 FROM zeilen JOIN buchungen ON buchungen.id = buchung JOIN abschluesse ON abschluesse.jahr = buchungen.jahr AND geoeffnet IS NULL WHERE '
        . ['konto' => 'konto', 'schluessel' => 'schluessel'][$spalte] . ' = ?)', [$id])->fetchColumn();
}

/** Prüft ein Konto aus Formular oder Liste. Gibt [Werte, Fehlertexte] zurück. */
function buchkonto_pruefen(int $firma, array $eingaben, ?array $konto): array
{
    $kennungen = array_unique(array_column(steuerschluessel($firma), 'kennung'));
    [$werte, $fehler] = felder_pruefen([
        'nummer' => ['Nummer', 'text', 'pflicht' => true, 'muster' => ['/^\d{3,8}$/D', 'Bitte 3 bis 8 Ziffern eingeben.']],
        'name' => ['Name', 'text', 'pflicht' => true, 'max' => 80],
        'art' => ['Art', 'auswahl', 'pflicht' => true, 'optionen' => array_keys(BUCHKONTO_ARTEN)],
        'kategorie' => ['Kategorie', 'text'],
        'rolle' => ['Rolle', 'text'],
        'steuer' => ['Steuerschlüssel', 'auswahl', 'optionen' => $kennungen],
        'fremdnummer' => ['Nummer beim Steuerbüro', 'text', 'muster' => ['/^\d{3,9}$/D', 'Bitte 3 bis 9 Ziffern eingeben.']],
        'feld' => ['Zeile', 'text'],
        'automatik' => ['Automatik', 'auswahl', 'optionen' => ['ja', ...$kennungen]],
    ], $eingaben);
    if (!isset($fehler['art'])) {
        if ($werte['feld'] !== '' && !isset(kontofelder($werte['art'], $werte['rolle'])[$werte['feld']])) {
            $fehler['feld'] = 'Diese Zeile passt nicht zur Art des Kontos.';
        }
        if (!in_array($werte['kategorie'], BUCHKONTO_ARTEN[$werte['art']][2], true)) {
            $fehler['kategorie'] = 'Diese Kategorie passt nicht zur Art. Möglich: ' . implode(', ', BUCHKONTO_ARTEN[$werte['art']][2]) . '.';
        }
        if ($werte['rolle'] !== '' && !in_array($werte['art'], ROLLE_ARTEN[$werte['rolle']] ?? [], true)) {
            $fehler['rolle'] = 'Diese Verwendung passt nicht zur Art des Kontos.';
        }
        if ($konto && ($werte['nummer'] !== $konto['nummer'] || $werte['art'] !== $konto['art']) && buchkonto_benutzt($konto['id'])) {
            $fehler['nummer'] ??= 'Das Konto ist schon benutzt. Nummer und Art lassen sich nicht mehr ändern.';
        }
        // Bei Einnahmen und Ausgaben ordnet die Kategorie nur die Anzeige und ist bis zum Abschluss frei. Sonst hängen Umsatzsteuer, Bilanz und offene Rechnungen daran, auch die alten.
        if ($konto && buchkonto_benutzt($konto['id'])) {
            if ($werte['rolle'] !== $konto['rolle']) {
                $fehler['rolle'] ??= 'Das Konto ist schon benutzt, alte Auswertungen würden sich ändern. Lege dafür ein neues Konto an.';
            }
            if ($werte['kategorie'] !== $konto['kategorie'] && (!konto_erfolg($konto) || in_abschluss('konto', $konto['id']))) {
                $fehler['kategorie'] ??= 'Das Konto ist schon benutzt, alte Auswertungen würden sich ändern. Lege dafür ein neues Konto an.';
            }
            if ($werte['feld'] !== $konto['feld'] && in_abschluss('konto', $konto['id'])) {
                $fehler['feld'] ??= 'Mit diesem Konto wurde in einem abgeschlossenen Geschäftsjahr gebucht. Die Zeile bleibt deshalb, wie sie ist.';
            }
        }
    }
    if (!isset($fehler['nummer']) && buch_abfrage('SELECT EXISTS (SELECT 1 FROM konten WHERE firma = ? AND nummer = ? AND id <> ?)', [$firma, $werte['nummer'], $konto['id'] ?? 0])->fetchColumn()) {
        $fehler['nummer'] = 'Diese Nummer gibt es schon.';
    }
    return [$werte, $fehler];
}

/** Legt ein Konto an ($konto null) oder ändert es. $werte kommen aus buchkonto_pruefen(). */
function buchkonto_speichern(int $firma, ?array $konto, array $werte, bool $aktiv = true): int
{
    return transaktion(buch_db(), function () use ($firma, $konto, $werte, $aktiv): int {
        $werte['aktiv'] = (int) $aktiv;
        $spalten = array_keys($werte);
        if ($konto) {
            buch_abfrage('UPDATE konten SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $konto['id']]);
        } else {
            buch_abfrage('INSERT INTO konten (firma, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')', [$firma, ...array_values($werte)]);
        }
        $id = $konto['id'] ?? (int) buch_db()->lastInsertId();
        $alt = $konto ? array_intersect_key($konto, $werte) : [];
        if ($alt != $werte) {
            verlauf_schreiben($firma, $konto ? 'Konto geändert' : 'Konto angelegt', 'Konto ' . $werte['nummer'], array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        }
        return $id;
    });
}

/**
 * Liest einen Kontenplan aus einer CSV-Datei, ganz oder gar nicht. Vorhandene Nummern bleiben, wie sie sind.
 * Gibt [Anzahl neuer Konten, übersprungene, Fehlertext oder null] zurück.
 */
function kontenplan_einlesen(int $firma, string $inhalt): array
{
    [$zeilen, $problem] = csv_lesen($inhalt);
    if ($problem !== null) {
        return [0, 0, $problem];
    }
    $namen = ['nummer' => 'nummer', 'konto' => 'nummer', 'kontonummer' => 'nummer', 'name' => 'name', 'bezeichnung' => 'name', 'kontobezeichnung' => 'name',
        'art' => 'art', 'kontoart' => 'art', 'kategorie' => 'kategorie', 'steuer' => 'steuer', 'steuerschlüssel' => 'steuer', 'nummer beim steuerbüro' => 'fremdnummer'];
    $spalten = array_map(fn (string $name): string => $namen[mb_strtolower(trim($name))] ?? '', $zeilen[0]);
    if (array_diff(['nummer', 'name', 'art'], $spalten)) {
        return [0, 0, 'In der ersten Zeile müssen die Spalten Nummer, Name und Art stehen.'];
    }
    // „Aktiv“, „Aktivkonto“ und „aktiv“ meinen dasselbe.
    $art = fn (string $text): string => (string) preg_replace(['/s?konto$/u', '/^einnahmen$/u', '/^ausgaben$/u'], ['', 'ertrag', 'aufwand'], mb_strtolower(trim($text)));
    return transaktion(buch_db(), function () use ($firma, $zeilen, $spalten, $art): array {
        $da = array_flip(array_column(buchkonten($firma), 'nummer'));
        $neu = $uebersprungen = 0;
        $erste = null;
        foreach (array_slice($zeilen, 1) as $i => $zeile) {
            $werte = ['kategorie' => '', 'rolle' => '', 'steuer' => '', 'fremdnummer' => ''];
            foreach ($spalten as $spalte => $feld) {
                if ($feld !== '') {
                    $werte[$feld] = trim($zeile[$spalte] ?? '');
                }
            }
            if (isset($da[$werte['nummer']])) {
                $uebersprungen++;
                continue;
            }
            $werte['art'] = $art($werte['art']);
            unset($werte['feld']);
            if ($werte['kategorie'] === '') {
                $werte['kategorie'] = match ($werte['art']) {
                    'aktiv' => 'Umlaufvermögen', 'passiv' => 'Verbindlichkeiten', 'aufwand' => 'Sonstige Ausgaben', 'verrechnung' => 'Verrechnung',
                    'steuer' => str_contains(mb_strtolower($werte['name']), 'vorsteuer') ? 'Vorsteuer' : 'Umsatzsteuer', default => 'Umsatzerlöse',
                };
            }
            [$werte, $fehler] = buchkonto_pruefen($firma, $werte, null);
            if ($fehler) {
                $feld = array_key_first($fehler);
                $erste = 'Zeile ' . ($i + 2) . ', ' . ['nummer' => 'Nummer', 'name' => 'Name', 'art' => 'Art', 'kategorie' => 'Kategorie', 'steuer' => 'Steuer', 'fremdnummer' => 'Nummer beim Steuerbüro'][$feld] . ': '
                    . ($feld === 'art' ? 'Möglich sind Aktiv, Passiv, Aufwand, Ertrag, Steuer und Verrechnung.' : ($feld === 'steuer' ? 'Diesen Steuerschlüssel gibt es nicht.' : $fehler[$feld]));
                break;
            }
            buch_abfrage('INSERT INTO konten (firma, nummer, name, art, kategorie, steuer, fremdnummer) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$firma, $werte['nummer'], $werte['name'], $werte['art'], $werte['kategorie'], $werte['steuer'], $werte['fremdnummer']]);
            $da[$werte['nummer']] = true;
            $neu++;
        }
        if ($erste !== null) {
            throw new BuchungFehler($erste . ' Es wurde nichts eingelesen.');
        }
        if ($neu) {
            verlauf_schreiben($firma, 'Kontenplan eingelesen', 'Kontenplan', [], ['neue Konten' => $neu]);
        }
        return [$neu, $uebersprungen, null];
    });
}

/* ---------- Steuerschlüssel ---------- */

/** Alle Steuerschlüssel einer Firma, mit $tag nur die, die an diesem Tag gelten: [id => Schlüssel]. */
function steuerschluessel(int $firma, string $tag = ''): array
{
    $alle = buch_abfrage('SELECT * FROM steuerschluessel WHERE firma = ? ORDER BY id', [$firma])->fetchAll();
    return array_column($tag === '' ? $alle : array_filter($alle, fn (array $s): bool => schluessel_gilt($s, $tag)), null, 'id');
}

function schluessel_gilt(array $schluessel, string $tag): bool
{
    return $schluessel['ab'] <= $tag && ($schluessel['bis'] === '' || $schluessel['bis'] >= $tag);
}

/** 1900 => „19 %“, 550 => „5,5 %“. */
function satz_text(int $satz): string
{
    return rtrim(rtrim(number_format($satz / 100, 2, ',', '.'), '0'), ',') . ' %';
}

function steuerschluessel_benutzt(int $id): bool
{
    return (bool) buch_abfrage('SELECT EXISTS (SELECT 1 FROM zeilen WHERE schluessel = ?)', [$id])->fetchColumn();
}

/** Prüft einen Steuerschlüssel aus dem Formular. Gibt [Werte, Fehlertexte] zurück. */
function steuerschluessel_pruefen(int $firma, array $eingaben, ?array $schluessel): array
{
    [$werte, $fehler] = felder_pruefen([
        'kennung' => ['Kürzel', 'text', 'pflicht' => true, 'muster' => ['/^[A-Z0-9]{1,8}$/D', 'Bitte 1 bis 8 Großbuchstaben oder Ziffern eingeben.']],
        'name' => ['Name', 'text', 'pflicht' => true, 'max' => 80],
        'art' => ['Art', 'auswahl', 'pflicht' => true, 'optionen' => array_keys(STEUERARTEN)],
        'satz' => ['Steuersatz', 'text', 'muster' => ['/^\d{1,2}(,\d{1,2})?$/D', 'Bitte eine Zahl wie 19 oder 5,5 eingeben.']],
        'vorsteuerkonto' => ['Vorsteuerkonto', 'text'],
        'umsatzsteuerkonto' => ['Umsatzsteuerkonto', 'text'],
        'ab' => ['Gilt ab', 'datum', 'pflicht' => true],
        'bis' => ['Gilt bis', 'datum'],
        'feld' => ['Zeile', 'text'],
        'datev' => ['Schlüssel bei DATEV', 'text'],
    ], $eingaben);
    if (($problem = datev_schluessel_problem($werte['datev'])) !== null) {
        $fehler['datev'] = $problem;
    }
    $art = isset($fehler['art']) ? '' : $werte['art'];
    if (!isset($fehler['satz'])) {
        [$ganz, $rest] = explode(',', $werte['satz'] . ',0');
        $werte['satz'] = (int) $ganz * 100 + (int) str_pad($rest, 2, '0');
        if ($art !== '' && in_array($art, ['ohne', 'frei'], true) !== ($werte['satz'] === 0)) {
            $fehler['satz'] = $werte['satz'] === 0 ? 'Bitte einen Steuersatz eingeben.' : 'Bei dieser Art gibt es keinen Steuersatz.';
        }
    }
    if ($art !== '' && !isset($fehler['satz']) && $werte['feld'] !== '' && (!in_array($art, USTFELDER[$werte['feld']][2] ?? [], true) || (USTFELD_SATZ[$werte['feld']] ?? $werte['satz']) !== $werte['satz'])) {
        $fehler['feld'] = 'Diese Zeile passt nicht zur Art oder zum Steuersatz.';
    }
    foreach (['vorsteuerkonto' => ['Vorsteuer', ['vorsteuer', 'eu', 'empfaenger']], 'umsatzsteuerkonto' => ['Umsatzsteuer', ['umsatzsteuer', 'eu', 'empfaenger']]] as $feld => [$kategorie, $arten]) {
        $konto = buchkonto_laden($firma, (int) $werte[$feld]);
        $werte[$feld] = $konto && in_array($art, $arten, true) ? $konto['id'] : null;
        if (in_array($art, $arten, true) && ($konto['kategorie'] ?? '') !== $kategorie) {
            $fehler[$feld] = 'Bitte ein Konto für die ' . $kategorie . ' auswählen.';
        }
    }
    if (!isset($fehler['ab']) && !isset($fehler['bis'])) {
        if ($werte['bis'] !== '' && $werte['bis'] < $werte['ab']) {
            $fehler['bis'] = 'Das Ende liegt vor dem Anfang.';
        }
        foreach (steuerschluessel($firma) as $id => $anderer) {
            if ($id !== ($schluessel['id'] ?? 0) && $anderer['kennung'] === $werte['kennung'] && ($werte['bis'] === '' || $anderer['ab'] <= $werte['bis']) && ($anderer['bis'] === '' || $anderer['bis'] >= $werte['ab'])) {
                $fehler['ab'] = 'Dieses Kürzel gilt in der Zeit schon. Trage beim alten Schlüssel zuerst ein, bis wann er gilt.';
            }
        }
    }
    if ($schluessel && !$fehler && steuerschluessel_benutzt($schluessel['id'])) {
        foreach (['kennung', 'art', 'satz', 'vorsteuerkonto', 'umsatzsteuerkonto', 'ab'] as $feld) {
            if ($werte[$feld] !== $schluessel[$feld]) {
                $fehler[$feld] = 'Mit diesem Schlüssel wurde schon gebucht. Lege für die Änderung einen neuen an.';
            }
        }
        if ($schluessel['feld'] !== '' && $werte['feld'] !== $schluessel['feld'] && in_abschluss('schluessel', $schluessel['id'])) {
            $fehler['feld'] = 'Mit diesem Schlüssel wurde in einem abgeschlossenen Geschäftsjahr gebucht. Die Zeile bleibt deshalb, wie sie ist.';
        }
        $letzte = (string) buch_abfrage('SELECT MAX(datum) FROM zeilen JOIN buchungen ON buchungen.id = buchung WHERE schluessel = ?', [$schluessel['id']])->fetchColumn();
        if ($werte['bis'] !== '' && $werte['bis'] < $letzte) {
            $fehler['bis'] = 'Mit diesem Schlüssel wurde noch am ' . tag_text($letzte) . ' gebucht.';
        }
    }
    return [$werte, $fehler];
}

function steuerschluessel_speichern(int $firma, ?array $schluessel, array $werte): void
{
    transaktion(buch_db(), function () use ($firma, $schluessel, $werte): void {
        $spalten = array_keys($werte);
        if ($schluessel) {
            buch_abfrage('UPDATE steuerschluessel SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $schluessel['id']]);
        } else {
            buch_abfrage('INSERT INTO steuerschluessel (firma, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')', [$firma, ...array_values($werte)]);
        }
        $alt = $schluessel ? array_intersect_key($schluessel, $werte) : [];
        if ($alt != $werte) {
            verlauf_schreiben($firma, $schluessel ? 'Steuerschlüssel geändert' : 'Steuerschlüssel angelegt', 'Steuerschlüssel ' . $werte['kennung'], array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        }
    });
}

/* ---------- Anfang für eine neue Firma ---------- */

/** Schreibt den mitgelieferten Kontenplan und die Steuerschlüssel in eine neue Firma. Läuft in der Transaktion von firma_anlegen(). */
function kontenplan_anlegen(int $firma): void
{
    $ids = ['' => null];
    foreach (KONTENPLAN as $nummer => $angaben) {
        [$name, $art, $kategorie, $rolle, $steuer] = $angaben;
        buch_abfrage('INSERT INTO konten (firma, nummer, name, art, kategorie, rolle, steuer, feld) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$firma, (string) $nummer, $name, $art, $kategorie, $rolle, $steuer, $angaben[5] ?? '']);
        $ids[$nummer] = (int) buch_db()->lastInsertId();
    }
    foreach (STEUERSCHLUESSEL as $kennung => $angaben) {
        [$name, $art, $satz, $vorsteuer, $umsatzsteuer] = $angaben;
        buch_abfrage('INSERT INTO steuerschluessel (firma, kennung, name, art, satz, vorsteuerkonto, umsatzsteuerkonto, ab, feld) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$firma, $kennung, $name, $art, $satz, $ids[$vorsteuer], $ids[$umsatzsteuer], STEUERSCHLUESSEL_AB, $angaben[5] ?? '']);
    }
}
