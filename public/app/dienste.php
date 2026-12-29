<?php
declare(strict_types=1);

/*
 * Überblick über alles, was beim Besucher Daten speichert oder fremde Server einbindet.
 *
 * Welche Dienste eine Website nutzt, steht in design/dienste.php. Daraus entstehen Cookie-Banner, Cookie-Seite,
 * Datenschutzerklärung und die Anleitung für Claude. Was dort nicht steht, blockiert der Browser (csp_senden()),
 * und dienste_pruefen() meldet es.
 */

const DIENST_GRUPPEN = [
    'notwendig' => ['Notwendig', 'Ohne diese Dienste funktioniert die Website nicht. Sie sind immer aktiv.'],
    'medien' => ['Externe Inhalte', 'Zeigt Inhalte anderer Anbieter, zum Beispiel Videos und Karten.'],
    'statistik' => ['Statistik', 'Hilft uns zu verstehen, wie die Website genutzt wird.'],
    'marketing' => ['Marketing', 'Dient dazu, passende Werbung zu zeigen und ihren Erfolg zu messen.'],
];

/**
 * Bekannte Dienste. Ein Design übernimmt sie mit 'youtube' => [] und kann einzelne Angaben überschreiben.
 * hosts: fremde Server. cookies: [Name (* am Ende für beliebige Fortsetzung), Dauer, Zweck].
 * drittland: '' (nur EU), 'angemessen' (Angemessenheitsbeschluss) oder 'klauseln' (Standardvertragsklauseln).
 */
const BEKANNTE_DIENSTE = [
    'youtube' => [
        'name' => 'YouTube',
        'gruppe' => 'medien',
        'anbieter' => 'Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland',
        'zweck' => 'Videos zeigen',
        'daten' => 'IP-Adresse, aufgerufene Seite, Angaben zu Browser und Gerät, angesehene Videos',
        'hosts' => ['www.youtube-nocookie.com', 'www.youtube.com'],
        'cookies' => [
            ['__Secure-YNID', '6 Monate', 'Einstellungen, Fehlererkennung, Auswertung und je nach Einstellung Werbung'],
            ['__Secure-YENID', '13 Monate', 'Einstellungen, Schutz vor Missbrauch und Auswertung'],
            ['__Secure-ROLLOUT_TOKEN', '6 Monate', 'Einführung und Messung neuer Funktionen'],
            ['YSC', 'bis der Browser geschlossen wird', 'Schützt vor Missbrauch'],
        ],
        'drittland' => 'angemessen',
        'datenschutz' => 'https://policies.google.com/privacy',
    ],
    'google_maps' => [
        'name' => 'Google Maps',
        'gruppe' => 'medien',
        'anbieter' => 'Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland',
        'zweck' => 'Karten zeigen',
        'daten' => 'IP-Adresse, aufgerufene Seite, Angaben zu Browser und Gerät, Nutzung der Karte',
        'hosts' => ['www.google.com', 'maps.google.com'],
        'cookies' => [['NID', '6 Monate nach der letzten Nutzung', 'Einstellungen, Auswertung und je nach Einstellung Werbung']],
        'drittland' => 'angemessen',
        'datenschutz' => 'https://policies.google.com/privacy',
    ],
    'google_analytics' => [
        'name' => 'Google Analytics',
        'gruppe' => 'statistik',
        'anbieter' => 'Google Ireland Limited, Gordon House, Barrow Street, Dublin 4, Irland',
        'zweck' => 'die Nutzung der Website auswerten',
        'daten' => 'IP-Adresse, aufgerufene Seiten, Angaben zu Browser und Gerät, ungefährer Standort',
        'hosts' => ['www.googletagmanager.com', '*.google-analytics.com', '*.analytics.google.com'],
        'cookies' => [
            ['_ga', '2 Jahre', 'Unterscheidet Besucher'],
            ['_ga_*', '2 Jahre', 'Speichert den Stand des Besuchs'],
        ],
        'drittland' => 'angemessen',
        'datenschutz' => 'https://policies.google.com/privacy',
        // Braucht im Design zusätzlich 'kennung' => 'G-…'. Das Skript fügt kopfdaten() ein.
    ],
];

