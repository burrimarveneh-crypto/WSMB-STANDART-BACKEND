<?php
declare(strict_types=1);

/*
 * Doppelte Buchführung. Jede Buchung entsteht nur hier: Erst ein Entwurf (buchung_speichern), dann fest (buchung_festschreiben).
 * Eine feste Buchung ändert niemand mehr, auch die Datenbank lehnt es ab. Berichtigt wird mit buchung_stornieren().
 * Andere Teile des Backends schreiben nie selbst in diese Tabellen.
 */

/** Meldung für den Benutzer. Der Text enthält keine persönlichen Daten. */
class BuchungFehler extends RuntimeException
{
}

const BUCHUNGSARTEN = ['ausgabe' => 'Ausgabe', 'einnahme' => 'Einnahme', 'umbuchung' => 'Umbuchung', 'fach' => 'Fachansicht'];
/** Zahlung, Skonto oder Gutschrift zu einem offenen Posten. Hat ein eigenes Formular, siehe posten.php. */
const BUCHUNGSART_ZAHLUNG = 'zahlung';
const GEWINN_ARTEN = ['euer' => 'Einnahmenüberschussrechnung (EÜR)', 'bilanz' => 'Bilanz'];
const UMSATZSTEUER_ARTEN = ['normal' => 'Mit Umsatzsteuer', 'klein' => 'Kleinunternehmer, ohne Umsatzsteuer'];
const VERSTEUERUNG_ARTEN = ['ist' => 'Istversteuerung: Steuer wird fällig, wenn der Kunde bezahlt', 'soll' => 'Sollversteuerung: Steuer wird mit der Rechnung fällig'];
const BUCHUNG_MAX_ZEILEN = 200;
const BUCHUNG_MAX_CENT = 99999999999;

/* ---------- Beträge ---------- */

/** „1.234,50“, „1234,5“ oder „1234.50“ in Cent, ohne Kommazahlen zu benutzen. null, wenn es kein Betrag ist. */
function buchbetrag(string $text): ?int
{
    $text = trim(str_replace(['€', ' ', "\u{a0}"], '', $text));
    if (!preg_match('/^(\d{1,3}(?:\.\d{3})+|\d{1,9})(?:,(\d{1,2}))?$/D', $text, $teile) && !preg_match('/^(\d{1,9})\.(\d{1,2})$/D', $text, $teile)) {
        return null;
    }
    $cent = (int) str_replace('.', '', $teile[1]) * 100 + (int) str_pad($teile[2] ?? '', 2, '0');
    return $cent <= BUCHUNG_MAX_CENT ? $cent : null;
}

/** Steuer, die in einem Bruttobetrag steckt, kaufmännisch gerundet. */
function steuer_im_brutto(int $brutto, int $satz): int
{
    return intdiv(2 * $brutto * $satz + 10000 + $satz, 2 * (10000 + $satz));
}

/** Steuer, die auf einen Nettobetrag kommt, kaufmännisch gerundet. */
function steuer_auf_netto(int $netto, int $satz): int
{
    return intdiv(2 * $netto * $satz + 10000, 20000);
}

/* ---------- Verlauf ---------- */

/** Wer gerade bucht. Mit $fuer gilt ab dann dieser Name, '' stellt wieder auf den angemeldeten Benutzer um. */
function buch_wer(?string $fuer = null): string
{
    static $name = '';
    $name = $fuer ?? $name;
    return $name !== '' ? $name : ((function_exists('benutzer') ? benutzer()['email'] ?? null : null) ?? 'Unbekannt');
}

/** Hält eine Änderung für immer fest. Jeder Eintrag enthält die Prüfsumme des Eintrags davor. */
function verlauf_schreiben(int $firma, string $aktion, string $was, array $alt = [], array $neu = [], string $wer = ''): void
{
    $eintrag = ['firma' => $firma, 'zeit' => time(), 'wer' => $wer !== '' ? $wer : buch_wer(), 'aktion' => $aktion, 'was' => $was,
        'alt' => $alt ? buch_json($alt) : '', 'neu' => $neu ? buch_json($neu) : '',
        'vorher' => (string) buch_abfrage('SELECT pruefsumme FROM verlauf ORDER BY id DESC LIMIT 1')->fetchColumn()];
    $eintrag['pruefsumme'] = hash('sha256', buch_json($eintrag));
    buch_abfrage('INSERT INTO verlauf (' . implode(', ', array_keys($eintrag)) . ') VALUES (?' . str_repeat(', ?', count($eintrag) - 1) . ')', array_values($eintrag));
}

