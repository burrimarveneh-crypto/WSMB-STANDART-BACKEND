<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();

if (!benutzer_vorhanden() || benutzer()) {
    weiterleiten('/admin/');
}

$fehler = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fehler = anmelden(eingabe('email'), eingabe('passwort'), eingabe('bleiben') === '1');
    if ($fehler === null) {
        weiterleiten(isset($_SESSION['wartet']) ? '/admin/bestaetigen.php' : '/admin/');
    }
}

admin_kopf('Anmelden', false);
fehlermeldung($fehler);
?>
<form method="post" class="karte">
    <?= csrf_feld() ?>
<?php
formularfeld('email', 'E-Mail', eingabe('email'), ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'username']);
formularfeld('passwort', 'Passwort', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']);
schalter('bleiben', 'Angemeldet bleiben', eingabe('bleiben') === '1', GERAET_TAGE . ' Tage auf diesem Gerät. Nur auf deinen eigenen Geräten verwenden.');
?>
    <button class="knopf">Anmelden</button>
</form>
<p><a class="knopf zweitrangig" href="/admin/vergessen.php">Passwort vergessen?</a></p>
<?php admin_fuss();
