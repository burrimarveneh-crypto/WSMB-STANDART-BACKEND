<?php
declare(strict_types=1);

/*
 * Welche Bereiche Redakteure sehen, legt ein Administrator unter „Benutzer“ fest. Administratoren sehen immer alles.
 * Benutzer, Protokoll, System und E-Mail-Versand sind nie freigegeben und stehen deshalb nicht in der Liste.
 */

/** Schlüssel (zugleich Adminseite) => [Name im Menü, Erklärung, anfangs freigegeben]. Die Reihenfolge ist die im Menü. */
const BEREICHE = [
    'anfragen' => ['Anfragen', 'Nachrichten aus den Formularen lesen, herunterladen und löschen, Eingangsbestätigung einstellen', true],
    'seiten' => ['Seiten', 'Freigegebene Texte, Titel, Beschreibung und Bilder der Seiten ändern, Besucher je Seite sehen', true],
    'analysen' => ['Analysen', 'Auswertung der Website ansehen und als PDF herunterladen', true],
    'firmendaten' => ['Firmendaten', 'Name, Anschrift, Kontakt und Social Media ändern', false],
    'rechtliches' => ['Rechtliches', 'Rechtstexte bearbeiten und auf die Website übernehmen', false],
    'medien' => ['Medien', 'Bilder hochladen, beschreiben und löschen', true],
    'design' => ['Design', 'Logo und Symbol im Browser-Tab ändern', false],
    'suchmaschinen' => ['SEO', 'Einstellungen für Suchmaschinen und Weiterleitungen, auch die Freigabe für Google', false],
    'update' => ['Updates', 'Neue Versionen von ' . PRODUKT . ' ansehen und einspielen', false],
];
/** Diese Bereiche betreffen nicht die Website und stehen deshalb im Menü oben rechts. */
const BEREICHE_KONTOMENUE = ['update'];
const RECHTE_SCHLUESSEL = 'rechte_redakteur';

/** Freigegebene Bereiche für Redakteure. */
function rechte_redakteur(): array
{
    $wert = abfrage('SELECT wert FROM einstellungen WHERE schluessel = ?', [RECHTE_SCHLUESSEL])->fetchColumn();
    return $wert === false
        ? array_keys(array_filter(BEREICHE, fn (array $bereich): bool => $bereich[2]))
        : array_values(array_intersect(array_keys(BEREICHE), explode(',', $wert)));
}

function rechte_speichern(array $bereiche): void
{
    abfrage(
        'INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert',
        [RECHTE_SCHLUESSEL, implode(',', array_intersect(array_keys(BEREICHE), $bereiche))]
    );
}

/** Darf der angemeldete Benutzer diesen Bereich sehen? Gilt sofort, auch für schon angemeldete Redakteure. */
function darf(string $bereich): bool
{
    if (!isset(BEREICHE[$bereich])) {
        throw new InvalidArgumentException('Den Bereich „' . $bereich . '“ gibt es nicht.');
    }
    return ist_admin() || (benutzer() !== null && in_array($bereich, rechte_redakteur(), true));
}

/** Für Links von einem Bereich in einen anderen, z. B. '/admin/seite.php?seite=kontakt'. */
function darf_oeffnen(string $adresse): bool
{
    $datei = basename((string) parse_url($adresse, PHP_URL_PATH), '.php');
    return darf(['seite' => 'seiten', 'bild' => 'medien', 'weiterleitungen' => 'suchmaschinen', 'hauptadresse' => 'suchmaschinen'][$datei] ?? $datei);
}
