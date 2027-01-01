<?php
declare(strict_types=1);

/*
 * Terminbuchung auf der Website: terminbuchung() für das Design und das Annehmen der Eingaben. Alles geht ohne JavaScript.
 * Schritte stehen in der Adresse: ?art= wählt die Terminart, &bei= den Kalender, &zeit= den Zeitpunkt.
 * Mit ?termin= verwaltet ein Besucher seinen bestätigten Termin, den Link hat nur er.
 */

const BUCHUNG_TAGE = 5;

function buchung_felder(string $ort): array
{
    return [
        'name' => ['Name', 'text', 'pflicht' => true, 'max' => 100, 'autocomplete' => 'name'],
        'email' => ['E-Mail', 'email', 'pflicht' => true, 'hilfe' => 'An diese Adresse geht die Bestätigung.'],
        'telefon' => ['Telefon', 'telefon', 'pflicht' => $ort === 'Telefon'],
        'nachricht' => ['Nachricht', 'mehrzeilig', 'max' => 1000],
    ];
}

function buchung_angabe(string $name): string
{
    return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
}

/** Was beim Absenden herauskam. */
function buchung_zustand(?array $setzen = null): array
{
    static $zustand = ['werte' => [], 'fehler' => [], 'meldung' => null, 'stempel' => null];
    return $zustand = $setzen ?? $zustand;
}

/** Die gewählte Terminart. Gibt es nur eine, ist sie schon gewählt. */
function buchung_art(): ?array
{
    $arten = terminarten(true);
    return $arten[(int) buchung_angabe('art')] ?? (count($arten) === 1 ? reset($arten) : null);
}

/** Kalender, in denen gesucht wird: der gewählte oder alle dieser Terminart. */
function buchung_kalender(array $art): array
{
    $kalender = array_intersect_key(kalender_alle(), array_flip($art['kalender']));
    $bei = (int) buchung_angabe('bei');
    return isset($kalender[$bei]) ? [$bei => $kalender[$bei]] : $kalender;
}

/** Freie Kalender zum gewählten Zeitpunkt. Leer, wenn er nicht oder nicht mehr geht. */
function buchung_frei(array $kalender, array $regeln, int $zeit, int $ohne = 0): array
{
    return $zeit > 0 && $zeit < time() + 400 * 86400 ? freie_zeiten($kalender, $regeln, date('Y-m-d', $zeit), $ohne)[$zeit] ?? [] : [];
}

/** Regeln zum Verschieben: die der Terminart mit der Dauer des Termins. null, wenn es online nicht geht. */
function verschieben_regeln(array $termin): ?array
{
    $art = terminarten(true)[$termin['terminart'] ?? 0] ?? null;
    return $art && $termin['kalender'] !== null ? ['dauer' => intdiv($termin['ende'] - $termin['beginn'], 60), 'pause' => $termin['pause']] + $art : null;
}

/** Nimmt Buchung, Absage oder den Wunsch nach einem anderen Zeitpunkt an. Bei Erfolg endet der Aufruf hier. */
function buchung_annehmen(array $seite): void
{
    $aktion = $_POST['buchung'] ?? null;
    if (!is_string($aktion) || !($seite['termine'] ?? false)) {
        return;
    }
    $meldung = match ($aktion) {
        'anfragen' => terminanfrage_annehmen($seite),
        'absagen' => absage_annehmen($seite),
        'wunsch' => wunsch_annehmen($seite),
        default => null,
    };
    if ($meldung !== null) {
        http_response_code(422);
        buchung_zustand(['meldung' => $meldung] + buchung_zustand());
    }
}

function buchung_fertig(array $seite, array $angaben): void
{
    header('Location: /' . $seite['adresse'] . '?' . http_build_query($angaben) . '#terminbuchung', true, 303);
    header('Content-Length: 0');
    verbindung_beenden();
}

