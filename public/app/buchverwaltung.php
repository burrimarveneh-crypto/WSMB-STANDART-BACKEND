<?php
declare(strict_types=1);

require_once __DIR__ . '/kundenverwaltung.php';

/* Gemeinsames der Adminseiten zur Buchhaltung. */

const BUCHUNG_STAENDE = ['Entwurf', 'Fest', 'Storniert', 'Storno'];

/**
 * Beginn jeder Seite der Buchhaltung. Gibt die gewählte Firma zurück, ohne Firma geht es zuerst zum Anlegen.
 * Jedes Formular schickt seine Firma mit: Wurde sie in einem anderen Fenster gewechselt, wird nichts gespeichert.
 */
function buch_starten(bool $leitung = false): array
{
    admin_starten();
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: $leitung);
    $firmen = buchfirmen();
    $firma = $firmen[$_SESSION['buchfirma'] ?? 0] ?? current($firmen) ?: weiterleiten(leitet_team() ? '/admin/buchfirma.php?id=neu' : '/admin/');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (int) eingabe('firma') !== $firma['id']) {
        hinweis_setzen('Es wurde nichts gespeichert: In einem anderen Fenster ist inzwischen „' . $firma['name'] . '“ geöffnet.');
        weiterleiten('/admin/buchhaltung.php');
    }
    return $firma;
}

function buch_felder(array $firma): string
{
    return csrf_feld() . '<input type="hidden" name="firma" value="' . $firma['id'] . '">';
}

function buch_reiter(string $aktuell, array $firma): void
{
    echo '<nav class="zeitraum" aria-label="Bereich">';
    foreach (['buchhaltung' => 'Übersicht', 'buchen' => 'Buchen', 'belege' => 'Belege', 'offen' => 'Offen', 'bank' => 'Bank', 'journal' => 'Journal', 'buchkonten' => 'Konten', 'auswertungen' => 'Auswertungen', 'buchjahre' => 'Monate'] + (leitet_team() ? ['bucheinrichtung' => 'Einrichtung'] : []) as $seite => $name) {
        echo '<a href="/admin/' . $seite . '.php"' . ($seite === $aktuell ? ' aria-current="true"' : '') . '>' . $name . '</a>';
    }
    echo "</nav>\n";
    if (count(buchfirmen()) > 1) {
        echo '<p class="hilfe firmenname">Firma: <strong>' . e($firma['name']) . "</strong></p>\n";
    }
}

/** Führt eine Aktion aus. Eine BuchungFehler-Meldung kommt als Text zurück, null heißt: Es hat geklappt. */
function buch_versuchen(callable $arbeit): ?string
{
    try {
        $arbeit();
        return null;
    } catch (BuchungFehler $fehler) {
        return $fehler->getMessage();
    }
}

/** Kennung aus dem Formular: Ein Doppelklick bucht damit nicht zweimal. */
function buch_vorgang(): string
{
    return preg_match('/^[a-f0-9]{32}$/D', eingabe('vorgang')) ? eingabe('vorgang') : bin2hex(random_bytes(16));
}

/** Schreibt einen gespeicherten Entwurf auf Wunsch gleich fest. Gibt den Satz für den Benutzer zurück. */
function buch_abschliessen(int $firma, int $id, bool $fest, ?array $umsatz): never
{
    $ziel = $umsatz ? '/admin/bank.php?konto=' . $umsatz['konto'] : '/admin/buchung.php?id=' . $id;
    if (!$fest) {
        hinweis_setzen('Der Entwurf ist gespeichert.');
    } elseif (buchung_bedenken($firma, buchung_laden($firma, $id))) {
        hinweis_setzen('Als Entwurf gespeichert. Bevor du ihn festschreibst, sieh dir bitte den Hinweis an.');
        $ziel = '/admin/buchung.php?id=' . $id;
    } else {
        $problem = buch_versuchen(fn () => buchung_festschreiben($firma, $id));
        hinweis_setzen($problem === null ? 'Die Buchung ist festgeschrieben.' : 'Als Entwurf gespeichert. ' . $problem);
    }
    weiterleiten($ziel);
}

