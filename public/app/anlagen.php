<?php
declare(strict_types=1);

/*
 * Anschaffungen und ihre Abschreibung. Das Backend rechnet nur und legt Entwürfe an, gebucht wird wie überall mit buchung_festschreiben().
 * Was schon abgeschrieben ist, ergibt sich immer aus den Buchungen, nie aus einem gespeicherten Betrag.
 * Nicht enthalten: Sonderabschreibungen und Investitionsabzugsbeträge (§ 7g EStG), die Regel für E-Autos und Gebäude mit eigenen Sätzen.
 */

/** Methode => [Name, Erklärung]. */
const ANLAGE_METHODEN = [
    'linear' => ['Gleichmäßig über die Nutzungsdauer', 'Der Normalfall. Jedes Jahr derselbe Betrag, im ersten Jahr ab dem Monat des Kaufs.'],
    'digital' => ['Computer oder Software, sofort ganz', 'Für Computer, Zubehör und Software. Das Finanzamt erkennt dafür eine Nutzungsdauer von einem Jahr an.'],
    'sofort' => ['Geringwertig, sofort ganz', 'Bewegliche Dinge, die für sich allein nutzbar sind, bis 800 € ohne Vorsteuer.'],
    'sammel' => ['Sammelposten über fünf Jahre', 'Bewegliche Dinge über 250 € bis 1.000 €. Gilt dann für alle in diesem Jahr gekauften Dinge in dieser Spanne.'],
    'degressiv' => ['Am Anfang mehr, später weniger', 'Nur für bewegliche Dinge, die vom 1. Juli 2025 bis 31. Dezember 2027 gekauft wurden. Höchstens 30 % im Jahr.'],
    'keine' => ['Keine Abschreibung', 'Zum Beispiel Grund und Boden.'],
];
const ANLAGE_SOFORT_CENT = 80000;
const ANLAGE_SAMMEL_CENT = [25001, 100000];
const ANLAGE_DEGRESSIV = ['2025-07-01', '2027-12-31', 3000];
/** Art des Anlagekontos => Name. Dieselbe Kennzahl trägt das Konto für die Abschreibung. */
const ANLAGE_ARTEN = ['130' => 'Bewegliche Dinge', '131' => 'Software und Rechte', '136' => 'Gebäude und Grundstücke'];

/* ---------- Laden ---------- */

const ANLAGE_BUCHUNGEN = "abschreibungen JOIN buchungen AS b ON b.id = abschreibungen.buchung WHERE NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id)";

