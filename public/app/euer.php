<?php
declare(strict_types=1);

/*
 * Einnahmenüberschussrechnung (§ 4 Abs. 3 EStG) und Gewinn nach Buchungen, nur aus festen Buchungen.
 * In der EÜR zählt, wann Geld geflossen ist: Eine Rechnung zählt erst mit ihrer Zahlung, bei einer Teilzahlung anteilig. Abschreibungen zählen mit ihrer Buchung.
 * Kennzahlen und Zeilen stammen aus dem Vordruck Anlage EÜR 2025. Zeilen anderer Jahre erst eintragen, wenn sie mit dem Vordruck verglichen sind.
 */

/** Kennzahl => [Gruppe, Zeile 2025, Name]. Gruppen: ein (Einnahme), aus (Ausgabe), nicht (nicht abziehbar, zählt nicht mit), privat (nur zur Angabe). */
const EUER_FELDER = [
    '111' => ['ein', 12, 'Einnahmen als Kleinunternehmer'],
    '112' => ['ein', 15, 'Einnahmen mit Umsatzsteuer, ohne die Steuer'],
    '103' => ['ein', 16, 'Einnahmen ohne Umsatzsteuer'],
    '140' => ['ein', 17, 'Vereinnahmte Umsatzsteuer'],
    '141' => ['ein', 18, 'Vom Finanzamt erstattete Umsatzsteuer'],
    '102' => ['ein', 19, 'Verkauf oder Entnahme von Anschaffungen'],
    '106' => ['ein', 20, 'Private Nutzung des Fahrzeugs'],
    '108' => ['ein', 21, 'Sonstige private Entnahmen von Sachen und Leistungen'],
    '100' => ['aus', 27, 'Waren und Material'],
    '110' => ['aus', 29, 'Fremdleistungen'],
    '120' => ['aus', 30, 'Personal'],
    '136' => ['aus', 31, 'Abschreibungen auf Gebäude'],
    '131' => ['aus', 32, 'Abschreibungen auf Software und Rechte'],
    '130' => ['aus', 33, 'Abschreibungen auf bewegliche Dinge'],
    '132' => ['aus', 36, 'Geringwertige Anschaffungen'],
    '137' => ['aus', 37, 'Auflösung Sammelposten'],
    '135' => ['aus', 38, 'Restwert verkaufter oder entsorgter Anschaffungen'],
    '150' => ['aus', 39, 'Miete und Pacht für Räume'],
    '151' => ['aus', 41, 'Sonstige Kosten für Räume'],
    '280' => ['aus', 43, 'Telefon und Internet'],
    '221' => ['aus', 44, 'Übernachtung und Nebenkosten auf Reisen'],
    '281' => ['aus', 45, 'Fortbildung'],
    '194' => ['aus', 46, 'Rechts- und Steuerberatung, Buchführung'],
    '222' => ['aus', 47, 'Miete und Leasing beweglicher Dinge, ohne Fahrzeuge'],
    '225' => ['aus', 48, 'Reparatur und Wartung, ohne Gebäude und Fahrzeuge'],
    '223' => ['aus', 49, 'Beiträge, Gebühren, Abgaben und Versicherungen'],
    '228' => ['aus', 50, 'Laufende EDV-Kosten'],
    '229' => ['aus', 51, 'Arbeitsmittel, zum Beispiel Bürobedarf und Porto'],
    '226' => ['aus', 52, 'Entsorgung'],
    '227' => ['aus', 53, 'Verpackung und Transport'],
    '224' => ['aus', 54, 'Werbung'],
    '232' => ['aus', 55, 'Zinsen für die Finanzierung von Anschaffungen'],
    '234' => ['aus', 56, 'Übrige Zinsen'],
    '185' => ['aus', 57, 'Gezahlte Vorsteuer'],
    '186' => ['aus', 58, 'An das Finanzamt gezahlte Umsatzsteuer'],
    '183' => ['aus', 60, 'Übrige Ausgaben'],
    '174' => ['aus', 62, 'Geschenke, abziehbar'],
    '164' => ['nicht', 62, 'Geschenke, nicht abziehbar'],
    '175' => ['aus', 63, 'Bewirtung, abziehbar'],
    '165' => ['nicht', 63, 'Bewirtung, nicht abziehbar'],
    '171' => ['aus', 64, 'Verpflegung auf Reisen'],
    '172' => ['aus', 65, 'Häusliches Arbeitszimmer, abziehbar'],
    '163' => ['aus', 66, 'Tagespauschale für die Arbeit zu Hause'],
    '177' => ['aus', 67, 'Sonstige beschränkt abziehbare Ausgaben, abziehbar'],
    '168' => ['nicht', 67, 'Sonstige nicht abziehbare Ausgaben, auch Gewerbesteuer'],
    '144' => ['aus', 68, 'Leasing von Fahrzeugen'],
    '145' => ['aus', 69, 'Kfz-Steuer, Versicherung und Maut'],
    '146' => ['aus', 70, 'Sonstige Fahrtkosten, zum Beispiel Kraftstoff'],
    '147' => ['aus', 71, 'Fahrten mit dem privaten Fahrzeug'],
    '122' => ['privat', 106, 'Private Entnahmen'],
    '123' => ['privat', 107, 'Private Einlagen'],
];
/** Diese Kennzahlen berechnet das Backend selbst, ein Konto lässt sich ihnen nicht zuordnen. */
const EUER_BERECHNET = ['111', '112', '103', '140', '141', '185', '186', '122', '123'];
/** Kosten, die typischerweise regelmäßig wiederkehren. Für sie gilt um den Jahreswechsel die 10-Tage-Regel (§ 11 EStG). */
const EUER_WIEDERKEHREND = ['120', '141', '144', '145', '150', '151', '186', '222', '223', '228', '232', '234', '280'];

