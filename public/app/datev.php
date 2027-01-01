<?php
declare(strict_types=1);

/*
 * Dateien im DATEV-Format für das Steuerbüro. Verglichen mit developer.datev.de am 31.12.2026: Kopfzeile 700, Buchungsstapel 13,
 * Kontenbeschriftungen 3. Alle Nummern kommen vom Steuerbüro, hier wird nie eine geraten.
 */

/** Wie die Steuer in der Datei steht. */
const DATEV_STEUER = [
    'fertig' => ['Fertig gebucht', 'Jede Buchung kommt genau so an, wie sie hier steht, die Steuer als eigene Zeile. Die Voranmeldung kommt dann nicht aus DATEV.'],
    'schluessel' => ['DATEV rechnet die Steuer', 'Die Beträge kommen brutto mit einem Steuerschlüssel an. DATEV kann damit auch die Voranmeldung machen. Geht nur bei Sollversteuerung.'],
];
const DATEV_MAX_SAETZE = 99999;
/** Hebt bei DATEV die Automatik eines Kontos auf. */
const DATEV_OHNE_AUTOMATIK = '40';
const DATEV_SPALTEN = 'Umsatz (ohne Soll/Haben-Kz);Soll/Haben-Kennzeichen;WKZ Umsatz;Kurs;Basis-Umsatz;WKZ Basis-Umsatz;Konto;Gegenkonto (ohne BU-Schlüssel);BU-Schlüssel;Belegdatum;Belegfeld 1;Belegfeld 2;Skonto;Buchungstext;Postensperre;Diverse Adressnummer;Geschäftspartnerbank;Sachverhalt;Zinssperre;Beleglink;'
    . 'Beleginfo - Art 1;Beleginfo - Inhalt 1;Beleginfo - Art 2;Beleginfo - Inhalt 2;Beleginfo - Art 3;Beleginfo - Inhalt 3;Beleginfo - Art 4;Beleginfo - Inhalt 4;Beleginfo - Art 5;Beleginfo - Inhalt 5;Beleginfo - Art 6;Beleginfo - Inhalt 6;Beleginfo - Art 7;Beleginfo - Inhalt 7;Beleginfo - Art 8;Beleginfo - Inhalt 8;'
    . 'KOST1 - Kostenstelle;KOST2 - Kostenstelle;Kost-Menge;EU-Land u. UStID (Bestimmung);EU-Steuersatz (Bestimmung);Abw. Versteuerungsart;Sachverhalt L+L;Funktionsergänzung L+L;BU 49 Hauptfunktionstyp;BU 49 Hauptfunktionsnummer;BU 49 Funktionsergänzung;'
    . 'Zusatzinformation - Art 1;Zusatzinformation- Inhalt 1;Zusatzinformation - Art 2;Zusatzinformation- Inhalt 2;Zusatzinformation - Art 3;Zusatzinformation- Inhalt 3;Zusatzinformation - Art 4;Zusatzinformation- Inhalt 4;Zusatzinformation - Art 5;Zusatzinformation- Inhalt 5;'
    . 'Zusatzinformation - Art 6;Zusatzinformation- Inhalt 6;Zusatzinformation - Art 7;Zusatzinformation- Inhalt 7;Zusatzinformation - Art 8;Zusatzinformation- Inhalt 8;Zusatzinformation - Art 9;Zusatzinformation- Inhalt 9;Zusatzinformation - Art 10;Zusatzinformation- Inhalt 10;'
    . 'Zusatzinformation - Art 11;Zusatzinformation- Inhalt 11;Zusatzinformation - Art 12;Zusatzinformation- Inhalt 12;Zusatzinformation - Art 13;Zusatzinformation- Inhalt 13;Zusatzinformation - Art 14;Zusatzinformation- Inhalt 14;Zusatzinformation - Art 15;Zusatzinformation- Inhalt 15;'
    . 'Zusatzinformation - Art 16;Zusatzinformation- Inhalt 16;Zusatzinformation - Art 17;Zusatzinformation- Inhalt 17;Zusatzinformation - Art 18;Zusatzinformation- Inhalt 18;Zusatzinformation - Art 19;Zusatzinformation- Inhalt 19;Zusatzinformation - Art 20;Zusatzinformation- Inhalt 20;'
    . 'Stück;Gewicht;Zahlweise;Forderungsart;Veranlagungsjahr;Zugeordnete Fälligkeit;Skontotyp;Auftragsnummer;Buchungstyp;USt-Schlüssel (Anzahlungen);EU-Land (Anzahlungen);Sachverhalt L+L (Anzahlungen);EU-Steuersatz (Anzahlungen);Erlöskonto (Anzahlungen);Herkunft-Kz;Buchungs GUID;KOST-Datum;SEPA-Mandatsreferenz;'
    . 'Skontosperre;Gesellschaftername;Beteiligtennummer;Identifikationsnummer;Zeichnernummer;Postensperre bis;Bezeichnung SoBil-Sachverhalt;Kennzeichen SoBil-Buchung;Festschreibung;Leistungsdatum;Datum Zuord. Steuerperiode;Fälligkeit;Generalumkehr (GU);Steuersatz;Land;Abrechnungsreferenz;BVV-Position;'
    . 'EU-Land u. UStID (Ursprung);EU-Steuersatz (Ursprung);Abw. Skontokonto';

