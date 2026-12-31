<?php
declare(strict_types=1);

/*
 * Liest Umsätze aus Dateien der Bank: CAMT (camt.052 und camt.053, auch mehrere in einer ZIP-Datei) und CSV.
 * Was sich nicht sicher lesen lässt, bricht das Einlesen ab. Es fällt nie stillschweigend ein Umsatz weg.
 *
 * Ein Auszug: iban (des eigenen Kontos oder leer), quelle, umsaetze [[tag, betrag, name, iban, zweck], …],
 * staende [Tag => Cent], vorgemerkt und fremd (Anzahl ausgelassener Umsätze: noch nicht gebucht oder nicht in Euro).
 */

const BANK_TYPEN = ['xml' => ['xml', 'application/xml'], 'zip' => ['zip', 'application/zip'], 'csv' => ['text', 'text/csv'], 'txt' => ['text', 'text/plain']];
const BANKDATEI_MAX = 10 * 1024 * 1024;
const BANK_MAX_UMSAETZE = 20000;

/** Was eine Spalte einer CSV-Datei bedeuten kann. */
const BANKSPALTEN = [
    '' => 'Nicht einlesen', 'tag' => 'Buchungstag', 'betrag' => 'Betrag', 'soll' => 'Betrag, der weggeht (Soll)', 'haben' => 'Betrag, der ankommt (Haben)', 'seite' => 'Soll oder Haben (S/H)',
    'name' => 'Name des anderen', 'zahler' => 'Name dessen, der zahlt', 'empfaenger' => 'Name des Empfängers', 'iban' => 'IBAN des anderen', 'zweck' => 'Verwendungszweck', 'stand' => 'Kontostand danach',
    'waehrung' => 'Währung', 'eigen' => 'Eigene IBAN',
];
/** So nennen Banken ihre Spalten, ohne Umlaute und ohne „in EUR“. */
const BANKSPALTEN_NAMEN = [
    'tag' => ['buchungstag', 'buchungsdatum', 'buchung', 'datum', 'booking date', 'date'],
    'betrag' => ['betrag', 'umsatz', 'amount', 'buchungsbetrag'],
    'soll' => ['soll', 'belastung', 'ausgang', 'lastschrift'],
    'haben' => ['haben', 'gutschrift', 'eingang'],
    'seite' => ['soll/haben', 's/h', 'soll/haben-kennzeichen', 'sh', 'kennzeichen'],
    'name' => ['name zahlungsbeteiligter', 'beguenstigter/zahlungspflichtiger', 'beguenstigter / auftraggeber', 'beguenstigter/auftraggeber', 'auftraggeber/empfaenger', 'auftraggeber / empfaenger', 'empfaenger/auftraggeber',
        'auftraggeber/beguenstigter', 'auftraggeber / beguenstigter', 'empfaenger/zahlungspflichtiger', 'name', 'partner name', 'payee', 'gegenkonto name'],
    'zahler' => ['zahlungspflichtige*r', 'zahlungspflichtiger', 'auftraggeber', 'absender'],
    'empfaenger' => ['zahlungsempfaenger*in', 'zahlungsempfaenger', 'empfaenger', 'beguenstigter'],
    'iban' => ['iban zahlungsbeteiligter', 'kontonummer/iban', 'iban', 'iban / kontonummer', 'kontonummer', 'partner iban', 'account number', 'iban/kontonummer', 'gegenkonto iban'],
    'zweck' => ['verwendungszweck', 'vorgang/verwendungszweck', 'zweck', 'payment reference', 'beschreibung', 'description', 'referenz'],
    'stand' => ['saldo', 'saldo nach buchung', 'kontostand', 'balance', 'kontostand nach buchung'],
    'waehrung' => ['waehrung', 'currency'],
    'eigen' => ['iban auftragskonto', 'auftragskonto', 'iban kontoinhaber'],
];

