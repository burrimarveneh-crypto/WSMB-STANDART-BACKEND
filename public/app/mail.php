<?php
declare(strict_types=1);

/*
 * E-Mail-Versand über ein eigenes Postfach (SMTP). Die Zugangsdaten liegen in daten/mailversand.json,
 * also außerhalb des öffentlichen Ordners, und sind nicht Teil der Datensicherung.
 */

/** Der Text ist für Menschen gedacht und wird im Backend angezeigt. */
final class MailFehler extends RuntimeException
{
}

const MAIL_EMPFAENGER_MAX = 5;

/** Einzelne Adressen aus 'an'. Dort stehen mehrere durch Komma getrennt. */
function mail_empfaenger(string $an): array
{
    return array_values(array_unique(preg_split('/[\s,;]+/', $an, flags: PREG_SPLIT_NO_EMPTY)));
}

/**
 * Kann es dieses Postfach geben? Fragt im DNS nach, ob die Domain E-Mails annimmt. Gibt null oder einen Fehlertext zurück.
 * Ob es das Postfach selbst gibt, zeigt erst eine E-Mail dorthin. Klappt die Abfrage nicht, gilt die Adresse.
 * Zum Testen: WSMB_MX=aus oder eine Liste der Domains, die es gibt.
 */
function mail_domain_fehler(string $email): ?string
{
    $domain = strtolower(substr((string) strrchr($email, '@'), 1));
    $test = ist_lokal() || PHP_SAPI === 'cli' ? getenv('WSMB_MX') : false;
    if ($test === 'aus') {
        return null;
    }
    if (is_string($test) && $test !== '') {
        $da = in_array($domain, explode(',', $test), true);
    } elseif (!function_exists('dns_get_record')) {
        return null;
    } else {
        // Der Punkt am Ende: Sonst hängen manche Server ihre eigene Domain an.
        $server = @dns_get_record($domain . '.', DNS_MX);
        if ($server === []) {
            // Ohne eigenen Eintrag nimmt der Server der Domain selbst die E-Mails an.
            $server = @dns_get_record($domain . '.', DNS_A) ?: @dns_get_record($domain . '.', DNS_AAAA);
        }
        if ($server === false) {
            return null;
        }
        // Ein einzelner Punkt heißt: Diese Domain nimmt keine E-Mails an.
        $da = (bool) array_filter($server, fn (array $eintrag): bool => !in_array($eintrag['target'] ?? 'da', ['', '.'], true));
    }
    return $da ? null : 'An „' . $domain . '“ lassen sich keine E-Mails schicken. Bitte auf Tippfehler prüfen.';
}

/** Prüft nach felder_pruefen() die Domains in allen Feldern für E-Mail-Adressen. Gibt die Fehlertexte ergänzt zurück. */
function mail_domains_pruefen(array $felder, array $werte, array $fehler): array
{
    foreach ($felder as $schluessel => $feld) {
        if ($feld[1] === 'email' && !isset($fehler[$schluessel]) && $werte[$schluessel] !== '' && ($problem = mail_domain_fehler($werte[$schluessel])) !== null) {
            $fehler[$schluessel] = $problem;
        }
    }
    return $fehler;
}

/** ['an', 'server', 'port', 'benutzer', 'passwort'] oder null, wenn der Versand nicht eingerichtet ist. */
function mail_einstellungen(): ?array
{
    $datei = daten_pfad('mailversand.json');
    return is_file($datei) ? json_decode((string) file_get_contents($datei), true, 4, JSON_THROW_ON_ERROR) : null;
}

function mail_einstellungen_speichern(?array $werte): void
{
    $datei = daten_pfad('mailversand.json');
    if ($werte === null) {
        if (is_file($datei)) {
            unlink($datei);
        }
        return;
    }
    // Erst vollständig schreiben, dann austauschen.
    $neu = $datei . '.neu';
    touch($neu);
    chmod($neu, 0600);
    if (file_put_contents($neu, json_encode($werte, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)) === false || !rename($neu, $datei)) {
        throw new RuntimeException('Zugangsdaten für E-Mails können nicht gespeichert werden.');
    }
}

/** Firmenname, Telefon und E-Mail aus den Firmendaten, für das Ende von E-Mails an Besucher. */
function mail_unterschrift(): string
{
    return implode("\n", array_filter([
        einstellung('firmenname'),
        einstellung('telefon') === '' ? '' : 'Telefon: ' . einstellung('telefon'),
        einstellung('email') === '' ? '' : 'E-Mail: ' . einstellung('email'),
    ])) . "\n";
}

