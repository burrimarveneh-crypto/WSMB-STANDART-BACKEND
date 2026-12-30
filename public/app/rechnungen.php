<?php
declare(strict_types=1);

/*
 * Rechnungen aus Verträgen und ihre Zahlungen. Die Regeln stehen am Vertrag, geschrieben wird von selbst in der täglichen Aufgabe.
 * Eine ausgestellte Rechnung wird nie geändert, nur storniert. Alles, was darauf steht, ist in 'inhalt' festgehalten.
 * Beträge in Cent, Tage als JJJJ-MM-TT. PDF und E-Rechnung schreibt rechnungsdatei.php.
 */

const STEUERSAETZE = ['19 %' => '19', '7 %' => '7', 'Steuerfrei' => '0'];
const RECHNUNG_FRISTEN = ['Sofort' => 0, '7 Tage' => 7, '14 Tage' => 14, '30 Tage' => 30];
const UMSATZSTEUER_NORMAL = 'Mit Umsatzsteuer';
const UMSATZSTEUER_KLEIN = 'Kleinunternehmer, ohne Umsatzsteuer';
const KLEINUNTERNEHMER_HINWEIS = 'Es gilt die Steuerbefreiung für Kleinunternehmer (§ 19 UStG).';
const ZAHLUNGSARTEN = ['Überweisung', 'Bar', 'Karte', 'Rückzahlung'];
/** § 14b UStG: bis zum Ende des achten Jahres nach dem Jahr der Rechnung. */
const RECHNUNG_JAHRE = 8;
/** Rhythmus => [Einheit für einen Zeitraum, für mehrere, Code der E-Rechnung]. */
const RECHNUNG_EINHEITEN = [
    'Einmalig' => ['pauschal', 'pauschal', 'C62'], 'Täglich' => ['Tag', 'Tage', 'DAY'], 'Wöchentlich' => ['Woche', 'Wochen', 'WEE'], 'Monatlich' => ['Monat', 'Monate', 'MON'],
    'Vierteljährlich' => ['Quartal', 'Quartale', 'QAN'], 'Halbjährlich' => ['Halbjahr', 'Halbjahre', 'SAN'], 'Jährlich' => ['Jahr', 'Jahre', 'ANN'],
];
const RHYTHMUS_MONATE = ['Monatlich' => 1, 'Vierteljährlich' => 3, 'Halbjährlich' => 6, 'Jährlich' => 12];

/* ---------- Voraussetzungen ---------- */

function iban_gueltig(string $iban): bool
{
    $iban = strtoupper(str_replace(' ', '', $iban));
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/D', $iban) || (str_starts_with($iban, 'DE') && strlen($iban) !== 22)) {
        return false;
    }
    $rest = 0;
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $zeichen) {
        foreach (str_split(ctype_digit($zeichen) ? $zeichen : (string) (ord($zeichen) - 55)) as $ziffer) {
            $rest = ($rest * 10 + (int) $ziffer) % 97;
        }
    }
    return $rest === 1;
}

/** Was in der Akte dafür fehlt. */
function kunde_rechnung_fehlt(array $kunde): array
{
    return array_keys(array_filter([
        'Name' => kunde_name($kunde) === '',
        'Anschrift' => in_array('', [$kunde['strasse'], $kunde['plz'], $kunde['ort']], true),
        'Anschrift in Deutschland (für andere Länder gelten eigene Steuerregeln)' => !in_array(mb_strtolower($kunde['land']), ['', 'deutschland', 'de', 'd', 'germany'], true),
    ]));
}

/** Warum für diesen Vertrag gerade keine Rechnung entstehen kann. Leer: alles da. */
function abrechnung_hindernisse(array $vertrag, array $kunde): array
{
    $konto = vertrag_konto($vertrag);
    $fehlt = $konto ? array_map(fn (string $was): string => 'Im Konto „' . $konto['name'] . '“: ' . $was, konto_fehlt($konto)) : ['In der Abrechnung: Konto'];
    foreach (kunde_rechnung_fehlt($kunde) as $was) {
        $fehlt[] = 'In der Akte: ' . $was;
    }
    if (!$vertrag['betrag'] || $vertrag['rhythmus'] === '') {
        $fehlt[] = 'Im Vertrag: Betrag und Zahlung';
    }
    return $fehlt;
}

