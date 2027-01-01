<?php
declare(strict_types=1);

/*
 * Kundenbereich auf der Website: kundenbereich() für das Design und das Annehmen der Eingaben. Alles geht ohne JavaScript.
 * Jede Ausgabe und jede Datei hängt an kundensitzung(): Nummern aus der Adresse gelten nur, wenn sie zur eigenen Akte gehören.
 */

/** Angaben aus vertrag_angaben(), die der Kunde sieht. Die Bemerkung ist intern. */
const KUNDENVERTRAG_ANGABEN = ['Beginn', 'Betrag', 'Mindestlaufzeit', 'Danach', 'Kündigungsfrist', 'Gekündigt am', 'Vertragsende'];
const KUNDENVERTRAG_OFFEN = ['Nächstes mögliches Ende', 'Kündigung muss da sein bis'];

function kundenbereich_angabe(string $name): string
{
    return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
}

/** Was beim Absenden herauskam. 'pruefen' enthält eine geprüfte Kündigung, die noch bestätigt werden muss. */
function kundenbereich_zustand(?array $setzen = null): array
{
    static $zustand = ['meldung' => null, 'werte' => [], 'fehler' => [], 'pruefen' => null];
    return $zustand = $setzen === null ? $zustand : $setzen + $zustand;
}

/** Nimmt Eingaben und Aufrufe von Dateien an. Bei Erfolg endet der Aufruf hier. */
function kundenbereich_annehmen(array $seite): void
{
    if (!($seite['kundenbereich'] ?? false)) {
        return;
    }
    header('Cache-Control: no-store, private');
    if (!kundenbereich_aktiv()) {
        return;
    }
    $sitzung = kundensitzung();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        if ($sitzung) {
            kundenbereich_datei($sitzung);
            kundenzahlung_zurueck($seite, $sitzung);
        }
        return;
    }
    $aktion = is_string($_POST['kundenaktion'] ?? null) ? $_POST['kundenaktion'] : '';
    if ($aktion === 'code' || $aktion === 'anmelden') {
        $meldung = $aktion === 'code' ? kundencode_anfordern($seite) : kunde_anmelden($seite);
    } elseif (!$sitzung) {
        $meldung = 'Die Anmeldung ist abgelaufen. Bitte melden Sie sich noch einmal an.';
    } elseif (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $meldung = 'Die Datei ist zu groß.';
    } elseif (!is_string($_POST['pruefwort'] ?? null) || !hash_equals($sitzung['pruefwort'], $_POST['pruefwort'])) {
        $meldung = 'Das hat nicht geklappt. Bitte noch einmal absenden.';
    } elseif ($aktion === 'abmelden') {
        abfrage('DELETE FROM kundensitzungen WHERE token = ?', [$sitzung['token']]);
        kundenbereich_cookie(KUNDENBEREICH_COOKIE, '', 1);
        kundenbereich_weiter($seite, ['gesendet' => 'abgemeldet']);
    } elseif ($sitzung['zugang'] === null) {
        $meldung = 'Das ist nur eine Ansicht. Absenden kann hier nur der Kunde selbst.';
    } else {
        $eingaben = is_array($_POST['feld'] ?? null) ? $_POST['feld'] : [];
        $meldung = match (true) {
            $aktion === 'wechseln' => akte_wechseln($seite, $sitzung),
            $aktion === 'kuendigen' => kuendigung_annehmen($seite, $sitzung, $eingaben),
            $aktion === 'zahlung' => kundenzahlung_beginnen($seite, $sitzung),
            $aktion === 'zahlung-ende' => kundenzahlung_beenden($seite, $sitzung),
            $aktion === 'nachricht' && isset(kundenbereich_teile()['nachrichten']) => kundennachricht_annehmen($seite, $sitzung, $eingaben),
            $aktion === 'daten' && isset(kundenbereich_teile()['daten']) => kontaktdaten_annehmen($seite, $sitzung, $eingaben),
            default => 'Das gibt es hier nicht.',
        };
    }
    if ($meldung !== '') {
        http_response_code(422);
        kundenbereich_zustand(['meldung' => $meldung]);
    }
}

function kundenbereich_weiter(array $seite, array $angaben = [], bool $beenden = true): void
{
    header('Location: /' . $seite['adresse'] . ($angaben ? '?' . http_build_query($angaben) : '') . '#kundenbereich', true, 303);
    header('Content-Length: 0');
    if ($beenden) {
        exit;
    }
    verbindung_beenden();
}

/** Schickt eine Datei aus der eigenen Akte, das Dokument eines Vertrags oder den Beleg einer Kündigung. */
function kundenbereich_datei(array $sitzung): void
{
    $kunde = $sitzung['kunde']['id'];
    if (($schluessel = kundenbereich_angabe('datei')) !== '') {
        foreach (freigegebene_dateien($kunde) as $datei) {
            if (basename($datei['bezug']) === $schluessel) {
                datei_senden($datei);
            }
        }
    }
    if (($vertrag = (int) kundenbereich_angabe('dokument')) > 0 && isset(kundenvertraege($kunde)[$vertrag])) {
        $datei = datei_finden(vertrag_bezug($vertrag));
        if ($datei && $datei['freigegeben']) {
            datei_senden($datei);
        }
    }
    if (($nummer = (int) kundenbereich_angabe('rechnung')) > 0 && isset(kundenbereich_teile()['rechnungen'])) {
        $rechnung = rechnung_laden($nummer);
        if ($rechnung && $rechnung['kunde'] === $kunde) {
            rechnung_senden($rechnung, kundenbereich_angabe('art'));
        }
    }
    $beleg = (int) kundenbereich_angabe('beleg');
    $kuendigung = $beleg > 0 ? abfrage('SELECT * FROM kuendigungen WHERE id = ? AND kunde = ?', [$beleg, $kunde])->fetch() : null;
    if ($kuendigung) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="Kuendigung-' . $beleg . '.txt"');
        echo 'Eingang der Kündigung bei ' . einstellung('firmenname') . "\n\n" . $kuendigung['text'] . "\n";
        exit;
    }
}