/** Alle Anschaffungen mit ihren gültigen Abschreibungen: 'gebucht' => [Jahr => ['buchung', 'fest', 'betrag', 'rest']]. rest ist der Teil, der beim Abgang wegfiel. */
function anlagen(int $firma): array
{
    $anlagen = array_column(buch_abfrage('SELECT anlagen.*, konten.nummer AS konto_nummer, konten.name AS konto_name, konten.feld,
        EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = anlagen.buchung) AS storniert
        FROM anlagen JOIN konten ON konten.id = anlagen.konto WHERE anlagen.firma = ? ORDER BY datum, anlagen.id', [$firma])->fetchAll(), null, 'id');
    foreach ($anlagen as &$anlage) {
        $anlage['gebucht'] = [];
    }
    unset($anlage);
    foreach (buch_abfrage('SELECT anlage, abschreibungen.jahr, b.id, b.status,
            (SELECT SUM(haben - soll) FROM zeilen WHERE buchung = b.id AND konto = (SELECT konto FROM anlagen WHERE id = anlage)) AS betrag,
            (SELECT SUM(soll - haben) FROM zeilen JOIN konten ON konten.id = zeilen.konto WHERE buchung = b.id AND konten.feld = ?) AS rest
        FROM ' . ANLAGE_BUCHUNGEN . ' AND b.firma = ? ORDER BY b.datum, b.id', ['135', $firma]) as $eintrag) {
        $anlagen[$eintrag['anlage']]['gebucht'][$eintrag['jahr']] = ['buchung' => $eintrag['id'], 'fest' => $eintrag['status'] === 'fest', 'betrag' => (int) $eintrag['betrag'], 'rest' => (int) $eintrag['rest']];
    }
    return $anlagen;
}

/** Käufe auf Konten für größere Anschaffungen, die noch nicht ganz in der Liste stehen: [['buchung', 'konto', 'datum', 'text', 'betrag'], …]. Skonto ist abgezogen. */
function anlagen_fehlend(int $firma): array
{
    return buch_abfrage("SELECT * FROM (SELECT b.id AS buchung, k.id AS konto, k.nummer, k.name, b.datum, b.text,
            SUM(soll - haben) + COALESCE((SELECT SUM(z2.soll - z2.haben) FROM ausgleich AS a JOIN posten AS p ON p.id = a.posten JOIN zeilen AS z2 ON z2.buchung = a.buchung JOIN buchungen AS zb ON zb.id = a.buchung
                WHERE p.buchung = b.id AND z2.konto = k.id AND zb.status = 'fest' AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = a.buchung)), 0)
            - COALESCE((SELECT SUM(kosten) FROM anlagen WHERE anlagen.buchung = b.id AND anlagen.konto = k.id), 0) AS betrag
        FROM buchungen AS b JOIN zeilen ON zeilen.buchung = b.id JOIN konten AS k ON k.id = zeilen.konto
        WHERE b.firma = ? AND b.status = 'fest' AND k.rolle = 'anlage' AND b.storno_zu IS NULL AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id)
            AND b.id NOT IN (SELECT buchung FROM abschreibungen) AND b.id NOT IN (SELECT buchung FROM ausgleich)
            AND NOT EXISTS (SELECT 1 FROM zeilen AS v JOIN konten AS vk ON vk.id = v.konto WHERE v.buchung = b.id AND vk.art = 'verrechnung')
        GROUP BY b.id, k.id HAVING SUM(soll - haben) > 0) WHERE betrag > 0 ORDER BY datum, buchung", [$firma])->fetchAll();
}

/** Skonto und Nachlässe, die erst gebucht wurden, als die Anschaffung schon in der Liste stand: [Anschaffung => [[Tag, Cent], …]]. */
function anlagen_minderungen(int $firma, array $anlagen): array
{
    $kaeufe = $minderungen = [];
    foreach ($anlagen as $id => $anlage) {
        if ($anlage['buchung'] && !$anlage['storniert']) {
            $kaeufe[$anlage['buchung'] . '-' . $anlage['konto']][$id] = $anlage['kosten'];
        }
    }
    foreach ($kaeufe as $kauf => $kosten) {
        [$buchung, $konto] = array_map(intval(...), explode('-', $kauf));
        $abzuege = buch_abfrage("SELECT z.datum, SUM(haben - soll) AS cent FROM zeilen JOIN (SELECT z.id, z.datum FROM " . AUSGLEICH_GILT . " AND z.status = 'fest' AND posten = (SELECT id FROM posten WHERE buchung = ?)) AS z ON z.id = zeilen.buchung WHERE konto = ? GROUP BY z.id HAVING cent <> 0 ORDER BY z.datum DESC, z.id DESC", [$buchung, $konto])->fetchAll();
        if (!$abzuege) {
            continue;
        }
        // Wurde der Preis schon ohne den Nachlass eingetragen, ist nichts zu viel.
        $bezahlt = (int) buch_abfrage('SELECT SUM(soll - haben) FROM zeilen WHERE buchung = ? AND konto = ?', [$buchung, $konto])->fetchColumn() - array_sum(array_column($abzuege, 'cent'));
        $zuviel = array_sum($kosten) - $bezahlt;
        foreach ($abzuege as $abzug) {
            $cent = min($zuviel, $abzug['cent']);
            if ($cent <= 0) {
                break;
            }
            $zuviel -= $cent;
            [$rest, $summe] = [$cent, array_sum($kosten)];
            foreach ($kosten as $id => $preis) {
                $teil = $id === array_key_last($kosten) ? $rest : anteilig($cent, $preis, $summe);
                $rest -= $teil;
                $minderungen[$id][] = [$abzug['datum'], $teil];
            }
        }
    }
    return $minderungen;
}

/* ---------- Rechnen ---------- */

