<?php
declare(strict_types=1);

/*
 * Werte für die Umsatzsteuer-Voranmeldung, nur aus festen Buchungen. Gesendet wird nichts, der Benutzer tippt sie in ELSTER ein.
 * Die Kennzahl steht am Steuerschlüssel. Bei Istversteuerung zählt ein Umsatz mit der Zahlung, sonst mit der Rechnung. Vorsteuer zählt immer mit der Rechnung.
 * Kennzahlen und Zeilen stammen aus dem Vordruck USt 1 A für 2026 (BMF-Schreiben vom 29.12.2025). Vor jedem neuen Jahr vergleichen.
 */

/** Kennzahl => [Zeile, Name, passende Arten von Steuerschlüsseln, Kennzahl der Steuer oder 'elster', wenn ELSTER sie aus dem Betrag rechnet, Kennzahl der Vorsteuer]. */
const USTFELDER = [
    '81' => [13, 'Umsätze zu 19 %', ['umsatzsteuer'], 'elster', ''],
    '86' => [14, 'Umsätze zu 7 %', ['umsatzsteuer'], 'elster', ''],
    '87' => [15, 'Umsätze zu 0 %, zum Beispiel Solaranlagen', ['frei'], '', ''],
    '35' => [16, 'Umsätze zu anderen Steuersätzen', ['umsatzsteuer'], '36', ''],
    '41' => [19, 'Waren an Firmen in der EU', ['frei'], '', ''],
    '43' => [22, 'Waren nach außerhalb der EU und andere steuerfreie Umsätze mit Vorsteuerabzug', ['frei'], '', ''],
    '48' => [23, 'Steuerfreie Umsätze ohne Vorsteuerabzug, auch Kleinunternehmer', ['frei'], '', ''],
    '89' => [25, 'Waren aus der EU zu 19 %', ['eu'], 'elster', '61'],
    '93' => [26, 'Waren aus der EU zu 7 %', ['eu'], 'elster', '61'],
    '95' => [28, 'Waren aus der EU zu anderen Steuersätzen', ['eu'], '98', '61'],
    '46' => [30, 'Dienstleistungen von Firmen in der EU', ['empfaenger'], '47', '67'],
    '84' => [32, 'Andere Rechnungen, bei denen du die Steuer schuldest', ['empfaenger'], '85', '67'],
    '60' => [34, 'Umsätze, bei denen der Kunde die Steuer schuldet', ['frei'], '', ''],
    '21' => [35, 'Dienstleistungen an Firmen in der EU', ['frei'], '', ''],
    '45' => [36, 'Übrige Umsätze, die im Ausland zählen', ['frei'], '', ''],
    '66' => [38, 'Vorsteuer aus Rechnungen', ['vorsteuer'], '', '66'],
];
/** Kennzahl => [Zeile, Name]. Zieht sich von der Steuer ab. */
const USTVORSTEUER = [
    '66' => [38, 'Vorsteuer aus Rechnungen'],
    '61' => [39, 'Vorsteuer für Waren aus der EU'],
    '62' => [40, 'Einfuhrumsatzsteuer'],
    '67' => [41, 'Vorsteuer, wo du die Steuer selbst schuldest'],
];
/** Steuersatz, den eine Kennzahl verlangt. */
const USTFELD_SATZ = ['81' => 1900, '86' => 700, '89' => 1900, '93' => 700];
/** Diese Umsätze meldet auch bei Istversteuerung der Monat der Rechnung (§ 18b UStG). */
const USTFELDER_MIT_RECHNUNG = ['41', '21'];
const USTTURNUS = ['monat' => 'Jeden Monat', 'quartal' => 'Jedes Quartal', 'jahr' => 'Nur einmal im Jahr'];

/* ---------- Zeiträume ---------- */

/** Kalenderjahre, für die es Geschäftsjahre gibt, das neueste zuerst. */
function ustjahre(int $firma): array
{
    $jahre = buchjahre($firma);
    return $jahre ? range((int) substr(reset($jahre)['ende'], 0, 4), (int) substr(end($jahre)['beginn'], 0, 4)) : [];
}

