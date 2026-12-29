<?php
declare(strict_types=1);

/*
 * Termine, Terminarten, Kalender und freie Zeiten. Was auf der Website gebucht wird, ist immer erst eine Anfrage.
 * Sie hält den Zeitpunkt frei und wird erst durch die Bestätigung im Backend zum Termin. E-Mails stehen in terminpost.php.
 */

const TERMIN_STATUS = ['anfrage' => 'Anfrage', 'bestaetigt' => 'Bestätigt', 'abgelehnt' => 'Abgelehnt', 'abgesagt' => 'Abgesagt', 'nicht_erschienen' => 'Nicht erschienen', 'gesperrt' => 'Gesperrt'];
const TERMIN_ORTE = ['Telefon', 'Vor Ort', 'Videogespräch'];
const TERMIN_TAKTE = ['15 Minuten' => 15, '30 Minuten' => 30, '60 Minuten' => 60];
const TERMIN_VORLAUF = ['Kein Vorlauf' => 0, '2 Stunden vorher' => 2, '12 Stunden vorher' => 12, '24 Stunden vorher' => 24, '2 Tage vorher' => 48, '7 Tage vorher' => 168];
const TERMIN_VORAUS = ['2 Wochen' => 14, '4 Wochen' => 28, '2 Monate' => 60, '3 Monate' => 90, '6 Monate' => 180];
/** Auswahl unter „Einstellungen“ => Monate. */
const TERMIN_FRISTEN = ['Nach 3 Monaten' => 3, 'Nach 6 Monaten' => 6, 'Nach 12 Monaten' => 12, 'Nach 24 Monaten' => 24];
/** Farben im Kalender, dazu gehören die Klassen farbe-… in admin.css. Rot fehlt: Es steht immer für „noch nicht bestätigt“. */
const TERMIN_FARBEN = ['Blau', 'Türkis', 'Grün', 'Gelb', 'Braun', 'Violett'];
const TERMIN_TAGE = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];
const TERMINE_MAX_OFFEN = 3;

/* ---------- Kalender ---------- */

function kalender_alle(): array
{
    $alle = [];
    foreach (abfrage('SELECT * FROM kalender ORDER BY name COLLATE NOCASE, id') as $zeile) {
        $alle[$zeile['id']] = ['zeiten' => json_decode($zeile['zeiten'], true, 8, JSON_THROW_ON_ERROR)] + $zeile;
    }
    return $alle;
}

/**
 * Buchbare Zeiten aus dem Formular: $eingaben[Wochentag] = [von, bis, von, bis]. Gibt [Zeiten, Fehlertexte nach Wochentag] zurück.
 */
function kalenderzeiten_pruefen(mixed $eingaben): array
{
    $zeiten = $fehler = [];
    foreach (TERMIN_TAGE as $tag => $name) {
        $werte = array_map(fn (int $i): mixed => $eingaben[$tag][$i] ?? '', range(0, 3));
        $fenster = [];
        foreach (array_chunk($werte, 2) as [$von, $bis]) {
            if ($von === '' && $bis === '') {
                continue;
            }
            if (!ist_uhrzeit($von) || !ist_uhrzeit($bis) || $von >= $bis) {
                $fehler[$tag] = 'Bitte Anfang und Ende eingeben, das Ende nach dem Anfang.';
                continue;
            }
            $fenster[] = [$von, $bis];
        }
        sort($fenster);
        if (!isset($fehler[$tag]) && count($fenster) === 2 && $fenster[0][1] > $fenster[1][0]) {
            $fehler[$tag] = 'Die beiden Zeiten überschneiden sich.';
        }
        if ($fenster) {
            $zeiten[$tag] = $fenster;
        }
    }
    return [$zeiten, $fehler];
}

function ist_uhrzeit(mixed $wert): bool
{
    return is_string($wert) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $wert) === 1;
}

/* ---------- Terminarten ---------- */

