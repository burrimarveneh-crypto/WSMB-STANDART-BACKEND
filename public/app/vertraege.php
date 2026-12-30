<?php
declare(strict_types=1);

/*
 * Verträge der Kunden und ihre Fristen. Alle Termine werden aus den Regeln berechnet, gespeichert wird nur eine Kündigung.
 * Tage stehen immer als JJJJ-MM-TT, so lassen sie sich direkt vergleichen.
 */

const RHYTHMEN = ['Einmalig', 'Täglich', 'Wöchentlich', 'Monatlich', 'Vierteljährlich', 'Halbjährlich', 'Jährlich'];
const VERTRAG_ENDET = 'Endet von selbst';
const VERTRAG_VERLAENGERT = 'Verlängert sich um eine feste Zeit';
const VERTRAG_UNBEFRISTET = 'Läuft unbefristet weiter';
const FRIST_EINHEITEN = ['Tage', 'Wochen', 'Monate'];
const VERTRAG_ZUSTAENDE = ['geplant' => 'Beginnt noch', 'laufend' => 'Läuft', 'gekuendigt' => 'Gekündigt', 'beendet' => 'Beendet'];
/** Auswahl unter „Erinnerungen“ => Tage. */
const VERTRAG_VORLAUF = ['14 Tage vorher' => 14, '30 Tage vorher' => 30, '60 Tage vorher' => 60, '90 Tage vorher' => 90];

/** Felder, die auch in einer Vorlage stehen. */
function vertrag_regelfelder(): array
{
    $zahl = fn (string $was): array => ['/^\d{1,3}$/D', 'Bitte nur die Zahl eingeben, zum Beispiel ' . $was . '.'];
    return [
        'betrag' => ['Betrag in Euro', 'text', 'muster' => ['/^(\d{1,3}(\.\d{3}){1,2}|\d{1,8})(,\d{1,2})?$/D', 'Bitte einen Betrag wie 49,90 eingeben.'],
            'hilfe' => 'Rechnungen dazu schaltest du danach beim Vertrag ein.'],
        'rhythmus' => ['Zahlung', 'auswahl', 'optionen' => RHYTHMEN],
        'mindestlaufzeit' => ['Mindestlaufzeit in Monaten', 'text', 'muster' => $zahl('12'), 'hilfe' => 'Leer lassen, wenn es keine gibt.'],
        'danach' => ['Was passiert danach?', 'auswahl', 'optionen' => [VERTRAG_ENDET, VERTRAG_VERLAENGERT, VERTRAG_UNBEFRISTET], 'pflicht' => true],
        'verlaengerung' => ['Verlängerung in Monaten', 'text', 'muster' => $zahl('12'), 'hilfe' => 'Nur wenn sich der Vertrag um eine feste Zeit verlängert.'],
        'frist' => ['Kündigungsfrist', 'text', 'muster' => $zahl('3'), 'hilfe' => 'Leer lassen, wenn es keine gibt.'],
        'frist_einheit' => ['Einheit der Frist', 'auswahl', 'optionen' => FRIST_EINHEITEN, 'standard' => 'Monate'],
        'zum_monatsende' => ['Kündigung nur zum Monatsende', 'schalter', 'hilfe' => 'Gilt, sobald der Vertrag unbefristet läuft.'],
    ];
}

function vertrag_felder(): array
{
    return [
        'titel' => ['Titel', 'text', 'pflicht' => true, 'hilfe' => 'Zum Beispiel „Wartung der Website“.'],
        'beginn' => ['Beginn', 'datum', 'pflicht' => true],
    ] + vertrag_regelfelder() + ['bemerkung' => ['Bemerkung', 'mehrzeilig']];
}

