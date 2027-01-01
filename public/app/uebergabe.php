<?php
declare(strict_types=1);

/*
 * Pakete für das Steuerbüro und für eine Prüfung durch das Finanzamt: eine ZIP-Datei mit Listen, Belegen und DATEV-Datei, nur aus festen
 * Buchungen. Jede Übergabe wird vermerkt. Es wird nichts verschickt.
 */

const UEBERGABE_ARTEN = ['steuerbuero' => 'Steuerbüro', 'pruefung' => 'Prüfung'];
/** Ab so vielen Zeilen gibt es eine Liste nur noch als CSV: Eine Excel-Datei entsteht im Arbeitsspeicher. */
const UEBERGABE_EXCEL_ZEILEN = 10000;
/** Feste Buchungen im Zeitraum bis zu einer bestimmten, für :neu = 1 ohne die, die schon in einem Paket für das Steuerbüro waren. */
const UEBERGABE_BUCHUNGEN = "FROM buchungen AS b WHERE b.firma = :firma AND b.status = 'fest' AND b.datum BETWEEN :von AND :bis AND b.folge <= :folge
    AND (CAST(:neu AS INTEGER) = 0 OR NOT EXISTS (SELECT 1 FROM uebergaben AS u WHERE u.firma = b.firma AND u.art = 'steuerbuero' AND b.datum BETWEEN u.von AND u.bis AND b.folge <= u.folge))";

/** Alle Übergaben, die neuesten zuerst. dazu: feste Buchungen im selben Zeitraum, die erst danach kamen und auch in keinem späteren Paket sind. */
function uebergaben(int $firma): array
{
    return buch_abfrage("SELECT u.*, (SELECT COUNT(*) FROM buchungen AS b WHERE b.firma = u.firma AND b.status = 'fest' AND b.datum BETWEEN u.von AND u.bis AND b.folge > u.folge
        AND NOT EXISTS (SELECT 1 FROM uebergaben AS spaeter WHERE spaeter.firma = u.firma AND spaeter.art = u.art AND b.datum BETWEEN spaeter.von AND spaeter.bis AND b.folge <= spaeter.folge)) AS dazu
        FROM uebergaben AS u WHERE u.firma = ? ORDER BY u.id DESC", [$firma])->fetchAll();
}

/** Werte für UEBERGABE_BUCHUNGEN. Was während des Packens dazukommt, gehört nicht mehr dazu. */
function uebergabe_auswahl(int $firma, string $von, string $bis, bool $nur_neue): array
{
    return ['firma' => $firma, 'von' => $von, 'bis' => $bis, 'neu' => (int) $nur_neue,
        'folge' => (int) buch_abfrage('SELECT MAX(folge) FROM buchungen WHERE firma = ?', [$firma])->fetchColumn()];
}

function uebergabe_anzahl(array $auswahl): int
{
    return (int) buch_abfrage('SELECT COUNT(*) ' . UEBERGABE_BUCHUNGEN, $auswahl)->fetchColumn();
}

/** So heißt eine Buchung im Paket, zum Beispiel 2026-0012. */
function uebergabe_nummer(array $jahr, int $nummer): string
{
    return substr($jahr['ende'], 0, 4) . sprintf('-%04d', $nummer);
}

/** Offene Rechnungen, wie sie am Ende dieses Tages waren, nur aus festen Buchungen. */
function posten_am(int $firma, string $tag): array
{
    return buch_abfrage("SELECT * FROM (SELECT posten.*, b.text, b.nummer AS buchungsnummer, b.jahr, posten.betrag - (SELECT COALESCE(SUM(a.betrag + a.abzug), 0) FROM ausgleich AS a JOIN buchungen AS z ON z.id = a.buchung
            WHERE a.posten = posten.id AND z.status = 'fest' AND z.datum <= :tag AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = z.id AND s.datum <= :tag)) AS offen
        FROM posten JOIN buchungen AS b ON b.id = posten.buchung WHERE posten.firma = :firma AND b.status = 'fest' AND b.datum <= :tag
            AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id AND s.datum <= :tag))
        WHERE offen <> 0 ORDER BY art, faellig, id", ['firma' => $firma, 'tag' => $tag])->fetchAll();
}

/* ---------- Paket ---------- */

