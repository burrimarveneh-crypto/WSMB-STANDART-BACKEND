<?php
declare(strict_types=1);

const DARSTELLUNGEN = ['hell' => 'Hell', 'dunkel' => 'Dunkel'];
const MENUESYMBOLE = [
    '/admin/' => 'uebersicht',
    '/admin/anfragen.php' => 'anfragen',
    '/admin/kunden.php' => 'kunden',
    '/admin/rechnungen.php' => 'zahlung',
    '/admin/buchhaltung.php' => 'buchhaltung',
    '/admin/termine.php' => 'termine',
    '/admin/seiten.php' => 'seiten',
    '/admin/inhalte.php' => 'inhalte',
    '/admin/firmendaten.php' => 'firmendaten',
    '/admin/rechtliches.php' => 'rechtliches',
    '/admin/medien.php' => 'medien',
    '/admin/design.php' => 'design',
    '/admin/suchmaschinen.php' => 'suche',
    '/admin/analysen.php' => 'analysen',
    '/admin/einstellungen.php' => 'einstellungen',
];

/** Links: alles, was die Website betrifft und der Benutzer sehen darf. */
function website_menue(): array
{
    $menue = ['/admin/' => 'Übersicht'];
    foreach (array_diff(array_keys(BEREICHE), BEREICHE_KONTOMENUE, array_diff(array_keys(BEREICHE_ZUSATZ), ZUSATZ_IM_MENUE)) as $bereich) {
        if (darf($bereich)) {
            $menue['/admin/' . $bereich . '.php'] = bereiche()[$bereich][0];
        }
        if ($bereich === 'seiten' && darf_inhalte()) {
            $menue['/admin/inhalte.php'] = 'Inhalte';
        }
    }
    return $menue;
}

/** Aufklappmenü oben rechts: eigenes Konto, Zugänge und System. */
function konto_menue(): array
{
    $menue = ['/admin/konto.php' => 'Mein Konto'];
    if (leitet_team()) {
        $menue['/admin/benutzer.php'] = ist_admin() ? 'Benutzer' : 'Mitarbeiter';
    }
    if (ist_admin()) {
        $menue['/admin/protokoll.php'] = 'Protokoll';
        $menue['/admin/system.php'] = 'System';
        // Nur wer andere Websites überwacht, braucht den Punkt. Den Anfang macht man unter „System“.
        if (websites_vorhanden()) {
            $menue['/admin/websites.php'] = 'Websites';
        }
    }
    foreach (array_filter(BEREICHE_KONTOMENUE, darf(...)) as $bereich) {
        $menue['/admin/' . $bereich . '.php'] = BEREICHE[$bereich][0];
    }
    return $menue;
}

