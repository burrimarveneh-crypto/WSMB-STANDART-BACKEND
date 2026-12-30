<?php
declare(strict_types=1);

/* Alles, was ein Design braucht. Texte aus dem Backend immer mit e() ausgeben. */

require __DIR__ . '/terminbuchung.php';
require __DIR__ . '/kundenbereich_website.php';

/** Die Seite, die gerade angezeigt wird, oder null auf der Fehlerseite. */
function aktuelle_seite(?array $setzen = null): ?array
{
    static $seite = null;
    return $seite = $setzen ?? $seite;
}

function seite_ausgeben(array $seite): void
{
    aktuelle_seite($seite);
    require $seite['vorlage'] ?? seitendatei($seite['schluessel']);
}

/**
 * Das Bild eines Platzes aus design/seiten.php als img-Element. Leer, wenn es im Backend gelöscht wurde.
 * $sizes sagt dem Browser, wie breit das Bild angezeigt wird, z. B. '(min-width: 60rem) 50vw, 100vw'.
 */
function seitenbild(string $platz, string $klasse = '', string $groesse = 'gross', string $sizes = ''): string
{
    return seitenmedien(aktuelle_seite(), $groesse, $klasse, $sizes)[$platz]['html']
        ?? throw new InvalidArgumentException('Das Bild „' . $platz . '“ steht nicht in design/seiten.php.');
}

/** Ein Text, den der Kunde pflegt, siehe 'texte' in design/seiten.php. Immer mit e() oder absaetze() ausgeben. */
function seitentext(string $name, ?string $seite = null): string
{
    $seite ??= aktuelle_seite()['schluessel'] ?? '';
    if ((seiten()[$seite]['texte'][$name][1] ?? 'liste') === 'liste') {
        throw new InvalidArgumentException('Den Text „' . $name . '“ gibt es bei der Seite „' . $seite . '“ in design/seiten.php nicht.');
    }
    return seitentext_wert($seite, $name);
}

/** Alle Einträge einer Liste, die der Kunde pflegt: [[Feld => Wert, …], …]. Kann leer sein. */
function seitenliste(string $name, ?string $seite = null): array
{
    $seite ??= aktuelle_seite()['schluessel'] ?? '';
    if ((seiten()[$seite]['texte'][$name][1] ?? '') !== 'liste') {
        throw new InvalidArgumentException('Die Liste „' . $name . '“ gibt es bei der Seite „' . $seite . '“ in design/seiten.php nicht.');
    }
    return array_map(fn (array $eintrag): array => array_diff_key($eintrag, ['id' => 1]), seitentext_wert($seite, $name));
}

/** Ein Bild aus einer Liste, z. B. listenbild($person['foto']). Leer, wenn keins gewählt ist. */
function listenbild(string $wert, string $klasse = '', string $groesse = 'gross', string $sizes = ''): string
{
    $bild = $wert === '' ? null : bild_finden($wert);
    return $bild ? bild_html($bild, $groesse, $klasse, $sizes) : '';
}

/** Mehrzeiliger Text als HTML: Leerzeilen trennen Absätze, einfache Umbrüche bleiben. */
function absaetze(string $text): string
{
    $teile = array_filter(array_map(trim(...), preg_split('/\n\s*\n/', str_replace("\r", '', $text))), fn (string $teil): bool => $teil !== '');
    return implode("\n", array_map(fn (string $teil): string => '<p>' . nl2br(e($teil)) . '</p>', $teile));
}

/** Alle sichtbaren Einträge einer Inhaltsart aus design/inhalte.php in der eingestellten Reihenfolge. Kann leer sein. */
function inhalte(string $art, ?int $hoechstens = null): array
{
    $angaben = inhaltsart($art) ?? throw new InvalidArgumentException('Die Inhaltsart „' . $art . '“ steht nicht in design/inhalte.php.');
    if (!seite_offen($angaben['seite'])) {
        return [];
    }
    $eintraege = array_filter(eintraege_laden($art), eintrag_sichtbar(...));
    return array_map(fn (array $eintrag): array => eintrag_fuer_design($angaben, $eintrag), array_values(array_slice($eintraege, 0, $hoechstens)));
}

/** Die Einträge für eine Stelle, z. B. einen Slider, so wie der Kunde sie im Backend eingestellt hat. Leer heißt: nichts anzeigen. */
function inhalte_stelle(string $art, string $stelle): array
{
    $angaben = inhaltsart($art);
    if (!isset($angaben['stellen'][$stelle])) {
        throw new InvalidArgumentException('Die Stelle „' . $stelle . '“ gibt es bei der Inhaltsart „' . $art . '“ in design/inhalte.php nicht.');
    }
    ['eingeschaltet' => $an, 'anzahl' => $anzahl, 'neueste' => $neueste] = stelle_einstellungen($angaben, $stelle);
    if (!$an || !seite_offen($angaben['seite'])) {
        return [];
    }
    $alle = !$angaben['stellen'][$stelle]['auswahl'] || $neueste;
    $eintraege = array_filter(eintraege_laden($art), fn (array $eintrag): bool => eintrag_sichtbar($eintrag) && ($alle || in_array($stelle, $eintrag['stellen'], true)));
    return array_map(fn (array $eintrag): array => eintrag_fuer_design($angaben, $eintrag), array_values(array_slice($eintraege, 0, $anzahl)));
}