/** Gibt nur bei einem Problem etwas zurück: den Text für den Besucher. */
function terminanfrage_annehmen(array $seite): string
{
    $danke = ['gesendet' => 'terminbuchung'];
    if (($_POST['website'] ?? '') !== '') {
        // Das unsichtbare Feld füllen nur Programme aus.
        buchung_fertig($seite, $danke);
        exit;
    }
    $art = buchung_art();
    if ($art === null) {
        return 'Diese Terminart gibt es nicht mehr.';
    }
    $felder = buchung_felder($art['ort']);
    [$werte, $fehler] = felder_pruefen($felder, is_array($_POST['feld'] ?? null) ? $_POST['feld'] : []);
    $fehler = mail_domains_pruefen($felder, $werte, $fehler);
    $stempel = is_string($_POST['stempel'] ?? null) ? $_POST['stempel'] : '';
    $alter = formular_alter('terminbuchung', $stempel);
    buchung_zustand(['werte' => $werte, 'fehler' => $fehler, 'stempel' => formular_stempel('terminbuchung', time() - FORMULAR_MIN_SEKUNDEN)]);
    if ($alter === null || $alter > FORMULAR_MAX_SEKUNDEN) {
        return 'Das Formular war zu lange offen. Bitte noch einmal absenden.';
    }
    if ($alter < FORMULAR_MIN_SEKUNDEN) {
        return 'Das ging sehr schnell. Bitte noch einmal absenden.';
    }
    if ($fehler) {
        return 'Bitte die markierten Felder prüfen.';
    }
    $zeit = (int) buchung_angabe('zeit');
    // Prüfen und Eintragen in einem Zug, sonst könnten zwei Besucher denselben Zeitpunkt bekommen.
    $ergebnis = transaktion(db(), function () use ($art, $werte, $stempel, $zeit): int|string {
        if (abfrage('SELECT 1 FROM termine WHERE stempel = ?', [$stempel])->fetchColumn()) {
            return 0;
        }
        $frei = buchung_frei(buchung_kalender($art), $art, $zeit);
        if (!$frei) {
            return 'Dieser Zeitpunkt ist nicht mehr frei. Bitte einen anderen wählen.';
        }
        $offen = "SELECT COUNT(*) FROM termine WHERE LOWER(email) = ? AND status IN ('anfrage', 'bestaetigt') AND beginn > ?";
        if (abfrage($offen, [strtolower($werte['email']), time()])->fetchColumn() >= TERMINE_MAX_OFFEN) {
            return 'Mehr Termine lassen sich gerade nicht anfragen. Bitte direkt bei uns melden.';
        }
        if (!formular_bremse()) {
            return 'Es sind gerade zu viele Anfragen eingegangen. Bitte in einer Stunde noch einmal versuchen oder anrufen.';
        }
        kennzahl_zaehlen('anfrage', 'Terminbuchung');
        return zeile_speichern('termine', null, [
            'status' => 'anfrage', 'kalender' => kalender_auswaehlen($frei, $zeit), 'terminart' => $art['id'], 'titel' => $art['name'],
            'beginn' => $zeit, 'ende' => $zeit + $art['dauer'] * 60, 'pause' => $art['pause'], 'ort' => $art['ort'], 'ort_angabe' => $art['ort_angabe'],
            'stempel' => $stempel, 'erstellt_am' => time(),
        ] + $werte);
    });
    if (is_string($ergebnis)) {
        return $ergebnis;
    }
    buchung_fertig($seite, $danke);
    if ($ergebnis > 0) {
        termin_melden($ergebnis, 'anfrage');
    }
    exit;
}

/** Der Termin aus dem Link, solange er sich noch ändern lässt. */
function buchung_termin(): ?array
{
    $termin = termin_nach_schluessel(buchung_angabe('termin'));
    return $termin && $termin['status'] === 'bestaetigt' && $termin['beginn'] > time() ? $termin : null;
}

function absage_annehmen(array $seite): string
{
    $termin = buchung_termin();
    if (!$termin || !abfrage("UPDATE termine SET status = 'abgesagt', wunsch = NULL WHERE id = ? AND status = 'bestaetigt'", [$termin['id']])->rowCount()) {
        return 'Dieser Termin lässt sich nicht mehr absagen.';
    }
    buchung_fertig($seite, ['termin' => buchung_angabe('termin'), 'gesendet' => 'absage']);
    termin_melden($termin['id'], 'absage');
    exit;
}