/** Was bei der Übernahme aus „Zahlung“ nicht ging. */
function buch_probleme(int $firma): array
{
    return array_values(array_filter(uebernahme_stand()['probleme'], fn (array $problem): bool => $problem['firma'] === $firma));
}

/* ---------- Belege ---------- */

function belege_feld(): void
{
    $typen = implode(',', array_unique(array_column(BELEG_TYPEN, 1))) . ',.' . implode(',.', array_keys(BELEG_TYPEN));
    echo '<div class="feld"><label for="belege">PDF, Foto oder E-Rechnung</label><input type="file" id="belege" name="belege[]" accept="' . $typen . '" multiple required aria-describedby="belege-hilfe">'
        . '<p class="hilfe" id="belege-hilfe">Am Handy kannst du den Beleg direkt fotografieren. Höchstens ' . datei_groesse(datei_hoechstgroesse()) . " pro Datei.</p></div>\n";
}

/** Nimmt die Dateien aus belege_feld() an. Gibt [Nummern der neuen Belege, Fehlertexte] zurück. */
function belege_hochladen(int $firma): array
{
    anmeldung_verlangen(bereich: 'hochladen');
    $dateien = $_FILES['belege'] ?? null;
    $neue = $fehler = [];
    foreach (is_array($dateien['name'] ?? null) ? $dateien['name'] : [] as $i => $name) {
        if ($dateien['error'][$i] === UPLOAD_ERR_NO_FILE || !is_string($name)) {
            continue;
        }
        $datei = ['name' => $name, 'error' => $dateien['error'][$i], 'size' => $dateien['size'][$i], 'tmp_name' => $dateien['tmp_name'][$i]];
        $problem = datei_problem($datei, BELEG_TYPEN);
        if ($problem === null) {
            [$id, $schon] = beleg_aufnehmen($firma, $datei['tmp_name'], $name, move_uploaded_file(...));
            $schon ? $problem = 'Diese Datei gibt es schon als Beleg ' . $id . '.' : $neue[] = $id;
        }
        if ($problem !== null) {
            $fehler[] = mb_scrub($name) . ': ' . $problem;
        }
    }
    return [$neue, $neue || $fehler ? $fehler : ['Bitte wähle eine Datei aus.']];
}

/** Was über einen Beleg bekannt ist, bei einer E-Rechnung ihr Inhalt. */
function beleg_angaben(array $beleg): void
{
    $daten = $beleg['daten'];
    $angaben = ($daten ? ['An' => $daten['an'] ?? '', 'Von' => $daten['name'], 'Anschrift' => $daten['anschrift'], 'USt-IdNr.' => $daten['ustid'], 'IBAN' => iban_text($daten['iban']), 'Nummer' => $daten['nummer'],
        'Datum' => $daten['datum'] === '' ? '' : tag_text($daten['datum']), 'Fällig' => $daten['faellig'] === '' ? '' : tag_text($daten['faellig']), 'Betrag' => betrag_text($daten['brutto']) . ' ' . $daten['waehrung'] . ($daten['gutschrift'] ? ', Gutschrift' : ''),
        'Steuer' => implode(', ', array_map(fn (array $teil): string => satz_text($teil[1]) . ' auf ' . betrag_text($teil[2]) . ': ' . betrag_text($teil[3]), $daten['steuern']))] : [])
        + ['Datei' => $beleg['name'] . ' (' . datei_groesse($beleg['groesse']) . ')', 'Hochgeladen' => date('d.m.Y, H:i', $beleg['zeit']) . ' Uhr, ' . $beleg['wer']];
    echo '<section class="karte"><h2>' . ($daten ? 'E-Rechnung' : 'Angaben') . '</h2><dl class="angaben spalten">';
    foreach (array_filter($angaben, fn (string $wert): bool => $wert !== '') as $name => $wert) {
        echo '<div><dt>' . $name . '</dt><dd>' . e($wert) . '</dd></div>';
    }
    if (($problem = beleg_empfaenger_problem($beleg['firma'], $daten)) !== null) {
        echo '</dl><p class="meldung fehler">' . e($problem) . ' Gehört sie zu einer anderen Firma, lösche sie hier und lade sie dort hoch.</p><dl>';
    }
    echo '</dl>' . ($daten ? '<p class="hilfe">Diese Angaben hat das Backend aus der Datei gelesen. Prüfe sie, bevor du buchst.</p>' : '') . "</section>\n";
}