function terminart_felder(): array
{
    $minuten = ['/^([5-9]|[1-9]\d|[1-3]\d\d|4[0-7]\d|480)$/D', 'Bitte eine Zahl von 5 bis 480 eingeben.'];
    return [
        'name' => ['Name', 'text', 'pflicht' => true, 'max' => 80, 'hilfe' => 'Zum Beispiel „Beratung“ oder „Haarschnitt“.'],
        'beschreibung' => ['Beschreibung', 'mehrzeilig', 'max' => 500, 'hilfe' => 'Steht auf der Website unter dem Namen.'],
        'dauer' => ['Dauer in Minuten', 'text', 'pflicht' => true, 'standard' => '30', 'muster' => $minuten],
        'pause' => ['Pause danach in Minuten', 'text', 'muster' => ['/^\d{1,3}$/D', 'Bitte nur die Zahl eingeben, zum Beispiel 15.'], 'hilfe' => 'Bleibt nach jedem Termin frei. Leer lassen, wenn du keine brauchst.'],
        'takt' => ['Mögliche Anfangszeiten alle', 'auswahl', 'optionen' => array_keys(TERMIN_TAKTE), 'pflicht' => true, 'standard' => '30 Minuten'],
        'ort' => ['Wo findet der Termin statt?', 'auswahl', 'optionen' => TERMIN_ORTE, 'pflicht' => true, 'hilfe' => 'Bei „Telefon“ muss der Besucher seine Nummer angeben.'],
        'ort_angabe' => ['Adresse oder Link', 'text', 'max' => 300, 'hilfe' => 'Steht in der Bestätigung. Vor Ort gilt ohne Angabe die Anschrift aus den Firmendaten.'],
        'farbe' => ['Farbe im Kalender', 'auswahl', 'optionen' => TERMIN_FARBEN, 'pflicht' => true, 'standard' => 'Blau'],
        'vorlauf' => ['Buchbar bis', 'auswahl', 'optionen' => array_keys(TERMIN_VORLAUF), 'pflicht' => true, 'standard' => '24 Stunden vorher'],
        'voraus' => ['Wie weit im Voraus?', 'auswahl', 'optionen' => array_keys(TERMIN_VORAUS), 'pflicht' => true, 'standard' => '2 Monate'],
        'online' => ['Auf der Website anbieten', 'schalter', 'standard' => '1'],
    ];
}

/** Zahlen aus der Datenbank => Auswahl im Formular. */
function terminart_formularwerte(array $art): array
{
    return ['takt' => (string) array_search($art['takt'], TERMIN_TAKTE, true), 'vorlauf' => (string) array_search($art['vorlauf'], TERMIN_VORLAUF, true),
        'voraus' => (string) array_search($art['voraus'], TERMIN_VORAUS, true), 'pause' => $art['pause'] ? (string) $art['pause'] : '',
        'dauer' => (string) $art['dauer'], 'online' => (string) $art['online']] + $art;
}

/** Alle Terminarten mit 'kalender' (Nummern). $nur_online: nur, was Besucher buchen können. */
function terminarten(bool $nur_online = false): array
{
    $arten = [];
    foreach (abfrage('SELECT * FROM terminarten' . ($nur_online ? ' WHERE online = 1' : '') . ' ORDER BY name COLLATE NOCASE, id') as $zeile) {
        $arten[$zeile['id']] = $zeile + ['kalender' => []];
    }
    foreach (abfrage('SELECT * FROM terminart_kalender ORDER BY kalender') as $zeile) {
        if (isset($arten[$zeile['terminart']])) {
            $arten[$zeile['terminart']]['kalender'][] = $zeile['kalender'];
        }
    }
    return $nur_online ? array_filter($arten, fn (array $art): bool => $art['kalender'] !== []) : $arten;
}

/** $werte kommen aus terminart_felder(), $kalender sind Nummern. Gibt die id zurück. */
function terminart_speichern(?int $id, array $werte, array $kalender): int
{
    $werte = ['dauer' => (int) $werte['dauer'], 'pause' => (int) $werte['pause'], 'takt' => TERMIN_TAKTE[$werte['takt']], 'vorlauf' => TERMIN_VORLAUF[$werte['vorlauf']],
        'voraus' => TERMIN_VORAUS[$werte['voraus']], 'online' => (int) $werte['online']] + array_intersect_key($werte, terminart_felder());
    return transaktion(db(), function () use ($id, $werte, $kalender): int {
        $id = zeile_speichern('terminarten', $id, $werte);
        abfrage('DELETE FROM terminart_kalender WHERE terminart = ?', [$id]);
        foreach ($kalender as $nummer) {
            abfrage('INSERT INTO terminart_kalender (terminart, kalender) VALUES (?, ?)', [$id, $nummer]);
        }
        return $id;
    });
}

