<?php
declare(strict_types=1);

/*
 * Offene Rechnungen („Posten“) und ihre Zahlungen. Ein Posten entsteht mit jeder Buchung über ein Konto für Forderungen oder
 * Verbindlichkeiten, ausgeglichen wird er nur mit einer Buchung der Art „zahlung“. So stimmt die Liste immer mit den Konten überein.
 * Bei Istversteuerung bucht jede Zahlung den passenden Teil der Umsatzsteuer vom Wartekonto auf das Umsatzsteuerkonto.
 */

const POSTEN_FRIST = 14;
/** Zahlungen und Abzüge eines Postens, ohne stornierte. */
const AUSGLEICH_GILT = 'ausgleich JOIN buchungen AS z ON z.id = ausgleich.buchung WHERE NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = z.id)';
const POSTEN_SQL = 'SELECT posten.*, b.status, b.text, betrag - (SELECT COALESCE(SUM(ausgleich.betrag + abzug), 0) FROM ' . AUSGLEICH_GILT . ' AND posten = posten.id) AS offen,
    (SELECT COUNT(*) FROM ' . AUSGLEICH_GILT . " AND posten = posten.id AND z.status = 'entwurf') AS entwuerfe
    FROM posten JOIN buchungen AS b ON b.id = posten.buchung WHERE NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id)";

/* ---------- Posten zu einer Buchung ---------- */

function konto_mit_rolle(array $konten, string $rolle): ?array
{
    foreach ($konten as $konto) {
        if ($konto['rolle'] === $rolle && $konto['aktiv']) {
            return $konto;
        }
    }
    return null;
}

/** Was die Zeilen auf Konten für Forderungen und Verbindlichkeiten bewegen: [[Konto, Betrag], …]. Der Betrag ist positiv, wenn die Schuld wächst. */
function posten_konten(array $konten, array $zeilen): array
{
    $summen = [];
    foreach ($zeilen as $zeile) {
        $rolle = $konten[$zeile['konto']]['rolle'];
        if (in_array($rolle, ['forderung', 'verbindlichkeit'], true)) {
            $summen[$zeile['konto']] = ($summen[$zeile['konto']] ?? 0) + ($rolle === 'forderung' ? 1 : -1) * ($zeile['soll'] - $zeile['haben']);
        }
    }
    return array_map(fn (int $konto, int $betrag): array => [$konten[$konto], $betrag], array_keys($summen), $summen);
}

/** Warum diese Zeilen keinen eindeutigen Posten ergeben, oder null. */
function posten_problem(array $konten, array $zeilen, string $art): ?string
{
    $posten = posten_konten($konten, $zeilen);
    $geld = array_filter($zeilen, fn (array $zeile): bool => in_array($konten[$zeile['konto']]['rolle'], ['geld', 'privat'], true));
    return match (true) {
        count($posten) > 1 => 'In einer Buchung steht höchstens ein Konto für offene Rechnungen.',
        $posten && $posten[0][1] < 0 && ($geld || $art === 'umbuchung') => 'Zahlungen zu einer Rechnung trägst du unter „Offen“ bei der Rechnung ein.',
        default => null,
    };
}

/** Hält fest, was die Buchung offen lässt oder ausgleicht. Läuft in der Transaktion des Aufrufers. */
function posten_schreiben(int $firma, int $buchung, array $eingabe, array $zeilen): void
{
    if ($eingabe['art'] === BUCHUNGSART_ZAHLUNG) {
        buch_abfrage('INSERT INTO ausgleich (buchung, posten, betrag, abzug) VALUES (?, ?, ?, ?) ON CONFLICT (buchung) DO UPDATE SET betrag = excluded.betrag, abzug = excluded.abzug',
            [$buchung, $eingabe['posten'], $eingabe['rueck'] ? -$eingabe['betrag'] : $eingabe['betrag'], $eingabe['abzug']]);
        return;
    }
    [$konto, $betrag] = posten_konten(buchkonten($firma), $zeilen)[0] ?? [null, 0];
    if ($betrag === 0) {
        if (posten_zahlungen($buchung)) {
            throw new BuchungFehler('Zu dieser Rechnung ist schon eine Zahlung eingetragen. Verwirf zuerst die Zahlung.');
        }
        buch_abfrage('DELETE FROM ausgleich WHERE posten IN (SELECT id FROM posten WHERE buchung = ?)', [$buchung]);
        buch_abfrage('DELETE FROM posten WHERE buchung = ?', [$buchung]);
        return;
    }
    $lieferant = lieferant_laden($firma, $eingabe['lieferant'] ?? 0);
    buch_abfrage('INSERT INTO posten (firma, buchung, art, konto, lieferant, kunde, name, nummer, datum, faellig, betrag) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (buchung) DO UPDATE SET
        art = excluded.art, konto = excluded.konto, lieferant = excluded.lieferant, kunde = excluded.kunde, name = excluded.name, nummer = excluded.nummer, datum = excluded.datum, faellig = excluded.faellig, betrag = excluded.betrag',
        [$firma, $buchung, $konto['rolle'], $konto['id'], $lieferant['id'] ?? null, $eingabe['kunde'] ?? null, $eingabe['name'] ?? '', $eingabe['belegnummer'], $eingabe['belegdatum'],
            $eingabe['faellig'] ?? tage_weiter($eingabe['belegdatum'], $lieferant['frist'] ?? POSTEN_FRIST), $betrag]);
}

