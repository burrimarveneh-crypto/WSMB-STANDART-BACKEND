<?php
declare(strict_types=1);

/*
 * Kundenverwaltung: Stammdaten, Ansprechpartner, Notizen und Dateien. Nichts davon ist über die Website erreichbar.
 * Wie die Kunden heißen (Mitglieder, Mandanten …), ist eine Einstellung. Verträge stehen in vertraege.php.
 * Ins Protokoll kommt nur die Kundennummer, nie der Inhalt einer Akte.
 */

const KUNDENSTATUS = ['Interessent', 'Aktiv', 'Ehemalig'];
const KUNDENARTEN = ['Firma', 'Privatperson'];
const NOTIZ_MAX = 10000;

function kunde_felder(): array
{
    return [
        'art' => ['Art', 'auswahl', 'optionen' => KUNDENARTEN, 'pflicht' => true, 'hilfe' => 'Bei Privatpersonen gelten für Verträge strengere Regeln.'],
        'status' => ['Status', 'auswahl', 'optionen' => KUNDENSTATUS, 'pflicht' => true],
        'firma' => ['Firma', 'text', 'hilfe' => 'Bei Privatpersonen leer lassen.'],
        'vorname' => ['Vorname', 'text'],
        'nachname' => ['Nachname', 'text', 'hilfe' => 'Bei Firmen freiwillig. Weitere Ansprechpartner trägst du in der Akte ein.'],
        'email' => ['E-Mail', 'email'],
        'telefon' => ['Telefon', 'telefon'],
        'mobil' => ['Handy', 'telefon'],
        'strasse' => ['Straße und Hausnummer', 'text'],
        'plz' => ['Postleitzahl', 'text', 'max' => 20],
        'ort' => ['Ort', 'text'],
        'land' => ['Land', 'text'],
    ];
}

function ansprechpartner_felder(): array
{
    return [
        'name' => ['Name', 'text', 'pflicht' => true],
        'funktion' => ['Aufgabe in der Firma', 'text', 'hilfe' => 'Zum Beispiel Geschäftsführung oder Buchhaltung.'],
        'email' => ['E-Mail', 'email'],
        'telefon' => ['Telefon', 'telefon'],
    ];
}

/** Prüft die Stammdaten. Gibt [Werte, Fehlertexte nach Feldname] zurück. */
function kunde_pruefen(array $eingaben): array
{
    [$werte, $fehler] = felder_pruefen(kunde_felder(), $eingaben);
    $name = $werte['art'] === 'Firma' ? 'firma' : 'nachname';
    if (!isset($fehler['art']) && $werte[$name] === '') {
        $fehler[$name] = 'Bitte ausfüllen.';
    }
    return [$werte, $fehler];
}

function kundennummer(int $id): int
{
    return 1000 + $id;
}

function kunde_name(array $kunde): string
{
    return $kunde['art'] === 'Firma' ? $kunde['firma'] : trim($kunde['vorname'] . ' ' . $kunde['nachname']);
}

function kunde_laden(int $id): ?array
{
    return abfrage('SELECT * FROM kunden WHERE id = ?', [$id])->fetch() ?: null;
}

/** Legt einen Kunden an ($id null) oder ändert ihn. Gibt die id zurück. */
function kunde_speichern(?int $id, array $werte): int
{
    $werte = array_intersect_key($werte, kunde_felder());
    $spalten = array_keys($werte);
    if ($id === null) {
        abfrage(
            'INSERT INTO kunden (' . implode(', ', $spalten) . ', erstellt_am, geaendert_am) VALUES (' . str_repeat('?, ', count($spalten)) . '?, ?)',
            [...array_values($werte), time(), time()]
        );
        return (int) db()->lastInsertId();
    }
    abfrage('UPDATE kunden SET ' . implode(' = ?, ', $spalten) . ' = ?, geaendert_am = ? WHERE id = ?', [...array_values($werte), time(), $id]);
    return $id;
}

