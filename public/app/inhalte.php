<?php
declare(strict_types=1);

/*
 * Inhaltsarten: Was der Kunde laufend veröffentlicht, z. B. Neuigkeiten oder Stundenpläne. Welche es gibt, welche Felder ein
 * Eintrag hat und wo er erscheint, legt das Design in design/inhalte.php fest. Das Backend baut daraus Übersicht, Recht und
 * Eingabemaske. Aufbau und Aussehen bleiben im Design.
 */
const INHALT_TYPEN = [...TEXT_TYPEN, 'formatiert', 'bild', 'datei'];
/** Diese Namen vergibt eintrag_fuer_design() selbst. */
const INHALT_VERGEBEN = ['id', 'adresse', 'seit', 'stand'];
const INHALT_ANZAHL_MAX = 50;
const BEREICH_INHALT = 'inhalt-';

/** Alle Inhaltsarten aus dem Design, ergänzt um alle Angaben, die dort fehlen dürfen. Fehler im Design fallen hier sofort auf. */
function inhaltsarten(): array
{
    static $arten = null;
    if ($arten === null) {
        $datei = dirname(__DIR__) . '/design/inhalte.php';
        $fertig = [];
        foreach (is_file($datei) ? require $datei : [] as $schluessel => $art) {
            $problem = !preg_match('/^[a-z][a-z0-9-]*$/D', (string) $schluessel) || !is_array($art) ? 'Der Schlüssel ist nicht erlaubt.' : inhaltsart_problem((string) $schluessel, $art);
            if ($problem !== null) {
                throw new RuntimeException('Die Inhaltsart „' . $schluessel . '“ in design/inhalte.php ist nicht richtig angelegt. ' . $problem);
            }
            $stellen = array_map(fn (array $stelle): array => $stelle + ['anzahl' => 5, 'auswahl' => true], $art['stellen'] ?? []);
            $fertig[$schluessel] = ['stellen' => $stellen] + $art
                + ['schluessel' => (string) $schluessel, 'eintrag' => 'Eintrag', 'hilfe' => '', 'eigene_seite' => false, 'sortierung' => 'neueste', 'ablauf' => ''];
        }
        $arten = $fertig;
    }
    return $arten;
}

function inhaltsart(string $schluessel): ?array
{
    return inhaltsarten()[$schluessel] ?? null;
}

/** Was an einer Inhaltsart nicht stimmt, oder null. */
function inhaltsart_problem(string $schluessel, array $art): ?string
{
    $felder = $art['felder'] ?? null;
    if (!is_string($art['name'] ?? null) || $art['name'] === '' || !is_array($felder) || !$felder) {
        return 'Es fehlen „name“ oder „felder“.';
    }
    foreach ($felder as $name => $feld) {
        if (!preg_match('/^[a-z][a-z0-9_]*$/D', (string) $name) || in_array($name, INHALT_VERGEBEN, true)) {
            return 'Der Feldname „' . $name . '“ ist nicht erlaubt.';
        }
        if (!is_array($feld) || !is_string($feld[0] ?? null) || $feld[0] === '' || !in_array($feld[1] ?? null, INHALT_TYPEN, true) || ($feld[1] === 'auswahl' && empty($feld['optionen']))) {
            return 'Das Feld „' . $name . '“ ist unvollständig.';
        }
    }
    $erstes = reset($felder);
    if (!in_array($erstes[1], ['text', 'auswahl'], true) || !($erstes['pflicht'] ?? false)) {
        return 'Das erste Feld ist die Überschrift des Eintrags. Es braucht den Typ „text“ oder „auswahl“ und „pflicht“.';
    }
    $seite = seiten()[$art['seite'] ?? ''] ?? null;
    if ($seite === null) {
        return 'Unter „seite“ fehlt der Schlüssel der Seite, auf der die Einträge stehen.';
    }
    if (($art['eigene_seite'] ?? false) && ($seite['adresse'] === '' || !is_file(inhaltsvorlage($schluessel)))) {
        return 'Für eigene Seiten fehlt design/inhalte/' . $schluessel . '.php, oder „seite“ ist die Startseite.';
    }
    $ist_datum = fn (string $name): bool => ($felder[$name][1] ?? '') === 'datum';
    if (!in_array($art['sortierung'] ?? 'neueste', ['neueste', 'hand'], true) && !$ist_datum($art['sortierung'])) {
        return '„sortierung“ ist „neueste“, „hand“ oder ein Feld vom Typ „datum“.';
    }
    if (($art['ablauf'] ?? '') !== '' && !$ist_datum($art['ablauf'])) {
        return '„ablauf“ muss ein Feld vom Typ „datum“ sein.';
    }
    foreach ($art['stellen'] ?? [] as $name => $stelle) {
        $anzahl = $stelle['anzahl'] ?? 5;
        if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string) $name) || !is_string($stelle['name'] ?? null) || !is_int($anzahl) || $anzahl < 1 || $anzahl > INHALT_ANZAHL_MAX) {
            return 'Die Stelle „' . $name . '“ braucht einen „name“ und als „anzahl“ eine Zahl von 1 bis ' . INHALT_ANZAHL_MAX . '.';
        }
    }
    return null;
}