/** Legt eine Zeile an ($id null) oder ändert sie. Die Spalten stehen fest im Code, nie aus einer Eingabe. */
function zeile_speichern(string $tabelle, ?int $id, array $werte): int
{
    $spalten = array_keys($werte);
    if ($id === null) {
        abfrage("INSERT INTO $tabelle (" . implode(', ', $spalten) . ') VALUES (' . implode(', ', array_fill(0, count($spalten), '?')) . ')', array_values($werte));
        return (int) db()->lastInsertId();
    }
    abfrage("UPDATE $tabelle SET " . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $id]);
    return $id;
}

/* ---------- Freie Zeiten ---------- */

/** Belegte Abschnitte [von, bis] eines Kalenders samt Pausen. $ohne: Termin, der nicht zählt, weil er verschoben wird. */
function belegte_zeiten(int $kalender, int $von, int $bis, int $ohne = 0): array
{
    $belegt = [];
    // Etwas Rand, damit auch Pausen am Anfang und Ende stimmen.
    foreach (abfrage(
        "SELECT beginn, ende, pause, wunsch FROM termine WHERE id <> ? AND (kalender = ? OR (kalender IS NULL AND status = 'gesperrt'))
         AND status IN ('anfrage', 'bestaetigt', 'gesperrt') AND ((beginn < ? AND ende > ?) OR (wunsch < ? AND wunsch > ?))",
        [$ohne, $kalender, $bis + 86400, $von - 86400, $bis + 86400, $von - 86400]
    ) as $zeile) {
        $pause = $zeile['pause'] * 60;
        $belegt[] = [$zeile['beginn'], $zeile['ende'] + $pause];
        if ($zeile['wunsch'] !== null) {
            $belegt[] = [$zeile['wunsch'], $zeile['wunsch'] + $zeile['ende'] - $zeile['beginn'] + $pause];
        }
    }
    return $belegt;
}

function ist_belegt(array $belegt, int $von, int $bis): bool
{
    foreach ($belegt as [$anfang, $ende]) {
        if ($von < $ende && $bis > $anfang) {
            return true;
        }
    }
    return false;
}

/**
 * Freie Anfangszeiten an einem Tag: Zeitpunkt => Nummern der freien Kalender.
 * $regeln: dauer, pause, takt, vorlauf und voraus wie bei einer Terminart.
 */
function freie_zeiten(array $kalender, array $regeln, string $tag, int $ohne = 0): array
{
    [$jahr, $monat, $im_monat] = array_map(intval(...), explode('-', $tag));
    $beginn = mktime(0, 0, 0, $monat, $im_monat, $jahr);
    $fruehestens = time() + $regeln['vorlauf'] * 3600;
    $spaetestens = mktime(0, 0, 0, (int) date('n'), (int) date('j') + $regeln['voraus'] + 1, (int) date('Y'));
    if ($beginn >= $spaetestens || $beginn + 90000 < $fruehestens) {
        return [];
    }
    $frei = [];
    foreach ($kalender as $eintrag) {
        $fenster = $eintrag['zeiten'][date('N', $beginn)] ?? [];
        $belegt = $fenster ? belegte_zeiten($eintrag['id'], $beginn, $beginn + 90000, $ohne) : [];
        foreach ($fenster as [$von, $bis]) {
            // In Minuten ab Mitternacht und erst dann in einen Zeitpunkt umgerechnet: So stimmt es auch bei der Zeitumstellung.
            $minuten = fn (string $uhr): int => (int) substr($uhr, 0, 2) * 60 + (int) substr($uhr, 3);
            for ($minute = $minuten($von); $minute + $regeln['dauer'] <= $minuten($bis); $minute += $regeln['takt']) {
                $zeit = mktime(0, $minute, 0, $monat, $im_monat, $jahr);
                if ($zeit >= $fruehestens && !ist_belegt($belegt, $zeit, $zeit + ($regeln['dauer'] + $regeln['pause']) * 60)) {
                    $frei[$zeit][] = $eintrag['id'];
                }
            }
        }
    }
    ksort($frei);
    return $frei;
}

