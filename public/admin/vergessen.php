<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();

if (!benutzer_vorhanden() || benutzer()) {
    weiterleiten('/admin/');
}

$moeglich = mail_einstellungen() !== null && backend_adresse() !== '';
$fehler = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $moeglich) {
    $email = substr(strtolower(trim(eingabe('email'))), 0, 200);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $fehler = 'Bitte eine gültige E-Mail-Adresse eingeben.';
    } elseif (!anmeldeversuch_erlaubt('vergessen:' . $email, $_SERVER['REMOTE_ADDR'] ?? '')) {
        $fehler = ZU_VIELE_VERSUCHE;
    } else {
        // Immer dieselbe Antwort, sonst ließe sich herausfinden, wer hier ein Konto hat.
        hinweis_setzen('Wenn es zu dieser Adresse ein Konto gibt, ist gleich eine E-Mail mit einem Link da. Sieh auch im Spam-Ordner nach.');
        header('Location: /admin/anmelden.php', true, 303);
        header('Content-Length: 0');
        session_write_close();
        verbindung_beenden();
        passwort_link_schicken($email);
        exit;
    }
}

admin_kopf('Passwort vergessen', false);
fehlermeldung($fehler);
if ($moeglich): ?>
<form method="post" class="karte">
    <p>Gib deine E-Mail-Adresse ein. Du bekommst einen Link, mit dem du ein neues Passwort festlegst.</p>
    <?= csrf_feld() ?>
<?php formularfeld('email', 'E-Mail', eingabe('email'), ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'username']); ?>
    <button class="knopf">Link schicken</button>
</form>
<?php else: ?>
<p>Hier kann noch keine E-Mail verschickt werden. Bitte einen Administrator um einen neuen Zugangslink.</p>
<?php endif; ?>
<p><a class="knopf zweitrangig" href="/admin/anmelden.php">Zurück zur Anmeldung</a></p>
<?php admin_fuss();