/** Dateien, die der Kunde sieht. Seine eigenen aus Nachrichten gehören dazu, auch wenn der Teil „Dateien“ aus ist. */
function freigegebene_dateien(int $kunde): array
{
    $aus_nachrichten = isset(kundenbereich_teile()['nachrichten']) ? array_filter(array_column(kundennachrichten($kunde), 'datei')) : [];
    $dateien = isset(kundenbereich_teile()['dateien']);
    return array_values(array_filter(
        kundendateien($kunde),
        fn (array $datei): bool => $datei['freigegeben'] === 1 && ($dateien || in_array($datei['bezug'], $aus_nachrichten, true))
    ));
}

/* ---------- Annehmen ---------- */

/** Ob es zu der Adresse einen Zugang gibt, lässt sich weder am Text noch an der Dauer erkennen. */
function kundencode_anfordern(array $seite): string
{
    [$email, $problem] = feld_pruefen(['E-Mail', 'email', 'pflicht' => true], $_POST['email'] ?? '');
    kundenbereich_zustand(['werte' => ['email' => $email]]);
    if ($problem !== null) {
        return 'Bitte eine gültige E-Mail-Adresse eingeben.';
    }
    $token = bin2hex(random_bytes(32));
    [$problem, $code] = kundencode_anlegen($email, $token);
    if ($problem !== null) {
        return $problem;
    }
    kundenbereich_cookie(KUNDENCODE_COOKIE, $token, time() + KUNDENCODE_MINUTEN * 60);
    kundenbereich_weiter($seite, ['schritt' => 'code'], beenden: false);
    if ($code !== '') {
        kundenbereich_post(
            $email,
            'Ihr Code für den Kundenbereich',
            "Ihr Code lautet: $code\n\nEr gilt " . KUNDENCODE_MINUTEN . ' Minuten und nur in dem Browser, in dem Sie ihn angefordert haben. Geben Sie ihn an niemanden weiter.'
                . "\n\nSie haben keinen Code angefordert? Dann können Sie diese E-Mail ignorieren."
        );
    }
    exit;
}

function kunde_anmelden(array $seite): string
{
    $token = $_COOKIE[KUNDENCODE_COOKIE] ?? null;
    $code = is_string($_POST['code'] ?? null) ? (string) preg_replace('/\D/', '', $_POST['code']) : '';
    $email = is_string($token) && strlen($code) === 6 ? kundencode_einloesen($code, $token) : null;
    $zugang = $email === null ? null : (array_values(zugaenge_zur_adresse($email))[0] ?? null);
    if ($zugang === null) {
        return 'Der Code ist falsch oder abgelaufen. Nach ' . KUNDENCODE_MAX_VERSUCHE . ' Fehlversuchen brauchen Sie einen neuen.';
    }
    kundenbereich_cookie(KUNDENCODE_COOKIE, '', 1);
    kundensitzung_beginnen($zugang['kunde'], $zugang['id'], ($_POST['merken'] ?? '') === '1');
    kundenbereich_weiter($seite);
    exit;
}

/** Steht dieselbe Adresse in mehreren Akten, wählt der Kunde, welche er sieht. */
function akte_wechseln(array $seite, array $sitzung): string
{
    $zugang = zugaenge_zur_adresse($sitzung['email'])[(int) (is_string($_POST['zugang'] ?? null) ? $_POST['zugang'] : 0)] ?? null;
    if ($zugang === null) {
        return 'Diesen Zugang gibt es nicht mehr.';
    }
    abfrage('UPDATE kundensitzungen SET kunde = ?, zugang = ? WHERE token = ?', [$zugang['kunde'], $zugang['id'], $sitzung['token']]);
    kundenbereich_weiter($seite);
    exit;
}

/** Zwei Schritte: erst prüfen und das Vertragsende zeigen, dann mit „Jetzt kündigen“ einreichen. */
function kuendigung_annehmen(array $seite, array $sitzung, array $eingaben): string
{
    $id = (int) kundenbereich_angabe('kuendigen');
    $vertrag = kundenvertraege($sitzung['kunde']['id'])[$id] ?? null;
    if ($vertrag === null || !vertrag_kuendbar($vertrag)) {
        return 'Dieser Vertrag lässt sich hier nicht mehr kündigen.';
    }
    [$werte, $fehler] = kuendigung_pruefen($vertrag, $eingaben);
    kundenbereich_zustand(['werte' => $werte, 'fehler' => $fehler]);
    if ($fehler) {
        return 'Bitte die markierten Felder prüfen.';
    }
    $ende = $werte['art'] === KUENDIGUNG_GRUND ? '' : kuendigungsende($vertrag, date('Y-m-d'), $werte['zum']);
    $gesehen = is_string($_POST['ende'] ?? null) ? $_POST['ende'] : '';
    // Bestätigen lässt sich nur das Vertragsende, das vorher zu sehen war. Um Mitternacht kann es sich ändern.
    if (($_POST['sicher'] ?? '') !== '1' || $gesehen !== $ende) {
        kundenbereich_zustand(['pruefen' => ['ende' => $ende]]);
        return '';
    }
    $nummer = kuendigung_einreichen($sitzung, $id, $werte);
    if ($nummer === null) {
        return 'Dieser Vertrag ist bereits gekündigt.';
    }
    kundenbereich_weiter($seite, ['gesendet' => 'kuendigung', 'nummer' => $nummer], beenden: false);
    kuendigung_melden($nummer);
    exit;
}

