<?php
declare(strict_types=1);

/*
 * E-Mails zu Terminen, die Kalenderdatei im Anhang und das Kalender-Abo.
 * Besucher bekommen erst Post, wenn jemand im Backend entschieden hat, und nie Texte, die sie selbst eingegeben haben.
 */

/** Schlüssel in der Adresse, mit der ein Besucher seinen Termin absagen oder verschieben kann, z. B. 12-3fa9…. */
function termin_schluessel(int $id): string
{
    return $id . '-' . substr(hash_hmac('sha256', 'termin|' . $id, formular_schluessel()), 0, 32);
}

function termin_nach_schluessel(string $schluessel): ?array
{
    $id = (int) $schluessel;
    return $id > 0 && hash_equals(termin_schluessel($id), $schluessel) ? termin_laden($id) : null;
}

/** Seite, auf der das Design die Buchung anzeigt ('termine' => true in design/seiten.php), oder null. */
function terminseite(): ?array
{
    foreach (seiten() as $schluessel => $seite) {
        if ($seite['termine'] ?? false) {
            return ['schluessel' => (string) $schluessel] + $seite;
        }
    }
    return null;
}

/** Link für den Besucher. Leer, wenn das Design keine Buchung hat. */
function termin_link(array $termin): string
{
    $seite = terminseite();
    return $seite === null || backend_adresse() === '' ? '' : backend_adresse() . '/' . $seite['adresse'] . '?termin=' . termin_schluessel($termin['id']);
}

function termin_ort_text(array $termin): string
{
    return match ($termin['ort']) {
        'Telefon' => 'Telefon, wir rufen Sie an',
        'Vor Ort' => $termin['ort_angabe'] !== '' ? $termin['ort_angabe'] : implode(', ', array_filter([einstellung('strasse'), trim(einstellung('plz') . ' ' . einstellung('ort'))])),
        'Videogespräch' => 'Videogespräch' . ($termin['ort_angabe'] !== '' ? ': ' . $termin['ort_angabe'] : ', den Link bekommen Sie von uns'),
        default => $termin['ort_angabe'],
    };
}

/**
 * Schreibt dem Besucher. $anlass: bestaetigt, verschoben, abgelehnt, wunsch_abgelehnt, abgesagt oder erinnerung.
 * Gibt einen Satz für das Backend zurück, ob das geklappt hat. $nachricht hat jemand im Backend geschrieben.
 */