/** Nach Namen sortiert, Personen nach Nachnamen. Alle Wörter der Suche müssen vorkommen, auch in Ansprechpartnern. */
function kunden_suchen(string $suche = '', string $status = ''): array
{
    $woerter = preg_split('/\s+/u', mb_strtolower($suche), flags: PREG_SPLIT_NO_EMPTY) ?: [];
    $partner = [];
    foreach ($woerter ? abfrage('SELECT * FROM ansprechpartner') : [] as $zeile) {
        $partner[$zeile['kunde']] = ($partner[$zeile['kunde']] ?? '') . "\n" . implode("\n", [$zeile['name'], $zeile['email'], $zeile['telefon']]);
    }
    $treffer = $reihenfolge = [];
    foreach (abfrage('SELECT * FROM kunden' . ($status === '' ? '' : ' WHERE status = ?'), $status === '' ? [] : [$status]) as $kunde) {
        $nummern = $kunde['telefon'] . "\n" . $kunde['mobil'] . ($partner[$kunde['id']] ?? '');
        $text = mb_strtolower(implode("\n", [kundennummer($kunde['id']), $kunde['firma'], $kunde['vorname'], $kunde['nachname'], $kunde['email'], $kunde['strasse'], $kunde['plz'],
            $kunde['ort'], $nummern, preg_replace('~[ ()/.\-]~', '', $nummern)]));
        if (array_filter($woerter, fn (string $wort): bool => !str_contains($text, $wort))) {
            continue;
        }
        $treffer[] = $kunde;
        $reihenfolge[] = adresse_aus_text($kunde['art'] === 'Firma' ? $kunde['firma'] : $kunde['nachname'] . ' ' . $kunde['vorname']) . ' ' . $kunde['id'];
    }
    array_multisort($reihenfolge, SORT_ASC, SORT_NATURAL, $treffer);
    return $treffer;
}

/** Kunden, bei denen diese E-Mail-Adresse eingetragen ist, auch bei einem Ansprechpartner. */
function kunden_mit_email(string $email): array
{
    return $email === '' ? [] : abfrage(
        'SELECT * FROM kunden WHERE LOWER(email) = :email OR id IN (SELECT kunde FROM ansprechpartner WHERE LOWER(email) = :email) ORDER BY id',
        ['email' => strtolower($email)]
    )->fetchAll();
}

function ansprechpartner(int $kunde): array
{
    return abfrage('SELECT * FROM ansprechpartner WHERE kunde = ? ORDER BY name COLLATE NOCASE, id', [$kunde])->fetchAll();
}

/* ---------- Notizen ---------- */

/** Angeheftete zuerst, dann die neuesten. */
function kundennotizen(int $kunde): array
{
    return abfrage('SELECT * FROM kundennotizen WHERE kunde = ? ORDER BY angeheftet DESC, zeit DESC, id DESC', [$kunde])->fetchAll();
}

function notiz_anlegen(int $kunde, string $text, string $wer, ?int $anfrage = null): void
{
    abfrage(
        'INSERT INTO kundennotizen (kunde, text, wer, zeit, anfrage) VALUES (?, ?, ?, ?, ?)',
        [$kunde, mb_substr($text, 0, NOTIZ_MAX), $wer, time(), $anfrage]
    );
}

/** Eine Anfrage als Text für eine Notiz. */
function anfrage_als_notiz(array $anfrage): string
{
    $text = 'Anfrage vom ' . date('d.m.Y, H:i', $anfrage['zeit']) . ' Uhr (' . $anfrage['formular'] . ')';
    foreach ($anfrage['inhalt'] as $feld) {
        if ($feld['wert'] !== '') {
            $text .= "\n" . $feld['name'] . ': ' . anfrage_anzeigewert($feld);
        }
    }
    return $text;
}

/** Übernimmt eine Anfrage in die Akte, aber nie zweimal. */
function anfrage_uebernehmen(int $kunde, array $anfrage, string $wer): void
{
    if (!anfrage_uebernommen($kunde, $anfrage['id'])) {
        notiz_anlegen($kunde, anfrage_als_notiz($anfrage), $wer, $anfrage['id']);
    }
}

function anfrage_uebernommen(int $kunde, int $anfrage): bool
{
    return (bool) abfrage('SELECT 1 FROM kundennotizen WHERE kunde = ? AND anfrage = ?', [$kunde, $anfrage])->fetchColumn();
}

/** Stammdaten, die sich aus einer Anfrage ablesen lassen. */
function kunde_aus_anfrage(array $anfrage): array
{
    $werte = [];
    foreach ($anfrage['inhalt'] as $feld) {
        $ziel = ['email' => 'email', 'telefon' => 'telefon'][$feld['typ']] ?? ($feld['typ'] === 'text' ? kundenfeld_erkennen($feld['name']) : '');
        if ($ziel !== '' && $feld['wert'] !== '') {
            $werte += [$ziel => $feld['wert']];
        }
    }
    $werte = name_aufteilen($werte + (array_intersect_key($werte, ['name' => 1, 'nachname' => 1, 'firma' => 1]) ? [] : ['name' => anfrage_wert($anfrage, 'text')]));
    return $werte + ['art' => ($werte['firma'] ?? '') === '' ? 'Privatperson' : 'Firma', 'status' => 'Interessent'];
}