function buch_json(array $werte): string
{
    return json_encode($werte, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/* ---------- Firmen, Geschäftsjahre und Monate ---------- */

/** [id => Firma] nach Name. */
function buchfirmen(): array
{
    return array_column(buch_abfrage('SELECT * FROM firmen ORDER BY name')->fetchAll(), null, 'id');
}

/** Legt eine Firma mit dem ersten Geschäftsjahr an. $kontenplan: mit dem einfachen Kontenplan oder leer. */
function firma_anlegen(string $name, array $jahr, bool $kontenplan): int
{
    return transaktion(buch_db(), function () use ($name, $jahr, $kontenplan): int {
        buch_abfrage('INSERT INTO firmen (name, angelegt_am) VALUES (?, ?)', [$name, time()]);
        $firma = (int) buch_db()->lastInsertId();
        verlauf_schreiben($firma, 'Firma angelegt', 'Firma', [], ['name' => $name, 'kontenplan' => $kontenplan ? 'einfach' : 'leer']);
        if ($kontenplan) {
            kontenplan_anlegen($firma);
        }
        jahr_eintragen($firma, $jahr);
        return $firma;
    });
}

/** Löschen geht nur, solange nichts fest gebucht ist. Der Verlauf bleibt. */
function firma_loeschen(int $firma): void
{
    transaktion(buch_db(), function () use ($firma): void {
        if (buch_abfrage("SELECT EXISTS (SELECT 1 FROM buchungen WHERE firma = ? AND status = 'fest')", [$firma])->fetchColumn()) {
            throw new BuchungFehler('Für diese Firma gibt es feste Buchungen. Sie muss aufbewahrt werden.');
        }
        verlauf_schreiben($firma, 'Firma gelöscht', 'Firma', ['name' => buchfirmen()[$firma]['name']]);
        $ablagen = buch_abfrage('SELECT ablage FROM belege WHERE firma = ?', [$firma])->fetchAll(PDO::FETCH_COLUMN);
        foreach (['belegzuordnung', 'umsatzbuchungen', 'ausgleich', 'zeilen'] as $tabelle) {
            buch_abfrage('DELETE FROM ' . $tabelle . ' WHERE buchung IN (SELECT id FROM buchungen WHERE firma = ?)', [$firma]);
        }
        foreach (['posten', 'uebernommen', 'uebernahmen', 'belege', 'lieferanten', 'bankregeln', 'steuerbuero'] as $tabelle) {
            buch_abfrage('DELETE FROM ' . $tabelle . ' WHERE firma = ?', [$firma]);
        }
        buch_abfrage('DELETE FROM buchungen WHERE firma = ?', [$firma]);
        buch_abfrage('DELETE FROM bankstaende WHERE konto IN (SELECT id FROM konten WHERE firma = ?)', [$firma]);
        buch_abfrage('DELETE FROM monate WHERE jahr IN (SELECT id FROM jahre WHERE firma = ?)', [$firma]);
        foreach (['umsaetze WHERE firma', 'bankdateien WHERE firma', 'bankkonten WHERE firma', 'jahre WHERE firma', 'steuerschluessel WHERE firma', 'konten WHERE firma', 'firmen WHERE id'] as $tabelle) {
            buch_abfrage('DELETE FROM ' . $tabelle . ' = ?', [$firma]);
        }
        array_map(beleg_weglegen(...), $ablagen);
    });
}

/** Alle Geschäftsjahre einer Firma, das neueste zuerst: [id => Jahr]. */
function buchjahre(int $firma): array
{
    return array_column(buch_abfrage('SELECT * FROM jahre WHERE firma = ? ORDER BY beginn DESC', [$firma])->fetchAll(), null, 'id');
}

/** „2026“ oder bei einem abweichenden Geschäftsjahr „07.2026 bis 06.2027“. */
function buchjahr_name(array $jahr): string
{
    return substr($jahr['beginn'], 5) === '01-01' && substr($jahr['ende'], 5) === '12-31' ? substr($jahr['beginn'], 0, 4)
        : date('m.Y', strtotime($jahr['beginn'])) . ' bis ' . date('m.Y', strtotime($jahr['ende']));
}

/** Prüft Anfang und Ende. Gibt einen Fehlertext oder null zurück. */
function jahr_problem(string $beginn, string $ende): ?string
{
    return match (true) {
        $ende <= $beginn => 'Das Ende liegt vor dem Anfang.',
        $ende !== date('Y-m-t', strtotime($ende)) => 'Ein Geschäftsjahr endet am letzten Tag eines Monats.',
        $ende >= date('Y-m-01', strtotime(substr($beginn, 0, 8) . '01 +12 months')) => 'Ein Geschäftsjahr hat höchstens zwölf Monate.',
        default => null,
    };
}

/** Schreibt ein Geschäftsjahr mit seinen Monaten. Läuft in einer Transaktion. */
function jahr_eintragen(int $firma, array $jahr): void
{
    if (jahr_problem($jahr['beginn'], $jahr['ende']) !== null) {
        throw new InvalidArgumentException('Das Geschäftsjahr ist ungültig.');
    }
    buch_abfrage('INSERT INTO jahre (firma, beginn, ende, gewinn, umsatzsteuer, versteuerung) VALUES (?, ?, ?, ?, ?, ?)', [$firma, $jahr['beginn'], $jahr['ende'], $jahr['gewinn'], $jahr['umsatzsteuer'], $jahr['versteuerung']]);
    $id = (int) buch_db()->lastInsertId();
    for ($tag = $jahr['beginn']; $tag <= $jahr['ende']; $tag = date('Y-m-01', strtotime(substr($tag, 0, 8) . '01 +1 month'))) {
        buch_abfrage('INSERT INTO monate (jahr, beginn, ende) VALUES (?, ?, ?)', [$id, $tag, date('Y-m-t', strtotime($tag))]);
    }
    verlauf_schreiben($firma, 'Geschäftsjahr angelegt', 'Geschäftsjahr ' . buchjahr_name($jahr), [], $jahr);
}

/** Hängt das nächste Geschäftsjahr an, mit denselben Angaben und zwölf Monaten. */
function naechstes_jahr_anlegen(int $firma): void
{
    transaktion(buch_db(), function () use ($firma): void {
        $letztes = current(buchjahre($firma));
        $beginn = date('Y-m-d', strtotime($letztes['ende'] . ' +1 day'));
        jahr_eintragen($firma, ['beginn' => $beginn, 'ende' => date('Y-m-t', strtotime($beginn . ' +11 months'))] + array_intersect_key($letztes, ['gewinn' => 1, 'umsatzsteuer' => 1, 'versteuerung' => 1]));
    });
}

/**
 * Ab welchem Tag sich die Umsatzsteuer eines Geschäftsjahrs noch ändern lässt, oder null. Gesperrte Monate und solche mit gültigen festen
 * Buchungen zählen nicht: Ihre Werte sind vielleicht schon gemeldet und würden sich sonst nachträglich ändern.
 */
function jahr_steuer_frei_ab(array $jahr): ?string
{
    $letzter = buch_abfrage("SELECT MAX(ende) FROM monate WHERE jahr = ? AND (gesperrt = 1 OR EXISTS (SELECT 1 FROM buchungen AS b WHERE b.monat = monate.id AND b.status = 'fest'
        AND NOT EXISTS (SELECT 1 FROM buchungen AS p WHERE (p.storno_zu = b.id OR p.id = b.storno_zu) AND p.monat = b.monat)))", [$jahr['id']])->fetchColumn();
    return match (true) {
        $letzter === null => $jahr['beginn'],
        $letzter >= $jahr['ende'] => null,
        default => tage_weiter($letzter, 1),
    };
}

/** Gelten in diesem Geschäftsjahr verschiedene Regeln für die Umsatzsteuer, weil sie mittendrin gewechselt haben? */
function jahr_steuer_gemischt(array $jahr): bool
{
    return (bool) buch_abfrage("SELECT EXISTS (SELECT 1 FROM monate JOIN jahre ON jahre.id = monate.jahr WHERE jahre.id = ?
        AND (monate.umsatzsteuer NOT IN ('', jahre.umsatzsteuer) OR monate.versteuerung NOT IN ('', jahre.versteuerung)))", [$jahr['id']])->fetchColumn();
}

/** Ändert, wie das Finanzamt rechnet. Die Umsatzsteuer gilt ab dem Monat, der an $ab beginnt (leer: ab dem ersten), die Monate davor behalten ihre Angabe. */
function jahr_aendern(int $firma, array $jahr, array $werte, string $ab = ''): void
{
    transaktion(buch_db(), function () use ($firma, $jahr, $werte, $ab): void {
        $alt = array_intersect_key($jahr, $werte);
        if ($alt == $werte) {
            return;
        }
        jahr_offen_verlangen($jahr);
        if ($alt['umsatzsteuer'] !== $werte['umsatzsteuer'] || $alt['versteuerung'] !== $werte['versteuerung']) {
            $ab = $ab ?: $jahr['beginn'];
            $frei = jahr_steuer_frei_ab($jahr);
            if ($frei === null || $ab < $frei) {
                throw new BuchungFehler('In diesem Zeitraum ist schon fest gebucht oder ein Monat gesperrt. Die Umsatzsteuer lässt sich ' . ($frei === null ? 'erst im nächsten Geschäftsjahr' : 'erst ab ' . tag_text($frei)) . ' ändern.');
            }
            buch_abfrage("UPDATE monate SET umsatzsteuer = ?, versteuerung = ? WHERE jahr = ? AND beginn < ? AND umsatzsteuer = ''", [$alt['umsatzsteuer'], $alt['versteuerung'], $jahr['id'], $ab]);
            buch_abfrage("UPDATE monate SET umsatzsteuer = '', versteuerung = '' WHERE jahr = ? AND beginn >= ?", [$jahr['id'], $ab]);
            $werte['ab'] = $ab;
        }
        buch_abfrage('UPDATE jahre SET gewinn = ?, umsatzsteuer = ?, versteuerung = ? WHERE id = ? AND firma = ?', [$werte['gewinn'], $werte['umsatzsteuer'], $werte['versteuerung'], $jahr['id'], $firma]);
        verlauf_schreiben($firma, 'Steuereinstellung geändert', 'Geschäftsjahr ' . buchjahr_name($jahr), array_diff_assoc($alt, $werte), array_diff_assoc($werte, $alt));
        // Entwürfe zeigen sonst noch die alte Steuer.
        foreach (buch_abfrage("SELECT id, eingabe FROM buchungen WHERE jahr = ? AND status = 'entwurf' AND datum >= ?", [$jahr['id'], $werte['ab'] ?? $jahr['ende']])->fetchAll() as $entwurf) {
            [$zeilen, $fehler] = buchung_berechnen($firma, json_decode($entwurf['eingabe'], true, 16, JSON_THROW_ON_ERROR), $entwurf['id']);
            if (!$fehler) {
                zeilen_schreiben($entwurf['id'], $zeilen);
            }
        }
    });
}

/** Alle Monate einer Firma in zeitlicher Reihenfolge, mit der Zahl der Entwürfe: [id => Monat]. */
function buchmonate(int $firma): array
{
    return array_column(buch_abfrage("SELECT monate.*, (SELECT COUNT(*) FROM buchungen WHERE monat = monate.id AND status = 'entwurf') AS entwuerfe
        FROM monate JOIN jahre ON jahre.id = monate.jahr WHERE firma = ? ORDER BY monate.beginn", [$firma])->fetchAll(), null, 'id');
}

function buchmonat_name(array $monat): string
{
    return ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) substr($monat['beginn'], 5, 2) - 1] . ' ' . substr($monat['beginn'], 0, 4);
}

/** Was in einem Monat gilt, für Abfragen über monate und jahre. */
const MONAT_STEUER = "COALESCE(NULLIF(monate.umsatzsteuer, ''), jahre.umsatzsteuer) AS umsatzsteuer, COALESCE(NULLIF(monate.versteuerung, ''), jahre.versteuerung) AS versteuerung";

/** Der Monat zu einem Tag, zusammen mit den Angaben zur Steuer, die in ihm gelten. null, wenn es dafür kein Geschäftsjahr gibt. */
function buchmonat_zum_tag(int $firma, string $tag): ?array
{
    return buch_abfrage('SELECT monate.id, monate.jahr, monate.beginn, monate.ende, gesperrt, gewinn, ' . MONAT_STEUER . ' FROM monate JOIN jahre ON jahre.id = monate.jahr WHERE firma = ? AND ? BETWEEN monate.beginn AND monate.ende', [$firma, $tag])->fetch() ?: null;
}

/** Der nächste Monat, der sich sperren lässt, oder null. Gesperrt wird immer der Reihe nach. */
function naechster_monat(array $monate): ?array
{
    foreach ($monate as $monat) {
        if (!$monat['gesperrt']) {
            return $monat;
        }
    }
    return null;
}

function monat_sperren(int $firma, int $id): void
{
    transaktion(buch_db(), function () use ($firma, $id): void {
        $monat = naechster_monat(buchmonate($firma));
        if (!$monat || $monat['id'] !== $id) {
            throw new BuchungFehler('Monate werden der Reihe nach gesperrt.');
        }
        if ($monat['ende'] >= date('Y-m-d')) {
            throw new BuchungFehler('Dieser Monat ist noch nicht vorbei.');
        }
        if ($monat['entwuerfe']) {
            throw new BuchungFehler('In diesem Monat gibt es noch Entwürfe. Schreibe sie zuerst fest oder verwirf sie.');
        }
        buch_abfrage('UPDATE monate SET gesperrt = 1 WHERE id = ?', [$id]);
        verlauf_schreiben($firma, 'Monat gesperrt', buchmonat_name($monat), [], ['letzte Prüfsumme' => letzte_pruefsumme($firma)]);
    });
}

/** Öffnet den zuletzt gesperrten Monat wieder. */
function monat_oeffnen(int $firma, int $id, string $grund): void
{
    transaktion(buch_db(), function () use ($firma, $id, $grund): void {
        $gesperrt = array_filter(buchmonate($firma), fn (array $monat): bool => (bool) $monat['gesperrt']);
        $monat = end($gesperrt);
        if (!$monat || $monat['id'] !== $id) {
            throw new BuchungFehler('Öffnen lässt sich nur der zuletzt gesperrte Monat.');
        }
        jahr_offen_verlangen(buchjahre($firma)[$monat['jahr']]);
        buch_abfrage('UPDATE monate SET gesperrt = 0 WHERE id = ?', [$id]);
        verlauf_schreiben($firma, 'Monat wieder geöffnet', buchmonat_name($monat), [], ['Grund' => $grund]);
    });
}

/* ---------- Eingabe prüfen und Zeilen berechnen ---------- */

/**
 * Macht aus einer Eingabe die Buchungszeilen. Gibt [Zeilen, Fehlertexte nach Feld, Monat] zurück.
 *
 * $eingabe: art, datum, belegdatum, belegnummer, text und je nach art
 * - ausgabe, einnahme: konto, geldkonto, betrag (Cent), steuer (id des Schlüssels oder 0)
 * - umbuchung: von, nach, betrag
 * - fach: zeilen, jede mit konto, soll, haben, steuer, text
 * - zahlung: siehe zahlung_berechnen() in posten.php
 * Freiwillig dazu: name, lieferant oder kunde und faellig für die Liste der offenen Rechnungen.
 *
 * Der Betrag einer Zeile mit Steuerschlüssel ist immer der Betrag auf der Rechnung. Das Backend rechnet daraus Netto und Steuer.
 * $id: die Buchung selbst, wenn es sie schon gibt. $fest: Sie wird gerade festgeschrieben, dann zählen andere Entwürfe nicht mit.
 */
function buchung_berechnen(int $firma, array $eingabe, ?int $id = null, bool $fest = false): array
{
    $fehler = [];
    $monat = buchmonat_zum_tag($firma, $eingabe['datum']);
    if (!$monat) {
        $fehler['datum'] = 'Für dieses Datum gibt es kein Geschäftsjahr.';
    } elseif ($monat['gesperrt']) {
        $fehler['datum'] = 'Der Monat ' . buchmonat_name($monat) . ' ist gesperrt.';
    }
    if ($eingabe['art'] === BUCHUNGSART_ZAHLUNG) {
        [$zeilen, $weitere] = zahlung_berechnen($firma, $eingabe, $id, $fest);
        return [$zeilen, $fehler + $weitere, $monat];
    }
    $einfach = $eingabe['art'] !== 'fach';
    // Feld im Formular für Konto, Steuer und Betrag jeder Zeile.
    $roh = match ($eingabe['art']) {
        'ausgabe' => [['konto', $eingabe['konto'], $eingabe['betrag'], 0, $eingabe['steuer'], ''], ['geldkonto', $eingabe['geldkonto'], 0, $eingabe['betrag'], 0, '']],
        'einnahme' => [['geldkonto', $eingabe['geldkonto'], $eingabe['betrag'], 0, 0, ''], ['konto', $eingabe['konto'], 0, $eingabe['betrag'], $eingabe['steuer'], '']],
        'umbuchung' => [['nach', $eingabe['nach'], $eingabe['betrag'], 0, 0, ''], ['von', $eingabe['von'], 0, $eingabe['betrag'], 0, '']],
        'fach' => array_map(fn (int $i, array $zeile): array => ['zeile' . $i, $zeile['konto'], $zeile['soll'], $zeile['haben'], $zeile['steuer'], $zeile['text']], array_keys($eingabe['zeilen']), $eingabe['zeilen']),
    };
    $konten = buchkonten($firma);
    $schluessel = steuerschluessel($firma);
    $zeilen = [];
    // Bei Istversteuerung wartet die Umsatzsteuer einer offenen Rechnung auf einem eigenen Konto, bis der Kunde bezahlt.
    $rollen = array_map(fn (array $zeile): string => $konten[$zeile[1]]['rolle'] ?? '', $roh);
    $spaeter = ($monat['versteuerung'] ?? '') === 'ist' && in_array('forderung', $rollen, true);
    $wartekonto = $spaeter ? konto_mit_rolle($konten, 'ust-offen') : null;
    foreach ($roh as [$feld, $konto_id, $soll, $haben, $steuer, $text]) {
        $konto = $konten[$konto_id] ?? null;
        $betrag = $soll + $haben;
        $problem = match (true) {
            !$konto => 'Bitte ein Konto auswählen.',
            !$konto['aktiv'] => 'Das Konto ' . $konto['nummer'] . ' ist abgeschaltet.',
            $soll > 0 && $haben > 0 => 'In einer Zeile steht entweder Soll oder Haben.',
            $betrag <= 0 || $betrag > BUCHUNG_MAX_CENT => 'Bitte einen Betrag über null eingeben.',
            default => null,
        };
        if ($problem !== null) {
            $fehler[$einfach && $konto && $betrag <= 0 ? 'betrag' : $feld] ??= $problem;
            continue;
        }
        $s = $steuer ? ($schluessel[$steuer] ?? null) : null;
        if ($steuer && ($problem = schluessel_problem($s, $konto, $eingabe['datum'], $monat['umsatzsteuer'] ?? 'normal')) !== null) {
            $fehler[$einfach ? 'steuer' : $feld] ??= $problem;
            continue;
        }
        $zeile = fn (array $konto, int $soll, int $haben, int $steuerzeile = 0, int $steuerbetrag = 0): array => [
            'konto' => $konto['id'], 'soll' => $soll, 'haben' => $haben, 'schluessel' => $s['id'] ?? null, 'steuer' => $steuerzeile, 'steuerbetrag' => $steuerbetrag, 'text' => $text,
            'konto_nummer' => $konto['nummer'], 'konto_name' => $konto['name'], 'schluessel_text' => $s ? $s['kennung'] . ' ' . satz_text($s['satz']) : ''];
        // Auf derselben Seite wie der Betrag oder auf der anderen.
        $gleich = fn (array $konto, int $cent, int $steuerzeile = 0, int $steuerbetrag = 0): array => $soll ? $zeile($konto, $cent, 0, $steuerzeile, $steuerbetrag) : $zeile($konto, 0, $cent, $steuerzeile, $steuerbetrag);
        $andere = fn (array $konto, int $cent): array => $soll ? $zeile($konto, 0, $cent, 1) : $zeile($konto, $cent, 0, 1);
        if (!$s || $s['satz'] === 0) {
            $zeilen[] = $gleich($konto, $betrag);
        } elseif (in_array($s['art'], ['eu', 'empfaenger'], true)) {
            $anteil = steuer_auf_netto($betrag, $s['satz']);
            $zeilen[] = $gleich($konto, $betrag, 0, $anteil);
            if ($anteil) {
                // Kleinunternehmer schulden diese Steuer auch, bekommen sie aber nicht zurück. Dann gehört sie zu den Kosten.
                $zeilen[] = $gleich(($monat['umsatzsteuer'] ?? '') === 'klein' ? $konto : $konten[$s['vorsteuerkonto']], $anteil, 1);
                $zeilen[] = $andere($konten[$s['umsatzsteuerkonto']], $anteil);
            }
        } else {
            $anteil = steuer_im_brutto($betrag, $s['satz']);
            $warten = $spaeter && $s['art'] === 'umsatzsteuer';
            if ($warten && (!$wartekonto || array_intersect($rollen, ['geld', 'privat']))) {
                $fehler[$einfach ? 'steuer' : $feld] ??= $wartekonto ? 'Buche den bezahlten und den offenen Teil getrennt. Bei Istversteuerung wird die Steuer zu verschiedenen Zeiten fällig.'
                    : 'Im Kontenplan fehlt ein Konto mit der Verwendung „' . BUCHKONTO_ROLLEN['ust-offen'] . '“.';
                continue;
            }
            $zeilen[] = $gleich($konto, $betrag - $anteil, 0, $anteil);
            if ($anteil) {
                $zeilen[] = $gleich($warten ? $wartekonto : $konten[$s['vorsteuerkonto'] ?? $s['umsatzsteuerkonto']], $anteil, 1);
            }
        }
    }
    if ($einfach && !$fehler && count(array_unique(array_column($roh, 1))) < 2) {
        $fehler[$roh[0][0]] = 'Bitte zwei verschiedene Konten auswählen.';
    }
    if (!$einfach && count($roh) < 2) {
        $fehler['zeilen'] = 'Eine Buchung braucht mindestens zwei Zeilen.';
    } elseif (count($roh) > BUCHUNG_MAX_ZEILEN) {
        $fehler['zeilen'] = 'Eine Buchung hat höchstens ' . BUCHUNG_MAX_ZEILEN . ' Zeilen.';
    }
    if (!$fehler && ($problem = posten_problem($konten, $zeilen, $eingabe['art'])) !== null) {
        $fehler[$eingabe['art'] === 'umbuchung' ? 'von' : 'zeilen'] = $problem;
    }
    return [$zeilen, $fehler, $monat];
}

/** Warum ein Steuerschlüssel hier nicht passt, oder null. */
function schluessel_problem(?array $schluessel, array $konto, string $tag, string $umsatzsteuer): ?string
{
    if (!$schluessel) {
        return 'Diesen Steuerschlüssel gibt es nicht.';
    }
    $einkauf = STEUERARTEN[$schluessel['art']][2];
    return match (true) {
        !schluessel_gilt($schluessel, $tag) => 'Der Steuerschlüssel ' . $schluessel['kennung'] . ' gilt an diesem Tag nicht.',
        $umsatzsteuer === 'klein' && in_array($schluessel['art'], ['vorsteuer', 'umsatzsteuer'], true) => 'Kleinunternehmer buchen ohne Umsatzsteuer und Vorsteuer.',
        !in_array($konto['art'], $einkauf ? ['aufwand', 'aktiv'] : ['ertrag', 'aktiv'], true) || in_array($konto['rolle'], ['geld', 'privat', 'forderung'], true)
            => 'Der Steuerschlüssel ' . $schluessel['kennung'] . ' passt nicht zum Konto ' . $konto['nummer'] . '.',
        default => null,
    };
}

/* ---------- Buchungen ---------- */

const BUCHUNG_SQL = 'SELECT buchungen.*, (SELECT id FROM buchungen AS s WHERE s.storno_zu = buchungen.id) AS storniert_von FROM buchungen';

function buchung_laden(int $firma, int $id): ?array
{
    $buchung = buch_abfrage(BUCHUNG_SQL . ' WHERE firma = ? AND id = ?', [$firma, $id])->fetch();
    if (!$buchung) {
        return null;
    }
    $buchung['eingabe'] = json_decode($buchung['eingabe'], true, 16, JSON_THROW_ON_ERROR);
    $buchung['zeilen'] = buch_abfrage('SELECT * FROM zeilen WHERE buchung = ? ORDER BY position', [$id])->fetchAll();
    return $buchung;
}

/** „Entwurf“, „Fest“, „Storniert“ oder „Storno“. */
function buchung_stand(array $buchung): string
{
    return match (true) {
        $buchung['status'] === 'entwurf' => 'Entwurf',
        $buchung['storno_zu'] !== null => 'Storno',
        $buchung['storniert_von'] !== null => 'Storniert',
        default => 'Fest',
    };
}

function zeilen_schreiben(int $buchung, array $zeilen): void
{
    buch_abfrage('DELETE FROM zeilen WHERE buchung = ?', [$buchung]);
    $anweisung = null;
    foreach ($zeilen as $position => $zeile) {
        $anweisung ??= buch_db()->prepare('INSERT INTO zeilen (buchung, position, ' . implode(', ', array_keys($zeile)) . ') VALUES (?, ?' . str_repeat(', ?', count($zeile)) . ')');
        $anweisung->execute([$buchung, $position + 1, ...array_values($zeile)]);
    }
}

/**
 * Speichert einen Entwurf, neu ($id null) oder geändert. $vorgang kommt aus dem Formular: Kommt derselbe noch einmal, entsteht keine zweite Buchung.
 * Gibt [id, Fehlertexte] zurück. Ein Entwurf darf noch unausgeglichen sein.
 */
function buchung_speichern(int $firma, ?int $id, array $eingabe, string $vorgang): array
{
    return transaktion(buch_db(), function () use ($firma, $id, $eingabe, $vorgang): array {
        $schon = buch_abfrage('SELECT id FROM buchungen WHERE firma = ? AND vorgang = ?', [$firma, $vorgang])->fetchColumn();
        if ($id === null && $schon !== false) {
            return [$schon, []];
        }
        [$zeilen, $fehler, $monat] = buchung_berechnen($firma, $eingabe, $id);
        if ($fehler) {
            return [null, $fehler];
        }
        $werte = [$monat['id'], $monat['jahr'], $eingabe['datum'], $eingabe['belegdatum'], $eingabe['belegnummer'], $eingabe['text'], buch_json($eingabe)];
        if ($id === null) {
            buch_abfrage('INSERT INTO buchungen (monat, jahr, datum, belegdatum, belegnummer, text, eingabe, firma, vorgang, erstellt_von, erstellt_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [...$werte, $firma, $vorgang, buch_wer(), time()]);
            $id = (int) buch_db()->lastInsertId();
            verlauf_schreiben($firma, 'Entwurf angelegt', 'Vorgang ' . $id, [], $eingabe);
        } else {
            $alt = buchung_laden($firma, $id);
            if (!$alt || $alt['status'] !== 'entwurf') {
                throw new BuchungFehler('Dieser Entwurf lässt sich nicht mehr ändern.');
            }
            if ($alt['eingabe'] != $eingabe) {
                buch_abfrage('UPDATE buchungen SET monat = ?, jahr = ?, datum = ?, belegdatum = ?, belegnummer = ?, text = ?, eingabe = ? WHERE id = ?', [...$werte, $id]);
                verlauf_schreiben($firma, 'Entwurf geändert', 'Vorgang ' . $id, $alt['eingabe'], $eingabe);
            }
        }
        zeilen_schreiben($id, $zeilen);
        posten_schreiben($firma, $id, $eingabe, $zeilen);
        return [$id, []];
    });
}

function buchung_verwerfen(int $firma, int $id): void
{
    transaktion(buch_db(), function () use ($firma, $id): void {
        $buchung = buchung_laden($firma, $id);
        if (!$buchung || $buchung['status'] !== 'entwurf') {
            throw new BuchungFehler('Dieser Entwurf lässt sich nicht mehr verwerfen.');
        }
        if (posten_zahlungen($id)) {
            throw new BuchungFehler('Zu dieser Rechnung ist schon eine Zahlung eingetragen. Verwirf zuerst die Zahlung.');
        }
        // Belege kommen zurück in den Eingang.
        foreach (['belegzuordnung', 'ausgleich', 'posten', 'zeilen'] as $tabelle) {
            buch_abfrage('DELETE FROM ' . $tabelle . ' WHERE buchung = ?', [$id]);
        }
        buch_abfrage('DELETE FROM buchungen WHERE id = ?', [$id]);
        verlauf_schreiben($firma, 'Entwurf verworfen', 'Vorgang ' . $id, $buchung['eingabe']);
    });
}

/** Kennung für den Inhalt eines Entwurfs. Daran merkt das Festschreiben, ob ihn seit dem Ansehen jemand geändert hat. */
function entwurf_pruefsumme(array $buchung): string
{
    return hash('sha256', $buchung['id'] . '|' . (is_array($buchung['eingabe']) ? buch_json($buchung['eingabe']) : $buchung['eingabe']));
}

/** Dasselbe für eine ganze Liste von Entwürfen. */
function entwuerfe_pruefsumme(array $entwuerfe): string
{
    return hash('sha256', implode('', array_map(entwurf_pruefsumme(...), $entwuerfe)));
}

/**
 * Was an einem Entwurf auffällt und vor dem Festschreiben eine Bestätigung braucht: [[Text, id einer anderen Buchung oder 0], …].
 * $nummern: rechnungsnummern(), wenn viele Entwürfe geprüft werden.
 */
function buchung_bedenken(int $firma, array $buchung, ?array $nummern = null): array
{
    $gefunden = [];
    if ($doppelt = doppelte_rechnungen($firma, $buchung, $nummern)) {
        $gefunden[] = ['Eine Rechnung mit derselben Belegnummer ist schon eingetragen. Ist sie doppelt?', $doppelt[0]['id']];
    }
    if ($buchung['datum'] > date('Y-m-d')) {
        $gefunden[] = ['Das Datum liegt in der Zukunft: ' . tag_text($buchung['datum']) . '.', 0];
    }
    if (abs(strtotime($buchung['datum'] . ' 12:00') - strtotime($buchung['belegdatum'] . ' 12:00')) > 366 * 86400) {
        $gefunden[] = ['Zwischen dem Datum der Buchung und dem auf dem Beleg liegt mehr als ein Jahr. Auf dem Beleg steht ' . tag_text($buchung['belegdatum']) . '.', 0];
    }
    foreach (belege_zu_buchung($buchung['id']) as $beleg) {
        if (($problem = beleg_empfaenger_problem($firma, $beleg['daten'])) !== null) {
            $gefunden[] = [$problem, 0];
        }
    }
    return $gefunden;
}

/**
 * Schreibt einen Entwurf fest. Ist er es schon, passiert nichts. Vorher wird er noch einmal vollständig berechnet.
 * $gesehen: entwurf_pruefsumme() von dem, was der Benutzer vor sich hatte.
 */
function buchung_festschreiben(int $firma, int $id, ?string $gesehen = null): void
{
    transaktion(buch_db(), function () use ($firma, $id, $gesehen): void {
        $buchung = buchung_laden($firma, $id) ?? throw new BuchungFehler('Diese Buchung gibt es nicht mehr.');
        if ($buchung['status'] === 'fest') {
            return;
        }
        if ($gesehen !== null && !hash_equals(entwurf_pruefsumme($buchung), $gesehen)) {
            throw new BuchungFehler('Dieser Entwurf wurde inzwischen geändert. Sieh ihn dir noch einmal an.');
        }
        [$zeilen, $fehler] = buchung_berechnen($firma, $buchung['eingabe'], $id, true);
        if ($fehler) {
            throw new BuchungFehler(reset($fehler));
        }
        if (array_sum(array_column($zeilen, 'soll')) !== array_sum(array_column($zeilen, 'haben'))) {
            throw new BuchungFehler('Soll und Haben sind nicht gleich. So lässt sich nicht festschreiben.');
        }
        zeilen_schreiben($id, $zeilen);
        posten_schreiben($firma, $id, $buchung['eingabe'], $zeilen);
        buchung_versiegeln($firma, $id);
        verlauf_schreiben($firma, 'Festgeschrieben', 'Vorgang ' . $id, [], array_intersect_key(buchung_laden($firma, $id), ['nummer' => 1, 'pruefsumme' => 1]));
    });
}

/** Vergibt Nummer und Prüfsumme. Läuft in der Transaktion des Aufrufers. */
function buchung_versiegeln(int $firma, int $id): void
{
    $jahr = (int) buch_abfrage('SELECT jahr FROM buchungen WHERE id = ?', [$id])->fetchColumn();
    $buchung = ['nummer' => (int) buch_abfrage('SELECT MAX(nummer) FROM buchungen WHERE jahr = ?', [$jahr])->fetchColumn() + 1,
        'folge' => (int) buch_abfrage('SELECT MAX(folge) FROM buchungen WHERE firma = ?', [$firma])->fetchColumn() + 1,
        'fest_von' => buch_wer(), 'fest_am' => time(), 'vorher' => letzte_pruefsumme($firma)]
        + buch_abfrage('SELECT * FROM buchungen WHERE id = ?', [$id])->fetch();
    $summe = buchung_pruefsumme($buchung, buch_abfrage('SELECT * FROM zeilen WHERE buchung = ? ORDER BY position', [$id])->fetchAll());
    buch_abfrage("UPDATE buchungen SET status = 'fest', nummer = ?, folge = ?, fest_von = ?, fest_am = ?, vorher = ?, pruefsumme = ? WHERE id = ?",
        [$buchung['nummer'], $buchung['folge'], $buchung['fest_von'], $buchung['fest_am'], $buchung['vorher'], $summe, $id]);
}

/** Prüfsumme über alles, was zu einer festen Buchung gehört, mit der Prüfsumme der Buchung davor. Die Felder und ihre Reihenfolge nie ändern. */
function buchung_pruefsumme(array $buchung, array $zeilen): string
{
    $werte = fn (array $felder, array $quelle): array => array_map(fn (string $feld): string => (string) $quelle[$feld], $felder);
    return hash('sha256', buch_json([
        $werte(['id', 'firma', 'monat', 'jahr', 'nummer', 'folge', 'datum', 'belegdatum', 'belegnummer', 'text', 'storno_zu', 'vorgang', 'eingabe', 'erstellt_von', 'erstellt_am', 'fest_von', 'fest_am', 'vorher'], $buchung),
        array_map(fn (array $zeile): array => $werte(['position', 'konto', 'soll', 'haben', 'schluessel', 'steuer', 'steuerbetrag', 'text', 'konto_nummer', 'konto_name', 'schluessel_text'], $zeile), $zeilen),
    ]));
}

function letzte_pruefsumme(int $firma): string
{
    return (string) buch_abfrage('SELECT pruefsumme FROM buchungen WHERE firma = ? AND folge IS NOT NULL ORDER BY folge DESC LIMIT 1', [$firma])->fetchColumn();
}

/**
 * Hebt eine feste Buchung mit einer Gegenbuchung auf, bei der Soll und Haben vertauscht sind. Sie bekommt dasselbe Datum.
 * Ist der Monat gesperrt, kommt sie auf den ersten Tag des nächsten offenen. Gibt die id der Gegenbuchung zurück.
 */
function buchung_stornieren(int $firma, int $id): int
{
    return transaktion(buch_db(), function () use ($firma, $id): int {
        $buchung = buchung_laden($firma, $id);
        if (!$buchung || $buchung['status'] !== 'fest' || $buchung['storno_zu'] !== null) {
            throw new BuchungFehler('Diese Buchung lässt sich nicht stornieren.');
        }
        if ($buchung['storniert_von'] !== null) {
            return $buchung['storniert_von'];
        }
        if (buch_abfrage('SELECT EXISTS (SELECT 1 FROM abschluesse WHERE uebertrag = ? AND geoeffnet IS NULL)', [$id])->fetchColumn()) {
            throw new BuchungFehler('Diese Buchung gehört zu einem Jahresabschluss. Öffne das Jahr wieder, dann wird sie storniert.');
        }
        if (posten_zahlungen($id)) {
            throw new BuchungFehler('Zu dieser Rechnung ist eine Zahlung oder ein Abzug gebucht. Storniere zuerst das.');
        }
        $monat = current(array_filter(buchmonate($firma), fn (array $monat): bool => !$monat['gesperrt'] && $monat['ende'] >= $buchung['datum']))
            ?: throw new BuchungFehler('Alle Monate ab dieser Buchung sind gesperrt. Lege zuerst das nächste Geschäftsjahr an.');
        $datum = max($monat['beginn'], $buchung['datum']);
        buch_abfrage('INSERT INTO buchungen (firma, monat, jahr, datum, belegdatum, belegnummer, text, storno_zu, vorgang, eingabe, erstellt_von, erstellt_am) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $firma, $monat['id'], $monat['jahr'], $datum, $buchung['belegdatum'], $buchung['belegnummer'], mb_substr('Storno: ' . $buchung['text'], 0, 200), $id, 'storno-' . $id, '{}', buch_wer(), time()]);
        $neu = (int) buch_db()->lastInsertId();
        zeilen_schreiben($neu, array_map(fn (array $zeile): array => ['soll' => $zeile['haben'], 'haben' => $zeile['soll']] + array_diff_key($zeile, ['id' => 1, 'buchung' => 1, 'position' => 1]), $buchung['zeilen']));
        buchung_versiegeln($firma, $neu);
        verlauf_schreiben($firma, 'Storniert', 'Vorgang ' . $id, [], ['Gegenbuchung' => $neu, 'datum' => $datum]);
        return $neu;
    });
}

/* ---------- Auswertungen, immer nur aus festen Buchungen ---------- */

/** Bestandskonten laufen über die Jahre weiter, Einnahmen und Ausgaben beginnen jedes Geschäftsjahr bei null. */
const BUCH_ANFANG = "(datum < :von AND (konten.art NOT IN ('ertrag', 'aufwand') OR datum >= :jahr))";

/**
 * Summen und Salden aller benutzten Konten im Zeitraum, nach Nummer: anfang, soll, haben und ende, Salden als Soll minus Haben.
 * Das Ergebnis früherer Jahre steht in einer eigenen Zeile ohne Konto, bis es übertragen ist. So geht die Liste immer auf.
 */
function saldenliste(int $firma, string $jahresbeginn, string $von, string $bis): array
{
    $zeilen = buch_abfrage('SELECT konten.id, konten.nummer, konten.name, konten.art, konten.kategorie, konten.feld, SUM(CASE WHEN ' . BUCH_ANFANG . ' THEN soll - haben ELSE 0 END) AS anfang,
            SUM(CASE WHEN datum >= :von THEN soll ELSE 0 END) AS soll, SUM(CASE WHEN datum >= :von THEN haben ELSE 0 END) AS haben,
            SUM(CASE WHEN datum < :jahr THEN soll - haben ELSE 0 END) AS frueher, SUM(datum >= :von OR ' . BUCH_ANFANG . ") AS anzahl
        FROM buchungen JOIN zeilen ON zeilen.buchung = buchungen.id JOIN konten ON konten.id = zeilen.konto
        WHERE buchungen.firma = :firma AND status = 'fest' AND datum <= :bis GROUP BY konten.id ORDER BY konten.nummer",
        ['firma' => $firma, 'jahr' => $jahresbeginn, 'von' => $von, 'bis' => $bis])->fetchAll();
    $frueher = array_sum(array_column(array_filter($zeilen, konto_erfolg(...)), 'frueher'));
    $zeilen = array_filter($zeilen, fn (array $zeile): bool => $zeile['anzahl'] > 0);
    if ($frueher) {
        // Hat ein Jahresabschluss es übertragen, steht die Gegenbuchung auf den Konten dafür. Beides zusammen ergibt, was noch fehlt.
        $zeile = ['id' => null, 'nummer' => '', 'name' => '', 'art' => 'verrechnung', 'kategorie' => '', 'anfang' => $frueher, 'soll' => 0, 'haben' => 0];
        foreach (array_filter($zeilen, fn (array $eine): bool => $eine['feld'] === 'ergebnis') as $i => $uebertrag) {
            unset($zeilen[$i]);
            foreach (['anfang', 'soll', 'haben'] as $spalte) {
                $zeile[$spalte] += $uebertrag[$spalte];
            }
        }
        $zeile['name'] = $zeile['anfang'] + $zeile['soll'] - $zeile['haben'] ? 'Ergebnis früherer Jahre, noch nicht übertragen' : 'Ergebnis früherer Jahre, übertragen';
        if ($zeile['anfang'] || $zeile['soll'] || $zeile['haben']) {
            $zeilen[] = $zeile;
        }
    }
    return array_map(fn (array $zeile): array => $zeile + ['ende' => $zeile['anfang'] + $zeile['soll'] - $zeile['haben']], array_values($zeilen));
}

/** Betrag mit der Seite, auf der er steht: „1.234,00 S“. */
function saldo_text(int $cent): string
{
    return betrag_text(abs($cent)) . ($cent === 0 ? '' : ($cent > 0 ? ' S' : ' H'));
}

/**
 * Bewegungen eines Kontos mit laufendem Saldo. Der Saldo ist positiv auf der Seite, auf der das Konto wächst.
 * Gibt [Anfangssaldo der Seite, Zeilen, Anzahl aller Zeilen, Endsaldo] zurück.
 */
function kontenblatt(array $konto, string $jahresbeginn, string $von, string $bis, int $anzahl, int $ab): array
{
    $vorzeichen = konto_seite($konto) === 'soll' ? 1 : -1;
    $beginn = konto_erfolg($konto) ? $jahresbeginn : '';
    $aus = "FROM zeilen JOIN buchungen ON buchungen.id = zeilen.buchung WHERE zeilen.konto = ? AND status = 'fest'";
    $summe = fn (string $wo, array $werte): int => (int) buch_abfrage('SELECT SUM(soll - haben) ' . $aus . ' AND ' . $wo, [$konto['id'], ...$werte])->fetchColumn();
    $anfang = $summe('datum >= ? AND datum < ?', [$beginn, $von]);
    $ordnung = ' AND datum BETWEEN ? AND ? ORDER BY datum, folge, position LIMIT ';
    $saldo = $anfang + (int) buch_abfrage('SELECT SUM(b) FROM (SELECT soll - haben AS b ' . $aus . $ordnung . $ab . ')', [$konto['id'], $von, $bis])->fetchColumn();
    $start = $saldo;
    $zeilen = buch_abfrage('SELECT zeilen.*, buchungen.nummer, datum, belegnummer, buchungen.text AS buchungstext,
        (SELECT GROUP_CONCAT(DISTINCT g.konto_nummer) FROM zeilen AS g WHERE g.buchung = zeilen.buchung AND g.konto <> zeilen.konto) AS gegenkonten ' . $aus . $ordnung . $anzahl . ' OFFSET ' . $ab, [$konto['id'], $von, $bis])->fetchAll();
    foreach ($zeilen as &$zeile) {
        $saldo += $zeile['soll'] - $zeile['haben'];
        $zeile['saldo'] = $saldo * $vorzeichen;
    }
    unset($zeile);
    $alle = (int) buch_abfrage('SELECT COUNT(*) ' . $aus . ' AND datum BETWEEN ? AND ?', [$konto['id'], $von, $bis])->fetchColumn();
    return [$start * $vorzeichen, $zeilen, $alle, ($anfang + $summe('datum BETWEEN ? AND ?', [$von, $bis])) * $vorzeichen];
}

/**
 * Buchungen mit ihren Zeilen, nach Datum. $filter: von, bis, konto, suche, stand (Entwurf, Fest, Storniert oder Storno).
 * Gibt [Buchungen, Anzahl aller Treffer, Summe Soll, Summe Haben] zurück.
 */
function journal(int $firma, array $filter, int $anzahl, int $ab): array
{
    $wo = 'firma = ? AND datum BETWEEN ? AND ?';
    $werte = [$firma, $filter['von'], $filter['bis']];
    if ($filter['konto']) {
        $wo .= ' AND id IN (SELECT buchung FROM zeilen WHERE konto = ?)';
        $werte[] = $filter['konto'];
    }
    if ($filter['suche'] !== '') {
        $wo .= " AND (instr(lower(belegnummer), lower(?)) OR text LIKE ? ESCAPE '\\' OR CAST(nummer AS TEXT) = ?)";
        array_push($werte, $filter['suche'], '%' . addcslashes($filter['suche'], '\\%_') . '%', $filter['suche']);
    }
    $wo .= match ($filter['stand']) {
        'Entwurf' => " AND status = 'entwurf'",
        'Fest' => " AND status = 'fest'",
        'Storno' => ' AND storno_zu IS NOT NULL',
        'Storniert' => ' AND id IN (SELECT storno_zu FROM buchungen)',
        default => '',
    };
    $buchungen = array_column(buch_abfrage(BUCHUNG_SQL . ' WHERE ' . $wo . ' ORDER BY datum, id LIMIT ' . $anzahl . ' OFFSET ' . $ab, $werte)->fetchAll(), null, 'id');
    if ($buchungen) {
        foreach (buch_abfrage('SELECT * FROM zeilen WHERE buchung IN (' . implode(', ', array_keys($buchungen)) . ') ORDER BY buchung, position')->fetchAll() as $zeile) {
            $buchungen[$zeile['buchung']]['zeilen'][] = $zeile;
        }
    }
    [$alle, $soll, $haben] = array_values(buch_abfrage('SELECT (SELECT COUNT(*) FROM buchungen WHERE ' . $wo . '), SUM(soll), SUM(haben) FROM zeilen WHERE buchung IN (SELECT id FROM buchungen WHERE ' . $wo . ')', [...$werte, ...$werte])->fetch(PDO::FETCH_NUM));
    return [$buchungen, $alle, (int) $soll, (int) $haben];
}

function buchentwuerfe_zahl(int $firma, string $von, string $bis): int
{
    return (int) buch_abfrage("SELECT COUNT(*) FROM buchungen WHERE firma = ? AND status = 'entwurf' AND datum BETWEEN ? AND ?", [$firma, $von, $bis])->fetchColumn();
}

function buchentwuerfe(int $firma): array
{
    // Zahlungen zuletzt: Ihre Rechnung muss vorher festgeschrieben sein.
    return buch_abfrage("SELECT buchungen.*, (SELECT SUM(soll) FROM zeilen WHERE buchung = buchungen.id) AS soll, (SELECT SUM(haben) FROM zeilen WHERE buchung = buchungen.id) AS haben
        FROM buchungen WHERE firma = ? AND status = 'entwurf' ORDER BY id IN (SELECT buchung FROM ausgleich), datum, id", [$firma])->fetchAll();
}

/* ---------- Echtheit ---------- */

/** Rechnet alle Prüfsummen nach. Gibt Fehlertexte zurück, leer heißt: Es wurde nichts verändert. */
function buchhaltung_nachrechnen(): array
{
    $probleme = [];
    foreach (buchfirmen() as $firma) {
        $vorher = '';
        $folge = 0;
        $nummern = [];
        $zeilen = buch_db()->prepare('SELECT * FROM zeilen WHERE buchung = ? ORDER BY position');
        foreach (buch_abfrage("SELECT * FROM buchungen WHERE firma = ? AND status = 'fest' ORDER BY folge", [$firma['id']]) as $buchung) {
            $zeilen->execute([$buchung['id']]);
            $eigene = $zeilen->fetchAll();
            $nummern[$buchung['jahr']] = ($nummern[$buchung['jahr']] ?? 0) + 1;
            if ($buchung['folge'] !== ++$folge || $buchung['vorher'] !== $vorher || $buchung['nummer'] !== $nummern[$buchung['jahr']] || !hash_equals(buchung_pruefsumme($buchung, $eigene), $buchung['pruefsumme'])
                || array_sum(array_column($eigene, 'soll')) !== array_sum(array_column($eigene, 'haben'))) {
                $probleme[] = $firma['name'] . ': Ab Buchung Nummer ' . $buchung['nummer'] . ' vom ' . tag_text($buchung['datum']) . ' stimmen die Prüfsummen nicht.';
                break;
            }
            $vorher = $buchung['pruefsumme'];
        }
    }
    $vorher = '';
    foreach (buch_abfrage('SELECT * FROM verlauf ORDER BY id') as $eintrag) {
        $summe = $eintrag['pruefsumme'];
        unset($eintrag['id'], $eintrag['pruefsumme']);
        if ($eintrag['vorher'] !== $vorher || !hash_equals(hash('sha256', buch_json($eintrag)), $summe)) {
            $probleme[] = 'Der Verlauf stimmt ab dem ' . date('d.m.Y, H:i', $eintrag['zeit']) . ' Uhr nicht.';
            break;
        }
        $vorher = $summe;
    }
    return $probleme;
}

/** Tägliche Aufgabe. Das Ergebnis steht in daten/buchpruefung.json. $alles: auch den Inhalt aller Belege nachrechnen. */
function buchhaltung_pruefen(bool $alles = false): void
{
    if (buchhaltung_da()) {
        file_put_contents(daten_pfad('buchpruefung.json'), buch_json(['zeit' => time(), 'probleme' => [...buchhaltung_nachrechnen(), ...belege_pruefen($alles)]]), LOCK_EX);
    }
}

/** ['zeit' => …, 'probleme' => […]] der letzten Prüfung oder null. */
function buchpruefung_stand(): ?array
{
    $datei = daten_pfad('buchpruefung.json');
    $stand = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return is_array($stand) && isset($stand['zeit'], $stand['probleme']) ? $stand : null;
}