/* ---------- Angaben des Steuerbüros ---------- */

/** Ohne Eintrag sind Beraternummer und Mandantennummer leer. */
function steuerbuero_laden(int $firma): array
{
    return buch_abfrage('SELECT * FROM steuerbuero WHERE firma = ?', [$firma])->fetch() ?: ['firma' => $firma, 'berater' => '', 'mandant' => '', 'laenge' => 4, 'rahmen' => '', 'steuer' => 'fertig'];
}

function steuerbuero_pruefen(array $eingaben): array
{
    [$werte, $fehler] = felder_pruefen([
        'berater' => ['Beraternummer', 'text', 'pflicht' => true, 'muster' => ['/^[1-9]\d{3,6}$/D', 'Bitte 4 bis 7 Ziffern eingeben.']],
        'mandant' => ['Mandantennummer', 'text', 'pflicht' => true, 'muster' => ['/^[1-9]\d{0,4}$/D', 'Bitte 1 bis 5 Ziffern eingeben.']],
        'laenge' => ['Stellen der Konten', 'auswahl', 'pflicht' => true, 'optionen' => ['4', '5', '6', '7', '8']],
        'rahmen' => ['Kontenrahmen', 'text', 'muster' => ['/^\d\d$/D', 'Bitte zwei Ziffern eingeben, zum Beispiel 03 oder 04.']],
        'steuer' => ['Steuer', 'auswahl', 'pflicht' => true, 'optionen' => array_keys(DATEV_STEUER)],
    ], $eingaben);
    if (!isset($fehler['berater']) && (int) $werte['berater'] < 1001) {
        $fehler['berater'] = 'Eine Beraternummer beginnt bei 1001.';
    }
    return [$werte, $fehler];
}

