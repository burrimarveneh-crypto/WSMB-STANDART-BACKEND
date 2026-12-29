<?php
declare(strict_types=1);

/*
 * Updates von WSMB-Digital. Jedes Backend holt sie direkt aus dem offiziellen, öffentlichen Repository.
 * Einmal am Tag wird nur nachgesehen. Eingespielt wird erst auf einen Klick, nie von selbst.
 * Ein Update tauscht nur den Kern aus. Design und Inhalte bleiben, und nach einem Fehler kommt der alte Stand zurück.
 */
const VORLAGE = 'burrimarveneh-crypto/WSMB-STANDART-BACKEND';
const PAKET_MAX_BYTES = 30_000_000;

/** Der Text ist für Menschen gedacht und wird im Backend angezeigt. */
final class UpdateFehler extends RuntimeException
{
}

/** Adresse eines GitHub-Dienstes. Beim Testen steht in WSMB_GITHUB ein nachgestellter, oder „aus“. */
function github_adresse(string $dienst): string
{
    $test = PHP_SAPI === 'cli-server' || PHP_SAPI === 'cli' ? getenv('WSMB_GITHUB') : false;
    if ($test === 'aus') {
        throw new UpdateFehler('GitHub ist beim Testen ausgeschaltet.');
    }
    return is_string($test) && preg_match('~^http://127\.0\.0\.1:\d+$~D', $test) ? $test . '/' . $dienst
        : ['git' => 'https://github.com', 'roh' => 'https://raw.githubusercontent.com', 'paket' => 'https://codeload.github.com'][$dienst];
}

/** Gibt [Status, Inhalt, Kopfzeilen] zurück, Status 0 ohne Verbindung. Weiterleitungen werden nicht befolgt. */
function adresse_abrufen(string $adresse, array $kopf = [], int $hoechstens = 1_000_000, int $sekunden = 6): array
{
    if (str_starts_with($adresse, 'https://') && !extension_loaded('openssl')) {
        throw new UpdateFehler('Auf diesem Server fehlt die PHP-Erweiterung openssl.');
    }
    if (!ini_get('allow_url_fopen')) {
        throw new UpdateFehler('Der Server erlaubt keine Verbindungen nach außen. Schalte im Hosting die PHP-Option allow_url_fopen ein.');
    }
    $verbindung = @fopen($adresse, 'r', false, stream_context_create(['http' => [
        'header' => [...$kopf, 'User-Agent: ' . PRODUKT], 'timeout' => $sekunden, 'ignore_errors' => true, 'follow_location' => 0,
    ]]));
    if (!$verbindung) {
        return [0, '', []];
    }
    $inhalt = (string) stream_get_contents($verbindung, $hoechstens + 1);
    $zeilen = stream_get_meta_data($verbindung)['wrapper_data'] ?? [];
    fclose($verbindung);
    if (strlen($inhalt) > $hoechstens) {
        return [0, '', []];
    }
    return [preg_match('~^HTTP/\S+ (\d{3})~', $zeilen[0] ?? '', $teile) ? (int) $teile[1] : 0, $inhalt, $zeilen];
}

function github_abrufen(string $adresse, int $hoechstens = 1_000_000, int $sekunden = 6): string
{
    [$status, $inhalt] = adresse_abrufen($adresse, [], $hoechstens, $sekunden);
    if ($status !== 200) {
        throw new UpdateFehler($status === 0 ? 'GitHub ist gerade nicht erreichbar. Versuche es später noch einmal.' : 'GitHub hat unerwartet geantwortet (' . $status . ').');
    }
    return $inhalt;
}

/* ---------- Nach neuen Versionen sehen ---------- */

/** ['geprueft' => Zeit, 'version' => neueste veröffentlichte Version, 'neuerungen' => Text, 'fehler' => Text oder leer] */
function version_stand(): array
{
    $datei = daten_pfad('version.json');
    $stand = is_file($datei) ? json_decode((string) file_get_contents($datei), true) : null;
    return (is_array($stand) ? $stand : []) + ['geprueft' => 0, 'version' => '', 'neuerungen' => '', 'fehler' => ''];
}

/** Die neuere Version oder null. */
function neue_version(): ?string
{
    $version = version_stand()['version'];
    return $version !== '' && version_compare($version, VERSION, '>') ? $version : null;
}

