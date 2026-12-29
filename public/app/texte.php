<?php
declare(strict_types=1);

/*
 * Texte und Listen, die der Kunde selbst pflegen darf. Welche es gibt, legt das Design bei jeder Seite in
 * design/seiten.php unter 'texte' fest. Aufbau und Aussehen bleiben im Design.
 */
const TEXT_TYPEN = ['text', 'mehrzeilig', 'email', 'telefon', 'url', 'auswahl', 'datum', 'schalter'];
const LISTE_HOECHSTENS = 100;

/** Ist 'texte' einer Seite richtig angelegt? */
function texte_gueltig(array $texte): bool
{
    $feld_gueltig = fn (int|string $name, mixed $feld, array $typen): bool => preg_match('/^[a-z][a-z0-9_]*$/D', (string) $name) === 1
        && is_array($feld) && is_string($feld[0] ?? null) && $feld[0] !== '' && in_array($feld[1] ?? null, $typen, true)
        && ($feld[1] !== 'auswahl' || !empty($feld['optionen']));
    foreach ($texte as $name => $feld) {
        if (!$feld_gueltig($name, $feld, [...TEXT_TYPEN, 'liste'])) {
            return false;
        }
        if ($feld[1] !== 'liste') {
            if (!is_string($feld['standard'] ?? '')) {
                return false;
            }
            continue;
        }
        if (!is_array($feld['felder'] ?? null) || !$feld['felder'] || !is_array($feld['standard'] ?? []) || array_filter($feld['standard'] ?? [], fn (mixed $z): bool => !is_array($z))) {
            return false;
        }
        foreach ($feld['felder'] as $unter => $unterfeld) {
            if ($unter === 'id' || !$feld_gueltig($unter, $unterfeld, [...TEXT_TYPEN, 'bild'])) {
                return false;
            }
        }
    }
    return true;
}

/** Text oder Liste mit Einträgen (['id' => …, Feld => Wert]). Solange im Backend nichts geändert wurde, gilt das Design. */
function seitentext_wert(string $seite, string $name): string|array
{
    $feld = seiten()[$seite]['texte'][$name];
    $wert = abfrage('SELECT wert FROM seitentexte WHERE seite = ? AND feld = ?', [$seite, $name])->fetchColumn();
    if ($feld[1] !== 'liste') {
        return $wert === false ? $feld['standard'] ?? '' : $wert;
    }
    $eintraege = $wert === false ? null : json_decode($wert, true);
    $eintraege = is_array($eintraege) ? $eintraege : array_values($feld['standard'] ?? []);
    $liste = [];
    foreach ($eintraege as $i => $eintrag) {
        // Hat sich das Design geändert, fallen alte Felder weg und neue sind leer.
        $liste[] = ['id' => (string) ($eintrag['id'] ?? 'o' . $i)]
            + array_map(fn (int|string $f): string => (string) ($eintrag[$f] ?? ''), array_combine(array_keys($feld['felder']), array_keys($feld['felder'])));
    }
    return $liste;
}

function seitentext_speichern(string $seite, string $name, string|array $wert): void
{
    abfrage(
        'INSERT INTO seitentexte (seite, feld, wert) VALUES (?, ?, ?) ON CONFLICT (seite, feld) DO UPDATE SET wert = excluded.wert',
        [$seite, $name, is_array($wert) ? json_encode(array_values($wert), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : $wert]
    );
}

/** Zurück zum Text aus dem Design. */
function seitentext_zuruecksetzen(string $seite, string $name): void
{
    abfrage('DELETE FROM seitentexte WHERE seite = ? AND feld = ?', [$seite, $name]);
}

function seitentext_geaendert(string $seite, string $name): bool
{
    return (bool) abfrage('SELECT 1 FROM seitentexte WHERE seite = ? AND feld = ?', [$seite, $name])->fetchColumn();
}

/** Ändert eine Liste, ohne gleichzeitige Änderungen anderer zu überschreiben. $arbeit bekommt alle Einträge und gibt sie zurück. */
function seitenliste_aendern(string $seite, string $name, callable $arbeit): void
{
    transaktion(db(), function () use ($seite, $name, $arbeit): void {
        seitentext_speichern($seite, $name, $arbeit(seitentext_wert($seite, $name)));
    });
}

/** Womit ein Eintrag im Backend angezeigt wird: [erster Text, zweiter Text]. */
function eintrag_kurz(array $feld, array $eintrag): array
{
    $texte = [];
    foreach ($feld['felder'] as $name => $unterfeld) {
        if (!in_array($unterfeld[1], ['bild', 'schalter'], true) && $eintrag[$name] !== '') {
            $wert = anfrage_anzeigewert(['typ' => $unterfeld[1], 'wert' => $eintrag[$name]]);
            $texte[] = mb_strimwidth((string) preg_replace('/\s+/u', ' ', $wert), 0, 90, '…');
        }
    }
    return [$texte[0] ?? 'Ohne Text', $texte[1] ?? ''];
}

/** Listen, in denen ein Bild vorkommt: ['Seite „Über uns“: Team', …]. */
function bild_in_listen(int $id): array
{
    $orte = [];
    foreach (seiten() as $schluessel => $seite) {
        foreach ($seite['texte'] ?? [] as $name => $feld) {
            $bildfelder = $feld[1] === 'liste' ? array_keys(array_filter($feld['felder'], fn (array $f): bool => $f[1] === 'bild')) : [];
            foreach ($bildfelder ? seitentext_wert((string) $schluessel, $name) : [] as $eintrag) {
                if (array_filter($bildfelder, fn (string $f): bool => $eintrag[$f] === (string) $id)) {
                    $orte[] = 'Seite „' . $seite['name'] . '“: ' . $feld[0];
                    break;
                }
            }
        }
    }
    return $orte;
}