/* ---------- Dateien ---------- */

function kundendateien(int $kunde): array
{
    return abfrage('SELECT * FROM dateien WHERE bezug LIKE ? ORDER BY erstellt_am DESC, name', ['kunde/' . $kunde . '/%'])->fetchAll();
}

function kundendatei_bezug(int $kunde, string $schluessel): string
{
    return 'kunde/' . $kunde . '/' . $schluessel;
}

/** Alle Dateien aus Akten und Verträgen, die neueste zuerst. vertrag ist null, wenn die Datei direkt in der Akte liegt. */
function akten_dateien(): array
{
    return abfrage(
        "SELECT dateien.*, NULL AS vertrag, NULL AS titel, kunden.id AS kunde, art, firma, vorname, nachname FROM dateien JOIN kunden ON bezug LIKE 'kunde/' || kunden.id || '/%'
         UNION ALL
         SELECT dateien.*, vertraege.id, titel, kunden.id, art, firma, vorname, nachname
         FROM dateien JOIN vertraege ON bezug = 'vertrag/' || vertraege.id || '/dokument' JOIN kunden ON kunden.id = vertraege.kunde
         ORDER BY erstellt_am DESC, bezug"
    )->fetchAll();
}

/* ---------- Auskunft und Löschen ---------- */

/** Anfragen, die von einer E-Mail-Adresse aus der Akte kamen oder in die Akte übernommen wurden. */
function anfragen_zum_kunden(array $kunde): array
{
    $adressen = array_filter(array_map(strtolower(...), [$kunde['email'], ...array_column(ansprechpartner($kunde['id']), 'email')]));
    $nummern = abfrage('SELECT anfrage FROM kundennotizen WHERE kunde = ? AND anfrage IS NOT NULL', [$kunde['id']])->fetchAll(PDO::FETCH_COLUMN);
    $treffer = [];
    foreach (abfrage('SELECT * FROM anfragen ORDER BY id DESC') as $zeile) {
        $anfrage = anfrage_aufbereiten($zeile);
        if (in_array($anfrage['id'], $nummern, true) || in_array(strtolower(anfrage_wert($anfrage, 'email')), $adressen, true)) {
            $treffer[] = $anfrage;
        }
    }
    return $treffer;
}

/** Löscht die ganze Akte mit Verträgen, Terminen und Dateien. $anfragen: Nummern der Anfragen, die mit verschwinden sollen. */
function kunde_loeschen(int $id, array $anfragen = []): void
{
    $bezuege = array_column(kundendateien($id), 'bezug');
    foreach (vertraege_laden($id) as $vertrag) {
        $bezuege[] = vertrag_bezug($vertrag['id']);
    }
    $termine = array_column(termine_zum_kunden(kunde_laden($id)), 'id');
    $adressen = array_column(kundenzugaenge(kunde_laden($id)), 'email');
    foreach (abfrage('SELECT * FROM stripe_kunden WHERE kunde = ?', [$id])->fetchAll() as $bei_stripe) {
        // Löscht dort auch die gespeicherten Zahlungsarten. Belege über Zahlungen muss Stripe selbst aufbewahren.
        try {
            stripe($bei_stripe['konto'], 'DELETE', 'customers/' . $bei_stripe['nummer']);
        } catch (StripeFehler $fehler) {
            fehler_vermerken($fehler);
        }
    }
    // Überschreibt die gelöschten Daten auch in der Datei der Datenbank.
    db()->exec('PRAGMA secure_delete = ON');
    transaktion(db(), function () use ($id, $anfragen, $termine, $adressen): void {
        // Zugänge, Nachrichten und Kündigungen hängen an der Akte und verschwinden mit ihr. Rechnungen und Buchungen müssen aufbewahrt werden und bleiben.
        abfrage('DELETE FROM kunden WHERE id = ?', [$id]);
        foreach ($adressen as $adresse) {
            abfrage('DELETE FROM zugangscodes WHERE email = ?', [$adresse]);
        }
        foreach ($termine as $termin) {
            abfrage('DELETE FROM termine WHERE id = ?', [$termin]);
        }
        foreach ($anfragen as $anfrage) {
            abfrage('DELETE FROM anfragen WHERE id = ?', [$anfrage]);
        }
    });
    array_map(datei_loeschen(...), $bezuege);
}