/** Diese Dateien gehören ins Design kopiert, statt sie von fremden Servern zu laden. */
const BESSER_LOKAL = ['fonts.googleapis.com', 'fonts.gstatic.com', 'cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'unpkg.com', 'code.jquery.com', 'use.fontawesome.com'];

const COOKIE_WAHL = 'cookie_wahl';
const COOKIE_WAHL_TAGE = 180;
const BLOCKIERT_HOECHSTENS = 50;

/** Alle Dienste dieser Website: [Schlüssel => Angaben]. Fehler im Design fallen hier sofort auf. */
function dienste(): array
{
    static $dienste = null;
    if ($dienste === null) {
        $datei = dirname(__DIR__) . '/design/dienste.php';
        $dienste = [];
        foreach (is_file($datei) ? require $datei : [] as $schluessel => $angaben) {
            $dienst = $angaben + (BEKANNTE_DIENSTE[$schluessel] ?? []) + ['hosts' => [], 'cookies' => [], 'drittland' => '', 'datenschutz' => ''];
            $fehlt = array_filter(['name', 'gruppe', 'anbieter', 'zweck', 'daten'], fn (string $feld): bool => ($dienst[$feld] ?? '') === '');
            $problem = match (true) {
                !preg_match('/^[a-z][a-z0-9_]*$/D', (string) $schluessel) => 'Der Schlüssel darf nur a-z, 0-9 und _ enthalten.',
                $fehlt !== [] => 'Es fehlt: ' . implode(', ', $fehlt) . '.',
                !isset(DIENST_GRUPPEN[$dienst['gruppe']]) => 'Diese Gruppe gibt es nicht.',
                !in_array($dienst['drittland'], ['', 'angemessen', 'klauseln'], true) => 'Bei drittland gibt es nur \'\', angemessen und klauseln.',
                (bool) preg_grep('/^(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $dienst['hosts'], PREG_GREP_INVERT) => 'Bei hosts nur Servernamen ohne https:// eintragen.',
                (bool) array_filter($dienst['cookies'], fn (mixed $c): bool => !is_array($c) || count($c) !== 3) => 'Jedes Cookie braucht Name, Dauer und Zweck.',
                $schluessel === 'google_analytics' && !preg_match('/^G-[A-Z0-9]+$/D', $dienst['kennung'] ?? '') => 'Es fehlt die Kennung in der Form G-….',
                default => null,
            };
            if ($problem !== null) {
                throw new RuntimeException('Der Dienst „' . $schluessel . '“ in design/dienste.php ist nicht richtig angelegt. ' . $problem);
            }
            $dienste[$schluessel] = $dienst;
        }
    }
    return $dienste;
}

/** Dienste, die erst nach einer Zustimmung laufen dürfen. */
function dienste_mit_einwilligung(): array
{
    return array_filter(dienste(), fn (array $dienst): bool => $dienst['gruppe'] !== 'notwendig');
}

/* ---------- Entscheidung des Besuchers ---------- */

/** Ändert sich, sobald Dienste dazukommen oder anders arbeiten. Dann gilt die alte Entscheidung nicht mehr. */
function cookie_fassung(): string
{
    $wesentlich = array_map(
        fn (array $d): array => [$d['gruppe'], $d['anbieter'], $d['zweck'], $d['daten'], $d['hosts'], $d['cookies'], $d['drittland']],
        dienste_mit_einwilligung()
    );
    ksort($wesentlich);
    return substr(hash('sha256', json_encode($wesentlich, JSON_THROW_ON_ERROR)), 0, 12);
}

/** Schlüssel der erlaubten Dienste oder null, wenn noch nicht oder für einen alten Stand entschieden wurde. */
function cookie_wahl(): ?array
{
    $teile = explode('.', is_string($_COOKIE[COOKIE_WAHL] ?? null) ? $_COOKIE[COOKIE_WAHL] : '');
    return array_shift($teile) === cookie_fassung()
        ? array_values(array_intersect($teile, array_keys(dienste_mit_einwilligung())))
        : null;
}

/** Für das Design: Darf dieser Dienst gerade geladen werden? */
function dienst_erlaubt(string $schluessel): bool
{
    $dienst = dienste()[$schluessel]
        ?? throw new InvalidArgumentException('Der Dienst „' . $schluessel . '“ steht nicht in design/dienste.php.');
    return $dienst['gruppe'] === 'notwendig' || in_array($schluessel, cookie_wahl() ?? [], true);
}

/** Speichert die Entscheidung aus Banner oder Platzhalter und führt zurück auf die Seite. */
function cookie_wahl_annehmen(): never
{
    $alle = array_keys(dienste_mit_einwilligung());
    $gewaehlt = is_array($_POST['dienste'] ?? null) ? $_POST['dienste'] : [];
    $einzeln = is_string($_POST['dienst'] ?? null) ? $_POST['dienst'] : null;
    $wahl = array_values(array_intersect($alle, match (true) {
        $einzeln !== null => [...(cookie_wahl() ?? []), $einzeln],
        ($_POST['wahl'] ?? '') === 'alle' => $alle,
        ($_POST['wahl'] ?? '') === 'auswahl' => $gewaehlt,
        default => [],
    }));
    $zurueck = is_string($_POST['zurueck'] ?? null) && preg_match('~^/[a-z0-9-]*$~D', $_POST['zurueck']) ? $_POST['zurueck'] : '/';
    // Nur die eigene Website darf hier etwas eintragen.
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true)) {
        setcookie(COOKIE_WAHL, implode('.', [cookie_fassung(), ...$wahl]), [
            'expires' => time() + COOKIE_WAHL_TAGE * 86400, 'path' => '/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
        cookies_aufraeumen($wahl);
    }
    header('Location: ' . $zurueck . '?cookies=gespeichert' . ($einzeln !== null && in_array($einzeln, $wahl, true) ? '#dienst-' . $einzeln : ''), true, 303);
    exit;
}

/** Löscht nach einem Widerruf die Cookies, die ein Dienst unter unserer Adresse angelegt hat. */
function cookies_aufraeumen(array $erlaubt): void
{
    // Dienste setzen Cookies oft für die ganze Domain, also auch für die übergeordneten Namen löschen.
    $domains = [''];
    for ($host = (string) strtok(strtolower($_SERVER['HTTP_HOST'] ?? ''), ':'); str_contains($host, '.'); $host = explode('.', $host, 2)[1]) {
        $domains[] = $host;
    }
    foreach (array_diff_key(dienste_mit_einwilligung(), array_flip($erlaubt)) as $dienst) {
        foreach (array_keys($_COOKIE) as $name) {
            if (cookie_passt((string) $name, $dienst['cookies'])) {
                foreach ($domains as $domain) {
                    setcookie((string) $name, '', ['expires' => 1, 'path' => '/', 'domain' => $domain]);
                }
            }
        }
    }
}

function cookie_passt(string $name, array $cookies): bool
{
    foreach ($cookies as [$muster]) {
        if ($name === $muster || (str_ends_with($muster, '*') && str_starts_with($name, substr($muster, 0, -1)))) {
            return true;
        }
    }
    return false;
}

/* ---------- Ausgabe für das Design ---------- */

function cookie_formular(string $inhalt): string
{
    return '<form class="cookie-wahl" method="post" action="/cookie-wahl">'
        . '<input type="hidden" name="zurueck" value="/' . e(aktuelle_seite()['adresse'] ?? '') . '">' . $inhalt . '</form>';
}

/** Der Banner. Leer, wenn es nichts zu entscheiden gibt oder schon entschieden ist. */
function cookie_banner(): string
{
    $dienste = dienste_mit_einwilligung();
    $wahl = cookie_wahl();
    if (!$dienste || ($wahl !== null && ($_GET['cookies'] ?? '') !== 'wahl')) {
        return '';
    }
    $auswahl = '';
    foreach (DIENST_GRUPPEN as $gruppe => [$name, $text]) {
        $eintraege = array_filter(dienste(), fn (array $dienst): bool => $dienst['gruppe'] === $gruppe);
        if (!$eintraege && $gruppe !== 'notwendig') {
            continue;
        }
        $auswahl .= '<fieldset class="cookie-gruppe"><legend>' . $name . '</legend><p>' . $text . '</p>';
        foreach ($eintraege as $schluessel => $dienst) {
            $auswahl .= '<label><input type="checkbox" name="dienste[]" value="' . e($schluessel) . '"'
                . ($gruppe === 'notwendig' ? ' checked disabled' : (in_array($schluessel, $wahl ?? [], true) ? ' checked' : ''))
                . '> ' . e($dienst['name']) . '</label>';
        }
        $auswahl .= '</fieldset>';
    }
    $namen = implode(', ', array_column($dienste, 'name'));
    return '<section class="cookie-banner" id="cookie-banner" aria-label="Cookie-Einstellungen">' . "\n"
        . '<h2>Cookies und fremde Dienste</h2>' . "\n"
        . '<p>Mit Ihrer Zustimmung nutzen wir: ' . e($namen) . '. Dabei können Daten auf Ihrem Gerät gespeichert und an diese Anbieter übertragen werden'
        . (array_filter(array_column($dienste, 'drittland')) ? ', auch in Länder außerhalb der EU' : '')
        . '. Die Zustimmung ist freiwillig. Sie können sie jederzeit unter „Cookie-Einstellungen“ ändern.</p>' . "\n"
        . '<p class="cookie-links"><a href="/cookies">Einzelheiten</a> <a href="/datenschutz">Datenschutz</a> <a href="/impressum">Impressum</a></p>' . "\n"
        . cookie_formular(
            '<div class="cookie-knoepfe"><button name="wahl" value="alle">Alle akzeptieren</button>'
            . '<button name="wahl" value="keine">Ablehnen</button></div>'
            . '<details' . ($wahl !== null ? ' open' : '') . '><summary>Auswählen</summary>' . $auswahl
            . '<button name="wahl" value="auswahl">Auswahl speichern</button></details>'
        ) . "\n</section>";
}

/** Link zum erneuten Öffnen des Banners. Leer, wenn es nichts zu entscheiden gibt. */
function cookie_link(string $klasse = ''): string
{
    return dienste_mit_einwilligung()
        ? '<a' . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . ' href="/' . e(aktuelle_seite()['adresse'] ?? '') . '?cookies=wahl#cookie-banner" rel="nofollow">Cookie-Einstellungen</a>'
        : '';
}

/** Eingebetteter Inhalt eines Dienstes, z. B. ein Video. Vor der Zustimmung ein Platzhalter mit Knopf. */
function dienst_inhalt(string $schluessel, string $adresse, string $titel): string
{
    static $gezeigt = [];
    $erlaubt = dienst_erlaubt($schluessel);
    $dienst = dienste()[$schluessel];
    if (!str_starts_with($adresse, 'https://') || !host_passt((string) parse_url($adresse, PHP_URL_HOST), $dienst['hosts'])) {
        throw new InvalidArgumentException('Die Adresse ' . $adresse . ' gehört nicht zum Dienst „' . $schluessel . '“.');
    }
    $id = isset($gezeigt[$schluessel]) ? '' : ' id="dienst-' . e($schluessel) . '"';
    $gezeigt[$schluessel] = true;
    if ($erlaubt) {
        return '<div class="dienst-inhalt"' . $id . '><iframe src="' . e($adresse) . '" title="' . e($titel)
            . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
    }
    return '<div class="dienst-platzhalter"' . $id . '><p><strong>' . e($titel) . '</strong></p>'
        . '<p>Dieser Inhalt kommt von ' . e($dienst['name']) . '. Beim Laden werden Daten an den Anbieter übertragen und möglicherweise Cookies gesetzt. '
        . '<a href="/cookies">Einzelheiten</a></p>'
        . cookie_formular('<button name="dienst" value="' . e($schluessel) . '">' . e($dienst['name']) . '-Inhalte laden</button>') . '</div>';
}

/** Skripte, die kopfdaten() nach einer Zustimmung einfügt. */
function dienst_skripte(): string
{
    if (!isset(dienste()['google_analytics']) || !dienst_erlaubt('google_analytics')) {
        return '';
    }
    $kennung = dienste()['google_analytics']['kennung'];
    return '    <script async src="https://www.googletagmanager.com/gtag/js?id=' . e($kennung) . '"></script>' . "\n"
        . "    <script>window.dataLayer = window.dataLayer || []; function gtag() { dataLayer.push(arguments); } gtag('js', new Date()); gtag('config', '" . e($kennung) . "');</script>\n";
}

/* ---------- Sperre im Browser ---------- */

/** Erlaubt dem Browser nur die eigene Website und die Dienste, denen zugestimmt wurde. */
function csp_senden(): void
{
    $hosts = '';
    foreach (dienste() as $schluessel => $dienst) {
        if (dienst_erlaubt((string) $schluessel)) {
            $hosts .= implode('', array_map(fn (string $host): string => ' https://' . $host, $dienst['hosts']));
        }
    }
    $regeln = "default-src 'self'$hosts; script-src 'self' 'unsafe-inline'$hosts; style-src 'self' 'unsafe-inline'$hosts;"
        . " img-src 'self' data:$hosts; font-src 'self' data:$hosts; object-src 'none'; base-uri 'self'";
    header('Content-Security-Policy: ' . $regeln . (isset($_COOKIE[NICHT_ZAEHLEN_COOKIE]) ? '; report-uri /blockiert' : ''));
}

/** Nimmt die Meldung des Browsers an, wenn er etwas blockiert hat. */
function blockiert_melden(): never
{
    http_response_code(204);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_COOKIE[NICHT_ZAEHLEN_COOKIE])) {
        exit;
    }
    $bericht = json_decode((string) file_get_contents('php://input', length: 8192), true, 8)['csp-report'] ?? null;
    $lesen = fn (string $feld, int $teil): string => is_string($bericht[$feld] ?? null) ? (string) parse_url($bericht[$feld], $teil) : '';
    $host = strtolower($lesen('blocked-uri', PHP_URL_HOST));
    $seite = $lesen('document-uri', PHP_URL_PATH);
    $bekannt = array_merge([], ...array_column(dienste(), 'hosts'));
    if (is_array($bericht) && preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $host) && strlen($host) <= 200
        && preg_match('~^/[a-z0-9-]*(/[a-z0-9-]+)?$~D', $seite) && !host_passt($host, $bekannt)) {
        abfrage(
            'INSERT INTO blockierte_server (host, seite, zeit) SELECT ?, ?, ? WHERE (SELECT COUNT(*) FROM blockierte_server) < ?
             ON CONFLICT (host) DO UPDATE SET seite = excluded.seite, zeit = excluded.zeit',
            [$host, $seite, time(), BLOCKIERT_HOECHSTENS]
        );
    }
    exit;
}