/** Zeigt einen Beleg neben dem Formular. Eine E-Rechnung als XML kann ein Browser nicht zeigen, mit $angaben stehen dort ihre Daten. */
function beleg_vorschau(array $beleg, bool $angaben = false): void
{
    $adresse = '/admin/belegdatei.php?id=' . $beleg['id'];
    echo '<aside class="belegvorschau" aria-label="Beleg">';
    if ($angaben && dateiendung($beleg['name']) === 'xml') {
        beleg_angaben($beleg);
    }
    if (!darf('herunterladen')) {
        echo '<p class="hilfe">Du darfst Dateien nicht öffnen.</p>';
    } else {
        $endung = dateiendung($beleg['name']);
        echo '<a class="knopf klein zweitrangig" href="' . $adresse . '"' . ($endung === 'xml' ? '' : ' target="_blank" rel="noopener"') . '>' . ($endung === 'xml' ? 'Datei herunterladen' : 'Beleg öffnen') . '</a>';
        if ($endung === 'pdf') {
            echo '<iframe src="' . $adresse . '" title="Beleg ' . $beleg['id'] . '"></iframe>';
        } elseif ($endung !== 'xml') {
            echo '<img src="' . $adresse . '" alt="Beleg ' . $beleg['id'] . '">';
        }
    }
    echo "</aside>\n";
}

function posten_marker(array $posten): string
{
    [$text, $farbe] = match (true) {
        $posten['offen'] === 0 => ['Bezahlt', ' gut'],
        $posten['offen'] < 0 => [$posten['betrag'] < 0 ? 'Gutschrift' : 'Guthaben', ''],
        $posten['faellig'] < date('Y-m-d') => ['Überfällig', ' farbe-rot'],
        default => ['Offen', ''],
    };
    return '<span class="marker' . $farbe . '">' . $text . '</span>' . ($posten['status'] === 'entwurf' || $posten['entwuerfe'] ? '<span class="marker">Entwurf</span>' : '');
}

/* ---------- Zeitraum ---------- */

/** Gewähltes Geschäftsjahr und Zeitraum aus der Adresse: ['jahr' => …, 'jahre' => …, 'wahl' => …, 'von' => …, 'bis' => …]. */
function buch_zeitraum(int $firma): array
{
    $jahre = buchjahre($firma);
    $heute = date('Y-m-d');
    $jahr = $jahre[(int) aus_adresse('jahr')] ?? current(array_filter($jahre, fn (array $jahr): bool => $jahr['beginn'] <= $heute && $heute <= $jahr['ende'])) ?: current($jahre);
    $zeiten = buch_zeiten($firma, $jahr);
    $wahl = isset($zeiten[aus_adresse('zeit')]) ? aus_adresse('zeit') : '';
    return ['jahr' => $jahr, 'jahre' => $jahre, 'wahl' => $wahl, 'zeiten' => $zeiten, 'von' => $zeiten[$wahl][1], 'bis' => $zeiten[$wahl][2]];
}

/** Auswahl innerhalb eines Geschäftsjahrs: Schlüssel => [Name, von, bis]. */
function buch_zeiten(int $firma, array $jahr): array
{
    $monate = array_values(array_filter(buchmonate($firma), fn (array $monat): bool => $monat['jahr'] === $jahr['id']));
    $zeiten = ['' => ['Ganzes Jahr', $jahr['beginn'], $jahr['ende']]];
    if (count($monate) === 12) {
        foreach (array_chunk($monate, 3) as $i => $teil) {
            $zeiten['q' . ($i + 1)] = [($i + 1) . '. Quartal', $teil[0]['beginn'], $teil[2]['ende']];
        }
    }
    foreach ($monate as $monat) {
        $zeiten[substr($monat['beginn'], 0, 7)] = [buchmonat_name($monat), $monat['beginn'], $monat['ende']];
    }
    return $zeiten;
}