/** Gibt ['auszuege' => […]] zurück, bei CSV stattdessen ['kopf' => [Spalten], 'zeilen' => [Nummer in der Datei => Werte]]. */
function bankdatei_lesen(string $pfad, string $endung): array
{
    if (filesize($pfad) > BANKDATEI_MAX) {
        throw new BuchungFehler('Die Datei ist zu groß. Lade bei der Bank einen kürzeren Zeitraum herunter.');
    }
    if ($endung === 'zip') {
        return ['auszuege' => bankzip_lesen($pfad)];
    }
    $inhalt = (string) file_get_contents($pfad);
    return $endung === 'xml' ? ['auszuege' => camt_lesen($inhalt)] : bankcsv_lesen($inhalt);
}

function bankzip_lesen(string $pfad): array
{
    $zip = new ZipArchive();
    if ($zip->open($pfad, ZipArchive::RDONLY) !== true) {
        throw new BuchungFehler('Die ZIP-Datei lässt sich nicht öffnen.');
    }
    $auszuege = [];
    $gesamt = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $eintrag = $zip->statIndex($i);
        if (!$eintrag || !str_ends_with(strtolower($eintrag['name']), '.xml')) {
            continue;
        }
        // Die Größe im Verzeichnis kann gelogen sein, deshalb zählt, was wirklich herauskommt.
        $inhalt = $zip->getFromIndex($i, BANKDATEI_MAX + 1);
        $gesamt += strlen((string) $inhalt);
        if ($inhalt === false || strlen($inhalt) > BANKDATEI_MAX || $gesamt > 4 * BANKDATEI_MAX) {
            throw new BuchungFehler('In der ZIP-Datei steckt zu viel. Lade bei der Bank einen kürzeren Zeitraum herunter.');
        }
        array_push($auszuege, ...camt_lesen($inhalt));
    }
    $zip->close();
    return $auszuege ?: throw new BuchungFehler('In der ZIP-Datei ist kein Kontoauszug im Format CAMT.');
}

/* ---------- CAMT ---------- */

/** Erstes Kind mit diesem Namen, dann dessen Kind und so weiter, egal mit welchem Namensraum. */
function xml_kind(?DOMNode $knoten, string ...$pfad): ?DOMElement
{
    foreach ($pfad as $name) {
        $knoten = xml_kinder($knoten, $name)[0] ?? null;
    }
    return $knoten;
}

function xml_kinder(?DOMNode $knoten, string $name): array
{
    $gefunden = [];
    for ($kind = $knoten?->firstChild; $kind; $kind = $kind->nextSibling) {
        if ($kind instanceof DOMElement && $kind->localName === $name) {
            $gefunden[] = $kind;
        }
    }
    return $gefunden;
}

function xml_text(?DOMNode $knoten, string ...$pfad): string
{
    return banktext(xml_kind($knoten, ...$pfad)->textContent ?? '');
}

/** Eine Zeile ohne Steuerzeichen. */
function banktext(string $text, int $laenge = 1000): string
{
    return mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($text))), 0, $laenge);
}