/** Auskunft für den Kunden als eigenständige HTML-Datei. $dateien: [Dateiname in der ZIP-Datei, …]. */
function auskunft_html(array $kunde, array $anfragen, array $dateien): string
{
    $zeilen = function (array $werte): string {
        $html = '';
        foreach (array_filter($werte, fn (string $wert): bool => $wert !== '') as $name => $wert) {
            $html .= '<tr><th>' . e($name) . '</th><td>' . nl2br(e($wert)) . "</td></tr>\n";
        }
        return '<table>' . $html . "</table>\n";
    };
    $datum = fn (int $zeit): string => date('d.m.Y, H:i', $zeit) . ' Uhr';
    $stammdaten = ['Nummer' => (string) kundennummer($kunde['id'])];
    foreach (kunde_felder() as $feld => [$name]) {
        $stammdaten[$name] = $kunde[$feld];
    }
    $html = '<h2>Stammdaten</h2>' . $zeilen($stammdaten + ['Angelegt' => $datum($kunde['erstellt_am']), 'Zuletzt geändert' => $datum($kunde['geaendert_am'])]);
    foreach (ansprechpartner($kunde['id']) as $person) {
        $html .= '<h2>Ansprechpartner</h2>' . $zeilen(['Name' => $person['name'], 'Aufgabe' => $person['funktion'], 'E-Mail' => $person['email'], 'Telefon' => $person['telefon']]);
    }
    foreach (vertraege_laden($kunde['id']) as $vertrag) {
        $html .= '<h2>Vertrag: ' . e($vertrag['titel']) . '</h2>' . $zeilen(vertrag_angaben($vertrag));
    }
    foreach (abfrage('SELECT * FROM kuendigungen WHERE kunde = ? ORDER BY id', [$kunde['id']]) as $kuendigung) {
        $html .= '<h2>Kündigung vom ' . $datum($kuendigung['eingang']) . '</h2>' . $zeilen(['Text' => $kuendigung['text']]);
    }
    foreach (rechnungen_laden('kunde = ?', [$kunde['id']]) as $rechnung) {
        $html .= '<h2>Rechnung ' . e($rechnung['nummer']) . '</h2>' . $zeilen(['Datum' => tag_text($rechnung['datum']), 'Zeitraum' => rechnungszeitraum($rechnung['inhalt']), 'Betrag' => euro($rechnung['summe']),
            'Gezahlt' => euro($rechnung['gezahlt']), 'Stand' => rechnung_stand($rechnung)]);
    }
    foreach (buchhaltung_da() ? posten_zu_kunde($kunde['id']) : [] as $posten) {
        $html .= '<h2>Buchung in der Buchhaltung</h2>' . $zeilen(['Rechnung' => $posten['nummer'], 'Name' => $posten['name'], 'Text' => $posten['text'], 'Datum' => tag_text($posten['datum']), 'Betrag' => euro($posten['betrag']), 'Offen' => euro($posten['offen'])]);
    }
    foreach (buchhaltung_da() ? umsaetze_zu_kunde($kunde['id']) : [] as $umsatz) {
        $html .= '<h2>Umsatz auf dem Bankkonto</h2>' . $zeilen(['Datum' => tag_text($umsatz['tag']), 'Betrag' => euro($umsatz['betrag']), 'Name' => $umsatz['name'], 'IBAN' => iban_text($umsatz['iban']), 'Verwendungszweck' => $umsatz['zweck']]);
    }
    foreach (abfrage("SELECT einzuege.*, titel FROM einzuege JOIN vertraege ON vertraege.id = vertrag WHERE kunde = ? AND mittel <> ''", [$kunde['id']]) as $einzug) {
        $html .= '<h2>Zahlungsart</h2>' . $zeilen(['Vertrag' => $einzug['titel'], 'Zahlungsart' => einzug_text($einzug), 'Eingerichtet' => $datum($einzug['eingerichtet_am']), 'Zahlungsdienstleister' => 'Stripe, dort als ' . stripe_kunde($kunde['id'], $einzug['konto'])]);
    }
    foreach (kundenzugaenge($kunde) as $zugang) {
        $html .= '<h2>Zugang zum Kundenbereich</h2>' . $zeilen(['E-Mail' => $zugang['email'], 'Angelegt' => $datum($zugang['erstellt_am']),
            'Zuletzt angemeldet' => $zugang['zuletzt'] === null ? '' : $datum($zugang['zuletzt']), 'Gesperrt' => $zugang['gesperrt'] ? 'Ja' : 'Nein']);
    }
    foreach (array_reverse(kundennachrichten($kunde['id'])) as $nachricht) {
        $html .= '<h2>Nachricht vom ' . $datum($nachricht['zeit']) . '</h2>' . $zeilen(['Von' => $nachricht['wer'], 'Text' => $nachricht['text'], 'Datei' => $nachricht['datei'] === '' ? '' : (datei_finden($nachricht['datei'])['name'] ?? 'Gelöscht')]);
    }
    if ($vorschlag = kundenaenderung($kunde['id'])) {
        $html .= '<h2>Vorgeschlagene Kontaktdaten vom ' . $datum($vorschlag['zeit']) . '</h2>' . $zeilen(array_combine(array_map(fn (string $feld): string => kunde_felder()[$feld][0], array_keys($vorschlag['werte'])), $vorschlag['werte']));
    }
    foreach (termine_zum_kunden($kunde) as $termin) {
        $html .= '<h2>Termin: ' . e($termin['titel']) . '</h2>' . $zeilen(termin_angaben($termin));
    }
    foreach (kundennotizen($kunde['id']) as $notiz) {
        $html .= '<h2>Notiz vom ' . $datum($notiz['zeit']) . '</h2>' . $zeilen(['Text' => $notiz['text'], 'Verfasst von' => $notiz['wer']]);
    }
    foreach ($anfragen as $anfrage) {
        $werte = [];
        foreach ($anfrage['inhalt'] as $feld) {
            $werte[$feld['name']] = trim(($werte[$feld['name']] ?? '') . "\n" . anfrage_anzeigewert($feld));
        }
        $html .= '<h2>Anfrage vom ' . $datum($anfrage['zeit']) . '</h2>' . $zeilen(['Formular' => $anfrage['formular']] + $werte);
    }
    if ($dateien) {
        $html .= '<h2>Dateien</h2><ul><li>' . implode('</li><li>', array_map(e(...), $dateien)) . "</li></ul>\n";
    }
    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><title>Auskunft</title><style>body{max-width:48rem;margin:2rem auto;padding:0 1rem;font:16px/1.5 sans-serif}'
        . 'h2{margin:2rem 0 .5rem;font-size:1.1rem}th{width:12rem;text-align:left;vertical-align:top}td{overflow-wrap:anywhere}</style></head><body>'
        . '<h1>Gespeicherte Daten zu ' . e(kunde_name($kunde)) . '</h1><p>' . e(einstellung('firmenname')) . ', Stand ' . $datum(time()) . "</p>\n" . $html . '</body></html>';
}

