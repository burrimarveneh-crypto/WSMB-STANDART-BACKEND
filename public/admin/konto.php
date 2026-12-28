<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen();

$fehler = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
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

admin_kopf('Konto');
fehlermeldung($fehler);
?>
<section class="karte">
    <h2>Angemeldet als</h2>
    <p><?= e($benutzer['name']) ?><br><?= e($benutzer['email']) ?><br><?= e(ROLLEN[$benutzer['rolle']]) ?></p>
</section>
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
