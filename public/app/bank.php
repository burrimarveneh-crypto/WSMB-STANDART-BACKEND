<?php
declare(strict_types=1);

/*
 * Umsätze der Bank: speichern, mit der Buchhaltung vergleichen und Buchungen vorschlagen.
 * Was eine Buchung auf dem Bankkonto bewegt, deckt den Umsatz. Bleibt ein Rest, ist der Umsatz noch offen.
 * Aus Vorschlägen werden immer nur Entwürfe.
 */

/** 'rest': was noch keine gültige Buchung hat, 'buchungen': wie viele es gibt. */
const UMSATZ_GILT = 'umsatzbuchungen AS u WHERE NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = u.buchung)';
const UMSATZ_SQL = 'SELECT umsaetze.*, betrag - COALESCE((SELECT SUM(z.soll - z.haben) FROM zeilen AS z JOIN ' . UMSATZ_GILT . ' AND z.buchung = u.buchung AND z.konto = u.konto AND u.umsatz = umsaetze.id), 0) AS rest,
    (SELECT COUNT(*) FROM ' . UMSATZ_GILT . ' AND u.umsatz = umsaetze.id) AS buchungen FROM umsaetze';
const UMSATZ_OFFEN = "rest <> 0 AND ausgelassen = ''";
/** So weit darf eine vorhandene Buchung vom Tag des Umsatzes entfernt sein, um vorgeschlagen zu werden. */
const BANK_TAGE = 30;

/* ---------- Bankkonten ---------- */