function menue_links(array $menue): void
{
    $aktuell = match ($_SERVER['SCRIPT_NAME']) {
        '/admin/index.php' => '/admin/',
        '/admin/benutzer-bearbeiten.php', '/admin/kunde-einrichten.php' => '/admin/benutzer.php',
        '/admin/zwei-faktor.php' => '/admin/konto.php',
        '/admin/bild.php' => '/admin/medien.php',
        '/admin/anfrage.php', '/admin/eingangsbestaetigung.php' => '/admin/anfragen.php',
        '/admin/kunde.php', '/admin/kunde-bearbeiten.php', '/admin/ansprechpartner.php', '/admin/kundennotiz.php', '/admin/kunden-einlesen.php', '/admin/kundenbezeichnung.php',
        '/admin/vertraege.php', '/admin/vertrag.php', '/admin/vertrag-bearbeiten.php', '/admin/vertragsvorlagen.php', '/admin/vertragserinnerung.php',
        '/admin/vertrag-abrechnung.php', '/admin/kundenbereich.php', '/admin/kundenbereich-einstellungen.php' => '/admin/kunden.php',
        '/admin/rechnung.php', '/admin/zahlungskonten.php', '/admin/rechnungsvorlagen.php', '/admin/zahlungen.php', '/admin/rechnungseinstellungen.php' => '/admin/rechnungen.php',
        '/admin/buchen.php', '/admin/buchung.php', '/admin/journal.php', '/admin/buchkonten.php', '/admin/buchjahre.php', '/admin/bucheinrichtung.php',
        '/admin/buchfirma.php', '/admin/kontenplan.php', '/admin/steuerschluessel.php', '/admin/buchverlauf.php', '/admin/buchsicherung.php',
        '/admin/belege.php', '/admin/beleg.php', '/admin/offen.php', '/admin/buchzahlung.php', '/admin/lieferanten.php', '/admin/buchuebernahme.php',
        '/admin/bank.php', '/admin/bankumsatz.php', '/admin/bankspalten.php', '/admin/bankkonto.php', '/admin/bankregeln.php',
        '/admin/auswertungen.php', '/admin/umsatzsteuer.php', '/admin/gewinn.php', '/admin/euer.php', '/admin/anschaffungen.php',
        '/admin/bilanz.php', '/admin/jahresabschluss.php', '/admin/uebergabe.php', '/admin/steuerbuero.php' => '/admin/buchhaltung.php',
        '/admin/termin.php', '/admin/termin-bearbeiten.php', '/admin/zeit-sperren.php', '/admin/terminarten.php', '/admin/terminzeiten.php', '/admin/termineinstellungen.php' => '/admin/termine.php',
        '/admin/seite.php', '/admin/liste.php' => '/admin/seiten.php',
        '/admin/inhalt.php' => '/admin/inhalte.php',
        '/admin/wartung.php', '/admin/ueberwachung.php' => '/admin/system.php',
        '/admin/website.php', '/admin/websitemeldungen.php' => '/admin/websites.php',
        '/admin/weiterleitungen.php', '/admin/hauptadresse.php' => '/admin/suchmaschinen.php',
        '/admin/rechtstext.php', '/admin/dienste.php' => '/admin/rechtliches.php',
        default => $_SERVER['SCRIPT_NAME'],
    };
    $kunden = (darf('vertraege') ? count(kuendigungen_offen()) : 0) + (darf('kundenbereich') ? count(kundenbereich_offen()) : 0);
    $zahlung = darf('rechnungen') ? count(rechnungen_ueberfaellig()) + count(abrechnungen_blockiert()) : 0;
    $neu = ['/admin/kunden.php' => $kunden, '/admin/rechnungen.php' => $zahlung, '/admin/anfragen.php' => darf('anfragen') ? neue_anfragen() : 0, '/admin/termine.php' => darf('termine') ? count(termine_offen()) : 0];
    foreach ($menue as $pfad => $text) {
        echo '<a href="' . e($pfad) . '"' . ($pfad === $aktuell ? ' aria-current="page"' : '') . '>'
            . (isset(MENUESYMBOLE[$pfad]) ? symbol(MENUESYMBOLE[$pfad]) : '') . '<span>' . e($text) . '</span>'
            . (($neu[$pfad] ?? 0) ? '<span class="anzahl">' . $neu[$pfad] . '<span class="unsichtbar"> neu</span></span>' : '')
            . "</a>\n";
    }
}

/** 'hell' oder 'dunkel'. Vor der Anmeldung gilt die letzte Wahl auf diesem Gerät. */
function darstellung(): string
{
    $wert = benutzer()['darstellung'] ?? $_COOKIE['darstellung'] ?? '';
    return is_string($wert) && isset(DARSTELLUNGEN[$wert]) ? $wert : 'hell';
}