function wunsch_annehmen(array $seite): string
{
    $termin = buchung_termin();
    $regeln = $termin ? verschieben_regeln($termin) : null;
    if ($regeln === null) {
        return 'Dieser Termin lässt sich hier nicht mehr verschieben.';
    }
    $zeit = (int) buchung_angabe('zeit');
    $problem = transaktion(db(), function () use ($termin, $regeln, $zeit): ?string {
        if (!buchung_frei(array_intersect_key(kalender_alle(), [$termin['kalender'] => 1]), $regeln, $zeit, $termin['id'])) {
            return 'Dieser Zeitpunkt ist nicht mehr frei. Bitte einen anderen wählen.';
        }
        if (!formular_bremse()) {
            return 'Es sind gerade zu viele Anfragen eingegangen. Bitte in einer Stunde noch einmal versuchen oder anrufen.';
        }
        abfrage('UPDATE termine SET wunsch = ? WHERE id = ?', [$zeit, $termin['id']]);
        return null;
    });
    if ($problem !== null) {
        return $problem;
    }
    buchung_fertig($seite, ['termin' => buchung_angabe('termin'), 'gesendet' => 'wunsch']);
    termin_melden($termin['id'], 'wunsch');
    exit;
}

/* ---------- Ausgabe ---------- */

/** Die ganze Terminbuchung als HTML. Die Seite braucht dafür 'termine' => true in design/seiten.php. */
function terminbuchung(): string
{
    if (!(aktuelle_seite()['termine'] ?? false)) {
        throw new InvalidArgumentException('Für terminbuchung() braucht die Seite in design/seiten.php die Angabe „termine“ => true.');
    }
    $meldung = buchung_zustand()['meldung'];
    $inhalt = match (true) {
        buchung_angabe('termin') !== '' => buchung_verwalten(),
        buchung_angabe('gesendet') === 'terminbuchung' => '<p class="formular-danke" role="status">Danke, die Terminanfrage ist da. Der Termin gilt erst, wenn wir ihn bestätigt haben. '
            . (mail_einstellungen() === null ? 'Wir melden uns.' : 'Die Bestätigung kommt per E-Mail. Sehen Sie auch im Spam-Ordner nach.') . '</p>',
        default => buchung_schritte(),
    };
    return '<div class="terminbuchung" id="terminbuchung">' . "\n" . ($meldung === null ? '' : '<p class="formular-fehler" role="alert">' . e($meldung) . "</p>\n") . $inhalt . "\n</div>";
}

function buchung_adresse(array $angaben): string
{
    return e('?' . http_build_query(array_filter($angaben, fn (mixed $wert): bool => $wert !== '' && $wert !== 0 && $wert !== null)) . '#terminbuchung');
}