/** Gültige Zahlungen und Abzüge zu der Rechnung, die mit dieser Buchung entstand, mit den Angaben der Zahlungsbuchung. */
function posten_zahlungen(int $buchung): array
{
    return buch_abfrage('SELECT z.*, ausgleich.betrag, abzug FROM ' . AUSGLEICH_GILT . ' AND posten = (SELECT id FROM posten WHERE buchung = ?) ORDER BY z.datum, z.id', [$buchung])->fetchAll();
}

/* ---------- Laden ---------- */

/** Mit 'offen': was noch zu zahlen ist, Entwürfe mitgerechnet. Negativ: Guthaben oder Überzahlung. */
function posten_laden(int $firma, int $id): ?array
{
    return buch_abfrage(POSTEN_SQL . ' AND posten.firma = ? AND posten.id = ?', [$firma, $id])->fetch() ?: null;
}

function posten_zu_buchung(int $buchung): ?array
{
    return buch_abfrage(POSTEN_SQL . ' AND posten.buchung = ?', [$buchung])->fetch() ?: null;
}

/** Offene Posten, die am längsten fälligen zuerst. */
function posten_offen(int $firma, string $art, int $anzahl, int $ab): array
{
    return buch_abfrage('SELECT * FROM (' . POSTEN_SQL . ' AND posten.firma = ? AND posten.art = ?) WHERE offen <> 0 ORDER BY faellig, id LIMIT ' . $anzahl . ' OFFSET ' . $ab, [$firma, $art])->fetchAll();
}