/** Konten der Firma, die eine Bank führt: alle mit der Rolle „geld“ außer der Kasse. „Sparkasse“ ist keine. Dazu iban und spalten, wenn schon etwas eingelesen ist. */
function bankkonten(int $firma): array
{
    return array_column(buch_abfrage("SELECT konten.*, COALESCE(iban, '') AS iban, COALESCE(spalten, '') AS spalten, bankkonten.konto IS NOT NULL AS benutzt FROM konten LEFT JOIN bankkonten ON bankkonten.konto = konten.id
        WHERE konten.firma = ? AND (bankkonten.konto IS NOT NULL OR (rolle = 'geld' AND aktiv = 1 AND REPLACE(REPLACE(LOWER(name), 'sparkasse', ''), 'raiffeisenkasse', '') NOT LIKE '%kasse%')) ORDER BY bankkonten.konto IS NULL, nummer", [$firma])->fetchAll(), null, 'id');
}

/** $werte: iban oder spalten. */
function bankkonto_speichern(int $firma, int $konto, array $werte): void
{
    buch_abfrage('INSERT OR IGNORE INTO bankkonten (konto, firma) VALUES (?, ?)', [$konto, $firma]);
    foreach (array_intersect_key($werte, ['iban' => 1, 'spalten' => 1]) as $feld => $wert) {
        buch_abfrage('UPDATE bankkonten SET ' . $feld . ' = ? WHERE konto = ?', [$wert, $konto]);
    }
}

/* ---------- Einlesen ---------- */

/** Wählt die Auszüge, die zu diesem Konto gehören. Gibt [Auszüge, IBAN] zurück. */
function bankauszuege_waehlen(array $konten, int $konto, array $auszuege): array
{
    $ibans = array_values(array_unique(array_filter(array_column($auszuege, 'iban'))));
    $eigene = $konten[$konto]['iban'];
    if ($eigene === '' && count($ibans) === 1) {
        foreach ($konten as $anderes) {
            if ($anderes['iban'] === $ibans[0]) {
                throw new BuchungFehler('Diese Datei gehört zum Konto „' . $anderes['name'] . '“. Wähle es aus und lies sie noch einmal ein.');
            }
        }
        $eigene = $ibans[0];
    }
    if ($eigene === '' && $ibans) {
        throw new BuchungFehler('In der Datei stecken mehrere Konten. Trage zuerst beim Bankkonto die IBAN ein.');
    }
    // Ohne IBAN in der Datei, wie bei den meisten CSV-Dateien, gilt die Auswahl des Benutzers.
    $passend = array_values(array_filter($auszuege, fn (array $auszug): bool => $auszug['iban'] === '' || $auszug['iban'] === $eigene));
    if (!$passend) {
        throw new BuchungFehler('Diese Datei gehört zu einem anderen Konto, nämlich ' . iban_text($ibans[0]) . '.');
    }
    return [$passend, $eigene];
}

/** Speichert neue Umsätze. Gibt ['neu', 'schon', 'alt' (vor dem ersten Geschäftsjahr), 'vorgemerkt', 'fremd'] zurück. */
function bankauszuege_einlesen(int $firma, int $konto, array $auszuege, string $dateiname): array
{
    return transaktion(buch_db(), function () use ($firma, $konto, $auszuege, $dateiname): array {
        $konten = bankkonten($firma);
        if (!isset($konten[$konto])) {
            throw new BuchungFehler('Dieses Konto gibt es nicht.');
        }
        [$auszuege, $iban] = bankauszuege_waehlen($konten, $konto, $auszuege);
        $zahlen = ['neu' => 0, 'schon' => 0, 'alt' => 0, 'vorgemerkt' => array_sum(array_column($auszuege, 'vorgemerkt')), 'fremd' => array_sum(array_column($auszuege, 'fremd'))];
        $umsaetze = array_merge(...array_column($auszuege, 'umsaetze'));
        if (count($umsaetze) > BANK_MAX_UMSAETZE) {
            throw new BuchungFehler('In der Datei stehen mehr als ' . BANK_MAX_UMSAETZE . ' Umsätze. Lade bei der Bank einen kürzeren Zeitraum herunter.');
        }
        $beginn = buch_abfrage('SELECT MIN(beginn) FROM jahre WHERE firma = ?', [$firma])->fetchColumn();
        $zahlen['alt'] = count($umsaetze);
        $umsaetze = array_values(array_filter($umsaetze, fn (array $u): bool => $u['tag'] >= $beginn));
        $zahlen['alt'] -= count($umsaetze);
        $neue = bankumsaetze_neue($konto, $auszuege[0]['quelle'], $umsaetze);
        $zahlen['neu'] = count($neue);
        $zahlen['schon'] = count($umsaetze) - count($neue);
        $staende = array_filter(array_replace(...array_column($auszuege, 'staende')), fn (string $tag): bool => $tag >= $beginn, ARRAY_FILTER_USE_KEY);
        bankkonto_speichern($firma, $konto, ['iban' => $iban]);
        if (!$neue && !$staende) {
            return $zahlen;
        }
        buch_abfrage('INSERT INTO bankdateien (firma, konto, name, quelle, anzahl, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?)', [$firma, $konto, mb_substr(banktext($dateiname), 0, 120), $auszuege[0]['quelle'], count($neue), buch_wer(), time()]);
        $datei = (int) buch_db()->lastInsertId();
        // Der Reihe nach, damit die Liste auch innerhalb eines Tages wie bei der Bank läuft.
        usort($neue, fn (array $a, array $b): int => $a['tag'] <=> $b['tag']);
        $speichern = buch_db()->prepare('INSERT INTO umsaetze (firma, konto, datei, quelle, tag, betrag, name, iban, zweck) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($neue as $u) {
            $speichern->execute([$firma, $konto, $datei, $auszuege[0]['quelle'], $u['tag'], $u['betrag'], $u['name'], $u['iban'], $u['zweck']]);
        }
        foreach ($staende as $tag => $stand) {
            buch_abfrage('INSERT INTO bankstaende (konto, tag, stand, datei) VALUES (?, ?, ?, ?) ON CONFLICT (konto, tag) DO UPDATE SET stand = excluded.stand, datei = excluded.datei', [$konto, $tag, $stand, $datei]);
        }
        verlauf_schreiben($firma, 'Bankumsätze eingelesen', 'Konto ' . $konten[$konto]['nummer'], [], ['datei' => $datei, 'umsätze' => count($neue)]);
        return $zahlen;
    });
}

/**
 * Welche Umsätze sind neu? Zwei gleiche am selben Tag gibt es wirklich, deshalb wird gezählt: Stehen in der Datei drei und im Backend zwei, ist einer neu.
 * Aus einer anderen Art von Datei hat derselbe Umsatz einen anderen Text. Dann zählen nur Tag und Betrag.
 */
function bankumsaetze_neue(int $konto, string $quelle, array $umsaetze): array
{
    if (!$umsaetze) {
        return [];
    }
    $tage = array_column($umsaetze, 'tag');
    $genau = fn (array $u): string => $u['tag'] . '|' . $u['betrag'] . '|' . hash('sha256', mb_strtolower((string) preg_replace('/\s+/u', '', $u['name'] . '|' . $u['iban'] . '|' . $u['zweck'])));
    $grob = fn (array $u): string => $u['tag'] . '|' . $u['betrag'];
    $da = $andere = [];
    foreach (buch_abfrage('SELECT tag, betrag, name, iban, zweck, quelle FROM umsaetze WHERE konto = ? AND tag BETWEEN ? AND ?', [$konto, min($tage), max($tage)]) as $alt) {
        $kennung = $genau($alt);
        $da[$kennung] = ($da[$kennung] ?? 0) + 1;
        if ($alt['quelle'] !== $quelle) {
            $andere[$grob($alt)][$kennung] = ($andere[$grob($alt)][$kennung] ?? 0) + 1;
        }
    }
    $rest = [];
    foreach ($umsaetze as $u) {
        $kennung = $genau($u);
        if (($da[$kennung] ?? 0) > 0) {
            $da[$kennung]--;
            if (($andere[$grob($u)][$kennung] ?? 0) > 0) {
                $andere[$grob($u)][$kennung]--;
            }
        } else {
            $rest[] = $u;
        }
    }
    $frei = array_map(array_sum(...), $andere);
    return array_values(array_filter($rest, function (array $u) use (&$frei, $grob): bool {
        if (($frei[$grob($u)] ?? 0) > 0) {
            $frei[$grob($u)]--;
            return false;
        }
        return true;
    }));
}

function bankdateien(int $konto): array
{
    return buch_abfrage('SELECT bankdateien.*, (SELECT COUNT(DISTINCT umsatz) FROM umsatzbuchungen JOIN umsaetze ON umsaetze.id = umsatz WHERE datei = bankdateien.id) AS gebucht FROM bankdateien WHERE konto = ? ORDER BY id DESC', [$konto])->fetchAll();
}

/** Nimmt ein Einlesen zurück, solange nichts davon gebucht ist. */
function bankdatei_zuruecknehmen(int $firma, int $konto, int $datei): void
{
    transaktion(buch_db(), function () use ($firma, $konto, $datei): void {
        $eintrag = array_column(bankdateien($konto), null, 'id')[$datei] ?? null;
        if (!$eintrag || $eintrag['firma'] !== $firma) {
            throw new BuchungFehler('Diese Datei gibt es nicht mehr.');
        }
        if ($eintrag['gebucht']) {
            throw new BuchungFehler('Aus dieser Datei sind schon Umsätze gebucht. Löse zuerst ihre Buchungen.');
        }
        buch_abfrage('DELETE FROM bankstaende WHERE datei = ?', [$datei]);
        buch_abfrage('DELETE FROM umsaetze WHERE datei = ?', [$datei]);
        buch_abfrage('DELETE FROM bankdateien WHERE id = ?', [$datei]);
        verlauf_schreiben($firma, 'Einlesen zurückgenommen', 'Bankkonto', ['datei' => $datei, 'umsätze' => $eintrag['anzahl']]);
    });
}

/* ---------- Umsätze ---------- */

function umsatz_laden(int $firma, int $id): ?array
{
    return buch_abfrage(UMSATZ_SQL . ' WHERE firma = ? AND id = ?', [$firma, $id])->fetch() ?: null;
}

/** $ansicht: offen, ausgelassen oder alle. Gibt [Umsätze, Anzahl] zurück, offene mit dem ältesten zuerst. */
function umsaetze_laden(int $konto, string $ansicht, string $suche, int $anzahl, int $ab): array
{
    $wo = match ($ansicht) {
        'offen' => ' WHERE ' . UMSATZ_OFFEN,
        'ausgelassen' => " WHERE ausgelassen <> ''",
        default => '',
    };
    $werte = [$konto];
    $filter = '';
    if ($suche !== '') {
        $filter = " AND (name LIKE ? ESCAPE '\\' OR zweck LIKE ? ESCAPE '\\' OR iban LIKE ? ESCAPE '\\' OR ABS(betrag) = CAST(? AS INTEGER))";
        $muster = '%' . addcslashes($suche, '\\%_') . '%';
        array_push($werte, $muster, $muster, str_replace(' ', '', $muster), abs(bankbetrag($suche) ?? 0));
    }
    $quelle = ' FROM (' . UMSATZ_SQL . ' WHERE konto = ?' . $filter . ')' . $wo;
    $richtung = $ansicht === 'offen' ? '' : ' DESC';
    return [buch_abfrage('SELECT *' . $quelle . ' ORDER BY tag' . $richtung . ', id' . $richtung . ' LIMIT ' . $anzahl . ' OFFSET ' . $ab, $werte)->fetchAll(), (int) buch_abfrage('SELECT COUNT(*)' . $quelle, $werte)->fetchColumn()];
}

/** Offene Umsätze aller Bankkonten einer Firma. */
function umsaetze_offen(int $firma): int
{
    return (int) buch_abfrage('SELECT COUNT(*) FROM (' . UMSATZ_SQL . ' WHERE firma = ?) WHERE ' . UMSATZ_OFFEN, [$firma])->fetchColumn();
}

/** Gültige Buchungen zu einem Umsatz mit dem Betrag, den sie auf dem Bankkonto bewegen. */
function umsatz_buchungen(int $umsatz): array
{
    return buch_abfrage('SELECT b.id, b.datum, b.text, b.status, SUM(z.soll - z.haben) AS betrag FROM buchungen AS b JOIN zeilen AS z ON z.buchung = b.id JOIN ' . UMSATZ_GILT . ' AND u.buchung = b.id AND u.konto = z.konto AND u.umsatz = ? GROUP BY b.id ORDER BY b.id', [$umsatz])->fetchAll();
}

/** Der Umsatz der Bank zu einer Buchung, für die Seite der Buchung. */
function umsaetze_zu_buchung(int $buchung): array
{
    return buch_abfrage('SELECT umsaetze.* FROM umsaetze JOIN umsatzbuchungen ON umsatz = umsaetze.id WHERE buchung = ? ORDER BY id', [$buchung])->fetchAll();
}

/** Umsätze, mit denen ein Kunde aus den Akten bezahlt hat, für die Auskunft. */
function umsaetze_zu_kunde(int $kunde): array
{
    return buch_abfrage('SELECT DISTINCT umsaetze.* FROM umsaetze JOIN umsatzbuchungen AS u ON u.umsatz = umsaetze.id JOIN ausgleich ON ausgleich.buchung = u.buchung JOIN posten ON posten.id = posten WHERE kunde = ? ORDER BY tag, umsaetze.id', [$kunde])->fetchAll();
}

function umsatz_auslassen(int $firma, array $umsatz, string $grund): void
{
    transaktion(buch_db(), function () use ($firma, $umsatz, $grund): void {
        buch_abfrage('UPDATE umsaetze SET ausgelassen = ? WHERE id = ? AND firma = ?', [$grund, $umsatz['id'], $firma]);
        verlauf_schreiben($firma, $grund === '' ? 'Umsatz wieder offen' : 'Umsatz ausgelassen', 'Umsatz ' . $umsatz['id'], $umsatz['ausgelassen'] === '' ? [] : ['grund' => $umsatz['ausgelassen']], $grund === '' ? [] : ['grund' => $grund]);
    });
}

/** Warum eine Buchung, die $betrag auf dem Bankkonto bewegt, nicht zu diesem Umsatz passt, oder null. */
function umsatz_problem(array $umsatz, int $betrag): ?string
{
    return match (true) {
        $betrag === 0 => 'Die Buchung bewegt nichts auf diesem Bankkonto.',
        $umsatz['rest'] === 0 => 'Dieser Umsatz ist schon gebucht.',
        ($betrag > 0) !== ($umsatz['rest'] > 0) => $umsatz['rest'] > 0 ? 'Hier ist Geld angekommen, die Buchung nimmt aber welches weg.' : 'Hier ging Geld weg, die Buchung legt aber welches dazu.',
        abs($betrag) > abs($umsatz['rest']) => 'Die Buchung ist höher als der Umsatz. Davon sind noch ' . betrag_text(abs($umsatz['rest'])) . ' € offen.',
        default => null,
    };
}

/** Verbindet eine vorhandene Buchung mit einem Umsatz. Bewegt sie auch ein anderes Bankkonto, bleibt sie dafür frei. */
function umsatz_verbinden(int $firma, int $umsatz, int $buchung): void
{
    transaktion(buch_db(), function () use ($firma, $umsatz, $buchung): void {
        $u = umsatz_laden($firma, $umsatz) ?? throw new BuchungFehler('Diesen Umsatz gibt es nicht mehr.');
        $b = buchung_laden($firma, $buchung);
        if (!$b || $b['storno_zu'] !== null || $b['storniert_von'] !== null) {
            throw new BuchungFehler('Diese Buchung gibt es nicht mehr.');
        }
        $schon = buch_abfrage('SELECT umsatz FROM umsatzbuchungen WHERE buchung = ? AND konto = ?', [$buchung, $u['konto']])->fetchColumn();
        if ($schon === $umsatz) {
            return;
        }
        $problem = $schon !== false ? 'Diese Buchung gehört schon zu einem anderen Umsatz.' : umsatz_problem($u, buchung_bewegt($b['zeilen'], $u['konto']));
        if ($problem !== null) {
            throw new BuchungFehler($problem);
        }
        buch_abfrage('INSERT INTO umsatzbuchungen (umsatz, buchung, konto) VALUES (?, ?, ?)', [$umsatz, $buchung, $u['konto']]);
        buch_abfrage("UPDATE umsaetze SET ausgelassen = '' WHERE id = ? AND ausgelassen <> ''", [$umsatz]);
        verlauf_schreiben($firma, 'Umsatz zugeordnet', 'Umsatz ' . $umsatz, [], ['vorgang' => $buchung]);
    });
}

function umsatz_loesen(int $firma, int $umsatz, int $buchung): void
{
    transaktion(buch_db(), function () use ($firma, $umsatz, $buchung): void {
        if (buch_abfrage('DELETE FROM umsatzbuchungen WHERE umsatz = (SELECT id FROM umsaetze WHERE id = ? AND firma = ?) AND buchung = ?', [$umsatz, $firma, $buchung])->rowCount()) {
            verlauf_schreiben($firma, 'Zuordnung gelöst', 'Umsatz ' . $umsatz, ['vorgang' => $buchung]);
        }
    });
}

/** Was diese Zeilen auf einem Konto bewegen, positiv im Soll. */
function buchung_bewegt(array $zeilen, int $konto): int
{
    return array_sum(array_map(fn (array $zeile): int => $zeile['konto'] === $konto ? $zeile['soll'] - $zeile['haben'] : 0, $zeilen));
}

/* ---------- Regeln ---------- */

function bankregeln(int $firma): array
{
    // Die genaueste zuerst: mit Betrag vor ohne, langer Text vor kurzem.
    return array_column(buch_abfrage('SELECT * FROM bankregeln WHERE firma = ? ORDER BY betrag IS NULL, LENGTH(enthaelt) DESC, id', [$firma])->fetchAll(), null, 'id');
}

/** $alt null: neue Regel. $neu null: löschen. */
function bankregel_speichern(int $firma, ?array $alt, ?array $neu): void
{
    transaktion(buch_db(), function () use ($firma, $alt, $neu): void {
        if ($neu === null) {
            buch_abfrage('DELETE FROM bankregeln WHERE id = ? AND firma = ?', [$alt['id'], $firma]);
        } elseif ($alt) {
            buch_abfrage('UPDATE bankregeln SET ' . implode(' = ?, ', array_keys($neu)) . ' = ? WHERE id = ? AND firma = ?', [...array_values($neu), $alt['id'], $firma]);
        } else {
            buch_abfrage('INSERT INTO bankregeln (firma, ' . implode(', ', array_keys($neu)) . ') VALUES (?' . str_repeat(', ?', count($neu)) . ')', [$firma, ...array_values($neu)]);
        }
        $id = $alt['id'] ?? (int) buch_db()->lastInsertId();
        verlauf_schreiben($firma, 'Bankregel ' . ($neu === null ? 'gelöscht' : ($alt ? 'geändert' : 'angelegt')), 'Regel ' . $id, array_filter(array_diff_key($alt ?? [], ['id' => 1, 'firma' => 1])), array_filter($neu ?? []));
    });
}

/** Konten, auf die eine Regel buchen darf. Offene Rechnungen gleicht nur eine Zahlung aus, nie eine Regel. */
function bankregel_konten(array $konten, string $art): array
{
    return array_filter($konten, fn (array $konto): bool => match ($art) {
        'ausgabe' => $konto['art'] === 'aufwand' || $konto['rolle'] === 'anlage',
        'einnahme' => $konto['art'] === 'ertrag',
        default => !konto_erfolg($konto) && !in_array($konto['rolle'], ['forderung', 'verbindlichkeit'], true),
    });
}

function bankregel_passt(array $regel, array $umsatz, string $text): bool
{
    return ($regel['bankkonto'] === null || $regel['bankkonto'] === $umsatz['konto'])
        && ($regel['betrag'] === null || $regel['betrag'] === abs($umsatz['betrag']))
        && ($regel['art'] === 'umbuchung' || ($regel['art'] === 'einnahme') === ($umsatz['betrag'] > 0))
        && str_contains($text, bank_vergleichstext($regel['enthaelt']));
}

/* ---------- Vorschläge ---------- */

/** Nur kleine Buchstaben und Ziffern: Banken lassen Umlaute weg und brechen Wörter um. */
function bank_vergleichstext(string $text): string
{
    return (string) preg_replace('/[^a-z0-9]+/', '', strtr(mb_strtolower($text), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'á' => 'a']));
}

/** Muster, das eine Rechnungsnummer im Verwendungszweck findet, auch mit anderen Trennzeichen. null: Die Nummer ist zu kurz, um sicher zu sein. */
function rechnungsnummer_muster(string $nummer): ?string
{
    $zeichen = bank_vergleichstext($nummer);
    if (strlen($zeichen) < 4 || !preg_match('/\d/', $zeichen)) {
        return null;
    }
    return '/' . (ctype_digit($zeichen[0]) ? '(?<![0-9])' : '') . implode('[^a-z0-9]*', str_split($zeichen)) . (ctype_digit(substr($zeichen, -1)) ? '(?![0-9])' : '') . '/i';
}

/** Die Wörter eines Namens, auf die es ankommt, höchstens $anzahl. */
function namensworte(string $name, int $anzahl = 3): array
{
    $worte = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $worte = array_map(bank_vergleichstext(...), array_diff($worte, ['gmbh', 'mbh', 'ag', 'kg', 'ug', 'ohg', 'gbr', 'co', 'ev', 'eg', 'und', 'der', 'die', 'das', 'dr', 'herr', 'frau', 'haftungsbeschränkt', 'inh', 'inc', 'ltd']));
    return array_slice(array_values(array_filter($worte, fn (string $wort): bool => strlen($wort) >= 3)), 0, $anzahl);
}

/** Alles, womit Umsätze eines Kontos verglichen werden. Einmal für die ganze Liste laden. */
function bank_kontext(int $firma, int $konto): array
{
    $lieferanten = lieferanten($firma);
    $posten = [];
    foreach (buch_abfrage('SELECT * FROM (' . POSTEN_SQL . ' AND posten.firma = ?) WHERE offen <> 0 ORDER BY faellig, id LIMIT 5000', [$firma]) as $eintrag) {
        $posten[$eintrag['id']] = $eintrag + ['muster' => rechnungsnummer_muster($eintrag['nummer']), 'worte' => namensworte($eintrag['name']), 'iban' => $lieferanten[$eintrag['lieferant'] ?? 0]['iban'] ?? ''];
    }
    $offen = buch_abfrage('SELECT rest, COUNT(*) FROM (' . UMSATZ_SQL . ' WHERE konto = ?) WHERE ' . UMSATZ_OFFEN . ' GROUP BY rest', [$konto])->fetchAll(PDO::FETCH_KEY_PAIR);
    $erster = $offen ? buch_abfrage('SELECT MIN(tag) FROM (' . UMSATZ_SQL . ' WHERE konto = ?) WHERE ' . UMSATZ_OFFEN, [$konto])->fetchColumn() : date('Y-m-d');
    $buchungen = buch_abfrage('SELECT b.id, b.datum, b.text, b.belegnummer, b.status, SUM(z.soll - z.haben) AS betrag FROM buchungen AS b JOIN zeilen AS z ON z.buchung = b.id WHERE z.konto = ? AND b.datum >= ? AND b.storno_zu IS NULL
        AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id) AND NOT EXISTS (SELECT 1 FROM umsatzbuchungen AS u WHERE u.buchung = b.id AND u.konto = z.konto) GROUP BY b.id ORDER BY b.datum, b.id', [$konto, tage_weiter($erster, -BANK_TAGE)])->fetchAll();
    return ['firma' => $firma, 'posten' => $posten, 'buchungen' => array_column($buchungen, null, 'id'), 'regeln' => bankregeln($firma), 'lieferanten' => $lieferanten, 'haeufig' => $offen, 'konten' => buchkonten($firma)];
}

/**
 * Vorschläge zu einem offenen Umsatz, der beste zuerst. Jeder: schluessel, titel, text, sicher und was dafür gebucht wird:
 * verbinden (id einer Buchung), zahlungen [[Posten, Betrag, Abzug], …] oder eingabe (für buchung_speichern()).
 */
function umsatz_vorschlaege(array $kontext, array $umsatz): array
{
    $rest = $umsatz['rest'];
    if ($rest === 0) {
        return [];
    }
    $betrag = abs($rest);
    $zweck = $umsatz['name'] . ' ' . $umsatz['zweck'];
    $text = bank_vergleichstext($zweck . $umsatz['iban']);
    $einmalig = ($kontext['haeufig'][$rest] ?? 1) === 1;
    $kennt = fn (array $worte): bool => $worte !== [] && array_filter($worte, fn (string $wort): bool => !str_contains($text, $wort)) === [];
    $vorschlaege = [];
    $dazu = function (int $punkte, bool $sicher, string $schluessel, string $titel, string $hilfe, array $was) use (&$vorschlaege): void {
        $vorschlaege[] = ['punkte' => $punkte, 'sicher' => $sicher, 'schluessel' => $schluessel, 'titel' => $titel, 'text' => $hilfe] + $was;
    };

    // Schon gebucht, von Hand oder aus „Zahlung“.
    $gleiche = array_filter($kontext['buchungen'], fn (array $b): bool => $b['betrag'] === $rest && abs(strtotime($b['datum'] . ' 12:00') - strtotime($umsatz['tag'] . ' 12:00')) <= BANK_TAGE * 86400);
    foreach ($gleiche as $b) {
        $tage = (int) round(abs(strtotime($b['datum'] . ' 12:00') - strtotime($umsatz['tag'] . ' 12:00')) / 86400);
        $erkannt = ($muster = rechnungsnummer_muster($b['belegnummer'])) !== null && preg_match($muster, $zweck) === 1;
        // Weiter weg ist es eher die Miete vom letzten Monat. Dann gehen Regeln vor.
        $dazu(($tage <= 10 ? 90 : 60) + ($erkannt ? 30 : 0) - $tage, $erkannt || ($einmalig && count($gleiche) === 1 && $tage <= 5), 'buchung-' . $b['id'], 'Schon gebucht: ' . $b['text'], ($b['status'] === 'fest' ? 'Buchung' : 'Entwurf') . ' vom ' . tag_text($b['datum']), ['verbinden' => $b['id']]);
    }

    // Offene Rechnungen. Die Richtung sagt, was das Geld ausgleichen kann.
    $genannt = [];
    $erwartet = false;
    $richtige = array_filter($kontext['posten'], fn (array $p): bool => (($p['art'] === 'forderung') === ($rest > 0)) === ($p['offen'] > 0));
    $genaue = count(array_filter($richtige, fn (array $p): bool => abs($p['offen']) === $betrag));
    foreach ($richtige as $p) {
        $offen = abs($p['offen']);
        $nummer = $p['muster'] !== null && preg_match($p['muster'], $zweck) === 1;
        $person = ($p['iban'] !== '' && $p['iban'] === $umsatz['iban']) || $kennt($p['worte']);
        if ($nummer) {
            $genannt[$p['id']] = $offen;
        }
        $erwartet = $erwartet || $nummer || $person;
        $skonto = $p['offen'] > 0 && $p['betrag'] > 0 && $betrag < $offen && $offen - $betrag <= intdiv($offen * 3, 100) + 1;
        if (!$nummer && !($offen === $betrag) && !($person && $skonto)) {
            continue;
        }
        $name = ($p['nummer'] === '' ? 'Rechnung' : 'Rechnung ' . $p['nummer']) . ', ' . posten_name($p);
        $punkte = ($nummer ? 60 : 0) + ($person ? 25 : 0) + ($offen === $betrag ? 40 : 0);
        $genau = $offen === $betrag;
        $dazu($punkte, $genau && ($nummer || ($person && $genaue === 1)), 'posten-' . $p['id'], $name, match (true) {
            $genau => 'Betrag stimmt genau' . ($nummer ? ', Nummer steht im Verwendungszweck' : ($person ? ', Name stimmt' : ', sonst passt nichts sicher')),
            $betrag > $offen => 'Offen sind nur ' . betrag_text($offen) . ' €, das wäre eine Überzahlung',
            default => 'Teilzahlung, offen sind ' . betrag_text($offen) . ' €',
        }, ['zahlungen' => [[$p['id'], $betrag, 0]]]);
        if ($skonto) {
            $dazu($punkte + 5, false, 'skonto-' . $p['id'], $name, 'Mit ' . betrag_text($offen - $betrag) . ' € Skonto wäre sie ganz bezahlt', ['zahlungen' => [[$p['id'], $betrag, $offen - $betrag]]]);
        }
    }
    if (count($genannt) > 1 && count($genannt) <= 20 && array_sum($genannt) === $betrag) {
        $dazu(130, true, 'sammel-' . implode('-', array_keys($genannt)), count($genannt) . ' Rechnungen auf einmal', implode(', ', array_map(fn (int $id): string => $kontext['posten'][$id]['nummer'], array_keys($genannt))), ['zahlungen' => array_map(fn (int $id, int $offen): array => [$id, $offen, 0], array_keys($genannt), $genannt)]);
    }

    // Regeln und bekannte Lieferanten.
    $lieferant = $rest < 0 ? current(array_filter($kontext['lieferanten'], fn (array $l): bool => ($l['iban'] !== '' && $l['iban'] === $umsatz['iban']) || $kennt(namensworte($l['name'])))) : false;
    $kurz = mb_substr(banktext($umsatz['name'] . ($umsatz['name'] === '' || $umsatz['zweck'] === '' ? '' : ', ') . $umsatz['zweck']), 0, 180) ?: 'Umsatz der Bank';
    foreach ($kontext['regeln'] as $regel) {
        if (!bankregel_passt($regel, $umsatz, $text) || $regel['konto'] === $umsatz['konto']) {
            continue;
        }
        $konto = $kontext['konten'][$regel['konto']];
        // Wartet noch eine Rechnung von demselben, würde die Regel ihre Kosten vielleicht ein zweites Mal buchen.
        $dazu($erwartet ? 30 : 70, !$erwartet, 'regel-' . $regel['id'], $regel['text'], ($erwartet ? 'Nur wenn es keine der offenen Rechnungen ist: nach deiner Regel auf ' : 'Nach deiner Regel auf ') . $konto['name'], ['eingabe' => bank_eingabe($kontext, $umsatz, $regel['art'], $konto, $regel['steuer'], $regel['text'], $regel['art'] === 'ausgabe' ? $lieferant : false)]);
        break;
    }
    if ($lieferant && $lieferant['konto'] !== null && $kontext['konten'][$lieferant['konto']]['aktiv']) {
        $konto = $kontext['konten'][$lieferant['konto']];
        $dazu(20, false, 'lieferant-' . $lieferant['id'], $lieferant['name'], 'Ausgabe wie beim letzten Mal auf ' . $konto['name'], ['eingabe' => bank_eingabe($kontext, $umsatz, 'ausgabe', $konto, $lieferant['steuer'], $kurz, $lieferant)]);
    }
    usort($vorschlaege, fn (array $a, array $b): int => $b['punkte'] <=> $a['punkte']);
    // Zwei gleich gute sind keine sichere Wahl.
    if (isset($vorschlaege[1]) && $vorschlaege[0]['punkte'] === $vorschlaege[1]['punkte']) {
        $vorschlaege[0]['sicher'] = false;
    }
    return $vorschlaege;
}

/** Buchung für eine Regel oder einen Lieferanten. $steuer: Kennung, leer wie beim Konto, '-' ohne. */
function bank_eingabe(array $kontext, array $umsatz, string $art, array $konto, string $steuer, string $text, array|false $lieferant): array
{
    $eingabe = ['art' => $art, 'datum' => $umsatz['tag'], 'belegdatum' => $umsatz['tag'], 'belegnummer' => '', 'text' => $text, 'betrag' => abs($umsatz['rest'])];
    if ($art === 'umbuchung') {
        return $eingabe + ($umsatz['rest'] > 0 ? ['von' => $konto['id'], 'nach' => $umsatz['konto']] : ['von' => $umsatz['konto'], 'nach' => $konto['id']]);
    }
    $kennung = $steuer === '' ? $konto['steuer'] : $steuer;
    $regeln = buchmonat_zum_tag($kontext['firma'], $umsatz['tag'])['umsatzsteuer'] ?? 'normal';
    $passend = array_filter(steuerschluessel($kontext['firma']), fn (array $s): bool => $s['kennung'] === $kennung && schluessel_problem($s, $konto, $umsatz['tag'], $regeln) === null);
    return $eingabe + ['konto' => $konto['id'], 'geldkonto' => $umsatz['konto'], 'steuer' => array_key_first($passend) ?? 0] + ($lieferant ? ['name' => $lieferant['name'], 'lieferant' => $lieferant['id']] : []);
}

/** Setzt einen Vorschlag um, neue Buchungen als Entwurf. Gibt null oder das Problem zurück. */
function umsatz_vorschlag_umsetzen(array $kontext, array $umsatz, array $vorschlag): ?string
{
    $firma = $kontext['firma'];
    if (isset($vorschlag['verbinden'])) {
        try {
            umsatz_verbinden($firma, $umsatz['id'], $vorschlag['verbinden']);
            return null;
        } catch (BuchungFehler $fehler) {
            return $fehler->getMessage();
        }
    }
    $eingaben = isset($vorschlag['eingabe']) ? [$vorschlag['eingabe']] : array_map(fn (array $z): array => umsatz_zahlung($kontext['posten'][$z[0]], $umsatz, $z[1], $z[2]), $vorschlag['zahlungen']);
    foreach ($eingaben as $eingabe) {
        try {
            // Gleicher Umsatz, gleiches Ziel, gleich viele Buchungen davor: Ein Doppelklick bucht nicht zweimal.
            $davor = (int) buch_abfrage('SELECT COUNT(*) FROM umsatzbuchungen WHERE umsatz = ?', [$umsatz['id']])->fetchColumn();
            [$id, $fehler] = buchung_speichern($firma, null, $eingabe, 'bank-' . $umsatz['id'] . '-' . $davor . '-' . ($eingabe['posten'] ?? $vorschlag['schluessel']));
            if ($fehler) {
                return reset($fehler);
            }
            umsatz_verbinden($firma, $umsatz['id'], $id);
        } catch (BuchungFehler $fehler) {
            return $fehler->getMessage();
        }
    }
    return null;
}

function umsatz_zahlung(array $posten, array $umsatz, int $betrag, int $abzug): array
{
    $rueck = ($posten['art'] === 'forderung') !== ($umsatz['rest'] > 0);
    return ['art' => BUCHUNGSART_ZAHLUNG, 'datum' => $umsatz['tag'], 'belegdatum' => $umsatz['tag'], 'belegnummer' => $posten['nummer'],
        'text' => mb_substr(($rueck ? 'Rückzahlung' : 'Zahlung') . ($posten['nummer'] === '' ? '' : ' zu Rechnung ' . $posten['nummer']) . ', ' . posten_name($posten), 0, 180),
        'posten' => $posten['id'], 'geldkonto' => $umsatz['konto'], 'betrag' => $betrag, 'abzug' => $abzug, 'rueck' => $rueck];
}

/** Setzt alle sicheren Vorschläge eines Kontos um. Gibt [Anzahl, erstes Problem oder null] zurück. $bis: letzter Umsatz, den der Benutzer gesehen hat. */
function umsaetze_sichere_buchen(int $firma, int $konto, int $bis): array
{
    $kontext = bank_kontext($firma, $konto);
    $fertig = 0;
    $problem = null;
    foreach (umsaetze_laden($konto, 'offen', '', BANK_MAX_UMSAETZE, 0)[0] as $umsatz) {
        $bester = $umsatz['id'] > $bis ? null : umsatz_vorschlaege($kontext, $umsatz)[0] ?? null;
        if (!$bester || !$bester['sicher']) {
            continue;
        }
        $fehler = umsatz_vorschlag_umsetzen($kontext, $umsatz, $bester);
        if ($fehler !== null) {
            $problem ??= 'Umsatz vom ' . tag_text($umsatz['tag']) . ' über ' . betrag_text($umsatz['betrag']) . ' €: ' . $fehler;
        } else {
            $fertig++;
        }
        // Was verbraucht ist, passt nicht noch einmal.
        unset($kontext['buchungen'][$bester['verbinden'] ?? 0]);
        foreach ($bester['zahlungen'] ?? [] as [$posten]) {
            unset($kontext['posten'][$posten]);
        }
    }
    return [$fertig, $problem];
}

/* ---------- Vergleich mit dem Kontostand ---------- */

/**
 * Letzter bekannter Stand der Bank und was die Buchhaltung für diesen Tag sagt, Entwürfe mitgerechnet. null: Es ist kein Stand bekannt.
 * Zugeordnete Buchungen zählen am Tag ihres Umsatzes. 'offene': Anzahl offener Umsätze bis dahin. Ist einer davon schon gebucht, aber nicht zugeordnet,
 * zählt er doppelt, deshalb gilt 'fehlt' erst, wenn keiner mehr offen ist. 'fehlt': was weder gebucht noch als offener Umsatz da ist.
 */
function bank_vergleich(int $konto): ?array
{
    $stand = buch_abfrage('SELECT tag, stand FROM bankstaende WHERE konto = ? ORDER BY tag DESC LIMIT 1', [$konto])->fetch();
    if (!$stand) {
        return null;
    }
    $gebucht = (int) buch_abfrage('SELECT SUM(z.soll - z.haben) FROM zeilen AS z JOIN buchungen AS b ON b.id = z.buchung LEFT JOIN umsatzbuchungen AS u ON u.buchung = b.id AND u.konto = z.konto LEFT JOIN umsaetze ON umsaetze.id = u.umsatz
        WHERE z.konto = ? AND b.storno_zu IS NULL AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id) AND COALESCE(umsaetze.tag, b.datum) <= ?', [$konto, $stand['tag']])->fetchColumn();
    [$offen, $offene] = buch_abfrage('SELECT COALESCE(SUM(rest), 0), COUNT(*) FROM (' . UMSATZ_SQL . ' WHERE konto = ? AND tag <= ?) WHERE ' . UMSATZ_OFFEN, [$konto, $stand['tag']])->fetch(PDO::FETCH_NUM);
    return $stand + ['gebucht' => $gebucht, 'offen' => $offen, 'offene' => $offene, 'fehlt' => $stand['stand'] - $gebucht - $offen];
}