/** Knöpfe zum Wechseln des Geschäftsjahrs. */
function buch_jahreswahl(int $firma, array $jahr, string $seite): void
{
    $jahre = buchjahre($firma);
    if (count($jahre) < 2) {
        return;
    }
    echo '<nav class="zeitraum" aria-label="Geschäftsjahr">';
    foreach ($jahre as $id => $eines) {
        echo '<a href="/admin/' . $seite . '?jahr=' . $id . '"' . ($id === $jahr['id'] ? ' aria-current="true"' : '') . '>' . buchjahr_name($eines) . '</a>';
    }
    echo "</nav>\n";
}

function buch_zeitraum_felder(array $zeitraum): void
{
    echo '<select name="jahr" aria-label="Geschäftsjahr">';
    foreach ($zeitraum['jahre'] as $id => $jahr) {
        echo '<option value="' . $id . '"' . ($id === $zeitraum['jahr']['id'] ? ' selected' : '') . '>' . buchjahr_name($jahr) . '</option>';
    }
    echo '</select><select name="zeit" aria-label="Zeitraum">';
    foreach ($zeitraum['zeiten'] as $wahl => [$name]) {
        echo '<option value="' . $wahl . '"' . ((string) $wahl === $zeitraum['wahl'] ? ' selected' : '') . '>' . $name . '</option>';
    }
    echo "</select>\n";
}

/** Für Links, die den Zeitraum behalten. */
function buch_zeitraum_adresse(array $zeitraum): array
{
    return array_filter(['jahr' => $zeitraum['jahr']['id'], 'zeit' => $zeitraum['wahl']]);
}

/* ---------- Felder ---------- */

/** Auswahl eines Kontos, geordnet nach Kategorie. $namen: attributes für das Feld, wenn es in einer Tabelle steht. */
function kontowahl(string $name, string $beschriftung, array $konten, int $wert, ?string $fehler = null, string $hilfe = '', bool $in_tabelle = false): void
{
    $id = trim((string) preg_replace('/[^a-z0-9]+/', '-', $name), '-');
    echo $in_tabelle ? '' : '<div class="feld"><label for="' . $id . '">' . e($beschriftung) . '</label>';
    echo '<select id="' . $id . '" name="' . e($name) . '"' . ($in_tabelle ? ' aria-label="' . e($beschriftung) . '"' : '') . ($fehler ? ' aria-invalid="true"' : '')
        . ($hilfe ? ' aria-describedby="' . $id . '-hilfe"' : '') . ' data-konto><option value="">' . ($in_tabelle ? 'Konto' : 'Bitte wählen') . '</option>';
    $gruppe = null;
    foreach ($konten as $konto) {
        if ($konto['kategorie'] !== $gruppe) {
            echo ($gruppe === null ? '' : '</optgroup>') . '<optgroup label="' . e($konto['kategorie']) . '">';
            $gruppe = $konto['kategorie'];
        }
        echo '<option value="' . $konto['id'] . '" data-steuer="' . e($konto['steuer']) . '"' . ($konto['id'] === $wert ? ' selected' : '') . '>' . e($konto['name'] . ' (' . $konto['nummer'] . ')') . '</option>';
    }
    echo ($gruppe === null ? '' : '</optgroup>') . '</select>'
        . ($hilfe ? '<p class="hilfe" id="' . $id . '-hilfe">' . e($hilfe) . '</p>' : '') . ($fehler && !$in_tabelle ? '<p class="feldfehler">' . e($fehler) . '</p>' : '') . ($in_tabelle ? '' : '</div>') . "\n";
}

