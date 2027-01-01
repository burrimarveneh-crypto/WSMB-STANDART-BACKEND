<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
header('Referrer-Policy: no-referrer');

$token = $_SERVER['REQUEST_METHOD'] === 'POST' ? eingabe('token') : ($_GET['token'] ?? '');
$nachweis = $_SERVER['REQUEST_METHOD'] === 'POST' ? eingabe('nachweis') : ($_GET['nachweis'] ?? '');
$konto = is_string($token) && $token !== '' ? einladung_finden($token) : null;

if (!$konto) {
    http_response_code(404);
    admin_kopf('Link ungültig', false);
    echo '<p>Dieser Link ist abgelaufen oder wurde schon benutzt. Bitte lass dir einen neuen schicken.</p>'
        . '<p><a class="knopf" href="/admin/anmelden.php">Zur Anmeldung</a></p>';
    admin_fuss();
    exit;
}

$fehler = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fehler = passwort_fehler(eingabe('passwort'), eingabe('wiederholung'));
    if ($fehler === null) {
        // Der Link aus der E-Mail beweist, dass der Person das Postfach gehört.
        $bestaetigt = is_string($nachweis) && hash_equals(email_nachweis($token, $konto['email']), $nachweis) ? time() : $konto['email_bestaetigt'];
        // Der Hash in der Bedingung sorgt dafür, dass der Link nur einmal wirkt.
        $gesetzt = abfrage(
            'UPDATE benutzer SET passwort_hash = ?, einladung_hash = NULL, einladung_bis = NULL,
                    email_bestaetigt = ?, sitzungsversion = sitzungsversion + 1 WHERE id = ? AND einladung_hash = ?',
            [password_hash(eingabe('passwort'), PASSWORD_DEFAULT), $bestaetigt, $konto['id'], $konto['einladung_hash']]
        )->rowCount() === 1;
        abmelden();
        if ($gesetzt) {
            protokollieren('Passwort über Zugangslink festgelegt', '', $konto['email']);
            hinweis_setzen('Dein Passwort ist gespeichert. Du kannst dich jetzt anmelden.');
        }
        weiterleiten('/admin/anmelden.php');
    }
}

admin_kopf('Passwort festlegen', false);
echo '<p>Hallo ' . e($konto['name']) . ', lege ein Passwort für dein Konto fest.</p>';
fehlermeldung($fehler);
?>
<form method="post" action="/admin/einladung.php" class="karte">
    <?= csrf_feld() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="hidden" name="nachweis" value="<?= e(is_string($nachweis) ? $nachweis : '') ?>">
    <input type="text" name="email" value="<?= e($konto['email']) ?>" autocomplete="username" hidden>
<?php
formularfeld('passwort', 'Passwort', '', [
    'typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password', 'hilfe' => 'Mindestens 12 Zeichen.',
]);
formularfeld('wiederholung', 'Passwort wiederholen', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password']);
?>
    <button class="knopf">Passwort speichern</button>
</form>
<?php admin_fuss();