function termin_post(int $id, string $anlass, string $nachricht = ''): string
{
    $termin = termin_laden($id);
    $einstellungen = mail_einstellungen();
    if ($termin['email'] === '') {
        return 'Eine E-Mail-Adresse ist nicht eingetragen. Gib bitte selbst Bescheid.';
    }
    if ($einstellungen === null) {
        return 'Der E-Mail-Versand ist nicht eingerichtet. Gib bitte selbst Bescheid.';
    }
    $zeit = termin_zeit($termin);
    [$betreff, $anfang] = match ($anlass) {
        'bestaetigt' => ['Ihr Termin ist bestätigt', 'hiermit bestätigen wir Ihren Termin:'],
        'verschoben' => ['Ihr Termin hat sich geändert', 'Ihr Termin hat sich geändert. Es gilt jetzt:'],
        'erinnerung' => ['Erinnerung an Ihren Termin', 'wir erinnern Sie an Ihren Termin:'],
        'abgelehnt' => ['Ihre Terminanfrage', "leider können wir Ihnen diesen Termin nicht anbieten:\n\n$zeit"],
        'wunsch_abgelehnt' => ['Ihr Termin bleibt wie vereinbart', 'der gewünschte neue Zeitpunkt passt leider nicht. Es bleibt bei Ihrem Termin:'],
        'abgesagt' => ['Ihr Termin ist abgesagt', "Ihr Termin findet nicht statt:\n\n$zeit"],
    };
    $text = "Guten Tag,\n\n$anfang\n\n";
    $gilt = !in_array($anlass, ['abgelehnt', 'abgesagt'], true);
    if ($gilt) {
        $text .= $termin['titel'] . "\n" . $zeit . "\n" . termin_ort_text($termin) . "\n\n";
    }
    if ($nachricht !== '') {
        $text .= $nachricht . "\n\n";
    }
    $link = termin_link($termin);
    if ($gilt && $link !== '') {
        $text .= "Absagen oder um einen anderen Zeitpunkt bitten:\n$link\n\n";
    } elseif (!$gilt && ($seite = terminseite()) && backend_adresse() !== '') {
        $text .= "Einen anderen Termin anfragen:\n" . backend_adresse() . '/' . $seite['adresse'] . "\n\n";
    }
    if ($gilt && einstellung('termin_zusatz') !== '') {
        $text .= einstellung('termin_zusatz') . "\n\n";
    }
    $anhang = $gilt ? ['name' => 'Termin.ics', 'typ' => 'text/calendar; charset=UTF-8', 'inhalt' => kalenderdatei([termin_als_ereignis($termin)])] : null;
    try {
        mail_senden(['an' => $termin['email']] + $einstellungen, $betreff, $text . mail_unterschrift(), einstellung('email'), true, $anhang);
        abfrage("UPDATE termine SET mail_fehler = '' WHERE id = ?", [$id]);
        return 'Die E-Mail an ' . $termin['email'] . ' ist verschickt.';
    } catch (Throwable $fehler) {
        // Ohne die Adresse des Besuchers, die in der Meldung des Mailservers stehen kann.
        $grund = $fehler instanceof MailFehler ? str_replace($termin['email'], '(Empfänger)', $fehler->getMessage()) : 'Unbekannter Fehler.';
        fehler_vermerken($fehler instanceof MailFehler ? new MailFehler($grund) : $fehler);
        abfrage('UPDATE termine SET mail_fehler = ? WHERE id = ?', [$grund, $id]);
        return 'Die E-Mail ging aber nicht raus. ' . $grund;
    }
}

/** Sagt im Haus Bescheid. $anlass: anfrage, wunsch oder absage. Ein Fehler wird nur vermerkt. */
function termin_melden(int $id, string $anlass): void
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null) {
        return;
    }
    $termin = termin_laden($id);
    [$betreff, $text] = match ($anlass) {
        'anfrage' => ['Neue Terminanfrage von ', "Neue Terminanfrage. Der Zeitpunkt ist freigehalten, bis du sie bestätigst oder ablehnst.\n\n"],
        'wunsch' => ['Termin verschieben: ', 'Jemand bittet um einen anderen Zeitpunkt: ' . zeitraum_text((int) $termin['wunsch'], (int) $termin['wunsch'] + $termin['ende'] - $termin['beginn']) . "\nBis du entscheidest, gilt der bisherige Termin.\n\n"],
        'absage' => ['Termin abgesagt: ', "Ein Termin wurde über die Website abgesagt.\n\n"],
    };
    foreach (['Termin' => $termin['titel'], 'Zeit' => termin_zeit($termin), 'Name' => $termin['name'], 'E-Mail' => $termin['email'], 'Telefon' => $termin['telefon'], 'Nachricht' => $termin['nachricht']] as $name => $wert) {
        $text .= $wert === '' ? '' : "$name:\n$wert\n\n";
    }
    $text .= "Im Backend ansehen:\n" . backend_adresse() . '/admin/termin.php?id=' . $id . "\n";
    try {
        mail_senden((einstellung('termin_mail') === '' ? [] : ['an' => einstellung('termin_mail')]) + $einstellungen, $betreff . $termin['name'], $text, $termin['email']);
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
        abfrage('UPDATE termine SET mail_fehler = ? WHERE id = ?', ['Betroffen ist die Benachrichtigung an dich.', $id]);
    }
}

/** Tägliche Aufgabe: Erinnerungen für morgen. War gestern niemand auf der Website, gehen sie heute noch raus, solange Zeit ist. */
function termine_erinnern(): void
{
    if (einstellung('termin_erinnerung') !== '1' || mail_einstellungen() === null) {
        return;
    }
    foreach (abfrage(
        "SELECT id FROM termine WHERE status = 'bestaetigt' AND erinnert = 0 AND email <> '' AND beginn > ? AND beginn < ?",
        [time() + 7200, strtotime('tomorrow +1 day')]
    )->fetchAll(PDO::FETCH_COLUMN) as $id) {
        // Erst merken, dann senden: Bei einer Störung lieber keine als mehrere Erinnerungen.
        abfrage('UPDATE termine SET erinnert = 1 WHERE id = ?', [$id]);
        termin_post($id, 'erinnerung');
    }
}