/** ['turnus', 'dauerfrist', 'sonder'] für ein Kalenderjahr. Ohne eigene Angabe gilt die vom Jahr davor. */
function ustangaben(int $firma, int $jahr): array
{
    $angaben = buch_abfrage('SELECT * FROM ustangaben WHERE firma = ? AND jahr <= ? ORDER BY jahr DESC LIMIT 1', [$firma, $jahr])->fetch();
    return ['turnus' => $angaben['turnus'] ?? 'quartal', 'dauerfrist' => $angaben['dauerfrist'] ?? 0, 'sonder' => ($angaben['jahr'] ?? 0) === $jahr ? $angaben['sonder'] : 0];
}

function ustangaben_speichern(int $firma, int $jahr, array $werte): void
{
    transaktion(buch_db(), function () use ($firma, $jahr, $werte): void {
        $alt = ustangaben($firma, $jahr);
        buch_abfrage('INSERT INTO ustangaben (firma, jahr, turnus, dauerfrist, sonder) VALUES (?, ?, ?, ?, ?) ON CONFLICT (firma, jahr) DO UPDATE SET turnus = excluded.turnus, dauerfrist = excluded.dauerfrist, sonder = excluded.sonder',
            [$firma, $jahr, $werte['turnus'], $werte['dauerfrist'], $werte['sonder']]);
        if ($alt != $werte) {
            verlauf_schreiben($firma, 'Angaben zur Umsatzsteuer geändert', 'Umsatzsteuer ' . $jahr, array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        }
    });
}

/** Zeiträume eines Kalenderjahrs, immer mit dem ganzen Jahr am Ende: ['2026-03' => ['name', 'von', 'bis', 'faellig', 'sonder']]. */
function ustzeitraeume(int $jahr, array $angaben): array
{
    $zeiten = [];
    $laenge = ['monat' => 1, 'quartal' => 3, 'jahr' => 12][$angaben['turnus']];
    for ($monat = 1; $laenge < 12 && $monat <= 12; $monat += $laenge) {
        $von = sprintf('%04d-%02d-01', $jahr, $monat);
        $bis = date('Y-m-t', strtotime($von . ' +' . ($laenge - 1) . ' months'));
        $zeiten[$laenge === 1 ? substr($von, 0, 7) : $jahr . '-Q' . (intdiv($monat, 3) + 1)] = [
            'name' => $laenge === 1 ? buchmonat_name(['beginn' => $von]) : (intdiv($monat, 3) + 1) . '. Quartal ' . $jahr, 'von' => $von, 'bis' => $bis,
            'faellig' => werktag(date('Y-m-d', strtotime(substr($bis, 0, 8) . '10 +' . ($angaben['dauerfrist'] ? 2 : 1) . ' months'))), 'sonder' => $monat + $laenge > 12 ? $angaben['sonder'] : 0];
    }
    return $zeiten + [(string) $jahr => ['name' => 'Ganzes Jahr ' . $jahr, 'von' => $jahr . '-01-01', 'bis' => $jahr . '-12-31', 'faellig' => werktag(($jahr + 1) . '-07-31'), 'sonder' => 0]];
}

/** Fällt eine Frist auf ein Wochenende, gilt der Montag danach. Feiertage sind je nach Land verschieden und zählen hier nicht. */
function werktag(string $tag): string
{
    return tage_weiter($tag, [6 => 2, 7 => 1][(int) date('N', strtotime($tag))] ?? 0);
}

/* ---------- Berechnen ---------- */

/**
 * Rechnet einen Zeitraum aus. Gibt zurück:
 * - werte: [Kennzahl => Cent], Bemessungsgrundlagen in vollen Euro, mit '83' als Ergebnis. Was null ist, fehlt.
 * - gebucht: was nach den Steuerkonten zu zahlen wäre, auf den Cent
 * - bewegungen: [Kennzahl => [Buchung => Cent]], unklar: [Buchung => Grund]
 */
function umsatzsteuer_berechnen(int $firma, string $von, string $bis, int $sonder = 0): array
{
    $konten = buchkonten($firma);
    $schluessel = steuerschluessel($firma);
    $buchungen = buch_abfrage("SELECT b.id, b.storno_zu, p.id AS rechnung, a.posten AS zahlung, a.betrag FROM buchungen AS b
        LEFT JOIN posten AS p ON p.buchung = COALESCE(b.storno_zu, b.id) LEFT JOIN ausgleich AS a ON a.buchung = COALESCE(b.storno_zu, b.id)
        WHERE b.firma = ? AND b.status = 'fest' AND b.datum BETWEEN ? AND ? ORDER BY b.datum, b.folge", [$firma, $von, $bis])->fetchAll();
    $zeilen = buchungszeilen_laden("SELECT id FROM buchungen WHERE firma = ? AND status = 'fest' AND datum BETWEEN ? AND ?", [$firma, $von, $bis]);
    $rechnungen = posten_mit_zeilen(array_merge(array_column($buchungen, 'rechnung'), array_column($buchungen, 'zahlung')));
    $betraege = $unklar = [];
    $gebucht = 0;
    $dazu = function (string $feld, int $buchung, int $cent) use (&$betraege): void {
        $betraege[$feld][$buchung] = ($betraege[$feld][$buchung] ?? 0) + $cent;
    };
    foreach ($buchungen as $buchung) {
        $id = $buchung['id'];
        $eigene = $zeilen[$id] ?? [];
        $rechnung = $rechnungen[$buchung['zahlung'] ?? $buchung['rechnung'] ?? 0] ?? null;
        $mit_zahlung = $rechnung && $rechnung['art'] === 'forderung' && $rechnung['versteuerung'] === 'ist';
        // Diese Steuer wartet auf die Zahlung, der Umsatz dazu also auch.
        $wartet = [];
        foreach ($eigene as $zeile) {
            if ($zeile['steuer'] && $zeile['schluessel'] && $konten[$zeile['konto']]['rolle'] === 'ust-offen') {
                $wartet[$zeile['schluessel']] = true;
            }
        }
        $arten = array_map(fn (array $zeile): string => $konten[$zeile['konto']]['art'], $eigene);
        foreach ($eigene as $zeile) {
            $konto = $konten[$zeile['konto']];
            $s = $schluessel[$zeile['schluessel'] ?? 0] ?? null;
            $cent = $zeile['soll'] - $zeile['haben'];
            if (!$s) {
                if ($konto['art'] !== 'steuer' || $konto['rolle'] === 'ust-offen' || $konto['feld'] === 'finanzamt' || in_array('verrechnung', $arten, true) || array_unique($arten) === ['steuer']) {
                    continue;
                }
                if ($konto['feld'] === '62') {
                    $dazu('62', $id, $cent);
                    $gebucht -= $cent;
                } else {
                    $unklar[$id] = 'Auf das Konto ' . $konto['nummer'] . ' wurde ohne Steuerschlüssel gebucht.';
                }
                continue;
            }
            if ($s['art'] === 'ohne') {
                continue;
            }
            $verkauf = !STEUERARTEN[$s['art']][2];
            if (!$zeile['steuer']) {
                $spaeter = $verkauf && (isset($wartet[$s['id']]) || ($s['satz'] === 0 && $mit_zahlung && !in_array($s['feld'], USTFELDER_MIT_RECHNUNG, true)));
                if ($spaeter) {
                    continue;
                }
                if ($s['feld'] === '') {
                    $unklar[$id] = 'Beim Steuerschlüssel ' . $s['kennung'] . ' ist nicht festgelegt, in welche Zeile er gehört.';
                } elseif ($s['feld'] !== '66') {
                    $dazu($s['feld'], $id, $verkauf ? -$cent : $cent);
                }
            } elseif ($konto['art'] === 'steuer' && $konto['rolle'] !== 'ust-offen') {
                $gebucht -= $cent;
                if ($s['feld'] === '') {
                    $unklar[$id] = 'Beim Steuerschlüssel ' . $s['kennung'] . ' ist nicht festgelegt, in welche Zeile er gehört.';
                } elseif ($konto['kategorie'] === 'Vorsteuer') {
                    $dazu(USTFELDER[$s['feld']][4], $id, $cent);
                } else {
                    $dazu('steuer-' . $s['feld'], $id, -$cent);
                    if (isset($wartet[$s['id']]) && $rechnung) {
                        // Zur bezahlten Steuer gehört derselbe Anteil vom Netto der Rechnung.
                        [$netto, $steuer] = rechnung_anteile($rechnung, $s['id']);
                        $dazu($s['feld'], $id, $steuer ? anteilig($netto, -$cent, $steuer) : 0);
                    }
                }
            }
        }
        if ($buchung['zahlung'] && $mit_zahlung) {
            foreach ($rechnung['zeilen'] as $zeile) {
                $s = $schluessel[$zeile['schluessel'] ?? 0] ?? null;
                if (!$s || $s['art'] !== 'frei' || in_array($s['feld'], USTFELDER_MIT_RECHNUNG, true)) {
                    continue;
                }
                if ($s['feld'] === '') {
                    $unklar[$id] = 'Beim Steuerschlüssel ' . $s['kennung'] . ' ist nicht festgelegt, in welche Zeile er gehört.';
                    continue;
                }
                $dazu($s['feld'], $id, anteilig($zeile['haben'] - $zeile['soll'], $buchung['storno_zu'] ? -$buchung['betrag'] : $buchung['betrag'], $rechnung['betrag']));
            }
        }
    }
    $summen = array_map(array_sum(...), $betraege);
    $werte = [];
    $steuer = 0;
    foreach (USTFELDER as $feld => [, , , $steuerfeld]) {
        if ($feld === 66) {
            // Steht unten bei der Vorsteuer.
            continue;
        }
        // Centbeträge fallen weg, so verlangt es der Vordruck.
        $euro = intdiv($summen[$feld] ?? 0, 100) * 100;
        $werte[$feld] = $euro;
        if ($steuerfeld === 'elster') {
            $steuer += intdiv($euro * USTFELD_SATZ[$feld], 10000);
        } elseif ($steuerfeld !== '') {
            $werte[$steuerfeld] = $summen['steuer-' . $feld] ?? 0;
            $steuer += $werte[$steuerfeld];
        }
    }
    foreach (array_keys(USTVORSTEUER) as $feld) {
        $werte[$feld] = $summen[$feld] ?? 0;
        $steuer -= $werte[$feld];
    }
    $werte['39'] = $sonder;
    $werte = array_filter($werte) + ['83' => $steuer - $sonder];
    return ['werte' => $werte, 'gebucht' => $gebucht - $sonder, 'bewegungen' => $betraege, 'unklar' => $unklar];
}

/** Zeilen vieler Buchungen: [Buchung => Zeilen]. $auswahl ist eine Abfrage, die Nummern von Buchungen liefert. */
function buchungszeilen_laden(string $auswahl, array $werte): array
{
    $zeilen = [];
    foreach (buch_abfrage('SELECT * FROM zeilen WHERE buchung IN (' . $auswahl . ') ORDER BY buchung, position', $werte) as $zeile) {
        $zeilen[$zeile['buchung']][] = $zeile;
    }
    return $zeilen;
}

/** Offene Posten mit den Zeilen ihrer Rechnung ohne das Konto für die Forderung: [id => Posten + zeilen + versteuerung]. */
function posten_mit_zeilen(array $posten): array
{
    $rechnungen = [];
    foreach (array_chunk(array_unique(array_filter($posten)), 500) as $teil) {
        $platz = implode(', ', array_fill(0, count($teil), '?'));
        $zeilen = buchungszeilen_laden('SELECT buchung FROM posten WHERE id IN (' . $platz . ')', $teil);
        foreach (buch_abfrage('SELECT posten.*, ' . MONAT_STEUER . ' FROM posten JOIN buchungen ON buchungen.id = posten.buchung JOIN monate ON monate.id = buchungen.monat JOIN jahre ON jahre.id = monate.jahr WHERE posten.id IN (' . $platz . ')', $teil) as $eintrag) {
            $rechnungen[$eintrag['id']] = $eintrag + ['zeilen' => array_values(array_filter($zeilen[$eintrag['buchung']], fn (array $zeile): bool => $zeile['konto'] !== $eintrag['konto']))];
        }
    }
    return $rechnungen;
}

/** [Netto, Steuer] einer Ausgangsrechnung zu einem Steuerschlüssel. */
function rechnung_anteile(array $rechnung, int $schluessel): array
{
    $summe = [0, 0];
    foreach ($rechnung['zeilen'] as $zeile) {
        if ($zeile['schluessel'] === $schluessel) {
            $summe[$zeile['steuer']] += $zeile['haben'] - $zeile['soll'];
        }
    }
    return $summe;
}

/* ---------- Abgegeben ---------- */

/** Alle Meldungen eines Zeitraums, die neueste zuerst. */
function ustmeldungen(int $firma, string $zeitraum): array
{
    return array_map(fn (array $meldung): array => ['werte' => json_decode($meldung['werte'], true, 8, JSON_THROW_ON_ERROR)] + $meldung,
        buch_abfrage('SELECT * FROM ustmeldungen WHERE firma = ? AND zeitraum = ? ORDER BY id DESC', [$firma, $zeitraum])->fetchAll());
}

/** Hält fest, was gemeldet wurde. $gesehen: Prüfsumme der Werte, die der Benutzer vor sich hatte. */
function ustmeldung_speichern(int $firma, string $zeitraum, array $zeit, string $gesehen): void
{
    transaktion(buch_db(), function () use ($firma, $zeitraum, $zeit, $gesehen): void {
        if ($zeit['bis'] >= date('Y-m-d')) {
            throw new BuchungFehler('Dieser Zeitraum ist noch nicht vorbei.');
        }
        $werte = umsatzsteuer_berechnen($firma, $zeit['von'], $zeit['bis'], $zeit['sonder'])['werte'];
        if (!hash_equals(ustwerte_summe($werte), $gesehen)) {
            throw new BuchungFehler('Die Werte haben sich gerade geändert. Bitte vergleiche sie noch einmal.');
        }
        $letzte = ustmeldungen($firma, $zeitraum)[0] ?? null;
        if ($letzte && $letzte['werte'] == $werte) {
            return;
        }
        buch_abfrage('INSERT INTO ustmeldungen (firma, zeitraum, werte, wer, zeit) VALUES (?, ?, ?, ?, ?)', [$firma, $zeitraum, buch_json($werte), buch_wer(), time()]);
        verlauf_schreiben($firma, $letzte ? 'Umsatzsteuer berichtigt' : 'Umsatzsteuer als abgegeben vermerkt', $zeit['name'], [], ['Zahllast' => betrag_text($werte['83'])]);
    });
}

function ustwerte_summe(array $werte): string
{
    return hash('sha256', buch_json($werte));
}

/** Alle Zeiträume eines Kalenderjahrs mit 'zahllast', 'unklar' (Anzahl) und 'stand'. */
function ustuebersicht(int $firma, int $jahr): array
{
    $zeiten = ustzeitraeume($jahr, ustangaben($firma, $jahr));
    foreach ($zeiten as $schluessel => &$zeit) {
        $ergebnis = umsatzsteuer_berechnen($firma, $zeit['von'], $zeit['bis'], $zeit['sonder']);
        $zeit += ['zahllast' => $ergebnis['werte']['83'], 'unklar' => count($ergebnis['unklar']), 'stand' => ustzeitraum_stand($zeit, ustmeldungen($firma, (string) $schluessel)[0] ?? null, $ergebnis['werte'])];
    }
    return $zeiten;
}

/** ['text', 'farbe', 'offen'] zu einem Zeitraum. */
function ustzeitraum_stand(array $zeit, ?array $letzte, array $werte): array
{
    $heute = date('Y-m-d');
    return match (true) {
        $letzte && $letzte['werte'] != $werte => ['text' => 'Geändert', 'farbe' => ' farbe-rot', 'offen' => true],
        (bool) $letzte => ['text' => 'Abgegeben', 'farbe' => ' gut', 'offen' => false],
        $zeit['bis'] >= $heute => ['text' => 'Läuft noch', 'farbe' => '', 'offen' => false],
        $zeit['faellig'] < $heute => ['text' => 'Überfällig', 'farbe' => ' farbe-rot', 'offen' => true],
        default => ['text' => 'Fällig am ' . tag_text($zeit['faellig']), 'farbe' => '', 'offen' => true],
    };
}