function buchung_schritte(): string
{
    $arten = terminarten(true);
    if (!$arten) {
        return '<p>Zurzeit lassen sich keine Termine online anfragen.</p>';
    }
    $art = buchung_art();
    if ($art === null) {
        $html = "<h2>Was für ein Termin?</h2>\n<ul class=\"terminarten\">\n";
        foreach ($arten as $eintrag) {
            $html .= '<li><a rel="nofollow" href="' . buchung_adresse(['art' => $eintrag['id']]) . '"><strong>' . e($eintrag['name']) . '</strong> <span class="terminangabe">' . e(terminart_kurz($eintrag)) . '</span></a>'
                . ($eintrag['beschreibung'] === '' ? '' : '<p>' . nl2br(e($eintrag['beschreibung'])) . '</p>') . "</li>\n";
        }
        return $html . '</ul>';
    }
    $kalender = buchung_kalender($art);
    $basis = ['art' => $art['id'], 'bei' => count($kalender) < count($art['kalender']) ? array_key_first($kalender) : 0];
    $html = '<p class="terminwahl"><strong>' . e($art['name']) . '</strong> <span class="terminangabe">' . e(terminart_kurz($art)) . '</span>'
        . (count($arten) > 1 ? ' <a href="?#terminbuchung">Ändern</a>' : '') . "</p>\n"
        . (count($arten) === 1 && $art['beschreibung'] !== '' ? '<p>' . nl2br(e($art['beschreibung'])) . "</p>\n" : '');
    $zeit = (int) buchung_angabe('zeit');
    if (buchung_frei($kalender, $art, $zeit)) {
        return $html . '<p class="terminwahl"><strong>' . e(zeitraum_text($zeit, $zeit + $art['dauer'] * 60)) . '</strong> <a href="' . buchung_adresse($basis) . "\">Ändern</a></p>\n" . buchung_formular($art);
    }
    if (count($art['kalender']) > 1) {
        $html .= '<p class="terminkalender">Bei wem? ';
        foreach ([0 => 'Egal'] + array_column(array_intersect_key(kalender_alle(), array_flip($art['kalender'])), 'name', 'id') as $nummer => $name) {
            $html .= '<a rel="nofollow" href="' . buchung_adresse(['art' => $art['id'], 'bei' => $nummer]) . '"' . ($nummer === $basis['bei'] ? ' aria-current="true"' : '') . '>' . e($name) . '</a> ';
        }
        $html .= "</p>\n";
    }
    return $html . ($zeit > 0 && buchung_zustand()['meldung'] === null ? "<p class=\"formular-fehler\" role=\"alert\">Dieser Zeitpunkt ist nicht mehr frei. Bitte einen anderen wählen.</p>\n" : '')
        . buchung_zeiten($kalender, $art, $basis);
}

function terminart_kurz(array $art): string
{
    return dauer_text($art['dauer']) . ', ' . ['Telefon' => 'am Telefon', 'Vor Ort' => 'vor Ort', 'Videogespräch' => 'per Video'][$art['ort']];
}

/** Freie Zeiten, immer einige Tage auf einmal. $basis: Angaben, die in jedem Link stehen. */
function buchung_zeiten(array $kalender, array $regeln, array $basis, int $ohne = 0): string
{
    $blatt = max(0, min(100, (int) buchung_angabe('blatt')));
    $tage = freie_tage($kalender, $regeln, $blatt * BUCHUNG_TAGE, BUCHUNG_TAGE + 1, $ohne);
    $weiter = count($tage) > BUCHUNG_TAGE;
    $html = "<h2>Freie Zeiten</h2>\n";
    if (!$tage) {
        $html .= '<p>' . ($blatt ? 'Weiter im Voraus gibt es keine freien Zeiten.' : 'Zurzeit ist nichts frei. Bitte später noch einmal nachsehen oder direkt bei uns melden.') . "</p>\n";
    }
    $html .= '<div class="termintage">' . "\n";
    foreach (array_slice($tage, 0, BUCHUNG_TAGE) as $tag => $zeiten) {
        $html .= '<section><h3>' . e(tag_lang(strtotime($tag . ' 12:00'))) . '</h3><ul>';
        foreach (array_keys($zeiten) as $zeit) {
            $html .= '<li><a rel="nofollow" href="' . buchung_adresse($basis + ['zeit' => $zeit]) . '">' . date('H:i', $zeit) . '<span class="uhr"> Uhr</span></a></li>';
        }
        $html .= "</ul></section>\n";
    }
    $html .= "</div>\n";
    if ($blatt || $weiter) {
        $html .= '<p class="terminblaettern">' . ($blatt ? '<a rel="nofollow" href="' . buchung_adresse($basis + ['blatt' => $blatt - 1]) . '">Frühere Tage</a> ' : '')
            . ($weiter ? '<a rel="nofollow" href="' . buchung_adresse($basis + ['blatt' => $blatt + 1]) . '">Spätere Tage</a>' : '') . "</p>\n";
    }
    return $html;
}

