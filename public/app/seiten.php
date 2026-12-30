<?php
declare(strict_types=1);

const SEITEN_FELDER = [
    'titel' => ['Seitentitel', 'text', 'max' => 100,
        'hilfe' => 'Steht im Browser-Tab und bei Google. Der Firmenname wird automatisch angehängt.'],
    'beschreibung' => ['Beschreibung', 'mehrzeilig', 'max' => 300,
        'hilfe' => 'Der kurze Text unter dem Titel bei Google. Am besten höchstens 155 Zeichen.'],
    'google' => ['Diese Seite bei Google zeigen', 'schalter',
        'hilfe' => 'Wirkt erst, wenn die Website insgesamt freigegeben ist.'],
];

/** Alle Seiten aus design/seiten.php. Fehler im Design fallen hier sofort auf. */
function seiten(): array
{
    static $seiten = null;
    if ($seiten === null) {
        $seiten = require dirname(__DIR__) . '/design/seiten.php';
        $adressen = [];
        foreach ($seiten as $schluessel => $seite) {
            $adresse = $seite['adresse'];
            if (!preg_match('/^[a-z0-9-]+$/D', (string) $schluessel) || !preg_match('/^[a-z0-9-]*$/D', $adresse)
                || in_array($adresse, [...$adressen, 'cookie-wahl', 'blockiert'], true) || is_dir(dirname(__DIR__) . '/' . $adresse) !== ($adresse === '')
                || !is_file(seitendatei((string) $schluessel)) || !texte_gueltig($seite['texte'] ?? [])) {
                throw new RuntimeException('Die Seite „' . $schluessel . '“ in design/seiten.php ist nicht richtig angelegt.');
            }
            $adressen[] = $adresse;
        }
        if (!in_array('', $adressen, true)) {
            throw new RuntimeException('In design/seiten.php fehlt die Startseite (leere Adresse).');
        }
        foreach ($seiten as $schluessel => $seite) {
            // Nach oben gehen. Wer mehr Schritte braucht, als es Seiten gibt, dreht sich im Kreis.
            for ($oben = $seite['unter'] ?? '', $schritte = 0; $oben !== ''; $oben = $seiten[$oben]['unter'] ?? '') {
                if (!isset($seiten[$oben]) || ++$schritte > count($seiten)) {
                    throw new RuntimeException('Bei der Seite „' . $schluessel . '“ in design/seiten.php stimmt die Angabe „unter“ nicht.');
                }
            }
        }
    }
    return $seiten;
}

/** Die direkten Unterseiten einer Seite. Alles ohne 'unter' gehört direkt unter die Startseite. */
function unterseiten(string $eltern): array
{
    $ist_start = seiten()[$eltern]['adresse'] === '';
    return array_filter(seiten(), fn (array $seite): bool => $seite['adresse'] !== ''
        && (($seite['unter'] ?? '') === $eltern || ($ist_start && ($seite['unter'] ?? '') === '')));
}

function seitendatei(string $schluessel): string
{
    return dirname(__DIR__) . '/design/seiten/' . $schluessel . '.php';
}

/** Eine Seite aus dem Design mit den Angaben aus dem Backend, oder null. */
function seite_laden(string $schluessel): ?array
{
    $seite = seiten()[$schluessel] ?? null;
    if ($seite === null) {
        return null;
    }
    $angaben = abfrage('SELECT titel, beschreibung, google FROM seiten WHERE schluessel = ?', [$schluessel])->fetch()
        ?: ['titel' => $seite['titel'] ?? '', 'beschreibung' => $seite['beschreibung'] ?? '', 'google' => (int) ($seite['google'] ?? true)];
    return ['schluessel' => $schluessel] + $angaben + $seite + ['medien' => [], 'texte' => []];
}

/** Darf Google diese Seite zeigen? Was ein Passwort braucht, nie. */
function seite_bei_google(array $seite): bool
{
    return $seite['google'] && !($seite['kundenbereich'] ?? false) && darf_zu_google() && !ist_geschuetzt($seite['schluessel']);
}

function seite_nach_adresse(string $adresse): ?array
{
    foreach (seiten() as $schluessel => $seite) {
        if ($seite['adresse'] === $adresse) {
            return seite_laden((string) $schluessel);
        }
    }
    return null;
}

