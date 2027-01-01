<?php
declare(strict_types=1);

/*
 * Vorschläge für die Buchhaltung aus „Zahlung“: Aus Rechnungen, Stornos, Zahlungen, Rückzahlungen und den Gebühren von Stripe werden Entwürfe.
 * Fest wird davon nie etwas von selbst. Jeder Vorgang hat einen festen Schlüssel in „uebernommen“ und kommt deshalb nur einmal, auch nach dem Verwerfen.
 * Zahlungen im Testmodus von Stripe sind kein echtes Geld und werden nie übernommen.
 */

/** Spalte in uebernahmen => [Name, Hilfe, Nummer im einfachen Kontenplan, passt das Konto?]. */
const UEBERNAHME_KONTEN = [
    'bank' => ['Überweisungen und Karte', 'Dein Bankkonto', '1800', ['aktiv', 'passiv']],
    'kasse' => ['Barzahlungen', 'Deine Kasse', '1700', ['aktiv']],
    'unterwegs' => ['Abbuchungen über Stripe', 'Stripe zahlt erst nach ein paar Tagen aus. So lange ist das Geld unterwegs.', '9100', ['aktiv', 'verrechnung']],
    'gebuehren' => ['Gebühren von Stripe', 'Stripe zieht sie vor der Auszahlung ab.', '6390', ['aufwand']],
    'erloes19' => ['Einnahmen mit 19 %', '', '4000', ['ertrag']],
    'erloes7' => ['Einnahmen mit 7 %', '', '4100', ['ertrag']],
    'erloes0' => ['Einnahmen ohne Umsatzsteuer', '', '4200', ['ertrag']],
];
/** So viele Gebühren werden bei einem Lauf höchstens bei Stripe nachgefragt. */
const GEBUEHREN_PRO_LAUF = 40;

/** Alle Regeln: [Nummer des Zahlungskontos => Regel]. */
function uebernahmen(): array
{
    return array_column(buch_abfrage('SELECT * FROM uebernahmen')->fetchAll(), null, 'zahlungskonto');
}

function uebernahme_speichern(int $firma, int $zahlungskonto, array $werte): void
{
    transaktion(buch_db(), function () use ($firma, $zahlungskonto, $werte): void {
        $spalten = array_keys($werte);
        buch_abfrage('INSERT INTO uebernahmen (zahlungskonto, firma, ' . implode(', ', $spalten) . ') VALUES (?, ?' . str_repeat(', ?', count($spalten)) . ') ON CONFLICT (zahlungskonto) DO UPDATE SET firma = excluded.firma, '
            . implode(', ', array_map(fn (string $spalte): string => $spalte . ' = excluded.' . $spalte, $spalten)), [$zahlungskonto, $firma, ...array_values($werte)]);
        verlauf_schreiben($firma, 'Übernahme eingestellt', 'Zahlungskonto ' . $zahlungskonto, [], $werte);
    });
}

function uebernahme_beenden(int $firma, int $zahlungskonto): void
{
    transaktion(buch_db(), function () use ($firma, $zahlungskonto): void {
        if (buch_abfrage('DELETE FROM uebernahmen WHERE zahlungskonto = ? AND firma = ?', [$zahlungskonto, $firma])->rowCount()) {
            verlauf_schreiben($firma, 'Übernahme beendet', 'Zahlungskonto ' . $zahlungskonto);
        }
    });
}

/** Merkt sich einen Vorgang als erledigt. Ohne Buchung: Er wird mit diesem Grund ausgelassen. */
function uebernahme_merken(int $firma, string $schluessel, ?int $buchung, string $grund = ''): void
{
    buch_abfrage('INSERT OR IGNORE INTO uebernommen (firma, schluessel, buchung, grund, zeit) VALUES (?, ?, ?, ?, ?)', [$firma, $schluessel, $buchung, $grund, time()]);
}

