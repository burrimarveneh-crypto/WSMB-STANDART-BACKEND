<?php
declare(strict_types=1);

const EINLADUNG_STUNDEN = 48;
const PASSWORT_LINK_STUNDEN = 1;
const PASSWORT_LINK_MAX = 3;

/** Erstellt einen neuen Zugangslink. Ein früherer Link wird damit ungültig. */
function zugangslink_erstellen(int $id, int $stunden = EINLADUNG_STUNDEN): string
{
    $token = bin2hex(random_bytes(32));
    abfrage(
        'UPDATE benutzer SET einladung_hash = ?, einladung_bis = ? WHERE id = ?',
        [hash('sha256', $token), time() + $stunden * 3600, $id]
    );
    return '/admin/einladung.php?token=' . $token;
}

/**
 * Neuer Zugangslink für die Anzeige. Ist der E-Mail-Versand eingerichtet, geht er auch direkt an die Person.
 * 'mail': true (verschickt), null (nicht eingerichtet) oder ein Fehlertext.
 */
function zugangslink_ausgeben(int $id, string $name, string $email, bool $neu): array
{
    $link = zugangslink_erstellen($id);
    $adresse = basis_adresse() . $link;
    $text = 'Hallo ' . $name . ",\n\n" . ($neu
        ? 'für dich gibt es jetzt einen Zugang zur Verwaltung der Website „' . einstellung('firmenname') . '“. Lege hier dein Passwort fest:'
        : 'hier kannst du ein neues Passwort für die Verwaltung der Website „' . einstellung('firmenname') . '“ festlegen:')
        . "\n" . $adresse . '&nachweis=' . email_nachweis(substr($link, -64), $email) . "\n\nDer Link gilt " . EINLADUNG_STUNDEN . " Stunden und funktioniert einmal.\n";
    return ['name' => $name, 'email' => $email, 'adresse' => $adresse, 'mail' => mail_an($email, $neu ? 'Dein Zugang zur Website' : 'Neues Passwort festlegen', $text)];
}

/** Schickt eine E-Mail aus dem Backend. Gibt true, null (Versand nicht eingerichtet) oder einen Fehlertext zurück. */
function mail_an(string $email, string $betreff, string $text): true|null|string
{
    try {
        $einstellungen = mail_einstellungen();
        if ($einstellungen === null) {
            return null;
        }
        mail_senden(['an' => $email] + $einstellungen, $betreff, $text);
        return true;
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
        return $fehler instanceof MailFehler ? $fehler->getMessage() : 'Unbekannter Fehler.';
    }
}

/** „Passwort vergessen“: Der Link ersetzt nur das Passwort. Ein eingerichteter zweiter Faktor wird weiterhin verlangt. */
function passwort_link_schicken(string $email): void
{
    $konto = abfrage('SELECT * FROM benutzer WHERE email = ? AND aktiv = 1', [$email])->fetch();
    $anzahl = abfrage('SELECT COUNT(*) FROM anmeldeversuche WHERE email = ?', ['vergessen:' . $email])->fetchColumn();
    // Niemand soll ein fremdes Postfach mit E-Mails füllen können.
    if (!$konto || $anzahl > PASSWORT_LINK_MAX) {
        return;
    }
    // Nie die Adresse aus dem Aufruf nehmen: Damit ließe sich ein Link auf eine fremde Website unterschieben.
    $link = zugangslink_erstellen($konto['id'], PASSWORT_LINK_STUNDEN);
    $adresse = backend_adresse() . $link . '&nachweis=' . email_nachweis(substr($link, -64), $konto['email']);
    $ergebnis = mail_an(
        $email,
        'Neues Passwort festlegen',
        'Hallo ' . $konto['name'] . ",\n\nüber diesen Link legst du ein neues Passwort für die Verwaltung der Website fest:\n" . $adresse
        . "\n\nEr gilt eine Stunde und funktioniert einmal. Du hast das nicht angefordert? Dann ignoriere diese E-Mail, dein Passwort bleibt unverändert.\n"
    );
    protokollieren('Neues Passwort angefordert', $ergebnis === true ? 'Link verschickt' : 'E-Mail fehlgeschlagen: ' . $ergebnis, $email);
}

function einladung_finden(string $token): ?array
{
    return abfrage(
        'SELECT * FROM benutzer WHERE einladung_hash = ? AND einladung_bis > ? AND aktiv = 1',
        [hash('sha256', $token), time()]
    )->fetch() ?: null;
}