function seite_speichern(string $schluessel, array $werte): void
{
    abfrage(
        'INSERT INTO seiten (schluessel, titel, beschreibung, google) VALUES (?, ?, ?, ?)
         ON CONFLICT (schluessel) DO UPDATE SET titel = excluded.titel, beschreibung = excluded.beschreibung, google = excluded.google',
        [$schluessel, $werte['titel'], $werte['beschreibung'], (int) $werte['google']]
    );
}

/* ---------- Bilder einer Seite ---------- */

/**
 * Alle Bildplätze einer Seite. 'zustand' ist original (Bild aus dem Design), ersetzt oder geloescht,
 * 'html' das fertige img-Element oder leer.
 */
function seitenmedien(array $seite, string $groesse = 'gross', string $klasse = '', string $sizes = ''): array
{
    $geaendert = abfrage(
        'SELECT platz, medien.* FROM seitenmedien LEFT JOIN medien ON medien.id = medium WHERE seite = ?',
        [$seite['schluessel']]
    )->fetchAll(PDO::FETCH_UNIQUE);
    $medien = [];
    foreach ($seite['medien'] as $platz => $medium) {
        $bild = $geaendert[$platz] ?? null;
        $medien[$platz] = [
            'name' => $medium['name'],
            'bild' => $bild,
            'zustand' => match (true) {
                $bild === null => 'original',
                $bild['id'] === null => 'geloescht',
                default => 'ersetzt',
            },
        ];
        $medien[$platz]['html'] = match ($medien[$platz]['zustand']) {
            'original' => designbild_html($medium['datei'], $medium['alt'] ?? '', $klasse, $sizes),
            'ersetzt' => bild_html($bild, $groesse, $klasse, $sizes),
            'geloescht' => '',
        };
    }
    return $medien;
}

/**
 * img-Element für ein Bild, das mit dem Design ausgeliefert wird. Liegen daneben verkleinerte Fassungen
 * (ofen-600.webp, ofen-1200.webp, siehe werkzeuge/bilder-verkleinern.php), lädt das Handy die passende.
 */
function designbild_html(string $datei, string $alt, string $klasse = '', string $sizes = ''): string
{
    $ordner = dirname(__DIR__) . '/design/bilder/';
    if (!is_file($ordner . $datei)) {
        throw new RuntimeException('Das Bild design/bilder/' . $datei . ' fehlt.');
    }
    $adresse = fn (string $name): string => '/design/bilder/' . $name . '?v=' . filemtime($ordner . $name);
    $info = @getimagesize($ordner . $datei);
    $fassungen = [];
    foreach (array_diff(BILD_GROESSEN, [BILD_GROESSEN['gross']]) as $breite) {
        $klein = pathinfo($datei, PATHINFO_FILENAME) . '-' . $breite . '.webp';
        if ($info && $breite < $info[0] && is_file($ordner . $klein)) {
            $fassungen[$breite] = $adresse($klein);
        }
    }
    return '<img src="' . e($adresse($datei)) . '"' . ($fassungen ? bild_fassungen($fassungen + [$info[0] => $adresse($datei)], $sizes) : '') . ' alt="' . e($alt) . '"'
        . ($info ? ' width="' . $info[0] . '" height="' . $info[1] . '"' : '') . ' loading="lazy"'
        . ($klasse !== '' ? ' class="' . e($klasse) . '"' : '') . '>';
}

/** Setzt ein anderes Bild ein. null löscht das Bild von der Seite. */
function seitenbild_setzen(string $seite, string $platz, ?int $medium): void
{
    abfrage(
        'INSERT INTO seitenmedien (seite, platz, medium) VALUES (?, ?, ?)
         ON CONFLICT (seite, platz) DO UPDATE SET medium = excluded.medium',
        [$seite, $platz, $medium]
    );
}

/** Zurück zum Bild aus dem Design. */
function seitenbild_zuruecksetzen(string $seite, string $platz): void
{
    abfrage('DELETE FROM seitenmedien WHERE seite = ? AND platz = ?', [$seite, $platz]);
}