/* ---------- Zeiträume ---------- */

/** Beginn des Zeitraums Nummer $n, immer vom Anker aus, damit sich der Tag durch kurze Monate nicht verschiebt. */
function zeitraum_beginn(array $vertrag, int $n): string
{
    return match ($vertrag['rhythmus']) {
        'Täglich' => tage_weiter($vertrag['rechnung_anker'], $n),
        'Wöchentlich' => tage_weiter($vertrag['rechnung_anker'], 7 * $n),
        default => monate_weiter($vertrag['rechnung_anker'], $n * RHYTHMUS_MONATE[$vertrag['rhythmus']]),
    };
}

/**
 * Letzter Tag, der berechnet wird, oder '' ohne Ende. Eine Kündigung aus dem Kundenbereich wirkt sofort, auch wenn sie noch
 * niemand bearbeitet hat. null: Kündigung aus wichtigem Grund, bis zur Entscheidung entsteht keine Rechnung.
 */
function abrechnung_ende(array $vertrag): ?string
{
    $kuendigung = offene_kuendigung($vertrag['id']);
    if ($kuendigung) {
        if ($kuendigung['ende'] === '') {
            return null;
        }
        return $vertrag['ende'] === '' ? $kuendigung['ende'] : min($vertrag['ende'], $kuendigung['ende']);
    }
    return $vertrag['ende'] !== '' || $vertrag['danach'] !== VERTRAG_ENDET ? $vertrag['ende'] : vertrag_fristen($vertrag, $vertrag['beginn'])['ende'];
}

/**
 * Die nächsten Abrechnungen: Liste von ['von', 'bis', 'faellig' (Tag, an dem die Rechnung entsteht), 'voll' (ganze Zeiträume),
 * 'teil' ([Tage, Tage des ganzen Zeitraums] oder null), 'weiter' (erster Tag danach)].
 * $heute gesetzt: nur, was bis dahin zu schreiben ist. Sonst die nächsten $anzahl als Vorschau.
 */
function abrechnungen(array $vertrag, ?string $heute, int $anzahl = 3): array
{
    $ende = abrechnung_ende($vertrag);
    $von = $vertrag['rechnung_naechste'];
    if (!$vertrag['rechnung_an'] || $ende === null || $von === '' || $vertrag['rhythmus'] === '') {
        return [];
    }
    if ($vertrag['rhythmus'] === 'Einmalig') {
        $eine = ['von' => $von, 'bis' => $von, 'faellig' => $von, 'voll' => 1, 'teil' => null, 'weiter' => ''];
        return $heute === null || $von <= $heute ? [$eine] : [];
    }
    $sammeln = $vertrag['rechnung_monatlich'] && in_array($vertrag['rhythmus'], ['Täglich', 'Wöchentlich'], true);
    $liste = [];
    for ($n = 0; zeitraum_beginn($vertrag, $n) < $von; $n++);
    while ($ende === '' || $von <= $ende) {
        $weiter = zeitraum_beginn($vertrag, ++$n);
        $bis = $voll_bis = tage_weiter($weiter, -1);
        $teil = null;
        $danach = $weiter;
        if ($ende !== '' && $ende < $voll_bis) {
            $bis = $ende;
            $danach = tage_weiter($bis, 1);
            $teil = [tage_dazwischen($von, $bis) + 1, tage_dazwischen($von, $voll_bis) + 1];
        }
        $faellig = match (true) {
            // Gesammelt wird am Ersten des nächsten Monats.
            (bool) $sammeln => monate_weiter(substr($bis, 0, 7) . '-01', 1),
            (bool) $vertrag['rechnung_voraus'] => $von,
            default => tage_weiter($bis, 1),
        };
        if ($heute !== null && $faellig > $heute) {
            break;
        }
        $letzte = array_key_last($liste);
        if ($sammeln && $letzte !== null && $liste[$letzte]['faellig'] === $faellig) {
            $liste[$letzte] = ['bis' => $bis, 'voll' => $liste[$letzte]['voll'] + ($teil ? 0 : 1), 'teil' => $teil, 'weiter' => $danach] + $liste[$letzte];
        } elseif ($heute === null && count($liste) >= $anzahl) {
            break;
        } else {
            $liste[] = ['von' => $von, 'bis' => $bis, 'faellig' => $faellig, 'voll' => $teil ? 0 : 1, 'teil' => $teil, 'weiter' => $danach];
        }
        $von = $danach;
    }
    return $liste;
}

