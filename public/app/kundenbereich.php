<?php
declare(strict_types=1);

/*
 * Kundenbereich auf der Website: Zugänge, Anmeldung mit Code, Kündigungen, Nachrichten und Vorschläge für Kontaktdaten.
 * Ausgabe und Annahme stehen in kundenbereich_website.php. Mit dem Backend hat dieser Zugang nichts zu tun, er hat eigene
 * Tabellen und ein eigenes Cookie. Kündigen geht nur angemeldet. Interne Notizen kommen hier nirgends vor.
 */

const KUNDENBEREICH_COOKIE = 'kundenbereich';
const KUNDENCODE_COOKIE = 'kundencode';
const KUNDENCODE_MINUTEN = 15;
const KUNDENCODE_MAX_VERSUCHE = 5;
/** Codes pro Stunde für eine Adresse und für einen Anschluss. */
const KUNDENCODE_MAX_ADRESSE = 5;
const KUNDENCODE_MAX_ANSCHLUSS = 15;
const KUNDENSITZUNG_STUNDEN = 12;
const KUNDENSITZUNG_TAGE = 30;
const KUNDENNACHRICHT_MAX = 5000;
const KUNDENDATEI_MAX_BYTES = 10 * 1024 * 1024;
const KUNDENNACHRICHTEN_PRO_STUNDE = 10;

const KUENDIGUNG_NAECHSTER = 'Zum nächstmöglichen Zeitpunkt';
const KUENDIGUNG_SPAETER = 'Zu einem späteren Zeitpunkt';
const KUENDIGUNG_GRUND = 'Fristlos aus wichtigem Grund';

/** Kontaktdaten, für die der Kunde Änderungen vorschlagen darf. */
const KUNDENDATEN_AENDERBAR = ['email', 'telefon', 'mobil', 'strasse', 'plz', 'ort', 'land'];

/** Seite, auf der das Design den Kundenbereich anzeigt ('kundenbereich' => true in design/seiten.php), oder null. */
function kundenbereich_seite(): ?array
{
    foreach (seiten() as $schluessel => $seite) {
        if ($seite['kundenbereich'] ?? false) {
            return ['schluessel' => (string) $schluessel] + $seite;
        }
    }
    return null;
}

function kundenbereich_aktiv(): bool
{
    return einstellung('kundenbereich_an') === '1' && kundenbereich_seite() !== null;
}

/** Schlüssel => Name der eingeschalteten Teile. Verträge gehören immer dazu. */
function kundenbereich_teile(): array
{
    $teile = ['vertraege' => 'Verträge', 'rechnungen' => 'Rechnungen', 'termine' => 'Termine', 'dateien' => 'Dateien', 'nachrichten' => 'Nachrichten', 'daten' => 'Kontaktdaten'];
    return array_filter($teile, fn (string $teil): bool => $teil === 'vertraege' || einstellung('kundenbereich_' . $teil) === '1', ARRAY_FILTER_USE_KEY);
}

/** Link für E-Mails. Leer, wenn die Adresse der Website noch nicht feststeht. */
function kundenbereich_link(string $teil = ''): string
{
    $seite = kundenbereich_seite();
    return $seite === null || backend_adresse() === '' ? '' : backend_adresse() . '/' . $seite['adresse'] . ($teil === '' ? '' : '?teil=' . $teil);
}

/* ---------- Zugänge ---------- */

/** Menschen in einer Akte mit E-Mail-Adresse: [Adresse klein geschrieben => Name]. Nur sie können einen Zugang haben. */
function kunde_personen(array $kunde): array
{
    $personen = $kunde['email'] === '' ? [] : [strtolower($kunde['email']) => trim($kunde['vorname'] . ' ' . $kunde['nachname']) ?: kunde_name($kunde)];
    foreach (ansprechpartner($kunde['id']) as $person) {
        $personen += $person['email'] === '' ? [] : [strtolower($person['email']) => $person['name']];
    }
    return $personen;
}

/** Zugänge einer Akte mit 'name' (null: Die Adresse steht nicht mehr in der Akte) und 'gilt'. */
function kundenzugaenge(array $kunde): array
{
    $personen = kunde_personen($kunde);
    return array_map(
        fn (array $zugang): array => ['name' => $personen[$zugang['email']] ?? null, 'gilt' => !$zugang['gesperrt'] && isset($personen[$zugang['email']])] + $zugang,
        abfrage('SELECT * FROM kundenzugaenge WHERE kunde = ? ORDER BY email', [$kunde['id']])->fetchAll()
    );
}

