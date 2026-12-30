<?php
declare(strict_types=1);

/*
 * Mehrere Websites im Blick behalten. Jedes Backend kann beides, anfangs ist beides aus:
 * 1. Überwachung erlauben: Unter „System“ entsteht ein Code. Wer ihn hat, bekommt über admin/zustand.php technische Angaben zu lesen, sonst nichts.
 * 2. Andere Websites überwachen: Unter „Websites“ trägt man diese Codes ein.
 * Übertragen werden nie Inhalte, Namen oder Fehlertexte. Ändern lässt sich darüber nichts, auch Updates startet man nur im Backend selbst.
 */

/** Ein Code besteht aus der Adresse und einem Schlüssel: https://example.com#Schlüssel */
const WEBSITE_CODE = '~^(https://[a-z0-9-]+(?:\.[a-z0-9-]+)+|http://(?:127\.0\.0\.1|localhost):\d{2,5})#([A-Za-z0-9_-]{43})$~D';
/** So lange gilt eine Prüfung beim Öffnen der Seite als frisch, in Sekunden. */
const WEBSITE_FRISCH = 300;

/* ---------- Diese Website: Überwachung erlauben ---------- */

function ueberwachung_datei(string $name): array
{
    $datei = daten_pfad($name);
    $inhalt = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return is_array($inhalt) ? $inhalt : [];
}

/** ['hash', 'seit'] oder null, wenn sie nicht erlaubt ist. */
function ueberwachung(): ?array
{
    $werte = ueberwachung_datei('ueberwachung.json');
    return isset($werte['hash'], $werte['seit']) ? $werte : null;
}