function tage_dazwischen(string $von, string $bis): int
{
    return (int) round((strtotime($bis . ' 12:00') - strtotime($von . ' 12:00')) / 86400);
}

/** Positionen und Summen: ['positionen' => [['text', 'menge', 'einheit', 'code', 'einzel', 'summe']], 'nettopreise', 'satz', 'netto', 'steuer', 'brutto']. */
function rechnung_berechnen(array $vertrag, int $voll, ?array $teil): array
{
    $text = $vertrag['rechnung_text'] !== '' ? $vertrag['rechnung_text'] : $vertrag['titel'];
    $positionen = [];
    if ($voll > 0) {
        [$eins, $mehrere, $code] = RECHNUNG_EINHEITEN[$vertrag['rhythmus']];
        $positionen[] = ['text' => $text, 'menge' => $voll, 'einheit' => $voll === 1 ? $eins : $mehrere, 'code' => $code, 'einzel' => $vertrag['betrag'], 'summe' => $voll * $vertrag['betrag']];
    }
    if ($teil) {
        $anteil = (int) round($vertrag['betrag'] * $teil[0] / $teil[1]);
        $positionen[] = ['text' => $text . ', anteilig ' . $teil[0] . ' von ' . $teil[1] . ' Tagen', 'menge' => 1, 'einheit' => 'pauschal', 'code' => 'C62', 'einzel' => $anteil, 'summe' => $anteil];
    }
    $klein = (vertrag_konto($vertrag)['umsatzsteuer'] ?? '') === UMSATZSTEUER_KLEIN;
    $satz = $klein ? 0 : (int) $vertrag['steuer'];
    $summe = array_sum(array_column($positionen, 'summe'));
    $steuer = (int) round($vertrag['netto'] ? $summe * $satz / 100 : $summe * $satz / (100 + $satz));
    return ['positionen' => $positionen, 'nettopreise' => $satz === 0 || (bool) $vertrag['netto'], 'satz' => $satz, 'grund' => $klein ? KLEINUNTERNEHMER_HINWEIS : ($satz === 0 ? $vertrag['steuergrund'] : ''),
        'netto' => $vertrag['netto'] ? $summe : $summe - $steuer, 'steuer' => $steuer, 'brutto' => $vertrag['netto'] ? $summe + $steuer : $summe];
}

/* ---------- Ausstellen ---------- */

