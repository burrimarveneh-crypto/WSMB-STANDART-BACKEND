<?php
declare(strict_types=1);

/*
 * Bilanz sowie Gewinn- und Verlustrechnung, nur aus festen Buchungen. Die Gliederung folgt §§ 266 und 275 HGB in einer einfachen Form.
 * Wo ein Konto steht, ergibt sich aus Art, Kategorie, Verwendung und Zeile (Spalte feld). Was sich nicht zuordnen lässt, steht als eigener Punkt da.
 */

/** Seite => Abschnitt => Gruppen. Ein leerer Name heißt: ohne Zwischentitel. */
const BILANZ_AUFBAU = [
    'aktiva' => [
        'A. Anlagevermögen' => ['Immaterielle Vermögensgegenstände', 'Sachanlagen'],
        'B. Umlaufvermögen' => ['Vorräte', 'Forderungen und sonstige Vermögensgegenstände', 'Kasse und Bank'],
        'C. Rechnungsabgrenzung' => [''],
        'Noch nicht zugeordnet' => [''],
    ],
    'passiva' => [
        'A. Eigenkapital' => [''],
        'B. Rückstellungen' => [''],
        'C. Verbindlichkeiten' => ['Gegenüber Banken', 'Gegenüber Lieferanten', 'Steuern', 'Darlehen und Sonstiges'],
        'D. Rechnungsabgrenzung' => [''],
        'Noch nicht zugeordnet' => [''],
    ],
];
const BILANZ_SEITEN = ['aktiva' => 'Aktiva: das Vermögen', 'passiva' => 'Passiva: Eigenkapital und Schulden'];

/** Zeile der Gewinn- und Verlustrechnung => [Vorzeichen, Kategorien der Konten]. */
const GUV_ZEILEN = [
    'Umsatzerlöse' => [1, ['Umsatzerlöse']],
    'Sonstige Erträge' => [1, ['Sonstige Erträge']],
    'Material und Fremdleistungen' => [-1, ['Material und Fremdleistungen']],
    'Personal' => [-1, ['Personal']],
    'Abschreibungen' => [-1, ['Abschreibungen']],
    'Sonstige betriebliche Aufwendungen' => [-1, ['Räume', 'Fahrzeuge', 'Werbung und Reisen', 'Büro und Verwaltung', 'Sonstige Ausgaben']],
    'Zinsen' => [-1, ['Zinsen']],
    'Steuern' => [-1, ['Steuern']],
];

/** Das Geschäftsjahr direkt davor oder null. */
function vorjahr(int $firma, array $jahr): ?array
{
    return current(array_filter(buchjahre($firma), fn (array $eines): bool => $eines['ende'] === tage_weiter($jahr['beginn'], -1))) ?: null;
}

/** Wo ein Konto in der Bilanz steht: [Seite, Abschnitt, Gruppe]. $cent: Soll minus Haben. */
function bilanz_platz(array $konto, int $cent): array
{
    $forderung = ['aktiva', 'B. Umlaufvermögen', 'Forderungen und sonstige Vermögensgegenstände'];
    $schuld = fn (string $gruppe): array => ['passiva', 'C. Verbindlichkeiten', $gruppe];
    return match (true) {
        $konto['kategorie'] === 'Eigenkapital', $konto['rolle'] === 'privat', $konto['feld'] === 'ergebnis' => ['passiva', 'A. Eigenkapital', ''],
        $konto['kategorie'] === 'Anlagevermögen' => ['aktiva', 'A. Anlagevermögen', $konto['feld'] === '131' ? 'Immaterielle Vermögensgegenstände' : 'Sachanlagen'],
        $konto['kategorie'] === 'Rückstellungen' => ['passiva', 'B. Rückstellungen', ''],
        $konto['kategorie'] === 'Rechnungsabgrenzung' => $cent > 0 ? ['aktiva', 'C. Rechnungsabgrenzung', ''] : ['passiva', 'D. Rechnungsabgrenzung', ''],
        $konto['art'] === 'verrechnung' => [$cent > 0 ? 'aktiva' : 'passiva', 'Noch nicht zugeordnet', ''],
        $konto['rolle'] === 'ust-offen' => $schuld('Steuern'),
        // Ein überzogenes Bankkonto ist eine Schuld, eine Überzahlung beim Lieferanten eine Forderung.
        $konto['rolle'] === 'geld' => $cent > 0 ? ['aktiva', 'B. Umlaufvermögen', 'Kasse und Bank'] : $schuld('Gegenüber Banken'),
        $cent > 0 => $konto['feld'] === 'vorraete' ? ['aktiva', 'B. Umlaufvermögen', 'Vorräte'] : $forderung,
        $konto['rolle'] === 'verbindlichkeit' => $schuld('Gegenüber Lieferanten'),
        $konto['art'] === 'steuer' => $schuld('Steuern'),
        default => $schuld('Darlehen und Sonstiges'),
    };
}

