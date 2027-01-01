<?php
declare(strict_types=1);

/*
 * Belege und Lieferanten der Buchhaltung. Belege liegen unverändert in daten/belege, nie über die Website erreichbar. Gehört ein Beleg
 * zu einer festen Buchung, lässt er sich nicht mehr löschen, und seine Prüfsumme steht im Verlauf.
 */

/** Endung => [Art für datei_inhalt_passt(), Typ für den Browser]. XML ist die E-Rechnung und wird nur heruntergeladen, nie angezeigt. */
const BELEG_TYPEN = [
    'pdf' => DATEI_TYPEN['pdf'], 'jpg' => DATEI_TYPEN['jpg'], 'jpeg' => DATEI_TYPEN['jpeg'], 'png' => DATEI_TYPEN['png'], 'webp' => DATEI_TYPEN['webp'],
    'xml' => ['xml', 'application/xml'],
];
/** So lange bleibt die Datei eines gelöschten Belegs liegen: Sie könnte in einer Sicherung noch vorkommen. */
const BELEG_GELOESCHT_TAGE = 367;
const BELEG_SQL = "SELECT belege.*, (SELECT MAX(buchung) FROM belegzuordnung WHERE beleg = belege.id) AS buchung,
    EXISTS (SELECT 1 FROM belegzuordnung JOIN buchungen ON buchungen.id = buchung WHERE beleg = belege.id AND status = 'fest') AS fest FROM belege";

function belege_ordner(string $unter = ''): string
{
    $ordner = daten_pfad('belege') . ($unter === '' ? '' : '/' . $unter);
    if (!is_dir($ordner) && !mkdir($ordner, 0700, true) && !is_dir($ordner)) {
        throw new RuntimeException('Der Ordner für Belege kann nicht angelegt werden.');
    }
    return $ordner;
}

