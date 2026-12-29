<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/rechte.php';
require __DIR__ . '/php_version.php';
require __DIR__ . '/admin_layout.php';
require __DIR__ . '/formular.php';
require __DIR__ . '/protokoll.php';
require __DIR__ . '/zwei_faktor.php';
require __DIR__ . '/geraete.php';
require __DIR__ . '/symbole.php';

const SITZUNG_MAX_PAUSE = 2 * 60 * 60;
const SITZUNG_MAX_DAUER = 12 * 60 * 60;
const ZWEITER_FAKTOR_FRIST = 5 * 60;
const BESTAETIGUNG_FRIST = 10 * 60;
const LOGIN_ZEITFENSTER = 15 * 60;
const LOGIN_MAX_PRO_KONTO_UND_IP = 5;
const LOGIN_MAX_PRO_IP = 20;
const LOGIN_MAX_PRO_KONTO = 50;
const ZU_VIELE_VERSUCHE = 'Zu viele Fehlversuche. Bitte warte 15 Minuten.';

/** Muss auf jeder Adminseite als Erstes laufen. */
function admin_starten(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, private');
    header_remove('X-Powered-By');

    $ordner = daten_pfad('sitzungen');
    if (!is_dir($ordner) && !mkdir($ordner, 0700) && !is_dir($ordner)) {
        throw new RuntimeException('Sitzungsordner kann nicht angelegt werden.');
    }
    session_name('wsmb_admin');
    session_start([
        'save_path' => $ordner,
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'gc_maxlifetime' => SITZUNG_MAX_DAUER,
        'gc_probability' => 1,
        'gc_divisor' => 100,
        'cookie_lifetime' => 0,
        'cookie_path' => '/admin/',
        'cookie_secure' => !ist_lokal(),
        'cookie_httponly' => 1,
        'cookie_samesite' => 'Lax',
        'cache_limiter' => '',
    ]);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_pruefen();
    }
}

function weiterleiten(string $pfad): never
{
    header('Location: ' . $pfad, true, 303);
    exit;
}

function eingabe(string $name): string
{
    $wert = $_POST[$name] ?? '';
    return is_string($wert) && mb_check_encoding($wert, 'UTF-8') ? $wert : '';
}