/** Ganze Monate von $von bis $bis, beide Monate zählen mit. */
function monate_zwischen(string $von, string $bis): int
{
    return ((int) substr($bis, 0, 4) - (int) substr($von, 0, 4)) * 12 + (int) substr($bis, 5, 2) - (int) substr($von, 5, 2) + 1;
}

/** Was am Anfang eines Geschäftsjahrs noch im Buch steht. $gebucht: Beträge früherer Jahre. */
function anlage_buchwert(array $anlage, int $gebucht): int
{
    return $anlage['kosten'] - $anlage['vorher'] - $gebucht;
}

/**
 * Abschreibung in einem Geschäftsjahr: [Betrag, Restwert, der beim Abgang wegfällt].
 * $wert ist der Buchwert am Anfang des Jahrs, bei einem Kauf im selben Jahr sind es die Kosten.
 */
function abschreibung_berechnen(array $anlage, array $jahr, int $wert): array
{
    if ($anlage['datum'] > $jahr['ende'] || $wert <= 0) {
        return [0, 0];
    }
    $weg = $anlage['abgang'] !== '' && $anlage['abgang'] <= $jahr['ende'] && $anlage['methode'] !== 'sammel';
    if ($weg && $anlage['abgang'] < $jahr['beginn']) {
        return [0, 0];
    }
    $erstes = max($anlage['datum'], $jahr['beginn']);
    $letztes = $weg ? $anlage['abgang'] : $jahr['ende'];
    $monate = monate_zwischen($erstes, $letztes);
    $betrag = match ($anlage['methode']) {
        'keine' => 0,
        'sofort', 'digital' => $wert,
        'sammel' => monate_zwischen($anlage['datum'], $jahr['ende']) > 48 ? $wert : min($wert, anteilig($anlage['kosten'], 1, 5)),
        default => (function () use ($anlage, $jahr, $wert, $erstes, $monate): int {
            // Noch übrige Monate der Nutzungsdauer am Anfang dieses Zeitraums.
            $uebrig = $anlage['monate'] - monate_zwischen($anlage['datum'], $erstes) + 1;
            if ($uebrig <= $monate) {
                return $wert;
            }
            if ($anlage['methode'] === 'linear') {
                return min($wert, anteilig($anlage['kosten'], $monate, $anlage['monate']));
            }
            // Degressiv vom Buchwert. Sobald der gleichmäßige Rest mehr ergibt, gilt der (§ 7 Abs. 3 EStG).
            return min($wert, max((int) round($wert * $anlage['satz'] * $monate / 120000), anteilig($wert, $monate, $uebrig)));
        })(),
    };
    return [$betrag, $weg ? $wert - $betrag : 0];
}

/**
 * Anlageverzeichnis für ein Geschäftsjahr: [id => ['anlage', 'anfang', 'zugang', 'abschreibung', 'abgang', 'ende', 'buchung', 'fest', 'fehlt']].
 * Ist für ein Jahr schon gebucht, gelten die gebuchten Beträge, sonst die berechneten. fehlt: Es ist noch etwas zu buchen.
 */
function anlagen_jahr(int $firma, array $jahr): array
{
    $jahre = array_reverse(buchjahre($firma), true);
    $liste = [];
    $anlagen = anlagen($firma);
    $minderungen = anlagen_minderungen($firma, $anlagen);
    foreach ($anlagen as $id => $anlage) {
        $wert = anlage_buchwert($anlage, 0);
        $gemindert = 0;
        foreach ($jahre as $jahr_id => $eines) {
            if ($eines['ende'] < $anlage['ab'] || $anlage['datum'] > $eines['ende']) {
                continue;
            }
            $schon = $anlage['gebucht'][$jahr_id] ?? null;
            // Ein Nachlass senkt die Kosten in dem Jahr, in dem er gebucht ist.
            $weniger = array_sum(array_map(fn (array $eine): int => $eine[0] <= $eines['ende'] ? $eine[1] : 0, $minderungen[$id] ?? [])) - $gemindert;
            $gemindert += $weniger;
            $anlage['kosten'] -= $weniger;
            $wert -= $weniger;
            [$betrag, $rest] = $schon ? [$schon['betrag'] - $schon['rest'], $schon['rest']] : abschreibung_berechnen($anlage, $eines, $wert);
            if ($jahr_id === $jahr['id']) {
                $neu = $anlage['datum'] >= $jahr['beginn'];
                if ($neu || $wert || $weniger || $schon) {
                    $liste[$id] = ['anlage' => $anlage, 'anfang' => $neu ? 0 : $wert + $weniger, 'zugang' => $neu ? $wert : -$weniger, 'abschreibung' => $betrag, 'abgang' => $rest, 'ende' => $wert - $betrag - $rest,
                        'buchung' => $schon['buchung'] ?? null, 'fest' => $schon['fest'] ?? false, 'fehlt' => !$schon && $betrag + $rest > 0];
                }
                break;
            }
            $wert -= $betrag + $rest;
        }
    }
    return $liste;
}