/** Nimmt eine geprüfte Datei auf. Gibt [id, war schon da] zurück. $verschieben: move_uploaded_file oder beim Testen copy. */
function beleg_aufnehmen(int $firma, string $pfad, string $name, callable $verschieben): array
{
    $summe = (string) hash_file('sha256', $pfad);
    $schon = buch_abfrage('SELECT id FROM belege WHERE firma = ? AND pruefsumme = ?', [$firma, $summe])->fetchColumn();
    if ($schon !== false) {
        return [$schon, true];
    }
    $daten = erechnung_lesen($pfad, dateiendung($name));
    $groesse = (int) filesize($pfad);
    $ablage = bin2hex(random_bytes(16));
    $ziel = belege_ordner() . '/' . $ablage;
    if (!$verschieben($pfad, $ziel)) {
        throw new RuntimeException('Der Beleg kann nicht gespeichert werden.');
    }
    chmod($ziel, 0600);
    try {
        return [transaktion(buch_db(), function () use ($firma, $ablage, $name, $groesse, $summe, $daten): int {
            buch_abfrage('INSERT INTO belege (firma, ablage, name, groesse, pruefsumme, daten, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$firma, $ablage, dateiname_saeubern($name), $groesse, $summe, $daten ? buch_json($daten) : '', buch_wer(), time()]);
            $id = (int) buch_db()->lastInsertId();
            verlauf_schreiben($firma, 'Beleg hochgeladen', 'Beleg ' . $id, [], ['pruefsumme' => $summe]);
            return $id;
        }), false];
    } catch (Throwable $fehler) {
        unlink($ziel);
        throw $fehler;
    }
}

function beleg_auspacken(array $beleg): array
{
    return ['daten' => $beleg['daten'] === '' ? null : json_decode($beleg['daten'], true, 8, JSON_THROW_ON_ERROR)] + $beleg;
}

/** Mit 'buchung' (id der letzten Buchung dazu oder null) und 'fest'. */
function beleg_laden(int $firma, int $id): ?array
{
    $beleg = buch_abfrage(BELEG_SQL . ' WHERE firma = ? AND id = ?', [$firma, $id])->fetch();
    return $beleg ? beleg_auspacken($beleg) : null;
}

function belege_zu_buchung(int $buchung): array
{
    return array_map(beleg_auspacken(...), buch_abfrage(BELEG_SQL . ' WHERE id IN (SELECT beleg FROM belegzuordnung WHERE buchung = ?) ORDER BY id', [$buchung])->fetchAll());
}

/** Gibt [Belege, Anzahl aller] zurück, die neuesten zuerst. $offen: nur die im Eingang, also ohne Buchung. */
function belege_laden(int $firma, bool $offen, string $suche, int $anzahl, int $ab): array
{
    $wo = ' WHERE firma = ?' . ($offen ? ' AND NOT EXISTS (SELECT 1 FROM belegzuordnung WHERE beleg = belege.id)' : '');
    $werte = [$firma];
    if ($suche !== '') {
        $wo .= " AND (name LIKE ? ESCAPE '\\' OR id IN (SELECT beleg FROM belegzuordnung JOIN buchungen ON buchungen.id = buchung WHERE text LIKE ? ESCAPE '\\' OR belegnummer LIKE ? ESCAPE '\\'))";
        array_push($werte, ...array_fill(0, 3, '%' . addcslashes($suche, '\\%_') . '%'));
    }
    return [array_map(beleg_auspacken(...), buch_abfrage(BELEG_SQL . $wo . ' ORDER BY id DESC LIMIT ' . $anzahl . ' OFFSET ' . $ab, $werte)->fetchAll()),
        (int) buch_abfrage('SELECT COUNT(*) FROM belege' . $wo, $werte)->fetchColumn()];
}

/** Hängt Belege an eine Buchung, auch an eine feste. Von dort lassen sie sich nicht mehr entfernen. */
function belege_zuordnen(int $firma, array $belege, int $buchung): void
{
    transaktion(buch_db(), function () use ($firma, $belege, $buchung): void {
        if (!buchung_laden($firma, $buchung)) {
            throw new BuchungFehler('Diese Buchung gibt es nicht mehr.');
        }
        foreach ($belege as $id) {
            $beleg = beleg_laden($firma, $id);
            if ($beleg && buch_abfrage('INSERT OR IGNORE INTO belegzuordnung (beleg, buchung) VALUES (?, ?)', [$id, $buchung])->rowCount()) {
                verlauf_schreiben($firma, 'Beleg zugeordnet', 'Vorgang ' . $buchung, [], ['beleg' => $id, 'pruefsumme' => $beleg['pruefsumme']]);
            }
        }
    });
}

function beleg_loesen(int $firma, int $beleg, int $buchung): void
{
    transaktion(buch_db(), function () use ($firma, $beleg, $buchung): void {
        if ((buchung_laden($firma, $buchung)['status'] ?? '') !== 'entwurf') {
            throw new BuchungFehler('Der Beleg gehört zu einer festen Buchung.');
        }
        if (buch_abfrage('DELETE FROM belegzuordnung WHERE beleg = ? AND buchung = ?', [$beleg, $buchung])->rowCount()) {
            verlauf_schreiben($firma, 'Beleg entfernt', 'Vorgang ' . $buchung, ['beleg' => $beleg]);
        }
    });
}

function beleg_loeschen(int $firma, int $id): void
{
    $ablage = transaktion(buch_db(), function () use ($firma, $id): string {
        $beleg = beleg_laden($firma, $id) ?? throw new BuchungFehler('Diesen Beleg gibt es nicht mehr.');
        if ($beleg['buchung'] !== null) {
            throw new BuchungFehler($beleg['fest'] ? 'Der Beleg gehört zu einer festen Buchung und muss aufbewahrt werden.' : 'Der Beleg gehört zu einem Entwurf. Entferne ihn dort zuerst.');
        }
        buch_abfrage('DELETE FROM belege WHERE id = ?', [$id]);
        verlauf_schreiben($firma, 'Beleg gelöscht', 'Beleg ' . $id, ['name' => $beleg['name'], 'pruefsumme' => $beleg['pruefsumme']]);
        return $beleg['ablage'];
    });
    beleg_weglegen($ablage);
}

function beleg_weglegen(string $ablage): void
{
    $pfad = belege_ordner() . '/' . $ablage;
    if (is_file($pfad)) {
        touch($pfad);
        rename($pfad, belege_ordner('geloescht') . '/' . $ablage);
    }
}

/** Nach dem Zurückspielen einer Sicherung: Dateien, die wieder gebraucht werden. */
function belege_zurueckholen(): void
{
    foreach (buch_abfrage('SELECT ablage FROM belege')->fetchAll(PDO::FETCH_COLUMN) as $ablage) {
        if (!is_file(belege_ordner() . '/' . $ablage) && is_file(belege_ordner('geloescht') . '/' . $ablage)) {
            rename(belege_ordner('geloescht') . '/' . $ablage, belege_ordner() . '/' . $ablage);
        }
    }
}

/** Tägliche Aufgabe. Dateien ohne Eintrag bleiben liegen: Vielleicht wird nur gerade eine ältere Sicherung benutzt. */
function belege_aufraeumen(): void
{
    if (!buchhaltung_da()) {
        return;
    }
    // Bankdateien, bei denen niemand die Spalten zugeordnet hat, und Reste abgebrochener Übergaben.
    foreach ([...glob(daten_pfad('bankdatei-') . '*') ?: [], ...glob(daten_pfad('uebergabe-') . '*') ?: []] as $pfad) {
        if (filemtime($pfad) < time() - 86400) {
            unlink($pfad);
        }
    }
    foreach (glob(belege_ordner('geloescht') . '/*') ?: [] as $pfad) {
        if (filemtime($pfad) < time() - BELEG_GELOESCHT_TAGE * 86400) {
            unlink($pfad);
        }
    }
}

/** Sind die Dateien aller Belege noch da und unverändert? Den Inhalt prüft die tägliche Aufgabe jeden Tag bei einem anderen Dreißigstel, $alle prüft alles. */
function belege_pruefen(bool $alle): array
{
    $probleme = [];
    foreach (buch_abfrage('SELECT belege.*, firmen.name AS firmenname FROM belege JOIN firmen ON firmen.id = firma ORDER BY belege.id') as $beleg) {
        $pfad = belege_ordner() . '/' . $beleg['ablage'];
        if (!is_file($pfad) || filesize($pfad) !== $beleg['groesse'] || (($alle || $beleg['id'] % 30 === (int) date('z') % 30) && !hash_equals($beleg['pruefsumme'], (string) hash_file('sha256', $pfad)))) {
            $probleme[] = $beleg['firmenname'] . ': Der Beleg ' . $beleg['id'] . (is_file($pfad) ? ' wurde verändert.' : ' fehlt im Speicher.');
        }
    }
    return array_slice($probleme, 0, 20);
}

/* ---------- Lieferanten ---------- */

/** [id => Lieferant] nach Name. */
function lieferanten(int $firma): array
{
    return array_column(buch_abfrage('SELECT * FROM lieferanten WHERE firma = ? ORDER BY name', [$firma])->fetchAll(), null, 'id');
}

function lieferant_laden(int $firma, int $id): ?array
{
    return buch_abfrage('SELECT * FROM lieferanten WHERE firma = ? AND id = ?', [$firma, $id])->fetch() ?: null;
}

/** Sucht nach USt-IdNr., IBAN oder Name, in dieser Reihenfolge. */
function lieferant_finden(int $firma, string $name, string $ustid = '', string $iban = ''): ?array
{
    $klein = mb_strtolower($name);
    $gefunden = [];
    foreach (lieferanten($firma) as $lieferant) {
        $rang = match (true) {
            $ustid !== '' && $lieferant['ustid'] === $ustid => 0,
            $iban !== '' && $lieferant['iban'] === $iban => 1,
            $klein !== '' && mb_strtolower($lieferant['name']) === $klein => 2,
            default => null,
        };
        if ($rang !== null) {
            $gefunden[$rang] ??= $lieferant;
        }
    }
    ksort($gefunden);
    return current($gefunden) ?: null;
}

/** Legt einen Lieferanten an ($alt null) oder ändert ihn. Gibt die id zurück. */
function lieferant_speichern(int $firma, ?array $alt, array $werte): int
{
    return transaktion(buch_db(), function () use ($firma, $alt, $werte): int {
        $spalten = array_keys($werte);
        if ($alt) {
            buch_abfrage('UPDATE lieferanten SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $alt['id']]);
        } else {
            buch_abfrage('INSERT INTO lieferanten (firma, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')', [$firma, ...array_values($werte)]);
        }
        $id = $alt['id'] ?? (int) buch_db()->lastInsertId();
        $vorher = $alt ? array_intersect_key($alt, $werte) : [];
        if ($vorher != $werte) {
            verlauf_schreiben($firma, $alt ? 'Lieferant geändert' : 'Lieferant angelegt', 'Lieferant ' . $id, array_diff_assoc($vorher, $werte), array_diff_assoc($werte, $vorher));
        }
        return $id;
    });
}

/** Buchungen und offene Rechnungen behalten den Namen. */
function lieferant_loeschen(int $firma, array $lieferant): void
{
    transaktion(buch_db(), function () use ($firma, $lieferant): void {
        buch_abfrage('DELETE FROM lieferanten WHERE id = ? AND firma = ?', [$lieferant['id'], $firma]);
        verlauf_schreiben($firma, 'Lieferant gelöscht', 'Lieferant ' . $lieferant['id'], ['name' => $lieferant['name']]);
    });
}

/** Belegnummer zum Vergleichen: „RE-7“, „re 7“ und „RE7“ sind dieselbe. Ohne Ziffer ist es keine Rechnungsnummer. */
function belegnummer_schlicht(string $nummer): string
{
    $nummer = mb_strtoupper((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $nummer));
    return preg_match('/\d/', $nummer) === 1 ? $nummer : '';
}

/** Alle gültigen Rechnungen einer Firma nach Belegnummer, auch Entwürfe: [Nummer => [['id', 'art', 'lieferant', 'name', 'betrag'], …]]. */
function rechnungsnummern(int $firma): array
{
    $nummern = [];
    foreach (buch_abfrage("SELECT * FROM (SELECT id, belegnummer, json_extract(eingabe, '$.art') AS art, json_extract(eingabe, '$.lieferant') AS lieferant, COALESCE(json_extract(eingabe, '$.name'), '') AS name,
            (SELECT SUM(soll) FROM zeilen WHERE buchung = b.id) AS betrag FROM buchungen AS b WHERE firma = ? AND belegnummer <> '' AND storno_zu IS NULL AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id))
            WHERE art IN ('einnahme', 'ausgabe', 'fach') ORDER BY id", [$firma]) as $eine) {
        if (($nummer = belegnummer_schlicht($eine['belegnummer'])) !== '') {
            $nummern['n' . $nummer][] = $eine;
        }
    }
    return $nummern;
}

/**
 * Andere gültige Buchungen, hinter denen dieselbe Rechnung stecken kann. Eigene Rechnungsnummern gibt es nur einmal, bei Ausgaben
 * muss auch der Lieferant passen oder, wenn er irgendwo fehlt, der Betrag.
 */
function doppelte_rechnungen(int $firma, array $buchung, ?array $nummern = null): array
{
    $gleiche = ($nummer = belegnummer_schlicht($buchung['belegnummer'])) === '' ? [] : ($nummern ?? rechnungsnummern($firma))['n' . $nummer] ?? [];
    $diese = current(array_filter($gleiche, fn (array $eine): bool => $eine['id'] === $buchung['id']));
    if (!$diese) {
        return [];
    }
    $name = fn (array $eine): string => mb_strtolower(trim($eine['name']));
    return array_values(array_filter($gleiche, fn (array $eine): bool => $eine['id'] !== $diese['id'] && match (true) {
        $eine['art'] !== $diese['art'] && !in_array('fach', [$eine['art'], $diese['art']], true) => false,
        $eine['art'] === 'einnahme' && $diese['art'] === 'einnahme' => true,
        $eine['lieferant'] !== null && $diese['lieferant'] !== null => $eine['lieferant'] === $diese['lieferant'],
        $name($eine) !== '' && $name($diese) !== '' => $name($eine) === $name($diese),
        default => $eine['betrag'] === $diese['betrag'],
    }));
}