/** Speichert eine fertige Rechnung unter der nächsten Nummer. Nur innerhalb einer Transaktion aufrufen. Gibt die id zurück. */
function rechnung_eintragen(array $inhalt, ?int $kunde, ?int $vertrag, ?int $konto, ?int $storno_zu = null): int
{
    $datum = date('Y-m-d');
    $jahr = (int) date('Y');
    $laufend = (int) abfrage('SELECT MAX(laufend) FROM rechnungen WHERE jahr = ' . $jahr)->fetchColumn() + 1;
    // Der eingestellte Anfang gilt nur im ersten Jahr, danach beginnt jedes Jahr bei 1.
    if (!abfrage('SELECT EXISTS (SELECT 1 FROM rechnungen WHERE jahr < ' . $jahr . ')')->fetchColumn()) {
        $laufend = max($laufend, (int) einstellung('rechnung_start'));
    }
    $nummer = einstellung('rechnung_praefix') . $jahr . '-' . sprintf('%04d', $laufend);
    $inhalt = ['nummer' => $nummer, 'datum' => $datum] + ($storno_zu ? ['faellig' => $datum] : []) + $inhalt;
    abfrage(
        'INSERT INTO rechnungen (nummer, jahr, laufend, kunde, vertrag, storno_zu, datum, faellig, bis, summe, inhalt, xml, einzug, konto) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$nummer, $jahr, $laufend, $kunde, $vertrag, $storno_zu, $datum, $inhalt['faellig'], $inhalt['bis'], $inhalt['brutto'], json_encode($inhalt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), rechnung_xml($inhalt), (int) ($inhalt['einzug'] && !$storno_zu), $konto]
    );
    return (int) db()->lastInsertId();
}

function rechnung_absender(array $konto): array
{
    $ohne_leerzeichen = fn (string $text): string => strtoupper(str_replace(' ', '', $text));
    return ['name' => $konto['inhaber'], 'ustid' => $ohne_leerzeichen($konto['ustid']), 'iban' => $ohne_leerzeichen($konto['iban'])]
        + array_intersect_key($konto, array_flip(['strasse', 'plz', 'ort', 'telefon', 'email', 'steuernummer']));
}

/** Alles, was auf der Rechnung steht, mit dem Stand von heute. */
function rechnung_inhalt(array $vertrag, array $kunde, array $zeitraum): array
{
    $einzug = einzug_bereit($vertrag);
    $konto = vertrag_konto($vertrag);
    $vorlage = vertrag_vorlage($vertrag);
    $tage = $einzug ? EINZUG_FRISTEN[$konto['einzug_frist']] : RECHNUNG_FRISTEN[$vorlage['frist'] ?? einstellung('rechnung_frist')] ?? 14;
    return [
        'von' => $zeitraum['von'], 'bis' => $zeitraum['bis'], 'voll' => $zeitraum['voll'], 'teil' => $zeitraum['teil'], 'storno' => null, 'einzug' => $einzug ? einzug_text($einzug) : null,
        'faellig' => tage_weiter(date('Y-m-d'), $tage), 'einleitung' => $vorlage['einleitung'] ?? '', 'schluss' => $vorlage['schluss'] ?? '', 'absender' => rechnung_absender($konto),
        'empfaenger' => ['name' => kunde_name($kunde), 'zusatz' => $kunde['art'] === 'Firma' ? trim($kunde['vorname'] . ' ' . $kunde['nachname']) : '', 'firma' => $kunde['art'] === 'Firma',
            'email' => $kunde['email'], 'nummer' => kundennummer($kunde['id']), 'strasse' => trim($kunde['strasse']), 'plz' => trim($kunde['plz']), 'ort' => trim($kunde['ort'])],
    ] + rechnung_berechnen($vertrag, $zeitraum['voll'], $zeitraum['teil']);
}

/** Schreibt alle fälligen Rechnungen eines Vertrags. Gibt ihre Nummern (id) zurück. Doppelt entsteht dabei nie eine. */
function vertrag_abrechnen(int $id): array
{
    return transaktion(db(), function () use ($id): array {
        $vertrag = vertrag_laden($id);
        if (!$vertrag || !$vertrag['rechnung_an']) {
            return [];
        }
        $kunde = kunde_laden($vertrag['kunde']);
        if (abrechnung_hindernisse($vertrag, $kunde)) {
            return [];
        }
        $neue = [];
        foreach (abrechnungen($vertrag, date('Y-m-d')) as $zeitraum) {
            $neue[] = rechnung_eintragen(rechnung_inhalt($vertrag, $kunde, $zeitraum), $kunde['id'], $id, vertrag_konto($vertrag)['id']);
            abfrage('UPDATE vertraege SET rechnung_naechste = ?, rechnung_an = ? WHERE id = ?', [$zeitraum['weiter'], (int) ($zeitraum['weiter'] !== ''), $id]);
            if ($zeitraum['teil']) {
                // Wird die Kündigung zurückgenommen, geht es am Tag danach mit einem neuen Zeitraum weiter.
                abfrage('UPDATE vertraege SET rechnung_anker = rechnung_naechste WHERE id = ?', [$id]);
            }
        }
        return $neue;
    });
}

