<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(email_pflicht: false);

$wartend = emailcode_wartend($benutzer['id']);
$pflicht = $benutzer['email_bestaetigt'] === 0;
if (mail_einstellungen() === null || (!$pflicht && $wartend === null)) {
    weiterleiten('/admin/konto.php');
}
$hier = '/admin/email-bestaetigen.php';
$ziel = $wartend['email'] ?? $benutzer['email'];
$neue_email = strtolower(trim(eingabe('neue_email')));
$fehler = null;

switch (eingabe('aktion')) {
    case 'schicken':
        $fehler = emailcode_schicken($benutzer, $ziel);
        if ($fehler === null) {
            hinweis_setzen('Der Code ist unterwegs. Sieh auch im Spam-Ordner nach.');
            weiterleiten($hier);
        }
        break;
    case 'code':
        $fehler = emailcode_einloesen($benutzer, eingabe('code'));
        if ($fehler === null) {
            if ($ziel === $benutzer['email']) {
                protokollieren('E-Mail-Adresse bestätigt', '', $ziel);
                hinweis_setzen('Danke, deine E-Mail-Adresse ist bestätigt.');
            } else {
                email_wechsel_melden($benutzer, $benutzer['name'], $ziel);
                hinweis_setzen('Bestätigt. Ab jetzt meldest du dich mit ' . $ziel . ' an.');
            }
            weiterleiten($pflicht ? '/admin/' : '/admin/konto.php');
        }
        $wartend = emailcode_wartend($benutzer['id']);
        break;
    case 'adresse':
        $fehler = benutzerdaten_fehler($benutzer['name'], $neue_email, $benutzer['id'])
            ?? neue_email_fehler($benutzer, eingabe('daten_passwort'))
            ?? emailcode_schicken($benutzer, $neue_email);
        if ($fehler === null) {
            hinweis_setzen('Der Code ist unterwegs. Sieh auch im Spam-Ordner nach.');
            weiterleiten($hier);
        }
        break;
    case 'abbrechen':
        // Nicht löschen, sonst ließe sich damit die Grenze pro Stunde umgehen.
        abfrage("UPDATE emailcodes SET code = '' WHERE benutzer_id = ?", [$benutzer['id']]);
        hinweis_setzen('Abgebrochen. Deine E-Mail-Adresse bleibt ' . $benutzer['email'] . '.');
        weiterleiten('/admin/konto.php');
}

admin_kopf('E-Mail-Adresse bestätigen', !$pflicht, $pflicht ? null : ['/admin/konto.php', 'Zurück zum Konto']);
fehlermeldung($fehler);
if ($wartend === null || !$wartend['gilt']): ?>
<form method="post" class="karte">
    <h2><?= $wartend === null ? 'Gehört dir dieses Postfach?' : 'Neuer Code nötig' ?></h2>
    <?= csrf_feld() ?>
    <p><?= $wartend === null ? 'Jedes Konto braucht eine E-Mail-Adresse, die es wirklich gibt. Sonst kommst du nicht mehr hinein, wenn du dein Passwort vergisst.' : 'Der letzte Code gilt nicht mehr.' ?></p>
    <p>Wir schicken einen Code an <strong><?= e($ziel) ?></strong>.</p>
    <button class="knopf" name="aktion" value="schicken">Code schicken</button>
</form>
<?php else: ?>
<form method="post" class="karte">
    <h2>Code eingeben</h2>
    <?= csrf_feld() ?>
    <p>Wir haben einen Code an <strong><?= e($ziel) ?></strong> geschickt.<?= $ziel === $benutzer['email'] ? '' : ' Bis du ihn eingibst, gilt weiter ' . e($benutzer['email']) . '.' ?></p>
<?php
    formularfeld('code', 'Code aus der E-Mail', '', ['pflicht' => true, 'autocomplete' => 'one-time-code',
        'hilfe' => '6 Ziffern, ' . EMAILCODE_MINUTEN . ' Minuten gültig. Nichts da? Sieh im Spam-Ordner nach.']);
?>
    <button class="knopf" name="aktion" value="code">Bestätigen</button>
</form>
<form method="post" class="knopfreihe">
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="schicken">Neuen Code schicken</button>
<?php if (!$pflicht): ?>
    <button class="knopf zweitrangig" name="aktion" value="abbrechen">Abbrechen</button>
<?php endif; ?>
</form>
<?php endif; ?>
<?php if ($pflicht): ?>
<details class="karte"<?= eingabe('aktion') === 'adresse' ? ' open' : '' ?>>
    <summary>Die Adresse stimmt nicht</summary>
    <form method="post">
        <?= csrf_feld() ?>
<?php
    formularfeld('neue_email', 'Richtige E-Mail-Adresse', $neue_email, ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'email']);
    formularfeld('daten_passwort', 'Dein Passwort', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']);
?>
        <button class="knopf" name="aktion" value="adresse">Code an diese Adresse schicken</button>
    </form>
</details>
<?php if (ist_admin()): ?>
<p>Kommt gar keine E-Mail an? <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">E-Mail-Versand prüfen</a></p>
<?php else: ?>
<p class="hilfe">Kommt gar keine E-Mail an? Dann sag dem Bescheid, der dich eingeladen hat.</p>
<?php endif; ?>
<form method="post" action="/admin/abmelden.php">
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig">Abmelden</button>
</form>
<?php endif;
admin_fuss();