/** Gibt den Code zurück. Er ist nur jetzt lesbar, gespeichert wird eine Prüfsumme. Ein älterer Code gilt danach nicht mehr. */
function ueberwachung_erlauben(): string
{
    $schluessel = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    ueberwachung_beenden();
    if (file_put_contents(daten_pfad('ueberwachung.json'), json_encode(['hash' => hash('sha256', $schluessel), 'seit' => time()], JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException('Der Code für die Überwachung kann nicht gespeichert werden.');
    }
    return basis_adresse() . '#' . $schluessel;
}

function ueberwachung_beenden(): void
{
    foreach (['ueberwachung.json', 'ueberwachung-stand.json'] as $name) {
        if (is_file(daten_pfad($name))) {
            unlink(daten_pfad($name));
        }
    }
}

/** Technische Angaben für admin/zustand.php oder null, wenn der Schlüssel nicht passt. Braucht systempruefung.php und php_version.php. */
function zustand_melden(string $schluessel): ?array
{
    $erlaubt = ueberwachung();
    if ($erlaubt === null || !hash_equals($erlaubt['hash'], hash('sha256', $schluessel))) {
        return null;
    }
    $stand = ueberwachung_datei('ueberwachung-stand.json') + ['geprueft' => 0, 'offen' => []];
    // Die Systemprüfung fragt auch das DNS ab und kann dauern. Einmal in der Stunde reicht.
    if ($stand['geprueft'] < time() - 3600) {
        $stand = ['geprueft' => time(), 'offen' => array_column(array_filter(system_pruefen(), fn (array $punkt): bool => !$punkt[0]), 1)];
    }
    file_put_contents(daten_pfad('ueberwachung-stand.json'), json_encode(['abgefragt' => time()] + $stand, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), LOCK_EX);
    return [
        'version' => VERSION,
        'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
        'php_gut' => php_zustand()['gut'],
        'sicherung' => current(sicherungen())['zeit'] ?? 0,
        'fehler' => count(array_filter(fehler_lesen(), fn (array $eintrag): bool => $eintrag['zeit'] >= time() - 86400)),
        'offen' => $stand['offen'],
        'wartung' => wartung_aktiv(),
    ];
}

/* ---------- Andere Websites überwachen ---------- */

function website_auspacken(array $zeile): array
{
    return ['stand' => json_decode($zeile['stand'], true, 5, JSON_THROW_ON_ERROR)] + $zeile;
}

function website_laden(int $id): ?array
{
    $zeile = abfrage('SELECT * FROM websites WHERE id = ?', [$id])->fetch();
    return $zeile ? website_auspacken($zeile) : null;
}

/** Alle Websites mit 'probleme'. Was dringend ist, steht oben. */
function websites_laden(): array
{
    $websites = array_map(function (array $zeile): array {
        $website = website_auspacken($zeile);
        return $website + ['probleme' => website_probleme($website)];
    }, abfrage('SELECT * FROM websites ORDER BY name COLLATE NOCASE, id')->fetchAll());
    $rang = fn (array $website): int => isset($website['probleme']['ausfall']) ? 0 : (website_dringend($website) ? 1 : ($website['probleme'] ? 2 : 3));
    usort($websites, fn (array $a, array $b): int => $rang($a) <=> $rang($b));
    return $websites;
}

function websites_vorhanden(): bool
{
    return (bool) abfrage('SELECT EXISTS (SELECT 1 FROM websites)')->fetchColumn();
}

/** Liest einen eingefügten Code: ['adresse', 'code'] oder null. */
function website_code_lesen(string $code): ?array
{
    return preg_match(WEBSITE_CODE, trim($code), $teile) && (ist_lokal() || str_starts_with($teile[1], 'https://')) ? ['adresse' => $teile[1], 'code' => $teile[2]] : null;
}

/** Übernimmt aus der Antwort einer Website nur, was erwartet wird. */
function website_antwort_lesen(string $antwort): ?array
{
    $daten = json_decode($antwort, true, 4);
    if (!is_array($daten) || !preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/D', is_string($daten['version'] ?? null) ? $daten['version'] : '')) {
        return null;
    }
    $offen = array_filter(is_array($daten['offen'] ?? null) ? $daten['offen'] : [], is_string(...));
    return [
        'version' => $daten['version'],
        'php' => preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/D', is_string($daten['php'] ?? null) ? $daten['php'] : '') ? $daten['php'] : '',
        'php_gut' => ($daten['php_gut'] ?? false) === true,
        'sicherung' => is_int($daten['sicherung'] ?? null) ? min(time(), max(0, $daten['sicherung'])) : 0,
        'fehler' => is_int($daten['fehler'] ?? null) ? max(0, $daten['fehler']) : 0,
        'offen' => array_map(fn (string $name): string => mb_strimwidth(mb_scrub($name), 0, 60, '…'), array_slice(array_values($offen), 0, 30)),
        'wartung' => ($daten['wartung'] ?? false) === true,
    ];
}

/** Ruft die Startseite und die technischen Angaben ab. Gibt false zurück, wenn die Website nicht läuft. */
function website_pruefen(array $website): bool
{
    // Der Aufruf der Startseite stößt dort auch die täglichen Aufgaben an und zählt nicht als Besuch.
    [$start] = adresse_abrufen($website['adresse'] . '/', [], 5_000_000, 12);
    [$antwort, $inhalt] = adresse_abrufen($website['adresse'] . '/admin/zustand.php', ['X-Ueberwachung: ' . $website['code']], 20_000, 12);
    $daten = $antwort === 200 ? website_antwort_lesen($inhalt) : null;
    $laeuft = $daten && $daten['wartung'] ? $start !== 0 : $start !== 0 && $start !== 404 && $start < 500;
    // Fehlen die Angaben gerade, bleiben die letzten bekannten stehen.
    $stand = ['start' => $start, 'antwort' => $antwort, 'angaben' => $daten !== null, 'daten' => $daten ?? $website['stand']['daten'] ?? null];
    abfrage('UPDATE websites SET geprueft_am = ?, ausfall_seit = ?, stand = ? WHERE id = ? AND code = ?',
        [time(), $laeuft ? 0 : ($website['ausfall_seit'] ?: time()), json_encode($stand, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $website['id'], $website['code']]);
    return $laeuft;
}

/** [Art => [dringend, Text]], das Wichtigste zuerst. Leer, wenn alles in Ordnung ist. */
function website_probleme(array $website): array
{
    $daten = $website['stand']['daten'] ?? null;
    if (!$website['geprueft_am']) {
        return ['neu' => [false, 'Noch nicht geprüft']];
    }
    if ($website['ausfall_seit']) {
        return ['ausfall' => [true, 'Nicht erreichbar seit ' . zeitpunkt_text($website['ausfall_seit'])]];
    }
    if (!$website['stand']['angaben']) {
        return ['angaben' => [true, $website['stand']['antwort'] === 404 ? 'Code gilt nicht mehr' : 'Backend antwortet nicht']];
    }
    $neueste = max_version(VERSION, version_stand()['version']);
    return array_filter([
        // Am ersten Tag gibt es oft noch keine Sicherung.
        'sicherung' => $daten['sicherung'] < time() - 2 * 86400 ? [$website['angelegt_am'] < time() - 86400, 'Keine aktuelle Sicherung'] : null,
        'wartung' => $daten['wartung'] ? [false, 'Wartungsmodus an'] : null,
        'update' => version_compare($daten['version'], $neueste, '<') ? [false, 'Update verfügbar'] : null,
        'php' => $daten['php_gut'] ? null : [false, 'PHP-Version prüfen'],
        'fehler' => $daten['fehler'] ? [false, $daten['fehler'] === 1 ? '1 Fehler seit gestern' : $daten['fehler'] . ' Fehler seit gestern'] : null,
        'system' => $daten['offen'] ? [false, count($daten['offen']) === 1 ? '1 Punkt der Systemprüfung offen' : count($daten['offen']) . ' Punkte der Systemprüfung offen'] : null,
    ]);
}

function website_dringend(array $website): bool
{
    return in_array(true, array_column($website['probleme'], 0), true);
}

function max_version(string $a, string $b): string
{
    return $b !== '' && version_compare($b, $a, '>') ? $b : $a;
}

function zeitpunkt_text(int $zeit): string
{
    $tag = date('Y-m-d', $zeit);
    return ($tag === date('Y-m-d') ? '' : ($tag === date('Y-m-d', strtotime('yesterday')) ? 'gestern, ' : date('d.m.Y, ', $zeit))) . date('H:i', $zeit) . ' Uhr';
}

/** Aufgabe des Zeitplans und einmal am Tag: alle Websites prüfen und Probleme per E-Mail melden. */
function websites_pruefen(): void
{
    $gestoert = [];
    foreach (abfrage('SELECT * FROM websites ORDER BY id')->fetchAll() as $zeile) {
        if (!website_pruefen(website_auspacken($zeile))) {
            $gestoert[] = $zeile['id'];
        }
    }
    // Ein einzelner Aussetzer ist noch kein Ausfall. Nur im Zeitplan wartet niemand auf die Antwort.
    if ($gestoert && PHP_SAPI === 'cli') {
        sleep(20);
    }
    foreach ($gestoert as $id) {
        if ($website = website_laden($id)) {
            website_pruefen($website);
        }
    }
    websites_melden();
}

/** Jedes dringende Problem wird einmal gemeldet, ein Ausfall auch, wenn er vorbei ist. Klappt der Versand nicht, folgt beim nächsten Lauf ein neuer Versuch. */
function websites_melden(): void
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null || einstellung('websites_mail') === '') {
        return;
    }
    $zeilen = $merken = [];
    foreach (websites_laden() as $website) {
        $vorher = array_filter(explode(',', $website['gemeldet']));
        $dringend = array_filter($website['probleme'], fn (array $problem): bool => $problem[0]);
        // Solange die Website steht, ist über den Rest nichts bekannt.
        $jetzt = isset($dringend['ausfall']) ? array_unique(['ausfall', ...$vorher]) : array_keys($dringend);
        foreach (array_diff(array_keys($dringend), $vorher) as $art) {
            $zeilen[] = $website['name'] . ': ' . $dringend[$art][1] . "\n" . $website['adresse'];
        }
        if (in_array('ausfall', $vorher, true) && !isset($dringend['ausfall'])) {
            $zeilen[] = $website['name'] . ": Wieder erreichbar\n" . $website['adresse'];
        }
        if ($jetzt !== $vorher) {
            $merken[$website['id']] = implode(',', $jetzt);
        }
    }
    if ($zeilen) {
        mail_senden(['an' => einstellung('websites_mail')] + $einstellungen, count($zeilen) === 1 ? 'Neues zu einer Website' : 'Neues zu ' . count($zeilen) . ' Websites',
            implode("\n\n", $zeilen) . "\n\nAlle Websites: " . backend_adresse() . "/admin/websites.php\n");
    }
    foreach ($merken as $id => $arten) {
        abfrage('UPDATE websites SET gemeldet = ? WHERE id = ?', [$arten, $id]);
    }
}
