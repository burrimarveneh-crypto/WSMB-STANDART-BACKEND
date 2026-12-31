<?php
declare(strict_types=1);

/*
 * Zwei Ebenen: Ein Administrator gibt unter „Benutzer“ frei, was der Kunde sieht. Der Kundenadmin sieht genau das und
 * wählt für jeden Mitarbeiter daraus aus. Administratoren sehen immer alles.
 * Protokoll, System und E-Mail-Versand sind nie freigegeben und stehen deshalb nicht in der Liste.
 */

/** Schlüssel (zugleich Adminseite) => [Name im Menü, Erklärung, anfangs freigegeben]. Die Reihenfolge ist die im Menü. */
const BEREICHE = [
    'anfragen' => ['Anfragen', 'Nachrichten aus den Formularen lesen, herunterladen und löschen, Eingangsbestätigung einstellen', true],
    'kunden' => ['Kunden', 'Akten mit Kontaktdaten, Notizen und Dateien ansehen, anlegen, ändern und löschen', false],
    'vertraege' => ['Verträge', 'Verträge, Beträge und Kündigungsfristen ansehen und bearbeiten. Wirkt nur zusammen mit den Kundenakten.', false],
    'rechnungen' => ['Zahlung', 'Verträge abrechnen, Rechnungen und Zahlungen ansehen und bearbeiten. Konten, Vorlagen und das Abbuchen richtet nur der Kundenadmin ein. Wirkt nur zusammen mit den Kundenakten.', false],
    'buchhaltung' => ['Buchhaltung', 'Belege, Einnahmen und Ausgaben als Entwurf buchen, Bankumsätze zuordnen, offene Rechnungen, Journal und Konten ansehen. Firma, Kontenplan und Steuer richtet nur der Kundenadmin ein. Noch im Aufbau.', false],
    'festschreiben' => ['Buchungen festschreiben', 'Entwürfe endgültig buchen, Buchungen stornieren und Monate sperren. Wirkt nur zusammen mit der Buchhaltung.', false],
    'kundenbereich' => ['Kundenbereich', 'Zugänge für den Kundenbereich auf der Website vergeben, Nachrichten daraus lesen und beantworten, Dateien dafür freigeben. Wirkt nur zusammen mit den Kundenakten.', false],
    'termine' => ['Termine', 'Kalender, Terminanfragen, Terminarten und buchbare Zeiten ansehen und bearbeiten', false],
    'seiten' => ['Seiten', 'Freigegebene Texte, Titel, Beschreibung und Bilder der Seiten ändern, Besucher je Seite sehen', true],
    'analysen' => ['Analysen', 'Auswertung der Website ansehen und als PDF herunterladen', false],
    'firmendaten' => ['Firmendaten', 'Name, Anschrift, Kontakt und Social Media ändern', false],
    'rechtliches' => ['Rechtliches', 'Rechtstexte bearbeiten und auf die Website übernehmen', false],
    'medien' => ['Uploads', 'Alle hochgeladenen Bilder und Dateien ansehen, Bilder beschreiben und löschen', true],
    'design' => ['Design', 'Logo und Symbol im Browser-Tab ändern', false],
    'suchmaschinen' => ['SEO', 'Einstellungen für Suchmaschinen und Weiterleitungen, auch die Freigabe für Google', false],
    'update' => ['Updates', 'Neue Versionen von ' . PRODUKT . ' ansehen und einspielen', false],
];
/** Gelten in allen Bereichen und nur im Backend, nie für Besucher der Website. Aufgebaut wie BEREICHE, aber ohne eigene Seite. */
const ERLAUBNISSE = [
    'hochladen' => ['Dateien hochladen', 'Neue Bilder und Dateien ins Backend laden und vorhandene austauschen', true],
    'herunterladen' => ['Dateien herunterladen', 'Dateien, Tabellen und die Auswertung als PDF aus dem Backend laden', true],
];
/** Diese Bereiche wirken nur zusammen mit dem genannten Bereich und sind auch dort zu finden. */
const BEREICHE_ZUSATZ = ['vertraege' => 'kunden', 'rechnungen' => 'kunden', 'kundenbereich' => 'kunden', 'festschreiben' => 'buchhaltung'];
/** Von diesen Zusätzen hat „Zahlung“ trotzdem einen eigenen Menüpunkt. */
const ZUSATZ_IM_MENUE = ['rechnungen'];
/** Diese Bereiche betreffen nicht die Website und stehen deshalb im Menü oben rechts. */
const BEREICHE_KONTOMENUE = ['update'];
/** Der Name stammt aus der Zeit, als es nur Redakteure gab. Er steht in den Datenbanken aller Kunden. */
const FREIGABE_SCHLUESSEL = 'rechte_redakteur';

const KONTOARTEN = [
    'kundenadmin' => ['Kundenadmin', 'Sieht alles, was für den Kunden freigegeben ist, und verwaltet die Mitarbeiter. Braucht die Zwei-Faktor-Anmeldung.'],
    'mitarbeiter' => ['Mitarbeiter', 'Sieht nur die Bereiche, die du hier ankreuzt.'],
    'admin' => ['Administrator', 'Darf alles, auch System und Freigabe. Nicht für Kunden gedacht. Braucht die Zwei-Faktor-Anmeldung.'],
];

