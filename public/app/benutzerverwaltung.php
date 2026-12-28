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
    $adresse = basis_adresse() . zugangslink_erstellen($id);
    $text = 'Hallo ' . $name . ",\n\n" . ($neu
        ? 'für dich gibt es jetzt einen Zugang zur Verwaltung der Website „' . einstellung('firmenname') . '“. Lege hier dein Passwort fest:'
        : 'hier kannst du ein neues Passwort für die Verwaltung der Website „' . einstellung('firmenname') . '“ festlegen:')
        . "\n" . $adresse . "\n\nDer Link gilt " . EINLADUNG_STUNDEN . " Stunden und funktioniert einmal.\n";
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
        error_log((string) $fehler);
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
    $adresse = backend_adresse() . zugangslink_erstellen($konto['id'], PASSWORT_LINK_STUNDEN);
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

/** Prüft Name, E-Mail und Rolle. Gibt einen Fehlertext oder null zurück. */
function benutzerdaten_fehler(string $name, string $email, string $rolle, int $eigene_id = 0): ?string
{
    return match (true) {
        $name === '' || mb_strlen($name) > 100 => 'Bitte einen Namen eingeben.',
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 200 => 'Bitte eine gültige E-Mail-Adresse eingeben.',
        !isset(ROLLEN[$rolle]) => 'Bitte eine Rolle auswählen.',
        (bool) abfrage('SELECT 1 FROM benutzer WHERE email = ? AND id <> ?', [$email, $eigene_id])->fetchColumn()
            => 'Zu dieser E-Mail gibt es schon ein Konto.',
        default => null,
    };
}

/**
 * Ändert ein fremdes Konto. Der handelnde Administrator wird in derselben
 * Transaktion noch einmal geprüft: So bleibt immer mindestens einer übrig,
 * auch wenn sich zwei gleichzeitig gegenseitig entfernen wollen.
 */
function fremdes_konto_aendern(array $handelnder, int $id, callable $arbeit): void
{
    transaktion(db(), function () use ($handelnder, $id, $arbeit): void {
        $berechtigt = abfrage(
            "SELECT 1 FROM benutzer WHERE id = ? AND rolle = 'admin' AND aktiv = 1 AND sitzungsversion = ?",
            [$handelnder['id'], $handelnder['sitzungsversion']]
        )->fetchColumn();
        if (!$berechtigt || $id === $handelnder['id']) {
            throw new RuntimeException('Diese Kontoänderung ist nicht erlaubt.');
        }
        $arbeit();
    });
}

function rollenauswahl(string $aktuell): void
{
    echo '<fieldset class="feld auswahl"><legend>Rolle</legend>';
    $texte = [
        'redakteur' => 'Sieht nur die Bereiche, die auf der Seite „Benutzer“ unter „Was Redakteure sehen“ freigegeben sind.',
        'admin' => 'Darf alles, auch Firmendaten, Design und Benutzer. Braucht die Zwei-Faktor-Anmeldung.',
    ];
    foreach ($texte as $rolle => $text) {
        echo '<label><input type="radio" name="rolle" value="' . $rolle . '"' . ($rolle === $aktuell ? ' checked' : '') . '>'
            . '<span><strong>' . e(ROLLEN[$rolle]) . '</strong><br>' . e($text) . '</span></label>';
    }
    echo '</fieldset>';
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
    <label for="zugangslink">Link</label>
    <input id="zugangslink" type="text" readonly value="<?= e($link['adresse']) ?>">
</section>
    <?php
}

function kontostatus(array $konto): string
{
    return match (true) {
        $konto['aktiv'] === 0 => 'Gesperrt',
        $konto['passwort_hash'] === '' => 'Eingeladen',
        $konto['totp_geheimnis'] === null => 'Ohne Zwei-Faktor-Anmeldung',
        default => 'Aktiv mit Zwei-Faktor-Anmeldung',
    };
}