/* ---------- Liste einlesen (CSV) ---------- */

const IMPORT_MAX_BYTES = 1024 * 1024;
const IMPORT_MAX_ZEILEN = 5000;

/** Zu welchem Feld gehört eine Beschriftung? '' heißt unbekannt, 'name' ist ein ganzer Name. */
function kundenfeld_erkennen(string $beschriftung): string
{
    $text = str_replace('-', '', adresse_aus_text($beschriftung));
    foreach ([
        'firma' => '^(firma|firmenname|unternehmen|company|organisation|betrieb)',
        'vorname' => '^(vorname|firstname|givenname)',
        'nachname' => '^(nachname|familienname|lastname|surname|zuname)',
        'name' => '^(name|ihrname|deinname|kunde|kundenname|ansprechpartner|vorundnachname|vornameundnachname|vollstaendigername|fullname)$',
        'email' => '^(e?mail|emailadresse|mailadresse)',
        'mobil' => '^(mobil|handy|mobile)',
        'telefon' => '^(tel|telefon|festnetz|phone|rufnummer)',
        'strasse' => '^(str|strasse|anschrift|adresse|street)',
        'plz' => '^(plz|postleitzahl|zip|postcode|postalcode)',
        'ort' => '^(ort|stadt|wohnort|city)',
        'land' => '^(land|country)',
    ] as $feld => $muster) {
        // „Vor- und Nachname“ beginnt wie „Vorname“, meint aber beides.
        if (preg_match('/' . $muster . '/D', $text) && !($feld !== 'name' && preg_match('/^vor(name)?und/', $text))) {
            return $feld;
        }
    }
    return '';
}

