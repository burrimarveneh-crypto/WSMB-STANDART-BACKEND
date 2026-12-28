<?php
declare(strict_types=1);

/* Einmalcodes nach RFC 6238: 6 Ziffern, 30 Sekunden, SHA-1. Das verstehen alle gängigen Apps. */

const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32_kodieren(string $bytes): string
{
    $bits = '';
    foreach (str_split($bytes) as $byte) {
        $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
    }
    $text = '';
    foreach (str_split($bits, 5) as $gruppe) {
        $text .= BASE32[bindec(str_pad($gruppe, 5, '0'))];
    }
    return $text;
}

function base32_dekodieren(string $text): string
{
    $bits = '';
    foreach (str_split($text) as $zeichen) {
        $bits .= str_pad(decbin((int) strpos(BASE32, $zeichen)), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($bits, 8) as $gruppe) {
        if (strlen($gruppe) === 8) {
            $bytes .= chr(bindec($gruppe));
        }
    }
    return $bytes;
}

function totp_neues_geheimnis(): string
{
    return base32_kodieren(random_bytes(20));
}

function totp_code(string $geheimnis, int $schritt): string
{
    $hash = hash_hmac('sha1', pack('J', $schritt), base32_dekodieren($geheimnis), true);
    $stelle = ord($hash[19]) & 15;
    $zahl = unpack('N', substr($hash, $stelle, 4))[1] & 0x7fffffff;
    return str_pad((string) ($zahl % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Gibt den passenden Zeitschritt zurück oder null. Erlaubt 30 Sekunden Uhrabweichung. */
function totp_schritt(string $geheimnis, string $code): ?int
{
    $code = (string) preg_replace('/\s+/', '', $code);
    $jetzt = intdiv(time(), 30);
    $treffer = null;
    foreach ([$jetzt - 1, $jetzt, $jetzt + 1] as $schritt) {
        if (hash_equals(totp_code($geheimnis, $schritt), $code)) {
            $treffer = $schritt;
        }
    }
    return $treffer;
}

function totp_adresse(string $geheimnis, string $email): string
{
    $anbieter = mb_substr(str_replace(':', ' ', einstellung('firmenname')), 0, 30);
    return 'otpauth://totp/' . rawurlencode($anbieter) . ':' . rawurlencode($email)
        . '?secret=' . $geheimnis . '&issuer=' . rawurlencode($anbieter);
}

/** Prüft App-Code oder Notfallcode. Jeder Code gilt nur ein einziges Mal. */
function zweiter_faktor_pruefen(array $benutzer, string $eingabe): ?string
{
    $schritt = totp_schritt($benutzer['totp_geheimnis'], $eingabe);
    if ($schritt !== null) {
        $neu = abfrage(
            'UPDATE benutzer SET totp_letzter_schritt = ? WHERE id = ? AND totp_letzter_schritt < ?',
            [$schritt, $benutzer['id'], $schritt]
        )->rowCount() === 1;
        return $neu ? 'App' : null;
    }
    $geloescht = abfrage(
        'DELETE FROM notfallcodes WHERE benutzer_id = ? AND code_hash = ?',
        [$benutzer['id'], notfallcode_hash($eingabe)]
    )->rowCount();
    return $geloescht > 0 ? 'Notfallcode' : null;
}

function notfallcode_hash(string $code): string
{
    return hash('sha256', (string) preg_replace('/[^A-Z2-7]/', '', strtoupper($code)));
}

/** Ersetzt alle Notfallcodes. Die Klartexte gibt es nur in diesem Rückgabewert. */
function notfallcodes_erzeugen(int $benutzer_id): array
{
    $codes = [];
    for ($i = 0; $i < 10; $i++) {
        $codes[] = implode('-', str_split(base32_kodieren(random_bytes(10)), 4));
    }
    transaktion(db(), function () use ($benutzer_id, $codes): void {
        abfrage('DELETE FROM notfallcodes WHERE benutzer_id = ?', [$benutzer_id]);
        foreach ($codes as $code) {
            abfrage('INSERT INTO notfallcodes (benutzer_id, code_hash) VALUES (?, ?)', [$benutzer_id, notfallcode_hash($code)]);
        }
    });
    return $codes;
}

function notfallcodes_anzahl(int $benutzer_id): int
{
    return (int) abfrage('SELECT COUNT(*) FROM notfallcodes WHERE benutzer_id = ?', [$benutzer_id])->fetchColumn();
}