function blockierte_server(): array
{
    $bekannt = array_merge([], ...array_column(dienste(), 'hosts'));
    return array_filter(
        abfrage('SELECT host, seite, zeit FROM blockierte_server ORDER BY host')->fetchAll(),
        fn (array $zeile): bool => !host_passt($zeile['host'], $bekannt)
    );
}

function host_passt(string $host, array $erlaubt): bool
{
    foreach ($erlaubt as $muster) {
        if ($host === $muster || (str_starts_with($muster, '*.') && str_ends_with($host, substr($muster, 1)))) {
            return true;
        }
    }
    return false;
}

/* ---------- Erkennung ---------- */

/**
 * Durchsucht das Design nach fremden Servern und gespeicherten Daten, die nicht eingetragen sind.
 * Gibt [Text => sicher] zurück. Bei sicher = false kann es auch ein harmloser Link sein.
 */
function dienste_pruefen(): array
{
    $design = dirname(__DIR__) . '/design';
    $hosts = array_merge([], ...array_column(dienste(), 'hosts'));
    $cookies = array_merge([], ...array_column(dienste(), 'cookies'));
    $funde = [];
    $inhalte = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($design, FilesystemIterator::SKIP_DOTS)) as $datei) {
        $kurz = str_replace('\\', '/', substr((string) $datei, strlen($design) + 1));
        $endung = strtolower($datei->getExtension());
        if (!in_array($endung, ['php', 'css', 'js', 'mjs', 'html', 'svg'], true) || $kurz === 'dienste.php') {
            continue;
        }
        $code = $endung === 'php' ? php_strip_whitespace((string) $datei) : (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents((string) $datei));
        $inhalte[] = $code;
        // Einfache Links auf andere Websites und Namensräume in SVG-Dateien laden nichts.
        $code = (string) preg_replace('~\bxmlns(:\w+)?\s*=\s*(["\']).*?\2~is', '', $code);
        $code = (string) preg_replace('~<a\b[^>]*?\bhref\s*=\s*(["\'])https?://.*?\1~is', '<a', $code);
        preg_match_all('~(?:https?:|(?<=["\'(]))//([a-z0-9-]+(?:\.[a-z0-9-]+)*\.[a-z]{2,})~i', $code, $treffer);
        foreach (array_unique(array_map(strtolower(...), $treffer[1])) as $host) {
            if (!host_passt($host, [...$hosts, 'www.w3.org', 'schema.org'])) {
                $funde[$kurz . ': ' . host_erklaeren($host)] = $endung !== 'php' || host_bekannt($host);
            }
        }
        // Alles, was etwas auf dem Gerät speichert. Ohne lesbaren Namen bleibt er leer.
        preg_match_all('~\bset(?:raw)?cookie\s*\(\s*(?:["\']([^"\']+)["\'])?|\b(?:local|session)Storage\s*(?:\.setItem\s*\(|\[)\s*(?:["\']([^"\']+)["\'])?|document\.cookie\s*=(?!=)\s*(?:["\'`]([^=;"\'`]+)=)?|indexedDB\.open\s*\(\s*(?:["\']([^"\']+)["\'])?~', $code, $treffer, PREG_SET_ORDER);
        foreach ($treffer as $fund) {
            $name = implode('', array_slice($fund, 1));
            if ($name === '' || !cookie_passt($name, $cookies)) {
                $funde[$kurz . ': Speichert ' . ($name !== '' ? '„' . $name . '“' : 'etwas ohne erkennbaren Namen')
                    . ' auf dem Gerät des Besuchers, ist aber bei keinem Dienst unter cookies eingetragen.'] = true;
            }
        }
    }
    // Umgekehrt: Dienste, die eingetragen sind, aber nicht mehr vorkommen.
    $alles = implode("\n", $inhalte);
    foreach (dienste() as $schluessel => $dienst) {
        $spuren = [$schluessel, ...array_map(fn (string $h): string => ltrim($h, '*.'), $dienst['hosts']), ...array_map(fn (array $c): string => rtrim($c[0], '*'), $dienst['cookies'])];
        if ($schluessel !== 'google_analytics' && !array_filter($spuren, fn (string $spur): bool => str_contains($alles, $spur))) {
            $funde["dienste.php: „{$dienst['name']}“ ist eingetragen, kommt im Design aber nicht vor. Eintrag entfernen, wenn der Dienst nicht mehr genutzt wird."] = false;
        }
    }
    return $funde;
}