/** Verworfene und ausgelassene Vorgänge kommen beim nächsten Lauf noch einmal. */
function uebernahme_wiederholen(int $firma): int
{
    return buch_abfrage('DELETE FROM uebernommen WHERE firma = ? AND buchung IS NULL', [$firma])->rowCount();
}

function zahlung_schluessel(array $zahlung): string
{
    // Nummern allein genügen nicht: Nach dem Zurückspielen einer Sicherung der Website werden sie neu vergeben.
    return 'zahlung:' . ($zahlung['stripe_id'] !== '' ? $zahlung['stripe_id'] : $zahlung['id'] . '-' . $zahlung['zeit']);
}

/** ['zeit' => letzter Lauf, 'probleme' => [['firma', 'schluessel', 'text'], …]] */
function uebernahme_stand(): array
{
    $datei = daten_pfad('buchuebernahme.json');
    $stand = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return is_array($stand) && isset($stand['zeit'], $stand['probleme']) ? $stand : ['zeit' => 0, 'probleme' => []];
}

/** Tägliche Aufgabe, dazu beim Öffnen der Buchhaltung und auf Klick. $mit_stripe: auch Gebühren bei Stripe nachsehen. */
function buchungen_uebernehmen(bool $mit_stripe = true): void
{
    if (!buchhaltung_da() || !($regeln = uebernahmen())) {
        return;
    }
    $sperre = fopen(daten_pfad('buchuebernahme.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) {
        return;
    }
    buch_wer('Automatisch');
    try {
        $probleme = [];
        foreach ($regeln as $regel) {
            array_push($probleme, ...uebernahme_konto($regel), ...($mit_stripe ? uebernahme_gebuehren($regel) : array_filter(uebernahme_stand()['probleme'], fn (array $p): bool => $p['firma'] === $regel['firma'] && str_starts_with($p['schluessel'], 'gebuehr'))));
        }
        foreach (array_unique(array_column($regeln, 'firma')) as $firma) {
            array_push($probleme, ...uebernahme_geloeschte($firma));
        }
        $probleme = array_values(array_column($probleme, null, 'schluessel'));
        file_put_contents(daten_pfad('buchuebernahme.json'), buch_json(['zeit' => time(), 'probleme' => $probleme]), LOCK_EX);
    } finally {
        buch_wer('');
        fclose($sperre);
    }
}

/** Legt den Entwurf an. $eingabe ist ein Text, wenn der Vorgang gerade nicht geht. Gibt null oder das Problem zurück. */
function uebernahme_buchen(int $firma, string $schluessel, string $name, array|string $eingabe): ?array
{
    if (is_array($eingabe)) {
        try {
            [$id, $fehler] = buchung_speichern($firma, null, $eingabe, 'uebernahme-' . $firma . '-' . $schluessel);
            if (!$fehler) {
                uebernahme_merken($firma, $schluessel, $id);
                return null;
            }
            $eingabe = reset($fehler);
        } catch (BuchungFehler $fehler) {
            $eingabe = $fehler->getMessage();
        }
    }
    return ['firma' => $firma, 'schluessel' => $schluessel, 'text' => $name . ': ' . $eingabe];
}

/** Rechnungen und Zahlungen eines Zahlungskontos, der Reihe nach. Gibt zurück, was nicht ging. */
function uebernahme_konto(array $regel): array
{
    $firma = $regel['firma'];
    $schon = array_flip(buch_abfrage('SELECT schluessel FROM uebernommen WHERE firma = ?', [$firma])->fetchAll(PDO::FETCH_COLUMN));
    $neu = [];
    foreach (abfrage('SELECT id, nummer, datum FROM rechnungen WHERE konto = ? AND datum >= ? ORDER BY id', [$regel['zahlungskonto'], $regel['ab']]) as $rechnung) {
        if (!isset($schon[$schluessel = 'rechnung:' . $rechnung['nummer']])) {
            $neu[] = [$rechnung['datum'], 0, $rechnung['id'], $schluessel, null];
        }
    }
    foreach (abfrage('SELECT zahlungen.* FROM zahlungen JOIN rechnungen ON rechnungen.id = rechnung WHERE konto = ? AND tag >= ? ORDER BY zahlungen.id', [$regel['zahlungskonto'], $regel['ab']]) as $zahlung) {
        if (!isset($schon[$schluessel = zahlung_schluessel($zahlung)])) {
            $neu[] = [$zahlung['tag'], 1, $zahlung['id'], $schluessel, $zahlung];
        }
    }
    sort($neu);
    $probleme = [];
    foreach ($neu as [, , $id, $schluessel, $zahlung]) {
        $rechnung = rechnung_laden($zahlung['rechnung'] ?? $id);
        if ($zahlung) {
            if (zahlung_ist_test($zahlung)) {
                uebernahme_merken($firma, $schluessel, null, 'Test ohne echtes Geld');
                continue;
            }
            if ($schon_gebucht = uebernahme_aus_bank($firma, $rechnung, $zahlung)) {
                uebernahme_merken($firma, $schluessel, $schon_gebucht);
                continue;
            }
            $probleme[] = uebernahme_buchen($firma, $schluessel, 'Zahlung zu Rechnung ' . $rechnung['nummer'], uebernahme_zahlung($regel, $rechnung, $zahlung));
        } elseif ($rechnung['summe'] === 0) {
            uebernahme_merken($firma, $schluessel, null, 'Ohne Betrag');
        } else {
            $probleme[] = uebernahme_buchen($firma, $schluessel, ($rechnung['storno_zu'] ? 'Stornorechnung ' : 'Rechnung ') . $rechnung['nummer'], uebernahme_rechnung($regel, $rechnung));
        }
    }
    return array_values(array_filter($probleme));
}

/** Die Buchung zu einer Überweisung, die schon über einen Umsatz der Bank gebucht und noch keiner Zahlung zugeordnet ist. */
function uebernahme_aus_bank(int $firma, array $rechnung, array $zahlung): ?int
{
    $posten = $zahlung['stripe_id'] !== '' || $zahlung['art'] === 'Bar' ? null : uebernahme_posten($firma, $rechnung['nummer'], $rechnung['summe']);
    return is_array($posten) ? (buch_abfrage('SELECT z.id FROM ' . AUSGLEICH_GILT . ' AND posten = ? AND ausgleich.betrag = ? AND EXISTS (SELECT 1 FROM umsatzbuchungen WHERE buchung = z.id) AND NOT EXISTS (SELECT 1 FROM uebernommen WHERE buchung = z.id) ORDER BY z.id',
        [$posten['id'], $zahlung['betrag']])->fetchColumn() ?: null) : null;
}

/** Rückzahlungen gehören zum Test, wenn alle Abbuchungen der Rechnung Tests waren. */
function zahlung_ist_test(array $zahlung): bool
{
    if ($zahlung['stripe_id'] === '') {
        return false;
    }
    $test = abfrage('SELECT test FROM abbuchungen WHERE stripe_id = ?', [$zahlung['stripe_id']])->fetchColumn();
    return $test !== false ? (bool) $test : (bool) abfrage('SELECT COUNT(*) > 0 AND MIN(test) = 1 FROM abbuchungen WHERE rechnung = ?', [$zahlung['rechnung']])->fetchColumn();
}

/** Der Posten zu einer ausgestellten Rechnung, egal ob übernommen oder von Hand gebucht. */
function uebernahme_posten(int $firma, string $nummer, int $summe): array|string|null
{
    $offene = buch_abfrage(POSTEN_SQL . " AND posten.firma = ? AND posten.art = 'forderung' AND (posten.nummer = ? OR posten.buchung = (SELECT buchung FROM uebernommen WHERE firma = posten.firma AND schluessel = ?))",
        [$firma, $nummer, 'rechnung:' . $nummer])->fetchAll();
    $eigene = buch_abfrage('SELECT buchung FROM uebernommen WHERE firma = ? AND schluessel = ?', [$firma, 'rechnung:' . $nummer])->fetchColumn();
    foreach ($offene as $posten) {
        if ($posten['buchung'] === $eigene) {
            return $posten;
        }
    }
    return match (true) {
        !$offene => null,
        count($offene) > 1 => 'Unter der Nummer ' . $nummer . ' sind hier mehrere Rechnungen gebucht. Buche es von Hand bei der richtigen.',
        $offene[0]['betrag'] !== $summe => 'Unter der Nummer ' . $nummer . ' ist hier eine Rechnung mit einem anderen Betrag gebucht. Buche es von Hand bei der richtigen.',
        default => $offene[0],
    };
}

/** Konto für die Einnahme und Steuerschlüssel zum Satz einer Rechnung. */
function uebernahme_erloes(array $regel, int $satz, string $tag): array
{
    $konto = $regel['erloes' . $satz];
    $vorschlag = buchkonto_laden($regel['firma'], $konto)['steuer'];
    $passend = array_filter(steuerschluessel($regel['firma'], $tag), fn (array $s): bool => $s['satz'] === $satz * 100 && $s['art'] === ($satz ? 'umsatzsteuer' : 'frei'));
    $genau = array_filter($passend, fn (array $s): bool => $s['kennung'] === $vorschlag);
    return ['konto' => $konto, 'steuer' => array_key_first($genau) ?? ($satz ? array_key_first($passend) : null) ?? 0];
}

function uebernahme_rechnung(array $regel, array $rechnung): array|string
{
    $inhalt = $rechnung['inhalt'];
    $name = $inhalt['empfaenger']['name'];
    $eingabe = ['datum' => $rechnung['datum'], 'belegdatum' => $rechnung['datum'], 'belegnummer' => $rechnung['nummer']];
    if ($rechnung['storno_zu']) {
        $nummer = $inhalt['storno']['nummer'];
        $posten = uebernahme_posten($regel['firma'], $nummer, -$rechnung['summe']);
        if (is_string($posten)) {
            return $posten;
        }
        return $posten ? ['art' => BUCHUNGSART_ZAHLUNG, 'text' => mb_substr('Storno der Rechnung ' . $nummer . ', ' . $name, 0, 180), 'posten' => $posten['id'], 'geldkonto' => 0, 'betrag' => 0, 'abzug' => -$rechnung['summe'], 'rueck' => false] + $eingabe
            : 'Die Rechnung ' . $nummer . ' ist hier nicht gebucht.';
    }
    $forderung = konto_mit_rolle(buchkonten($regel['firma'], true), 'forderung');
    if (!$forderung) {
        return 'Im Kontenplan fehlt ein Konto mit der Verwendung „' . BUCHKONTO_ROLLEN['forderung'] . '“.';
    }
    $steuer = uebernahme_erloes($regel, $inhalt['satz'], $rechnung['datum']);
    if ($inhalt['satz'] && !$steuer['steuer']) {
        return 'Es gibt keinen Steuerschlüssel für ' . $inhalt['satz'] . ' % Umsatzsteuer.';
    }
    return ['art' => 'einnahme', 'text' => mb_substr('Rechnung ' . $rechnung['nummer'] . ', ' . $name, 0, 180), 'geldkonto' => $forderung['id'], 'betrag' => $rechnung['summe'], 'name' => mb_substr($name, 0, 100), 'faellig' => $rechnung['faellig']]
        + $eingabe + $steuer + ($rechnung['kunde'] ? ['kunde' => $rechnung['kunde']] : []);
}

function uebernahme_zahlung(array $regel, array $rechnung, array $zahlung): array|string
{
    $name = $rechnung['inhalt']['empfaenger']['name'];
    $rueck = $zahlung['betrag'] < 0;
    $eingabe = ['datum' => $zahlung['tag'], 'belegdatum' => $zahlung['tag'], 'belegnummer' => $rechnung['nummer'], 'betrag' => abs($zahlung['betrag']),
        'text' => mb_substr(($rueck ? ($zahlung['art'] === 'Von der Bank zurückgeholt' ? 'Zurückgeholt' : 'Rückzahlung') : 'Zahlung') . ' zu Rechnung ' . $rechnung['nummer'] . ', ' . $name, 0, 180),
        'geldkonto' => $regel[$zahlung['stripe_id'] !== '' ? 'unterwegs' : ($zahlung['art'] === 'Bar' ? 'kasse' : 'bank')]];
    $posten = uebernahme_posten($regel['firma'], $rechnung['nummer'], $rechnung['summe']);
    if (is_string($posten)) {
        return $posten;
    }
    if ($posten) {
        return ['art' => BUCHUNGSART_ZAHLUNG, 'posten' => $posten['id'], 'abzug' => 0, 'rueck' => $rueck] + $eingabe;
    }
    // Eine Rechnung von vor dem ersten Tag: Wo erst die Zahlung zählt, ist das jetzt die Einnahme. Sonst stand sie schon in den alten Büchern.
    $jahr = buchmonat_zum_tag($regel['firma'], $zahlung['tag']);
    if ($rechnung['datum'] < $regel['ab'] && !$rueck && $jahr && $jahr['gewinn'] === 'euer' && ($jahr['versteuerung'] === 'ist' || $jahr['umsatzsteuer'] === 'klein')) {
        return ['art' => 'einnahme'] + $eingabe + uebernahme_erloes($regel, $rechnung['inhalt']['satz'], $zahlung['tag']);
    }
    return $rechnung['datum'] < $regel['ab'] ? 'Die Rechnung ist von vor dem ersten Tag der Übernahme. Buche die Zahlung von Hand.' : 'Die Rechnung ist hier nicht gebucht.';
}

/** Zahlungen, die es unter „Zahlung“ nicht mehr gibt: Entwürfe verschwinden wieder, bei festen Buchungen muss jemand entscheiden. */
function uebernahme_geloeschte(int $firma): array
{
    $probleme = [];
    foreach (buch_abfrage("SELECT schluessel, buchung FROM uebernommen JOIN buchungen ON buchungen.id = buchung WHERE uebernommen.firma = ? AND schluessel LIKE 'zahlung:%' AND datum >= ?", [$firma, tage_weiter(date('Y-m-d'), -400)])->fetchAll() as $eintrag) {
        $kennung = substr($eintrag['schluessel'], 8);
        $da = preg_match('/^(\d+)-(\d+)$/D', $kennung, $teile) ? abfrage("SELECT EXISTS (SELECT 1 FROM zahlungen WHERE id = ? AND zeit = ? AND stripe_id = '')", [$teile[1], $teile[2]]) : abfrage('SELECT EXISTS (SELECT 1 FROM zahlungen WHERE stripe_id = ?)', [$kennung]);
        if ($da->fetchColumn()) {
            continue;
        }
        $buchung = buchung_laden($firma, $eintrag['buchung']);
        if ($buchung['status'] === 'entwurf') {
            buchung_verwerfen($firma, $buchung['id']);
            buch_abfrage('DELETE FROM uebernommen WHERE firma = ? AND schluessel = ?', [$firma, $eintrag['schluessel']]);
        } elseif ($buchung['storniert_von'] === null) {
            $probleme[] = ['firma' => $firma, 'schluessel' => 'geloescht:' . $kennung, 'text' => 'Buchung ' . $buchung['nummer'] . ': Diese Zahlung wurde unter „Zahlung“ gelöscht. Storniere die Buchung, wenn das richtig war.'];
        }
    }
    $ausgelassen = array_flip(buch_abfrage("SELECT schluessel FROM uebernommen WHERE firma = ? AND schluessel LIKE 'geloescht:%'", [$firma])->fetchAll(PDO::FETCH_COLUMN));
    return array_values(array_filter($probleme, fn (array $problem): bool => !isset($ausgelassen[$problem['schluessel']])));
}

/** Gebühren zu übernommenen Abbuchungen und Rückgaben. Stripe zieht sie vor der Auszahlung ab, sie mindern das Geld unterwegs. */
function uebernahme_gebuehren(array $regel): array
{
    $firma = $regel['firma'];
    $konto = $regel['zahlungskonto'];
    if (!stripe_verbunden($konto) || stripe_test($konto)) {
        return [];
    }
    $offen = buch_abfrage("SELECT SUBSTR(schluessel, 9) FROM uebernommen AS u WHERE firma = ? AND buchung IS NOT NULL AND (schluessel LIKE 'zahlung:pi\\_%' ESCAPE '\\' OR schluessel LIKE 'zahlung:dp\\_%' ESCAPE '\\')
        AND NOT EXISTS (SELECT 1 FROM uebernommen AS g WHERE g.firma = u.firma AND g.schluessel = 'gebuehr:' || SUBSTR(u.schluessel, 9)) ORDER BY zeit", [$firma])->fetchAll(PDO::FETCH_COLUMN);
    $probleme = [];
    $versuche = 0;
    foreach ($offen as $kennung) {
        $nummer = abfrage('SELECT nummer FROM zahlungen JOIN rechnungen ON rechnungen.id = rechnung WHERE stripe_id = ? AND konto = ?', [$kennung, $konto])->fetchColumn();
        if ($nummer === false) {
            continue;
        }
        if (++$versuche > GEBUEHREN_PRO_LAUF) {
            break;
        }
        try {
            $bewegungen = str_starts_with($kennung, 'pi_') ? [stripe($konto, 'GET', 'payment_intents/' . $kennung, ['expand' => ['latest_charge.balance_transaction']])['latest_charge']['balance_transaction'] ?? null]
                : (stripe($konto, 'GET', 'disputes/' . $kennung)['balance_transactions'] ?? []);
        } catch (StripeFehler $fehler) {
            if ($fehler->art === 'abgelehnt') {
                $probleme[] = ['firma' => $firma, 'schluessel' => 'gebuehr:' . $kennung, 'text' => 'Gebühr zu Rechnung ' . $nummer . ': ' . $fehler->getMessage()];
                continue;
            }
            // Ohne Verbindung oder Recht bringt auch der nächste Versuch nichts.
            return [...$probleme, ['firma' => $firma, 'schluessel' => 'gebuehren', 'text' => 'Gebühren von Stripe: ' . $fehler->getMessage() . ($fehler->art === 'zugang' ? ' Gib ihm bei Stripe das Leserecht für „Balance“.' : ' Der nächste Versuch folgt von selbst.')]];
        }
        $bewegungen = array_filter($bewegungen, is_array(...));
        if (!$bewegungen) {
            // Steht bei Stripe noch nicht fest.
            continue;
        }
        $gebuehr = array_sum(array_column($bewegungen, 'fee'));
        if ($gebuehr <= 0) {
            uebernahme_merken($firma, 'gebuehr:' . $kennung, null, 'Ohne Gebühr');
            continue;
        }
        $tag = date('Y-m-d', (int) current($bewegungen)['created']);
        $aufwand = buchkonto_laden($firma, $regel['gebuehren']);
        $steuer = array_filter(steuerschluessel($firma, $tag), fn (array $s): bool => $s['kennung'] === $aufwand['steuer']);
        $probleme[] = uebernahme_buchen($firma, 'gebuehr:' . $kennung, 'Gebühr zu Rechnung ' . $nummer, array_unique(array_column($bewegungen, 'currency')) !== ['eur'] ? 'Sie ist nicht in Euro. Buche sie von Hand.' : ['art' => 'ausgabe', 'datum' => $tag, 'belegdatum' => $tag,
            'belegnummer' => mb_substr($kennung, 0, 60), 'text' => 'Gebühr von Stripe zu Rechnung ' . $nummer, 'konto' => $regel['gebuehren'], 'geldkonto' => $regel['unterwegs'], 'betrag' => $gebuehr, 'steuer' => array_key_first($steuer) ?? 0]);
    }
    return array_values(array_filter($probleme));
}
