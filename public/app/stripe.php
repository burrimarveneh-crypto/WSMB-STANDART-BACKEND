<?php
declare(strict_types=1);

/*
 * Verbindung zum Zahlungsanbieter Stripe, ohne Bibliothek. Jedes Konto aus konten.php kann eine eigene haben. Die Schlüssel liegen in daten/stripe.json und gehören nie ins Protokoll,
 * in Fehlermeldungen oder in eine Ausgabe. Kontonummern und Karten sieht das Backend nie, sie gibt der Kunde bei Stripe ein.
 */

/** Fest gewählt, damit sich Antworten nicht ändern, wenn Stripe Neues veröffentlicht. */
const STRIPE_VERSION = '2024-06-20';

/** $art: 'netz' (nichts entschieden, später noch einmal), 'zugang' (Schlüssel oder Rechte), 'abgelehnt'. */
final class StripeFehler extends RuntimeException
{
    public function __construct(string $meldung, public readonly string $art, public readonly string $kennung = '', public readonly array $zahlung = [])
    {
        parent::__construct($meldung);
    }
}

/** Nummer des Kontos => Schlüssel */
function stripe_alle_schluessel(): array
{
    $datei = daten_pfad('stripe.json');
    return is_file($datei) ? (array) (json_decode((string) file_get_contents($datei), true)['konten'] ?? []) : [];
}

function stripe_schluessel(int $konto): string
{
    return (string) (stripe_alle_schluessel()[$konto] ?? '');
}

/** Kann über dieses Konto abgebucht werden? null: kein Konto gewählt. */
function stripe_verbunden(?int $konto): bool
{
    return $konto !== null && stripe_schluessel($konto) !== '';
}

/** Ist mindestens ein Konto verbunden? */
function stripe_benutzt(): bool
{
    return stripe_alle_schluessel() !== [];
}