/** Tägliche Aufgabe. */
function rechnungen_schreiben(): void
{
    foreach (abfrage('SELECT id FROM vertraege WHERE rechnung_an = 1 AND rechnung_naechste <= ? ORDER BY id', [date('Y-m-d')])->fetchAll(PDO::FETCH_COLUMN) as $id) {
        try {
            vertrag_abrechnen($id);
        } catch (Throwable $fehler) {
            fehler_vermerken($fehler);
        }
    }
}

/** Tägliche Aufgabe: verschickt, was noch nicht rausging, auch nach einem Fehler am Vortag. */
function rechnungen_verschicken(): void
{
    if (mail_einstellungen() === null) {
        return;
    }
    foreach (abfrage('SELECT id FROM rechnungen WHERE verschickt_am IS NULL AND kunde IS NOT NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
        set_time_limit(60);
        rechnung_verschicken(rechnung_laden($id));
    }
}

/** Tägliche Aufgabe: Rechnungen gelöschter Akten nach der Aufbewahrungsfrist entfernen. */
function alte_rechnungen_loeschen(): void
{
    $jahr = (int) date('Y') - RECHNUNG_JAHRE - 1;
    db()->exec('PRAGMA secure_delete = ON');
    // Erst die Stornorechnungen, sie verweisen auf die anderen.
    abfrage('DELETE FROM rechnungen WHERE kunde IS NULL AND storno_zu IS NOT NULL AND jahr <= ' . $jahr);
    abfrage('DELETE FROM rechnungen WHERE kunde IS NULL AND jahr <= ' . $jahr . ' AND id NOT IN (SELECT storno_zu FROM rechnungen WHERE storno_zu IS NOT NULL)');
}

/**
 * Der Zeitraum einer stornierten Rechnung, wenn sie neu geschrieben wird: höchstens bis zum Ende des Vertrags, das kann
 * inzwischen früher liegen. null, wenn für den Zeitraum gar nichts mehr zu berechnen ist oder noch über eine Kündigung zu entscheiden ist.
 */
function zeitraum_kuerzen(array $vertrag, array $inhalt): ?array
{
    $ende = abrechnung_ende($vertrag);
    if ($ende !== null && $vertrag['rhythmus'] === 'Einmalig') {
        return $inhalt;
    }
    if ($ende === null || ($ende !== '' && $inhalt['von'] > $ende)) {
        return null;
    }
    if ($ende === '' || $inhalt['bis'] <= $ende) {
        return $inhalt;
    }
    $tage = tage_dazwischen($inhalt['von'], $ende) + 1;
    $ganz = ['Täglich' => 1, 'Wöchentlich' => 7][$vertrag['rhythmus']] ?? $inhalt['teil'][1] ?? tage_dazwischen($inhalt['von'], $inhalt['bis']) + 1;
    return ['von' => $inhalt['von'], 'bis' => $ende, 'voll' => intdiv($tage, $ganz), 'teil' => $tage % $ganz ? [$tage % $ganz, $ganz] : null];
}

/** Legt die Stornorechnung an. $neu: denselben Zeitraum gleich noch einmal mit den heutigen Angaben berechnen. Gibt die neuen Nummern (id) zurück. */
function rechnung_stornieren(int $id, bool $neu): array
{
    return transaktion(db(), function () use ($id, $neu): array {
        $rechnung = rechnung_laden($id);
        if (!$rechnung || $rechnung['storno_zu'] || $rechnung['storniert'] || in_array($rechnung['abbuchung'], ['geplant', 'laeuft'], true)) {
            return [];
        }
        $inhalt = $rechnung['inhalt'];
        $storno = ['storno' => ['nummer' => $rechnung['nummer'], 'datum' => $rechnung['datum']], 'netto' => -$inhalt['netto'], 'steuer' => -$inhalt['steuer'], 'brutto' => -$inhalt['brutto'],
            'positionen' => array_map(fn (array $p): array => ['menge' => -$p['menge'], 'summe' => -$p['summe']] + $p, $inhalt['positionen'])] + $inhalt;
        unset($storno['nummer'], $storno['datum'], $storno['faellig']);
        $neue = [rechnung_eintragen($storno, $rechnung['kunde'], $rechnung['vertrag'], $rechnung['konto'], $id)];
        $vertrag = $rechnung['vertrag'] ? vertrag_laden($rechnung['vertrag']) : null;
        if ($neu && $vertrag && !abrechnung_hindernisse($vertrag, kunde_laden($vertrag['kunde']))) {
            $zeitraum = zeitraum_kuerzen($vertrag, $inhalt);
            if ($zeitraum) {
                $neue[] = rechnung_eintragen(rechnung_inhalt($vertrag, kunde_laden($vertrag['kunde']), $zeitraum), $vertrag['kunde'], $vertrag['id'], vertrag_konto($vertrag)['id']);
            }
            if ($vertrag['rechnung_naechste'] === tage_weiter($inhalt['bis'], 1) && ($zeitraum['bis'] ?? '') !== $inhalt['bis']) {
                // Wird die Kündigung zurückgenommen, geht es dort weiter, wo jetzt aufgehört wurde.
                $weiter = $zeitraum ? tage_weiter($zeitraum['bis'], 1) : $inhalt['von'];
                abfrage('UPDATE vertraege SET rechnung_naechste = ?, rechnung_anker = ? WHERE id = ?', [$weiter, $zeitraum || $vertrag['rechnung_anker'] > $weiter ? $weiter : $vertrag['rechnung_anker'], $vertrag['id']]);
            }
        }
        return $neue;
    });
}

/* ---------- Laden und Stand ---------- */

const RECHNUNG_GEZAHLT = '(SELECT COALESCE(SUM(betrag), 0) FROM zahlungen WHERE rechnung = rechnungen.id)';
/** Weder eine Stornorechnung noch storniert. */
const RECHNUNG_GILT = '(storno_zu IS NULL AND NOT EXISTS (SELECT 1 FROM rechnungen AS s WHERE s.storno_zu = rechnungen.id))';
const RECHNUNG_SQL = 'SELECT rechnungen.*, ' . RECHNUNG_GEZAHLT . ' AS gezahlt,
    (SELECT nummer FROM rechnungen AS s WHERE s.storno_zu = rechnungen.id) AS storniert,
    (SELECT status FROM abbuchungen WHERE rechnung = rechnungen.id ORDER BY abbuchungen.id DESC LIMIT 1) AS abbuchung,
    (SELECT grund FROM abbuchungen WHERE rechnung = rechnungen.id ORDER BY abbuchungen.id DESC LIMIT 1) AS abbuchung_grund FROM rechnungen';

function rechnung_auspacken(array $zeile): array
{
    return ['inhalt' => json_decode($zeile['inhalt'], true, 6, JSON_THROW_ON_ERROR)] + $zeile;
}

function rechnung_laden(int $id): ?array
{
    $zeile = abfrage(RECHNUNG_SQL . ' WHERE id = ?', [$id])->fetch();
    return $zeile ? rechnung_auspacken($zeile) : null;
}

/** Die neueste zuerst. $anzahl begrenzt die Liste, $ab überspringt die ersten. */
function rechnungen_laden(string $wo = '1', array $werte = [], int $anzahl = -1, int $ab = 0): array
{
    return array_map(rechnung_auspacken(...), abfrage(RECHNUNG_SQL . ' WHERE ' . $wo . ' ORDER BY id DESC LIMIT ' . $anzahl . ' OFFSET ' . $ab, $werte)->fetchAll());
}

/** Zählt in der Datenbank zusammen, ohne die Rechnungen zu laden: ['anzahl', 'summe', 'offen']. Rechnet wie rechnung_offen(). */
function rechnungen_summen(string $wo, array $werte): array
{
    return abfrage('SELECT COUNT(*) AS anzahl, COALESCE(SUM(summe), 0) AS summe, COALESCE(SUM(MAX(0, CASE WHEN ' . RECHNUNG_GILT . ' THEN summe ELSE 0 END - ' . RECHNUNG_GEZAHLT . ')), 0) AS offen
        FROM rechnungen WHERE ' . $wo, $werte)->fetch();
}

/** Was noch zu zahlen ist. Negativ: Es wurde zu viel gezahlt, zum Beispiel vor einem Storno. */
function rechnung_offen(array $rechnung): int
{
    return ($rechnung['storno_zu'] || $rechnung['storniert'] !== null ? 0 : $rechnung['summe']) - $rechnung['gezahlt'];
}

/** Eine stornierte Rechnung dieses Vertrags, deren Geld noch nicht zurückgezahlt ist. */
function storno_guthaben(int $vertrag): ?array
{
    foreach (rechnungen_laden('vertrag = ? AND id IN (SELECT storno_zu FROM rechnungen)', [$vertrag]) as $rechnung) {
        if (rechnung_offen($rechnung) < 0) {
            return $rechnung;
        }
    }
    return null;
}

function rechnung_stand(array $rechnung): string
{
    $offen = rechnung_offen($rechnung);
    return match (true) {
        (bool) $rechnung['storno_zu'] => 'Stornorechnung',
        $offen < 0 => 'Guthaben',
        $rechnung['storniert'] !== null => 'Storniert',
        $offen === 0 => 'Bezahlt',
        in_array($rechnung['abbuchung'], ['geplant', 'laeuft'], true) => 'Wird abgebucht',
        in_array($rechnung['abbuchung'], ['fehlgeschlagen', 'zurueck'], true) => 'Nicht bezahlt',
        $rechnung['faellig'] < date('Y-m-d') => 'Überfällig',
        default => 'Offen',
    };
}

function rechnung_mahnbar(array $rechnung): bool
{
    return in_array(rechnung_stand($rechnung), ['Überfällig', 'Nicht bezahlt'], true);
}

/** Rechnungen, die nicht ordnungsgemäß bezahlt sind: Frist vorbei oder Abbuchung gescheitert. Die älteste zuerst. */
function rechnungen_ueberfaellig(): array
{
    // Bezahlte gleich in der Datenbank aussortieren: Das Menü fragt bei jedem Aufruf danach.
    $wo = "(faellig < ? OR id IN (SELECT rechnung FROM abbuchungen WHERE status IN ('fehlgeschlagen', 'zurueck'))) AND " . RECHNUNG_GILT . ' AND summe > ' . RECHNUNG_GEZAHLT;
    return array_reverse(array_filter(rechnungen_laden($wo, [date('Y-m-d')]), rechnung_mahnbar(...)));
}

/** Verträge, deren fällige Rechnung nicht geschrieben werden kann, mit 'hindernisse'. */
function abrechnungen_blockiert(): array
{
    $blockiert = [];
    foreach (abfrage('SELECT * FROM vertraege WHERE rechnung_an = 1 AND rechnung_naechste <= ? ORDER BY id', [date('Y-m-d')])->fetchAll() as $vertrag) {
        $hindernisse = abrechnung_hindernisse($vertrag, kunde_laden($vertrag['kunde']));
        if ($hindernisse && $vertrag['betrag'] && $vertrag['rhythmus'] !== '' && !abrechnungen($vertrag, date('Y-m-d'))) {
            continue;
        }
        if ($hindernisse) {
            $blockiert[] = ['hindernisse' => $hindernisse] + $vertrag;
        }
    }
    return $blockiert;
}

function euro(int $cent): string
{
    return betrag_text($cent) . ' Euro';
}

function rechnungszeitraum(array $inhalt): string
{
    return $inhalt['von'] === $inhalt['bis'] ? tag_text($inhalt['von']) : tag_text($inhalt['von']) . ' bis ' . tag_text($inhalt['bis']);
}

/* ---------- Verschicken ---------- */

function rechnung_dateiname(array $rechnung, string $endung): string
{
    return ($rechnung['storno_zu'] ? 'Stornorechnung-' : 'Rechnung-') . adresse_aus_text($rechnung['nummer']) . '.' . $endung;
}

/** Schickt die Rechnung an die Adresse aus der Akte. $erinnerung: Zahlungserinnerung statt Rechnung. Gibt null oder den Grund zurück, warum nichts rausging. */
function rechnung_verschicken(array $rechnung, bool $erinnerung = false): ?string
{
    $kunde = $rechnung['kunde'] ? kunde_laden($rechnung['kunde']) : null;
    if (!$kunde || $kunde['email'] === '') {
        $problem = 'In der Akte steht keine E-Mail-Adresse.';
    } else {
        $anhaenge = [['name' => rechnung_dateiname($rechnung, 'pdf'), 'typ' => 'application/pdf', 'inhalt' => rechnung_pdf($rechnung['inhalt'])]];
        if ($rechnung['xml'] !== '') {
            $anhaenge[] = ['name' => rechnung_dateiname($rechnung, 'xml'), 'typ' => 'application/xml', 'inhalt' => $rechnung['xml']];
        }
        $summe = euro($rechnung['summe']);
        [$betreff, $text] = match (true) {
            $erinnerung => ['Zahlungserinnerung zur Rechnung ' . $rechnung['nummer'], 'für die Rechnung ' . $rechnung['nummer'] . ' vom ' . tag_text($rechnung['datum']) . ' fehlen noch ' . euro(rechnung_offen($rechnung))
                . '. Sie war am ' . tag_text($rechnung['faellig']) . " fällig.\n\n" . ueberweisung_text($rechnung) . "\n\nHaben Sie schon bezahlt, ist diese E-Mail hinfällig. Die Rechnung hängt noch einmal an."],
            (bool) $rechnung['storno_zu'] => ['Stornorechnung ' . $rechnung['nummer'], 'die Rechnung ' . $rechnung['inhalt']['storno']['nummer'] . ' ist storniert. Die Stornorechnung hängt an dieser E-Mail.'],
            (bool) $rechnung['einzug'] => ['Rechnung ' . $rechnung['nummer'], 'im Anhang finden Sie die Rechnung ' . $rechnung['nummer'] . ' über ' . $summe . ".\n\nSie müssen nichts tun: Wir buchen den Betrag am " . tag_text($rechnung['faellig']) . ' ab (' . $rechnung['inhalt']['einzug'] . ').'],
            default => ['Rechnung ' . $rechnung['nummer'], 'im Anhang finden Sie die Rechnung ' . $rechnung['nummer'] . ' über ' . $summe . '. Bitte überweisen Sie den Betrag bis zum ' . tag_text($rechnung['faellig']) . '.'],
        };
        $problem = kundenbereich_post($kunde['email'], $betreff, $text, $anhaenge);
    }
    if ($erinnerung) {
        if ($problem === null) {
            abfrage('UPDATE rechnungen SET erinnert_am = ? WHERE id = ?', [time(), $rechnung['id']]);
        }
        return $problem;
    }
    if ($problem === null) {
        abfrage("UPDATE rechnungen SET verschickt_am = ?, mail_fehler = '' WHERE id = ?", [time(), $rechnung['id']]);
    } else {
        abfrage('UPDATE rechnungen SET mail_fehler = ? WHERE id = ?', [$problem, $rechnung['id']]);
    }
    return $problem;
}