/** Das HTML für die eigene Seite eines Eintrags. */
function inhaltsvorlage(string $art): string
{
    return dirname(__DIR__) . '/design/inhalte/' . $art . '.php';
}

function dateifelder(array $art): array
{
    return array_filter($art['felder'], fn (array $feld): bool => $feld[1] === 'datei');
}

/** Alle Dateien aus Einträgen, die neueste zuerst. titel und zustand sind null, wenn die Inhaltsart im Design fehlt. */
function eintragsdateien(): array
{
    $dateien = abfrage("SELECT dateien.*, eintraege.id AS eintrag, art FROM dateien JOIN eintraege ON bezug LIKE 'eintrag/' || eintraege.id || '/%' ORDER BY erstellt_am DESC, bezug")->fetchAll();
    foreach ($dateien as &$datei) {
        // inhaltsbereiche() ist auch bei einem Fehler im Design nutzbar.
        $eintrag = in_array(BEREICH_INHALT . $datei['art'], inhaltsbereiche(), true) ? eintrag_laden($datei['art'], $datei['eintrag']) : null;
        $datei += ['feld' => explode('/', $datei['bezug'], 3)[2], 'titel' => $eintrag['titel'] ?? null, 'zustand' => $eintrag['zustand'] ?? null];
    }
    return $dateien;
}

function dateibezug(int $id, string $feld): string
{
    return 'eintrag/' . $id . '/' . $feld;
}

/* ---------- Einträge ---------- */

/** Bereitet eine Zeile auf. Hat sich das Design geändert, fallen alte Felder weg und neue sind leer. */
function eintrag_aufbereiten(array $art, array $zeile): array
{
    $werte = json_decode($zeile['werte'], true) ?: [];
    $zeile['werte'] = [];
    foreach ($art['felder'] as $name => $feld) {
        $zeile['werte'][$name] = $feld[1] === 'datei' ? '' : (string) ($werte[$name] ?? '');
    }
    $zeile['titel'] = $zeile['werte'][array_key_first($art['felder'])];
    $zeile['stellen'] = array_values(array_intersect(array_keys($art['stellen']), explode(',', $zeile['stellen'])));
    // Seit wann der Eintrag zu sehen ist. Danach richtet sich „neueste zuerst“.
    $zeile['seit'] = max((int) $zeile['veroeffentlicht_am'], $zeile['ab'] === '' ? 0 : (int) strtotime($zeile['ab']));
    $heute = date('Y-m-d');
    $ende = array_filter([$zeile['bis'], $art['ablauf'] === '' ? '' : $zeile['werte'][$art['ablauf']]], fn (string $tag): bool => $tag !== '');
    $zeile['zustand'] = match (true) {
        $zeile['sichtbar'] === 0 => 'entwurf',
        $ende && min($ende) < $heute => 'abgelaufen',
        $zeile['ab'] > $heute => 'geplant',
        default => 'sichtbar',
    };
    return $zeile;
}