/** Schickt den Kunden zu Stripe, dort gibt er Konto oder Karte ein. */
function kundenzahlung_beginnen(array $seite, array $sitzung): string
{
    $vertrag = kundenvertraege($sitzung['kunde']['id'])[(int) kundenbereich_angabe('zahlung')] ?? null;
    if ($vertrag === null || !einzug_moeglich($vertrag)) {
        return 'Für diesen Vertrag lässt sich keine Zahlung einrichten.';
    }
    try {
        $adresse = einzug_beginnen($vertrag, $sitzung['kunde'], $sitzung['email'], basis_adresse() . '/' . $seite['adresse']);
    } catch (StripeFehler $fehler) {
        fehler_vermerken($fehler);
        return 'Das geht gerade nicht. Bitte versuchen Sie es später noch einmal.';
    }
    header('Location: ' . $adresse, true, 303);
    exit;
}

/** Rückkehr von Stripe. Maßgeblich ist nur, was Stripe selbst über die hier gemerkte Einrichtung sagt. */
function kundenzahlung_zurueck(array $seite, array $sitzung): void
{
    $vertrag = (int) kundenbereich_angabe('zahlung');
    if (kundenbereich_angabe('sitzung') === '' || $sitzung['zugang'] === null || !isset(kundenvertraege($sitzung['kunde']['id'])[$vertrag])) {
        return;
    }
    try {
        einzug_abschliessen($vertrag);
    } catch (StripeFehler $fehler) {
        // Der tägliche Abgleich holt es nach.
        fehler_vermerken($fehler);
    }
    $einzug = einzug_laden($vertrag);
    kundenbereich_weiter($seite, ['gesendet' => $einzug && $einzug['sitzung'] === '' && $einzug['mittel'] !== '' ? 'zahlung' : 'zahlung-offen']);
}

function kundenzahlung_beenden(array $seite, array $sitzung): string
{
    $vertrag = kundenvertraege($sitzung['kunde']['id'])[(int) kundenbereich_angabe('zahlung')] ?? null;
    if ($vertrag === null || !einzug_laden($vertrag['id'])) {
        return 'Für diesen Vertrag ist keine Zahlung eingerichtet.';
    }
    if (($_POST['sicher'] ?? '') !== '1') {
        return 'Bitte bestätigen Sie zuerst mit dem Häkchen.';
    }
    kundenbereich_weiter($seite, ['gesendet' => 'zahlung-ende'], beenden: false);
    einzug_beenden($vertrag['id']);
    kundenbereich_melden(
        kunde_name($sitzung['kunde']) . ' hat die Abbuchung beendet',
        "Für den Vertrag „" . $vertrag['titel'] . "“ wird nicht mehr abgebucht. Der Vertrag läuft weiter, neue Rechnungen muss der Kunde überweisen.\n\nIm Backend ansehen:\n" . backend_adresse() . '/admin/vertrag.php?id=' . $vertrag['id'] . "#abrechnung\n"
    );
    exit;
}

function kundennachricht_annehmen(array $seite, array $sitzung, array $eingaben): string
{
    [$werte, $fehler] = felder_pruefen(kundennachricht_felder(), $eingaben);
    [$datei, $problem] = datei_aus_formular('datei');
    if ($datei && $datei['size'] > KUNDENDATEI_MAX_BYTES) {
        $problem = 'Die Datei ist zu groß. Erlaubt sind höchstens ' . datei_groesse(KUNDENDATEI_MAX_BYTES) . '.';
    }
    if ($problem !== null) {
        $fehler['datei'] = $problem;
    }
    kundenbereich_zustand(['werte' => $werte, 'fehler' => $fehler]);
    if ($fehler) {
        return 'Bitte die markierten Felder prüfen.';
    }
    $kunde = $sitzung['kunde']['id'];
    $bezug = $datei ? kundendatei_bezug($kunde, bin2hex(random_bytes(8))) : '';
    $gespeichert = transaktion(db(), function () use ($kunde, $sitzung, $werte, $bezug): bool {
        if (abfrage('SELECT COUNT(*) FROM kundennachrichten WHERE kunde = ? AND vom_kunden = 1 AND zeit > ?', [$kunde, time() - 3600])->fetchColumn() >= KUNDENNACHRICHTEN_PRO_STUNDE) {
            return false;
        }
        kundennachricht_speichern($kunde, true, $sitzung['name'], $werte['text'], $bezug);
        return true;
    });
    if (!$gespeichert) {
        return 'Mehr Nachrichten gehen gerade nicht. Bitte in einer Stunde noch einmal versuchen oder anrufen.';
    }
    if ($datei) {
        datei_ablegen($bezug, $datei);
        datei_freigeben($bezug, true);
    }
    kundenbereich_weiter($seite, ['teil' => 'nachrichten', 'gesendet' => 'nachricht'], beenden: false);
    kundenbereich_melden(
        'Neue Nachricht von ' . kunde_name($sitzung['kunde']),
        $sitzung['name'] . " hat über den Kundenbereich geschrieben.\n\nIm Backend lesen und antworten:\n" . backend_adresse() . "/admin/kunde.php?id=$kunde#nachrichten\n"
    );
    exit;
}

