<?php
declare(strict_types=1);

/*
 * „Angemeldet bleiben“: Das Gerät bekommt ein zufälliges Token als Cookie, gespeichert wird nur
 * dessen Hash. Es entsteht erst nach vollständiger Anmeldung, also auch nach dem zweiten Faktor.
 * Ein neues Passwort, eine Sperre oder eine neue Rolle erhöht die Sitzungsversion und macht es ungültig.
 */

const GERAET_TAGE = 30;
const GERAET_COOKIE = 'angemeldet';

function geraet_cookie(string $wert, int $bis): void
{
    setcookie(GERAET_COOKIE, $wert, [
        'expires' => $bis,
        'path' => '/admin/',
        'secure' => !ist_lokal(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Hash des Tokens aus dem Cookie oder null. */
function geraet_hash(): ?string
{
    $token = $_COOKIE[GERAET_COOKIE] ?? null;
    return is_string($token) && preg_match('/^[0-9a-f]{64}$/D', $token) ? hash('sha256', $token) : null;
}

function geraet_merken(int $benutzer_id, int $version): void
{
    $token = bin2hex(random_bytes(32));
    $bis = time() + GERAET_TAGE * 86400;
    abfrage('DELETE FROM gemerkte_geraete WHERE gueltig_bis < ?', [time()]);
    abfrage(
        'INSERT INTO gemerkte_geraete (benutzer_id, token_hash, sitzungsversion, gueltig_bis) VALUES (?, ?, ?, ?)',
        [$benutzer_id, hash('sha256', $token), $version, $bis]
    );
    geraet_cookie($token, $bis);
}

function geraet_vergessen(): void
{
    if (isset($_COOKIE[GERAET_COOKIE])) {
        abfrage('DELETE FROM gemerkte_geraete WHERE token_hash = ?', [geraet_hash() ?? '']);
        geraet_cookie('', 1);
    }
}

/** Nach einer eigenen Passwortänderung bleibt nur dieses Gerät gemerkt. */
function geraet_behalten(int $benutzer_id, int $version): void
{
    abfrage(
        'UPDATE gemerkte_geraete SET sitzungsversion = ? WHERE token_hash = ? AND benutzer_id = ? AND sitzungsversion = ?',
        [$version, geraet_hash() ?? '', $benutzer_id, $version - 1]
    );
}

/** Das Konto, das auf diesem Gerät angemeldet bleiben soll, oder null. */
function gemerktes_konto(): ?array
{
    $hash = geraet_hash();
    if ($hash === null) {
        return null;
    }
    return abfrage(
        'SELECT benutzer.* FROM benutzer
         JOIN gemerkte_geraete AS geraet ON geraet.benutzer_id = benutzer.id
         WHERE geraet.token_hash = ? AND geraet.gueltig_bis > ? AND benutzer.aktiv = 1
           AND geraet.sitzungsversion = benutzer.sitzungsversion',
        [$hash, time()]
    )->fetch() ?: null;
}

/* ---------- Bekannte Geräte ---------- */

const BEKANNT_COOKIE = 'bekannt';

function bekannt_unterschrift(string $email, string $nummer): string
{
    return hash_hmac('sha256', 'bekannt|' . $email . '|' . $nummer, formular_schluessel());
}

/** Nummer dieses Geräts, wenn sich das Konto hier schon einmal vollständig angemeldet hat. Es ersetzt keine Anmeldung. */
function bekanntes_geraet(string $email): ?string
{
    $wert = $_COOKIE[BEKANNT_COOKIE] ?? null;
    return is_string($wert) && preg_match('/^([0-9a-f]{32})\.([0-9a-f]{64})$/D', $wert, $teile)
        && hash_equals(bekannt_unterschrift($email, $teile[1]), $teile[2]) ? $teile[1] : null;
}

function geraet_bekannt_machen(string $email): void
{
    $nummer = bekanntes_geraet($email) ?? bin2hex(random_bytes(16));
    setcookie(BEKANNT_COOKIE, $nummer . '.' . bekannt_unterschrift($email, $nummer), [
        'expires' => time() + 365 * 86400, 'path' => '/admin/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}