/** Im Testmodus von Stripe fließt kein echtes Geld. */
function stripe_ist_test(#[SensitiveParameter] string $schluessel): bool
{
    return str_contains(substr($schluessel, 0, 8), '_test_');
}

function stripe_test(int $konto): bool
{
    return stripe_ist_test(stripe_schluessel($konto));
}

/** '' entfernt den Schlüssel. */
function stripe_schluessel_speichern(int $konto, #[SensitiveParameter] string $schluessel): void
{
    $datei = daten_pfad('stripe.json');
    $alle = array_filter([$konto => $schluessel] + stripe_alle_schluessel(), fn (string $wert): bool => $wert !== '');
    if (!$alle) {
        if (is_file($datei)) {
            unlink($datei);
        }
        return;
    }
    $neu = $datei . '.neu';
    touch($neu);
    chmod($neu, 0600);
    if (file_put_contents($neu, json_encode(['konten' => (object) $alle], JSON_THROW_ON_ERROR)) === false || !rename($neu, $datei)) {
        throw new RuntimeException('Der Schlüssel für Stripe kann nicht gespeichert werden.');
    }
}

/** Beim Testen antwortet ein nachgestelltes Stripe auf dem eigenen PC. */
function stripe_adresse(): string
{
    $test = PHP_SAPI === 'cli-server' || PHP_SAPI === 'cli' ? getenv('WSMB_STRIPE') : false;
    return is_string($test) && preg_match('~^http://127\.0\.0\.1:\d+$~D', $test) ? $test : 'https://api.stripe.com';
}

/**
 * Ruft Stripe auf. Mit $daten wird geschrieben. $einmalig: Derselbe Schlüssel führt bei Stripe nie zu einer zweiten Ausführung.
 * Schreiben ohne $einmalig nur, wo doppelt nicht schadet.
 */
function stripe(int $konto, string $methode, string $pfad, array $daten = [], string $einmalig = '', #[SensitiveParameter] ?string $schluessel = null): array
{
    $adresse = stripe_adresse() . '/v1/' . $pfad;
    if ((str_starts_with($adresse, 'https://') && !extension_loaded('openssl')) || !ini_get('allow_url_fopen')) {
        throw new StripeFehler('Der Server erlaubt keine verschlüsselten Verbindungen nach außen. Schalte im Hosting openssl und allow_url_fopen ein.', 'zugang');
    }
    $kopf = ['Authorization: Bearer ' . ($schluessel ?? stripe_schluessel($konto)), 'Stripe-Version: ' . STRIPE_VERSION, 'User-Agent: ' . PRODUKT];
    $inhalt = http_build_query($daten);
    if ($methode === 'GET') {
        $adresse .= $daten ? '?' . $inhalt : '';
        $inhalt = '';
    } else {
        $kopf[] = 'Content-Type: application/x-www-form-urlencoded';
        $einmalig === '' || $kopf[] = 'Idempotency-Key: ' . $einmalig;
    }
    $verbindung = @fopen($adresse, 'r', false, stream_context_create(['http' => [
        'method' => $methode, 'header' => $kopf, 'content' => $inhalt, 'timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0,
    ]]));
    if (!$verbindung) {
        throw new StripeFehler('Stripe ist gerade nicht erreichbar.', 'netz');
    }
    $text = (string) stream_get_contents($verbindung, 4_000_000);
    $status = preg_match('~^HTTP/\S+ (\d{3})~', (string) (stream_get_meta_data($verbindung)['wrapper_data'][0] ?? ''), $teile) ? (int) $teile[1] : 0;
    fclose($verbindung);
    $antwort = json_decode($text, true);
    if ($status === 200 && is_array($antwort)) {
        return $antwort;
    }
    $fehler = is_array($antwort['error'] ?? null) ? $antwort['error'] : [];
    $code = (string) ($fehler['decline_code'] ?? $fehler['code'] ?? '');
    throw match (true) {
        // Bei 409 läuft derselbe Aufruf gerade schon.
        $status < 400, $status === 409, $status === 429, $status >= 500 => new StripeFehler('Stripe hat gerade nicht richtig geantwortet.', 'netz'),
        $status === 401 => new StripeFehler('Stripe nimmt den Schlüssel nicht mehr an. Trage ihn neu ein.', 'zugang'),
        $status === 403 => new StripeFehler('Dem Schlüssel für Stripe fehlt ein Recht.', 'zugang'),
        default => new StripeFehler(stripe_grund($code), 'abgelehnt', $code, is_array($fehler['payment_intent'] ?? null) ? $fehler['payment_intent'] : []),
    };
}

/** Alle Einträge einer Liste. */
function stripe_liste(int $konto, string $pfad, array $daten): array
{
    $alle = [];
    do {
        $seite = stripe($konto, 'GET', $pfad, ['limit' => 100] + $daten + ($alle ? ['starting_after' => end($alle)['id']] : []));
        array_push($alle, ...$seite['data']);
    } while (($seite['has_more'] ?? false) && $seite['data']);
    return $alle;
}

/** Warum eine Abbuchung nicht ging, in einfachen Worten. */
function stripe_grund(string $code): string
{
    return match ($code) {
        'insufficient_funds' => 'Das Konto war nicht gedeckt.',
        'account_closed' => 'Das Konto gibt es nicht mehr.',
        'debit_not_authorized', 'authorization_revoked', 'debit_disputed', 'debit_authorization_not_match', 'customer_initiated' => 'Der Kunde oder seine Bank hat der Abbuchung widersprochen.',
        'bank_account_restricted' => 'Das Konto erlaubt keine Lastschriften.',
        'invalid_account_number', 'branch_does_not_exist', 'incorrect_account_holder_name', 'incorrect_account_details' => 'Die Kontodaten stimmen nicht.',
        'expired_card' => 'Die Karte ist abgelaufen.',
        'authentication_required' => 'Die Bank verlangt eine Bestätigung durch den Kunden.',
        'lost_card', 'stolen_card', 'pickup_card' => 'Die Karte ist gesperrt.',
        'card_declined', 'generic_decline', 'do_not_honor', 'transaction_not_allowed' => 'Die Bank hat die Karte abgelehnt.',
        'amount_too_small' => 'Der Betrag ist für eine Abbuchung zu klein.',
        'amount_too_large', 'charge_exceeds_source_limit' => 'Der Betrag ist für eine Abbuchung zu hoch.',
        'charge_exceeds_weekly_limit', 'charge_exceeds_transaction_limit' => 'Das Limit für Abbuchungen bei Stripe ist erreicht.',
        'resource_missing' => 'Stripe kennt diese Zahlungsart nicht mehr.',
        'fraudulent' => 'Der Kunde sagt, die Zahlung war nicht von ihm.',
        'charge_already_refunded' => 'Der Betrag ist schon zurückgezahlt.',
        default => 'Die Bank oder Stripe hat abgelehnt' . (preg_match('/^[a-z_]{3,60}$/D', $code) ? ' (' . $code . ').' : '.'),
    };
}