function camt_lesen(string $xml): array
{
    $dom = fremdes_xml($xml);
    $auszuege = array_merge(...array_map(fn (string $art): array => array_merge(...array_map(fn (DOMElement $e): array => xml_kinder($e, $art === 'BkToCstmrStmt' ? 'Stmt' : 'Rpt'), xml_kinder($dom?->documentElement, $art))), ['BkToCstmrStmt', 'BkToCstmrAcctRpt']));
    if (!$auszuege) {
        throw new BuchungFehler(xml_kind($dom?->documentElement, 'BkToCstmrDbtCdtNtfctn') ? 'Das ist eine Sammlerdatei (camt.054). Lade bei der Bank den Kontoauszug als CAMT herunter.' : 'Die XML-Datei ist kein Kontoauszug im Format CAMT.');
    }
    $cent = function (?DOMElement $betrag): int {
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2})0*)?$/D', xml_text($betrag), $t)) {
            throw new BuchungFehler('In der Datei steht ein Betrag, der sich nicht lesen lässt.');
        }
        return (int) $t[1] * 100 + (int) str_pad($t[2] ?? '', 2, '0');
    };
    $tag = fn (?DOMElement $datum): ?string => $datum ? banktag(substr(xml_text($datum, 'Dt') ?: xml_text($datum, 'DtTm'), 0, 10)) : null;
    $euro = fn (?DOMElement $betrag): bool => $betrag?->getAttribute('Ccy') === 'EUR';
    $fertig = [];
    foreach ($auszuege as $auszug) {
        $eins = ['iban' => xml_text($auszug, 'Acct', 'Id', 'IBAN'), 'quelle' => $auszug->localName === 'Stmt' ? 'camt.053' : 'camt.052', 'umsaetze' => [], 'staende' => [], 'vorgemerkt' => 0, 'fremd' => 0];
        foreach (xml_kinder($auszug, 'Bal') as $stand) {
            // CLBD: Stand am Ende des Tages, nur mit gebuchten Umsätzen.
            if (xml_text($stand, 'Tp', 'CdOrPrtry', 'Cd') === 'CLBD' && $euro(xml_kind($stand, 'Amt')) && ($am = $tag(xml_kind($stand, 'Dt')))) {
                $eins['staende'][$am] = $cent(xml_kind($stand, 'Amt')) * (xml_text($stand, 'CdtDbtInd') === 'DBIT' ? -1 : 1);
            }
        }
        foreach (xml_kinder($auszug, 'Ntry') as $eintrag) {
            if ((xml_text($eintrag, 'Sts', 'Cd') ?: xml_text($eintrag, 'Sts')) !== 'BOOK') {
                $eins['vorgemerkt']++;
                continue;
            }
            $betrag = xml_kind($eintrag, 'Amt');
            if (!$euro($betrag)) {
                $eins['fremd']++;
                continue;
            }
            $seite = xml_text($eintrag, 'CdtDbtInd');
            $am = $tag(xml_kind($eintrag, 'BookgDt')) ?? $tag(xml_kind($eintrag, 'ValDt'));
            if ($am === null || !in_array($seite, ['CRDT', 'DBIT'], true)) {
                throw new BuchungFehler('In der Datei steht ein Umsatz ohne Datum oder Richtung. Es wurde nichts eingelesen.');
            }
            $cents = $cent($betrag);
            if ($cents === 0) {
                continue;
            }
            $namen = $ibans = $zwecke = [];
            // Bei einer Rücklastschrift stehen Zahler und Empfänger noch wie beim ersten Mal.
            $anderer = ($seite === 'CRDT') !== (xml_text($eintrag, 'RvslInd') === 'true') ? ['Dbtr', 'Cdtr'] : ['Cdtr', 'Dbtr'];
            foreach (xml_kinder($eintrag, 'NtryDtls') as $gruppe) {
                foreach (array_slice(xml_kinder($gruppe, 'TxDtls'), 0, 200) as $einzeln) {
                    $parteien = xml_kind($einzeln, 'RltdPties');
                    $wer = array_values(array_filter($anderer, fn (string $wer): bool => xml_kind($parteien, $wer) || xml_kind($parteien, $wer . 'Acct')))[0] ?? $anderer[0];
                    $namen[] = xml_text($parteien, $wer, 'Nm') ?: xml_text($parteien, $wer, 'Pty', 'Nm');
                    $ibans[] = xml_text($parteien, $wer . 'Acct', 'Id', 'IBAN');
                    $kennung = xml_text($einzeln, 'Refs', 'EndToEndId');
                    $info = xml_kind($einzeln, 'RmtInf');
                    array_push($zwecke, ...array_map(fn (DOMElement $e): string => banktext($e->textContent), xml_kinder($info, 'Ustrd')),
                        ...array_map(fn (DOMElement $e): string => xml_text($e, 'CdtrRefInf', 'Ref'), xml_kinder($info, 'Strd')), ...[$kennung === 'NOTPROVIDED' ? '' : $kennung]);
                }
            }
            $zusammen = fn (array $teile): string => implode(', ', array_unique(array_filter($teile, fn (string $teil): bool => $teil !== '')));
            $eins['umsaetze'][] = ['tag' => $am, 'betrag' => $seite === 'CRDT' ? $cents : -$cents, 'name' => banktext($zusammen($namen), 200), 'iban' => count(array_unique($ibans)) === 1 ? bankiban($ibans[0]) : '',
                'zweck' => banktext($zusammen($zwecke) ?: xml_text($eintrag, 'AddtlNtryInf'))];
        }
        $fertig[] = $eins;
    }
    return $fertig;
}

