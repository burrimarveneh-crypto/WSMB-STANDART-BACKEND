<?php
declare(strict_types=1);

const SPEICHER_KNAPP = 200 * 1024 * 1024;

/** Größenangabe aus der php.ini in Bytes, z. B. „128M“. -1 heißt unbegrenzt. */
function ini_bytes(string $name): int
{
    return (int) ini_parse_quantity((string) ini_get($name) ?: '0');
}

function groesse(float $bytes): string
{
    [$teiler, $einheit] = $bytes >= 1024 ** 3 ? [1024 ** 3, 'GB'] : [1024 ** 2, 'MB'];
    return number_format($bytes / $teiler, 1, ',', '.') . ' ' . $einheit;
}

/** Größe aller Dateien im Datenordner. */
function belegter_speicher(): int
{
    $bytes = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(daten_pfad(), FilesystemIterator::SKIP_DOTS)) as $datei) {
        $bytes += $datei->isFile() ? $datei->getSize() : 0;
    }
    return $bytes;
}

/** Alle TXT-Einträge zu einem Namen im DNS oder null, wenn die Abfrage nicht geklappt hat. Beim Testen stehen sie in der Datei aus WSMB_DNS. */
function dns_texte(string $name): ?array
{
    $test = ist_lokal() || PHP_SAPI === 'cli' ? getenv('WSMB_DNS') : false;
    if (is_string($test) && is_file($test)) {
        $eintraege = json_decode((string) file_get_contents($test), true, 4, JSON_THROW_ON_ERROR);
        return array_key_exists($name, $eintraege) ? $eintraege[$name] : [];
    }
    // Der Punkt am Ende: Sonst hängen manche Server ihre eigene Domain an.
    $antwort = @dns_get_record($name . '.', DNS_TXT);
    return $antwort === false ? null : array_column($antwort, 'txt');
}

/** Ob andere Anbieter E-Mails von dieser Domain trauen. DKIM lässt sich nicht prüfen, sein Name ist bei jedem Anbieter anders. */
function absender_pruefen(string $domain): array
{
    $mit = fn (?array $texte, string $anfang): ?array => $texte === null ? null : array_filter($texte, fn (string $text): bool => stripos($text, $anfang) === 0);
    $spf = $mit(dns_texte($domain), 'v=spf1');
    // Fehlt DMARC bei einer Unterdomain, gilt der Eintrag der Domain darüber.
    $name = $domain;
    do {
        $dmarc = $mit(dns_texte('_dmarc.' . $name), 'v=DMARC1');
        $name = substr($name, (int) strpos($name, '.') + 1);
    } while ($dmarc === [] && str_contains($name, '.'));
    $unklar = 'Ließ sich gerade nicht abfragen. Lade die Seite später noch einmal.';
    $wo = ' Eintragen lässt sich das beim Hosting in den E-Mail-Einstellungen der Domain, dort auch DKIM.';
    return [
        [$spf !== null && count($spf) === 1, 'Absender: SPF', match (true) {
            $spf === null => $unklar,
            count($spf) === 1 => 'Für ' . $domain . ' eingetragen. Ob DKIM aktiv ist, siehst du nur beim Hosting.',
            $spf === [] => 'Fehlt für ' . $domain . '. E-Mails an Kunden landen leicht im Spam-Ordner.' . $wo,
            default => 'Für ' . $domain . ' mehrfach eingetragen, erlaubt ist nur ein Eintrag. So gilt keiner davon.',
        }],
        [(bool) $dmarc, 'Absender: DMARC', match (true) {
            $dmarc === null => $unklar,
            $dmarc === [] => 'Fehlt für ' . $domain . '. E-Mails an Kunden landen leicht im Spam-Ordner.' . $wo,
            default => 'Für ' . $domain . ' eingetragen.',
        }],
    ];
}

/** Ob die Website verschlüsselt läuft und http:// dorthin umleitet. Ohne HTTPS gelten die Cookies nicht, und niemand kann sich anmelden. */
function https_pruefen(string $host): array
{
    try {
        // robots.txt ist klein und zählt nicht als Besuch.
        [$offen, , $kopf] = adresse_abrufen('http://' . $host . '/robots.txt', sekunden: 3);
        [$sicher] = adresse_abrufen('https://' . $host . '/robots.txt', sekunden: 3);
    } catch (UpdateFehler) {
        $offen = $sicher = 0;
        $kopf = [];
    }
    $umgeleitet = in_array($offen, [301, 302, 307, 308], true) && preg_grep('~^Location:\s*https://~i', $kopf);
    $wo = ' Schalte beim Hosting unter „SSL“ das Zertifikat und „HTTPS erzwingen“ ein.';
    return [$sicher !== 0 && ($umgeleitet || $offen === 0), 'Verschlüsselung (HTTPS)', match (true) {
        $sicher === 0 && $offen === 0 => 'Ließ sich nicht prüfen, weil der Server die eigene Website nicht aufrufen kann. Öffne sie selbst mit http:// am Anfang: Im Browser muss danach https:// stehen.',
        $sicher === 0 => 'https://' . $host . ' ist nicht erreichbar, oder das Zertifikat ist ungültig.' . $wo,
        $umgeleitet => 'Aktiv. Wer http:// aufruft, kommt von selbst auf die verschlüsselte Website.',
        $offen === 0 => 'Aktiv. Unverschlüsselt antwortet die Website nicht.',
        default => 'Wer http:// aufruft, bleibt auf der unverschlüsselten Website. Dort können andere mitlesen, und die Anmeldung klappt nicht.' . $wo,
    }];
}