/** Aus „Name“ werden Vorname und Nachname: Das letzte Wort ist der Nachname. */
function name_aufteilen(array $werte): array
{
    $name = trim($werte['name'] ?? '');
    unset($werte['name']);
    if ($name !== '' && ($werte['nachname'] ?? '') === '') {
        $teile = preg_split('/\s+/u', $name) ?: [$name];
        $werte['nachname'] = (string) array_pop($teile);
        if (($werte['vorname'] ?? '') === '') {
            $werte['vorname'] = implode(' ', $teile);
        }
    }
    return $werte;
}

/** Liest eine CSV-Datei. Gibt [Zeilen, Fehlertext oder null] zurück, die erste Zeile enthält die Überschriften. */
function csv_lesen(string $inhalt): array
{
    $inhalt = (string) preg_replace('/^\xEF\xBB\xBF/', '', $inhalt);
    if (!mb_check_encoding($inhalt, 'UTF-8')) {
        // So speichert Excel unter Windows, wenn man nicht ausdrücklich UTF-8 wählt.
        $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    }
    $erste = (string) strtok($inhalt, "\r\n");
    $anzahl = array_map(fn (string $zeichen): int => substr_count($erste, $zeichen), [';' => ';', ',' => ',', "\t" => "\t"]);
    arsort($anzahl);
    $strom = fopen('php://temp', 'r+');
    fwrite($strom, str_replace(["\r\n", "\r"], "\n", $inhalt));
    rewind($strom);
    $zeilen = [];
    while (($zeile = fgetcsv($strom, null, (string) key($anzahl), '"', '')) !== false) {
        $zeile = array_map(fn (?string $wert): string => trim((string) $wert), $zeile);
        if (implode('', $zeile) !== '') {
            $zeilen[] = $zeile;
        }
        if (count($zeilen) > IMPORT_MAX_ZEILEN + 1) {
            return [[], 'Die Liste hat mehr als ' . IMPORT_MAX_ZEILEN . ' Zeilen. Bitte teile sie auf.'];
        }
    }
    fclose($strom);
    return count($zeilen) < 2 ? [[], 'In der Datei steht keine Liste. Die erste Zeile muss die Überschriften enthalten.'] : [$zeilen, null];
}

/**
 * Macht aus den Zeilen Kunden. $zuordnung: Spalte => Feld, 'name' oder ''. Gibt eine Liste mit ['werte', 'notiz', 'problem'] zurück.
 * Was in kein Feld passt, steht in 'notiz', damit nichts verloren geht. Zeilen mit 'problem' werden nicht angelegt.
 */
function import_auswerten(array $zeilen, array $zuordnung, string $status): array
{
    $ueberschriften = array_shift($zeilen);
    $kennung = fn (array $kunde): string => mb_strtolower(kunde_name($kunde) . '|' . $kunde['plz'] . '|' . $kunde['strasse']);
    $bekannt = $adressen = [];
    foreach (abfrage('SELECT * FROM kunden') as $kunde) {
        $bekannt[$kennung($kunde)] = true;
        $adressen[strtolower($kunde['email'])] = true;
    }
    $ergebnis = [];
    foreach ($zeilen as $zeile) {
        $roh = $rest = [];
        foreach ($zeile as $spalte => $wert) {
            $feld = $zuordnung[$spalte] ?? '';
            if ($wert === '') {
                continue;
            }
            if ($feld === '' || isset($roh[$feld])) {
                $rest[] = ($ueberschriften[$spalte] ?? 'Spalte ' . ($spalte + 1)) . ': ' . $wert;
            } else {
                $roh[$feld] = $wert;
            }
        }
        $roh = name_aufteilen($roh);
        [$werte, $fehler] = kunde_pruefen(['art' => ($roh['firma'] ?? '') === '' ? 'Privatperson' : 'Firma', 'status' => $status] + $roh);
        $name = kunde_name($werte);
        foreach (array_keys($fehler) as $feld) {
            if ($werte[$feld] !== '') {
                $rest[] = kunde_felder()[$feld][0] . ' (nicht gültig): ' . $werte[$feld];
                $werte[$feld] = '';
            }
        }
        $email = strtolower($werte['email']);
        $problem = match (true) {
            $name === '' || kunde_name($werte) === '' => 'Der Name fehlt',
            isset($bekannt[$kennung($werte)]), $email !== '' && isset($adressen[$email]) => 'Schon vorhanden',
            default => null,
        };
        $bekannt[$kennung($werte)] = true;
        $adressen[$email] = true;
        $ergebnis[] = ['werte' => $werte, 'notiz' => implode("\n", $rest), 'problem' => $problem];
    }
    return $ergebnis;
}