/** Die nächsten Tage mit freien Zeiten: Tag => freie_zeiten(). */
function freie_tage(array $kalender, array $regeln, int $ueberspringen, int $anzahl, int $ohne = 0): array
{
    $tage = [];
    for ($i = 0; $i <= $regeln['voraus'] && count($tage) < $ueberspringen + $anzahl; $i++) {
        $tag = date('Y-m-d', mktime(12, 0, 0, (int) date('n'), (int) date('j') + $i, (int) date('Y')));
        if ($zeiten = freie_zeiten($kalender, $regeln, $tag, $ohne)) {
            $tage[$tag] = $zeiten;
        }
    }
    return array_slice($tage, $ueberspringen);
}

/** Bei mehreren freien Kalendern der mit den wenigsten Terminen an diesem Tag. */
function kalender_auswaehlen(array $nummern, int $zeit): int
{
    $tag = strtotime('today', $zeit);
    $anzahl = [];
    foreach ($nummern as $nummer) {
        $anzahl[$nummer] = (int) abfrage("SELECT COUNT(*) FROM termine WHERE kalender = ? AND status IN ('anfrage', 'bestaetigt') AND beginn >= ? AND beginn < ?", [$nummer, $tag, $tag + 86400])->fetchColumn();
    }
    asort($anzahl);
    return array_key_first($anzahl);
}

/* ---------- Termine ---------- */

function termin_laden(int $id): ?array
{
    return abfrage('SELECT * FROM termine WHERE id = ?', [$id])->fetch() ?: null;
}

/** Alles in diesem Zeitraum, auch gesperrte Zeiten, ohne Abgelehntes und Abgesagtes. $kalender 0 heißt alle. */
function termine_im_zeitraum(int $von, int $bis, int $kalender = 0): array
{
    return abfrage(
        "SELECT * FROM termine WHERE status NOT IN ('abgelehnt', 'abgesagt') AND beginn < ? AND ende > ?"
            . ($kalender ? ' AND (kalender = ? OR kalender IS NULL)' : '') . ' ORDER BY beginn, id',
        $kalender ? [$bis, $von, $kalender] : [$bis, $von]
    )->fetchAll();
}

/** Worüber noch zu entscheiden ist: neue Anfragen und Wünsche nach einem anderen Zeitpunkt. */
function termine_offen(): array
{
    return abfrage("SELECT * FROM termine WHERE (status = 'anfrage' AND beginn > :jetzt) OR (status = 'bestaetigt' AND wunsch > :jetzt) ORDER BY COALESCE(wunsch, beginn), id", ['jetzt' => time()])->fetchAll();
}

function termine_naechste(int $anzahl): array
{
    return abfrage("SELECT * FROM termine WHERE status = 'bestaetigt' AND ende > ? ORDER BY beginn, id LIMIT ?", [time(), $anzahl])->fetchAll();
}

/** Alle Wörter müssen vorkommen. Die neuesten zuerst, höchstens 100. */
function termine_suchen(string $suche): array
{
    $woerter = preg_split('/\s+/u', mb_strtolower($suche), flags: PREG_SPLIT_NO_EMPTY) ?: [];
    $treffer = [];
    foreach (abfrage("SELECT * FROM termine WHERE status <> 'gesperrt' ORDER BY beginn DESC, id DESC") as $termin) {
        $text = mb_strtolower(implode("\n", [$termin['titel'], $termin['name'], $termin['email'], $termin['telefon'], date('d.m.Y', $termin['beginn']), TERMIN_STATUS[$termin['status']]]));
        if (!array_filter($woerter, fn (string $wort): bool => !str_contains($text, $wort))) {
            $treffer[] = $termin;
            if (count($treffer) >= 100) {
                break;
            }
        }
    }
    return $treffer;
}