/** Stand für das Backend: 'aktuell' oder 'offen', wenn etwas nicht eingetragen ist. */
function dienste_zustand(): string
{
    return dienste_pruefen() || blockierte_server() ? 'offen' : 'aktuell';
}

function host_bekannt(string $host): bool
{
    return in_array($host, BESSER_LOKAL, true) || host_passt($host, array_merge(...array_column(BEKANNTE_DIENSTE, 'hosts')));
}

function host_erklaeren(string $host): string
{
    foreach (BEKANNTE_DIENSTE as $schluessel => $dienst) {
        if (host_passt($host, $dienst['hosts'])) {
            return "Nutzt {$dienst['name']} ($host), eingetragen ist es nicht. In design/dienste.php ergänzen: '$schluessel' => []";
        }
    }
    return in_array($host, BESSER_LOKAL, true)
        ? "Lädt Dateien von $host. Bitte herunterladen und im Design ablegen."
        : "Verweist auf den unbekannten Server $host. Wird von dort etwas geladen, den Dienst in design/dienste.php eintragen oder entfernen. Ein reiner Link ist in Ordnung.";
}

/* ---------- Anleitung für Claude ---------- */

/** Der aktuelle Stand und was daraus für Banner, Cookie-Seite und Datenschutz folgt. */
function dienste_anleitung(array $blockiert = []): string
{
    $dienste = dienste();
    $mit = dienste_mit_einwilligung();
    $funde = [...array_keys(dienste_pruefen()), ...array_map(fn (array $z): string => 'Im Browser blockiert auf ' . $z['seite'] . ': ' . host_erklaeren($z['host']), $blockiert)];
    $text = "# Cookies und Dienste dieser Website\n\nDiese Anleitung entsteht automatisch aus `public/design/dienste.php` und einer Prüfung des Designs.\n\n## Eingetragene Dienste\n";
    foreach ($dienste as $schluessel => $dienst) {
        $text .= "- **{$dienst['name']}** (`$schluessel`), Gruppe „" . DIENST_GRUPPEN[$dienst['gruppe']][0] . '“, '
            . ($dienst['gruppe'] === 'notwendig' ? 'ohne Zustimmung aktiv' : 'erst nach Zustimmung')
            . "\n  - Anbieter: {$dienst['anbieter']}\n  - Server: " . (implode(', ', $dienst['hosts']) ?: 'keine fremden')
            . "\n  - Cookies: " . (implode(', ', array_column($dienst['cookies'], 0)) ?: 'keine') . "\n";
    }
    $text .= ($dienste ? '' : "Keine.\n") . "\n## Zu erledigen\n" . ($funde ? '- ' . implode("\n- ", $funde) : 'Nichts. Es wurde nichts Unbekanntes gefunden.') . "\n";
    if ($mit) {
        $namen = implode(', ', array_column($mit, 'name'));
        $text .= "\n## Cookie-Banner\n"
            . "- Pflicht, weil diese Dienste eine Zustimmung brauchen: $namen.\n"
            . "- `<?= cookie_banner() ?>` auf jeder Seite einmal ausgeben, auch auf der 404-Seite, am besten in `fuss.php`. Texte, Dienste und Knöpfe kommen vom Kern.\n"
            . "- Nur per CSS gestalten: `.cookie-banner`, `.cookie-links`, `.cookie-knoepfe`, `.cookie-gruppe`.\n"
            . "- „Ablehnen“ und „Alle akzeptieren“ gleich groß, gleich auffällig und nebeneinander. Nichts vorauswählen.\n"
            . "- Impressum und Datenschutz müssen erreichbar bleiben, der Banner darf sie nicht verdecken. Auf dem Handy höchstens den halben Bildschirm füllen, darin scrollen lassen.\n"
            . "- `<?= cookie_link() ?>` neben Impressum und Datenschutz im Fuß ausgeben.\n"
            . "\n## Cookie-Seite\n"
            . "- Eine Seite mit der Adresse `cookies` in `seiten.php` anlegen, Name „Cookies“.\n"
            . "- Inhalt: `<h1>Cookies</h1>`, `<?= rechtstext('cookies') ?>` und `<?= cookie_link() ?>`. Den Text nicht selbst schreiben. Er enthält je Dienst Anbieter, Zweck, Daten, Cookies mit Dauer und Hinweise zu Ländern außerhalb der EU.\n"
            . "- Von jeder Seite aus verlinken.\n"
            . "\n## Dienste einbauen\n"
            . "- Videos, Karten und andere eingebettete Inhalte nur mit `<?= dienst_inhalt('SCHLÜSSEL', 'https://…', 'Titel') ?>`. Vor der Zustimmung erscheint ein Platzhalter (`.dienst-platzhalter`), danach der Inhalt (`.dienst-inhalt iframe`). Beide im selben Seitenverhältnis gestalten.\n"
            . "- Skripte nur in `<?php if (dienst_erlaubt('SCHLÜSSEL')): ?> … <?php endif; ?>`.\n"
            . (isset($mit['google_analytics']) ? "- Google Analytics fügt `kopfdaten()` selbst ein. Kein eigenes Skript dafür schreiben.\n" : '');
    } else {
        $text .= "\n## Cookie-Banner und Cookie-Seite\nBeides ist zurzeit nicht nötig, weil kein Dienst eine Zustimmung braucht. `cookie_banner()` und `cookie_link()` geben dann nichts aus und dürfen schon im Fuß stehen.\n";
    }
    return $text . <<<'TEXT'

## Neuen Dienst oder ein Plugin eintragen
In `public/design/dienste.php`. Bekannte Dienste brauchen nur den Schlüssel, z. B. `'youtube' => []`, `'google_maps' => []` oder `'google_analytics' => ['kennung' => 'G-…']`. Alle anderen vollständig:
```php
'buchung' => [
    'name' => 'Name des Dienstes',
    'gruppe' => 'medien',          // notwendig, medien, statistik oder marketing
    'anbieter' => 'Firma, Anschrift, Land',
    'zweck' => 'Termine online buchen',   // passt in den Satz „Wir nutzen den Dienst für: …“
    'daten' => 'IP-Adresse, …',
    'hosts' => ['app.beispiel.de'],       // alle fremden Server, * nur vorne: *.beispiel.de
    'cookies' => [['name', '30 Tage', 'Zweck']],
    'drittland' => '',             // '', 'angemessen' oder 'klauseln'
    'datenschutz' => 'https://…',
],
```
- Die Angaben beim Anbieter nachlesen, nie raten. Was sich nicht belegen lässt, beim Nutzer erfragen.
- `notwendig` nur, wenn die Website ohne den Dienst nicht das tut, was der Besucher ausdrücklich möchte. Im Zweifel den Nutzer fragen.
- Eigene Cookies und Einträge in localStorage genauso eintragen, mit dem Unternehmen selbst als Anbieter und ohne `hosts`.
- Auch Dienste eintragen, die nur der Server anspricht, wenn dabei Daten von Besuchern übertragen werden.
- Nicht eingetragene Server blockiert der Browser.

## Zum Schluss
1. `php werkzeuge/design-pruefen.php` ausführen, bis keine Fehler mehr kommen.
2. Im Browser prüfen: ablehnen, zustimmen, einzeln auswählen, Zustimmung widerrufen.
3. Dem Nutzer sagen: Im Backend unter „Rechtliches“ müssen Datenschutzerklärung und Cookie-Text neu geprüft und übernommen werden.

TEXT;
}