/* ---------- Kalenderdateien (iCalendar, RFC 5545) ---------- */

function ics_text(string $text): string
{
    return str_replace(['\\', ';', ',', "\r", "\n"], ['\\\\', '\;', '\,', '', '\n'], $text);
}

/** Zeilen dürfen höchstens 75 Bytes haben. Umlaute bleiben dabei ganz. */
function ics_zeile(string $zeile): string
{
    $teile = [];
    while (strlen($zeile) > 73) {
        $teil = mb_strcut($zeile, 0, 73);
        $teile[] = $teil;
        $zeile = substr($zeile, strlen($teil));
    }
    return implode("\r\n ", [...$teile, $zeile]) . "\r\n";
}

/** Ein Ereignis als [Name => Wert]. $intern: für das Abo im eigenen Kalender, mit dem Namen des Besuchers. */
function termin_als_ereignis(array $termin, bool $intern = false): array
{
    $domain = (string) parse_url(backend_adresse(), PHP_URL_HOST) ?: 'website';
    $zusatz = ['anfrage' => 'Anfrage: ', 'gesperrt' => 'Gesperrt: '][$termin['status']] ?? '';
    $zeit = fn (int $wert): string => gmdate('Ymd\THis\Z', $wert);
    return [
        'UID' => 'termin-' . $termin['id'] . '@' . $domain,
        'DTSTAMP' => $zeit(time()),
        'SEQUENCE' => (string) $termin['folge'],
        'DTSTART' => $zeit($termin['beginn']),
        'DTEND' => $zeit($termin['ende']),
        'SUMMARY' => ics_text($intern ? $zusatz . $termin['titel'] . ($termin['name'] === '' ? '' : ', ' . $termin['name']) : $termin['titel'] . ', ' . einstellung('firmenname')),
        'LOCATION' => ics_text($intern ? implode(', ', array_filter([$termin['ort'], $termin['ort_angabe']])) : termin_ort_text($termin)),
        'DESCRIPTION' => ics_text($intern ? backend_adresse() . '/admin/termin.php?id=' . $termin['id'] : termin_link($termin)),
        'STATUS' => $termin['status'] === 'anfrage' ? 'TENTATIVE' : 'CONFIRMED',
    ];
}

function kalenderdatei(array $ereignisse, string $name = ''): string
{
    $datei = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n" . ics_zeile('PRODID:-//' . PRODUKT . '//Termine//DE') . "CALSCALE:GREGORIAN\r\n"
        . ($name === '' ? '' : ics_zeile('X-WR-CALNAME:' . ics_text($name)));
    foreach ($ereignisse as $ereignis) {
        $datei .= "BEGIN:VEVENT\r\n";
        foreach (array_filter($ereignis, fn (string $wert): bool => $wert !== '') as $feld => $wert) {
            $datei .= ics_zeile($feld . ':' . $wert);
        }
        $datei .= "END:VEVENT\r\n";
    }
    return $datei . "END:VCALENDAR\r\n";
}

/** Kalender-Abo unter /kalender/GEHEIM. Gibt false zurück, wenn es das Abo nicht gibt. */
function kalenderabo_ausliefern(string $geheim): bool
{
    foreach (kalender_alle() as $kalender) {
        if ($kalender['abo'] !== '' && hash_equals($kalender['abo'], $geheim)) {
            header('Content-Type: text/calendar; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Robots-Tag: noindex, nofollow');
            header('Cache-Control: no-store, private');
            $termine = termine_im_zeitraum(strtotime('-31 days'), strtotime('+2 years'), $kalender['id']);
            echo kalenderdatei(array_map(fn (array $termin): array => termin_als_ereignis($termin, true), $termine), einstellung('firmenname') . ': ' . $kalender['name']);
            return true;
        }
    }
    return false;
}