function kontaktdaten_annehmen(array $seite, array $sitzung, array $eingaben): string
{
    [$werte, $fehler] = felder_pruefen(kontaktdaten_felder(), $eingaben);
    $fehler = mail_domains_pruefen(kontaktdaten_felder(), $werte, $fehler);
    kundenbereich_zustand(['werte' => $werte, 'fehler' => $fehler]);
    if ($fehler) {
        return 'Bitte die markierten Felder prüfen.';
    }
    $kunde = $sitzung['kunde'];
    $neu = array_filter($werte, fn (string $wert, string $feld): bool => $wert !== $kunde[$feld], ARRAY_FILTER_USE_BOTH);
    if (!$neu) {
        abfrage('DELETE FROM kundenaenderungen WHERE kunde = ?', [$kunde['id']]);
        return 'Es hat sich nichts geändert.';
    }
    abfrage(
        'INSERT INTO kundenaenderungen (kunde, werte, wer, zeit) VALUES (?, ?, ?, ?) ON CONFLICT (kunde) DO UPDATE SET werte = excluded.werte, wer = excluded.wer, zeit = excluded.zeit',
        [$kunde['id'], json_encode($neu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $sitzung['name'], time()]
    );
    kundenbereich_weiter($seite, ['teil' => 'daten', 'gesendet' => 'daten'], beenden: false);
    kundenbereich_melden(
        'Neue Kontaktdaten von ' . kunde_name($kunde),
        $sitzung['name'] . " schlägt geänderte Kontaktdaten vor.\n\nIm Backend prüfen:\n" . backend_adresse() . '/admin/kunde.php?id=' . $kunde['id'] . "#kundenbereich\n"
    );
    exit;
}

/* ---------- Ausgabe ---------- */

function kundennachricht_felder(): array
{
    return ['text' => ['Ihre Nachricht', 'mehrzeilig', 'pflicht' => true, 'max' => KUNDENNACHRICHT_MAX]];
}

function kontaktdaten_felder(): array
{
    return array_intersect_key(kunde_felder(), array_flip(KUNDENDATEN_AENDERBAR));
}

/** Der ganze Kundenbereich als HTML. Die Seite braucht dafür 'kundenbereich' => true in design/seiten.php. */
function kundenbereich(): string
{
    if (!(aktuelle_seite()['kundenbereich'] ?? false)) {
        throw new InvalidArgumentException('Für kundenbereich() braucht die Seite in design/seiten.php die Angabe „kundenbereich“ => true.');
    }
    $meldung = kundenbereich_zustand()['meldung'];
    $sitzung = kundensitzung();
    $inhalt = match (true) {
        !kundenbereich_aktiv() => '<p>Der Kundenbereich ist zurzeit nicht verfügbar.</p>',
        $sitzung === null => kundenanmeldung_html(),
        default => kundenbereich_html($sitzung),
    };
    return '<div class="kundenbereich" id="kundenbereich">' . "\n" . ($meldung === null ? '' : '<p class="formular-fehler" role="alert">' . e($meldung) . "</p>\n") . $inhalt . "\n</div>";
}

function kundenanmeldung_html(): string
{
    $feld = fn (string $name, string $titel, string $attribute): string => '<div class="feld"><label for="kunden-' . $name . '">' . $titel . '</label><input id="kunden-' . $name . '" name="' . $name . '" required ' . $attribute . "></div>\n";
    if (kundenbereich_angabe('schritt') === 'code') {
        return '<p role="status">Gibt es zu Ihrer Adresse einen Zugang, ist der Code jetzt unterwegs. Er gilt ' . KUNDENCODE_MINUTEN . " Minuten. Sehen Sie auch im Spam-Ordner nach.</p>\n"
            . '<form class="formular" method="post">' . $feld('code', 'Code aus der E-Mail', 'type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="10"')
            . '<div class="feld feld-schalter"><label><input type="checkbox" name="merken" value="1"> Auf diesem Gerät ' . KUNDENSITZUNG_TAGE . " Tage angemeldet bleiben</label></div>\n"
            . '<button type="submit" name="kundenaktion" value="anmelden">Anmelden</button></form>' . "\n" . '<p><a href="?#kundenbereich">Neuen Code anfordern</a></p>';
    }
    return (kundenbereich_angabe('gesendet') === 'abgemeldet' ? '<p class="formular-danke" role="status">Sie sind abgemeldet.</p>' . "\n" : '')
        . "<p>Melden Sie sich mit der E-Mail-Adresse an, die bei uns eingetragen ist. Sie bekommen einen Code, ein Passwort brauchen Sie nicht.</p>\n"
        . '<form class="formular" method="post">' . $feld('email', 'E-Mail', 'type="email" autocomplete="email" value="' . e(kundenbereich_zustand()['werte']['email'] ?? '') . '"')
        . '<button type="submit" name="kundenaktion" value="code">Code anfordern</button></form>';
}

/** Anfang eines Formulars für Angemeldete. */
function kundenformular(array $sitzung, string $aktion, string $attribute = ' class="formular"'): string
{
    return '<form method="post"' . $attribute . '><input type="hidden" name="kundenaktion" value="' . $aktion . '"><input type="hidden" name="pruefwort" value="' . $sitzung['pruefwort'] . "\">\n";
}

function kundenbereich_html(array $sitzung): string
{
    $teile = kundenbereich_teile();
    $teil = kundenbereich_angabe('teil');
    $teil = isset($teile[$teil]) ? $teil : 'vertraege';
    $html = $sitzung['zugang'] === null ? '<p class="kundenansicht"><strong>Ansicht aus dem Backend:</strong> So sieht es der Kunde. Absenden lässt sich hier nichts.</p>' . "\n" : '';
    $html .= '<div class="kundenkopf"><p><strong>' . e(kunde_name($sitzung['kunde'])) . '</strong><br>Nummer ' . kundennummer($sitzung['kunde']['id']) . '</p>'
        . kundenformular($sitzung, 'abmelden', '') . '<button type="submit">' . ($sitzung['zugang'] === null ? 'Ansicht beenden' : 'Abmelden') . "</button></form></div>\n";
    $andere = $sitzung['zugang'] === null ? [] : array_diff_key(zugaenge_zur_adresse($sitzung['email']), [$sitzung['zugang']['id'] => 1]);
    foreach ($andere as $id => $zugang) {
        $html .= kundenformular($sitzung, 'wechseln', ' class="kundenwechsel"') . '<button type="submit" name="zugang" value="' . $id . '">Zu ' . e(kunde_name(kunde_laden($zugang['kunde']))) . " wechseln</button></form>\n";
    }
    if (count($teile) > 1) {
        $html .= '<nav class="kundenmenue" aria-label="Kundenbereich">';
        foreach ($teile as $schluessel => $name) {
            $html .= '<a href="?teil=' . $schluessel . '#kundenbereich"' . ($schluessel === $teil ? ' aria-current="true"' : '') . '>' . $name . '</a> ';
        }
        $html .= "</nav>\n";
    }
    $danke = ['zahlung' => 'Danke, die Zahlung ist eingerichtet. Wir buchen ab der nächsten Rechnung automatisch ab.', 'zahlung-ende' => 'Wir buchen nichts mehr ab. Eine schon laufende Abbuchung geht noch durch.',
        'zahlung-offen' => 'Die Einrichtung ist noch nicht abgeschlossen. Haben Sie bei der Einrichtung alles bestätigt, übernehmen wir sie in Kürze.',
        'nachricht' => 'Danke, Ihre Nachricht ist da.', 'daten' => 'Danke. Wir prüfen Ihre Angaben und übernehmen sie dann.'][kundenbereich_angabe('gesendet')] ?? '';
    return $html . ($danke === '' ? '' : '<p class="formular-danke" role="status">' . $danke . "</p>\n") . match ($teil) {
        'vertraege' => kundenvertraege_html($sitzung),
        'rechnungen' => kundenrechnungen_html($sitzung),
        'termine' => kundentermine_html($sitzung),
        'dateien' => kundendateien_html($sitzung),
        'nachrichten' => kundennachrichten_html($sitzung),
        'daten' => kundendaten_html($sitzung),
    };
}

function kundenangaben_html(array $angaben): string
{
    $html = '';
    foreach (array_filter($angaben, fn (string $wert): bool => $wert !== '') as $name => $wert) {
        $html .= '<div><dt>' . e($name) . '</dt><dd>' . nl2br(e($wert)) . '</dd></div>';
    }
    return '<dl class="kundenangaben">' . $html . "</dl>\n";
}

function kundenvertraege_html(array $sitzung): string
{
    $vertraege = kundenvertraege($sitzung['kunde']['id']);
    $gewaehlt = $vertraege[(int) kundenbereich_angabe('kuendigen')] ?? null;
    if ($gewaehlt && vertrag_kuendbar($gewaehlt)) {
        return kuendigung_html($sitzung, $gewaehlt);
    }
    $gewaehlt = $vertraege[(int) kundenbereich_angabe('zahlung')] ?? null;
    if ($gewaehlt && (einzug_moeglich($gewaehlt) || einzug_laden($gewaehlt['id']))) {
        return kundenzahlung_html($sitzung, $gewaehlt);
    }
    $kuendigungen = abfrage('SELECT * FROM kuendigungen WHERE kunde = ? ORDER BY id DESC', [$sitzung['kunde']['id']])->fetchAll();
    $html = "<h2>Verträge</h2>\n";
    if (kundenbereich_angabe('gesendet') === 'kuendigung' && ($neu = array_column($kuendigungen, null, 'id')[(int) kundenbereich_angabe('nummer')] ?? null)) {
        $html .= '<p class="formular-danke" role="status">Ihre Kündigung ist am ' . date('d.m.Y \u\m H:i:s', $neu['eingang']) . ' Uhr bei uns eingegangen. Die Bestätigung kommt auch per E-Mail an ' . e($neu['email'])
            . '. <a href="?beleg=' . $neu['id'] . "\">Beleg speichern</a></p>\n";
    }
    if (!$vertraege) {
        return $html . '<p>Es sind keine Verträge eingetragen.</p>';
    }
    $html .= "<ul class=\"kundenliste\">\n";
    foreach ($vertraege as $id => $vertrag) {
        $offen = vertrag_kuendbar($vertrag);
        $angaben = array_intersect_key(vertrag_angaben($vertrag), array_flip([...KUNDENVERTRAG_ANGABEN, ...($offen ? KUNDENVERTRAG_OFFEN : [])]));
        $dokument = datei_finden(vertrag_bezug($id));
        $html .= '<li><h3>' . e($vertrag['titel']) . ' <span class="kundenstand">' . ($vertrag['kuendigung'] ? 'Kündigung eingegangen' : VERTRAG_ZUSTAENDE[vertrag_zustand($vertrag, date('Y-m-d'))]) . "</span></h3>\n" . kundenangaben_html($angaben);
        if ($vertrag['kuendigung']) {
            $html .= '<p>Ihre Kündigung ist am ' . date('d.m.Y', $vertrag['kuendigung']['eingang']) . " eingegangen. Wir prüfen das Vertragsende und melden uns.</p>\n";
        }
        $einzug = $vertrag['einzug_an'] ? einzug_laden($id) : null;
        $eingerichtet = $einzug && $einzug['mittel'] !== '';
        $zahlbar = einzug_moeglich($vertrag);
        if ($eingerichtet && $einzug['gestoppt'] !== '') {
            $html .= '<p class="formular-fehler">Eine Abbuchung hat nicht geklappt. ' . ($zahlbar ? 'Bitte richten Sie eine neue Zahlungsart ein.' : 'Bitte überweisen Sie den offenen Betrag.') . "</p>\n";
        } elseif ($eingerichtet) {
            $html .= '<p>Zahlung: ' . e(einzug_text($einzug)) . ", wird automatisch abgebucht.</p>\n";
        } elseif ($zahlbar) {
            $html .= "<p>Sie können die Zahlung für diesen Vertrag jetzt einrichten.</p>\n";
        }
        $links = $dokument && $dokument['freigegeben'] ? ['<a href="?dokument=' . $id . '">Vertrag ansehen</a>'] : [];
        foreach ($kuendigungen as $kuendigung) {
            if ($kuendigung['vertrag'] === $id) {
                $links[] = '<a href="?beleg=' . $kuendigung['id'] . '">Beleg der Kündigung vom ' . date('d.m.Y', $kuendigung['eingang']) . '</a>';
            }
        }
        if ($zahlbar || $eingerichtet) {
            $links[] = '<a href="?zahlung=' . $id . '#kundenbereich">' . ($eingerichtet ? 'Zahlung ändern' : 'Zahlung einrichten') . '</a>';
        }
        if ($offen) {
            $links[] = '<a href="?kuendigen=' . $id . '#kundenbereich">Vertrag kündigen</a>';
        }
        $html .= ($links ? '<p class="kundenlinks">' . implode(' ', $links) . "</p>\n" : '') . "</li>\n";
    }
    return $html . '</ul>';
}

function kundenzahlung_html(array $sitzung, array $vertrag): string
{
    $einzug = einzug_laden($vertrag['id']);
    $eingerichtet = $einzug && $einzug['mittel'] !== '';
    $ende = abrechnung_ende($vertrag);
    $naechste = abrechnungen($vertrag, null, 1)[0] ?? null;
    $html = '<h2>' . ($eingerichtet ? 'Zahlung ändern' : 'Zahlung einrichten') . "</h2>\n" . kundenangaben_html([
        'Vertrag' => $vertrag['titel'],
        'Betrag' => vertrag_angaben($vertrag)['Betrag'],
        'Nächste Rechnung' => $naechste ? tag_text($naechste['faellig']) . ' über ' . euro(rechnung_berechnen($vertrag, $naechste['voll'], $naechste['teil'])['brutto']) : '',
        'Zahlungsart' => $eingerichtet ? einzug_text($einzug) : '',
    ]);
    if (einzug_moeglich($vertrag)) {
        $html .= '<p>Sie bekommen jede Rechnung vorher. Abgebucht wird sie ' . e(vertrag_konto($vertrag)['einzug_frist']) . ' danach. ' . ($ende ? 'Mit dem Vertragsende am ' . tag_text($ende) . ' hört das Abbuchen auf.' : 'Endet der Vertrag, hört auch das Abbuchen von selbst auf.')
            . " Schon ausgestellte Rechnungen überweisen Sie bitte noch.</p>\n<p>Ihre Daten geben Sie auf der gesicherten Seite unseres Zahlungsdienstleisters Stripe ein. Wir sehen davon nur die letzten vier Ziffern.</p>\n"
            . kundenformular($sitzung, 'zahlung') . '<button type="submit">Weiter zu Stripe</button></form>' . "\n";
    }
    if ($eingerichtet) {
        $html .= '<h3>Abbuchung beenden</h3>' . "\n<p>Ihr Vertrag läuft weiter, Sie überweisen die Rechnungen dann selbst.</p>\n" . kundenformular($sitzung, 'zahlung-ende')
            . '<div class="feld feld-schalter"><label><input type="checkbox" name="sicher" value="1" required> Ja, nicht mehr abbuchen</label></div>' . "\n" . '<button type="submit">Abbuchung beenden</button></form>' . "\n";
    }
    return $html . '<p><a href="?teil=vertraege#kundenbereich">Zurück zu den Verträgen</a></p>';
}

function kuendigung_html(array $sitzung, array $vertrag): string
{
    ['werte' => $werte, 'fehler' => $fehler, 'pruefen' => $pruefen] = kundenbereich_zustand();
    $html = '<h2>Vertrag kündigen</h2>' . "\n" . '<p><strong>' . e($vertrag['titel']) . "</strong></p>\n";
    if ($pruefen !== null) {
        $html .= kundenangaben_html([
            'Art der Kündigung' => $werte['art'],
            'Gewünschter letzter Vertragstag' => tag_text($werte['zum']),
            'Der Vertrag endet am' => $pruefen['ende'] === '' ? 'Wir prüfen den Grund und melden uns.' : tag_text($pruefen['ende']),
            'Grund' => $werte['grund'],
        ]);
        $html .= kundenformular($sitzung, 'kuendigen') . '<input type="hidden" name="sicher" value="1"><input type="hidden" name="ende" value="' . e($pruefen['ende']) . '">';
        foreach ($werte as $name => $wert) {
            $html .= '<input type="hidden" name="feld[' . $name . ']" value="' . e($wert) . '">';
        }
        return $html . '<button type="submit">Jetzt kündigen</button></form>' . "\n" . '<p><a href="?kuendigen=' . $vertrag['id'] . '#kundenbereich">Angaben ändern</a> <a href="?teil=vertraege#kundenbereich">Doch nicht kündigen</a></p>';
    }
    $arten = kuendigungsarten($vertrag);
    if (count($arten) === 1) {
        $html .= '<p>Dieser Vertrag endet von selbst am ' . tag_text(vertrag_fristen($vertrag, date('Y-m-d'))['ende']) . ". Früher geht es nur aus wichtigem Grund.</p>\n";
        $werte += ['art' => $arten[0]];
    } else {
        $html .= '<p>Nächstmöglicher letzter Vertragstag: <strong>' . tag_text(kuendigungsende($vertrag, date('Y-m-d'))) . "</strong></p>\n";
        $werte += ['art' => KUENDIGUNG_NAECHSTER];
    }
    $felder = [
        'art' => ['Wie möchten Sie kündigen?', 'auswahl', 'optionen' => $arten, 'pflicht' => true],
        'zum' => ['Gewünschter letzter Vertragstag', 'datum', 'hilfe' => 'Nur bei „' . KUENDIGUNG_SPAETER . '“.'],
        'grund' => ['Grund', 'mehrzeilig', 'hilfe' => 'Nur bei „' . KUENDIGUNG_GRUND . '“.'],
    ];
    $html .= kundenformular($sitzung, 'kuendigen', ' class="formular" novalidate');
    foreach (count($arten) === 1 ? array_diff_key($felder, ['zum' => 1]) : $felder as $name => $feld) {
        $html .= formular_feld_html('kunden-' . $name, $name, $feld, $werte[$name] ?? '', $fehler[$name] ?? null);
    }
    return $html . '<p class="hilfe">Im nächsten Schritt sehen Sie alles noch einmal. Erst dann reichen Sie die Kündigung ein.</p>' . "\n" . '<button type="submit">Weiter</button></form>' . "\n"
        . '<p><a href="?teil=vertraege#kundenbereich">Zurück zu den Verträgen</a></p>';
}

function kundenrechnungen_html(array $sitzung): string
{
    $rechnungen = rechnungen_laden('kunde = ?', [$sitzung['kunde']['id']]);
    $html = "<h2>Rechnungen</h2>\n" . ($rechnungen ? "<ul class=\"kundenliste\">\n" : '<p>Noch keine Rechnungen.</p>');
    foreach ($rechnungen as $rechnung) {
        $stand = rechnung_stand($rechnung);
        $angaben = ['Betrag' => euro($rechnung['summe']), 'Datum' => tag_text($rechnung['datum']), 'Zeitraum' => rechnungszeitraum($rechnung['inhalt']),
            ($rechnung['einzug'] && $stand === 'Offen' ? 'Wird abgebucht am' : 'Zu zahlen bis') => in_array($stand, ['Offen', 'Überfällig', 'Nicht bezahlt'], true) ? tag_text($rechnung['faellig']) : ''];
        if (rechnung_mahnbar($rechnung) && $rechnung['einzug']) {
            // Auf Rechnungen mit Abbuchung steht keine Bankverbindung.
            $angaben['Bitte überweisen'] = substr(ueberweisung_text($rechnung), strpos(ueberweisung_text($rechnung), "\n") + 1);
        }
        $link = fn (string $art, string $text): string => '<a href="?rechnung=' . $rechnung['id'] . '&amp;art=' . $art . '">' . $text . '</a>';
        $html .= '<li><h3>' . ($rechnung['storno_zu'] ? 'Stornorechnung ' : 'Rechnung ') . e($rechnung['nummer']) . ($rechnung['storno_zu'] ? '' : ' <span class="kundenstand">' . $stand . '</span>') . "</h3>\n" . kundenangaben_html($angaben)
            . '<p class="kundenlinks">' . $link('pdf', 'Als PDF ansehen') . ($rechnung['xml'] === '' ? '' : ' ' . $link('xml', 'E-Rechnung herunterladen')) . "</p></li>\n";
    }
    return $html . ($rechnungen ? '</ul>' : '');
}

function kundentermine_html(array $sitzung): string
{
    $seite = terminseite();
    $adresse = $seite && terminarten(true) ? '/' . $seite['adresse'] : '';
    $gruppen = ['Kommende Termine' => [], 'Vergangene Termine' => []];
    foreach (termine_zum_kunden($sitzung['kunde']) as $termin) {
        $gruppen[$termin['ende'] > time() ? 'Kommende Termine' : 'Vergangene Termine'][] = $termin;
    }
    $gruppen['Kommende Termine'] = array_reverse($gruppen['Kommende Termine']);
    $html = '';
    foreach ($gruppen as $name => $termine) {
        if (!$termine && $name === 'Vergangene Termine') {
            continue;
        }
        $html .= "<h2>$name</h2>\n" . ($termine ? "<ul class=\"kundenliste\">\n" : "<p>Zurzeit ist kein Termin eingetragen.</p>\n");
        foreach ($termine as $termin) {
            $stand = $termin['status'] === 'anfrage' ? 'Noch nicht bestätigt' : TERMIN_STATUS[$termin['status']];
            $html .= '<li><h3>' . e($termin['titel']) . ' <span class="kundenstand">' . e($stand) . '</span></h3><p>' . e(termin_zeit($termin)) . '<br>' . e(termin_ort_text($termin)) . '</p>'
                . ($termin['status'] === 'bestaetigt' && $termin['beginn'] > time() && $seite
                    ? '<p class="kundenlinks"><a rel="nofollow" href="/' . $seite['adresse'] . '?termin=' . termin_schluessel($termin['id']) . '">Absagen oder verschieben</a></p>' : '') . "</li>\n";
        }
        $html .= $termine ? "</ul>\n" : '';
    }
    return $html . ($adresse === '' ? '' : '<p><a href="' . $adresse . '">Neuen Termin anfragen</a></p>');
}

function kundendatei_link(array $datei): string
{
    return '<a href="?datei=' . basename($datei['bezug']) . '">' . e($datei['name']) . '</a> <span class="dateiangabe">(' . datei_groesse($datei['groesse']) . ', ' . date('d.m.Y', $datei['erstellt_am']) . ')</span>';
}

function kundendateien_html(array $sitzung): string
{
    $dateien = array_map(kundendatei_link(...), freigegebene_dateien($sitzung['kunde']['id']));
    return "<h2>Dateien</h2>\n" . ($dateien ? '<ul class="kundendateien"><li>' . implode("</li>\n<li>", $dateien) . '</li></ul>' : '<p>Noch keine Dateien.</p>');
}

function kundennachrichten_html(array $sitzung): string
{
    ['werte' => $werte, 'fehler' => $fehler] = kundenbereich_zustand();
    $dateien = array_column(freigegebene_dateien($sitzung['kunde']['id']), null, 'bezug');
    $html = "<h2>Nachrichten</h2>\n" . kundenformular($sitzung, 'nachricht', ' class="formular" enctype="multipart/form-data"');
    foreach (kundennachricht_felder() as $name => $feld) {
        $html .= formular_feld_html('kunden-' . $name, $name, $feld, $werte[$name] ?? '', $fehler[$name] ?? null);
    }
    $html .= '<div class="feld feld-datei"><label for="kunden-datei">Datei <span class="freiwillig">(freiwillig)</span></label><input type="file" id="kunden-datei" name="datei" accept=".' . implode(',.', array_keys(DATEI_TYPEN)) . '" aria-describedby="kunden-datei-hilfe">'
        . '<p class="hilfe" id="kunden-datei-hilfe">PDF, Bild oder Dokument, höchstens ' . datei_groesse(min(KUNDENDATEI_MAX_BYTES, datei_hoechstgroesse())) . '.</p>'
        . (isset($fehler['datei']) ? '<p class="feldfehler">' . e($fehler['datei']) . '</p>' : '') . "</div>\n" . '<button type="submit">Nachricht senden</button></form>' . "\n";
    $nachrichten = kundennachrichten($sitzung['kunde']['id']);
    $html .= $nachrichten ? '<ul class="kundennachrichten">' . "\n" : '';
    foreach ($nachrichten as $nachricht) {
        $html .= '<li' . ($nachricht['vom_kunden'] ? '' : ' class="antwort"') . '><p class="kundenangabe">' . e($nachricht['vom_kunden'] ? $nachricht['wer'] : $nachricht['wer'] . ', ' . einstellung('firmenname')) . ', ' . date('d.m.Y, H:i', $nachricht['zeit']) . ' Uhr</p>'
            . '<p>' . nl2br(e($nachricht['text'])) . '</p>' . (isset($dateien[$nachricht['datei']]) ? '<p>' . kundendatei_link($dateien[$nachricht['datei']]) . '</p>' : '') . "</li>\n";
    }
    return $html . ($nachrichten ? '</ul>' : '');
}

function kundendaten_html(array $sitzung): string
{
    ['werte' => $werte, 'fehler' => $fehler] = kundenbereich_zustand();
    $vorschlag = kundenaenderung($sitzung['kunde']['id']);
    $html = "<h2>Kontaktdaten</h2>\n" . ($vorschlag ? '<p role="status">Ihre Änderung vom ' . date('d.m.Y', $vorschlag['zeit']) . " wird noch geprüft.</p>\n" : '')
        . "<p>Hat sich etwas geändert? Tragen Sie es hier ein. Wir prüfen die Angaben und übernehmen sie dann.</p>\n" . kundenformular($sitzung, 'daten');
    foreach (kontaktdaten_felder() as $name => $feld) {
        $html .= formular_feld_html('kunden-' . $name, $name, $feld, $werte[$name] ?? $vorschlag['werte'][$name] ?? $sitzung['kunde'][$name], $fehler[$name] ?? null);
    }
    return $html . '<button type="submit">Änderung vorschlagen</button></form>';
}