/** Tägliche Aufgabe. Es zählen nur Versionen mit einer Markierung wie v0.2.0, keine Zwischenstände. */
function version_pruefen(): void
{
    $stand = ['geprueft' => time(), 'fehler' => ''] + version_stand();
    try {
        // Die Liste, die auch „git“ abfragt. Anders als bei der Schnittstelle teilt man sich hier kein Kontingent mit anderen Kunden des Hostings.
        $liste = github_abrufen(github_adresse('git') . '/' . VORLAGE . '.git/info/refs?service=git-upload-pack');
        if (!preg_match_all('~refs/tags/v(\d{1,4}\.\d{1,4}\.\d{1,4})(?=\n|\^)~', $liste, $treffer)) {
            throw new UpdateFehler('Die Liste der Versionen ließ sich nicht lesen.');
        }
        usort($treffer[1], version_compare(...));
        $neueste = end($treffer[1]);
        $stand['neuerungen'] = version_compare($neueste, VERSION, '>')
            ? mb_substr(mb_scrub(github_abrufen(github_adresse('roh') . '/' . VORLAGE . '/v' . $neueste . '/NEUERUNGEN.md')), 0, 50_000) : '';
        $stand['version'] = $neueste;
    } catch (UpdateFehler $fehler) {
        $stand['fehler'] = $fehler->getMessage();
    }
    file_put_contents(daten_pfad('version.json'), json_encode($stand, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/** Was seit der installierten Version dazukam: [Version => [Punkte]]. */
function neuerungen(string $text, string $installiert = VERSION): array
{
    $liste = [];
    $version = '';
    foreach (preg_split('/\R/', $text) ?: [] as $zeile) {
        if (preg_match('/^## v?(\d+\.\d+\.\d+)/', $zeile, $teile)) {
            $version = $teile[1];
        } elseif ($version !== '' && version_compare($version, $installiert, '>') && preg_match('/^- (.+)$/', $zeile, $teile)) {
            $liste[$version][] = $teile[1];
        }
    }
    return $liste;
}

/* ---------- Update einspielen ---------- */

/** Warum sich hier kein Update einspielen lässt, oder ''. */
function update_hindernis(): string
{
    $public = dirname(__DIR__);
    if (is_dir(dirname($public) . '/werkzeuge')) {
        return 'Das hier ist ein Projektordner auf einem PC und keine Website. Benutze dort „bash werkzeuge/kern-aktualisieren.sh“.';
    }
    if (!extension_loaded('zip')) {
        return 'Auf diesem Server fehlt die PHP-Erweiterung zip.';
    }
    foreach (['', '/admin', '/app', '/app/bootstrap.php', '/index.php'] as $pfad) {
        if (!is_writable($public . $pfad)) {
            return 'Das Backend darf seine Dateien auf diesem Server nicht ändern.';
        }
    }
    return '';
}

/** Löscht einen Ordner in daten/kern/. Gibt false zurück, wenn etwas übrig bleibt. */
function kernkopie_loeschen(string $name): bool
{
    $loeschen = function (string $ordner) use (&$loeschen): void {
        foreach (array_diff(scandir($ordner) ?: [], ['.', '..']) as $eintrag) {
            is_dir("$ordner/$eintrag") && !is_link("$ordner/$eintrag") ? $loeschen("$ordner/$eintrag") : @unlink("$ordner/$eintrag");
        }
        @rmdir($ordner);
    };
    // Prüft gerade ein Virenscanner eine Datei, klappt es oft erst beim zweiten Mal.
    for ($versuch = 0; $versuch < 20 && is_dir(kern_ordner($name)); $versuch++) {
        if ($versuch > 0) {
            usleep(100_000);
        }
        $loeschen(kern_ordner($name));
        clearstatcache();
    }
    return !is_dir(kern_ordner($name));
}

/** Lädt die Version herunter, prüft sie und legt ihren Kern nach daten/kern/neu. An der Website ändert sich noch nichts. */
function kern_herunterladen(string $version): void
{
    if (!kernkopie_loeschen('neu')) {
        throw new UpdateFehler('Im Datenordner liegen Reste eines früheren Updates, die sich nicht löschen lassen.');
    }
    $datei = kern_ordner('paket.zip');
    kern_datei_schreiben($datei, github_abrufen(github_adresse('paket') . '/' . VORLAGE . '/zip/refs/tags/v' . $version, PAKET_MAX_BYTES, 30));
    $zip = new ZipArchive();
    if ($zip->open($datei) !== true) {
        unlink($datei);
        throw new UpdateFehler('Das Update ist beschädigt angekommen. Versuche es noch einmal.');
    }
    try {
        // Im Paket liegt alles in einem Ordner mit dem Namen des Repositorys.
        $wurzel = strtok((string) $zip->getNameIndex(0), '/') . '/';
        $liste = $zip->getFromName($wurzel . 'public/app/kernpfade.txt');
        if ($liste === false) {
            throw new UpdateFehler('In dem Update fehlen Dateien.');
        }
        kern_datei_schreiben(kern_ordner('neu/public/app/kernpfade.txt'), $liste);
        $pfade = kern_pfade(kern_ordner('neu'));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $pfad = str_starts_with($name, $wurzel) ? substr($name, strlen($wurzel)) : '';
            $gehoert_dazu = array_filter($pfade, fn (string $kern): bool => $pfad === $kern || str_starts_with($pfad, $kern . '/'));
            if (!$gehoert_dazu || str_ends_with($pfad, '/')) {
                continue;
            }
            $inhalt = $zip->getFromIndex($i);
            if ($inhalt === false || !preg_match('~^[A-Za-z0-9._/-]+$~D', $pfad) || str_contains($pfad, '..')) {
                throw new UpdateFehler('Das Update ist beschädigt angekommen. Versuche es noch einmal.');
            }
            if (str_ends_with($pfad, '.php')) {
                try {
                    // Liest die Datei mit der PHP-Version dieses Servers, ohne sie auszuführen.
                    token_get_all($inhalt, TOKEN_PARSE);
                } catch (ParseError) {
                    throw new UpdateFehler('Das Update läuft nicht mit PHP ' . PHP_VERSION . '.');
                }
            }
            kern_datei_schreiben(kern_ordner('neu/' . $pfad), $inhalt);
        }
        foreach ($pfade as $pfad) {
            if (!file_exists(kern_ordner('neu/' . $pfad))) {
                throw new UpdateFehler('In dem Update fehlen Dateien.');
            }
        }
    } finally {
        $zip->close();
        unlink($datei);
    }
    $lesen = fn (string $name, string $konstante): string => preg_match(
        '/^const ' . $konstante . " = '([^']+)';/m",
        (string) @file_get_contents(kern_ordner('neu/public/app/' . $name)),
        $teile
    ) ? $teile[1] : '';
    if ($lesen('bootstrap.php', 'VERSION') !== $version) {
        throw new UpdateFehler('In dem Update steckt eine andere Version.');
    }
    $php = $lesen('voraussetzungen.php', 'PHP_MINDESTENS');
    if ($php === '' || version_compare(PHP_VERSION, $php, '<')) {
        throw new UpdateFehler('Version ' . $version . ' braucht mindestens PHP ' . $php . '. Stelle zuerst im Hosting eine neuere PHP-Version ein.');
    }
}

/** Legt eine Kopie des jetzigen Kerns nach daten/kern/alt. */
function kern_kopieren(): void
{
    if (!kernkopie_loeschen('alt')) {
        throw new UpdateFehler('Im Datenordner liegen Reste eines früheren Updates, die sich nicht löschen lassen.');
    }
    $public = dirname(__DIR__);
    kern_datei_schreiben(kern_ordner('alt/public/app/kernpfade.txt'), (string) file_get_contents($public . '/app/kernpfade.txt'));
    // Der öffentliche Ordner heißt auf dem Server anders, in der Kopie immer public.
    foreach (kern_pfade(kern_ordner('alt')) as $pfad) {
        $relativ = substr($pfad, strlen('public/'));
        foreach (kern_dateien($public, [$relativ]) as $datei) {
            kern_datei_schreiben(kern_ordner('alt/public/' . $datei), (string) file_get_contents("$public/$datei"));
        }
    }
}

/** Ruft die Adressen auf, sonst die Anmeldung und jede Seite der Website: [Adresse => [Status, Version des Kerns]]. */
function website_aufrufen(string $schluessel, ?array $adressen = null): array
{
    $test = ist_lokal() ? getenv('WSMB_SELBST') : false;
    $basis = is_string($test) && $test !== '' ? $test : basis_adresse();
    $ergebnis = [];
    foreach ($adressen ?? ['admin/anmelden.php', ...array_slice(array_column(seiten(), 'adresse'), 0, 40)] as $adresse) {
        [$status, , $kopf] = adresse_abrufen($basis . '/' . $adresse, ['X-Kernpruefung: ' . $schluessel], 5_000_000, 15);
        $version = '';
        foreach ($kopf as $zeile) {
            if (stripos($zeile, 'X-Kernversion: ') === 0) {
                $version = trim(substr($zeile, 15));
            }
        }
        $ergebnis['/' . $adresse] = [$status, $version];
    }
    return $ergebnis;
}

/** Gibt die erste Seite zurück, die vorher lief und jetzt nicht mehr, oder ''. */
function kaputte_seite(array $vorher, array $nachher, string $version): string
{
    foreach ($vorher as $adresse => [$status]) {
        [$jetzt, $kern] = $nachher[$adresse] ?? [0, ''];
        if ($status > 0 && $status < 500 && ($jetzt === 0 || $jetzt >= 500 || $kern !== $version)) {
            return $adresse;
        }
    }
    return '';
}

/**
 * Spielt eine Version ein. Bei einem UpdateFehler läuft danach wieder die bisherige.
 * Besucher sehen solange für ein paar Sekunden einen Hinweis.
 */
function update_einspielen(string $version): void
{
    $hindernis = update_hindernis();
    if ($hindernis !== '') {
        throw new UpdateFehler($hindernis);
    }
    set_time_limit(300);
    ignore_user_abort(true);
    if (!is_dir(kern_ordner()) && !mkdir(kern_ordner(), 0700)) {
        throw new UpdateFehler('Im Datenordner lässt sich nichts anlegen.');
    }
    $sperre = fopen(kern_ordner('wechsel.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) {
        throw new UpdateFehler('Es läuft schon ein Update.');
    }
    $schluessel = bin2hex(random_bytes(32));
    $getauscht = false;
    $sicherung = '';
    $stand = fn (): int => (int) db()->query('PRAGMA user_version')->fetchColumn();
    $stand_vorher = $stand();
    try {
        kern_herunterladen($version);
        kern_kopieren();
        kernwechsel_vormerken($schluessel, 'alt');
        $vorher = website_aufrufen($schluessel);
        if ($vorher['/admin/anmelden.php'] !== [200, VERSION]) {
            throw new UpdateFehler('Die Website kann sich auf diesem Server nicht selbst aufrufen. Ohne diese Prüfung wird nichts eingespielt.');
        }
        $sicherung = sicherung_anlegen(db(), 'update');
        $getauscht = true;
        kernwechsel_vormerken($schluessel, 'neu');
        kern_einsetzen('neu');
        // Manche Server merken sich PHP-Dateien ein paar Sekunden lang.
        for ($versuch = 0; $versuch < 10; $versuch++) {
            $anmeldung = website_aufrufen($schluessel, ['admin/anmelden.php']);
            if ($anmeldung['/admin/anmelden.php'][1] !== VERSION) {
                break;
            }
            sleep(1);
        }
        $kaputt = kaputte_seite($vorher, website_aufrufen($schluessel), $version);
        if ($kaputt !== '') {
            throw new UpdateFehler('Mit Version ' . $version . ' läuft die Seite ' . $kaputt . ' nicht. Es läuft wieder Version ' . VERSION . '.');
        }
    } catch (Throwable $fehler) {
        if ($getauscht) {
            if ($stand() !== $stand_vorher) {
                sicherung_zurueckspielen($sicherung, true);
            }
            kernwechsel_vormerken($schluessel, 'alt');
            kern_einsetzen('alt');
        }
        // Scheitert schon das Zurückholen, bleibt die Vormerkung stehen, und der nächste Aufruf nach zehn Minuten bringt es zu Ende.
        kernwechsel_abschliessen($sperre);
        if ($fehler instanceof UpdateFehler) {
            throw $fehler;
        }
        fehler_vermerken($fehler);
        throw new UpdateFehler('Das Update hat nicht geklappt. Es läuft weiter Version ' . VERSION . '. Einzelheiten stehen unter „System“.');
    }
    kernwechsel_abschliessen($sperre);
}

/** @param resource $sperre */
function kernwechsel_abschliessen($sperre): void
{
    if (is_file(kern_ordner('wechsel.json'))) {
        unlink(kern_ordner('wechsel.json'));
    }
    kernkopie_loeschen('neu');
    kernkopie_loeschen('alt');
    fclose($sperre);
}