/** $wert: id des Schlüssels, 0 für ohne, -1 für den Vorschlag des Kontos. */
function steuerwahl(string $name, array $schluessel, int $wert, ?string $fehler = null, bool $in_tabelle = false): void
{
    $id = trim((string) preg_replace('/[^a-z0-9]+/', '-', $name), '-');
    echo ($in_tabelle ? '' : '<div class="feld"><label for="' . $id . '">Steuer</label>') . '<select id="' . $id . '" name="' . e($name) . '"' . ($in_tabelle ? ' aria-label="Steuer"' : '') . ($fehler ? ' aria-invalid="true"' : '') . ' data-steuerwahl>'
        . ($in_tabelle ? '' : '<option value="-1">Wie beim Konto vorgeschlagen</option>') . '<option value="0"' . ($wert === 0 ? ' selected' : '') . '>' . ($in_tabelle ? 'Ohne' : 'Ohne Steuerschlüssel') . '</option>';
    foreach ($schluessel as $s) {
        echo '<option value="' . $s['id'] . '" data-kennung="' . e($s['kennung']) . '" data-ab="' . $s['ab'] . '" data-bis="' . $s['bis'] . '"' . ($s['id'] === $wert ? ' selected' : '') . '>'
            . e($in_tabelle ? $s['kennung'] : $s['name'] . ' (' . $s['kennung'] . ')') . ($s['bis'] === '' ? '' : ' bis ' . tag_text($s['bis'])) . '</option>';
    }
    echo '</select>' . ($fehler && !$in_tabelle ? '<p class="feldfehler">' . e($fehler) . '</p>' : '') . ($in_tabelle ? '' : '</div>') . "\n";
}

/** Konten für das Feld eines einfachen Formulars. */
function konten_fuer(array $konten, string $wofuer): array
{
    return array_filter($konten, fn (array $konto): bool => match ($wofuer) {
        'ausgabe' => $konto['art'] === 'aufwand' || $konto['rolle'] === 'anlage',
        'einnahme' => $konto['art'] === 'ertrag',
        'geld-ausgabe' => in_array($konto['rolle'], ['geld', 'privat', 'verbindlichkeit'], true),
        'geld-einnahme' => in_array($konto['rolle'], ['geld', 'privat', 'forderung'], true),
        default => true,
    });
}

/* ---------- Ausgabe ---------- */

function buchung_marker(array $buchung): string
{
    $stand = buchung_stand($buchung);
    return '<span class="marker' . ($stand === 'Fest' ? ' gut' : '') . '">' . $stand . '</span>';
}

/** Liste von Buchungen, die hinter einer Zahl stehen. $betraege: [Buchung => Cent oder null]. Ohne $seite wird nicht geblättert. */
function buchungsliste(int $firma, array $betraege, string $seite, array $adresse): void
{
    $pro_seite = 100;
    $aktuell = $seite === '' ? 1 : max(1, min(100000, (int) aus_adresse('seite')));
    $teil = array_slice($betraege, ($aktuell - 1) * $pro_seite, $pro_seite, true);
    $buchungen = $teil ? array_column(buch_abfrage('SELECT * FROM buchungen WHERE firma = ? AND id IN (' . implode(', ', array_fill(0, count($teil), '?')) . ')', [$firma, ...array_keys($teil)])->fetchAll(), null, 'id') : [];
    if ($seite !== '') {
        echo '<p>' . (count($betraege) === 1 ? 'Eine Buchung' : count($betraege) . ' Buchungen') . ', zusammen ' . betrag_text(array_sum($betraege)) . " €.</p>\n";
    }
    echo '<ul class="liste">';
    foreach ($teil as $id => $cent) {
        $buchung = $buchungen[$id];
        echo '<li><a class="zeile" href="/admin/buchung.php?id=' . $id . '"><span class="haupt"><strong>' . e($buchung['text']) . '</strong><span class="hilfe">' . tag_text($buchung['datum']) . ', Nr. ' . $buchung['nummer']
            . ($buchung['belegnummer'] === '' ? '' : ', Beleg ' . e($buchung['belegnummer'])) . '</span></span><span class="neben">' . ($cent === null ? '' : betrag_text($cent) . ' €') . '</span>' . symbol('weiter') . '</a></li>';
    }
    echo "</ul>\n";
    if ($seite !== '') {
        blaettern($seite, $adresse, $aktuell, (int) ceil(count($betraege) / $pro_seite));
    }
}