/** Alle Zugänge, mit denen sich diese Adresse anmelden darf. */
function zugaenge_zur_adresse(string $email): array
{
    $treffer = [];
    foreach (abfrage('SELECT kunde FROM kundenzugaenge WHERE email = ? ORDER BY id', [strtolower($email)])->fetchAll(PDO::FETCH_COLUMN) as $nummer) {
        foreach (kundenzugaenge(kunde_laden($nummer)) as $zugang) {
            if ($zugang['gilt'] && $zugang['email'] === strtolower($email)) {
                $treffer[$zugang['id']] = $zugang;
            }
        }
    }
    return $treffer;
}

/** Legt den Zugang an, falls es ihn noch nicht gibt, und verschickt die Einladung. Gibt einen Satz für das Backend zurück. */
function kunde_einladen(array $kunde, string $email): string
{
    if (($problem = mail_domain_fehler($email)) !== null) {
        return 'Der Zugang ist nicht eingerichtet. ' . $problem;
    }
    abfrage('INSERT OR IGNORE INTO kundenzugaenge (kunde, email, erstellt_am) VALUES (?, ?, ?)', [$kunde['id'], $email, time()]);
    $problem = kundenbereich_post(
        $email,
        'Ihr Zugang zum Kundenbereich',
        "wir haben für Sie einen Zugang zu unserem Kundenbereich eingerichtet. Dort finden Sie Ihre Verträge und erreichen uns direkt.\n\nSo melden Sie sich an:\n"
            . kundenbereich_link() . "\n\nGeben Sie dort die E-Mail-Adresse ein, an die diese Nachricht ging. Sie bekommen dann jedes Mal einen neuen Code. Ein Passwort brauchen Sie nicht."
    );
    return $problem === null ? 'Der Zugang ist eingerichtet und die Einladung verschickt.' : 'Der Zugang ist eingerichtet, die Einladung ging aber nicht raus. ' . $problem;
}

/** E-Mail an einen Kunden. Gibt null oder den Grund zurück, warum sie nicht rausging. */
function kundenbereich_post(string $email, string $betreff, string $text, ?array $anhang = null): ?string
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null) {
        return 'Der E-Mail-Versand ist nicht eingerichtet.';
    }
    try {
        mail_senden(['an' => $email] + $einstellungen, $betreff, "Guten Tag,\n\n" . $text . "\n\n" . mail_unterschrift(), einstellung('email'), true, $anhang);
        return null;
    } catch (Throwable $fehler) {
        // Ohne die Adresse, die in der Meldung des Mailservers stehen kann.
        $grund = $fehler instanceof MailFehler ? str_ireplace($email, '(Empfänger)', $fehler->getMessage()) : 'Unbekannter Fehler.';
        fehler_vermerken($fehler instanceof MailFehler ? new MailFehler($grund) : $fehler);
        return $grund;
    }
}

/** Sagt im Haus Bescheid. Ein Fehler wird nur vermerkt, im Backend steht es trotzdem. */
function kundenbereich_melden(string $betreff, string $text): void
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null) {
        return;
    }
    try {
        mail_senden((einstellung('kundenbereich_mail') === '' ? [] : ['an' => einstellung('kundenbereich_mail')]) + $einstellungen, $betreff, $text);
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
    }
}

/* ---------- Anmeldung mit Code ---------- */

function kundencode_hash(string $code, string $browser): string
{
    return hash_hmac('sha256', 'kundencode|' . $code . '|' . $browser, formular_schluessel());
}

/**
 * Merkt einen neuen Code vor. Gibt [Fehlertext oder null, Code oder ''] zurück. Ein leerer Code heißt: Zu dieser Adresse gibt es
 * keinen Zugang. Das darf der Besucher nicht erfahren.
 */