/** $zurueck: [Adresse, Text] für den Pfeil vor der Überschrift. $aktion: fertiges HTML rechts neben der Überschrift. */
function admin_kopf(string $titel, bool $mit_menue = true, ?array $zurueck = null, string $aktion = ''): void
{
    // Erst sammeln, dann senden, damit bei einem Fehler die Fehlerseite erscheinen kann.
    ob_start();
    ?>
<!doctype html>
<html lang="de" data-darstellung="<?= darstellung() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titel) ?> – <?= PRODUKT ?></title>
    <link rel="icon" type="image/png" href="/assets/admin/symbol.png">
    <link rel="stylesheet" href="/assets/admin/admin.css?v=<?= VERSION ?>">
    <script src="/assets/admin/admin.js?v=<?= VERSION ?>" defer></script>
    <script src="/assets/admin/entwurf.js?v=<?= VERSION ?>" defer></script>
    <script src="/assets/admin/bildauswahl.js?v=<?= VERSION ?>" defer></script>
    <script src="/assets/admin/hilfe.js?v=<?= VERSION ?>" defer></script>
</head>
<body class="<?= $mit_menue ? 'mit-menue' : 'ohne-menue' ?>"<?= $mit_menue ? ' data-benutzer="' . benutzer()['id'] . '"' : '' ?>>
<?php if ($mit_menue): ?>
<header class="leiste">
    <button class="menueknopf" type="button" popovertarget="menue" aria-label="Menü öffnen">
        <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <div class="marke">
        <?php logo_ausgeben() ?>
        <details class="kontomenue">
            <summary aria-label="Konto und Verwaltung" title="Konto und Verwaltung">
                <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6.5 8-6.5s8 2.5 8 6.5"/>
                </svg>
            </summary>
            <div class="klappe">
                <p><strong><?= e(benutzer()['name']) ?></strong><br><?= e(KONTOARTEN[kundenansicht() ? 'kundenadmin' : kontoart(benutzer())][0]) ?></p>
                <?php menue_links(konto_menue()) ?>
                <form method="post" action="/admin/abmelden.php">
                    <?= csrf_feld() ?>
                    <button>Abmelden</button>
                </form>
            </div>
        </details>
    </div>
    <!-- Bei wenig Platz eingeklappt (Popover), sonst per CSS immer sichtbar. -->
    <div class="menue" id="menue" popover>
        <button class="menueknopf" type="button" popovertarget="menue" popovertargetaction="hide" aria-label="Menü schließen">
            <svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
        <p class="kunde"><?= e(einstellung('firmenname')) ?></p>
        <nav aria-label="Website">
            <?php menue_links(website_menue()) ?>
        </nav>
        <nav class="backend" aria-label="Backend">
            <?php menue_links(['/admin/einstellungen.php' => 'Einstellungen']) ?>
        </nav>
        <a class="knopf zweitrangig ansehen" href="/" target="_blank" rel="noopener">Website ansehen<?= symbol('extern') ?></a>
    </div>
</header>
<?php if ($_SERVER['SCRIPT_NAME'] !== '/admin/hilfe.php'): ?>
<a class="hilfeknopf" href="/admin/hilfe.php?seite=<?= e(basename($_SERVER['SCRIPT_NAME'], '.php')) ?>" aria-label="Hilfe" title="Hilfe"><?= symbol('hilfe') ?></a>
<?php endif; ?>
<?php endif; ?>
<main>
<?php if ($mit_menue && kundenansicht()): ?>
    <form method="post" action="/admin/kundenansicht.php" class="tipp ansicht">
        <?= csrf_feld() ?>
        <p><strong>Ansicht des Kunden</strong><br>Du siehst das Backend wie ein Kundenadmin. Änderungen gelten trotzdem wirklich.</p>
        <button class="knopf klein" name="aktion" value="beenden">Ansicht beenden</button>
    </form>
<?php endif; ?>
<?php if (!$mit_menue) { logo_ausgeben(); } ?>
    <div class="seitenkopf">
<?php if ($zurueck): ?>
        <a class="rundknopf" href="<?= e($zurueck[0]) ?>" aria-label="<?= e($zurueck[1]) ?>" title="<?= e($zurueck[1]) ?>"><?= symbol('zurueck') ?></a>
<?php endif; ?>
        <h1><?= e($titel) ?></h1>
        <?= $aktion ?>
    </div>
<?php if ($hinweis = hinweis_holen()): ?>
    <p class="meldung erfolg" role="status"><?= e($hinweis) ?></p>
<?php endif;
}

function logo_ausgeben(): void
{
    $datei = darstellung() === 'dunkel' ? 'logo-dunkel' : 'logo';
    echo '<img class="produktlogo" src="/assets/admin/' . $datei . '.webp" alt="' . PRODUKT . '" width="600" height="171">' . "\n";
}

function admin_fuss(): void
{
    echo "</main>\n</body>\n</html>\n";
}

/** Kleines Schild zum Ergebnis von rechtstext_zustand(). */
function rechtstext_marker(string $zustand): string
{
    return '<span class="marker' . ($zustand === 'aktuell' ? ' gut' : '') . '">' . [
        'unvollstaendig' => 'Angaben fehlen',
        'offen' => 'Bitte prüfen',
        'veraltet' => 'Veraltet',
        'aktuell' => 'Aktuell',
    ][$zustand] . '</span>';
}

/** Knöpfe zum Blättern unter einer langen Liste. $filter bleibt dabei in der Adresse stehen. */
function blaettern(string $pfad, array $filter, int $seite, int $seiten): void
{
    if ($seiten < 2) {
        return;
    }
    $knopf = fn (int $ziel, string $text): string => '<a class="knopf klein zweitrangig" href="' . e($pfad . '?' . http_build_query($filter + ['seite' => $ziel])) . '">' . $text . '</a>';
    echo '<nav class="blaettern" aria-label="Seiten">' . ($seite > 1 ? $knopf($seite - 1, 'Zurück') : '') . '<span class="hilfe">Seite ' . $seite . ' von ' . $seiten . '</span>'
        . ($seite < $seiten ? $knopf($seite + 1, 'Weiter') : '') . "</nav>\n";
}

function fehlermeldung(?string $text): void
{
    if ($text !== null) {
        echo '<p class="meldung fehler" role="alert">' . e($text) . '</p>';
    }
}