/** Prüft Felder aus vertrag_felder(), auch im Zusammenhang. Gibt [Werte, Fehlertexte nach Feldname] zurück. */
function vertrag_pruefen(array $felder, array $eingaben): array
{
    [$werte, $fehler] = felder_pruefen($felder, $eingaben);
    if (!isset($fehler['beginn']) && isset($werte['beginn']) && ($werte['beginn'] < '1950-01-01' || $werte['beginn'] > '2100-01-01')) {
        $fehler['beginn'] = 'Bitte ein Datum ab 1950 eingeben.';
    }
    if (!isset($fehler['mindestlaufzeit']) && (int) $werte['mindestlaufzeit'] === 0 && in_array($werte['danach'], [VERTRAG_ENDET, VERTRAG_VERLAENGERT], true)) {
        $fehler['mindestlaufzeit'] = 'Bitte ausfüllen, sonst lässt sich kein Ende berechnen.';
    }
    if (!isset($fehler['verlaengerung']) && (int) $werte['verlaengerung'] === 0 && $werte['danach'] === VERTRAG_VERLAENGERT) {
        $fehler['verlaengerung'] = 'Bitte ausfüllen.';
    }
    if ((int) $werte['frist'] > 0 && $werte['frist_einheit'] === '') {
        $fehler['frist_einheit'] ??= 'Bitte etwas auswählen.';
    }
    return [$werte, $fehler];
}

function betrag_in_cent(string $betrag): ?int
{
    return $betrag === '' ? null : (int) round((float) strtr($betrag, ['.' => '', ',' => '.']) * 100);
}

function betrag_text(?int $cent): string
{
    return $cent === null ? '' : number_format($cent / 100, 2, ',', '.');
}

/** Ein gespeicherter Vertrag mit den Werten, wie sie im Formular stehen. */
function vertrag_formularwerte(array $vertrag): array
{
    $zahl = fn (int $wert): string => $wert === 0 ? '' : (string) $wert;
    return ['betrag' => betrag_text($vertrag['betrag']), 'mindestlaufzeit' => $zahl($vertrag['mindestlaufzeit']), 'verlaengerung' => $zahl($vertrag['verlaengerung']),
        'frist' => $zahl($vertrag['frist']), 'zum_monatsende' => (string) $vertrag['zum_monatsende']] + array_intersect_key($vertrag, vertrag_felder());
}

