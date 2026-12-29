<?php
declare(strict_types=1);

/*
 * Wartungsmodus: Besucher sehen eine Hinweisseite, wer im Backend angemeldet ist, sieht die Website wie immer.
 * Die Anmeldung gilt nur unter /admin/, deshalb bekommt die Website dafür ein eigenes, unterschriebenes Cookie.
 */
const VORSCHAU_COOKIE = 'vorschau';
const VORSCHAU_DAUER = 12 * 60 * 60;

function wartung_aktiv(): bool
{
    return einstellung('wartung_an') === '1';
}

function vorschau_unterschrift(int $bis): string
{
    return hash_hmac('sha256', 'vorschau|' . $bis, formular_schluessel());
}

/** Restzeit der Freigabe auf diesem Gerät in Sekunden, 0 ohne Freigabe. */
function vorschau_restzeit(): int
{
    $wert = $_COOKIE[VORSCHAU_COOKIE] ?? null;
    return is_string($wert) && preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/D', $wert, $teile)
        && hash_equals(vorschau_unterschrift((int) $teile[1]), $teile[2]) ? max(0, (int) $teile[1] - time()) : 0;
}

function vorschau_cookie(string $wert, int $bis): void
{
    setcookie(VORSCHAU_COOKIE, $wert, ['expires' => $bis, 'path' => '/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Läuft auf jeder Adminseite, solange der Wartungsmodus an ist. */
function vorschau_erlauben(): void
{
    if (vorschau_restzeit() < VORSCHAU_DAUER / 2) {
        $bis = time() + VORSCHAU_DAUER;
        vorschau_cookie($bis . '.' . vorschau_unterschrift($bis), $bis);
    }
}

function vorschau_beenden(): void
{
    if (isset($_COOKIE[VORSCHAU_COOKIE])) {
        vorschau_cookie('', 1);
    }
}

/** Impressum und Datenschutzerklärung bleiben auch jetzt erreichbar. */
function wartungsseite_ausgeben(string $adresse): void
{
    $rechtliches = array_filter(['impressum' => 'Impressum', 'datenschutz' => 'Datenschutz'], fn (string $art): bool => rechtstext_laden($art) !== null, ARRAY_FILTER_USE_KEY);
    $logo = bild_finden(einstellung('logo'));
    $kopf = '<p class="marke">' . ($logo ? bild_html(['alt' => einstellung('firmenname')] + $logo, 'klein') : e(einstellung('firmenname'))) . '</p>';
    $links = '';
    foreach ($rechtliches as $art => $name) {
        $links .= '<a href="/' . $art . '">' . $name . '</a>';
    }
    $links = $links === '' ? '' : '<p class="links">' . $links . '</p>';
    if (isset($rechtliches[$adresse])) {
        meldungsseite_kopf(200);
        header('X-Robots-Tag: noindex');
        echo meldungsseite_html(RECHTSTEXTE[$adresse], '', rechtstext($adresse) . $links, $kopf);
        return;
    }
    meldungsseite_kopf(503);
    header('Retry-After: 3600');
    $kontakt = array_filter([
        einstellung('telefon') === '' ? '' : 'Telefon: <a href="tel:' . e(preg_replace('/[^+0-9]/', '', einstellung('telefon'))) . '">' . e(einstellung('telefon')) . '</a>',
        einstellung('email') === '' ? '' : 'E-Mail: <a href="mailto:' . e(einstellung('email')) . '">' . e(einstellung('email')) . '</a>',
    ]);
    echo meldungsseite_html('Wir sind gleich zurück', einstellung('wartung_text'), ($kontakt ? '<p>' . implode('<br>', $kontakt) . '</p>' : '') . $links, $kopf);
}