/** Alle Einträge einer Art in der Reihenfolge der Website, auch Entwürfe. */
function eintraege_laden(string $schluessel): array
{
    $art = inhaltsart($schluessel);
    $eintraege = array_map(fn (array $zeile): array => eintrag_aufbereiten($art, $zeile), abfrage('SELECT * FROM eintraege WHERE art = ?', [$schluessel])->fetchAll());
    $neueste = fn (array $a, array $b): int => [$b['seit'] ?: PHP_INT_MAX, $b['id']] <=> [$a['seit'] ?: PHP_INT_MAX, $a['id']];
    usort($eintraege, match ($art['sortierung']) {
        'neueste' => $neueste,
        'hand' => fn (array $a, array $b): int => [$a['reihenfolge'], $a['id']] <=> [$b['reihenfolge'], $b['id']],
        // Nach Datum, der nächste Termin zuerst. Ohne Datum ans Ende.
        default => fn (array $a, array $b): int => [$a['werte'][$art['sortierung']] ?: '9999', $a['id']] <=> [$b['werte'][$art['sortierung']] ?: '9999', $b['id']],
    });
    return $eintraege;
}

function eintrag_laden(string $schluessel, int $id): ?array
{
    $art = inhaltsart($schluessel);
    $zeile = $art ? abfrage('SELECT * FROM eintraege WHERE art = ? AND id = ?', [$schluessel, $id])->fetch() : false;
    return $zeile ? eintrag_aufbereiten($art, $zeile) : null;
}

/** Eintrag, der gerade nur im Backend als Vorschau gezeigt wird. Er zählt überall als sichtbar. */
function vorschau_eintrag(?int $setzen = null): ?int
{
    static $id = null;
    return $id = $setzen ?? $id;
}

function eintrag_sichtbar(array $eintrag): bool
{
    return $eintrag['zustand'] === 'sichtbar' || $eintrag['id'] === vorschau_eintrag();
}

