<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

if (kundenadmin_vorhanden()) {
    weiterleiten('/admin/benutzer.php');
}

$fehler = null;
$name = trim(eingabe('name'));
$email = strtolower(trim(eingabe('email')));
$auswahl = kundenfreigabe();

if (eingabe('aktion') === 'ohne') {
    abfrage("INSERT INTO einstellungen (schluessel, wert) VALUES ('ohne_kunden', '1') ON CONFLICT (schluessel) DO NOTHING");
    hinweis_setzen('Der Hinweis ist ausgeblendet. Einladen kannst du jederzeit unter „Benutzer“.');
    weiterleiten('/admin/');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $auswahl = gewaehlte_bereiche(array_keys(bereiche()));
    $fehler = benutzerdaten_fehler($name, $email);
    if ($fehler === null) {
        kundenfreigabe_speichern($auswahl);
        protokollieren('Freigabe für den Kunden geändert', bereichsnamen($auswahl));
        benutzer_einladen($name, $email, 'kundenadmin', []);
        weiterleiten('/admin/benutzer.php');
    }
}
$andere = (bool) abfrage("SELECT EXISTS (SELECT 1 FROM benutzer WHERE rolle <> 'admin')")->fetchColumn();

admin_kopf('Kunden einrichten', zurueck: ['/admin/', 'Zurück zur Übersicht']);
fehlermeldung($fehler);
?>
<?php if ($andere): ?>
<div class="tipp">
    <p><strong>Hat dein Kunde schon ein Konto?</strong><br>Dann öffne es unter „Benutzer“ und stelle es auf „Kundenadmin“ um.</p>
    <a class="knopf klein zweitrangig" href="/admin/benutzer.php">Benutzer öffnen</a>
</div>
<?php endif; ?>
<form method="post">
    <?= csrf_feld() ?>
    <section class="karte">
        <h2>1. Was der Kunde sieht</h2>
<?php bereichsauswahl('Alles andere erscheint bei ihm nicht und lässt sich nicht öffnen. Ändern kannst du das jederzeit.', array_keys(bereiche()), $auswahl); ?>
    </section>
    <section class="karte">
        <h2>2. Konto für den Kundenadmin</h2>
        <p>Er legt sein Passwort über einen Zugangslink selbst fest und kann danach seine Mitarbeiter einladen.</p>
<?php
formularfeld('name', 'Name', $name, ['pflicht' => true, 'autocomplete' => 'off']);
formularfeld('email', 'E-Mail', $email, ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'off']);
?>
        <button class="knopf">Speichern und einladen</button>
    </section>
</form>
<?php if (!ohne_kunden()): ?>
<form method="post" class="karte">
    <h2>Kein Kunde</h2>
    <?= csrf_feld() ?>
    <p>Nutzt du dieses Backend selbst, brauchst du das nicht.</p>
    <button class="knopf zweitrangig" name="aktion" value="ohne">Hinweis ausblenden</button>
</form>
<?php endif;
admin_fuss();