/** Administratoren vergeben alle Arten, Kundenadmins laden nur Mitarbeiter ein. */
function erlaubte_kontoarten(): array
{
    return ist_admin() ? array_keys(KONTOARTEN) : ['mitarbeiter'];
}

/** Eigene Konten ändert man unter „Mein Konto“. Kundenadmins ändern nur Mitarbeiter. */
function darf_konto_aendern(array $konto): bool
{
    return $konto['id'] !== benutzer()['id'] && (ist_admin() || (leitet_team() && kontoart($konto) === 'mitarbeiter'));
}

/** Prüft Name und E-Mail. Gibt einen Fehlertext oder null zurück. */
function benutzerdaten_fehler(string $name, string $email, int $eigene_id = 0): ?string
{
    return match (true) {
        $name === '' || mb_strlen($name) > 100 => 'Bitte einen Namen eingeben.',
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 200 => 'Bitte eine gültige E-Mail-Adresse eingeben.',
        (bool) abfrage('SELECT 1 FROM benutzer WHERE email = ? AND id <> ?', [$email, $eigene_id])->fetchColumn()
            => 'Zu dieser E-Mail gibt es schon ein Konto.',
        // Eine Adresse, die schon eingetragen ist, nicht noch einmal nachschlagen.
        (bool) abfrage('SELECT 1 FROM benutzer WHERE email = ? AND id = ?', [$email, $eigene_id])->fetchColumn() => null,
        default => mail_domain_fehler($email),
    };
}

/**
 * Ändert ein fremdes Konto. Wer handelt und wer geändert wird, prüft dieselbe
 * Transaktion noch einmal: So bleibt immer mindestens ein Administrator übrig,
 * auch wenn sich zwei gleichzeitig gegenseitig entfernen wollen.
 */
function fremdes_konto_aendern(array $handelnder, int $id, callable $arbeit): void
{
    transaktion(db(), function () use ($handelnder, $id, $arbeit): void {
        $berechtigt = abfrage(
            'SELECT 1 FROM benutzer WHERE id = ? AND rolle = ? AND leitet_team = ? AND aktiv = 1 AND sitzungsversion = ?',
            [$handelnder['id'], $handelnder['rolle'], $handelnder['leitet_team'], $handelnder['sitzungsversion']]
        )->fetchColumn();
        $ziel = abfrage('SELECT * FROM benutzer WHERE id = ?', [$id])->fetch();
        if (!$berechtigt || !$ziel || !darf_konto_aendern($ziel)) {
            throw new RuntimeException('Diese Kontoänderung ist nicht erlaubt.');
        }
        $arbeit();
    });
}

/** Legt ein Konto ohne Passwort an und merkt sich den Zugangslink für die nächste Seite. */
function benutzer_einladen(string $name, string $email, string $art, array $rechte): void
{
    if (!in_array($art, erlaubte_kontoarten(), true)) {
        throw new RuntimeException('Diese Kontoart ist nicht erlaubt.');
    }
    abfrage(
        "INSERT INTO benutzer (email, name, passwort_hash, erstellt_am, rolle, leitet_team, rechte, sitzungsversion) VALUES (?, ?, '', ?, ?, ?, ?, ?)",
        // Zufälliger Startwert, weil SQLite Nummern gelöschter Konten neu vergibt: Alte Sitzungen passen so nie.
        [$email, $name, time(), ...konto_werte($art, $rechte), random_int(1000000, 1000000000000)]
    );
    $_SESSION['zugangslink'] = zugangslink_ausgeben((int) db()->lastInsertId(), $name, $email, true);
    protokollieren('Benutzer eingeladen', $email . ' als ' . konto_beschreibung($art, $rechte));
}

/** Eine Kontoart, wie sie in der Datenbank steht: rolle, leitet_team, rechte. Nur Mitarbeiter haben eigene Rechte. */
function konto_werte(string $art, array $rechte): array
{
    return [$art === 'admin' ? 'admin' : 'redakteur', (int) ($art === 'kundenadmin'), $art === 'mitarbeiter' ? implode(',', $rechte) : ''];
}

function konto_beschreibung(string $art, array $rechte): string
{
    return KONTOARTEN[$art][0] . ($art === 'mitarbeiter' ? ' (' . bereichsnamen($rechte) . ')' : '');
}