/** Speichert einen Eintrag und gibt seine Nummer zurück. $id 0 legt einen neuen an. */
function eintrag_speichern(array $art, int $id, array $werte, bool $sichtbar, string $ab, string $bis, array $stellen): int
{
    return transaktion(db(), function () use ($art, $id, $werte, $sichtbar, $ab, $bis, $stellen): int {
        $schluessel = $art['schluessel'];
        $alt = $id === 0 ? false : abfrage('SELECT * FROM eintraege WHERE art = ? AND id = ?', [$schluessel, $id])->fetch();
        // Felder, die das Design gerade nicht kennt, bleiben erhalten.
        $json = json_encode($werte + ($alt ? json_decode($alt['werte'], true) ?: [] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        // Einmal veröffentlicht, bleibt die Adresse gleich. Sonst gingen Links kaputt.
        $adresse = $alt && $alt['veroeffentlicht_am'] !== null ? $alt['adresse'] : freie_eintragsadresse($schluessel, $werte[array_key_first($art['felder'])], $id);
        $seit = $alt ? $alt['veroeffentlicht_am'] : null;
        $daten = [$adresse, $json, (int) $sichtbar, $ab, $bis, implode(',', $stellen), $seit ?? ($sichtbar ? time() : null), time()];
        if ($alt) {
            abfrage('UPDATE eintraege SET adresse = ?, werte = ?, sichtbar = ?, ab = ?, bis = ?, stellen = ?, veroeffentlicht_am = ?, geaendert_am = ? WHERE id = ?', [...$daten, $id]);
            return $id;
        }
        abfrage(
            'INSERT INTO eintraege (adresse, werte, sichtbar, ab, bis, stellen, veroeffentlicht_am, geaendert_am, art, reihenfolge)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, (SELECT COALESCE(MAX(reihenfolge), 0) + 1 FROM eintraege WHERE art = ?))',
            [...$daten, $schluessel, $schluessel]
        );
        return (int) db()->lastInsertId();
    });
}

function freie_eintragsadresse(string $schluessel, string $titel, int $id): string
{
    $wunsch = $adresse = adresse_aus_text($titel);
    for ($nummer = 2; abfrage('SELECT 1 FROM eintraege WHERE art = ? AND adresse = ? AND id <> ?', [$schluessel, $adresse, $id])->fetchColumn(); $nummer++) {
        $adresse = $wunsch . '-' . $nummer;
    }
    return $adresse;
}

function eintrag_loeschen(int $id): void
{
    abfrage('DELETE FROM eintraege WHERE id = ?', [$id]);
    foreach (abfrage("SELECT bezug FROM dateien WHERE bezug LIKE ? ESCAPE '\\'", ['eintrag/' . $id . '/%'])->fetchAll(PDO::FETCH_COLUMN) as $bezug) {
        datei_loeschen($bezug);
    }
    abfrage('DELETE FROM abrufe WHERE bezug LIKE ?', ['eintrag/' . $id . '/%']);
}

/** Tauscht einen Eintrag mit seinem Nachbarn. $schritt: -1 nach oben, 1 nach unten. */
function eintrag_verschieben(string $schluessel, int $id, int $schritt): void
{
    transaktion(db(), function () use ($schluessel, $id, $schritt): void {
        $nummern = array_column(eintraege_laden($schluessel), 'id');
        $von = array_search($id, $nummern, true);
        if ($von === false || !isset($nummern[$von + $schritt])) {
            return;
        }
        [$nummern[$von], $nummern[$von + $schritt]] = [$nummern[$von + $schritt], $nummern[$von]];
        foreach ($nummern as $platz => $nummer) {
            abfrage('UPDATE eintraege SET reihenfolge = ? WHERE id = ?', [$platz + 1, $nummer]);
        }
    });
}

/** Wie eine Stelle gerade eingestellt ist: eingeschaltet, anzahl, neueste. */
function stelle_einstellungen(array $art, string $stelle): array
{
    return abfrage('SELECT eingeschaltet, anzahl, neueste FROM inhaltsstellen WHERE art = ? AND stelle = ?', [$art['schluessel'], $stelle])->fetch()
        ?: ['eingeschaltet' => 1, 'anzahl' => $art['stellen'][$stelle]['anzahl'], 'neueste' => 0];
}

function stelle_speichern(string $art, string $stelle, bool $an, int $anzahl, bool $neueste): void
{
    abfrage(
        'INSERT INTO inhaltsstellen (art, stelle, eingeschaltet, anzahl, neueste) VALUES (?, ?, ?, ?, ?) ON CONFLICT (art, stelle)
         DO UPDATE SET eingeschaltet = excluded.eingeschaltet, anzahl = excluded.anzahl, neueste = excluded.neueste',
        [$art, $stelle, (int) $an, $anzahl, (int) $neueste]
    );
}

/* ---------- Für die Website ---------- */

/** Ein Eintrag, wie ihn das Design bekommt: alle Felder, dazu id, adresse, seit und stand. */
function eintrag_fuer_design(array $art, array $eintrag): array
{
    $werte = $eintrag['werte'];
    foreach (array_keys(dateifelder($art)) as $feld) {
        $werte[$feld] = datei_finden(dateibezug($eintrag['id'], $feld)) ? $eintrag['id'] . '/' . $feld : '';
    }
    return $werte + [
        'id' => (string) $eintrag['id'],
        'adresse' => '/' . eintragsadresse($art, $eintrag),
        'seit' => date('Y-m-d', $eintrag['seit'] ?: time()),
        'stand' => date('Y-m-d', $eintrag['geaendert_am']),
    ];
}

/** Ohne eigene Seite führt die Adresse zur Seite, auf der alle Einträge stehen. */
function eintragsadresse(array $art, array $eintrag): string
{
    return seiten()[$art['seite']]['adresse'] . ($art['eigene_seite'] ? '/' . $eintrag['adresse'] : '');
}

/** Name eines Eintrags in den Auswertungen. $schluessel ist z. B. neuigkeiten/12. */
function eintragsname(string $schluessel): ?string
{
    [$art, $id] = explode('/', $schluessel, 2) + ['', ''];
    $eintrag = eintrag_laden($art, (int) $id);
    return $eintrag ? inhaltsart($art)['name'] . ': ' . $eintrag['titel'] : null;
}

/** Die eigene Seite eines sichtbaren Eintrags in der Form von seite_laden(), oder null. */
function seite_zu_eintrag(string $adresse): ?array
{
    foreach (str_contains($adresse, '/') ? inhaltsarten() : [] as $schluessel => $art) {
        $vorne = seiten()[$art['seite']]['adresse'] . '/';
        if (!$art['eigene_seite'] || !str_starts_with($adresse, $vorne)) {
            continue;
        }
        $zeile = abfrage('SELECT * FROM eintraege WHERE art = ? AND adresse = ?', [$schluessel, substr($adresse, strlen($vorne))])->fetch();
        $eintrag = $zeile ? eintrag_aufbereiten($art, $zeile) : null;
        if ($eintrag && eintrag_sichtbar($eintrag)) {
            return eintragsseite($art, $eintrag);
        }
    }
    return null;
}

function eintragsseite(array $art, array $eintrag): array
{
    $text = $bild = '';
    foreach ($art['felder'] as $name => $feld) {
        $text = $text ?: (in_array($feld[1], ['formatiert', 'mehrzeilig'], true) ? ohne_formatierung($eintrag['werte'][$name]) : '');
        $bild = $bild ?: ($feld[1] === 'bild' ? $eintrag['werte'][$name] : '');
    }
    return [
        'adresse' => eintragsadresse($art, $eintrag),
        'titel' => $eintrag['titel'],
        'beschreibung' => mb_strimwidth($text, 0, 155, '…'),
        'eintrag' => eintrag_fuer_design($art, $eintrag),
        'vorlage' => inhaltsvorlage($art['schluessel']),
        'zaehlen' => $art['schluessel'] . '/' . $eintrag['id'],
        'teilen_bild' => $bild,
    ] + seite_laden($art['seite']);
}

/** Alle sichtbaren Einträge mit eigener Seite: [Adresse => Tag der letzten Änderung]. */
function eintragsadressen(): array
{
    $adressen = [];
    foreach (inhaltsarten() as $schluessel => $art) {
        foreach ($art['eigene_seite'] && seite_laden($art['seite'])['google'] ? eintraege_laden((string) $schluessel) : [] as $eintrag) {
            if ($eintrag['zustand'] === 'sichtbar') {
                $adressen[eintragsadresse($art, $eintrag)] = date('Y-m-d', $eintrag['geaendert_am']);
            }
        }
    }
    return $adressen;
}

/** Liefert die Datei eines sichtbaren Eintrags aus. false, wenn es sie nicht gibt. Fehlt noch das Passwort, geht es zur geschützten Seite. */
function eintragsdatei_ausliefern(int $id, string $feld): bool
{
    $schluessel = abfrage('SELECT art FROM eintraege WHERE id = ?', [$id])->fetchColumn();
    $art = $schluessel === false ? null : inhaltsart($schluessel);
    $eintrag = $art && isset(dateifelder($art)[$feld]) ? eintrag_laden($schluessel, $id) : null;
    $datei = $eintrag && eintrag_sichtbar($eintrag) ? datei_finden(dateibezug($id, $feld)) : null;
    if (!$datei) {
        return false;
    }
    if (!seite_offen($art['seite'])) {
        header('Cache-Control: no-store');
        header('Location: /' . seiten()[$art['seite']]['adresse'], true, 302);
        exit;
    }
    if (ist_besucher()) {
        try {
            abfrage(
                'INSERT INTO abrufe (bezug, tag, anzahl) VALUES (?, ?, 1) ON CONFLICT (bezug, tag) DO UPDATE SET anzahl = anzahl + 1',
                [$datei['bezug'], date('Y-m-d')]
            );
        } catch (Throwable $fehler) {
            fehler_vermerken($fehler);
        }
    }
    datei_senden($datei, ist_geschuetzt($art['seite']));
}

/** Wie oft die Dateien eines Eintrags in den letzten 30 Tagen heruntergeladen wurden. */
function abrufe_30_tage(int $id): int
{
    return (int) abfrage('SELECT SUM(anzahl) FROM abrufe WHERE bezug LIKE ? AND tag > ?', ['eintrag/' . $id . '/%', date('Y-m-d', strtotime('-30 days'))])->fetchColumn();
}

/** Einträge, in denen ein Bild vorkommt. */
function bild_in_eintraegen(int $bild): array
{
    $orte = [];
    foreach (inhaltsarten() as $schluessel => $art) {
        $bildfelder = array_keys(array_filter($art['felder'], fn (array $feld): bool => $feld[1] === 'bild'));
        foreach ($bildfelder ? eintraege_laden((string) $schluessel) : [] as $eintrag) {
            if (array_filter($bildfelder, fn (string $feld): bool => $eintrag['werte'][$feld] === (string) $bild)) {
                $orte[] = $art['name'] . ': ' . $eintrag['titel'];
            }
        }
    }
    return $orte;
}

/* ---------- Einfache Formatierung ---------- */

/** Innerhalb einer Zeile: **fett** und [Text](Adresse). Alles andere bleibt sicherer Text. */
function formatierte_zeile(string $text): string
{
    $html = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', e($text));
    return (string) preg_replace_callback('~\[([^\[\]]+)\]\(((?:https?://|mailto:|tel:|/(?!/))[^\s()]+)\)~u', fn (array $t): string => '<a href="' . $t[2] . '">' . $t[1] . '</a>', $html);
}

/** Text aus einem Feld vom Typ „formatiert“ als sicheres HTML: Überschriften (##), Listen (-), Absätze, fett und Links. */
function formatiert(string $text, int $ebene = 2): string
{
    $html = [];
    foreach (preg_split('/\n\s*\n/', str_replace("\r", '', trim($text))) as $block) {
        $absatz = $liste = [];
        $abschliessen = function () use (&$html, &$absatz, &$liste): void {
            if ($absatz) {
                $html[] = '<p>' . implode("<br>\n", $absatz) . '</p>';
            }
            if ($liste) {
                $html[] = "<ul>\n<li>" . implode("</li>\n<li>", $liste) . "</li>\n</ul>";
            }
            $absatz = $liste = [];
        };
        foreach (explode("\n", $block) as $zeile) {
            $zeile = trim($zeile);
            if ($zeile === '') {
                continue;
            }
            if (preg_match('/^##\s+(.+)$/u', $zeile, $teile)) {
                $abschliessen();
                $html[] = "<h$ebene>" . formatierte_zeile($teile[1]) . "</h$ebene>";
            } elseif (preg_match('/^-\s+(.+)$/u', $zeile, $teile)) {
                if ($absatz) {
                    $abschliessen();
                }
                $liste[] = formatierte_zeile($teile[1]);
            } else {
                if ($liste) {
                    $abschliessen();
                }
                $absatz[] = formatierte_zeile($zeile);
            }
        }
        $abschliessen();
    }
    return implode("\n", $html);
}

/** Derselbe Text ohne Zeichen für die Formatierung, für Vorschautexte und Google. */
function ohne_formatierung(string $text): string
{
    $text = preg_replace(['/^(##|-)\s+/mu', '/\*\*(.+?)\*\*/u', '~\[([^\[\]]+)\]\([^\s()]+\)~u', '/\s+/u'], ['', '$1', '$1', ' '], $text);
    return trim((string) $text);
}
