<?php
declare(strict_types=1);

/*
 * Seiten, die man nur mit einem gemeinsamen Passwort sieht, z. B. Stundenpläne. Der Schutz gilt auch für Einträge und Dateien,
 * die zu dieser Seite gehören. Nach dem richtigen Passwort bekommt der Browser ein unterschriebenes Cookie. Es gilt, bis der
 * Browser geschlossen oder das Passwort geändert wird.
 */
const SCHUTZ_COOKIE = 'zugang_';
const SCHUTZ_MAX_VERSUCHE = 20;
const SCHUTZ_FENSTER = 15 * 60;
const SCHUTZ_MINDESTLAENGE = 8;
/** Diese Seiten müssen immer für alle da sein. */
const NIE_GESCHUETZT = ['', 'impressum', 'datenschutz', 'cookies', 'barrierefreiheit'];

/** [Schlüssel der Seite => Passwort-Hash]. */
function geschuetzte_seiten(bool $neu = false): array
{
    static $seiten = null;
    if ($seiten === null || $neu) {
        $seiten = abfrage('SELECT seite, passwort_hash FROM seitenschutz')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return $seiten;
}

function schutz_moeglich(string $schluessel): bool
{
    return !in_array(seiten()[$schluessel]['adresse'] ?? '', NIE_GESCHUETZT, true);
}

function ist_geschuetzt(string $schluessel): bool
{
    return isset(geschuetzte_seiten()[$schluessel]) && schutz_moeglich($schluessel);
}

function schutz_unterschrift(string $schluessel): string
{
    return hash_hmac('sha256', 'zugang|' . $schluessel . '|' . geschuetzte_seiten()[$schluessel], formular_schluessel());
}

/** Darf der Besucher diese Seite und alles, was dazugehört, sehen? */
function seite_offen(string $schluessel): bool
{
    if (!ist_geschuetzt($schluessel) || vorschau_eintrag() !== null) {
        return true;
    }
    $wert = $_COOKIE[SCHUTZ_COOKIE . $schluessel] ?? null;
    return is_string($wert) && hash_equals(schutz_unterschrift($schluessel), $wert);
}

/** Leeres Passwort hebt den Schutz auf. */
function schutz_setzen(string $schluessel, string $passwort): void
{
    if ($passwort === '') {
        abfrage('DELETE FROM seitenschutz WHERE seite = ?', [$schluessel]);
    } else {
        abfrage(
            'INSERT INTO seitenschutz (seite, passwort_hash) VALUES (?, ?) ON CONFLICT (seite) DO UPDATE SET passwort_hash = excluded.passwort_hash',
            [$schluessel, password_hash($passwort, PASSWORD_DEFAULT)]
        );
    }
    geschuetzte_seiten(true);
}

/** Fehlertext oder null. Nur Fehlversuche zählen, damit sich eine Schulklasse mit gemeinsamer IP-Adresse nicht aussperrt. */
function schutz_passwort_pruefen(string $schluessel, string $passwort): ?string
{
    // Eigener Name, damit Fehlversuche hier nie die Anmeldung im Backend sperren.
    $ip = 'seite:' . ($_SERVER['REMOTE_ADDR'] ?? '');
    $erlaubt = transaktion(db(), function () use ($ip, $schluessel): bool {
        abfrage('DELETE FROM anmeldeversuche WHERE zeit < ?', [time() - SCHUTZ_FENSTER]);
        if (abfrage('SELECT COUNT(*) FROM anmeldeversuche WHERE ip = ?', [$ip])->fetchColumn() >= SCHUTZ_MAX_VERSUCHE) {
            return false;
        }
        abfrage('INSERT INTO anmeldeversuche (ip, email, zeit) VALUES (?, ?, ?)', [$ip, 'seite:' . $schluessel, time()]);
        return true;
    });
    $versuch = (int) db()->lastInsertId();
    if (!$erlaubt) {
        return 'Zu viele Fehlversuche. Bitte warten Sie 15 Minuten.';
    }
    if (!password_verify($passwort, geschuetzte_seiten()[$schluessel])) {
        return 'Das Passwort ist falsch.';
    }
    abfrage('DELETE FROM anmeldeversuche WHERE id = ?', [$versuch]);
    return null;
}

/** Fehlertext der letzten Eingabe für passwort_formular(). */
function schutz_meldung(?string $setzen = null): string
{
    static $meldung = '';
    return $meldung = $setzen ?? $meldung;
}

function passwort_formular(): string
{
    $fehler = schutz_meldung();
    return '<form method="post" class="formular formular-passwort">' . "\n"
        . ($fehler === '' ? '' : '<p class="formular-fehler" role="alert">' . e($fehler) . "</p>\n")
        . '<div class="feld"><label for="seitenpasswort">Passwort</label>'
        . '<input type="password" id="seitenpasswort" name="seitenpasswort" required autocomplete="current-password"></div>' . "\n"
        . '<button>Anzeigen</button>' . "\n</form>";
}

/** Fragt nach dem Passwort. Hat das Design dafür keine eigene Seite, erscheint eine schlichte. */
function schutz_ausgeben(array $seite): void
{
    $passwort = $_POST['seitenpasswort'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_string($passwort)) {
        $fehler = schutz_passwort_pruefen($seite['schluessel'], $passwort);
        if ($fehler === null) {
            setcookie(SCHUTZ_COOKIE . $seite['schluessel'], schutz_unterschrift($seite['schluessel']), [
                'expires' => 0, 'path' => '/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
            header('Location: /' . $seite['adresse'], true, 303);
            return;
        }
        schutz_meldung($fehler);
    }
    // Bei einem Eintrag verrät sonst schon der Titel, worum es geht.
    $oben = seite_laden($seite['schluessel']);
    aktuelle_seite(['titel' => $oben['name'], 'beschreibung' => '', 'adresse' => $seite['adresse'], 'teilen_bild' => ''] + $oben);
    $vorlage = dirname(__DIR__) . '/design/passwort.php';
    if (is_file($vorlage)) {
        ob_start();
        require $vorlage;
        ob_end_flush();
        return;
    }
    meldungsseite_kopf(200);
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
    header('X-Robots-Tag: noindex, nofollow');
    echo meldungsseite_html($oben['name'], 'Diese Seite ist mit einem Passwort geschützt.', passwort_formular() . '<p class="links"><a href="/">Zur Startseite</a></p>');
}