/** Alle Prüfungen: [in Ordnung, Name, Erklärung]. PHP-Version und Sicherungen haben auf der Seite eigene Karten. */
function system_pruefen(): array
{
    $punkte = [];
    foreach (PHP_ERWEITERUNGEN as $name => $wofuer) {
        $da = extension_loaded($name);
        $punkte[] = [$da, 'Erweiterung ' . $name, $da ? $wofuer : 'Fehlt. Ohne sie geht nicht: ' . $wofuer . '. Einschalten in der Verwaltung des Hostings.'];
    }
    // Auf dem eigenen PC gibt es kein HTTPS.
    if (!ist_lokal()) {
        $punkte[] = https_pruefen(aktueller_host());
    }
    $schreibbar = is_writable(daten_pfad());
    $punkte[] = [$schreibbar, 'Datenordner', $schreibbar ? 'Beschreibbar, belegt sind ' . groesse(belegter_speicher()) . '.' : 'Nicht beschreibbar. Neue Inhalte lassen sich nicht speichern.'];
    // Manche Anbieter sperren diese Abfrage. Der Wert gilt für den ganzen Server, nicht für den eigenen Tarif.
    $frei = function_exists('disk_free_space') ? @disk_free_space(daten_pfad()) : false;
    if ($frei !== false) {
        $punkte[] = [$frei >= SPEICHER_KNAPP, 'Freier Speicherplatz', groesse($frei) . ' auf dem Server. Wie viel dein Tarif erlaubt, steht im Hosting.'];
    }
    $antwort = abfrage('PRAGMA quick_check')->fetchColumn();
    $punkte[] = [$antwort === 'ok', 'Datenbank', $antwort === 'ok' ? 'Ohne Fehler.' : 'Beschädigt. Spiele am besten die letzte Sicherung zurück.'];
    if (buchhaltung_da()) {
        $antwort = buch_abfrage('PRAGMA quick_check')->fetchColumn();
        $probleme = buchpruefung_stand()['probleme'] ?? [];
        $punkte[] = [$antwort === 'ok' && !$probleme, 'Buchhaltung', match (true) {
            $antwort !== 'ok' => 'Die Datenbank ist beschädigt. Spiele unter „Buchhaltung“, „Einrichtung“ die letzte Sicherung der Buchhaltung zurück.',
            $probleme !== [] => implode(' ', $probleme),
            default => 'Ohne Fehler, alle Prüfsummen stimmen.',
        }];
    }
    $fehlt = fehlende_dateien();
    $punkte[] = [!$fehlt, 'Bilder, Dateien und Belege', $fehlt
        ? 'Im Speicher fehlt oder ist beschädigt: ' . implode(', ', array_slice($fehlt, 0, 10)) . (count($fehlt) > 10 ? ' und ' . count($fehlt) - 10 . ' weitere' : '') . '. Hole sie aus einer älteren ZIP-Sicherung oder lade sie neu hoch.'
        : 'Alle sind im Speicher vorhanden.'];
    $grenzen = array_filter([ini_bytes('upload_max_filesize'), ini_bytes('post_max_size')], fn (int $wert): bool => $wert > 0);
    $grenze = $grenzen ? min($grenzen) : BILD_MAX_BYTES;
    $punkte[] = [$grenze >= BILD_MAX_BYTES, 'Hochladen', $grenze >= BILD_MAX_BYTES ? 'Bilder bis 15 MB sind möglich.'
        : 'Der Server erlaubt nur ' . groesse($grenze) . '. Erhöhe upload_max_filesize und post_max_size im Hosting auf mindestens 16 MB.'];
    $postfach = mail_einstellungen();
    $mail = $postfach !== null;
    $punkte[] = [$mail, 'E-Mail-Versand', $mail ? 'Eingerichtet.' : 'Nicht eingerichtet. Neue Anfragen werden nicht per E-Mail gemeldet.'];
    // Auf dem eigenen PC ohne Bedeutung. Manche Anbieter sperren die Abfrage.
    if ($mail && function_exists('dns_get_record') && (!ist_lokal() || getenv('WSMB_DNS'))) {
        array_push($punkte, ...absender_pruefen(strtolower(substr((string) strrchr($postfach['benutzer'], '@'), 1))));
    }
    return $punkte;
}