/** Sammelt Dateien in einer ZIP-Datei. Alles Vorläufige liegt als uebergabe-… im Datenordner und verschwindet mit aufraeumen(). */
final class Uebergabepaket
{
    public readonly string $zip;
    private readonly string $vorsilbe;
    private readonly ZipArchive $archiv;
    private int $dateien = 0;
    private bool $zu = false;

    public function __construct()
    {
        $this->vorsilbe = daten_pfad('uebergabe-' . bin2hex(random_bytes(8)));
        $this->zip = $this->vorsilbe . '.zip';
        $this->archiv = new ZipArchive();
        if ($this->archiv->open($this->zip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new RuntimeException('Das Paket kann nicht gepackt werden.');
        }
    }

    public function text(string $name, string $inhalt): void
    {
        $this->zwischendurch();
        $this->archiv->addFromString($name, $inhalt);
    }

    public function datei(string $name, string $pfad): void
    {
        $this->zwischendurch();
        $this->archiv->addFile($pfad, $name);
    }

    /** Schreibt eine Liste als CSV und, wenn sie nicht zu lang ist, auch als Excel-Datei. Zeilen: Texte, Beträge als [Cent]. */
    public function liste(string $name, iterable $zeilen, bool $excel = true): void
    {
        $pfad = $this->vorsilbe . '-' . (++$this->dateien) . '.csv';
        $strom = fopen($pfad, 'x') ?: throw new RuntimeException('Eine Liste kann nicht geschrieben werden.');
        fwrite($strom, "\xEF\xBB\xBF");
        $tabelle = [];
        foreach ($zeilen as $zeile) {
            $text = array_map(fn (mixed $wert): string => is_array($wert) ? cent_schlicht($wert[0]) : csv_sicher((string) $wert), $zeile);
            if (fputcsv($strom, $text, ';', '"', '', "\r\n") === false) {
                throw new RuntimeException('Eine Liste kann nicht geschrieben werden.');
            }
            if ($excel) {
                $tabelle[] = array_map(fn (mixed $wert): string|float => is_array($wert) ? $wert[0] / 100 : (string) $wert, $zeile);
                if (count($tabelle) > UEBERGABE_EXCEL_ZEILEN) {
                    $excel = false;
                    $tabelle = [];
                }
            }
        }
        fclose($strom);
        $this->datei('Listen/' . $name . '.csv', $pfad);
        if ($excel) {
            $this->text('Listen/' . $name . '.xlsx', tabelle_xlsx($name, $tabelle, betraege: true));
        }
    }

    public function fertig(): void
    {
        $this->zu = true;
        if (!$this->archiv->close()) {
            throw new RuntimeException('Das Paket kann nicht gepackt werden.');
        }
    }

    public function aufraeumen(): void
    {
        if (!$this->zu) {
            // Sonst schreibt PHP das abgebrochene Paket beim Aufräumen doch noch.
            $this->archiv->unchangeAll();
            $this->archiv->close();
        }
        array_map(unlink(...), glob($this->vorsilbe . '*') ?: []);
    }

    /** Zwischendurch schreiben, sonst reicht der Arbeitsspeicher bei vielen Dateien nicht. */
    private function zwischendurch(): void
    {
        if ($this->archiv->numFiles % 500 === 499 && (!$this->archiv->close() || $this->archiv->open($this->zip) !== true)) {
            throw new RuntimeException('Das Paket kann nicht gepackt werden.');
        }
    }
}

/** 1234,50 ohne Punkte, so liest es jedes Programm. */
function cent_schlicht(int $cent): string
{
    return ($cent < 0 ? '-' : '') . intdiv(abs($cent), 100) . sprintf(',%02d', abs($cent) % 100);
}

/** Texte kommen auch von Fremden. Ein Apostroph davor verhindert, dass Excel sie als Formel ausführt. */
function csv_sicher(string $text): string
{
    return preg_match('/^[=+@\-\t\r]/', $text) === 1 ? "'" . $text : $text;
}

/**
 * Packt alles und vermerkt die Übergabe. $zeit: ['jahr', 'von', 'bis']. Ein Paket für die Prüfung umfasst immer ein ganzes Jahr.
 * Der Aufrufer räumt das Paket mit aufraeumen() weg.
 */
function uebergabe_packen(array $firma, array $zeit, string $art, bool $nur_neue): Uebergabepaket
{
    $jahr = $zeit['jahr'];
    if ($art === 'pruefung') {
        $zeit = ['von' => $jahr['beginn'], 'bis' => $jahr['ende']] + $zeit;
        $nur_neue = false;
    }
    $auswahl = uebergabe_auswahl($firma['id'], $zeit['von'], $zeit['bis'], $nur_neue);
    $anzahl = uebergabe_anzahl($auswahl);
    if ($anzahl === 0) {
        throw new BuchungFehler($nur_neue ? 'Seit der letzten Übergabe kam nichts dazu.' : 'In diesem Zeitraum gibt es keine festen Buchungen.');
    }
    $konten = buchkonten($firma['id']);
    $hinweise = [];
    $entwuerfe = buchentwuerfe_zahl($firma['id'], $zeit['von'], $zeit['bis']);
    if ($entwuerfe) {
        $hinweise[] = ($entwuerfe === 1 ? 'Ein Entwurf ist' : $entwuerfe . ' Entwürfe sind') . ' nicht dabei. Nur feste Buchungen kommen ins Paket.';
    }
    $paket = new Uebergabepaket();
    try {
        $datev = false;
        if ($art === 'steuerbuero') {
            $fehlt = datev_fehlend($firma['id'], $jahr, 'SELECT b.id ' . UEBERGABE_BUCHUNGEN, $auswahl);
            $datev = !$fehlt;
            $hinweise = [...$hinweise, ...($datev ? datev_packen($paket, $firma, $zeit, $auswahl, $konten) : ['Es ist keine DATEV-Datei dabei: ' . $fehlt[0][0] . (count($fehlt) > 1 ? ' und ' . (count($fehlt) - 1) . ' weitere Angaben' : '') . '.'])];
        }
        $paket->liste('Buchungen', uebergabe_buchungen($jahr, $auswahl, $konten));
        $paket->liste('Konten', uebergabe_salden($firma['id'], $zeit, $konten));
        $paket->liste('Offene-Rechnungen', uebergabe_posten($firma['id'], $zeit['bis']));
        if (anlagen($firma['id'])) {
            $paket->liste('Anschaffungen', uebergabe_anlagen($firma['id'], $jahr));
        }
        [$belege, $ohne] = uebergabe_belege($paket, $jahr, $auswahl);
        $hinweise = [...$hinweise, ...$ohne];
        if ($art === 'pruefung') {
            uebergabe_pruefung($paket, $firma, $jahr, $auswahl);
            $probleme = buchhaltung_nachrechnen();
            $hinweise[] = $probleme ? 'Echtheit: ' . implode(' ', $probleme) : 'Echtheit: Alle Prüfsummen wurden am ' . date('d.m.Y, H:i') . ' Uhr nachgerechnet und stimmen.';
        }
        $abschluss = $zeit['von'] === $jahr['beginn'] && $zeit['bis'] === $jahr['ende'] ? abschluss_zu_jahr($jahr['id']) : null;
        if ($abschluss) {
            $paket->text('Jahresabschluss-' . substr($jahr['ende'], 0, 4) . '.pdf', abschluss_pdf(abschluss_werte_laden($firma['id'], $abschluss['id']), $abschluss));
        }
        $paket->text('Lies-mich.txt', uebergabe_lies_mich($firma, $zeit, $art, $nur_neue, $anzahl, $belege, $datev, (bool) $abschluss, $hinweise));
        $paket->fertig();
        transaktion(buch_db(), function () use ($firma, $zeit, $art, $auswahl, $anzahl, $datev): void {
            buch_abfrage('INSERT INTO uebergaben (firma, art, von, bis, folge, anzahl, datev, pruefsumme, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, (SELECT pruefsumme FROM buchungen WHERE firma = ? AND folge = ?), ?, ?)',
                [$firma['id'], $art, $zeit['von'], $zeit['bis'], $auswahl['folge'], $anzahl, (int) $datev, $firma['id'], $auswahl['folge'], buch_wer(), time()]);
            verlauf_schreiben($firma['id'], 'Übergeben', 'Paket für: ' . UEBERGABE_ARTEN[$art], [], ['von' => $zeit['von'], 'bis' => $zeit['bis'], 'anzahl' => $anzahl]);
        });
    } catch (Throwable $fehler) {
        $paket->aufraeumen();
        throw $fehler;
    }
    return $paket;
}

/** Schreibt einen Buchungsstapel pro Monat und die Namen der Konten. Gibt Hinweise für das Steuerbüro zurück. */
function datev_packen(Uebergabepaket $paket, array $firma, array $zeit, array $auswahl, array $konten): array
{
    $buero = steuerbuero_laden($firma['id']);
    $jahr = $zeit['jahr'];
    $schluessel = steuerschluessel($firma['id']);
    $mit_steuer = datev_rechnet_steuer($buero, $jahr);
    $benutzt = $fertig = $gleich = $uebertrag = [];
    $eu = false;
    foreach (array_filter(buchmonate($firma['id']), fn (array $monat): bool => $monat['jahr'] === $jahr['id'] && $monat['beginn'] <= $zeit['bis'] && $monat['ende'] >= $zeit['von']) as $monat) {
        $teil = ['von' => max($monat['beginn'], $zeit['von']), 'bis' => min($monat['ende'], $zeit['bis'])] + $auswahl;
        $zeilen = buchungszeilen_laden('SELECT b.id ' . UEBERGABE_BUCHUNGEN, $teil);
        $text = '';
        $anzahl = 0;
        foreach (buch_abfrage('SELECT b.id, b.nummer, b.datum, b.belegnummer, b.text, b.vorgang ' . UEBERGABE_BUCHUNGEN . ' ORDER BY b.datum, b.folge', $teil) as $buchung) {
            $name = uebergabe_nummer($jahr, $buchung['nummer']);
            [$saetze, $ohne] = datev_saetze($zeilen[$buchung['id']], $konten, $schluessel, $mit_steuer);
            if ($ohne) {
                $fertig[] = $name;
            }
            if (str_starts_with($buchung['vorgang'], 'uebertrag-')) {
                $uebertrag[] = $name;
            }
            foreach ($zeilen[$buchung['id']] as $zeile) {
                $eu = $eu || ($mit_steuer && $zeile['schluessel'] && $schluessel[$zeile['schluessel']]['art'] === 'eu');
            }
            foreach ($saetze as $satz) {
                // Fasst das Steuerbüro zwei Konten zusammen, bleibt von einer Umbuchung dazwischen nichts übrig.
                if (ltrim($konten[$satz['soll']]['fremdnummer'], '0') === ltrim($konten[$satz['haben']]['fremdnummer'], '0')) {
                    $gleich[$name] = $name;
                    continue;
                }
                $benutzt[$satz['soll']] = $benutzt[$satz['haben']] = true;
                $text .= datev_buchungssatz($satz, $buchung, $konten, $name);
                $anzahl++;
            }
        }
        if ($anzahl > DATEV_MAX_SAETZE) {
            throw new BuchungFehler('In einem Monat sind es mehr als ' . DATEV_MAX_SAETZE . ' Buchungssätze. So viele nimmt DATEV nicht an.');
        }
        if ($anzahl) {
            $paket->text('DATEV/EXTF_Buchungsstapel_' . substr($monat['beginn'], 0, 7) . '.csv', datev_kopf($buero, $jahr, '21', $teil['von'], $teil['bis']) . datev_zeile([DATEV_SPALTEN]) . $text);
        }
    }
    $paket->text('DATEV/EXTF_Kontenbeschriftungen.csv', datev_beschriftungen($buero, $jahr, array_intersect_key($konten, $benutzt)));
    $aufzaehlen = fn (array $namen): string => implode(', ', array_slice($namen, 0, 20)) . (count($namen) > 20 ? ' und ' . (count($namen) - 20) . ' weitere' : '');
    return array_values(array_filter([
        $mit_steuer ? 'DATEV-Datei: Die Beträge stehen brutto, DATEV rechnet die Steuer aus Schlüssel oder Automatikkonto. Rundungen sind mit eigenen Buchungssätzen ausgeglichen.'
            : 'DATEV-Datei: Die Steuer ist fertig gebucht. Auf Automatikkonten hebt der Schlüssel 40 die Automatik auf. DATEV rechnet nichts dazu, die Werte für die Voranmeldung kommen deshalb nicht aus DATEV.',
        $buero['steuer'] === 'schluessel' && !$mit_steuer ? 'DATEV sollte die Steuer rechnen. Das geht nur bei Sollversteuerung mit Umsatzsteuer, deshalb ist sie hier fertig gebucht.' : '',
        $fertig ? 'Bei diesen Buchungen ist die Steuer trotzdem fertig gebucht, weil sie sich nicht mit einem Schlüssel darstellen lassen. In der Voranmeldung aus DATEV fehlen sie: ' . $aufzaehlen($fertig) . '.' : '',
        $eu ? 'Bei Waren aus der EU fehlen in der DATEV-Datei die Angaben zum Lieferanten, zum Beispiel seine USt-IdNr.' : '',
        $uebertrag ? 'Übertrag des Gewinns ins Eigenkapital: ' . $aufzaehlen($uebertrag) . '. Bucht DATEV die Vorträge selbst, muss dieser Satz dort wieder raus.' : '',
        $gleich ? 'Nicht in der DATEV-Datei, weil beide Konten beim Steuerbüro dieselbe Nummer haben: ' . $aufzaehlen(array_values($gleich)) . '.' : '',
    ]));
}

/* ---------- Listen ---------- */

function uebergabe_buchungen(array $jahr, array $auswahl, array $konten): Generator
{
    yield ['Buchung', 'Datum', 'Belegdatum', 'Belegnummer', 'Text', 'Konto', 'Name', 'Nummer beim Steuerbüro', 'Soll', 'Haben', 'Steuerschlüssel', 'Steuerzeile', 'Storno zu', 'Festgeschrieben am', 'Festgeschrieben von'];
    foreach (buch_abfrage('SELECT b.nummer, b.datum, b.belegdatum, b.belegnummer, b.text, b.fest_am, b.fest_von, z.konto, z.konto_nummer, z.konto_name, z.soll, z.haben, z.schluessel_text, z.steuer, z.text AS zeilentext, alt.nummer AS alt_nummer, altes.ende AS alt_ende
        FROM zeilen AS z JOIN buchungen AS b ON b.id = z.buchung LEFT JOIN buchungen AS alt ON alt.id = b.storno_zu LEFT JOIN jahre AS altes ON altes.id = alt.jahr
        WHERE b.id IN (SELECT b.id ' . UEBERGABE_BUCHUNGEN . ') ORDER BY b.folge, z.position', $auswahl) as $z) {
        yield [uebergabe_nummer($jahr, $z['nummer']), tag_text($z['datum']), tag_text($z['belegdatum']), $z['belegnummer'], $z['text'] . ($z['zeilentext'] === '' ? '' : ', ' . $z['zeilentext']), $z['konto_nummer'], $z['konto_name'],
            $konten[$z['konto']]['fremdnummer'], [$z['soll']], [$z['haben']], $z['schluessel_text'], $z['steuer'] ? 'ja' : '', $z['alt_nummer'] === null ? '' : uebergabe_nummer(['ende' => $z['alt_ende']], $z['alt_nummer']),
            date('d.m.Y H:i', $z['fest_am']), $z['fest_von']];
    }
}

function uebergabe_salden(int $firma, array $zeit, array $konten): Generator
{
    yield ['Konto', 'Name', 'Nummer beim Steuerbüro', 'Anfang (Soll minus Haben)', 'Soll', 'Haben', 'Ende (Soll minus Haben)'];
    foreach (saldenliste($firma, $zeit['jahr']['beginn'], $zeit['von'], $zeit['bis']) as $zeile) {
        yield [$zeile['nummer'], $zeile['name'], $konten[$zeile['id'] ?? 0]['fremdnummer'] ?? '', [$zeile['anfang']], [$zeile['soll']], [$zeile['haben']], [$zeile['ende']]];
    }
}

function uebergabe_posten(int $firma, string $tag): Generator
{
    $jahre = buchjahre($firma);
    yield ['Art', 'Name', 'Rechnungsnummer', 'Datum', 'Fällig', 'Betrag', 'Offen am ' . tag_text($tag), 'Buchung'];
    foreach (posten_am($firma, $tag) as $posten) {
        yield [$posten['art'] === 'forderung' ? 'Vom Kunden' : 'An Lieferanten', posten_name($posten), $posten['nummer'], tag_text($posten['datum']), tag_text($posten['faellig']), [$posten['betrag']], [$posten['offen']],
            uebergabe_nummer($jahre[$posten['jahr']], $posten['buchungsnummer'])];
    }
}

function uebergabe_anlagen(int $firma, array $jahr): Generator
{
    yield ['Name', 'Konto', 'Gekauft am', 'Kosten', 'Abschreibung', 'Nutzungsdauer in Monaten', 'Wert am Anfang', 'Zugang', 'Abschreibung im Jahr', 'Abgang', 'Wert am Ende', 'Gebucht'];
    foreach (anlagen_jahr($firma, $jahr) as $zeile) {
        $anlage = $zeile['anlage'];
        yield [$anlage['name'], $anlage['konto_nummer'], tag_text($anlage['datum']), [$anlage['kosten']], ANLAGE_METHODEN[$anlage['methode']][0], (string) ($anlage['monate'] ?: ''), [$zeile['anfang']], [$zeile['zugang']], [$zeile['abschreibung']],
            [$zeile['abgang']], [$zeile['ende']], $zeile['fest'] ? 'ja' : 'noch nicht'];
    }
}

/** Legt jeden Beleg unverändert ins Paket, benannt nach der ersten Buchung. Gibt [Anzahl der Dateien, Hinweise] zurück. */
function uebergabe_belege(Uebergabepaket $paket, array $jahr, array $auswahl): array
{
    $liste = [['Datei', 'Buchung', 'Datum', 'Text', 'Name beim Hochladen', 'Prüfsumme (SHA-256)']];
    $namen = $zaehler = $fehlt = [];
    foreach (buch_abfrage('SELECT belege.*, b.nummer, b.datum, b.text FROM belegzuordnung JOIN belege ON belege.id = beleg JOIN buchungen AS b ON b.id = belegzuordnung.buchung
        WHERE b.id IN (SELECT b.id ' . UEBERGABE_BUCHUNGEN . ') ORDER BY b.folge, belege.id', $auswahl) as $beleg) {
        $nummer = uebergabe_nummer($jahr, $beleg['nummer']);
        if (!isset($namen[$beleg['id']])) {
            $pfad = belege_ordner() . '/' . $beleg['ablage'];
            $zaehler[$nummer] = ($zaehler[$nummer] ?? 0) + 1;
            $namen[$beleg['id']] = 'Belege/' . $nummer . ($zaehler[$nummer] > 1 ? '-' . $zaehler[$nummer] : '') . '.' . dateiendung($beleg['name']);
            if (is_file($pfad)) {
                $paket->datei($namen[$beleg['id']], $pfad);
            } else {
                $namen[$beleg['id']] = 'Datei fehlt';
                $fehlt[] = $nummer;
            }
        }
        $liste[] = [$namen[$beleg['id']], $nummer, tag_text($beleg['datum']), $beleg['text'], $beleg['name'], $beleg['pruefsumme']];
    }
    if (count($liste) > 1) {
        $paket->liste('Belege', $liste);
    }
    return [count($namen) - count($fehlt), $fehlt ? ['Zu diesen Buchungen fehlt die Datei des Belegs im Speicher: ' . implode(', ', $fehlt) . '.'] : []];
}

/** Was nur das Paket für die Prüfung enthält: Prüfsummen, Verlauf, Kontenplan, Steuerschlüssel und Monate. */
function uebergabe_pruefung(Uebergabepaket $paket, array $firma, array $jahr, array $auswahl): void
{
    $paket->liste('Pruefsummen', (function () use ($jahr, $auswahl): Generator {
        yield ['Folge', 'Buchung', 'Vorgang', 'Angelegt am', 'Angelegt von', 'Festgeschrieben am', 'Festgeschrieben von', 'Prüfsumme davor', 'Prüfsumme'];
        foreach (buch_abfrage('SELECT b.* ' . UEBERGABE_BUCHUNGEN . ' ORDER BY b.folge', $auswahl) as $b) {
            yield [(string) $b['folge'], uebergabe_nummer($jahr, $b['nummer']), (string) $b['id'], date('d.m.Y H:i:s', $b['erstellt_am']), $b['erstellt_von'], date('d.m.Y H:i:s', $b['fest_am']), $b['fest_von'], $b['vorher'], $b['pruefsumme']];
        }
    })());
    $paket->liste('Verlauf', (function () use ($firma): Generator {
        yield ['Zeit', 'Wer', 'Aktion', 'Was', 'Vorher', 'Nachher', 'Prüfsumme davor', 'Prüfsumme'];
        foreach (buch_abfrage('SELECT * FROM verlauf WHERE firma = ? ORDER BY id', [$firma['id']]) as $v) {
            yield [date('d.m.Y H:i:s', $v['zeit']), $v['wer'], $v['aktion'], $v['was'], $v['alt'], $v['neu'], $v['vorher'], $v['pruefsumme']];
        }
    })());
    $konten = [['Nummer', 'Name', 'Art', 'Kategorie', 'Steuerschlüssel', 'Zeile im Formular oder Abschluss', 'Nummer beim Steuerbüro', 'Aktiv']];
    foreach (buchkonten($firma['id']) as $konto) {
        $konten[] = [$konto['nummer'], $konto['name'], BUCHKONTO_ARTEN[$konto['art']][0], $konto['kategorie'], $konto['steuer'], $konto['feld'], $konto['fremdnummer'], $konto['aktiv'] ? 'ja' : 'nein'];
    }
    $paket->liste('Kontenplan', $konten);
    $schluessel = [['Kürzel', 'Name', 'Art', 'Satz', 'Zeile in der Voranmeldung', 'Gilt ab', 'Gilt bis']];
    foreach (steuerschluessel($firma['id']) as $s) {
        $schluessel[] = [$s['kennung'], $s['name'], STEUERARTEN[$s['art']][0], satz_text($s['satz']), $s['feld'], tag_text($s['ab']), tag_text($s['bis'])];
    }
    $paket->liste('Steuerschluessel', $schluessel);
    $monate = [['Monat', 'Von', 'Bis', 'Gesperrt']];
    foreach (array_filter(buchmonate($firma['id']), fn (array $monat): bool => $monat['jahr'] === $jahr['id']) as $monat) {
        $monate[] = [buchmonat_name($monat), tag_text($monat['beginn']), tag_text($monat['ende']), $monat['gesperrt'] ? 'ja' : 'nein'];
    }
    $paket->liste('Monate', $monate);
}

/** Erklärt das Paket. Windows-Zeilenenden, damit es in jedem Editor lesbar ist. */
function uebergabe_lies_mich(array $firma, array $zeit, string $art, bool $nur_neue, int $anzahl, int $belege, bool $datev, bool $abschluss, array $hinweise): string
{
    $jahr = $zeit['jahr'];
    $zeilen = [
        'Buchhaltung ' . $firma['name'],
        ($art === 'pruefung' ? 'Paket für eine Prüfung' : 'Paket für das Steuerbüro') . ', ' . tag_text($zeit['von']) . ' bis ' . tag_text($zeit['bis']),
        'Erstellt am ' . date('d.m.Y, H:i') . ' Uhr mit ' . PRODUKT . ' ' . VERSION . ' von ' . buch_wer(),
        '',
        'Gewinn: ' . GEWINN_ARTEN[$jahr['gewinn']],
        'Umsatzsteuer: ' . UMSATZSTEUER_ARTEN[$jahr['umsatzsteuer']] . ($jahr['umsatzsteuer'] === 'normal' ? ', ' . VERSTEUERUNG_ARTEN[$jahr['versteuerung']] : '') . (jahr_steuer_gemischt($jahr) ? ' (am Ende des Geschäftsjahrs, davor galt etwas anderes)' : ''),
        'Feste Buchungen im Paket: ' . $anzahl . ($nur_neue ? ', nur was seit der letzten Übergabe dazukam' : ''),
        'Belege im Paket: ' . $belege,
        '',
        'INHALT',
        ...($datev ? ['DATEV: ein Buchungsstapel pro Monat. In DATEV Rechnungswesen über die Stapelverarbeitung einlesen. Die Stapel sind nicht festgeschrieben.',
            '  EXTF_Kontenbeschriftungen.csv nur einlesen, wenn die Konten so heißen sollen wie hier.'] : []),
        'Listen: Buchungen, Summen je Konto, offene Rechnungen am letzten Tag und weitere Listen. Jede als CSV, die meisten auch für Excel.',
        ...($nur_neue ? ['  Die Summen je Konto gelten immer für den ganzen Zeitraum.'] : []),
        ...($belege ? ['Belege: die Dateien, wie sie hochgeladen wurden, benannt nach der Nummer der Buchung. Welcher Beleg wozu gehört, steht in „Listen/Belege“.'] : []),
        ...($abschluss ? ['Jahresabschluss: das PDF aus dem abgeschlossenen Geschäftsjahr.'] : []),
        ...($art === 'pruefung' ? ['  Prüfsummen: Jede feste Buchung hat eine, in der auch die der Buchung davor steckt.', '  Verlauf: jede Änderung an der Buchhaltung seit dem Anfang, auch aus anderen Jahren.'] : []),
        ...($hinweise ? ['', 'HINWEISE', ...array_map(fn (string $hinweis): string => '- ' . $hinweis, $hinweise)] : []),
    ];
    return "\xEF\xBB\xBF" . implode("\r\n", $zeilen) . "\r\n";
}