/** ['anzahl', 'offen', 'ueberfaellig' (Betrag), 'ueberfaellige' (Anzahl)] */
function posten_summen(int $firma, string $art): array
{
    return array_map(intval(...), buch_abfrage('SELECT COUNT(*) AS anzahl, SUM(offen) AS offen, SUM(CASE WHEN faellig < ? AND offen > 0 THEN offen ELSE 0 END) AS ueberfaellig,
        SUM(faellig < ? AND offen > 0) AS ueberfaellige FROM (' . POSTEN_SQL . ' AND posten.firma = ? AND posten.art = ?) WHERE offen <> 0', [date('Y-m-d'), date('Y-m-d'), $firma, $art])->fetch());
}

/** Alle Rechnungen zu einer Akte, für die Auskunft an den Kunden. */
function posten_zu_kunde(int $kunde): array
{
    return buch_abfrage(POSTEN_SQL . ' AND posten.kunde = ? ORDER BY posten.id', [$kunde])->fetchAll();
}

function posten_name(array $posten): string
{
    return $posten['name'] !== '' ? $posten['name'] : $posten['text'];
}

/* ---------- Zahlung berechnen ---------- */

/** Der Teil von $wert, der auf $teil von $ganzes entfällt, kaufmännisch gerundet. */
function anteilig(int $wert, int $teil, int $ganzes): int
{
    return (int) round($wert * $teil / $ganzes);
}

/** Verteilt $summe im Verhältnis der Zeilen einer Rechnung über $gesamt. Der Rest vom Runden kommt in die größte Zeile ohne Steuer. */
function abzug_verteilen(array $zeilen, int $summe, int $gesamt): array
{
    $teile = array_map(fn (array $zeile): int => anteilig($zeile['soll'] - $zeile['haben'], $summe, $gesamt), $zeilen);
    $groesste = null;
    foreach ($zeilen as $i => $zeile) {
        if (!$zeile['steuer'] && ($groesste === null || $zeile['soll'] + $zeile['haben'] > $zeilen[$groesste]['soll'] + $zeilen[$groesste]['haben'])) {
            $groesste = $i;
        }
    }
    $ziel = array_sum(array_column($zeilen, 'soll')) > array_sum(array_column($zeilen, 'haben')) ? $summe : -$summe;
    $teile[$groesste] += $ziel - array_sum($teile);
    return $teile;
}

/**
 * Zeilen einer Zahlung. Gibt [Zeilen, Fehlertexte] zurück.
 * $eingabe: posten (id), geldkonto, betrag und abzug in Cent, rueck (true: Das Geld fließt zurück).
 * Der Abzug, also Skonto oder eine Gutschrift, mindert dieselben Konten und dieselbe Steuer wie die Rechnung.
 */
function zahlung_berechnen(int $firma, array $eingabe, ?int $id, bool $fest): array
{
    ['geldkonto' => $geldkonto, 'betrag' => $betrag, 'abzug' => $abzug, 'rueck' => $rueck] = $eingabe;
    $konten = buchkonten($firma);
    $posten = posten_laden($firma, $eingabe['posten']);
    if (!$posten) {
        return [[], ['posten' => 'Diese Rechnung gibt es nicht mehr.']];
    }
    if ($fest && $posten['status'] !== 'fest') {
        return [[], ['posten' => 'Schreibe zuerst die Rechnung dazu fest: ' . ($posten['nummer'] ?: $posten['text']) . '.']];
    }
    // Was vor dieser Buchung schon bezahlt und abgezogen ist. Beim Festschreiben zählt nur, was schon fest ist.
    $davor = buch_abfrage('SELECT ausgleich.* FROM ' . AUSGLEICH_GILT . ' AND posten = ? AND z.id <> ? AND ' . ($fest ? "z.status = 'fest'" : "(z.status = 'fest' OR z.id < ?)"),
        [$posten['id'], $id ?? 0, ...($fest ? [] : [$id ?? PHP_INT_MAX])])->fetchAll();
    // Bei einer Gutschrift läuft alles anders herum. Gerechnet wird immer mit einem positiven Betrag.
    $richtung = $posten['betrag'] < 0 ? -1 : 1;
    $gesamt = abs($posten['betrag']);
    $gezahlt = $richtung * array_sum(array_column($davor, 'betrag'));
    $abgezogen = array_sum(array_column($davor, 'abzug'));
    $zahlung = $richtung * ($rueck ? -$betrag : $betrag);
    $rechnung = buch_abfrage('SELECT * FROM zeilen WHERE buchung = ? ORDER BY position', [$posten['buchung']])->fetchAll();
    $gegen = array_values(array_filter($rechnung, fn (array $zeile): bool => $zeile['konto'] !== $posten['konto']));

    $fehler = array_filter([
        'geldkonto' => $betrag > 0 && !($konten[$geldkonto]['aktiv'] ?? 0) ? 'Bitte ein Konto auswählen.' : ($betrag > 0 && $geldkonto === $posten['konto'] ? 'Bitte ein anderes Konto auswählen.' : null),
        'betrag' => match (true) {
            $betrag < 0, $betrag > BUCHUNG_MAX_CENT, $betrag === 0 && $abzug === 0 => 'Bitte einen Betrag über null eingeben.',
            $zahlung < 0 && -$zahlung > $gezahlt => 'Zurückzahlen lässt sich höchstens, was vorher bezahlt wurde: ' . betrag_text(max(0, $gezahlt)) . ' €.',
            default => null,
        },
        'abzug' => match (true) {
            $abzug === 0 => null,
            $abzug < 0, $rueck, $richtung < 0 => 'Bei einer Rückzahlung oder Gutschrift gibt es keinen Abzug.',
            $abzug + $abgezogen > $gesamt => 'Der Abzug ist höher als die Rechnung.',
            array_filter($gegen, fn (array $zeile): bool => !in_array($konten[$zeile['konto']]['art'], ['ertrag', 'aufwand', 'steuer', 'aktiv'], true) || in_array($konten[$zeile['konto']]['rolle'], ['geld', 'privat'], true)) !== []
                => 'Die Rechnung enthält Konten, bei denen ein Abzug nicht möglich ist. Buche ihn in der Fachansicht.',
            default => null,
        },
    ]);
    if ($fehler) {
        return [[], $fehler];
    }

    $schluessel = steuerschluessel($firma);
    $zeilen = [];
    /** $betrag positiv im Soll, negativ im Haben. */
    $dazu = function (int $konto, int $betrag, ?int $kennung = null, int $steuer = 0, int $steuerbetrag = 0) use (&$zeilen, $konten, $schluessel): void {
        if ($betrag !== 0) {
            $zeilen[] = ['konto' => $konto, 'soll' => max(0, $betrag), 'haben' => max(0, -$betrag), 'schluessel' => $kennung, 'steuer' => $steuer, 'steuerbetrag' => $steuerbetrag, 'text' => '',
                'konto_nummer' => $konten[$konto]['nummer'], 'konto_name' => $konten[$konto]['name'], 'schluessel_text' => $kennung ? $schluessel[$kennung]['kennung'] . ' ' . satz_text($schluessel[$kennung]['satz']) : ''];
        }
    };
    $seite = $posten['art'] === 'forderung' ? 1 : -1;
    $dazu($geldkonto, $seite * ($rueck ? -$betrag : $betrag));
    $verteilt = $abzug ? abzug_verteilen($gegen, $abgezogen + $abzug, $gesamt) : [];
    foreach ($abzug ? abzug_verteilen($gegen, $abgezogen, $gesamt) : [] as $i => $vorher) {
        $dazu($gegen[$i]['konto'], $vorher - $verteilt[$i], $gegen[$i]['schluessel'], $gegen[$i]['steuer'], $gegen[$i]['steuer'] ? 0 : abs(anteilig($gegen[$i]['steuerbetrag'], $abzug, $gesamt)));
    }
    $dazu($posten['konto'], -$seite * (($rueck ? -$betrag : $betrag) + $abzug));

    // Istversteuerung: Der bezahlte Anteil der Steuer wird fällig, bei einer Rückzahlung wieder zurückgenommen.
    $offene_steuer = array_filter($gegen, fn (array $zeile): bool => $zeile['steuer'] === 1 && $zeile['schluessel'] !== null && $konten[$zeile['konto']]['rolle'] === 'ust-offen');
    $noch = $gesamt - $abgezogen - $abzug;
    $abgezogen_je_zeile = $offene_steuer ? abzug_verteilen($gegen, $abgezogen + $abzug, $gesamt) : [];
    foreach (array_unique(array_column($offene_steuer, 'schluessel')) as $kennung) {
        $soll = 0;
        foreach (array_filter($offene_steuer, fn (array $zeile): bool => $zeile['schluessel'] === $kennung) as $i => $zeile) {
            $soll += $richtung * ($zeile['haben'] - $zeile['soll'] + $abgezogen_je_zeile[$i]);
        }
        $wartekonto = current($offene_steuer)['konto'];
        $steuerkonto = $schluessel[$kennung]['umsatzsteuerkonto'];
        $faellig = $davor ? $richtung * (int) buch_abfrage('SELECT SUM(haben - soll) FROM zeilen WHERE konto = ? AND schluessel = ? AND buchung IN (' . implode(', ', array_column($davor, 'buchung')) . ')', [$steuerkonto, $kennung])->fetchColumn() : 0;
        if ($zahlung > 0) {
            $rest = $noch - $gezahlt;
            $jetzt = $rest <= 0 ? 0 : ($zahlung >= $rest ? $soll - $faellig : anteilig($soll - $faellig, $zahlung, $rest));
        } else {
            // Zuerst geht zurück, was zu viel bezahlt war, zum Beispiel nach einer Gutschrift.
            $zuviel = max(0, $gezahlt - $noch);
            $steuer_zuviel = max(0, $faellig - $soll);
            $aus_zuviel = min(-$zahlung, $zuviel);
            $uebrig = -$zahlung - $aus_zuviel;
            $jetzt = -($zuviel ? anteilig($steuer_zuviel, $aus_zuviel, $zuviel) : 0) - ($uebrig ? anteilig($faellig - $steuer_zuviel, $uebrig, $gezahlt - $zuviel) : 0);
        }
        $dazu($wartekonto, $richtung * $jetzt, $kennung, 1);
        $dazu($steuerkonto, -$richtung * $jetzt, $kennung, 1);
    }
    return [$zeilen, []];
}