/** $automatisch kennzeichnet eine automatische Antwort, damit Abwesenheitsnotizen nicht zurückschreiben. $anhang: ['name', 'typ', 'inhalt'] oder eine Liste davon. */
function mail_senden(array $einstellungen, string $betreff, string $text, string $antwort_an = '', bool $automatisch = false, ?array $anhang = null): void
{
    $kopf = fn (string $wert): string => mb_encode_mimeheader((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $wert), 'UTF-8', 'B', "\r\n");
    $domain = substr((string) strrchr($einstellungen['benutzer'], '@'), 1);
    $zeilen = [
        'Date: ' . date('r'),
        'From: ' . $kopf(einstellung('firmenname')) . ' <' . $einstellungen['benutzer'] . '>',
        'To: <' . implode(">,\r\n <", mail_empfaenger($einstellungen['an'])) . '>',
        'Subject: ' . $kopf($betreff),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
    ];
    if ($antwort_an !== '' && filter_var($antwort_an, FILTER_VALIDATE_EMAIL)) {
        $zeilen[] = 'Reply-To: <' . $antwort_an . '>';
    }
    if ($automatisch) {
        $zeilen[] = 'Auto-Submitted: auto-replied';
    }
    $teil = fn (string $typ, string $inhalt, string $zusatz = ''): string => "Content-Type: $typ\r\nContent-Transfer-Encoding: base64\r\n$zusatz\r\n" . chunk_split(base64_encode($inhalt));
    $koerper = $teil('text/plain; charset=UTF-8', $text);
    if ($anhang !== null) {
        $grenze = 'teil-' . bin2hex(random_bytes(12));
        $koerper = "Content-Type: multipart/mixed; boundary=\"$grenze\"\r\n\r\n--$grenze\r\n$koerper--$grenze\r\n"
            . implode("--$grenze\r\n", array_map(fn (array $datei): string => $teil($datei['typ'], $datei['inhalt'], 'Content-Disposition: attachment; filename="' . $datei['name'] . "\"\r\n"), isset($anhang['name']) ? [$anhang] : $anhang)) . "--$grenze--\r\n";
    }
    smtp_uebergeben($einstellungen, $domain, implode("\r\n", $zeilen) . "\r\n" . $koerper);
}

/**
 * Übergibt eine fertige Nachricht an den Mailserver. Das Passwort geht nur über eine verschlüsselte Verbindung.
 * Lehnt der Server einzelne Empfänger ab, bekommen die anderen die Nachricht trotzdem. Der Fehler kommt danach.
 */
function smtp_uebergeben(array $e, string $domain, string $nachricht): void
{
    // Ein Testserver auf dem eigenen PC darf ohne Verschlüsselung laufen.
    $test = ist_lokal() && $e['server'] === '127.0.0.1';
    if (!$test && !extension_loaded('openssl')) {
        throw new MailFehler('Auf diesem Server fehlt die PHP-Erweiterung openssl.');
    }
    $sofort = !$test && (int) $e['port'] === 465;
    $verbindung = @stream_socket_client(
        ($sofort ? 'ssl://' : 'tcp://') . $e['server'] . ':' . (int) $e['port'],
        $nummer,
        $grund,
        10,
        STREAM_CLIENT_CONNECT,
        stream_context_create(['ssl' => ['peer_name' => $e['server']]])
    );
    if (!$verbindung) {
        throw new MailFehler('Der Mailserver ist nicht erreichbar. Bitte Server und Port prüfen.');
    }
    stream_set_timeout($verbindung, 10);

    $befehl = function (?string $zeile, int $erwartet, string $fehlertext) use ($verbindung): void {
        if ($zeile !== null) {
            fwrite($verbindung, $zeile . "\r\n");
        }
        do {
            $antwort = fgets($verbindung, 1024);
        } while (is_string($antwort) && ($antwort[3] ?? '') === '-');
        if (!is_string($antwort) || (int) $antwort !== $erwartet) {
            throw new MailFehler($fehlertext . (is_string($antwort) ? ' (Antwort: ' . mb_scrub(trim($antwort)) . ')' : ' (keine Antwort)'));
        }
    };
    try {
        $unerwartet = 'Der Mailserver hat unerwartet geantwortet.';
        $befehl(null, 220, $unerwartet);
        $befehl('EHLO ' . $domain, 250, $unerwartet);
        if (!$sofort && !$test) {
            $befehl('STARTTLS', 220, 'Der Mailserver bietet keine Verschlüsselung an.');
            if (!@stream_socket_enable_crypto($verbindung, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new MailFehler('Die verschlüsselte Verbindung zum Mailserver ist fehlgeschlagen.');
            }
            $befehl('EHLO ' . $domain, 250, $unerwartet);
        }
        $anmeldung = 'Die Anmeldung am Mailserver ist fehlgeschlagen. Bitte E-Mail-Adresse und Passwort des Postfachs prüfen.';
        $befehl('AUTH LOGIN', 334, $anmeldung);
        $befehl(base64_encode($e['benutzer']), 334, $anmeldung);
        $befehl(base64_encode($e['passwort']), 235, $anmeldung);
        $befehl('MAIL FROM:<' . $e['benutzer'] . '>', 250, 'Der Mailserver lehnt den Absender ab.');
        $empfaenger = mail_empfaenger($e['an']);
        $abgelehnt = [];
        foreach ($empfaenger as $adresse) {
            try {
                $befehl('RCPT TO:<' . $adresse . '>', 250, 'Der Mailserver lehnt den Empfänger ab: ' . $adresse);
            } catch (MailFehler $problem) {
                $abgelehnt[] = $problem->getMessage();
            }
        }
        if (count($abgelehnt) === count($empfaenger)) {
            throw new MailFehler(implode(' ', $abgelehnt) ?: 'Es ist kein Empfänger angegeben.');
        }
        $befehl('DATA', 354, $unerwartet);
        $befehl($nachricht . '.', 250, 'Der Mailserver hat die Nachricht nicht angenommen.');
        fwrite($verbindung, "QUIT\r\n");
        if ($abgelehnt) {
            throw new MailFehler(implode(' ', $abgelehnt));
        }
    } finally {
        fclose($verbindung);
    }
}
