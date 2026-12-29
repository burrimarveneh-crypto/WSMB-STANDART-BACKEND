<?php
declare(strict_types=1);

/* Alles für Suchmaschinen und für die Vorschau beim Teilen: Titel, Angaben im Kopf, Weiterleitungen und SEO-Check. */

/** Auswahl im Backend => Typ bei schema.org. So versteht Google, was für ein Unternehmen es ist. */
const BRANCHEN = [
    'Unternehmen mit Standort' => 'LocalBusiness',
    'Unternehmen ohne Kundenverkehr' => 'Organization',
    'Restaurant' => 'Restaurant',
    'Café' => 'CafeOrCoffeeShop',
    'Bäckerei' => 'Bakery',
    'Hotel oder Pension' => 'LodgingBusiness',
    'Geschäft' => 'Store',
    'Handwerk und Bau' => 'HomeAndConstructionBusiness',
    'Autowerkstatt' => 'AutoRepair',
    'Friseur' => 'HairSalon',
    'Kosmetik und Wellness' => 'HealthAndBeautyBusiness',
    'Arztpraxis oder Gesundheit' => 'MedicalBusiness',
    'Kanzlei oder Rechtsberatung' => 'LegalService',
    'Immobilien' => 'RealEstateAgent',
    'Sport und Fitness' => 'SportsActivityLocation',
];
const TITEL_LAENGE = 60;
const BESCHREIBUNG_LAENGE = [70, 160];

/** Der Titel, wie er im Browser-Tab und bei Google steht. */
function seitentitel(?array $seite, string $titel = ''): string
{
    $name = einstellung('firmenname');
    $titel = $titel ?: ($seite['titel'] ?? '') ?: (($seite['adresse'] ?? '') === '' ? $name : $seite['name']);
    return mb_stripos($titel, $name) === false ? $titel . ' – ' . $name : $titel;
}

function seitenbeschreibung(?array $seite): string
{
    return ($seite['beschreibung'] ?? '') ?: einstellung('seo_beschreibung');
}

