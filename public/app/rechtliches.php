<?php
declare(strict_types=1);

/*
 * Impressum, Datenschutzerklärung, Cookie-Text und Angaben zur Barrierefreiheit. Die Texte entstehen aus festen Bausteinen in rechtstexte/ und den Angaben
 * im Backend. Auf der Website erscheint immer nur die Fassung, die ein Administrator übernommen hat.
 *
 * Ein Text ist eine Liste von Blöcken: ['titel' | 'absatz' | 'wichtig', Text] oder ['liste', [Text, …]].
 */
require __DIR__ . '/rechtstexte/deutschland.php';

const RECHTSTEXTE = ['impressum' => 'Impressum', 'datenschutz' => 'Datenschutzerklärung', 'cookies' => 'Cookies', 'barrierefreiheit' => 'Barrierefreiheit'];

/** Texte, die diese Website braucht. Den Cookie-Text gibt es nur, wenn ein Dienst eingetragen ist, den zur Barrierefreiheit nur, wenn sie Pflicht ist. */
function rechtstexte(): array
{
    return array_diff_key(RECHTSTEXTE, dienste() ? [] : ['cookies' => 1], einstellung('barriere_pflicht') === BARRIERE_PFLICHT['ja'] ? [] : ['barrierefreiheit' => 1]);
}

/** Der Text, wie er mit den jetzigen Angaben aussehen würde. */
function rechtstext_entwurf(string $art): array
{
    return match ($art) {
        'impressum' => impressum_deutschland(),
        'datenschutz' => datenschutz_deutschland(),
        'cookies' => cookies_deutschland(),
        'barrierefreiheit' => barrierefreiheit_deutschland(),
    };
}

/** Was für einen Text noch fehlt: [Einstellung => Erklärung]. */
function rechtstext_fehlt(string $art): array
{
    $land = mb_strtolower(einstellung('land'));
    if (!in_array($land, ['deutschland', 'de', 'germany'], true)) {
        return ['land' => $land === '' ? 'Land' : 'Land: Die Texte gibt es bisher nur für Deutschland.'];
    }
    return match ($art) {
        'impressum' => impressum_fehlt_deutschland(),
        'datenschutz' => datenschutz_fehlt_deutschland(),
        'cookies' => [],
        'barrierefreiheit' => barrierefreiheit_fehlt_deutschland(),
    };
}

/** Was zur Barrierefreiheit noch zu entscheiden ist, oder null. */
function barrierefreiheit_hinweis(): ?string
{
    $wahl = einstellung('barriere_pflicht');
    $buchbar = array_filter(seiten(), fn (array $seite): bool => $seite['termine'] ?? false) !== [];
    return match (true) {
        $wahl === '' => 'Wer Verbrauchern auf der Website etwas verkauft oder Termine anbietet, muss sie oft barrierefrei gestalten und darüber informieren. Wähle unten aus, was für dieses Unternehmen gilt.'
            . ($buchbar ? ' Auf dieser Website lassen sich Termine anfragen.' : ''),
        $wahl === BARRIERE_PFLICHT['nein'] && $buchbar => 'Unten steht, dass die Website nur informiert. Auf ihr lassen sich aber Termine anfragen. Prüfe, ob die Auswahl noch stimmt.',
        default => null,
    };
}

/** Steht der Text auf einer Seite der Website? Die Seite zur Barrierefreiheit muss im Design erst angelegt werden. */
function rechtstext_sichtbar(string $art): bool
{
    return $art !== 'barrierefreiheit' || seite_nach_adresse($art) !== null;
}

/** Die übernommene Fassung oder null. */
function rechtstext_laden(string $art): ?array
{
    $zeile = abfrage('SELECT * FROM rechtstexte WHERE art = ?', [$art])->fetch();
    return $zeile ? ['inhalt' => json_decode($zeile['inhalt'], true, 8, JSON_THROW_ON_ERROR)] + $zeile : null;
}

function rechtstext_uebernehmen(string $art, array $inhalt): void
{
    abfrage(
        'INSERT INTO rechtstexte (art, inhalt, fassung, zeit) VALUES (?, ?, ?, ?)
         ON CONFLICT (art) DO UPDATE SET inhalt = excluded.inhalt, fassung = excluded.fassung, zeit = excluded.zeit',
        [$art, json_encode($inhalt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), BAUSTEINE_DEUTSCHLAND, time()]
    );
}

/** 'unvollstaendig' (Angaben fehlen), 'offen' (noch nie übernommen), 'veraltet' oder 'aktuell'. */
function rechtstext_zustand(string $art): string
{
    $fassung = rechtstext_laden($art);
    return match (true) {
        rechtstext_fehlt($art) !== [] => 'unvollstaendig',
        $fassung === null => 'offen',
        $fassung['inhalt'] !== rechtstext_entwurf($art) => 'veraltet',
        default => 'aktuell',
    };
}

/** Kennung eines Entwurfs. So wird nur übernommen, was in der Vorschau wirklich zu sehen war. */
function rechtstext_kennung(array $inhalt): string
{
    return hash('sha256', json_encode($inhalt, JSON_THROW_ON_ERROR));
}

function rechtstext_html(array $inhalt): string
{
    $html = '';
    foreach ($inhalt as [$art, $text]) {
        $html .= match ($art) {
            'titel' => '<h2>' . e($text) . '</h2>',
            'absatz' => '<p>' . rechtstext_zeilen($text) . '</p>',
            'wichtig' => '<p><strong>' . rechtstext_zeilen($text) . '</strong></p>',
            'liste' => '<ul><li>' . implode('</li><li>', array_map(rechtstext_zeilen(...), $text)) . '</li></ul>',
        } . "\n";
    }
    return $html;
}

/** Text mit Zeilenumbrüchen. Internet- und E-Mail-Adressen werden zu Links. */
function rechtstext_zeilen(string $text): string
{
    $teile = preg_split('~(https?://[^\s<>"]*[^\s<>".,;:)]|[\w.+-]+@[\w-]+(?:\.[\w-]+)+)~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($teile as $i => &$teil) {
        $link = $i % 2 ? (str_contains($teil, '://') ? $teil : 'mailto:' . $teil) : null;
        $teil = $link === null ? nl2br(e($teil)) : '<a href="' . e($link) . '">' . e($teil) . '</a>';
    }
    return implode('', $teile);
}

/** Für das Design: rechtstext('impressum'), rechtstext('datenschutz'), rechtstext('cookies') oder rechtstext('barrierefreiheit'), ohne Hauptüberschrift. */
function rechtstext(string $art): string
{
    if (!isset(RECHTSTEXTE[$art])) {
        throw new InvalidArgumentException('Den Rechtstext „' . $art . '“ gibt es nicht.');
    }
    $fassung = rechtstext_laden($art);
    return '<div class="rechtstext">' . "\n" . ($fassung
        ? rechtstext_html($fassung['inhalt']) . '<p>Stand: ' . date('d.m.Y', $fassung['zeit']) . '</p>'
        : '<p>Dieser Text wird gerade vorbereitet.</p>') . "\n</div>";
}
