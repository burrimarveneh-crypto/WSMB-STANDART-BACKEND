<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen();

$fehler = null;
$daten = ['name' => $benutzer['name'], 'email' => $benutzer['email']];
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (eingabe('aktion') === 'daten') {
    $daten = ['name' => trim(eingabe('name')), 'email' => strtolower(trim(eingabe('neue_email')))];
    $neue_email = $daten['email'] !== $benutzer['email'];
    $fehler = benutzerdaten_fehler($daten['name'], $daten['email'], $benutzer['id'])
        ?? ($neue_email ? neue_email_fehler($benutzer, eingabe('daten_passwort')) : null);
    if ($fehler === null) {
        if ($daten['name'] !== $benutzer['name']) {
            abfrage('UPDATE benutzer SET name = ? WHERE id = ?', [$daten['name'], $benutzer['id']]);
            protokollieren('Eigener Name geändert', $daten['name'], $benutzer['email']);
        }
        if (!$neue_email) {
            hinweis_setzen('Deine Angaben sind gespeichert.');
            weiterleiten('/admin/konto.php');
        }
        if (mail_einstellungen() === null) {
            // Ohne E-Mail-Versand lässt sich die Adresse erst später bestätigen.
            email_eintragen($benutzer['id'], $daten['email'], false);
            email_wechsel_melden($benutzer, $daten['name'], $daten['email']);
            hinweis_setzen('Gespeichert. Ab jetzt meldest du dich mit ' . $daten['email'] . ' an.');
            weiterleiten('/admin/konto.php');
        }
        $fehler = emailcode_schicken(['name' => $daten['name']] + $benutzer, $daten['email']);
        if ($fehler === null) {
            hinweis_setzen('Der Code ist unterwegs. Sieh auch im Spam-Ordner nach.');
            weiterleiten('/admin/email-bestaetigen.php');
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fehler = match (true) {
        !anmeldeversuch_erlaubt($benutzer['email'], $ip) => ZU_VIELE_VERSUCHE,
        !password_verify(eingabe('aktuell'), $benutzer['passwort_hash']) => 'Das aktuelle Passwort ist falsch.',
        default => passwort_fehler(eingabe('passwort'), eingabe('wiederholung')),
    };
    if ($fehler === null) {
        // Die neue Sitzungsversion meldet alle anderen Geräte ab.
        $version = $benutzer['sitzungsversion'] + 1;
        abfrage(
            'UPDATE benutzer SET passwort_hash = ?, sitzungsversion = ? WHERE id = ?',
            [password_hash(eingabe('passwort'), PASSWORD_DEFAULT), $version, $benutzer['id']]
        );
        versuche_vergessen($benutzer['email'], $ip);
        geraet_behalten($benutzer['id'], $version);
        sitzung_beginnen($benutzer['id'], $version);
        protokollieren('Passwort geändert', '', $benutzer['email']);
        hinweis_setzen('Dein Passwort ist geändert. Andere Geräte wurden abgemeldet.');
        weiterleiten('/admin/konto.php');
    }
}

$wartend = emailcode_wartend($benutzer['id']);
admin_kopf('Konto');
fehlermeldung($fehler);
?>
<?php if ($wartend !== null && mail_einstellungen() !== null): ?>
<div class="tipp">
    <p><strong>Neue E-Mail-Adresse bestätigen</strong><br>Gib den Code ein, den wir an <?= e($wartend['email']) ?> geschickt haben. Bis dahin gilt deine alte Adresse.</p>
    <a class="knopf klein" href="/admin/email-bestaetigen.php">Code eingeben</a>
</div>
<?php endif; ?>
<form method="post" class="karte">
    <h2>Name und E-Mail<span class="marker"><?= e(KONTOARTEN[kontoart($benutzer)][0]) ?></span></h2>
    <?= csrf_feld() ?>
<?php
formularfeld('name', 'Name', $daten['name'], ['pflicht' => true, 'autocomplete' => 'name']);
formularfeld('neue_email', 'E-Mail', $daten['email'], ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'email', 'hilfe' => 'Damit meldest du dich an.' . (mail_einstellungen() === null ? '' : ' Eine neue Adresse gilt erst, wenn du sie mit einem Code aus einer E-Mail bestätigt hast.')]);
formularfeld('daten_passwort', 'Aktuelles Passwort', '', [
    'typ' => 'password', 'autocomplete' => 'current-password', 'hilfe' => 'Nur nötig, wenn du die E-Mail-Adresse änderst.',
]);
?>
    <button class="knopf" name="aktion" value="daten">Speichern</button>
</form>
<section class="karte">
    <h2>Zwei-Faktor-Anmeldung</h2>
<?php if ($benutzer['totp_geheimnis'] === null): ?>
    <p>Nicht eingerichtet. Damit reicht ein gestohlenes Passwort nicht mehr aus, um in dein Konto zu kommen.</p>
    <p><a class="knopf" href="/admin/zwei-faktor.php">Einrichten</a></p>
<?php else: ?>
    <p>Eingerichtet. Du hast noch <?= notfallcodes_anzahl($benutzer['id']) ?> von 10 Notfallcodes.</p>
    <p><a class="knopf zweitrangig" href="/admin/zwei-faktor.php">Neues Handy oder neue Notfallcodes</a></p>
<?php endif; ?>
</section>
<form method="post" class="karte">
    <h2>Passwort ändern</h2>
    <?= csrf_feld() ?>
    <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
<?php
formularfeld('aktuell', 'Aktuelles Passwort', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']);
formularfeld('passwort', 'Neues Passwort', '', [
    'typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password', 'hilfe' => 'Mindestens 12 Zeichen.',
]);
formularfeld('wiederholung', 'Neues Passwort wiederholen', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password']);
?>
    <button class="knopf">Passwort ändern</button>
</form>
<?php admin_fuss();