/** Zeilen der Bilanz am Ende eines Geschäftsjahrs, ungeordnet: [Schlüssel => ['seite', 'abschnitt', 'gruppe', 'konto', 'nummer', 'name', 'betrag']]. Der Betrag ist auf seiner Seite positiv. */
function bilanz_zeilen(int $firma, array $jahr): array
{
    $konten = buchkonten($firma);
    $zeilen = [];
    $dazu = function (array $platz, ?int $konto, string $nummer, string $name, int $cent) use (&$zeilen): void {
        if ($cent !== 0) {
            $zeilen[implode('|', [...$platz, $konto ?? $name])] = ['seite' => $platz[0], 'abschnitt' => $platz[1], 'gruppe' => $platz[2], 'konto' => $konto, 'nummer' => $nummer, 'name' => $name, 'betrag' => $platz[0] === 'aktiva' ? $cent : -$cent];
        }
    };
    $ergebnis = $steuer = 0;
    foreach (saldenliste($firma, $jahr['beginn'], $jahr['beginn'], $jahr['ende']) as $saldo) {
        $konto = $konten[$saldo['id'] ?? 0] ?? null;
        if (!$konto) {
            $dazu(['passiva', 'A. Eigenkapital', ''], null, '9998', 'Ergebnis früherer Jahre, noch nicht übertragen', $saldo['ende']);
        } elseif (konto_erfolg($konto)) {
            $ergebnis += $saldo['ende'];
        } elseif ($konto['art'] === 'steuer' && $konto['rolle'] !== 'ust-offen') {
            $steuer += $saldo['ende'];
        } else {
            $dazu(bilanz_platz($konto, $saldo['ende']), $konto['id'], $konto['nummer'], $konto['name'], $saldo['ende']);
        }
    }
    // Vorsteuer und Umsatzsteuer gehen beide an dasselbe Finanzamt und stehen deshalb als ein Betrag da.
    $dazu(bilanz_platz(['kategorie' => '', 'rolle' => '', 'feld' => '', 'art' => 'steuer'], $steuer), null, '3000', 'Umsatzsteuer', $steuer);
    $dazu(['passiva', 'A. Eigenkapital', ''], null, '9999', 'Gewinn oder Verlust des Jahres', $ergebnis);
    return $zeilen;
}

/** Bilanz mit Vorjahr: 'zeilen' in fester Ordnung, jede mit 'betrag' und 'vorjahr', dazu 'summen' [Seite => [jetzt, Vorjahr]], 'unklar' (Konten) und 'vergleich'. */
function bilanz_berechnen(int $firma, array $jahr): array
{
    $jetzt = bilanz_zeilen($firma, $jahr);
    $vorjahr = vorjahr($firma, $jahr);
    $frueher = $vorjahr ? bilanz_zeilen($firma, $vorjahr) : [];
    $zeilen = [];
    foreach ($jetzt + $frueher as $schluessel => $zeile) {
        $zeilen[] = ['betrag' => $jetzt[$schluessel]['betrag'] ?? 0, 'vorjahr' => $frueher[$schluessel]['betrag'] ?? 0] + $zeile;
    }
    $rang = fn (array $zeile): array => [$zeile['seite'], array_search($zeile['abschnitt'], array_keys(BILANZ_AUFBAU[$zeile['seite']]), true), array_search($zeile['gruppe'], BILANZ_AUFBAU[$zeile['seite']][$zeile['abschnitt']], true), $zeile['nummer']];
    usort($zeilen, fn (array $a, array $b): int => $rang($a) <=> $rang($b));
    $summen = [];
    foreach (array_keys(BILANZ_AUFBAU) as $seite) {
        $teil = array_filter($zeilen, fn (array $zeile): bool => $zeile['seite'] === $seite);
        $summen[$seite] = [array_sum(array_column($teil, 'betrag')), array_sum(array_column($teil, 'vorjahr'))];
    }
    $unklar = array_filter($zeilen, fn (array $zeile): bool => $zeile['abschnitt'] === 'Noch nicht zugeordnet' && $zeile['betrag'] !== 0);
    return ['zeilen' => $zeilen, 'summen' => $summen, 'unklar' => array_column($unklar, 'name', 'konto'), 'vergleich' => $frueher !== []];
}

/** Gewinn- und Verlustrechnung mit Vorjahr: 'zeilen' [Name => ['summe' => [jetzt, Vorjahr], 'konten' => [id => [jetzt, Vorjahr]]]], Ausgaben negativ, und 'ergebnis' [jetzt, Vorjahr]. */
function guv_berechnen(int $firma, array $jahr): array
{
    $vorjahr = vorjahr($firma, $jahr);
    $konten = buchkonten($firma);
    $summen = erfolg_summen($firma, [[$jahr['beginn'], $jahr['ende']], $vorjahr ? [$vorjahr['beginn'], $vorjahr['ende']] : ['', '']]);
    $zeilen = [];
    foreach (GUV_ZEILEN as $name => [$vorzeichen, $kategorien]) {
        $teil = array_filter($summen, fn (array $summe, int $id): bool => $summe !== [0, 0] && in_array($konten[$id]['kategorie'], $kategorien, true), ARRAY_FILTER_USE_BOTH);
        uksort($teil, fn (int $a, int $b): int => strcmp($konten[$a]['nummer'], $konten[$b]['nummer']));
        $teil = array_map(fn (array $summe): array => [$vorzeichen * $summe[0], $vorzeichen * $summe[1]], $teil);
        if ($teil) {
            $zeilen[$name] = ['summe' => [array_sum(array_column($teil, 0)), array_sum(array_column($teil, 1))], 'konten' => $teil];
        }
    }
    $gesamt = array_column($zeilen, 'summe');
    return ['zeilen' => $zeilen, 'ergebnis' => [array_sum(array_column($gesamt, 0)), array_sum(array_column($gesamt, 1))]];
}