function steuerbuero_speichern(int $firma, array $werte): void
{
    transaktion(buch_db(), function () use ($firma, $werte): void {
        $werte['laenge'] = (int) $werte['laenge'];
        $alt = array_diff_key(steuerbuero_laden($firma), ['firma' => 1]);
        buch_abfrage('INSERT INTO steuerbuero (firma, berater, mandant, laenge, rahmen, steuer) VALUES (:firma, :berater, :mandant, :laenge, :rahmen, :steuer)
            ON CONFLICT (firma) DO UPDATE SET berater = excluded.berater, mandant = excluded.mandant, laenge = excluded.laenge, rahmen = excluded.rahmen, steuer = excluded.steuer', ['firma' => $firma] + $werte);
        if ($alt != $werte) {
            verlauf_schreiben($firma, 'Angaben des Steuerbüros geändert', 'Übergabe', array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        }
    });
}

/** Rechnet DATEV die Steuer? Nur bei Sollversteuerung: Bei Istversteuerung bucht DATEV beim Bezahlen selbst um, und hier steht das schon in den Buchungen. */
function datev_rechnet_steuer(array $buero, array $jahr): bool
{
    return $buero['steuer'] === 'schluessel' && $jahr['umsatzsteuer'] === 'normal' && $jahr['versteuerung'] === 'soll' && !jahr_steuer_gemischt($jahr);
}

/** Liste zum Ausfüllen für das Steuerbüro: alle benutzten und alle eingeschalteten Konten, danach die Steuerschlüssel. */
function steuerbuero_liste(int $firma): array
{
    $zeilen = [['Art', 'Nummer', 'Name', 'Gilt ab', 'Nummer beim Steuerbüro', 'Automatik']];
    foreach (buch_abfrage('SELECT nummer, name, fremdnummer, automatik FROM konten WHERE firma = ? AND (aktiv = 1 OR EXISTS (SELECT 1 FROM zeilen WHERE konto = konten.id)) ORDER BY nummer', [$firma]) as $konto) {
        $zeilen[] = ['Konto', $konto['nummer'], $konto['name'], '', $konto['fremdnummer'], $konto['automatik']];
    }
    foreach (steuerschluessel($firma) as $schluessel) {
        $zeilen[] = ['Steuerschlüssel', $schluessel['kennung'], $schluessel['name'], tag_text($schluessel['ab']), $schluessel['datev'], ''];
    }
    return $zeilen;
}

/** Bereinigt Angaben zu einem Konto. Gibt [Automatik, Fehlertext oder null] zurück. */
function automatik_pruefen(string $text, array $schluessel): array
{
    $text = trim($text);
    if (in_array(mb_strtolower($text), ['', 'nein', 'ja'], true)) {
        return [mb_strtolower($text) === 'ja' ? 'ja' : '', null];
    }
    $text = mb_strtoupper($text);
    return in_array($text, array_column($schluessel, 'kennung'), true) ? [$text, null] : ['', 'Bei Automatik geht „ja“ oder das Kürzel eines Steuerschlüssels, zum Beispiel ' . (current($schluessel)['kennung'] ?? 'U19') . '.'];
}

function datev_schluessel_problem(string $wert): ?string
{
    return match (true) {
        $wert === '' => null,
        preg_match('/^\d{1,4}$/D', $wert) !== 1 => 'Bitte 1 bis 4 Ziffern eingeben.',
        ltrim($wert, '0') === DATEV_OHNE_AUTOMATIK => 'Die 40 setzt das Backend selbst ein, sie ist kein Steuerschlüssel.',
        default => null,
    };
}

/** Liest die ausgefüllte Liste, ganz oder gar nicht. Leere Felder ändern nichts. Gibt [geänderte Einträge, Fehlertext oder null] zurück. */
function steuerbuero_einlesen(int $firma, string $inhalt): array
{
    [$zeilen, $problem] = csv_lesen($inhalt);
    if ($problem !== null) {
        return [0, $problem];
    }
    $spalten = array_flip(array_map(fn (string $name): string => mb_strtolower(trim($name)), $zeilen[0]));
    foreach (['art', 'nummer', 'gilt ab', 'nummer beim steuerbüro', 'automatik'] as $name) {
        if (!isset($spalten[$name])) {
            return [0, 'In der ersten Zeile fehlt die Spalte „' . ['art' => 'Art', 'nummer' => 'Nummer', 'gilt ab' => 'Gilt ab', 'nummer beim steuerbüro' => 'Nummer beim Steuerbüro', 'automatik' => 'Automatik'][$name] . '“. Nimm die Liste, die du hier herunterlädst.'];
        }
    }
    return transaktion(buch_db(), function () use ($firma, $zeilen, $spalten): array {
        $konten = array_column(buchkonten($firma), null, 'nummer');
        $schluessel = steuerschluessel($firma);
        $anzahl = 0;
        foreach (array_slice($zeilen, 1) as $i => $zeile) {
            $feld = fn (string $name): string => trim($zeile[$spalten[$name]] ?? '');
            $abbruch = fn (string $text): never => throw new BuchungFehler('Zeile ' . ($i + 2) . ': ' . $text . ' Es wurde nichts eingelesen.');
            $fremd = $feld('nummer beim steuerbüro');
            if ($feld('art') === 'Konto') {
                $konto = $konten[$feld('nummer')] ?? $abbruch('Das Konto ' . $feld('nummer') . ' gibt es hier nicht.');
                [$automatik, $problem] = automatik_pruefen($feld('automatik'), $schluessel);
                if ($problem !== null || ($fremd !== '' && preg_match('/^\d{3,9}$/D', $fremd) !== 1)) {
                    $abbruch($problem ?? 'Die Nummer beim Steuerbüro hat 3 bis 9 Ziffern.');
                }
                $neu = array_filter(['fremdnummer' => $fremd, 'automatik' => $feld('automatik') === '' ? null : $automatik], fn (?string $wert): bool => $wert !== null && $wert !== '')
                    + (mb_strtolower($feld('automatik')) === 'nein' ? ['automatik' => ''] : []);
                $tabelle = ['konten', 'Konto geändert', 'Konto ' . $konto['nummer'], $konto];
            } elseif ($feld('art') === 'Steuerschlüssel') {
                $passend = array_filter($schluessel, fn (array $s): bool => $s['kennung'] === $feld('nummer') && in_array($feld('gilt ab'), [tag_text($s['ab']), $s['ab']], true));
                $eintrag = current($passend) ?: $abbruch('Den Steuerschlüssel ' . $feld('nummer') . ' ab ' . $feld('gilt ab') . ' gibt es hier nicht.');
                if (($problem = datev_schluessel_problem($fremd)) !== null) {
                    $abbruch($problem);
                }
                $neu = $fremd === '' ? [] : ['datev' => $fremd];
                $tabelle = ['steuerschluessel', 'Steuerschlüssel geändert', 'Steuerschlüssel ' . $eintrag['kennung'], $eintrag];
            } else {
                $abbruch('In der Spalte „Art“ steht „Konto“ oder „Steuerschlüssel“.');
            }
            [$name, $aktion, $was, $alt] = $tabelle;
            $neu = array_diff_assoc($neu, $alt);
            if ($neu) {
                buch_abfrage('UPDATE ' . $name . ' SET ' . implode(' = ?, ', array_keys($neu)) . ' = ? WHERE id = ?', [...array_values($neu), $alt['id']]);
                verlauf_schreiben($firma, $aktion, $was, array_intersect_key($alt, $neu), $neu);
                $anzahl++;
            }
        }
        return [$anzahl, null];
    });
}

/**
 * Was für die DATEV-Datei noch fehlt, bezogen auf die benutzten Konten und Schlüssel: [[Text, Adresse], …]. Leer heißt: Die Datei kann entstehen.
 * $auswahl: SQL, das die ids der Buchungen liefert, mit seinen Werten.
 */
function datev_fehlend(int $firma, array $jahr, string $auswahl, array $werte): array
{
    $buero = steuerbuero_laden($firma);
    if ($buero['berater'] === '') {
        return [['Beraternummer und Mandantennummer sind noch nicht eingetragen.', 'steuerbuero.php']];
    }
    $fehlt = [];
    foreach (buch_abfrage('SELECT id, nummer, name, fremdnummer FROM konten WHERE id IN (SELECT konto FROM zeilen WHERE buchung IN (' . $auswahl . ')) ORDER BY nummer', $werte)->fetchAll() as $konto) {
        if ($konto['fremdnummer'] === '') {
            $fehlt[] = ['Konto ' . $konto['nummer'] . ' ' . $konto['name'] . ': Nummer beim Steuerbüro fehlt', 'kontenplan.php?id=' . $konto['id']];
        } elseif (strlen(ltrim($konto['fremdnummer'], '0')) > $buero['laenge'] + 1 || (int) $konto['fremdnummer'] === 0) {
            $fehlt[] = ['Konto ' . $konto['nummer'] . ' ' . $konto['name'] . ': Die Nummer ' . $konto['fremdnummer'] . ' passt nicht zu ' . $buero['laenge'] . ' Stellen', 'kontenplan.php?id=' . $konto['id']];
        }
    }
    if (datev_rechnet_steuer($buero, $jahr)) {
        foreach (buch_abfrage("SELECT DISTINCT s.id, s.kennung, s.name FROM zeilen JOIN steuerschluessel AS s ON s.id = zeilen.schluessel JOIN konten ON konten.id = zeilen.konto
            WHERE zeilen.steuer = 0 AND s.art <> 'ohne' AND s.datev = '' AND konten.automatik = '' AND buchung IN (" . $auswahl . ') ORDER BY s.kennung', $werte)->fetchAll() as $s) {
            $fehlt[] = ['Steuerschlüssel ' . $s['kennung'] . ' ' . $s['name'] . ': Schlüssel bei DATEV fehlt', 'steuerschluessel.php?id=' . $s['id']];
        }
    }
    return $fehlt;
}

/* ---------- Eine Buchung in Buchungssätze zerlegen ---------- */

/**
 * DATEV kennt nur Paare aus Konto und Gegenkonto. $posten: [[Konto, Cent], …], Soll positiv, zusammen null.
 * Gibt [[Konto im Soll, Konto im Haben, Cent], …] zurück. Gleich große Beträge kommen zuerst zusammen.
 */
function datev_paare(array $posten): array
{
    $soll = $haben = $paare = [];
    foreach ($posten as [$konto, $cent]) {
        if ($cent > 0) {
            $soll[] = [$konto, $cent];
        } elseif ($cent < 0) {
            $haben[] = [$konto, -$cent];
        }
    }
    foreach ($soll as $i => [$konto, $cent]) {
        foreach ($haben as $j => [$gegen, $anderer]) {
            if ($cent === $anderer) {
                $paare[] = [$konto, $gegen, $cent];
                unset($soll[$i], $haben[$j]);
                break;
            }
        }
    }
    while ($soll && $haben) {
        $i = array_key_first($soll);
        $j = array_key_first($haben);
        $cent = min($soll[$i][1], $haben[$j][1]);
        $paare[] = [$soll[$i][0], $haben[$j][0], $cent];
        $soll[$i][1] -= $cent;
        $haben[$j][1] -= $cent;
        if ($soll[$i][1] === 0) {
            unset($soll[$i]);
        }
        if ($haben[$j][1] === 0) {
            unset($haben[$j]);
        }
    }
    if ($soll || $haben) {
        throw new RuntimeException('Eine Buchung geht für DATEV nicht auf.');
    }
    return $paare;
}

/** Buchungssätze, bei denen DATEV nichts rechnet: [['soll', 'haben', 'cent', 'bu'], …]. */
function datev_ohne_steuer(array $posten, array $konten): array
{
    return array_map(fn (array $paar): array => ['soll' => $paar[0], 'haben' => $paar[1], 'cent' => $paar[2],
        'bu' => $konten[$paar[0]]['automatik'] . $konten[$paar[1]]['automatik'] === '' ? '' : DATEV_OHNE_AUTOMATIK], datev_paare($posten));
}

/** Ein Schlüssel gilt für den ganzen Buchungssatz. Zu welchem der beiden Konten die Steuer gehört, ist nur klar, wenn das andere Geld, eine Rechnung oder Privates ist. */
function datev_eindeutig(array $konto, array $gegen): bool
{
    return !konto_erfolg($gegen) && (konto_erfolg($konto) || in_array($gegen['rolle'], ['geld', 'forderung', 'verbindlichkeit', 'privat'], true));
}

/**
 * Buchungssätze zu den Zeilen einer Buchung. Rechnet DATEV die Steuer, wird nachgerechnet, was dort auf welchem Konto ankommt.
 * Jeder Unterschied zu unserer Buchung, etwa ein Cent Rundung, kommt als eigener Satz dazu. So stimmen die Konten immer überein.
 * Gibt [Sätze, true wenn die Steuer trotz Einstellung fertig gebucht ist] zurück.
 */
function datev_saetze(array $zeilen, array $konten, array $schluessel, bool $mit_steuer): array
{
    $fertig = datev_ohne_steuer(array_map(fn (array $zeile): array => [$zeile['konto'], $zeile['soll'] - $zeile['haben']], $zeilen), $konten);
    if (!$mit_steuer) {
        return [$fertig, false];
    }
    $rest = [];
    $merke = function (?int $konto, int $cent) use (&$rest): void {
        $rest[(int) $konto] = ($rest[(int) $konto] ?? 0) + $cent;
    };
    $steuer = $andere = [];
    foreach ($zeilen as $zeile) {
        $cent = $zeile['soll'] - $zeile['haben'];
        $merke($zeile['konto'], $cent);
        if ($zeile['steuer']) {
            continue;
        }
        $s = $zeile['schluessel'] ? $schluessel[$zeile['schluessel']] : null;
        $automatik = $konten[$zeile['konto']]['automatik'];
        if (!$s || $s['art'] === 'ohne' || ($s['datev'] !== '' && (int) $s['datev'] === 0 && $automatik === '')) {
            if ($automatik !== '') {
                return [$fertig, (bool) array_filter(array_column($zeilen, 'steuerbetrag'))];
            }
            $andere[] = [$zeile['konto'], $cent];
            continue;
        }
        if ($automatik !== '' && $automatik !== $s['kennung']) {
            return [$fertig, true];
        }
        $im_betrag = in_array($s['art'], ['vorsteuer', 'umsatzsteuer'], true);
        $steuer[] = [$zeile['konto'], $im_betrag ? $cent + ($cent <=> 0) * $zeile['steuerbetrag'] : $cent, $s, $automatik === '' ? $s['datev'] : ''];
    }
    if (!$steuer) {
        return [$fertig, false];
    }
    $saetze = [];
    foreach ($steuer as [$konto, $offen, $s, $bu]) {
        while ($offen !== 0) {
            $gegen = array_filter($andere, fn (array $eine): bool => ($eine[1] <=> 0) === -($offen <=> 0) && datev_eindeutig($konten[$konto], $konten[$eine[0]]));
            if (!$gegen) {
                return [$fertig, true];
            }
            $i = array_search(-$offen, array_map(fn (array $eine): int => $eine[1], $gegen), true);
            $i = $i === false ? array_key_first($gegen) : $i;
            // Bleiben nur ein paar Cent aus einer Rundung übrig, trägt sie das letzte Gegenkonto. Der Ausgleich unten holt sie zurück.
            $cent = count($gegen) === 1 && abs($offen) - abs($andere[$i][1]) <= 5 ? abs($offen) : min(abs($offen), abs($andere[$i][1]));
            $seite = $offen <=> 0;
            $saetze[] = ['soll' => $seite > 0 ? $konto : $andere[$i][0], 'haben' => $seite > 0 ? $andere[$i][0] : $konto, 'cent' => $cent, 'bu' => $bu];
            $merke($andere[$i][0], $seite * $cent);
            if (in_array($s['art'], ['eu', 'empfaenger'], true)) {
                $anteil = steuer_auf_netto($cent, $s['satz']);
                $merke($konto, -$seite * $cent);
                $merke($s['vorsteuerkonto'], -$seite * $anteil);
                $merke($s['umsatzsteuerkonto'], $seite * $anteil);
            } else {
                $anteil = $s['satz'] ? steuer_im_brutto($cent, $s['satz']) : 0;
                $merke($konto, -$seite * ($cent - $anteil));
                if ($anteil) {
                    $merke($s['vorsteuerkonto'] ?? $s['umsatzsteuerkonto'], -$seite * $anteil);
                }
            }
            $andere[$i][1] += $seite * min($cent, abs($andere[$i][1]));
            $offen -= $seite * $cent;
        }
    }
    return [[...$saetze, ...datev_ohne_steuer(array_map(null, array_keys($rest), $rest), $konten)], false];
}

/* ---------- Dateien ---------- */

function datev_text(string $text, int $max): string
{
    $text = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($text)));
    return '"' . str_replace('"', '""', mb_substr($text, 0, $max)) . '"';
}

/** Belegfeld 1 kennt nur Buchstaben ohne Umlaute, Ziffern und wenige Zeichen. Anderes wird zum Bindestrich. */
function datev_belegfeld(string $text): string
{
    $text = strtr($text, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss']);
    return '"' . substr(trim((string) preg_replace('~[^A-Za-z0-9_$&%*+\-/]+~', '-', $text), '-'), 0, 36) . '"';
}

function datev_zeile(array $felder): string
{
    return mb_convert_encoding(implode(';', $felder), 'Windows-1252', 'UTF-8') . "\r\n";
}

/** Erste Zeile jeder Datei. $von und $bis nur beim Buchungsstapel. */
function datev_kopf(array $buero, array $jahr, string $kategorie, string $von = '', string $bis = ''): string
{
    $tag = fn (string $tag): string => str_replace('-', '', $tag);
    $stapel = $kategorie === '21';
    return datev_zeile(['"EXTF"', '700', $kategorie, $stapel ? '"Buchungsstapel"' : '"Kontenbeschriftungen"', $stapel ? '13' : '3', (new DateTimeImmutable())->format('YmdHisv'), '', '""',
        '"' . preg_replace('/\W/', '', PRODUKT) . '"', '""', $buero['berater'], $buero['mandant'], $tag($jahr['beginn']), (string) $buero['laenge'], $tag($von), $tag($bis),
        $stapel ? '"Buchungen ' . $tag($von) . '-' . $tag($bis) . '"' : '""', '""', $stapel ? '1' : '', $stapel ? '0' : '', $stapel ? '0' : '', $stapel ? '"EUR"' : '""', '', '""', '', '', '"' . $buero['rahmen'] . '"', '', '', '""', '""']);
}

/** Eine Zeile im Buchungsstapel mit 125 Feldern. $name: Nummer der Buchung, wie sie im Paket heißt. */
function datev_buchungssatz(array $satz, array $buchung, array $konten, string $name): string
{
    $felder = array_fill(1, substr_count(DATEV_SPALTEN, ';') + 1, '');
    $felder[1] = intdiv($satz['cent'], 100) . sprintf(',%02d', $satz['cent'] % 100);
    $felder[2] = '"S"';
    $felder[3] = '"EUR"';
    $felder[7] = ltrim($konten[$satz['soll']]['fremdnummer'], '0');
    $felder[8] = ltrim($konten[$satz['haben']]['fremdnummer'], '0');
    $felder[9] = $satz['bu'] === '' ? '' : '"' . str_pad($satz['bu'], 4, '0', STR_PAD_LEFT) . '"';
    $felder[10] = substr($buchung['datum'], 8, 2) . substr($buchung['datum'], 5, 2);
    $felder[11] = datev_belegfeld($buchung['belegnummer'] !== '' ? $buchung['belegnummer'] : $name);
    $felder[14] = datev_text($buchung['text'], 60);
    $felder[48] = '"Buchung"';
    $felder[49] = '"' . $name . '"';
    // 0: Das Steuerbüro darf den Stapel noch ändern. Leer hieße, dass DATEV ihn sofort festschreibt.
    $felder[114] = '0';
    return datev_zeile($felder);
}

function datev_beschriftungen(array $buero, array $jahr, array $konten): string
{
    $text = datev_kopf($buero, $jahr, '20') . datev_zeile(['Konto', 'Kontenbeschriftung', 'Sprach-ID', 'Kontenbeschriftung lang']);
    foreach (array_column($konten, null, 'fremdnummer') as $konto) {
        $text .= datev_zeile([ltrim($konto['fremdnummer'], '0'), datev_text($konto['name'], 40), '"de-DE"', datev_text($konto['name'], 300)]);
    }
    return $text;
}