/** Legt einen Vertrag an ($id null) oder ändert ihn. $werte kommen aus vertrag_pruefen(). Gibt die id zurück. */
function vertrag_speichern(?int $id, int $kunde, array $werte): int
{
    $werte['betrag'] = betrag_in_cent($werte['betrag']);
    foreach (['mindestlaufzeit', 'verlaengerung', 'frist', 'zum_monatsende'] as $feld) {
        $werte[$feld] = (int) $werte[$feld];
    }
    $werte = array_intersect_key($werte, vertrag_felder());
    $spalten = array_keys($werte);
    if ($id === null) {
        abfrage('INSERT INTO vertraege (' . implode(', ', $spalten) . ', kunde) VALUES (' . str_repeat('?, ', count($spalten)) . '?)', [...array_values($werte), $kunde]);
        return (int) db()->lastInsertId();
    }
    // Ein neuer Rhythmus beginnt mit dem nächsten Tag, der noch nicht berechnet ist.
    abfrage('UPDATE vertraege SET rechnung_anker = rechnung_naechste WHERE id = ? AND rhythmus <> ?', [$id, $werte['rhythmus'] ?? '']);
    abfrage('UPDATE vertraege SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $id]);
    return $id;
}

function vertrag_laden(int $id): ?array
{
    return abfrage('SELECT * FROM vertraege WHERE id = ?', [$id])->fetch() ?: null;
}

function vertrag_bezug(int $id): string
{
    return 'vertrag/' . $id . '/dokument';
}

/** Alle Verträge oder die eines Kunden. Wo als Nächstes etwas ansteht, steht oben. */
function vertraege_laden(?int $kunde = null): array
{
    $vertraege = abfrage('SELECT * FROM vertraege' . ($kunde === null ? '' : ' WHERE kunde = ?') . ' ORDER BY id', $kunde === null ? [] : [$kunde])->fetchAll();
    $heute = date('Y-m-d');
    // Jede Frist nur einmal berechnen, beim Sortieren selbst wäre es bei vielen Verträgen sehr langsam.
    $tage = array_map(fn (array $vertrag): string => vertrag_termin($vertrag, $heute)['tag'] ?? '9999', $vertraege);
    array_multisort($tage, SORT_STRING, array_column($vertraege, 'id'), SORT_NUMERIC, $vertraege);
    return $vertraege;
}

/* ---------- Fristen ---------- */

/** Derselbe Tag einige Monate später oder früher. Gibt es ihn nicht, der letzte Tag des Monats. */
function monate_weiter(string $tag, int $monate): string
{
    [$jahr, $monat, $im_monat] = array_map(intval(...), explode('-', $tag));
    $erster = mktime(12, 0, 0, $monat + $monate, 1, $jahr);
    return date('Y-m-', $erster) . sprintf('%02d', min($im_monat, (int) date('t', $erster)));
}

function tage_weiter(string $tag, int $tage): string
{
    return date('Y-m-d', strtotime($tag . ' 12:00 ' . sprintf('%+d', $tage) . ' days'));
}

/** Letzter Tag einer Laufzeit: 12 Monate ab dem 1. Januar enden am 31. Dezember (§ 188 BGB). */
function laufzeitende(string $beginn, int $monate): string
{
    $ziel = monate_weiter($beginn, $monate);
    // Beginnt der Vertrag am 31. und der Monat ist kürzer, endet er am letzten Tag des Monats.
    return substr($ziel, 8) === substr($beginn, 8) ? tage_weiter($ziel, -1) : $ziel;
}

/** Frühestes Ende, wenn die Kündigung an diesem Tag eingeht, ohne Rücksicht auf die Laufzeit. */
function frist_ab(array $vertrag, string $eingang): string
{
    return match ($vertrag['frist_einheit']) {
        'Tage' => tage_weiter($eingang, $vertrag['frist']),
        'Wochen' => tage_weiter($eingang, 7 * $vertrag['frist']),
        default => monate_weiter($eingang, $vertrag['frist']),
    };
}

/** Letzter Tag, an dem eine Kündigung zu diesem Ende eingehen darf. */
function letzter_kuendigungstag(array $vertrag, string $ende): string
{
    if ($vertrag['frist_einheit'] !== 'Monate') {
        return tage_weiter($ende, -$vertrag['frist'] * ($vertrag['frist_einheit'] === 'Wochen' ? 7 : 1));
    }
    $tag = monate_weiter($ende, -$vertrag['frist']);
    // Zum 30. Juni reicht bei drei Monaten auch der 31. März.
    while (frist_ab($vertrag, tage_weiter($tag, 1)) <= $ende) {
        $tag = tage_weiter($tag, 1);
    }
    return $tag;
}

/**
 * Was gilt, wenn die Kündigung an $tag eingeht: 'ende' ist der letzte Vertragstag, 'bis' der letzte Tag für eine Kündigung dazu.
 * 'bis' ist null, wenn der Vertrag von selbst endet oder jederzeit kündbar ist.
 */
function vertrag_fristen(array $vertrag, string $tag): array
{
    $tag = max($tag, $vertrag['beginn']);
    $erstes = $vertrag['mindestlaufzeit'] > 0 ? laufzeitende($vertrag['beginn'], $vertrag['mindestlaufzeit']) : '';
    if ($vertrag['danach'] === VERTRAG_ENDET) {
        return ['ende' => $erstes, 'bis' => null];
    }
    if ($erstes !== '' && ($bis = letzter_kuendigungstag($vertrag, $erstes)) >= $tag) {
        return ['ende' => $erstes, 'bis' => $bis];
    }
    if ($vertrag['danach'] === VERTRAG_VERLAENGERT) {
        // Immer vom Beginn aus rechnen, damit sich der Tag durch kurze Monate nicht verschiebt.
        $vergangen = 12 * ((int) substr($tag, 0, 4) - (int) substr($vertrag['beginn'], 0, 4)) + (int) substr($tag, 5, 2) - (int) substr($vertrag['beginn'], 5, 2);
        $nummer = max(1, intdiv(max(0, $vergangen - $vertrag['mindestlaufzeit']), $vertrag['verlaengerung']) - 1);
        do {
            $ende = laufzeitende($vertrag['beginn'], $vertrag['mindestlaufzeit'] + $nummer++ * $vertrag['verlaengerung']);
            $bis = letzter_kuendigungstag($vertrag, $ende);
        } while ($bis < $tag);
        return ['ende' => $ende, 'bis' => $bis];
    }
    $ende = max($erstes, frist_ab($vertrag, $tag));
    if ($vertrag['zum_monatsende'] === 0) {
        return ['ende' => $ende, 'bis' => null];
    }
    $ende = date('Y-m-t', strtotime($ende));
    return ['ende' => $ende, 'bis' => letzter_kuendigungstag($vertrag, $ende)];
}

/** Schlüssel aus VERTRAG_ZUSTAENDE. */
function vertrag_zustand(array $vertrag, string $heute): string
{
    $ende = $vertrag['ende'] !== '' ? $vertrag['ende'] : ($vertrag['danach'] === VERTRAG_ENDET ? vertrag_fristen($vertrag, $heute)['ende'] : '');
    return match (true) {
        $ende !== '' && $ende < $heute => 'beendet',
        $vertrag['ende'] !== '' => 'gekuendigt',
        $vertrag['beginn'] > $heute => 'geplant',
        default => 'laufend',
    };
}

/** Der nächste Tag, an den man denken sollte: ['art' => 'ende' | 'frist', 'tag'] oder null. */
function vertrag_termin(array $vertrag, string $heute): ?array
{
    if (vertrag_zustand($vertrag, $heute) === 'beendet') {
        return null;
    }
    if ($vertrag['ende'] !== '') {
        return ['art' => 'ende', 'tag' => $vertrag['ende']];
    }
    return match ($vertrag['danach']) {
        VERTRAG_ENDET => ['art' => 'ende', 'tag' => vertrag_fristen($vertrag, $heute)['ende']],
        VERTRAG_VERLAENGERT => ['art' => 'frist', 'tag' => vertrag_fristen($vertrag, $heute)['bis']],
        default => null,
    };
}

function termin_text(array $termin): string
{
    return ($termin['art'] === 'ende' ? 'Endet am ' : 'Kündigen bis ') . tag_text($termin['tag']);
}

function tag_text(string $tag): string
{
    return $tag === '' ? '' : date('d.m.Y', strtotime($tag));
}

function frist_text(array $vertrag): string
{
    $eins = ['Tage' => '1 Tag', 'Wochen' => '1 Woche', 'Monate' => '1 Monat'];
    return match ($vertrag['frist']) {
        0 => 'Keine',
        1 => $eins[$vertrag['frist_einheit']],
        default => $vertrag['frist'] . ' ' . $vertrag['frist_einheit'],
    };
}

function monate_text(int $monate): string
{
    return $monate === 1 ? '1 Monat' : $monate . ' Monate';
}

/** Alle Angaben zu einem Vertrag zum Anzeigen: [Name => Text]. Leere fallen beim Anzeigen weg. */
function vertrag_angaben(array $vertrag): array
{
    $heute = date('Y-m-d');
    $fristen = vertrag_fristen($vertrag, $heute);
    $offen = $vertrag['ende'] === '' && vertrag_zustand($vertrag, $heute) !== 'beendet';
    return [
        'Beginn' => tag_text($vertrag['beginn']),
        'Betrag' => $vertrag['betrag'] === null ? '' : trim(betrag_text($vertrag['betrag']) . ' Euro ' . mb_strtolower($vertrag['rhythmus'])) . ($vertrag['rechnung_an'] && $vertrag['netto'] && $vertrag['steuer'] !== '0' ? ' zuzüglich Umsatzsteuer' : ''),
        'Mindestlaufzeit' => $vertrag['mindestlaufzeit'] ? monate_text($vertrag['mindestlaufzeit']) : 'Keine',
        'Danach' => $vertrag['danach'] === VERTRAG_VERLAENGERT ? 'Verlängert sich um jeweils ' . monate_text($vertrag['verlaengerung']) : $vertrag['danach'],
        'Kündigungsfrist' => $vertrag['danach'] === VERTRAG_ENDET ? '' : frist_text($vertrag) . ($vertrag['danach'] === VERTRAG_UNBEFRISTET && $vertrag['zum_monatsende'] ? ', zum Monatsende' : ''),
        'Gekündigt am' => tag_text($vertrag['gekuendigt_am']),
        'Gekündigt von' => $vertrag['gekuendigt_von'],
        'Vertragsende' => $vertrag['ende'] !== '' ? tag_text($vertrag['ende']) : ($vertrag['danach'] === VERTRAG_ENDET ? tag_text($fristen['ende']) : ''),
        'Nächstes mögliches Ende' => $offen && $vertrag['danach'] !== VERTRAG_ENDET ? tag_text($fristen['ende']) : '',
        'Kündigung muss da sein bis' => $offen && $vertrag['danach'] !== VERTRAG_ENDET ? ($fristen['bis'] === null ? 'Jederzeit kündbar' : tag_text($fristen['bis'])) : '',
        'Bemerkung' => $vertrag['bemerkung'],
    ];
}

/**
 * Regeln, die in Geschäftsbedingungen gegenüber Verbrauchern meist unwirksam sind (§ 309 Nr. 9 BGB, für Verträge seit dem
 * 1. März 2022). Nur ein Hinweis, keine Rechtsberatung.
 */
function verbraucher_hinweise(array $vertrag): array
{
    $lange_frist = match ($vertrag['frist_einheit']) {
        'Tage' => $vertrag['frist'] > 31,
        'Wochen' => $vertrag['frist'] > 4,
        default => $vertrag['frist'] > 1,
    };
    return array_keys(array_filter([
        'Eine Mindestlaufzeit von mehr als 2 Jahren.' => $vertrag['mindestlaufzeit'] > 24,
        'Eine automatische Verlängerung um eine feste Zeit. Erlaubt ist meist nur, dass der Vertrag unbefristet weiterläuft und jederzeit mit höchstens 1 Monat Frist kündbar ist.'
            => $vertrag['danach'] === VERTRAG_VERLAENGERT,
        'Eine Kündigungsfrist von mehr als 1 Monat.' => $vertrag['danach'] !== VERTRAG_ENDET && $lange_frist,
    ]));
}

/* ---------- Vorlagen ---------- */

function vertragsvorlagen(): array
{
    $vorlagen = [];
    foreach (abfrage('SELECT * FROM vertragsvorlagen ORDER BY name COLLATE NOCASE, id') as $zeile) {
        $vorlagen[$zeile['id']] = ['name' => $zeile['name'], 'werte' => json_decode($zeile['werte'], true, 4, JSON_THROW_ON_ERROR)];
    }
    return $vorlagen;
}

/* ---------- Erinnerungen ---------- */

/** Verträge, bei denen in den nächsten Tagen etwas ansteht, mit 'termin' und 'kundenname'. */
function vertraege_faellig(): array
{
    $heute = date('Y-m-d');
    $grenze = tage_weiter($heute, VERTRAG_VORLAUF[einstellung('vertrag_vorlauf')] ?? 30);
    $faellig = [];
    foreach (vertraege_laden() as $vertrag) {
        $termin = vertrag_termin($vertrag, $heute);
        if ($termin !== null && $termin['tag'] <= $grenze) {
            $faellig[] = ['termin' => $termin, 'kundenname' => kunde_name(kunde_laden($vertrag['kunde']))] + $vertrag;
        }
    }
    return $faellig;
}

/** Tägliche Aufgabe: eine E-Mail mit allen neuen Terminen. Klappt der Versand nicht, folgt am nächsten Tag ein neuer Versuch. */
function vertraege_erinnern(): void
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null || einstellung('vertrag_mail') === '') {
        return;
    }
    $kennung = fn (array $vertrag): string => $vertrag['termin']['art'] . ' ' . $vertrag['termin']['tag'];
    $neue = array_filter(vertraege_faellig(), fn (array $vertrag): bool => $vertrag['gemeldet'] !== $kennung($vertrag));
    if (!$neue) {
        return;
    }
    $text = "Bei diesen Verträgen steht bald etwas an:\n\n";
    foreach ($neue as $vertrag) {
        $text .= termin_text($vertrag['termin']) . "\n" . $vertrag['titel'] . ', ' . $vertrag['kundenname'] . "\n" . backend_adresse() . '/admin/vertrag.php?id=' . $vertrag['id'] . "\n\n";
    }
    mail_senden(['an' => einstellung('vertrag_mail')] + $einstellungen, count($neue) === 1 ? 'Ein Vertrag braucht Aufmerksamkeit' : count($neue) . ' Verträge brauchen Aufmerksamkeit', $text);
    foreach ($neue as $vertrag) {
        abfrage('UPDATE vertraege SET gemeldet = ? WHERE id = ?', [$kennung($vertrag), $vertrag['id']]);
    }
}
