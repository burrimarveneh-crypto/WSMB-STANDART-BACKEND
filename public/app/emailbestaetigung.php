<?php
declare(strict_types=1);

/*
 * Jedes Konto im Backend gehört zu einem echten Postfach. Den Beweis liefert ein Code aus einer E-Mail oder der Link aus einer
 * E-Mail des Backends. Eine neue Adresse gilt erst nach der Bestätigung.
 * Ohne eingerichteten E-Mail-Versand geht das nicht: Dann wird niemand aufgehalten, die Bestätigung kommt später.
 */

const EMAILCODE_MINUTEN = 15;
const EMAILCODE_MAX_VERSUCHE = 5;
const EMAILCODE_PRO_STUNDE = 5;

/** true, wenn das Konto seine Adresse bestätigen muss und das auch möglich ist. */
function email_offen(array $konto): bool
{
    return $konto['email_bestaetigt'] === 0 && mail_einstellungen() !== null;
}

function email_verlangen(array $konto): void
{
    if (email_offen($konto)) {
        weiterleiten('/admin/email-bestaetigen.php');
    }
}

function emailcode_hash(int $benutzer, string $email, string $code): string
{
    return hash_hmac('sha256', 'emailcode|' . $benutzer . '|' . $email . '|' . $code, formular_schluessel());
}

/** Schickt einen neuen Code an diese Adresse, der vorige gilt dann nicht mehr. Gibt null oder einen Fehlertext zurück. Braucht benutzerverwaltung.php. */
function emailcode_schicken(array $konto, string $email): ?string
{
    $code = sprintf('%06d', random_int(0, 999999));
    $nummer = transaktion(db(), function () use ($konto, $email, $code): int {
        abfrage('DELETE FROM emailcodes WHERE zeit < ?', [time() - 3600]);
        if (abfrage('SELECT COUNT(*) FROM emailcodes WHERE benutzer_id = ?', [$konto['id']])->fetchColumn() >= EMAILCODE_PRO_STUNDE) {
            return 0;
        }
        abfrage('INSERT INTO emailcodes (benutzer_id, email, code, zeit) VALUES (?, ?, ?, ?)', [$konto['id'], $email, emailcode_hash($konto['id'], $email, $code), time()]);
        return (int) db()->lastInsertId();
    });
    if ($nummer === 0) {
        return 'Es wurden zu viele Codes angefordert. Bitte versuche es in einer Stunde noch einmal.';
    }
    $ergebnis = mail_an(
        $email,
        'Bestätige deine E-Mail-Adresse',
        'Hallo ' . $konto['name'] . ",\n\nmit diesem Code bestätigst du deine E-Mail-Adresse für die Verwaltung der Website „" . einstellung('firmenname') . "“:\n\n" . $code
        . "\n\nEr gilt " . EMAILCODE_MINUTEN . " Minuten. Du hast das nicht angefordert? Dann ignoriere diese E-Mail und gib den Code niemandem.\n"
    );
    if ($ergebnis === true) {
        return null;
    }
    abfrage('DELETE FROM emailcodes WHERE id = ?', [$nummer]);
    return 'Die E-Mail konnte nicht verschickt werden. ' . ($ergebnis ?? 'Der E-Mail-Versand ist nicht eingerichtet.');
}

/** Der zuletzt verschickte Code dieses Kontos oder null. 'gilt' ist false, wenn er abgelaufen ist oder zu oft falsch eingegeben wurde. */
function emailcode_wartend(int $benutzer): ?array
{
    $zeile = abfrage('SELECT * FROM emailcodes WHERE benutzer_id = ? AND zeit >= ? ORDER BY id DESC LIMIT 1', [$benutzer, time() - 3600])->fetch();
    // Leer: Die Person hat abgebrochen.
    return $zeile && $zeile['code'] !== '' ? ['gilt' => $zeile['zeit'] >= time() - EMAILCODE_MINUTEN * 60 && $zeile['versuche'] < EMAILCODE_MAX_VERSUCHE] + $zeile : null;
}

/** Prüft den Code und trägt die Adresse ein. Gibt null bei Erfolg zurück, sonst einen Fehlertext. */
function emailcode_einloesen(array $konto, string $code): ?string
{
    $code = (string) preg_replace('/\D+/', '', $code);
    return transaktion(db(), function () use ($konto, $code): ?string {
        $zeile = emailcode_wartend($konto['id']);
        if ($zeile === null || !$zeile['gilt']) {
            return 'Dieser Code gilt nicht mehr. Lass dir einen neuen schicken.';
        }
        abfrage('UPDATE emailcodes SET versuche = versuche + 1 WHERE id = ?', [$zeile['id']]);
        if (!hash_equals($zeile['code'], emailcode_hash($konto['id'], $zeile['email'], $code))) {
            return 'Der Code ist falsch. Nimm den aus der neuesten E-Mail.';
        }
        if (abfrage('SELECT 1 FROM benutzer WHERE email = ? AND id <> ?', [$zeile['email'], $konto['id']])->fetchColumn()) {
            return 'Zu dieser E-Mail gibt es schon ein Konto.';
        }
        email_eintragen($konto['id'], $zeile['email'], true);
        return null;
    });
}

/** Codes für die vorige Adresse gelten danach nicht mehr, ebenso Zugangslinks, die noch im alten Postfach liegen. */
function email_eintragen(int $benutzer, string $email, bool $bestaetigt): void
{
    abfrage(
        'UPDATE benutzer SET einladung_hash = CASE WHEN email = ? THEN einladung_hash END, email_bestaetigt = ?, email = ? WHERE id = ?',
        [$email, $bestaetigt ? time() : 0, $email, $benutzer]
    );
    abfrage('DELETE FROM emailcodes WHERE benutzer_id = ?', [$benutzer]);
}

/** Festhalten und im alten Postfach Bescheid geben, falls es jemand anderes war. */
function email_wechsel_melden(array $konto, string $name, string $email): void
{
    geraet_bekannt_machen($email);
    protokollieren('Eigene E-Mail-Adresse geändert', $konto['email'] . ' → ' . $email, $email);
    mail_an(
        $konto['email'],
        'Deine E-Mail-Adresse wurde geändert',
        'Hallo ' . $name . ",\n\nab jetzt meldest du dich bei der Verwaltung der Website „" . einstellung('firmenname') . '“ mit '
        . $email . " an.\n\nDu warst das nicht? Dann sag sofort einem Administrator Bescheid.\n"
    );
}

/** Eine neue eigene Adresse braucht das Passwort. Gibt einen Fehlertext oder null zurück. */
function neue_email_fehler(array $konto, string $passwort): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!anmeldeversuch_erlaubt($konto['email'], $ip)) {
        return ZU_VIELE_VERSUCHE;
    }
    if (!password_verify($passwort, $konto['passwort_hash'])) {
        return 'Für eine neue E-Mail-Adresse ist dein richtiges Passwort nötig.';
    }
    versuche_vergessen($konto['email'], $ip);
    return null;
}

/** Steht nur im Link, der per E-Mail verschickt wird, nie in dem aus dem Backend. Wer ihn hat, hat also das Postfach. */
function email_nachweis(string $token, string $email): string
{
    return hash_hmac('sha256', 'emailnachweis|' . $token . '|' . $email, formular_schluessel());
}
