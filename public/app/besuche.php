<?php
declare(strict_types=1);

/*
 * Besucherzählung ohne Cookies und ohne fremde Dienste. Dauerhaft gespeichert werden nur Tageszahlen: pro Seite, dazu
 * für die ganze Website Besucher, Herkunft, Geräteart, erste Seite, Anfragen und Adressen, die es nicht gibt.
 * Um jemanden am selben Tag nicht doppelt zu zählen, gibt es eine Kennung aus IP-Adresse und Browser, die
 * mit einem Zufallswert verschlüsselt ist. Zufallswert und Kennungen werden beim ersten Besuch des nächsten
 * Tages gelöscht. Danach lässt sich niemand wiedererkennen.
 */

const ZEITRAEUME = ['7' => '7 Tage', '30' => '30 Tage', '90' => '90 Tage', 'jahr' => '12 Monate'];
const NICHT_ZAEHLEN_COOKIE = 'nicht_zaehlen';
const GANZE_WEBSITE = '*';
const KENNZAHL_MAX_WERTE = 50;
/** Bekannte Herkunft: Muster für den Server => Name. */
const HERKUNFT = [
    '~(^|\.)google\.[a-z.]+$~' => 'Google', '~(^|\.)bing\.com$~' => 'Bing', '~(^|\.)duckduckgo\.com$~' => 'DuckDuckGo',
    '~(^|\.)ecosia\.org$~' => 'Ecosia', '~(^|\.)yahoo\.com$~' => 'Yahoo', '~(^|\.)instagram\.com$~' => 'Instagram',
    '~(^|\.)(facebook\.com|fb\.com)$~' => 'Facebook', '~(^|\.)(linkedin\.com|lnkd\.in)$~' => 'LinkedIn',
    '~(^|\.)(youtube\.com|youtu\.be)$~' => 'YouTube', '~(^|\.)(chatgpt|openai)\.com$~' => 'ChatGPT',
];