/** Angaben für Teilen, Bestätigung bei Google und Bing und Firmendaten für Google. Teil von kopfdaten(). */
function seo_kopf(array $seite, string $titel, string $beschreibung): string
{
    $adresse = basis_adresse() . '/' . $seite['adresse'];
    $angaben = ['og:type' => isset($seite['eintrag']) ? 'article' : 'website', 'og:locale' => 'de_DE', 'og:site_name' => einstellung('firmenname'),
        'og:title' => $titel, 'og:description' => $beschreibung, 'og:url' => $adresse];
    if ($bild = bild_finden(($seite['teilen_bild'] ?? '') ?: einstellung('teilen_bild'))) {
        $angaben += ['og:image' => basis_adresse() . bild_adresse($bild, 'teilen'), 'og:image:width' => '1200', 'og:image:height' => '630', 'og:image:alt' => $bild['alt']];
    }
    $html = '';
    foreach (array_filter($angaben, fn (string $wert): bool => $wert !== '') as $name => $wert) {
        $html .= '    <meta property="' . $name . '" content="' . e($wert) . "\">\n";
    }
    $html .= '    <meta name="twitter:card" content="' . ($bild ? 'summary_large_image' : 'summary') . "\">\n";
    if ($seite['adresse'] !== '') {
        return $html;
    }
    foreach (['google-site-verification' => 'google_bestaetigung', 'msvalidate.01' => 'bing_bestaetigung'] as $name => $schluessel) {
        if (einstellung($schluessel) !== '') {
            $html .= '    <meta name="' . $name . '" content="' . e(einstellung($schluessel)) . "\">\n";
        }
    }
    $firma = firmenangaben($adresse, $beschreibung);
    return $html . ($firma ? '    <script type="application/ld+json">'
        . json_encode($firma, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n" : '');
}

/** Firmendaten in der Form von schema.org. Leer, solange keine Branche gewählt ist. */
function firmenangaben(string $adresse, string $beschreibung): array
{
    $typ = BRANCHEN[einstellung('seo_branche')] ?? null;
    if ($typ === null) {
        return [];
    }
    $logo = bild_finden(einstellung('logo'));
    $anschrift = array_filter(['streetAddress' => einstellung('strasse'), 'postalCode' => einstellung('plz'),
        'addressLocality' => einstellung('ort'), 'addressCountry' => einstellung('land')]);
    return array_filter([
        '@context' => 'https://schema.org',
        '@type' => $typ,
        'name' => einstellung('firmenname'),
        'url' => $adresse,
        'description' => $beschreibung,
        'telephone' => einstellung('telefon'),
        'email' => einstellung('email'),
        'logo' => $logo ? basis_adresse() . bild_adresse($logo) : '',
        'address' => $anschrift ? ['@type' => 'PostalAddress'] + $anschrift : [],
        'sameAs' => array_values(array_filter([einstellung('instagram'), einstellung('facebook'), einstellung('linkedin')])),
    ]);
}

function robots_ausgeben(): void
{
    header('Content-Type: text/plain; charset=utf-8');
    // Ohne Freigabe sperrt noindex auf jeder Seite. Dafür muss Google die Seiten lesen dürfen.
    echo "User-agent: *\nDisallow:\n", darf_zu_google() ? "\nSitemap: " . basis_adresse() . "/sitemap.xml\n" : '';
}

/* ---------- Hauptadresse ---------- */

/** Dieselbe Domain mit statt ohne „www“ oder umgekehrt. null auf Testadressen und dem eigenen PC. */
function adresse_mit_oder_ohne_www(string $host): ?string
{
    if (ist_testadresse() || !preg_match('/^(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]+$/D', $host) || str_ends_with($host, '.localhost')) {
        return null;
    }
    return str_starts_with($host, 'www.') ? substr($host, 4) : 'www.' . $host;
}

/** Festgelegte Schreibweise der Domain, z. B. „www.example.com“, sonst leer. */
function hauptadresse(): string
{
    return (string) abfrage("SELECT wert FROM einstellungen WHERE schluessel = 'hauptadresse'")->fetchColumn();
}

/** Der Hostname dieses Aufrufs. */
function aktueller_host(): string
{
    return (string) preg_replace('~^https?://~', '', basis_adresse());
}

/**
 * Führt Besucher von „www.example.com“ auf „example.com“ oder umgekehrt. Das Backend bleibt unter beiden Adressen
 * erreichbar, damit man sich nicht aussperren kann. Andere Domains bleiben unberührt, z. B. nach einem Umzug.
 */
function auf_hauptadresse_leiten(): void
{
    $haupt = hauptadresse();
    $ziel = $_SERVER['REQUEST_URI'] ?? '';
    if ($haupt === '' || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true) || !str_starts_with($ziel, '/')
        || adresse_mit_oder_ohne_www(aktueller_host()) !== $haupt) {
        return;
    }
    // Browser merken sich 301 sonst unbegrenzt, auch wenn die Einstellung später geändert wird.
    header('Cache-Control: max-age=3600');
    header('Location: ' . (ist_lokal() ? 'http://' : 'https://') . $haupt . $ziel, true, 301);
    exit;
}

/* ---------- Weiterleitungen ---------- */

/** Einheitliche Schreibweise: ohne Domain, Parameter und Schrägstriche am Rand, klein geschrieben. */
function alte_adresse(string $eingabe): string
{
    $pfad = preg_replace('~^https?://[^/]*~i', '', trim($eingabe));
    return mb_strtolower(trim(rawurldecode(preg_split('/[?#]/', $pfad)[0]), '/ '));
}

/** Neue Adresse zu einer alten oder null. */
function weiterleitung_finden(string $alt): ?string
{
    $ziel = abfrage('SELECT ziel FROM weiterleitungen WHERE alt = ?', [mb_strtolower($alt)])->fetchColumn();
    return $ziel === false || !isset(seiten()[$ziel]) ? null : '/' . seiten()[$ziel]['adresse'];
}

/** Aufgerufene Adressen der letzten 30 Tage, die es nicht gibt und die nirgendwohin führen: [Adresse => Aufrufe]. */
function fehlende_adressen(): array
{
    $zahlen = abfrage(
        "SELECT wert, SUM(anzahl) AS summe FROM kennzahlen WHERE art = 'fehlt' AND tag >= ?
         AND wert NOT IN (SELECT alt FROM weiterleitungen) GROUP BY wert ORDER BY summe DESC, wert LIMIT 30",
        [date('Y-m-d', strtotime('-29 days'))]
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_diff_key($zahlen, array_flip(array_column(seiten(), 'adresse')));
}

/* ---------- SEO-Check ---------- */

/** Prüfpunkte: Liste aus [erfüllt, Titel, Erklärung, Adresse im Backend zum Beheben]. */
function seo_pruefen(): array
{
    $seo = '/admin/suchmaschinen.php#';
    $punkte = [
        [darf_zu_google(), 'Freigabe für Google', ist_testadresse() && einstellung('indexierbar') === '1'
            ? 'Auf einer Testadresse bleibt die Website gesperrt.' : 'Die Website ist noch für Google gesperrt.', $seo . 'indexierbar'],
        [einstellung('seo_beschreibung') !== '', 'Allgemeine Beschreibung', 'Sie fehlt noch.', $seo . 'seo_beschreibung'],
        [einstellung('teilen_bild') !== '', 'Bild beim Teilen', 'Ohne Bild wirkt ein geteilter Link, z. B. in WhatsApp, unscheinbar.', $seo . 'teilen_bild'],
        [einstellung('seo_branche') !== '', 'Branche für Google', 'Ohne Branche erhält Google keine Firmendaten in lesbarer Form.', $seo . 'seo_branche'],
        [einstellung('strasse') !== '' && einstellung('ort') !== '' && einstellung('telefon') !== '', 'Anschrift und Telefon',
            'Wichtig, damit man die Firma in der Umgebung findet.', '/admin/firmendaten.php#strasse'],
        [einstellung('google_bestaetigung') !== '', 'Google Search Console', 'Dort siehst du, mit welchen Suchbegriffen man dich findet.', $seo . 'google_bestaetigung'],
    ];
    $andere = adresse_mit_oder_ohne_www(aktueller_host());
    if ($andere !== null) {
        $punkte[] = [in_array(hauptadresse(), [aktueller_host(), $andere], true), 'Feste Hauptadresse',
            'Google kann die Website mit und ohne „www“ doppelt führen.', '/admin/hauptadresse.php'];
    }
    $fehlend = count(fehlende_adressen());
    $punkte[] = [$fehlend === 0, 'Alte und falsche Adressen', ($fehlend === 1 ? '1 aufgerufene Adresse gibt' : $fehlend . ' aufgerufene Adressen gibt') . ' es nicht.', '/admin/weiterleitungen.php'];

    $seiten = array_filter(
        array_map(fn (int|string $s): array => seite_laden((string) $s), array_keys(seiten())),
        fn (array $s): bool => $s['google'] && !in_array($s['adresse'], array_keys(RECHTSTEXTE), true)
    );
    $titel = array_count_values(array_map(fn (array $s): string => seitentitel($s), $seiten));
    $texte = array_count_values(array_filter(array_column($seiten, 'beschreibung')));
    foreach ($seiten as $seite) {
        $voll = seitentitel($seite);
        $text = $seite['beschreibung'];
        $laenge = mb_strlen($text);
        $hier = '/admin/seite.php?seite=' . $seite['schluessel'];
        $punkte[] = [$problem = match (true) {
            $seite['titel'] === '' => 'Es gibt noch keinen eigenen Titel.',
            mb_strlen($voll) > TITEL_LAENGE => 'Mit ' . mb_strlen($voll) . ' Zeichen zu lang, Google kürzt ihn. Am besten höchstens ' . TITEL_LAENGE . '.',
            $titel[$voll] > 1 => 'Eine andere Seite hat denselben Titel.',
            default => null,
        }, 'Titel: ' . $seite['name'], $problem ?? '', $hier . '#titel'];
        $punkte[] = [$problem = match (true) {
            $text === '' => 'Die eigene Beschreibung fehlt.',
            $laenge < BESCHREIBUNG_LAENGE[0] => 'Mit ' . $laenge . ' Zeichen recht kurz. Gut sind ' . implode(' bis ', BESCHREIBUNG_LAENGE) . '.',
            $laenge > BESCHREIBUNG_LAENGE[1] => 'Mit ' . $laenge . ' Zeichen zu lang, Google kürzt sie. Gut sind ' . implode(' bis ', BESCHREIBUNG_LAENGE) . '.',
            $texte[$text] > 1 => 'Eine andere Seite hat dieselbe Beschreibung.',
            default => null,
        }, 'Beschreibung: ' . $seite['name'], $problem ?? '', $hier . '#beschreibung'];
        $ohne = array_filter(seitenmedien($seite), fn (array $m): bool => str_contains($m['html'], ' alt=""'));
        if ($ohne) {
            $punkte[] = [false, 'Bilder: ' . $seite['name'], 'Ohne Bildbeschreibung: ' . implode(', ', array_column($ohne, 'name')) . '.', $hier . '#medien'];
        }
    }
    // Bei Titel und Beschreibung steht vorne das Problem, null heißt erfüllt.
    return array_map(fn (array $p): array => [$p[0] === true || $p[0] === null, $p[1], $p[2], $p[3]], $punkte);
}