function kundencode_anlegen(string $email, string $token): array
{
    $email = strtolower($email);
    $absender = hash_hmac('sha256', 'kundencode|' . ($_SERVER['REMOTE_ADDR'] ?? ''), formular_schluessel());
    $code = zugaenge_zur_adresse($email) ? sprintf('%06d', random_int(0, 999999)) : '';
    $browser = hash('sha256', $token);
    $erlaubt = transaktion(db(), function () use ($email, $absender, $code, $browser): bool {
        abfrage('DELETE FROM zugangscodes WHERE zeit < ?', [time() - 3600]);
        if (abfrage('SELECT COUNT(*) FROM zugangscodes WHERE email = ?', [$email])->fetchColumn() >= KUNDENCODE_MAX_ADRESSE
            || abfrage('SELECT COUNT(*) FROM zugangscodes WHERE absender = ?', [$absender])->fetchColumn() >= KUNDENCODE_MAX_ANSCHLUSS) {
            return false;
        }
        abfrage(
            'INSERT INTO zugangscodes (email, browser, code, absender, zeit) VALUES (?, ?, ?, ?, ?)',
            [$email, $browser, $code === '' ? '' : kundencode_hash($code, $browser), $absender, time()]
        );
        return true;
    });
    return $erlaubt ? [null, $code] : ['Es wurden zu viele Codes angefordert. Bitte in einer Stunde noch einmal versuchen.', ''];
}

/** Prüft den Code. Er gilt nur in dem Browser, der ihn angefordert hat, und nur einmal. Gibt die E-Mail-Adresse zurück oder null. */
function kundencode_einloesen(string $code, string $token): ?string
{
    $browser = hash('sha256', $token);
    return transaktion(db(), function () use ($code, $browser): ?string {
        $zeile = abfrage('SELECT * FROM zugangscodes WHERE browser = ? ORDER BY id DESC LIMIT 1', [$browser])->fetch();
        if (!$zeile || $zeile['zeit'] < time() - KUNDENCODE_MINUTEN * 60 || $zeile['versuche'] >= KUNDENCODE_MAX_VERSUCHE) {
            return null;
        }
        abfrage('UPDATE zugangscodes SET versuche = versuche + 1 WHERE id = ?', [$zeile['id']]);
        if ($zeile['code'] === '' || !hash_equals($zeile['code'], kundencode_hash($code, $browser))) {
            return null;
        }
        abfrage("UPDATE zugangscodes SET code = '', versuche = ? WHERE id = ?", [KUNDENCODE_MAX_VERSUCHE, $zeile['id']]);
        return $zeile['email'];
    });
}

/* ---------- Sitzung ---------- */