/** Zeilen einer Buchung als Tabelle. */
function buchungszeilen(array $buchung): void
{
    $summe = fn (string $seite): int => array_sum(array_column($buchung['zeilen'], $seite));
    ?>
<div class="tabelle"><table>
    <thead><tr><th>Konto</th><th>Steuer</th><th class="zahl">Soll</th><th class="zahl">Haben</th></tr></thead>
    <tbody>
<?php foreach ($buchung['zeilen'] as $zeile): ?>
        <tr><td><a href="/admin/buchkonten.php?id=<?= $zeile['konto'] ?>"><?= e($zeile['konto_nummer']) ?></a> <?= e($zeile['konto_name']) ?><?= $zeile['text'] === '' ? '' : '<br><span class="hilfe">' . e($zeile['text']) . '</span>' ?></td>
            <td><?= e($zeile['schluessel_text']) ?></td><td class="zahl"><?= $zeile['soll'] ? betrag_text($zeile['soll']) : '' ?></td><td class="zahl"><?= $zeile['haben'] ? betrag_text($zeile['haben']) : '' ?></td></tr>
<?php endforeach; ?>
    </tbody>
    <tfoot><tr><th colspan="2">Summe</th><th class="zahl"><?= betrag_text($summe('soll')) ?></th><th class="zahl"><?= betrag_text($summe('haben')) ?></th></tr></tfoot>
</table></div>
<?php
}

