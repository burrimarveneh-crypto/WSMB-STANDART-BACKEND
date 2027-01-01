<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();

if (benutzer_vorhanden()) {
    weiterleiten('/admin/');
}

$code = einrichtungscode();
$fehler = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim(eingabe('name'));
    $email = trim(eingabe('email'));
    $fehler = match (true) {
        !hash_equals($code, trim(eingabe('code'))) => 'Der Einrichtungscode ist falsch.',
        $name === '' || mb_strlen($name) > 100 => 'Bitte deinen Namen eingeben.',
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 200 => 'Bitte eine gültige E-Mail-Adresse eingeben.',
        ($problem = mail_domain_fehler($email)) !== null => $problem,
        default => passwort_fehler(eingabe('passwort'), eingabe('wiederholung')),
    };
    if ($fehler === null) {
        if (erstes_konto_anlegen($name, $email, eingabe('passwort'))) {
            hinweis_setzen('Dein Konto ist angelegt.');
        }
        weiterleiten('/admin/');
    }
}

admin_kopf('Konto anlegen', false);
echo '<p class="schritt">Schritt 1 von 3</p><p>Lege das erste Konto für die Verwaltung an. Danach ist diese Seite gesperrt.</p>';
fehlermeldung($fehler);
?>
<form method="post" class="karte">
    <?= csrf_feld() ?>
<?php
formularfeld('code', 'Einrichtungscode', '', [
    'pflicht' => true,
    'autocomplete' => 'off',
    'hilfe' => 'Steht im Dateimanager des Hostings in der Datei einrichtungscode.txt. Der Ordner daten liegt neben public_html. Nur wer Zugriff auf die Dateien hat, kann das erste Konto anlegen.',
]);
formularfeld('name', 'Name', eingabe('name'), ['pflicht' => true, 'autocomplete' => 'name']);
formularfeld('email', 'E-Mail', eingabe('email'), ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'username']);
formularfeld('passwort', 'Passwort', '', [
    'typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password', 'hilfe' => 'Mindestens 12 Zeichen.',
]);
formularfeld('wiederholung', 'Passwort wiederholen', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password']);
?>
    <button class="knopf">Konto anlegen</button>
</form>
<?php admin_fuss();