/* ---------- Speichern ---------- */

/** Prüft eine Anschaffung aus dem Formular. $kauf: ['konto', 'buchung', 'betrag'] aus anlagen_fehlend() oder null. Gibt [Werte, Fehlertexte] zurück. */
function anlage_pruefen(int $firma, array $eingaben, ?array $anlage, ?array $kauf): array
{
    [$werte, $fehler] = felder_pruefen([
        'name' => ['Name', 'text', 'pflicht' => true, 'max' => 120],
        'datum' => ['Gekauft am', 'datum', 'pflicht' => true],
        'methode' => ['Abschreibung', 'auswahl', 'pflicht' => true, 'optionen' => array_keys(ANLAGE_METHODEN)],
        'jahre' => ['Nutzungsdauer', 'text', 'muster' => ['/^(?=.*[1-9])\d{1,2}(,\d)?$/D', 'Bitte eine Zahl wie 3 oder 6,5 eingeben.']],
        'satz' => ['Satz', 'text', 'muster' => ['/^\d{1,2}(,\d{1,2})?$/D', 'Bitte eine Zahl wie 30 oder 22,5 eingeben.']],
    ], $eingaben);
    $konto = buchkonto_laden($firma, $kauf['konto'] ?? (int) ($eingaben['konto'] ?? 0));
    if (($konto['rolle'] ?? '') !== 'anlage') {
        $fehler['konto'] = 'Bitte ein Konto auswählen.';
    }
    $betrag = fn (string $feld): ?int => trim($eingaben[$feld] ?? '') === '' ? 0 : buchbetrag($eingaben[$feld]);
    $werte += ['konto' => $konto['id'] ?? 0, 'buchung' => $kauf['buchung'] ?? $anlage['buchung'] ?? null, 'kosten' => $betrag('kosten'), 'vorher' => $betrag('vorher')];
    $jahre = array_reverse(buchjahre($firma), true);
    $erstes = reset($jahre);
    $methode = isset($fehler['methode']) ? '' : $werte['methode'];
    $tag = isset($fehler['datum']) ? '' : $werte['datum'];
    if (!$werte['kosten']) {
        $fehler['kosten'] = 'Bitte einen Betrag über null eingeben.';
    } elseif ($kauf && $werte['kosten'] > $kauf['betrag']) {
        $fehler['kosten'] = 'Bei diesem Kauf sind noch ' . betrag_text($kauf['betrag']) . ' € frei.';
    }
    if ($tag > date('Y-m-d')) {
        $fehler['datum'] = 'Dieser Tag liegt in der Zukunft.';
    }
    $alt = $tag !== '' && $tag < $erstes['beginn'];
    if ($werte['vorher'] === null || ($werte['kosten'] && $werte['vorher'] > $werte['kosten'])) {
        $fehler['vorher'] = 'Bitte einen Betrag eingeben, der nicht höher ist als der Kaufpreis.';
    } elseif ($werte['vorher'] && !$alt) {
        $fehler['vorher'] = 'Das geht nur bei einem Kauf vor dem ' . tag_text($erstes['beginn']) . '.';
    }
    $werte['ab'] = $erstes['beginn'];
    $jahr = $tag === '' ? null : (current(array_filter($jahre, fn (array $jahr): bool => $jahr['beginn'] <= $tag && $tag <= $jahr['ende'])) ?: null);
    if ($tag !== '' && !$alt && !$jahr) {
        $fehler['datum'] ??= 'Für diesen Tag gibt es kein Geschäftsjahr.';
    }
    [$ganz, $rest] = explode(',', $werte['jahre'] . ',0');
    $werte['monate'] = in_array($methode, ['linear', 'degressiv'], true) && !isset($fehler['jahre']) ? (int) round(((int) $ganz + (int) $rest / 10) * 12) : 0;
    if (in_array($methode, ['linear', 'degressiv'], true) && !$werte['monate']) {
        $fehler['jahre'] ??= 'Bitte eingeben, wie viele Jahre du es voraussichtlich nutzt.';
    }
    [$ganz, $rest] = explode(',', $werte['satz'] . ',0');
    $satz = $methode === 'degressiv' && !isset($fehler['satz']) ? (int) $ganz * 100 + (int) str_pad($rest, 2, '0') : 0;
    $beweglich = !in_array($konto['feld'] ?? '', ['131', '136'], true);
    if ($methode === 'degressiv' && $werte['monate'] && !isset($fehler['satz'])) {
        // Höchstens das Dreifache der gleichmäßigen Abschreibung.
        $hoechstens = min(ANLAGE_DEGRESSIV[2], intdiv(3 * 120000, $werte['monate']));
        $satz = $satz ?: $hoechstens;
        if ($satz > $hoechstens) {
            $fehler['satz'] = 'Bei dieser Nutzungsdauer sind höchstens ' . satz_text($hoechstens) . ' erlaubt.';
        }
    }
    $werte['satz'] = $satz;
    if (!$beweglich && in_array($methode, ['sofort', 'sammel', 'degressiv'], true)) {
        $fehler['methode'] = 'Das geht nur bei beweglichen Dingen. Für Software gibt es „' . ANLAGE_METHODEN['digital'][0] . '“.';
    } elseif ($methode === 'digital' && ($konto['feld'] ?? '') === '136') {
        $fehler['methode'] = 'Das geht nur bei Computern und Software.';
    } elseif ($methode === 'degressiv' && $tag !== '' && ($tag < ANLAGE_DEGRESSIV[0] || $tag > ANLAGE_DEGRESSIV[1])) {
        $fehler['methode'] = 'Das ist nur für Käufe vom ' . tag_text(ANLAGE_DEGRESSIV[0]) . ' bis ' . tag_text(ANLAGE_DEGRESSIV[1]) . ' erlaubt.';
    } elseif ($methode === 'sofort' && $werte['kosten'] > ANLAGE_SOFORT_CENT && (buchmonat_zum_tag($firma, $tag)['umsatzsteuer'] ?? '') !== 'klein') {
        $fehler['methode'] = 'Sofort ganz geht nur bis ' . betrag_text(ANLAGE_SOFORT_CENT) . ' € ohne Vorsteuer.';
    } elseif ($methode === 'sofort' && $werte['kosten'] > ANLAGE_SOFORT_CENT * 119 / 100) {
        // Kleinunternehmer buchen den Preis mit Steuer, die Grenze gilt aber ohne.
        $fehler['methode'] = 'Sofort ganz geht nur bis 800,00 € ohne Steuer, mit 19 % Steuer sind das 952,00 €.';
    } elseif ($methode === 'sammel' && $werte['kosten'] && ($werte['kosten'] < ANLAGE_SAMMEL_CENT[0] || $werte['kosten'] > ANLAGE_SAMMEL_CENT[1])) {
        $fehler['methode'] = 'Ein Sammelposten geht nur über 250,00 € bis 1.000,00 €.';
    }
    if ($jahr && !isset($fehler['methode']) && $beweglich && $werte['kosten'] >= ANLAGE_SAMMEL_CENT[0] && $werte['kosten'] <= ANLAGE_SAMMEL_CENT[1]) {
        // Sammelposten oder nicht gilt für alle Käufe eines Jahrs in dieser Spanne.
        foreach (anlagen($firma) as $id => $andere) {
            if ($id !== ($anlage['id'] ?? 0) && $andere['datum'] >= $jahr['beginn'] && $andere['datum'] <= $jahr['ende'] && !in_array($andere['feld'], ['131', '136'], true) && $andere['methode'] !== 'digital' && $methode !== 'digital'
                && $andere['kosten'] >= ANLAGE_SAMMEL_CENT[0] && $andere['kosten'] <= ANLAGE_SAMMEL_CENT[1] && ($andere['methode'] === 'sammel') !== ($methode === 'sammel')) {
                $fehler['methode'] = 'Für „' . $andere['name'] . '“ aus demselben Jahr gilt ' . ($andere['methode'] === 'sammel' ? 'ein Sammelposten. Das muss dann für alle Käufe zwischen 250 € und 1.000 € gelten.' : 'kein Sammelposten. Das geht nur für alle Käufe zwischen 250 € und 1.000 € oder keinen.');
                break;
            }
        }
    }
    unset($werte['jahre']);
    return [$werte, $fehler];
}