/** Keine Menschen: Suchmaschinen, Programme, vorausgeladene Seiten. Auch Benutzer des Backends zählen nicht mit. */
function ist_besucher(): bool
{
    $browser = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return $_SERVER['REQUEST_METHOD'] === 'GET'
        && !isset($_COOKIE[NICHT_ZAEHLEN_COOKIE])
        && !str_contains(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch')
        && str_starts_with($browser, 'Mozilla/')
        && !preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|monitor|facebookexternalhit|scan|python|curl|wget/i', $browser);
}

function besuch_zaehlen(string $seite): void
{
    if (!ist_besucher()) {
        return;
    }
    try {
        transaktion(db(), function () use ($seite): void {
            $tag = date('Y-m-d');
            $salz = abfrage('SELECT salz FROM besucher_salz WHERE tag = ?', [$tag])->fetchColumn();
            if ($salz === false) {
                $salz = bin2hex(random_bytes(32));
                abfrage('DELETE FROM besucher_heute');
                abfrage('DELETE FROM besucher_salz');
                abfrage('INSERT INTO besucher_salz (tag, salz) VALUES (?, ?)', [$tag, $salz]);
            }
            $kennung = hash_hmac('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $_SERVER['HTTP_USER_AGENT'], $salz);
            $neu = abfrage('INSERT OR IGNORE INTO besucher_heute (seite, kennung) VALUES (?, ?)', [$seite, $kennung])->rowCount();
            abfrage(
                'INSERT INTO besuche (seite, tag, besucher, aufrufe) VALUES (?, ?, ?, 1)
                 ON CONFLICT (seite, tag) DO UPDATE SET besucher = besucher + excluded.besucher, aufrufe = aufrufe + 1',
                [$seite, $tag, $neu]
            );
            if (abfrage('INSERT OR IGNORE INTO besucher_heute (seite, kennung) VALUES (?, ?)', [GANZE_WEBSITE, $kennung])->rowCount()) {
                kennzahl_zaehlen('besucher');
                kennzahl_zaehlen('herkunft', herkunft());
                kennzahl_zaehlen('geraet', geraeteart());
                kennzahl_zaehlen('einstieg', $seite);
            }
        });
    } catch (Throwable $fehler) {
        // Eine Zählung darf nie die Website stören.
        fehler_vermerken($fehler);
    }
}

/** Zählt für den heutigen Tag eins dazu. Viele verschiedene Werte am selben Tag landen gemeinsam unter „Andere“. */
function kennzahl_zaehlen(string $art, string $wert = ''): void
{
    $tag = date('Y-m-d');
    $werte = abfrage('SELECT wert FROM kennzahlen WHERE art = ? AND tag = ?', [$art, $tag])->fetchAll(PDO::FETCH_COLUMN);
    if (count($werte) >= KENNZAHL_MAX_WERTE && !in_array($wert, $werte, true)) {
        $wert = 'Andere';
    }
    abfrage(
        'INSERT INTO kennzahlen (tag, art, wert, anzahl) VALUES (?, ?, ?, 1)
         ON CONFLICT (art, tag, wert) DO UPDATE SET anzahl = anzahl + 1',
        [$tag, $art, $wert]
    );
}

/** Von welcher Website jemand kommt. Nur der Name des Servers, nie die ganze Adresse. */
function herkunft(): string
{
    $server = strtolower((string) parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_HOST));
    $eigener = (string) strtok(strtolower($_SERVER['HTTP_HOST'] ?? ''), ':');
    if ($server === $eigener || strlen($server) > 100 || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/D', $server)) {
        return 'Direkt oder unbekannt';
    }
    foreach (HERKUNFT as $muster => $name) {
        if (preg_match($muster, $server)) {
            return $name;
        }
    }
    return (string) preg_replace('/^www\./', '', $server);
}

function geraeteart(): string
{
    $browser = $_SERVER['HTTP_USER_AGENT'];
    return match (true) {
        (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $browser) => 'Tablet',
        (bool) preg_match('/Mobi|iPhone|Android/i', $browser) => 'Handy',
        default => 'Computer',
    };
}

/** Merkt sich Adressen, die es nicht gibt. Suchversuche von Angreifern (Dateien wie .php) zählen nicht. */
function fehlaufruf_zaehlen(string $adresse): void
{
    if (!ist_besucher() || !mb_check_encoding($adresse, 'UTF-8') || !preg_match('~^[\pL\pN/_-]{1,150}(\.html?)?$~uD', $adresse) || str_starts_with($adresse, 'wp-')) {
        return;
    }
    try {
        transaktion(db(), function () use ($adresse): void {
            abfrage("DELETE FROM kennzahlen WHERE art = 'fehlt' AND tag < ?", [date('Y-m-d', strtotime('-90 days'))]);
            kennzahl_zaehlen('fehlt', $adresse);
        });
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
    }
}

/** Erster und letzter Tag eines Zeitraums, dahinter dasselbe für den gleich langen Zeitraum davor. */
function zeitraum_grenzen(string $zeitraum): array
{
    $heute = new DateTimeImmutable('today');
    [$von, $davor] = $zeitraum === 'jahr'
        ? [$heute->modify('first day of this month')->modify('-11 months'), '-1 year']
        : [$heute->modify('-' . ((int) $zeitraum - 1) . ' days'), '-' . (int) $zeitraum . ' days'];
    return array_map(
        fn (DateTimeImmutable $tag): string => $tag->format('Y-m-d'),
        [$von, $heute, $von->modify($davor), $heute->modify($davor)]
    );
}

/** Werte einer Kennzahl mit ihrer Summe, die größten zuerst. */
function kennzahl_werte(string $art, string $von, string $bis): array
{
    return abfrage(
        'SELECT wert, SUM(anzahl) AS summe FROM kennzahlen WHERE art = ? AND tag BETWEEN ? AND ? GROUP BY wert ORDER BY summe DESC, wert',
        [$art, $von, $bis]
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}

function kennzahl_summe(string $art, string $von, string $bis): int
{
    return array_sum(kennzahl_werte($art, $von, $bis));
}

/**
 * Zahlen für einen Zeitraum: eine Zeile pro Tag oder Monat, auch wenn niemand da war.
 * Mit GANZE_WEBSITE zählt jeder Besucher pro Tag nur einmal, egal wie viele Seiten er ansieht.
 */
function besuche_auswerten(string $seite, string $zeitraum): array
{
    $monatlich = $zeitraum === 'jahr';
    $zeilen = [];
    if ($monatlich) {
        $namen = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $erster = new DateTimeImmutable('first day of this month');
        for ($i = 11; $i >= 0; $i--) {
            $monat = $erster->modify("-$i months");
            $zeilen[$monat->format('Y-m')] = ['name' => $namen[(int) $monat->format('n') - 1] . $monat->format(' Y')];
        }
    } else {
        $tage = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        $heute = new DateTimeImmutable('today');
        for ($i = (int) $zeitraum - 1; $i >= 0; $i--) {
            $tag = $heute->modify("-$i days");
            $zeilen[$tag->format('Y-m-d')] = ['name' => $tage[(int) $tag->format('w')] . $tag->format(', d.m.')];
        }
    }
    $laenge = $monatlich ? 7 : 10;
    $zahlen = abfrage(
        $seite === GANZE_WEBSITE
            ? "SELECT substr(tag, 1, $laenge) AS abschnitt, SUM(b) AS besucher, SUM(a) AS aufrufe FROM (
                   SELECT tag, anzahl AS b, 0 AS a FROM kennzahlen WHERE art = 'besucher'
                   UNION ALL SELECT tag, 0, aufrufe FROM besuche
               ) WHERE tag >= ? GROUP BY abschnitt"
            : "SELECT substr(tag, 1, $laenge) AS abschnitt, SUM(besucher) AS besucher, SUM(aufrufe) AS aufrufe
               FROM besuche WHERE tag >= ? AND seite = ? GROUP BY abschnitt",
        [array_key_first($zeilen), ...($seite === GANZE_WEBSITE ? [] : [$seite])]
    )->fetchAll(PDO::FETCH_UNIQUE);
    foreach ($zeilen as $abschnitt => $zeile) {
        $zeilen[$abschnitt] = $zeile + ['abschnitt' => $abschnitt] + ($zahlen[$abschnitt] ?? ['besucher' => 0, 'aufrufe' => 0]);
    }
    return array_values($zeilen);
}

/** Besucher der letzten 30 Tage je Seite. */
function besucher_je_seite(): array
{
    return abfrage(
        'SELECT seite, SUM(besucher) FROM besuche WHERE tag >= ? GROUP BY seite',
        [date('Y-m-d', strtotime('-29 days'))]
    )->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Zahlen für die Achse links, von oben nach unten: höchstens fünf, in runden Schritten bis 0. */
function achsenwerte(int $hoechster): array
{
    for ($zehner = 1; ; $zehner *= 10) {
        foreach ([1, 2, 5] as $ziffer) {
            if ($hoechster <= 4 * $ziffer * $zehner) {
                $schritt = $ziffer * $zehner;
                return range((int) ceil(max(1, $hoechster) / $schritt) * $schritt, 0, -$schritt);
            }
        }
    }
}

/**
 * Summen, Balkendiagramm und Tabelle. Die Werte beim Überfahren zeigt admin.js an.
 * Beide Balken beginnen bei 0: Der blasse reicht bis zu den Aufrufen, davor steht der blaue mit den Besuchern.
 * $tabelle ist die Adresse, unter der es die Tabelle zum Herunterladen gibt.
 */
function besuche_ausgeben(array $besuche, string $tabelle, bool $mit_summen = true): void
{
    $besucher = array_column($besuche, 'besucher');
    $hoechster = max($besucher);
    $spitze = $besuche[array_search($hoechster, $besucher, true)];
    $anzeige = fn (array $z): string => $z['name'] . ': ' . zahl($z['besucher']) . ' Besucher, ' . zahl($z['aufrufe'])
        . ($z['aufrufe'] === 1 ? ' Aufruf' : ' Aufrufe');
    ?>
<?php if ($mit_summen): ?>
<dl class="kennzahlen">
    <div><dt>Besucher</dt><dd><?= zahl(array_sum($besucher)) ?></dd></div>
    <div><dt>Seitenaufrufe</dt><dd><?= zahl(array_sum(array_column($besuche, 'aufrufe'))) ?></dd></div>
<?php if ($hoechster > 0): ?>
    <div><dt>Am meisten los</dt><dd><?= e($spitze['name']) ?></dd></div>
<?php endif; ?>
</dl>
<?php endif; ?>
<?php if ($hoechster === 0): ?>
<p>In diesem Zeitraum gab es noch keine Besucher.</p>
<?php else:
    $schritt = 640 / count($besuche);
    $breite = min($schritt - 2, 40);
    $achse = achsenwerte(max($hoechster, ...array_column($besuche, 'aufrufe')));
    $hoehe = fn (int $wert): float => $wert ? max(3, round($wert / $achse[0] * 158, 1)) : 0;
    ?>
<div class="diagramm" data-diagramm>
    <p data-ablesen>Besucher und Aufrufe im Verlauf</p>
    <ul class="legende"><li>Besucher</li><li class="blass">Aufrufe</li></ul>
    <div class="zahlen" aria-hidden="true">
<?php foreach ($achse as $wert): ?>
        <span><?= zahl($wert) ?></span>
<?php endforeach; ?>
    </div>
    <svg viewBox="0 0 640 160" role="img" aria-label="Besucher und Aufrufe im Verlauf. Alle Werte stehen in der Tabelle darunter.">
<?php foreach (array_slice($achse, 0, -1) as $wert): $y = round(160 - $wert / $achse[0] * 158, 1); ?>
        <line x1="0" x2="640" y1="<?= $y ?>" y2="<?= $y ?>"/>
<?php endforeach; ?>
<?php foreach ($besuche as $i => $zeile): ?>
        <g data-text="<?= e($anzeige($zeile)) ?>">
            <rect class="flaeche" x="<?= round($i * $schritt, 2) ?>" y="0" width="<?= round($schritt, 2) ?>" height="160"/>
<?php foreach (['balken blass' => $hoehe($zeile['aufrufe']), 'balken' => $hoehe($zeile['besucher'])] as $klasse => $h): if ($h): ?>
            <rect class="<?= $klasse ?>" x="<?= round(($i + .5) * $schritt - $breite / 2, 2) ?>" y="<?= 160 - $h ?>" width="<?= round($breite, 2) ?>" height="<?= $h + 4 ?>" rx="<?= min(4, round($breite / 3, 1)) ?>"/>
<?php endif; endforeach; ?>
        </g>
<?php endforeach; ?>
    </svg>
    <div class="achse"><span><?= e($besuche[0]['name']) ?></span><span><?= e(end($besuche)['name']) ?></span></div>
</div>
<details>
    <summary>Als Tabelle</summary>
    <table>
        <thead><tr><th>Zeit</th><th>Besucher</th><th>Aufrufe</th></tr></thead>
        <tbody>
<?php foreach (array_reverse($besuche) as $zeile): ?>
            <tr><td><?= e($zeile['name']) ?></td><td><?= zahl($zeile['besucher']) ?></td><td><?= zahl($zeile['aufrufe']) ?></td></tr>
<?php endforeach; ?>
        </tbody>
    </table>
<?php if (darf('herunterladen')): ?>
    <p class="tabellenknopf"><a class="knopf klein zweitrangig" href="<?= e($tabelle) ?>"><?= symbol('download') ?>Tabelle herunterladen</a></p>
<?php endif; ?>
</details>
<?php endif; ?>
<p class="hilfe">Wer an zwei Tagen kommt, zählt zweimal. Suchmaschinen und Geräte, auf denen man sich im Backend angemeldet hat, zählen nicht mit.</p>
    <?php
}

function zahl(int $zahl): string
{
    return number_format($zahl, 0, ',', '.');
}