/** Kontoart und Rechte in einem Formular. Kundenadmins sehen nur die Rechte, weil sie nur Mitarbeiter anlegen. */
function kontoart_auswahl(string $aktuell, array $rechte): void
{
    if (count(erlaubte_kontoarten()) > 1) {
        echo '<fieldset class="feld auswahl"><legend>Art des Kontos</legend>';
        foreach (KONTOARTEN as $art => [$name, $text]) {
            echo '<label><input type="radio" name="art" value="' . $art . '"' . ($art === $aktuell ? ' checked' : '') . '>'
                . '<span><strong>' . e($name) . '</strong><br>' . e($text) . '</span></label>';
        }
        echo '</fieldset>';
    }
    $frei = kundenfreigabe();
    echo '<div class="nur-mitarbeiter">';
    if ($frei) {
        bereichsauswahl('Das darf die Person sehen und bearbeiten:', $frei, $rechte);
    } else {
        echo '<p>Zurzeit ist kein Bereich freigegeben.</p>';
    }
    echo '</div>';
}

function bereichsauswahl(string $titel, array $bereiche, array $gewaehlt): void
{
    $allgemein = array_keys(ERLAUBNISSE);
    $gruppen = [$titel => array_diff($bereiche, $allgemein),
        'Hochladen und Herunterladen: Gilt in allen Bereichen, aber nur im Backend. Für Besucher der Website ändert sich nichts.' => array_intersect($bereiche, $allgemein)];
    foreach (array_filter($gruppen) as $text => $gruppe) {
        echo '<fieldset class="feld bereiche"><legend>' . e($text) . '</legend>';
        foreach ($gruppe as $bereich) {
            [$name, $erklaerung] = bereiche()[$bereich];
            echo '<label><input type="checkbox" name="bereiche[]" value="' . $bereich . '"' . (in_array($bereich, $gewaehlt, true) ? ' checked' : '') . '>'
                . '<span><strong>' . e($name) . '</strong><span class="hilfe">' . e($erklaerung) . "</span></span></label>\n";
        }
        echo '</fieldset>';
    }
}

/** false, solange dieses Backend noch keinem Kunden übergeben ist. */
function kundenadmin_vorhanden(): bool
{
    return (bool) abfrage('SELECT EXISTS (SELECT 1 FROM benutzer WHERE leitet_team = 1)')->fetchColumn();
}

/** true, wenn ein Administrator den Hinweis „Kunden einrichten“ ausgeblendet hat, zum Beispiel im eigenen Backend. */
function ohne_kunden(): bool
{
    return (bool) abfrage("SELECT EXISTS (SELECT 1 FROM einstellungen WHERE schluessel = 'ohne_kunden')")->fetchColumn();
}

/** Zeigt einen gerade erstellten Zugangslink genau einmal an. */
function zugangslink_anzeigen(): void
{
    $link = $_SESSION['zugangslink'] ?? null;
    unset($_SESSION['zugangslink']);
    if ($link === null) {
        return;
    }
    ?>
<section class="karte hervor">
    <h2>Zugangslink für <?= e($link['name']) ?></h2>
<?php if ($link['mail'] === true): ?>
    <p><strong>Der Link wurde an <?= e($link['email']) ?> verschickt.</strong> Kommt nichts an, kannst du ihn auch selbst weitergeben.</p>
<?php elseif (is_string($link['mail'])): ?>
    <p><strong>Die E-Mail konnte nicht verschickt werden.</strong> <?= e($link['mail']) ?></p>
<?php endif; ?>
    <p>Gib diesen Link nur an diese Person weiter. Darüber legt sie ihr eigenes Passwort fest.
        Er gilt <?= EINLADUNG_STUNDEN ?> Stunden, funktioniert einmal und wird nur jetzt angezeigt.</p>
<?php if ($link['mail'] !== null): ?>
    <p>Mit dem Link aus der E-Mail ist ihre Adresse gleich bestätigt. Gibst du ihn selbst weiter, braucht sie beim ersten Anmelden einen Code aus einer E-Mail.</p>
<?php endif; ?>
    <label for="zugangslink">Link</label>
    <input id="zugangslink" type="text" readonly value="<?= e($link['adresse']) ?>">
</section>
    <?php
}

function kontostatus(array $konto): string
{
    $offen = $konto['email_bestaetigt'] === 0 ? ', E-Mail noch nicht bestätigt' : '';
    return match (true) {
        $konto['aktiv'] === 0 => 'Gesperrt',
        $konto['passwort_hash'] === '' => 'Eingeladen',
        $konto['totp_geheimnis'] === null => 'Ohne Zwei-Faktor-Anmeldung' . $offen,
        default => 'Aktiv mit Zwei-Faktor-Anmeldung' . $offen,
    };
}