function anlage_speichern(int $firma, ?array $anlage, array $werte): int
{
    return transaktion(buch_db(), function () use ($firma, $anlage, $werte): int {
        if ($anlage && anlage_gebucht($anlage['id'])) {
            throw new BuchungFehler('Dafür ist schon eine Abschreibung gebucht. Verwirf oder storniere sie zuerst.');
        }
        $spalten = array_keys($werte);
        if ($anlage) {
            buch_abfrage('UPDATE anlagen SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ? AND firma = ?', [...array_values($werte), $anlage['id'], $firma]);
        } else {
            buch_abfrage('INSERT INTO anlagen (firma, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')', [$firma, ...array_values($werte)]);
        }
        $id = $anlage['id'] ?? (int) buch_db()->lastInsertId();
        $alt = $anlage ? array_intersect_key($anlage, $werte) : [];
        if ($alt != $werte) {
            verlauf_schreiben($firma, $anlage ? 'Anschaffung geändert' : 'Anschaffung angelegt', 'Anschaffung ' . $id, array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        }
        return $id;
    });
}

/** Gibt es gültige Buchungen dazu, auch Entwürfe? Mit $ab nur solche aus Geschäftsjahren, die an diesem Tag oder später enden. */
function anlage_gebucht(int $id, string $ab = ''): bool
{
    return (bool) buch_abfrage('SELECT EXISTS (SELECT 1 FROM ' . ANLAGE_BUCHUNGEN . ' AND anlage = ? AND (SELECT ende FROM jahre WHERE jahre.id = abschreibungen.jahr) >= ?)', [$id, $ab])->fetchColumn();
}

function anlage_loeschen(int $firma, array $anlage): void
{
    transaktion(buch_db(), function () use ($firma, $anlage): void {
        if (buch_abfrage('SELECT EXISTS (SELECT 1 FROM abschreibungen WHERE anlage = ?)', [$anlage['id']])->fetchColumn()) {
            throw new BuchungFehler('Dafür gibt es schon eine Abschreibung. Die Anschaffung bleibt deshalb in der Liste.');
        }
        buch_abfrage('DELETE FROM anlagen WHERE id = ? AND firma = ?', [$anlage['id'], $firma]);
        verlauf_schreiben($firma, 'Anschaffung gelöscht', 'Anschaffung ' . $anlage['id'], array_intersect_key($anlage, ['name' => 1, 'datum' => 1, 'kosten' => 1]));
    });
}

/** Verkauft, weggegeben oder kaputt. $tag leer nimmt es zurück. */
function anlage_abgang(int $firma, array $anlage, string $tag): void
{
    transaktion(buch_db(), function () use ($firma, $anlage, $tag): void {
        $jahr = $tag === '' ? null : buchmonat_zum_tag($firma, $tag);
        if ($tag !== '' && ($tag < $anlage['datum'] || $tag > date('Y-m-d') || !$jahr)) {
            throw new BuchungFehler('Bitte einen Tag zwischen Kauf und heute eingeben, für den es ein Geschäftsjahr gibt.');
        }
        $frueher = min(array_filter([$tag, $anlage['abgang']]) ?: ['']);
        // Beim Sammelposten ändert ein Abgang nichts an der Abschreibung.
        if ($anlage['methode'] !== 'sammel' && $frueher !== '' && anlage_gebucht($anlage['id'], $frueher)) {
            throw new BuchungFehler('Für dieses Geschäftsjahr ist die Abschreibung schon gebucht. Verwirf oder storniere sie zuerst.');
        }
        buch_abfrage('UPDATE anlagen SET abgang = ? WHERE id = ? AND firma = ?', [$tag, $anlage['id'], $firma]);
        verlauf_schreiben($firma, $tag === '' ? 'Abgang zurückgenommen' : 'Abgang eingetragen', 'Anschaffung ' . $anlage['id'], $anlage['abgang'] === '' ? [] : ['abgang' => $anlage['abgang']], $tag === '' ? [] : ['abgang' => $tag]);
    });
}

/* ---------- Buchen ---------- */

/** Das Konto, auf das eine Abschreibung kommt. */
function abschreibungskonto(array $konten, string $feld): array
{
    foreach ($konten as $konto) {
        if ($konto['art'] === 'aufwand' && $konto['feld'] === $feld && $konto['aktiv']) {
            return $konto;
        }
    }
    throw new BuchungFehler('Im Kontenplan fehlt ein Konto für „' . EUER_FELDER[$feld][2] . '“. Lege eins an und wähle dort diese Zeile der EÜR.');
}

/** Legt für alles, was in einem Geschäftsjahr noch fehlt, Entwürfe an. Gibt ihre Anzahl zurück. */
function abschreibungen_anlegen(int $firma, array $jahr): int
{
    foreach (buchjahre($firma) as $id => $frueher) {
        if ($frueher['beginn'] < $jahr['beginn'] && array_filter(anlagen_jahr($firma, $frueher), fn (array $eintrag): bool => $eintrag['fehlt'])) {
            throw new BuchungFehler('Für ' . buchjahr_name($frueher) . ' fehlen noch Abschreibungen. Lege zuerst die an.');
        }
    }
    $konten = buchkonten($firma);
    $anzahl = 0;
    foreach (anlagen_jahr($firma, $jahr) as $id => $eintrag) {
        if (!$eintrag['fehlt']) {
            continue;
        }
        $anlage = $eintrag['anlage'];
        $feld = ['sofort' => '132', 'sammel' => '137'][$anlage['methode']] ?? ($anlage['feld'] ?: '130');
        $zeile = fn (int $konto, int $soll, int $haben): array => ['konto' => $konto, 'soll' => $soll, 'haben' => $haben, 'steuer' => 0, 'text' => ''];
        $zeilen = array_merge($eintrag['abschreibung'] ? [$zeile(abschreibungskonto($konten, $feld)['id'], $eintrag['abschreibung'], 0)] : [], $eintrag['abgang'] ? [$zeile(abschreibungskonto($konten, '135')['id'], $eintrag['abgang'], 0)] : []);
        $zeilen[] = $zeile($anlage['konto'], 0, $eintrag['abschreibung'] + $eintrag['abgang']);
        $tag = $eintrag['abgang'] || ($anlage['methode'] !== 'sammel' && $anlage['abgang'] !== '' && $anlage['abgang'] <= $jahr['ende']) ? $anlage['abgang'] : $jahr['ende'];
        // Nach einem Storno entsteht eine neue Buchung mit eigener Kennung.
        $runde = (int) buch_abfrage('SELECT COUNT(*) FROM abschreibungen WHERE anlage = ? AND jahr = ?', [$id, $jahr['id']])->fetchColumn();
        [$buchung, $fehler] = buchung_speichern($firma, null, ['art' => 'fach', 'datum' => $tag, 'belegdatum' => $tag, 'belegnummer' => '', 'zeilen' => $zeilen,
            'text' => mb_substr(($eintrag['abgang'] ? 'Abschreibung und Abgang: ' : 'Abschreibung: ') . $anlage['name'], 0, 200)], 'abschreibung-' . $id . '-' . $jahr['id'] . '-' . $runde);
        if ($fehler) {
            throw new BuchungFehler(reset($fehler));
        }
        buch_abfrage('INSERT OR IGNORE INTO abschreibungen (buchung, anlage, jahr) VALUES (?, ?, ?)', [$buchung, $id, $jahr['id']]);
        $anzahl++;
    }
    return $anzahl;
}