/** Der Eintrag, dessen eigene Seite gerade offen ist. Nur in design/inhalte/. */
function eintrag(): array
{
    return aktuelle_seite()['eintrag'] ?? throw new InvalidArgumentException('eintrag() gibt es nur auf der eigenen Seite eines Eintrags.');
}

/** Adresse einer Datei aus einem Feld vom Typ „datei“. Sie bleibt gleich, auch wenn der Kunde die Datei austauscht. */
function dateiadresse(string $wert): string
{
    [$id, $feld] = explode('/', $wert, 2) + ['', ''];
    return match (true) {
        $wert === '' => '',
        // In der Vorschau ist der Eintrag für Besucher vielleicht noch gar nicht da.
        (int) $id === vorschau_eintrag() => '/admin/datei.php?' . http_build_query(['eintrag' => $id, 'feld' => $feld]),
        default => '/dateien/' . $wert,
    };
}

/** Fertiger Link auf eine Datei mit Art und Größe, z. B. „Klasse 5a (PDF, 240 KB)“. Leer ohne Datei. */
function dateilink(string $wert, string $text = 'Herunterladen', string $klasse = ''): string
{
    $datei = $wert === '' ? null : datei_finden('eintrag/' . $wert);
    return $datei ? '<a href="' . e(dateiadresse($wert)) . '"' . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . '>' . e($text)
        . ' <span class="dateiangabe">(' . e(strtoupper(dateiendung($datei['name']))) . ', ' . datei_groesse($datei['groesse']) . ')</span></a>' : '';
}

/** Anfang eines längeren Textes ohne Formatierung, für Übersichten. Mit e() ausgeben. */
function kurztext(string $text, int $zeichen = 160): string
{
    return mb_strimwidth(ohne_formatierung($text), 0, $zeichen, '…');
}

/** Aus 2026-01-31 wird „31. Januar 2026“. Leer bleibt leer. */
function datum_text(string $tag): string
{
    $monate = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $tag, $teile) ? (int) $teile[3] . '. ' . $monate[(int) $teile[2] - 1] . ' ' . $teile[1] : '';
}

/** Attribut für Menülinks: markiert die Seite, auf der man gerade ist. */
function menue_aktiv(string $schluessel): string
{
    return (aktuelle_seite()['schluessel'] ?? '') === $schluessel ? ' aria-current="page"' : '';
}

/** Alles, was jede Seite im head braucht: Titel, Beschreibung, Google-Sperre, Angaben zum Teilen, Tab-Symbol, Stylesheet und erlaubte Statistik. */
function kopfdaten(string $titel = ''): void
{
    $seite = aktuelle_seite();
    $titel = seitentitel($seite, $titel);
    $beschreibung = seitenbeschreibung($seite);
    $stylesheet = '/design/style.css';
    ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
<?php if (!$seite || !seite_bei_google($seite)): ?>
    <meta name="robots" content="noindex, nofollow">
<?php else: ?>
    <link rel="canonical" href="<?= e(basis_adresse() . '/' . $seite['adresse']) ?>">
<?php endif; ?>
    <title><?= e($titel) ?></title>
<?php if ($beschreibung !== ''): ?>
    <meta name="description" content="<?= e($beschreibung) ?>">
<?php endif; ?>
    <link rel="stylesheet" href="<?= $stylesheet ?>?v=<?= (int) @filemtime(dirname(__DIR__) . $stylesheet) ?>">
<?php if ($symbol = bild_finden(einstellung('symbol'))): ?>
    <link rel="icon" type="image/png" href="<?= e(bild_adresse($symbol, 'symbol')) ?>">
    <link rel="apple-touch-icon" href="<?= e(bild_adresse($symbol, 'symbol')) ?>">
<?php endif; ?>
    <?php
    echo $seite ? seo_kopf($seite, $titel, $beschreibung) : '';
    // Im Kundenbereich stehen vertrauliche Angaben, dort läuft keine fremde Statistik.
    echo ($seite['kundenbereich'] ?? false) ? '' : dienst_skripte();
}

/** Verzeichnis aller Seiten für Suchmaschinen. */
function sitemap_ausgeben(): void
{
    if (!darf_zu_google()) {
        http_response_code(404);
        return;
    }
    header('Content-Type: application/xml; charset=utf-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
    foreach (array_keys(seiten()) as $schluessel) {
        $seite = seite_laden((string) $schluessel);
        if (seite_bei_google($seite)) {
            echo '<url><loc>', e(basis_adresse() . '/' . $seite['adresse']), "</loc></url>\n";
        }
    }
    foreach (eintragsadressen() as $adresse => $stand) {
        echo '<url><loc>', e(basis_adresse() . '/' . $adresse), '</loc><lastmod>', $stand, "</lastmod></url>\n";
    }
    echo "</urlset>\n";
}
