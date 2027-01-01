<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/qr.php';
admin_starten();
$benutzer = anmeldung_verlangen(zwei_faktor_pflicht: false, email_pflicht: false);

$eingerichtet = $benutzer['totp_geheimnis'] !== null;
$fehler = null;
$aktion = eingabe('aktion');
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

// Wer schon einen zweiten Faktor hat, muss vor Änderungen sein Passwort eingeben.
$bestaetigt = !$eingerichtet || time() - ($_SESSION['bestaetigt'] ?? 0) <= BESTAETIGUNG_FRIST;

if ($aktion === 'passwort' && !$bestaetigt) {
    if (!anmeldeversuch_erlaubt($benutzer['email'], $ip)) {
        $fehler = ZU_VIELE_VERSUCHE;
    } elseif (!password_verify(eingabe('aktuell'), $benutzer['passwort_hash'])) {
        $fehler = 'Das Passwort ist falsch.';
    } else {
        versuche_vergessen($benutzer['email'], $ip);
        $_SESSION['bestaetigt'] = time();
        weiterleiten('/admin/zwei-faktor.php');
    }
} elseif ($aktion === 'codes_gesichert') {
    unset($_SESSION['notfallcodes']);
    hinweis_setzen('Die Zwei-Faktor-Anmeldung ist aktiv.');
    weiterleiten('/admin/');
} elseif ($aktion === 'neues_geraet' && $bestaetigt) {
    $_SESSION['totp_neu'] = totp_neues_geheimnis();
    weiterleiten('/admin/zwei-faktor.php');
} elseif ($aktion === 'neue_codes' && $bestaetigt && $eingerichtet) {
    $_SESSION['notfallcodes'] = notfallcodes_erzeugen($benutzer['id']);
    protokollieren('Neue Notfallcodes erstellt');
    weiterleiten('/admin/zwei-faktor.php');
} elseif ($aktion === 'einrichten' && $bestaetigt && isset($_SESSION['totp_neu'])) {
    $geheimnis = $_SESSION['totp_neu'];
    $schritt = totp_schritt($geheimnis, eingabe('code'));
    if ($schritt === null) {
        $fehler = 'Der Code stimmt nicht. Prüfe, ob die Uhrzeit auf deinem Handy richtig ist.';
    } else {
        $version = $benutzer['sitzungsversion'] + 1;
        abfrage(
            'UPDATE benutzer SET totp_geheimnis = ?, totp_letzter_schritt = ?, sitzungsversion = ? WHERE id = ?',
            [$geheimnis, $schritt, $version, $benutzer['id']]
        );
        geraet_behalten($benutzer['id'], $version);
        sitzung_beginnen($benutzer['id'], $version);
        $_SESSION['notfallcodes'] = notfallcodes_erzeugen($benutzer['id']);
        protokollieren('Zwei-Faktor-Anmeldung eingerichtet', '', $benutzer['email']);
        weiterleiten('/admin/zwei-faktor.php');
    }
}

if (!$eingerichtet) {
    $_SESSION['totp_neu'] ??= totp_neues_geheimnis();
}

$mit_menue = $eingerichtet && !isset($_SESSION['notfallcodes']);
admin_kopf('Zwei-Faktor-Anmeldung', $mit_menue, $mit_menue ? ['/admin/konto.php', 'Zurück zum Konto'] : null);
if (ist_admin() && !ist_eingerichtet()) {
    echo '<p class="schritt">Schritt 2 von 3</p>';
}
fehlermeldung($fehler);

if (isset($_SESSION['notfallcodes'])): ?>
<section class="karte">
    <h2>Deine Notfallcodes</h2>
    <p>Damit kommst du ohne Handy in dein Konto. Jeder Code gilt einmal. Drucke sie aus oder speichere sie in
        einem Passwortmanager. <strong>Danach werden sie nicht mehr angezeigt.</strong></p>
    <ul class="codes">
<?php foreach ($_SESSION['notfallcodes'] as $code): ?>
        <li><?= e($code) ?></li>
<?php endforeach; ?>
    </ul>
    <form method="post">
        <?= csrf_feld() ?>
        <input type="hidden" name="aktion" value="codes_gesichert">
        <button class="knopf">Ich habe die Codes gesichert</button>
    </form>
</section>
<?php elseif (!$bestaetigt): ?>
<p>Bitte bestätige zuerst dein Passwort.</p>
<form method="post" class="karte">
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="passwort">
<?php formularfeld('aktuell', 'Passwort', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']); ?>
    <button class="knopf">Weiter</button>
</form>
<?php elseif (isset($_SESSION['totp_neu'])):
    $geheimnis = $_SESSION['totp_neu'];
    ?>
<?php if (!$eingerichtet && leitet_team()): ?>
<p>Weil du Konten verwalten kannst, ist die Zwei-Faktor-Anmeldung für dich Pflicht. Du brauchst dafür eine Authenticator-App auf dem Handy,
    zum Beispiel Google Authenticator, Microsoft Authenticator oder Aegis.</p>
<?php endif; ?>
<section class="karte">
    <h2>1. Code scannen</h2>
    <p>Füge in der App ein neues Konto hinzu und scanne diesen Code:</p>
    <?= qr_svg(totp_adresse($geheimnis, $benutzer['email'])) ?? '' ?>

    <p>Scannen klappt nicht? Gib in der App diesen Schlüssel ein:<br>
        <code class="schluessel"><?= e(implode(' ', str_split($geheimnis, 4))) ?></code></p>
</section>
<form method="post" class="karte">
    <h2>2. Code eingeben</h2>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="einrichten">
<?php formularfeld('code', 'Code aus der App', '', ['pflicht' => true, 'autocomplete' => 'one-time-code', 'hilfe' => '6 Ziffern']); ?>
    <button class="knopf">Einschalten</button>
</form>
<?php if (!$eingerichtet): ?>
<form method="post" action="/admin/abmelden.php">
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig">Abmelden</button>
</form>
<?php endif; ?>
<?php else: ?>
<form method="post" class="karte">
    <h2>Neues Handy</h2>
    <p>Verbinde eine neue App. Die alte gilt erst dann nicht mehr, wenn die neue eingerichtet ist.</p>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="neues_geraet">
    <button class="knopf">Neues Handy verbinden</button>
</form>
<form method="post" class="karte">
    <h2>Notfallcodes</h2>
    <p>Erstelle zehn neue Codes. Die alten gelten dann nicht mehr.</p>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="neue_codes">
    <button class="knopf">Neue Notfallcodes erstellen</button>
</form>
<?php endif;
admin_fuss();