/** Alle Rechte auf dieser Website: die festen Bereiche, für jede Inhaltsart aus dem Design einer und die ERLAUBNISSE. Neue sind gesperrt, bis ein Administrator sie freigibt. */
function bereiche(): array
{
    static $bereiche = null;
    if ($bereiche === null) {
        $inhalte = [];
        try {
            foreach (inhaltsarten() as $schluessel => $art) {
                $inhalte[BEREICH_INHALT . $schluessel] = ['Inhalte: ' . $art['name'], 'Einträge schreiben, ändern, veröffentlichen und löschen', false];
            }
        } catch (Throwable $fehler) {
            // Ein Fehler im Design darf das Backend nicht mitreißen, sonst ließe er sich nicht mehr beheben.
            fehler_vermerken($fehler);
        }
        $platz = array_search('seiten', array_keys(BEREICHE), true) + 1;
        $bereiche = array_slice(BEREICHE, 0, $platz) + $inhalte + BEREICHE + ERLAUBNISSE;
        $bereiche['kunden'][0] = einstellung('kunden_mehrzahl');
    }
    return $bereiche;
}

/** Menüpunkt „Inhalte“: Kunden sehen ihn, sobald etwas daraus für sie freigegeben ist. Administratoren immer, auch wenn das Design nichts anbietet. */
function darf_inhalte(): bool
{
    return ist_admin() || array_filter(inhaltsbereiche(), darf(...)) !== [];
}

/** Schlüssel aller Bereiche, die zu Inhaltsarten gehören. */
function inhaltsbereiche(): array
{
    return array_values(array_filter(array_keys(bereiche()), fn (string $bereich): bool => str_starts_with($bereich, BEREICH_INHALT)));
}

function kontoart(array $konto): string
{
    return match (true) {
        $konto['rolle'] === 'admin' => 'admin',
        $konto['leitet_team'] === 1 => 'kundenadmin',
        default => 'mitarbeiter',
    };
}

/** Bereiche, die für den Kunden freigegeben sind. Neue Bereiche fehlen, bis ein Administrator sie freigibt. */
function kundenfreigabe(): array
{
    $wert = abfrage('SELECT wert FROM einstellungen WHERE schluessel = ?', [FREIGABE_SCHLUESSEL])->fetchColumn();
    return $wert === false
        ? array_keys(array_filter(bereiche(), fn (array $bereich): bool => $bereich[2]))
        : array_values(array_intersect(array_keys(bereiche()), explode(',', $wert)));
}

function kundenfreigabe_speichern(array $bereiche): void
{
    abfrage(
        'INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert',
        [FREIGABE_SCHLUESSEL, implode(',', array_intersect(array_keys(bereiche()), $bereiche))]
    );
}

/** Was ein Mitarbeiter wirklich sieht. Nimmt ein Administrator dem Kunden einen Bereich weg, ist er auch hier weg. */
function mitarbeiter_rechte(array $konto): array
{
    return array_values(array_intersect(kundenfreigabe(), explode(',', $konto['rechte'])));
}

/** Angekreuzte Bereiche aus einem Formular. Alles, was nicht zur Auswahl stand, fällt weg. */
function gewaehlte_bereiche(array $erlaubt): array
{
    $auswahl = $_POST['bereiche'] ?? null;
    return is_array($auswahl) ? array_values(array_intersect($erlaubt, $auswahl)) : [];
}

function bereichsnamen(array $bereiche): string
{
    return $bereiche ? implode(', ', array_map(fn (string $bereich): string => bereiche()[$bereich][0], $bereiche)) : 'Kein Bereich';
}

/** Kundenadmins und Administratoren verwalten Konten. Welche genau, sagt darf_konto_aendern(). */
function leitet_team(): bool
{
    $benutzer = benutzer();
    return $benutzer !== null && kontoart($benutzer) !== 'mitarbeiter';
}

/** Darf der angemeldete Benutzer diesen Bereich sehen? Gilt sofort, auch für schon Angemeldete. */
function darf(string $bereich): bool
{
    if (!isset(bereiche()[$bereich])) {
        throw new InvalidArgumentException('Den Bereich „' . $bereich . '“ gibt es nicht.');
    }
    if (isset(BEREICHE_ZUSATZ[$bereich]) && !darf(BEREICHE_ZUSATZ[$bereich])) {
        return false;
    }
    $benutzer = benutzer();
    return $benutzer !== null
        && (ist_admin() || in_array($bereich, leitet_team() ? kundenfreigabe() : mitarbeiter_rechte($benutzer), true));
}

/** false, solange für den Benutzer noch kein Bereich freigegeben ist. */
function hat_bereiche(): bool
{
    return array_filter(array_keys(array_diff_key(bereiche(), ERLAUBNISSE)), darf(...)) !== [];
}

/** Ein Administrator sieht sich das Backend gerade so an wie der Kundenadmin. */
function kundenansicht(): bool
{
    return isset($_SESSION['kundenansicht']) && (benutzer()['rolle'] ?? '') === 'admin';
}

/** Für Links von einem Bereich in einen anderen, z. B. '/admin/seite.php?seite=kontakt'. */
function darf_oeffnen(string $adresse): bool
{
    $datei = basename((string) parse_url($adresse, PHP_URL_PATH), '.php');
    return darf(['seite' => 'seiten', 'bild' => 'medien', 'weiterleitungen' => 'suchmaschinen', 'hauptadresse' => 'suchmaschinen'][$datei] ?? $datei);
}