/** Termine, die einer Akte zugeordnet sind oder von einer E-Mail-Adresse daraus kamen. */
function termine_zum_kunden(array $kunde): array
{
    $adressen = array_filter(array_map(strtolower(...), [$kunde['email'], ...array_column(ansprechpartner($kunde['id']), 'email')]));
    return array_values(array_filter(
        abfrage("SELECT * FROM termine WHERE status <> 'gesperrt' ORDER BY beginn DESC, id DESC")->fetchAll(),
        fn (array $termin): bool => $termin['kunde'] === $kunde['id'] || ($termin['kunde'] === null && in_array(strtolower($termin['email']), $adressen, true))
    ));
}

/** Verschiebt einen Termin auf den gewünschten Zeitpunkt, die Dauer bleibt gleich. false, wenn sich inzwischen etwas geändert hat. */
function termin_verschieben(array $termin, int $beginn): bool
{
    return abfrage(
        "UPDATE termine SET beginn = ?, ende = ?, wunsch = NULL, folge = folge + 1, erinnert = ? WHERE id = ? AND status = 'bestaetigt' AND wunsch = ?",
        [$beginn, $beginn + $termin['ende'] - $termin['beginn'], (int) termin_steht_kurz_bevor($beginn), $termin['id'], $beginn]
    )->rowCount() === 1;
}

/** Heute oder morgen: Dann kommt nach einer Bestätigung nicht gleich noch eine Erinnerung. */
function termin_steht_kurz_bevor(int $beginn): bool
{
    return $beginn < strtotime('tomorrow +1 day');
}

/** Tägliche Aufgabe. Ohne gültige Auswahl wird nichts gelöscht. */
function alte_termine_loeschen(): void
{
    $monate = TERMIN_FRISTEN[einstellung('termin_frist')] ?? null;
    if ($monate !== null) {
        abfrage('DELETE FROM termine WHERE ende < ? AND (wunsch IS NULL OR wunsch < ?)', [strtotime('-' . $monate . ' months'), time()]);
    }
}

/* ---------- Texte ---------- */

/** Zum Beispiel „Montag, 4. Januar 2027“. */
function tag_lang(int $zeit): string
{
    $monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    return TERMIN_TAGE[(int) date('N', $zeit)] . ', ' . date('j. ', $zeit) . $monate[(int) date('n', $zeit) - 1] . date(' Y', $zeit);
}

/** Zum Beispiel „Montag, 4. Januar 2027, 10:00 bis 10:30 Uhr“. */
function zeitraum_text(int $beginn, int $ende): string
{
    return tag_lang($beginn) . ', ' . (date('Y-m-d', $beginn) === date('Y-m-d', $ende)
        ? date('H:i', $beginn) . ' bis ' . date('H:i', $ende) . ' Uhr'
        : date('H:i', $beginn) . ' Uhr bis ' . tag_lang($ende) . ', ' . date('H:i', $ende) . ' Uhr');
}

function termin_zeit(array $termin): string
{
    return zeitraum_text($termin['beginn'], $termin['ende']);
}

function dauer_text(int $minuten): string
{
    return $minuten === 60 ? '1 Stunde' : ($minuten % 60 === 0 ? $minuten / 60 . ' Stunden' : $minuten . ' Minuten');
}

/** Alle Angaben zu einem Termin für die Auskunft: [Name => Text]. */
function termin_angaben(array $termin): array
{
    return ['Zeit' => termin_zeit($termin), 'Status' => TERMIN_STATUS[$termin['status']], 'Gewünschter neuer Beginn' => $termin['wunsch'] ? tag_lang($termin['wunsch']) . date(', H:i', $termin['wunsch']) . ' Uhr' : '',
        'Ort' => implode(', ', array_filter([$termin['ort'], $termin['ort_angabe']])), 'Name' => $termin['name'], 'E-Mail' => $termin['email'], 'Telefon' => $termin['telefon'],
        'Nachricht' => $termin['nachricht'], 'Notiz' => $termin['notiz'], 'Eingetragen' => date('d.m.Y, H:i', $termin['erstellt_am']) . ' Uhr'];
}