function kundenbereich_cookie(string $name, string $wert, int $bis): void
{
    setcookie($name, $wert, ['expires' => $bis, 'path' => '/', 'secure' => !ist_lokal(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Meldet an. $zugang ist null bei der Ansicht aus dem Backend, sie gilt 30 Minuten. */
function kundensitzung_beginnen(int $kunde, ?int $zugang, bool $merken = false): void
{
    $token = bin2hex(random_bytes(32));
    $dauer = match (true) {
        $zugang === null => 1800,
        $merken => KUNDENSITZUNG_TAGE * 86400,
        default => KUNDENSITZUNG_STUNDEN * 3600,
    };
    abfrage('DELETE FROM kundensitzungen WHERE bis < ?', [time()]);
    abfrage('INSERT INTO kundensitzungen (token, kunde, zugang, bis) VALUES (?, ?, ?, ?)', [hash('sha256', $token), $kunde, $zugang, time() + $dauer]);
    if ($zugang !== null) {
        abfrage('UPDATE kundenzugaenge SET zuletzt = ? WHERE id = ?', [time(), $zugang]);
    }
    kundenbereich_cookie(KUNDENBEREICH_COOKIE, $token, $merken ? time() + $dauer : 0);
}

/**
 * Wer gerade angemeldet ist: ['kunde' => Akte, 'zugang' => Zugang oder null, 'name', 'email', 'token', 'pruefwort'] oder null.
 * Sperren und Änderungen an der Akte wirken sofort. $setzen ist nur für werkzeuge/design-pruefen.php.
 */
function kundensitzung(?array $setzen = null): ?array
{
    static $sitzung = false;
    if ($setzen !== null) {
        return $sitzung = $setzen;
    }
    if ($sitzung !== false) {
        return $sitzung;
    }
    $sitzung = null;
    $cookie = $_COOKIE[KUNDENBEREICH_COOKIE] ?? null;
    if (!is_string($cookie) || !preg_match('/^[0-9a-f]{64}$/D', $cookie) || !kundenbereich_aktiv()) {
        return null;
    }
    $zeile = abfrage('SELECT * FROM kundensitzungen WHERE token = ? AND bis >= ?', [hash('sha256', $cookie), time()])->fetch();
    if (!$zeile) {
        return null;
    }
    $kunde = kunde_laden($zeile['kunde']);
    $zugang = $zeile['zugang'] === null ? null : array_column(kundenzugaenge($kunde), null, 'id')[$zeile['zugang']];
    if ($zugang !== null && !$zugang['gilt']) {
        return null;
    }
    return $sitzung = ['kunde' => $kunde, 'zugang' => $zugang, 'name' => $zugang['name'] ?? kunde_name($kunde), 'email' => $zugang['email'] ?? '', 'token' => $zeile['token'],
        'pruefwort' => hash_hmac('sha256', 'kundenbereich|' . $zeile['token'], formular_schluessel())];
}

/** Tägliche Aufgabe. */
function kundenbereich_aufraeumen(): void
{
    abfrage('DELETE FROM kundensitzungen WHERE bis < ?', [time()]);
    abfrage('DELETE FROM zugangscodes WHERE zeit < ?', [time() - 3600]);
}

/* ---------- Kündigungen ---------- */

/** Verträge, die der Kunde sieht: alle aus seiner Akte. 'kuendigung' ist die offene Kündigung oder null. */
function kundenvertraege(int $kunde): array
{
    $offen = array_column(abfrage("SELECT * FROM kuendigungen WHERE kunde = ? AND ergebnis = '' AND vertrag IS NOT NULL", [$kunde])->fetchAll(), null, 'vertrag');
    return array_column(array_map(fn (array $vertrag): array => ['kuendigung' => $offen[$vertrag['id']] ?? null] + $vertrag, vertraege_laden($kunde)), null, 'id');
}

function offene_kuendigung(int $vertrag): ?array
{
    return abfrage("SELECT * FROM kuendigungen WHERE vertrag = ? AND ergebnis = ''", [$vertrag])->fetch() ?: null;
}

/** Alle Kündigungen, die noch jemand eintragen muss, die älteste zuerst. */
function kuendigungen_offen(): array
{
    return abfrage("SELECT kuendigungen.*, vertraege.titel FROM kuendigungen JOIN vertraege ON vertraege.id = vertrag WHERE ergebnis = '' ORDER BY eingang, kuendigungen.id")->fetchAll();
}

/** Lässt sich dieser Vertrag (aus kundenvertraege()) jetzt online kündigen? */
function vertrag_kuendbar(array $vertrag): bool
{
    return $vertrag['kuendigung'] === null && $vertrag['ende'] === '' && vertrag_zustand($vertrag, date('Y-m-d')) !== 'beendet';
}

/** Endet der Vertrag ohnehin von selbst, bleibt nur die Kündigung aus wichtigem Grund. */
function kuendigungsarten(array $vertrag): array
{
    return $vertrag['danach'] === VERTRAG_ENDET ? [KUENDIGUNG_GRUND] : [KUENDIGUNG_NAECHSTER, KUENDIGUNG_SPAETER, KUENDIGUNG_GRUND];
}

/** Erstes mögliches Vertragsende ab dem gewünschten Tag bei einer Kündigung, die am Tag $eingang da ist. */
function kuendigungsende(array $vertrag, string $eingang, string $wunsch = ''): string
{
    $fruehestens = vertrag_fristen($vertrag, $eingang)['ende'];
    if ($wunsch <= $fruehestens) {
        return $fruehestens;
    }
    if ($vertrag['danach'] === VERTRAG_VERLAENGERT) {
        $monate = $vertrag['mindestlaufzeit'];
        while (($ende = laufzeitende($vertrag['beginn'], $monate)) < $wunsch) {
            $monate += $vertrag['verlaengerung'];
        }
        return $ende;
    }
    return $vertrag['zum_monatsende'] ? date('Y-m-t', strtotime($wunsch)) : $wunsch;
}

/** Prüft Art, Zeitpunkt und Grund. Gibt [Werte, Fehlertexte] zurück. */
function kuendigung_pruefen(array $vertrag, array $eingaben): array
{
    $felder = [
        'art' => ['Wie möchten Sie kündigen?', 'auswahl', 'optionen' => kuendigungsarten($vertrag), 'pflicht' => true],
        'zum' => ['Gewünschter letzter Vertragstag', 'datum'],
        'grund' => ['Grund', 'mehrzeilig', 'max' => 2000],
    ];
    [$werte, $fehler] = felder_pruefen($felder, $eingaben);
    if ($werte['art'] !== KUENDIGUNG_SPAETER) {
        $werte['zum'] = '';
        unset($fehler['zum']);
    } elseif (!isset($fehler['zum'])) {
        if ($werte['zum'] === '') {
            $fehler['zum'] = 'Bitte ein Datum angeben.';
        } elseif ($werte['zum'] < date('Y-m-d') || $werte['zum'] > tage_weiter(date('Y-m-d'), 3650)) {
            $fehler['zum'] = 'Bitte ein Datum in den nächsten zehn Jahren angeben.';
        }
    }
    if ($werte['art'] !== KUENDIGUNG_GRUND) {
        $werte['grund'] = '';
        unset($fehler['grund']);
    } elseif ($werte['grund'] === '' && !isset($fehler['grund'])) {
        $fehler['grund'] = 'Bitte den Grund nennen.';
    }
    return [$werte, $fehler];
}

/** Wortlaut der Kündigung für den Nachweis und die Bestätigung. */
function kuendigung_text(array $sitzung, array $vertrag, array $werte, string $ende, int $zeit): string
{
    $zeilen = [
        'Vertrag' => $vertrag['titel'],
        'Vertragsbeginn' => tag_text($vertrag['beginn']),
        'Name' => kunde_name($sitzung['kunde']),
        'Nummer' => (string) kundennummer($sitzung['kunde']['id']),
        'Eingereicht von' => $sitzung['name'] . ', ' . $sitzung['email'],
        'Eingegangen' => date('d.m.Y, H:i:s', $zeit) . ' Uhr',
        'Art der Kündigung' => $werte['art'],
        'Gewünschter letzter Vertragstag' => tag_text($werte['zum']),
        'Berechneter letzter Vertragstag' => tag_text($ende),
        'Grund' => $werte['grund'],
    ];
    $text = "Hiermit kündige ich den folgenden Vertrag.\n";
    foreach (array_filter($zeilen, fn (string $wert): bool => $wert !== '') as $name => $wert) {
        $text .= "\n$name: $wert";
    }
    return $text;
}

/** Speichert die Kündigung. Gibt ihre Nummer zurück oder null, wenn der Vertrag inzwischen gekündigt ist. */
function kuendigung_einreichen(array $sitzung, int $vertrag, array $werte): ?int
{
    return transaktion(db(), function () use ($sitzung, $vertrag, $werte): ?int {
        $eintrag = kundenvertraege($sitzung['kunde']['id'])[$vertrag] ?? null;
        if ($eintrag === null || !vertrag_kuendbar($eintrag)) {
            return null;
        }
        $zeit = time();
        $ende = $werte['art'] === KUENDIGUNG_GRUND ? '' : kuendigungsende($eintrag, date('Y-m-d', $zeit), $werte['zum']);
        abfrage(
            'INSERT INTO kuendigungen (kunde, vertrag, text, email, ende, eingang) VALUES (?, ?, ?, ?, ?, ?)',
            [$sitzung['kunde']['id'], $vertrag, kuendigung_text($sitzung, $eintrag, $werte, $ende, $zeit), $sitzung['email'], $ende, $zeit]
        );
        return (int) db()->lastInsertId();
    });
}

/** Eingangsbestätigung an den Kunden und Nachricht ans Haus. */
function kuendigung_melden(int $id): void
{
    $kuendigung = abfrage('SELECT * FROM kuendigungen WHERE id = ?', [$id])->fetch();
    $problem = kundenbereich_post(
        $kuendigung['email'],
        'Eingang Ihrer Kündigung',
        'Ihre Kündigung ist am ' . date('d.m.Y \u\m H:i:s', $kuendigung['eingang']) . " Uhr bei uns eingegangen. Das ist ihr Inhalt:\n\n" . $kuendigung['text']
    );
    if ($problem !== null) {
        abfrage('UPDATE kuendigungen SET mail_fehler = ? WHERE id = ?', [$problem, $id]);
    }
    kundenbereich_melden(
        'Kündigung von ' . kunde_name(kunde_laden($kuendigung['kunde'])),
        "Im Kundenbereich ist eine Kündigung eingegangen:\n\n" . $kuendigung['text'] . "\n\n"
            . ($problem === null ? '' : "Die Eingangsbestätigung ging nicht raus: $problem\n\n")
            . "Im Backend ansehen:\n" . backend_adresse() . '/admin/vertrag.php?id=' . $kuendigung['vertrag'] . "\n"
    );
}

/* ---------- Nachrichten und Kontaktdaten ---------- */

/** Der ganze Austausch zu einer Akte, das Neueste zuerst. */
function kundennachrichten(int $kunde): array
{
    return abfrage('SELECT * FROM kundennachrichten WHERE kunde = ? ORDER BY id DESC', [$kunde])->fetchAll();
}

function kundennachricht_speichern(int $kunde, bool $vom_kunden, string $wer, string $text, string $datei = ''): void
{
    abfrage(
        'INSERT INTO kundennachrichten (kunde, vom_kunden, wer, text, datei, zeit) VALUES (?, ?, ?, ?, ?, ?)',
        [$kunde, (int) $vom_kunden, $wer, $text, $datei, time()]
    );
}

/** Antwort aus dem Backend. In der E-Mail steht nur, dass es etwas Neues gibt. Gibt einen Satz für das Backend zurück. */
function kunde_antworten(array $kunde, string $wer, string $text, string $datei = ''): string
{
    kundennachricht_speichern($kunde['id'], false, $wer, $text, $datei);
    $zugaenge = array_filter(kundenzugaenge($kunde), fn (array $zugang): bool => $zugang['gilt']);
    if (!$zugaenge) {
        return 'Die Nachricht ist gespeichert. Einen gültigen Zugang gibt es zurzeit nicht, deshalb kann sie noch niemand lesen.';
    }
    $probleme = [];
    foreach ($zugaenge as $zugang) {
        $probleme[] = kundenbereich_post($zugang['email'], 'Neue Nachricht im Kundenbereich', "in unserem Kundenbereich gibt es eine neue Nachricht für Sie:\n" . kundenbereich_link('nachrichten'));
    }
    $problem = array_values(array_filter($probleme))[0] ?? null;
    return $problem === null ? 'Die Nachricht ist verschickt.' : 'Die Nachricht steht im Kundenbereich, der Hinweis per E-Mail ging aber nicht raus. ' . $problem;
}

function kundenaenderung(int $kunde): ?array
{
    $zeile = abfrage('SELECT * FROM kundenaenderungen WHERE kunde = ?', [$kunde])->fetch();
    return $zeile ? ['werte' => json_decode($zeile['werte'], true, 4, JSON_THROW_ON_ERROR)] + $zeile : null;
}

/** Akten, in denen etwas aus dem Kundenbereich wartet: [Nummer der Akte => ['nachrichten' => Anzahl, 'daten' => bool]]. */
function kundenbereich_offen(): array
{
    $offen = [];
    foreach (abfrage('SELECT kunde, COUNT(*) AS anzahl FROM kundennachrichten WHERE vom_kunden = 1 AND gelesen = 0 GROUP BY kunde') as $zeile) {
        $offen[$zeile['kunde']] = ['nachrichten' => $zeile['anzahl'], 'daten' => false];
    }
    foreach (abfrage('SELECT kunde FROM kundenaenderungen')->fetchAll(PDO::FETCH_COLUMN) as $kunde) {
        $offen[$kunde] = ['daten' => true] + ($offen[$kunde] ?? ['nachrichten' => 0]);
    }
    return $offen;
}

/** Steht zu dieser Akte etwas aus dem Kundenbereich gespeichert, außer Kündigungen? */
function kundenbereich_benutzt(int $kunde): bool
{
    return (bool) abfrage(
        'SELECT EXISTS (SELECT 1 FROM kundenzugaenge WHERE kunde = :k) OR EXISTS (SELECT 1 FROM kundennachrichten WHERE kunde = :k) OR EXISTS (SELECT 1 FROM kundenaenderungen WHERE kunde = :k)',
        ['k' => $kunde]
    )->fetchColumn();
}

/** Übernimmt einen Vorschlag in die Akte. Meldet sich der Kunde mit der alten Adresse an, gilt sein Zugang danach für die neue. */
function kontaktdaten_uebernehmen(array $kunde, array $werte): void
{
    transaktion(db(), function () use ($kunde, $werte): void {
        kunde_speichern($kunde['id'], array_intersect_key($werte, array_flip(KUNDENDATEN_AENDERBAR)));
        if (($werte['email'] ?? '') !== '') {
            abfrage('UPDATE OR IGNORE kundenzugaenge SET email = ? WHERE kunde = ? AND email = ?', [strtolower($werte['email']), $kunde['id'], strtolower($kunde['email'])]);
        }
        abfrage('DELETE FROM kundenaenderungen WHERE kunde = ?', [$kunde['id']]);
    });
}