/** Werte aus dem Verlauf lesbar: Aus der Nummer eines Kontos oder Schlüssels wird sein Name. */
function verlauf_text(int $firma, string $json): string
{
    static $konten = [], $schluessel = [];
    $konten[$firma] ??= buchkonten($firma);
    $schluessel[$firma] ??= steuerschluessel($firma);
    $namen = ['geldkonto' => 'Gegenkonto', 'belegdatum' => 'Belegdatum', 'belegnummer' => 'Belegnummer', 'pruefsumme' => 'Prüfsumme', 'fremdnummer' => 'Nummer beim Steuerbüro', 'automatik' => 'Automatik bei DATEV', 'datev' => 'Schlüssel bei DATEV', 'berater' => 'Beraternummer', 'mandant' => 'Mandantennummer', 'laenge' => 'Stellen der Konten', 'rahmen' => 'Kontenrahmen', 'von' => 'Von', 'nach' => 'Nach', 'ab' => 'Gilt ab', 'bis' => 'Gilt bis', 'faellig' => 'Fällig', 'rueck' => 'Rückzahlung', 'posten' => 'Rechnung', 'ustid' => 'USt-IdNr.', 'iban' => 'IBAN', 'gebuehren' => 'Gebühren', 'erloes19' => 'Einnahmen 19 %', 'erloes7' => 'Einnahmen 7 %', 'erloes0' => 'Einnahmen ohne Steuer', 'kunde' => 'Akte', 'vorgang' => 'Vorgang', 'datei' => 'Datei', 'enthaelt' => 'Enthält', 'feld' => 'Zeile im Formular oder Abschluss', 'turnus' => 'Voranmeldung', 'sonder' => 'Sondervorauszahlung', 'monate' => 'Nutzungsdauer in Monaten', 'vorher' => 'Schon abgeschrieben', 'buchung' => 'Vorgang', 'bankkonto' => 'Bankkonto'];
    $teil = function (string $feld, mixed $wert) use (&$teil, $firma, $konten, $schluessel, $namen): string {
        $text = match (true) {
            is_array($wert) => '(' . implode('; ', array_map(fn (array $zeile): string => implode(', ', array_map($teil, array_keys($zeile), $zeile)), $wert)) . ')',
            in_array($feld, ['konto', 'geldkonto', 'von', 'nach', 'bankkonto', 'vorsteuerkonto', 'umsatzsteuerkonto', ...array_keys(UEBERNAHME_KONTEN)], true) && is_int($wert) => $konten[$firma][$wert]['nummer'] ?? (string) $wert,
            $feld === 'steuer' && is_int($wert) => $schluessel[$firma][$wert]['kennung'] ?? 'ohne',
            in_array($feld, ['betrag', 'abzug', 'soll', 'haben', 'kosten', 'vorher', 'sonder'], true) => betrag_text((int) $wert),
            $feld === 'satz' => satz_text((int) $wert),
            $feld === 'posten' => posten_laden($firma, (int) $wert)['nummer'] ?? (string) $wert,
            $feld === 'kunde' => (string) kundennummer((int) $wert),
            $wert === BUCHUNGSART_ZAHLUNG => 'Zahlung',
            $feld === 'art' => BUCHUNGSARTEN[$wert] ?? BUCHKONTO_ARTEN[$wert][0] ?? STEUERARTEN[$wert][0] ?? (string) $wert,
            in_array($feld, ['gewinn', 'umsatzsteuer', 'versteuerung'], true) => GEWINN_ARTEN[$wert] ?? UMSATZSTEUER_ARTEN[$wert] ?? VERSTEUERUNG_ARTEN[$wert] ?? (string) $wert,
            $feld === 'steuer' && isset(DATEV_STEUER[$wert]) => DATEV_STEUER[$wert][0],
            $feld === 'turnus' => USTTURNUS[$wert] ?? (string) $wert,
            $feld === 'methode' => ANLAGE_METHODEN[$wert][0] ?? (string) $wert,
            in_array($feld, ['aktiv', 'rueck', 'dauerfrist'], true) => $wert ? 'ja' : 'nein',
            is_string($wert) && preg_match('/^\d{4}-\d\d-\d\d$/D', $wert) === 1 => tag_text($wert),
            default => (string) $wert,
        };
        return ($namen[$feld] ?? mb_strtoupper(mb_substr($feld, 0, 1)) . mb_substr($feld, 1)) . ': ' . ($text === '' ? 'leer' : $text);
    };
    $werte = $json === '' ? [] : json_decode($json, true, 16, JSON_THROW_ON_ERROR);
    return implode(', ', array_map($teil, array_map(strval(...), array_keys($werte)), $werte));
}

/* ---------- Bank ---------- */

/** Hebt eine CSV-Datei auf, bis die Spalten zugeordnet sind. Bleibt sie liegen, räumt die tägliche Aufgabe sie weg. */
function bankdatei_merken(int $konto, array $datei): void
{
    bankdatei_vergessen();
    $pfad = daten_pfad('bankdatei-' . bin2hex(random_bytes(16)));
    if (!move_uploaded_file($datei['tmp_name'], $pfad)) {
        throw new RuntimeException('Eine Bankdatei lässt sich nicht ablegen.');
    }
    $_SESSION['bankdatei'] = ['konto' => $konto, 'pfad' => $pfad, 'name' => banktext($datei['name'], 120)];
}

function bankdatei_vergessen(): void
{
    if (is_file($_SESSION['bankdatei']['pfad'] ?? '')) {
        unlink($_SESSION['bankdatei']['pfad']);
    }
    unset($_SESSION['bankdatei']);
}