/* ---------- CSV ---------- */

/** Kopfzeile für den Vergleich: „Betrag (€)“ und „Betrag in EUR“ sind beide „betrag“. */
function bankspalte_name(string $name): string
{
    $name = strtr(mb_strtolower(banktext($name)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    return trim((string) preg_replace('/\s*(\((eur|€|euro)\)|in eur|in euro|eur|€)$/u', '', $name));
}

/** Banken schreiben oft ein paar Zeilen vor die Tabelle. Gesucht wird die Zeile mit den Überschriften und dazu das Trennzeichen. */
function bankcsv_lesen(string $inhalt): array
{
    $inhalt = (string) preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
    $inhalt = mb_check_encoding($inhalt, 'UTF-8') ? $inhalt : mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    $strom = fopen('php://temp', 'r+');
    fwrite($strom, str_replace(["\r\n", "\r"], "\n", $inhalt));
    $beste = null;
    foreach ([';', ',', "\t"] as $trenner) {
        rewind($strom);
        for ($i = 0; $i < 40 && ($zeile = fgetcsv($strom, null, $trenner, '"', '')) !== false; $i++) {
            $namen = array_filter(array_map(fn (?string $wert): string => bankspalte_name((string) $wert), $zeile), fn (string $wert): bool => $wert !== '');
            $treffer = count(array_filter(BANKSPALTEN_NAMEN, fn (array $worte): bool => array_intersect($worte, $namen) !== []));
            // Ohne bekannte Namen zählt die erste Zeile mit den meisten Spalten.
            $punkte = $treffer * 100 + min(99, count($namen));
            if (count($namen) >= 3 && $punkte > ($beste[0] ?? 0)) {
                $beste = [$punkte, $trenner, $i];
            }
        }
    }
    if (!$beste) {
        throw new BuchungFehler('In der Datei steht keine Tabelle mit Umsätzen.');
    }
    rewind($strom);
    $kopf = [];
    $zeilen = [];
    for ($i = 0; ($zeile = fgetcsv($strom, null, $beste[1], '"', '')) !== false; $i++) {
        $zeile = array_map(fn (?string $wert): string => banktext((string) $wert), $zeile);
        if ($i === $beste[2]) {
            $kopf = array_slice($zeile, 0, 60);
        } elseif ($i > $beste[2] && implode('', $zeile) !== '') {
            $zeilen[$i + 1] = $zeile;
        }
    }
    fclose($strom);
    return $zeilen ? ['kopf' => $kopf, 'zeilen' => $zeilen] : throw new BuchungFehler('In der Datei stehen keine Umsätze.');
}

/** Rät, was die Spalten bedeuten: [Nummer => Schlüssel aus BANKSPALTEN]. */
function bankspalten_raten(array $kopf): array
{
    $namen = array_map(bankspalte_name(...), $kopf);
    $spalten = array_fill_keys(array_keys($kopf), '');
    foreach (BANKSPALTEN_NAMEN as $feld => $worte) {
        foreach ($worte as $wort) {
            $stelle = array_search($wort, $namen, true);
            if ($stelle !== false && $spalten[$stelle] === '') {
                $spalten[$stelle] = $feld;
                break;
            }
        }
    }
    // Manche Banken schreiben alles in den Buchungstext, bei anderen steht dort nur „Überweisung“.
    $text = array_search('buchungstext', $namen, true);
    if ($text !== false && !in_array('zweck', $spalten, true)) {
        $spalten[$text] = 'zweck';
    }
    if (in_array('betrag', $spalten, true)) {
        $spalten = array_map(fn (string $feld): string => in_array($feld, ['soll', 'haben'], true) ? '' : $feld, $spalten);
    }
    return $spalten;
}

/** Warum diese Auswahl nicht reicht, oder null. */
function bankspalten_problem(array $spalten): ?string
{
    $anzahl = array_count_values(array_filter($spalten));
    foreach ($anzahl as $feld => $wie_oft) {
        if ($wie_oft > 1 && $feld !== 'zweck') {
            return '„' . BANKSPALTEN[$feld] . '“ ist zweimal ausgewählt.';
        }
    }
    return match (true) {
        !isset($anzahl['tag']) => 'Wähle die Spalte mit dem Buchungstag aus.',
        isset($anzahl['betrag']) === (isset($anzahl['soll']) && isset($anzahl['haben'])), isset($anzahl['betrag']) && (isset($anzahl['soll']) || isset($anzahl['haben'])) => 'Wähle entweder die Spalte mit dem Betrag aus oder die beiden Spalten für Soll und Haben.',
        !isset($anzahl['zweck']) && !isset($anzahl['name']) && !isset($anzahl['empfaenger']) => 'Wähle mindestens den Verwendungszweck oder einen Namen aus.',
        default => null,
    };
}

function banktag(string $text): ?string
{
    if (preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $text, $t)) {
        [, $jahr, $monat, $tag] = $t;
    } elseif (preg_match('#^(\d{1,2})[./](\d{1,2})[./](\d{4}|\d\d)$#D', $text, $t)) {
        [, $tag, $monat, $jahr] = $t;
        $jahr = strlen($jahr) === 2 ? '20' . $jahr : $jahr;
    } else {
        return null;
    }
    return checkdate((int) $monat, (int) $tag, (int) $jahr) ? sprintf('%04d-%02d-%02d', $jahr, $monat, $tag) : null;
}

/** „-1.234,56 €“, „1,234.56“ und „12,00-“ in Cent, null bei allem, was nicht eindeutig ist. */
function bankbetrag(string $text): ?int
{
    $text = (string) preg_replace('/[\s€\x{00A0}\x{202F}]|EUR/u', '', str_replace(["\u{2212}", "\u{2013}"], '-', $text));
    if (!preg_match('/^([+-]?)(.+?)(-?)$/D', $text, $t) || ($t[1] !== '' && $t[3] !== '')) {
        return null;
    }
    $zahl = match (true) {
        preg_match('/^(\d{1,9}|\d{1,3}(?:\.\d{3}){1,2})(?:,(\d{1,2}))?$/D', $t[2], $z) === 1 => $z,
        preg_match('/^(\d{1,9}|\d{1,3}(?:,\d{3}){1,2})\.(\d{1,2})$/D', $t[2], $z) === 1 => $z,
        default => null,
    };
    return $zahl === null ? null : ($t[1] === '-' || $t[3] === '-' ? -1 : 1) * ((int) str_replace(['.', ','], '', $zahl[1]) * 100 + (int) str_pad($zahl[2] ?? '', 2, '0'));
}

function bankiban(string $text): string
{
    $iban = strtoupper(str_replace(' ', '', $text));
    return preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) ? $iban : '';
}