/* ---------- Schutz vor gefälschten Formularen ---------- */

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_feld(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_pruefen(): void
{
    // PHP verwirft zu große Übertragungen komplett, dann fehlt auch das Token.
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        admin_kopf('Zu viele Daten', false);
        echo '<p>Die Dateien sind zusammen zu groß. Bitte lade weniger oder kleinere Dateien auf einmal hoch.</p>'
            . '<p><a class="knopf" href="' . e($_SERVER['SCRIPT_NAME'] . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING'])) . '">Zurück</a></p>';
        admin_fuss();
        exit;
    }
    if (!hash_equals(csrf_token(), eingabe('csrf'))) {
        http_response_code(403);
        admin_kopf('Formular abgelaufen', false);
        echo '<p>Das Formular ist abgelaufen. Bitte lade die Seite neu und versuche es noch einmal.</p>'
            . '<p><a class="knopf" href="/admin/">Zum Adminbereich</a></p>';
        admin_fuss();
        exit;
    }
}

/* ---------- Hinweise, die nach einer Weiterleitung einmal erscheinen ---------- */

function hinweis_setzen(string $text): void
{
    $_SESSION['hinweis'] = $text;
}

function hinweis_holen(): ?string
{
    $text = $_SESSION['hinweis'] ?? null;
    unset($_SESSION['hinweis']);
    return $text;
}

/* ---------- Benutzer und Anmeldung ---------- */

function benutzer_vorhanden(): bool
{
    return (bool) abfrage('SELECT EXISTS (SELECT 1 FROM benutzer)')->fetchColumn();
}

/** Der angemeldete Benutzer oder null. */
function benutzer(): ?array
{
    static $benutzer = false;
    if ($benutzer !== false) {
        return $benutzer;
    }
    $sitzung = $_SESSION['benutzer'] ?? null;
    if ($sitzung === null) {
        return $benutzer = aus_gemerktem_geraet();
    }
    $zeile = abfrage('SELECT * FROM benutzer WHERE id = ?', [$sitzung['id']])->fetch();
    $gueltig = $zeile
        && $zeile['aktiv'] === 1
        && $zeile['sitzungsversion'] === $sitzung['version']
        && time() - $sitzung['aktiv'] <= SITZUNG_MAX_PAUSE
        && time() - $sitzung['beginn'] <= SITZUNG_MAX_DAUER;
    if (!$gueltig) {
        unset($_SESSION['benutzer']);
        return $benutzer = aus_gemerktem_geraet();
    }
    $_SESSION['benutzer']['aktiv'] = time();
    return $benutzer = $zeile;
}

/** Beginnt eine neue Sitzung, wenn auf diesem Gerät „Angemeldet bleiben“ gewählt wurde. */
function aus_gemerktem_geraet(): ?array
{
    $konto = gemerktes_konto();
    if ($konto) {
        anmeldung_abschliessen($konto, 'Gemerktes Gerät');
    }
    return $konto;
}

/**
 * Lässt nur angemeldete Benutzer durch. Wer Konten verwaltet, braucht dafür
 * eine eingerichtete Zwei-Faktor-Anmeldung. $leitung: nur für Kundenadmins und Administratoren.
 */
function anmeldung_verlangen(bool $nur_admin = false, bool $zwei_faktor_pflicht = true, string|array $bereich = [], bool $leitung = false): array
{
    if (!benutzer_vorhanden()) {
        weiterleiten('/admin/einrichten.php');
    }
    $benutzer = benutzer() ?? weiterleiten('/admin/anmelden.php');
    if ($zwei_faktor_pflicht && leitet_team() && $benutzer['totp_geheimnis'] === null) {
        weiterleiten('/admin/zwei-faktor.php');
    }
    if (ist_admin()) {
        backend_adresse_merken();
    }
    if (wartung_aktiv()) {
        vorschau_erlauben();
    }
    $frei = !$bereich || array_filter((array) $bereich, darf(...));
    if (($nur_admin && !ist_admin()) || ($leitung && !leitet_team()) || !$frei) {
        http_response_code(403);
        admin_kopf('Kein Zugriff');
        echo $nur_admin ? '<p>Diesen Bereich dürfen nur Administratoren öffnen.</p>'
            : '<p>Dieser Bereich ist für dich nicht freigegeben. ' . (leitet_team() ? 'Ein Administrator' : 'Wer dich eingeladen hat,') . ' kann das ändern.</p>';
        admin_fuss();
        exit;
    }
    return $benutzer;
}

/**
 * Adresse, unter der zuletzt ein Administrator angemeldet war. Nur sie steht in E-Mails, die ohne Anmeldung
 * ausgelöst werden. Nach einem Domainumzug reicht eine Anmeldung unter der neuen Adresse.
 */
function backend_adresse(): string
{
    return (string) abfrage("SELECT wert FROM einstellungen WHERE schluessel = 'backend_adresse'")->fetchColumn();
}

function backend_adresse_merken(): void
{
    if (backend_adresse() !== basis_adresse()) {
        abfrage(
            "INSERT INTO einstellungen (schluessel, wert) VALUES ('backend_adresse', ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert",
            [basis_adresse()]
        );
    }
}

/** In der Ansicht des Kunden false: Dann gelten nur die Rechte des Kundenadmins. */
function ist_admin(): bool
{
    return (benutzer()['rolle'] ?? '') === 'admin' && !kundenansicht();
}

function sitzung_beginnen(int $id, int $version): void
{
    session_regenerate_id(true);
    $_SESSION = ['benutzer' => ['id' => $id, 'version' => $version, 'beginn' => time(), 'aktiv' => time()]];
}

function anmeldung_abschliessen(array $benutzer, string $details): void
{
    sitzung_beginnen($benutzer['id'], $benutzer['sitzungsversion']);
    abfrage('UPDATE benutzer SET letzter_login = ? WHERE id = ?', [time(), $benutzer['id']]);
    protokollieren('Angemeldet', $details, $benutzer['email']);
    geraet_bekannt_machen($benutzer['email']);
    // Eigene Besuche auf der Website sollen die Besucherzahlen nicht verfälschen.
    setcookie('nicht_zaehlen', '1', [
        'expires' => time() + 365 * 86400, 'path' => '/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

/** Anmeldung über das Formular. Eine frühere Wahl auf diesem Gerät wird durch die neue ersetzt. */
function neu_anmelden(array $benutzer, string $details, bool $bleiben): void
{
    geraet_vergessen();
    anmeldung_abschliessen($benutzer, $details);
    if ($bleiben) {
        geraet_merken($benutzer['id'], $benutzer['sitzungsversion']);
    }
}

/** Wer das Passwort schon richtig eingegeben hat, aber noch nicht den zweiten Faktor. */
function wartet_auf_zweiten_faktor(): ?array
{
    $wartet = $_SESSION['wartet'] ?? null;
    if ($wartet === null || time() - $wartet['zeit'] > ZWEITER_FAKTOR_FRIST) {
        unset($_SESSION['wartet']);
        return null;
    }
    return abfrage(
        'SELECT * FROM benutzer WHERE id = ? AND sitzungsversion = ? AND aktiv = 1 AND totp_geheimnis IS NOT NULL',
        [$wartet['id'], $wartet['version']]
    )->fetch() ?: null;
}

function abmelden(): void
{
    geraet_vergessen();
    vorschau_beenden();
    $_SESSION = [];
    session_regenerate_id(true);
}

/**
 * Wofür Versuche gezählt werden: [Name, IP-Adresse]. Ein Gerät, auf dem das Konto schon angemeldet war, zählt für sich.
 * So kann niemand mit Fehlversuchen von außen den Besitzer aussperren.
 */
function versuch_zaehler(string $email, string $ip): array
{
    $geraet = bekanntes_geraet($email);
    return $geraet === null ? [$email, $ip] : ['geraet:' . $geraet, ''];
}

function versuche_vergessen(string $email, string $ip): void
{
    abfrage('DELETE FROM anmeldeversuche WHERE email = ? AND ip = ?', versuch_zaehler($email, $ip));
}

/** Zählt den Versuch mit. false bedeutet: zu viele Fehlversuche, vorerst gesperrt. */
function anmeldeversuch_erlaubt(string $email, string $ip): bool
{
    [$email, $ip] = versuch_zaehler($email, $ip);
    return transaktion(db(), function () use ($email, $ip): bool {
        abfrage('DELETE FROM anmeldeversuche WHERE zeit < ?', [time() - LOGIN_ZEITFENSTER]);
        $anzahl = abfrage(
            'SELECT COALESCE(SUM(ip = :ip AND email = :email), 0) AS beide,
                    COALESCE(SUM(ip = :ip), 0) AS ip,
                    COALESCE(SUM(email = :email), 0) AS konto
             FROM anmeldeversuche',
            ['ip' => $ip, 'email' => $email]
        )->fetch();
        if ($anzahl['beide'] >= LOGIN_MAX_PRO_KONTO_UND_IP
            || ($ip !== '' && $anzahl['ip'] >= LOGIN_MAX_PRO_IP)
            || $anzahl['konto'] >= LOGIN_MAX_PRO_KONTO) {
            return false;
        }
        abfrage('INSERT INTO anmeldeversuche (ip, email, zeit) VALUES (?, ?, ?)', [$ip, $email, time()]);
        return true;
    });
}

/** Vermerkt eine Sperre höchstens einmal je Zeitfenster und Adresse. */
function sperre_protokollieren(string $wer, string $ip): void
{
    $schon = abfrage(
        "SELECT 1 FROM protokoll WHERE aktion = 'Anmeldung gesperrt' AND ip = ? AND zeit > ?",
        [$ip, time() - LOGIN_ZEITFENSTER]
    )->fetchColumn();
    if (!$schon) {
        protokollieren('Anmeldung gesperrt', 'Zu viele Fehlversuche', $wer);
    }
}

/** Prüft E-Mail und Passwort. Danach ist man angemeldet oder wartet auf den zweiten Faktor. Gibt null bei Erfolg zurück, sonst einen Fehlertext. */
function anmelden(string $email, string $passwort, bool $bleiben): ?string
{
    $email = substr(strtolower(trim($email)), 0, 200);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $zeile = abfrage('SELECT * FROM benutzer WHERE email = ? AND aktiv = 1', [$email])->fetch();
    // Unbekannte Eingaben nicht speichern: Dort landet leicht aus Versehen ein Passwort.
    $wer = $zeile['email'] ?? 'Unbekannte oder gesperrte E-Mail';
    if (!anmeldeversuch_erlaubt($email, $ip)) {
        sperre_protokollieren($wer, $ip);
        return ZU_VIELE_VERSUCHE;
    }
    // Auch bei unbekannter E-Mail rechnen, damit die Antwortzeit nichts verrät.
    $hash = ($zeile['passwort_hash'] ?? '') ?: password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    if (!password_verify($passwort, $hash) || !$zeile) {
        protokollieren('Anmeldung fehlgeschlagen', 'E-Mail oder Passwort falsch', $wer);
        return 'E-Mail oder Passwort ist falsch.';
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        abfrage('UPDATE benutzer SET passwort_hash = ? WHERE id = ?', [password_hash($passwort, PASSWORD_DEFAULT), $zeile['id']]);
    }
    versuche_vergessen($email, $ip);
    if ($zeile['totp_geheimnis'] === null) {
        neu_anmelden($zeile, 'Nur mit Passwort', $bleiben);
    } else {
        session_regenerate_id(true);
        $_SESSION = ['wartet' => ['id' => $zeile['id'], 'version' => $zeile['sitzungsversion'], 'zeit' => time(), 'bleiben' => $bleiben]];
    }
    return null;
}

/** Prüft ein neues Passwort. Gibt einen Fehlertext oder null zurück. */
function passwort_fehler(string $passwort, string $wiederholung): ?string
{
    return match (true) {
        mb_strlen($passwort) < 12 => 'Das Passwort braucht mindestens 12 Zeichen.',
        strlen($passwort) > 72 => 'Das Passwort ist zu lang (höchstens 72 Zeichen, Umlaute zählen doppelt).',
        str_contains($passwort, "\0") => 'Das Passwort enthält ein ungültiges Zeichen.',
        $passwort !== $wiederholung => 'Die beiden Passwörter stimmen nicht überein.',
        default => null,
    };
}

/* ---------- Ersteinrichtung ---------- */

/**
 * Nur wer Zugriff auf die Dateien hat, darf das erste Konto anlegen.
 * Der Code steht deshalb in daten/einrichtungscode.txt.
 */
function einrichtungscode(): string
{
    $datei = daten_pfad('einrichtungscode.txt');
    $neu = @fopen($datei, 'x');
    if ($neu) {
        fwrite($neu, bin2hex(random_bytes(12)));
        fclose($neu);
        chmod($datei, 0600);
    }
    $code = trim((string) file_get_contents($datei));
    if (strlen($code) < 24) {
        throw new RuntimeException('Einrichtungscode ist unvollständig. Bitte die Datei löschen.');
    }
    return $code;
}

/** Legt das erste Konto an. false, wenn es schon eines gibt. */
function erstes_konto_anlegen(string $name, string $email, string $passwort): bool
{
    $angelegt = abfrage(
        'INSERT INTO benutzer (email, name, passwort_hash, erstellt_am, rolle)
         SELECT ?, ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM benutzer)',
        [strtolower($email), $name, password_hash($passwort, PASSWORD_DEFAULT), time(), 'admin']
    )->rowCount() === 1;
    if ($angelegt) {
        $id = (int) db()->lastInsertId();
        sitzung_beginnen($id, 1);
        @unlink(daten_pfad('einrichtungscode.txt'));
        protokollieren('Erstes Konto angelegt', '', strtolower($email));
    }
    return $angelegt;
}