/** Satz für den Benutzer zum Ergebnis von bankauszuege_einlesen(). */
function bank_meldung(array $zahlen): string
{
    $viele = fn (int $anzahl, string $einer, string $mehrere): string => $anzahl === 1 ? $einer : $anzahl . ' ' . $mehrere;
    return implode(' ', array_filter([
        $zahlen['neu'] ? $viele($zahlen['neu'], 'Ein neuer Umsatz ist', 'neue Umsätze sind') . ' eingelesen.' : 'In der Datei steht kein neuer Umsatz.',
        $zahlen['schon'] ? $viele($zahlen['schon'], 'Einer war', 'waren') . ' schon da.' : '',
        $zahlen['alt'] ? $viele($zahlen['alt'], 'Einer liegt', 'liegen') . ' vor deinem ersten Geschäftsjahr und wurde' . ($zahlen['alt'] === 1 ? '' : 'n') . ' ausgelassen.' : '',
        $zahlen['vorgemerkt'] ? $viele($zahlen['vorgemerkt'], 'Einer ist', 'sind') . ' bei der Bank nur vorgemerkt und komm' . ($zahlen['vorgemerkt'] === 1 ? 't' : 'en') . ' beim nächsten Mal.' : '',
        $zahlen['fremd'] ? $viele($zahlen['fremd'], 'Einer ist', 'sind') . ' nicht in Euro. Buche ' . ($zahlen['fremd'] === 1 ? 'ihn' : 'sie') . ' von Hand.' : '',
    ]));
}

/** Setzt den Vorschlag mit diesem Schlüssel um, wenn es ihn noch gibt. Gibt null oder das Problem zurück. */
function bank_vorschlag_annehmen(int $firma, ?array $umsatz, string $schluessel): ?string
{
    if (!$umsatz || $umsatz['rest'] === 0) {
        return 'Dieser Umsatz ist schon zugeordnet.';
    }
    $kontext = bank_kontext($firma, $umsatz['konto']);
    foreach (umsatz_vorschlaege($kontext, $umsatz) as $vorschlag) {
        if ($vorschlag['schluessel'] === $schluessel) {
            return umsatz_vorschlag_umsetzen($kontext, $umsatz, $vorschlag);
        }
    }
    return 'Diesen Vorschlag gibt es nicht mehr. Inzwischen hat sich etwas geändert.';
}

function umsatz_marker(array $umsatz): string
{
    return match (true) {
        $umsatz['ausgelassen'] !== '' => '<span class="marker">Ausgelassen</span>',
        $umsatz['rest'] === 0 => '<span class="marker gut">Zugeordnet</span>',
        $umsatz['buchungen'] > 0 => '<span class="marker">Teilweise</span>',
        default => '',
    };
}

/** Übernommene Rechnungen, die laut Bank bezahlt, unter „Zahlung“ aber noch offen sind: ihre Nummern. */
function bank_bezahlte_rechnungen(int $firma): array
{
    $nummern = buch_abfrage("SELECT DISTINCT SUBSTR(schluessel, 10), posten.id FROM uebernommen JOIN posten ON posten.buchung = uebernommen.buchung JOIN ausgleich ON posten = posten.id JOIN umsatzbuchungen AS u ON u.buchung = ausgleich.buchung
        WHERE uebernommen.firma = ? AND schluessel LIKE 'rechnung:%' AND ausgleich.betrag > 0 AND NOT EXISTS (SELECT 1 FROM uebernommen AS z WHERE z.buchung = ausgleich.buchung) AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = u.buchung)
        ORDER BY posten.id DESC LIMIT 500", [$firma])->fetchAll(PDO::FETCH_COLUMN);
    return array_values(array_filter($nummern, fn (string $nummer): bool => (bool) abfrage('SELECT EXISTS (SELECT 1 FROM rechnungen WHERE nummer = ? AND summe > COALESCE((SELECT SUM(betrag) FROM zahlungen WHERE rechnung = rechnungen.id), 0) AND NOT EXISTS (SELECT 1 FROM rechnungen AS s WHERE s.storno_zu = rechnungen.id))', [$nummer])->fetchColumn()));
}

/** Zeigt über einem Formular, zu welchem Umsatz die Buchung gehört. */
function umsatz_hinweis(array $umsatz): void
{
    echo '<div class="tipp"><p><strong>' . ($umsatz['betrag'] > 0 ? 'Geldeingang' : 'Geldausgang') . ' vom ' . tag_text($umsatz['tag']) . ', ' . betrag_text($umsatz['rest']) . ' €</strong><br>'
        . e(mb_strimwidth(implode(', ', array_filter([$umsatz['name'], $umsatz['zweck']])), 0, 200, '…')) . "</p></div>\n";
}