/** Macht aus den Zeilen einen Auszug. Zeilen ohne Datum, zum Beispiel Summen am Ende, zählen nicht. */
function bankcsv_auszug(array $kopf, array $zeilen, array $spalten): array
{
    $auszug = ['iban' => '', 'quelle' => 'csv-' . substr(hash('sha256', implode("\n", $kopf)), 0, 8), 'umsaetze' => [], 'staende' => [], 'vorgemerkt' => 0, 'fremd' => 0];
    $staende = [];
    foreach ($zeilen as $nummer => $zeile) {
        $wert = fn (string $feld): string => implode(' ', array_filter(array_map(fn (int $i): string => $zeile[$i] ?? '', array_keys($spalten, $feld, true)), fn (string $teil): bool => $teil !== ''));
        $tag = banktag($wert('tag'));
        // Der Stand einer Buchung steht in einer Spalte, die sonst nichts bedeutet.
        if (preg_grep('/^(umsatz )?(vorgemerkt|pending)$/i', array_intersect_key($zeile, array_flip(array_keys($spalten, '', true))))) {
            $auszug['vorgemerkt']++;
            continue;
        }
        if (in_array('betrag', $spalten, true)) {
            $betrag = bankbetrag($wert('betrag'));
            if ($betrag !== null && in_array('seite', $spalten, true)) {
                $betrag = match (mb_strtolower($wert('seite'))) {
                    's', 'soll', 'd' => -abs($betrag),
                    'h', 'haben', 'c' => abs($betrag),
                    default => null,
                };
            }
        } else {
            $soll = $wert('soll') === '' ? 0 : bankbetrag($wert('soll'));
            $haben = $wert('haben') === '' ? 0 : bankbetrag($wert('haben'));
            $betrag = $soll === null || $haben === null ? null : $haben - abs($soll);
        }
        if ($tag === null && ($wert('tag') === '' || $betrag === null)) {
            continue;
        }
        if ($tag === null || $betrag === null) {
            throw new BuchungFehler('Zeile ' . $nummer . ': ' . ($tag === null ? 'Das Datum „' . mb_substr($wert('tag'), 0, 30) . '“' : 'Der Betrag') . ' lässt sich nicht lesen. Es wurde nichts eingelesen.');
        }
        if (!in_array(strtoupper($wert('waehrung')), ['', 'EUR', '€'], true)) {
            $auszug['fremd']++;
            continue;
        }
        if ($betrag === 0) {
            continue;
        }
        $auszug['iban'] = $auszug['iban'] ?: bankiban($wert('eigen'));
        $name = $wert('name') ?: ($wert($betrag < 0 ? 'empfaenger' : 'zahler') ?: $wert($betrag < 0 ? 'zahler' : 'empfaenger'));
        $auszug['umsaetze'][] = ['tag' => $tag, 'betrag' => $betrag, 'name' => mb_substr($name, 0, 200), 'iban' => bankiban($wert('iban')), 'zweck' => mb_substr($wert('zweck'), 0, 1000)];
        $staende[] = [$tag, $betrag, bankbetrag($wert('stand'))];
    }
    $auszug['staende'] = bankcsv_stand($staende);
    return $auszug;
}

/** Kontostand nach dem neuesten Umsatz. Nur wenn die Stände von Zeile zu Zeile aufgehen, ist klar, in welcher Richtung die Liste läuft. */
function bankcsv_stand(array $zeilen): array
{
    if (!$zeilen || in_array(null, array_column($zeilen, 2), true)) {
        return [];
    }
    foreach ([$zeilen, array_reverse($zeilen)] as $reihe) {
        $geht = true;
        for ($i = 1; $i < count($reihe) && $geht; $i++) {
            $geht = $reihe[$i][2] === $reihe[$i - 1][2] + $reihe[$i][1] && $reihe[$i][0] >= $reihe[$i - 1][0];
        }
        if ($geht) {
            [$tag, , $stand] = end($reihe);
            return [$tag => $stand];
        }
    }
    return [];
}