function buchung_formular(array $art): string
{
    $zustand = buchung_zustand();
    // Ohne action bleibt die Adresse mit der gewählten Zeit erhalten, auch nach einem Fehler.
    $html = '<form class="formular" method="post">' . "\n" . '<input type="hidden" name="buchung" value="anfragen"><input type="hidden" name="stempel" value="'
        . e($zustand['stempel'] ?? formular_stempel('terminbuchung', time())) . '">' . "\n" . formular_falle();
    foreach (buchung_felder($art['ort']) as $name => $feld) {
        $html .= formular_feld_html('termin-' . $name, $name, $feld, $zustand['werte'][$name] ?? '', $zustand['fehler'][$name] ?? null);
    }
    return $html . '<p class="hilfe">Das ist eine Anfrage. Der Termin gilt erst, wenn wir ihn bestätigt haben.</p>' . "\n" . '<button type="submit">Termin anfragen</button>' . "\n</form>";
}

/** Für den Link aus der E-Mail: ansehen, absagen, um einen anderen Zeitpunkt bitten. */
function buchung_verwalten(): string
{
    $termin = termin_nach_schluessel(buchung_angabe('termin'));
    if ($termin === null) {
        return '<p>Diesen Termin gibt es nicht mehr. <a href="?#terminbuchung">Neuen Termin anfragen</a></p>';
    }
    $basis = ['termin' => buchung_angabe('termin')];
    $html = '<h2>Termin</h2>' . "\n" . '<p class="terminwahl"><strong>' . e($termin['titel']) . '</strong><br>' . e(termin_zeit($termin)) . "</p>\n";
    if (buchung_termin() === null) {
        return $html . '<p class="formular-danke" role="status">' . match (true) {
            $termin['status'] === 'abgesagt' => 'Dieser Termin ist abgesagt.',
            $termin['status'] === 'abgelehnt' => 'Dieser Termin findet nicht statt.',
            $termin['status'] === 'anfrage' && $termin['beginn'] > time() => 'Dieser Termin ist noch nicht bestätigt.',
            default => 'Dieser Termin ist vorbei.',
        } . '</p><p><a href="?#terminbuchung">Neuen Termin anfragen</a></p>';
    }
    $regeln = verschieben_regeln($termin);
    if (buchung_angabe('verschieben') === '1' && $regeln) {
        $basis['verschieben'] = '1';
        $kalender = array_intersect_key(kalender_alle(), [$termin['kalender'] => 1]);
        $zeit = (int) buchung_angabe('zeit');
        if (buchung_frei($kalender, $regeln, $zeit, $termin['id'])) {
            return $html . '<form class="formular" method="post">' . "\n" . '<input type="hidden" name="buchung" value="wunsch">' . "\n"
                . '<p>Neuer Zeitpunkt: <strong>' . e(zeitraum_text($zeit, $zeit + $termin['ende'] - $termin['beginn'])) . '</strong> <a href="' . buchung_adresse($basis) . "\">Ändern</a></p>\n"
                . '<p class="hilfe">Bis wir den neuen Zeitpunkt bestätigt haben, gilt der bisherige Termin.</p>' . "\n" . '<button type="submit">Neuen Zeitpunkt anfragen</button>' . "\n</form>";
        }
        return $html . buchung_zeiten($kalender, $regeln, $basis, $termin['id']) . '<p><a href="' . buchung_adresse(['termin' => $basis['termin']]) . '">Doch nicht verschieben</a></p>';
    }
    if ($termin['wunsch'] !== null) {
        $html .= '<p class="formular-danke" role="status">Neuer Zeitpunkt angefragt: ' . e(zeitraum_text($termin['wunsch'], $termin['wunsch'] + $termin['ende'] - $termin['beginn']))
            . ". Bis wir ihn bestätigt haben, gilt der bisherige Termin.</p>\n";
    }
    return $html . ($regeln ? '<p><a rel="nofollow" href="' . buchung_adresse($basis + ['verschieben' => '1']) . "\">Um einen anderen Zeitpunkt bitten</a></p>\n" : '')
        . '<details class="terminabsage"><summary>Termin absagen</summary>' . "\n" . '<form class="formular" method="post"><input type="hidden" name="buchung" value="absagen"><p>Der Termin wird sofort abgesagt.</p><button type="submit">Jetzt absagen</button></form></details>';
}