const EUER_GRUPPEN = ['ein' => 'Einnahmen', 'aus' => 'Ausgaben', 'nicht' => 'Nicht abziehbar, zählt nicht mit', 'privat' => 'Zusätzliche Angaben'];

/** Womit sich ein Konto im Formular verbinden lässt, je nach Art: [Wert => Name]. */
function kontofelder(string $art, string $rolle = ''): array
{
    $namen = array_diff_key(array_map(fn (array $feld): string => $feld[2], EUER_FELDER), array_flip(EUER_BERECHNET));
    return match (true) {
        $art === 'ertrag' => array_filter($namen, fn (int $feld): bool => EUER_FELDER[$feld][0] === 'ein', ARRAY_FILTER_USE_KEY),
        $art === 'aufwand' => array_filter($namen, fn (int $feld): bool => EUER_FELDER[$feld][0] !== 'ein', ARRAY_FILTER_USE_KEY),
        $art === 'steuer' => ['62' => 'Einfuhrumsatzsteuer', 'finanzamt' => 'Zahlungen an das Finanzamt'],
        $rolle === 'anlage' => ANLAGE_ARTEN,
        $art === 'aktiv' => ['vorraete' => 'Vorräte'],
        $art === 'passiv' => ['kapital' => 'Eigenkapital, nimmt den Gewinn auf', 'privat' => 'Private Entnahmen und Einlagen'],
        $art === 'verrechnung' => ['ergebnis' => 'Übertrag des Gewinns'],
        default => [],
    };
}

/* ---------- Einnahmenüberschussrechnung ---------- */

/**
 * Alles, was in einem Zeitraum als Geld geflossen ist oder abgeschrieben wurde, nach Kennzahl.
 * $puffer: so viele Tage davor und danach kommen Bewegungen dazu, aber keine Hinweise.
 * Gibt [Bewegungen, Hinweise] zurück. Eine Bewegung: buchung, datum, feld, konto, betrag (positiv erhöht die Zeile).
 * Hinweise: konten (ohne Zeile), offen (Buchungen, bei denen nicht klar ist, ob Geld floss), ohne_wirkung (Konten, die hier nicht vorkommen).
 */
