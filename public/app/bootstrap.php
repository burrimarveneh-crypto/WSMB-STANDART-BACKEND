<?php
declare(strict_types=1);

require_once __DIR__ . '/voraussetzungen.php';

const PRODUKT = 'WSMB-Digital';
const VERSION = '0.13.0';

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Vor allem anderen: Während eines Updates wartet hier jeder Aufruf.
require __DIR__ . '/kernwechsel.php';
kernwechsel_abwarten();

require __DIR__ . '/fehler.php';
require __DIR__ . '/datenbank.php';
require __DIR__ . '/sicherung.php';
require __DIR__ . '/aufgaben.php';
require __DIR__ . '/felder.php';
require __DIR__ . '/einstellungen.php';
require __DIR__ . '/medien.php';
require __DIR__ . '/seiten.php';
require __DIR__ . '/texte.php';
require __DIR__ . '/dateien.php';
require __DIR__ . '/inhalte.php';
require __DIR__ . '/formulare.php';
require __DIR__ . '/anfragen.php';
require __DIR__ . '/kunden.php';
require __DIR__ . '/vertraege.php';
require __DIR__ . '/termine.php';
require __DIR__ . '/terminpost.php';
require __DIR__ . '/kundenbereich.php';
require __DIR__ . '/rechnungen.php';
require __DIR__ . '/konten.php';
require __DIR__ . '/rechnungsdatei.php';
require __DIR__ . '/stripe.php';
require __DIR__ . '/zahlungen.php';
require __DIR__ . '/buchdatenbank.php';
require __DIR__ . '/buchhaltung.php';
require __DIR__ . '/kontenplan.php';
require __DIR__ . '/posten.php';
require __DIR__ . '/belege.php';
require __DIR__ . '/erechnung.php';
require __DIR__ . '/uebernahme.php';
require __DIR__ . '/bankdatei.php';
require __DIR__ . '/bank.php';
require __DIR__ . '/umsatzsteuer.php';
require __DIR__ . '/anlagen.php';
require __DIR__ . '/euer.php';
require __DIR__ . '/bilanz.php';
require __DIR__ . '/abschluss.php';
require __DIR__ . '/datev.php';
require __DIR__ . '/uebergabe.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/update.php';
require __DIR__ . '/seo.php';
require __DIR__ . '/dienste.php';
require __DIR__ . '/rechtliches.php';
require __DIR__ . '/wartung.php';
require __DIR__ . '/schutz.php';
require __DIR__ . '/websites.php';

// Das Design kommt getrennt vom Kern auf den Server. Bis dahin gibt es nichts zu zeigen.
if (PHP_SAPI !== 'cli' && !is_file(dirname(__DIR__) . '/design/seiten.php')) {
    meldungsseite_kopf(503);
    header('Retry-After: 60');
    echo meldungsseite_html('Hier entsteht eine neue Website', 'Bitte schau bald wieder vorbei.', '<p>Für den Betreiber: Der Ordner „design“ fehlt noch.</p>');
    exit;
}

/** Text sicher in HTML ausgeben. */
function e(string|int|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** true nur beim lokalen Vorschau-Server auf dem eigenen PC. */
function ist_lokal(): bool
{
    return PHP_SAPI === 'cli-server';
}

/** Adresse dieser Website, z. B. https://example.com. Ergibt sich aus dem Aufruf, nach einem Domainumzug ist nichts zu ändern. */
function basis_adresse(): string
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/D', $host)) {
        throw new RuntimeException('Ungültiger Hostname.');
    }
    return (ist_lokal() ? 'http://' : 'https://') . $host;
}

/**
 * Adresse, unter der zuletzt ein Administrator angemeldet war. Nur sie steht in E-Mails, die ohne Anmeldung
 * ausgelöst werden. Nach einem Domainumzug reicht eine Anmeldung unter der neuen Adresse.
 */
function backend_adresse(): string
{
    return (string) abfrage("SELECT wert FROM einstellungen WHERE schluessel = 'backend_adresse'")->fetchColumn();
}

/** true auf den vorläufigen Adressen von Hostinger. */
function ist_testadresse(): bool
{
    return str_ends_with(strtolower($_SERVER['HTTP_HOST'] ?? ''), '.hostingersite.com');
}

/** Suchmaschinen dürfen erst nach ausdrücklicher Freigabe rein und nie auf einer Testadresse. */
function darf_zu_google(): bool
{
    return einstellung('indexierbar') === '1' && !ist_testadresse();
}