function euer_bewegungen(int $firma, string $von, string $bis, int $puffer = 0): array
{
    [$ab, $ende] = [tage_weiter($von, -$puffer), tage_weiter($bis, $puffer)];
    $konten = buchkonten($firma);
    $schluessel = steuerschluessel($firma);
    $buchungen = buch_abfrage("SELECT b.id, b.storno_zu, b.datum, " . MONAT_STEUER . ", p.id AS rechnung, p.betrag AS offen, a.posten AS zahlung FROM buchungen AS b
        JOIN buchungen AS erste ON erste.id = COALESCE(b.storno_zu, b.id) JOIN monate ON monate.id = erste.monat JOIN jahre ON jahre.id = monate.jahr
        LEFT JOIN posten AS p ON p.buchung = COALESCE(b.storno_zu, b.id) LEFT JOIN ausgleich AS a ON a.buchung = COALESCE(b.storno_zu, b.id)
        WHERE b.firma = ? AND b.status = 'fest' AND b.datum BETWEEN ? AND ? ORDER BY b.datum, b.folge", [$firma, $ab, $ende])->fetchAll();
    $zeilen = buchungszeilen_laden("SELECT id FROM buchungen WHERE firma = ? AND status = 'fest' AND datum BETWEEN ? AND ?", [$firma, $ab, $ende]);
    $rechnungen = posten_mit_zeilen(array_column($buchungen, 'zahlung'));
    $gezahlt = zahlungsverlauf(array_keys($rechnungen));
    $geld = fn (array $zeile): bool => in_array($konten[$zeile['konto']]['rolle'], ['geld', 'privat'], true);
    $cent = fn (array $zeile): int => $zeile['soll'] - $zeile['haben'];
    $bewegungen = [];
    $hinweise = ['konten' => [], 'offen' => [], 'ohne_wirkung' => []];
    $zwischen = $beruehrt = [];
    foreach ($buchungen as $buchung) {
        $id = $buchung['id'];
        $drin = $buchung['datum'] >= $von && $buchung['datum'] <= $bis;
        $mit_geld = array_filter($zeilen[$id] ?? [], $geld) !== [];
        $mit_erfolg = $buchung['zahlung'] || array_filter($zeilen[$id] ?? [], fn (array $zeile): bool => konto_erfolg($konten[$zeile['konto']]));
        foreach ($drin ? $zeilen[$id] ?? [] : [] as $zeile) {
            $konto = $konten[$zeile['konto']];
            if ($konto['art'] === 'verrechnung' || ($konto['kategorie'] === 'Umlaufvermögen' && $konto['rolle'] === '')) {
                $zwischen[$konto['id']] = ($zwischen[$konto['id']] ?? 0) + $cent($zeile);
                // Konten für Anfangsbestände kommen nie mit Einnahmen oder Ausgaben vor und werden deshalb nicht gemeldet.
                $beruehrt[$konto['id']] = ($beruehrt[$konto['id']] ?? false) || $mit_erfolg || $konto['art'] !== 'verrechnung';
            }
        }
        if ($buchung['zahlung']) {
            $rechnung = $rechnungen[$buchung['zahlung']];
            $eigene = array_values(array_filter($rechnung['zeilen'], fn (array $zeile): bool => !$geld($zeile)));
            $gesamt = abs(array_sum(array_map($cent, $eigene)));
            if ($gesamt === 0) {
                continue;
            }
            $sofort = $gesamt - abs($rechnung['betrag']);
            $richtung = $rechnung['betrag'] < 0 ? -1 : 1;
            [$davor, $danach] = array_map(fn (int $summe): array => abzug_verteilen($eigene, $sofort + $richtung * $summe, $gesamt), $gezahlt[$id]);
            $teile = array_map(fn (int $neu, int $alt): int => $neu - $alt, $danach, $davor);
        } else {
            $eigene = array_values(array_filter($zeilen[$id] ?? [], fn (array $zeile): bool => !$geld($zeile)));
            $teile = array_map($cent, $eigene);
            if ($buchung['rechnung']) {
                $ohne = array_values(array_filter($eigene, fn (array $zeile): bool => !in_array($konten[$zeile['konto']]['rolle'], ['forderung', 'verbindlichkeit'], true)));
                $gesamt = abs(array_sum(array_map($cent, $ohne)));
                $sofort = $gesamt - abs($buchung['offen']);
                // Gleich bezahlt wurde nur, was nicht als offen gebucht ist.
                $eigene = $ohne;
                $teile = $gesamt && $sofort ? abzug_verteilen($ohne, $sofort, $gesamt) : array_fill(0, count($ohne), 0);
            } else {
                // Steht einer Einnahme oder Ausgabe statt Geld ein anderes Konto gegenüber, ist vielleicht noch nichts geflossen.
                $erfolg = array_sum(array_map($cent, array_filter($eigene, fn (array $zeile): bool => konto_erfolg($konten[$zeile['konto']]))));
                $andere = array_filter($eigene, fn (array $zeile): bool => in_array($konten[$zeile['konto']]['art'], ['aktiv', 'passiv'], true) && $konten[$zeile['konto']]['rolle'] !== 'anlage'
                    && $konten[$zeile['konto']]['kategorie'] !== 'Eigenkapital' && $cent($zeile) * $erfolg < 0);
                if ($drin && $andere) {
                    $hinweise['offen'][] = $id;
                }
            }
        }
        // Ein Storno hebt auf, was damals galt.
        $klein = $buchung['umsatzsteuer'] === 'klein';
        $privat = 0;
        foreach ($eigene as $i => $zeile) {
            $konto = $konten[$zeile['konto']];
            $s = $schluessel[$zeile['schluessel'] ?? 0] ?? null;
            // Steuer, die der Empfänger schuldet, steht in keiner Rechnung. Sie zählt erst, wenn sie an das Finanzamt geht.
            if ($teile[$i] === 0 || ($zeile['steuer'] && $s && in_array($s['art'], ['eu', 'empfaenger'], true))) {
                continue;
            }
            if ($konto['kategorie'] === 'Eigenkapital') {
                $privat += $teile[$i];
                continue;
            }
            // Bei einem Storno gilt dieselbe Zeile wie bei der Buchung davor, nur mit Minus.
            $feld = $konto['feld'] === 'finanzamt' && !$mit_geld ? null : euer_feld($konto, $s, $klein, ($buchung['storno_zu'] && !$buchung['zahlung'] ? -1 : 1) * $teile[$i]);
            if ($feld === null) {
                if ($drin && $mit_geld && $konto['art'] === 'steuer' && $konto['rolle'] !== 'ust-offen') {
                    $zwischen[$konto['id']] = ($zwischen[$konto['id']] ?? 0) + $teile[$i];
                    $beruehrt[$konto['id']] = true;
                }
                continue;
            }
            if ($drin && $konto['art'] === 'aufwand' && $konto['feld'] === '') {
                $hinweise['konten'][$konto['id']] = true;
            }
            $bewegungen[] = ['buchung' => $id, 'datum' => $buchung['datum'], 'feld' => $feld, 'konto' => $konto['id'], 'betrag' => EUER_FELDER[$feld][0] === 'ein' ? -$teile[$i] : $teile[$i]];
        }
        $gegen = array_filter($zeilen[$id] ?? [], fn (array $zeile): bool => $konten[$zeile['konto']]['art'] !== 'verrechnung' && $konten[$zeile['konto']]['kategorie'] !== 'Eigenkapital');
        // Privat bezahlt ist eine Einlage, privat entnommen eine Entnahme. Anfangsbestände zählen nicht.
        $privat += array_sum(array_map($cent, array_filter($zeilen[$id] ?? [], fn (array $zeile): bool => $konten[$zeile['konto']]['rolle'] === 'privat')));
        if ($privat && $gegen) {
            $entnahme = ($buchung['storno_zu'] ? -$privat : $privat) > 0;
            $bewegungen[] = ['buchung' => $id, 'datum' => $buchung['datum'], 'feld' => $entnahme ? '122' : '123', 'konto' => 0, 'betrag' => $entnahme ? $privat : -$privat];
        }
    }
    $hinweise['konten'] = array_keys($hinweise['konten']);
    $hinweise['ohne_wirkung'] = array_filter(array_intersect_key($zwischen, array_filter($beruehrt)));
    return [$bewegungen, $hinweise];
}

/** Kennzahl für eine Buchungszeile oder null. $cent: Soll minus Haben. */
function euer_feld(array $konto, ?array $schluessel, bool $klein, int $cent): ?string
{
    return match (true) {
        $konto['art'] === 'ertrag' => $konto['feld'] ?: ($klein ? '111' : (($schluessel['art'] ?? '') === 'umsatzsteuer' ? '112' : '103')),
        $konto['art'] === 'aufwand' => $konto['feld'] ?: '183',
        $konto['art'] !== 'steuer' => null,
        $konto['feld'] === 'finanzamt' => $cent > 0 ? '186' : '141',
        $konto['feld'] === '62', ($schluessel['art'] ?? '') === 'vorsteuer' => '185',
        ($schluessel['art'] ?? '') === 'umsatzsteuer' => '140',
        default => null,
    };
}

/** Was vor und nach jeder festen Zahlung auf eine Rechnung bezahlt war, Stornos eingerechnet: [Buchung => [davor, danach]]. */
function zahlungsverlauf(array $posten): array
{
    $verlauf = $stand = [];
    foreach (array_chunk($posten, 500) as $teil) {
        foreach (buch_abfrage("SELECT b.id, a.posten, CASE WHEN b.storno_zu IS NULL THEN a.betrag ELSE -a.betrag END AS betrag FROM ausgleich AS a JOIN buchungen AS b ON b.id = a.buchung OR b.storno_zu = a.buchung
            WHERE b.status = 'fest' AND a.posten IN (" . implode(', ', array_fill(0, count($teil), '?')) . ') ORDER BY b.datum, b.folge', $teil) as $zahlung) {
            $davor = $stand[$zahlung['posten']] ?? 0;
            $stand[$zahlung['posten']] = $davor + $zahlung['betrag'];
            $verlauf[$zahlung['id']] = [$davor, $stand[$zahlung['posten']]];
        }
    }
    return $verlauf;
}

/**
 * Die ganze EÜR eines Geschäftsjahrs: ['felder' => [Kennzahl => Cent], 'einnahmen', 'ausgaben', 'gewinn', 'bewegungen', 'hinweise', 'wechsel'].
 * wechsel: regelmäßige Kosten um den Jahreswechsel, bei denen der Benutzer entscheidet, zu welchem Jahr sie zählen.
 */
function euer_berechnen(int $firma, array $jahr): array
{
    $jahre = buchjahre($firma);
    [$alle, $hinweise] = euer_bewegungen($firma, $jahr['beginn'], $jahr['ende'], 10);
    $wahl = buch_abfrage('SELECT buchung, jahr FROM euerjahre WHERE buchung IN (SELECT id FROM buchungen WHERE firma = ?)', [$firma])->fetchAll(PDO::FETCH_KEY_PAIR);
    $jahr_zum_tag = fn (string $tag): int => current(array_filter($jahre, fn (array $eines): bool => $eines['beginn'] <= $tag && $tag <= $eines['ende']))['id'] ?? 0;
    $felder = $bewegungen = $wechsel = [];
    foreach ($alle as $bewegung) {
        $eigenes = $jahr_zum_tag($bewegung['datum']);
        $gilt = $wahl[$bewegung['buchung']] ?? $eigenes;
        if ($gilt === $jahr['id']) {
            $felder[$bewegung['feld']] = ($felder[$bewegung['feld']] ?? 0) + $bewegung['betrag'];
            $bewegungen[] = $bewegung;
        }
        $nachbar = euer_nachbarjahr($jahre, $jahre[$eigenes], $bewegung['datum']);
        if (in_array($jahr['id'], [$eigenes, $nachbar], true) && (isset($wahl[$bewegung['buchung']]) || ($nachbar && in_array($bewegung['feld'], EUER_WIEDERKEHREND, true)))) {
            $wechsel[$bewegung['buchung']] = ['datum' => $bewegung['datum'], 'eigenes' => $eigenes, 'nachbar' => $nachbar, 'gilt' => $gilt, 'betrag' => 0];
        }
    }
    foreach ($alle as $bewegung) {
        if (isset($wechsel[$bewegung['buchung']])) {
            $wechsel[$bewegung['buchung']]['betrag'] += (['ein' => 1, 'aus' => -1][EUER_FELDER[$bewegung['feld']][0]] ?? 0) * $bewegung['betrag'];
        }
    }
    $hinweise['offen'] = array_values(array_intersect($hinweise['offen'], array_column($bewegungen, 'buchung')));
    $summe = fn (string $gruppe): int => array_sum(array_filter($felder, fn (int $feld): bool => EUER_FELDER[$feld][0] === $gruppe, ARRAY_FILTER_USE_KEY));
    return ['felder' => $felder, 'einnahmen' => $summe('ein'), 'ausgaben' => $summe('aus'), 'gewinn' => $summe('ein') - $summe('aus'), 'bewegungen' => $bewegungen, 'hinweise' => $hinweise, 'wechsel' => $wechsel];
}

/** Das Geschäftsjahr, zu dem eine Zahlung kurz vor oder nach dem Jahreswechsel auch gehören kann, oder 0. */
function euer_nachbarjahr(array $jahre, array $jahr, string $tag): int
{
    foreach ($jahre as $id => $anderes) {
        if (($tag <= tage_weiter($jahr['beginn'], 9) && $anderes['ende'] === tage_weiter($jahr['beginn'], -1)) || ($tag >= tage_weiter($jahr['ende'], -9) && $anderes['beginn'] === tage_weiter($jahr['ende'], 1))) {
            return $id;
        }
    }
    return 0;
}

/** Legt fest, zu welchem Geschäftsjahr eine Zahlung in der EÜR zählt. Die Buchung bleibt, wie sie ist. */
function euer_jahr_waehlen(int $firma, int $buchung, int $jahr): void
{
    transaktion(buch_db(), function () use ($firma, $buchung, $jahr): void {
        $jahre = buchjahre($firma);
        $gebucht = buchung_laden($firma, $buchung);
        if (!$gebucht || $gebucht['status'] !== 'fest' || !in_array($jahr, [$gebucht['jahr'], euer_nachbarjahr($jahre, $jahre[$gebucht['jahr']], $gebucht['datum'])], true) || !isset($jahre[$jahr])) {
            throw new BuchungFehler('Diese Zahlung kann nicht zu diesem Jahr zählen.');
        }
        $bisher = (int) buch_abfrage('SELECT jahr FROM euerjahre WHERE buchung = ?', [$buchung])->fetchColumn();
        foreach (array_filter([$gebucht['jahr'], $jahr, $bisher]) as $betroffen) {
            jahr_offen_verlangen($jahre[$betroffen]);
        }
        buch_abfrage('DELETE FROM euerjahre WHERE buchung = ?', [$buchung]);
        if ($jahr !== $gebucht['jahr']) {
            buch_abfrage('INSERT INTO euerjahre (buchung, jahr) VALUES (?, ?)', [$buchung, $jahr]);
        }
        verlauf_schreiben($firma, 'Jahr in der EÜR festgelegt', 'Vorgang ' . $buchung, [], ['zählt zu' => buchjahr_name($jahre[$jahr])]);
    });
}

/* ---------- Gewinn nach Buchungen ---------- */

/** Summen der Einnahme- und Ausgabekonten in mehreren Zeiträumen: [Konto => [Summe je Zeitraum]]. Einnahmen und Ausgaben sind beide positiv. */
function erfolg_summen(int $firma, array $zeiten): array
{
    $summen = [];
    foreach ($zeiten as $i => [$von, $bis]) {
        foreach (buch_abfrage("SELECT konten.id, konten.art, SUM(soll - haben) AS summe FROM buchungen JOIN zeilen ON zeilen.buchung = buchungen.id JOIN konten ON konten.id = zeilen.konto
            WHERE buchungen.firma = ? AND status = 'fest' AND datum BETWEEN ? AND ? AND konten.art IN ('ertrag', 'aufwand') GROUP BY konten.id", [$firma, $von, $bis]) as $zeile) {
            $summen[$zeile['id']] ??= array_fill(0, count($zeiten), 0);
            $summen[$zeile['id']][$i] = $zeile['art'] === 'ertrag' ? -$zeile['summe'] : $zeile['summe'];
        }
    }
    return $summen;
}
