<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen(email_pflicht: false);
// Administratoren kommen auch ohne bestätigte Adresse hierher: Klappt der Versand nicht, käme sonst nie ein Code an.
if (!ist_admin()) {
    email_verlangen($benutzer);
}

// Einstellungen des Backends. Die Website selbst wird unter den anderen Menüpunkten eingestellt.
$mailfelder = [
    'an' => ['Benachrichtigungen gehen an', 'text', 'pflicht' => true, 'max' => 600,
        'hilfe' => 'Mehrere Adressen mit Komma trennen, höchstens ' . MAIL_EMPFAENGER_MAX . '.'],
    'benutzer' => ['Postfach zum Versenden', 'email', 'pflicht' => true,
        'hilfe' => 'Am besten ein eigenes Postfach mit der Domain der Website, z. B. website@deine-domain.de.'],
    'server' => ['Mailserver (SMTP)', 'text', 'pflicht' => true, 'hilfe' => 'Bei Hostinger: smtp.hostinger.com'],
    'port' => ['Port', 'text', 'pflicht' => true, 'hilfe' => '465, bei manchen Anbietern 587.'],
];
$gespeichert = ist_admin() ? mail_einstellungen() : null;
$mail = $gespeichert ?? ['an' => einstellung('email'), 'server' => 'smtp.hostinger.com', 'port' => '465'];
$fehler = [];
$meldung = null;
$aktion = eingabe('aktion');

if ($aktion === 'aussehen') {
    $wahl = eingabe('darstellung');
    if (isset(DARSTELLUNGEN[$wahl])) {
        abfrage('UPDATE benutzer SET darstellung = ? WHERE id = ?', [$wahl, $benutzer['id']]);
        // Damit auch die Anmeldeseite auf diesem Gerät passt.
        setcookie('darstellung', $wahl, [
            'expires' => time() + 365 * 86400,
            'path' => '/admin/',
            'secure' => !ist_lokal(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        hinweis_setzen('Die Einstellungen sind gespeichert.');
    }
    weiterleiten('/admin/einstellungen.php');
} elseif ($aktion === 'mail' && ist_admin()) {
    [$mail, $fehler] = felder_pruefen($mailfelder, $_POST);
    if (!isset($fehler['an'])) {
        $empfaenger = mail_empfaenger($mail['an']);
        $falsch = array_filter($empfaenger, fn (string $adresse): bool => !filter_var($adresse, FILTER_VALIDATE_EMAIL));
        if ($falsch) {
            $fehler['an'] = 'Keine gültige E-Mail-Adresse: ' . implode(', ', $falsch);
        } elseif (!$empfaenger || count($empfaenger) > MAIL_EMPFAENGER_MAX) {
            $fehler['an'] = 'Bitte 1 bis ' . MAIL_EMPFAENGER_MAX . ' Adressen eingeben.';
        } else {
            $mail['an'] = implode(', ', $empfaenger);
        }
    }
    if (!isset($fehler['server']) && !preg_match('/^[a-z0-9.-]+$/iD', $mail['server'])) {
        $fehler['server'] = 'Bitte nur den Namen des Servers eingeben, z. B. smtp.hostinger.com.';
    }
    if (!isset($fehler['port']) && !(ctype_digit($mail['port']) && (int) $mail['port'] >= 1 && (int) $mail['port'] <= 65535)) {
        $fehler['port'] = 'Bitte eine Zahl eingeben, meistens 465.';
    }
    // Das gespeicherte Passwort nur für dasselbe Postfach beim selben Server weiterverwenden.
    $gleich = $gespeichert && [$gespeichert['server'], $gespeichert['port'], $gespeichert['benutzer']] === [$mail['server'], $mail['port'], $mail['benutzer']];
    $mail['passwort'] = eingabe('postfach_passwort') ?: ($gleich ? $gespeichert['passwort'] : '');
    if ($mail['passwort'] === '') {
        $fehler['postfach_passwort'] = 'Bitte das Passwort des Postfachs eingeben.';
    }
    if ($fehler) {
        $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.';
    } else {
        // Erst speichern, wenn wirklich eine E-Mail durchgeht.
        try {
            mail_senden($mail, 'Testnachricht', "Der E-Mail-Versand funktioniert. Neue Anfragen kommen ab jetzt an diese Adresse.\n");
            mail_einstellungen_speichern($mail);
            protokollieren('E-Mail-Versand eingerichtet', $mail['benutzer'] . ' an ' . $mail['an']);
            hinweis_setzen('Gespeichert. Eine Testnachricht ist an ' . $mail['an'] . ' unterwegs.');
            email_verlangen($benutzer);
            weiterleiten('/admin/einstellungen.php');
        } catch (MailFehler $problem) {
            $meldung = 'Noch nicht gespeichert. ' . $problem->getMessage();
        }
    }
} elseif ($aktion === 'mail-aus' && ist_admin()) {
    mail_einstellungen_speichern(null);
    protokollieren('E-Mail-Versand ausgeschaltet');
    hinweis_setzen('Der E-Mail-Versand ist ausgeschaltet.');
    weiterleiten('/admin/einstellungen.php');
}

admin_kopf('Einstellungen');
fehlermeldung($meldung);
?>
<p>Hier stellst du das Backend ein. Die Website bleibt unverändert.</p>
<form method="post" class="karte">
    <?= csrf_feld() ?>
    <h2>Aussehen</h2>
    <fieldset class="feld auswahl"><legend class="unsichtbar">Aussehen</legend>
<?php foreach (DARSTELLUNGEN as $wert => $text): ?>
        <label><input type="radio" name="darstellung" value="<?= $wert ?>"<?= $wert === darstellung() ? ' checked' : '' ?>><?= $text ?></label>
<?php endforeach; ?>
        <p class="hilfe">Gilt nur für dein Konto.</p>
    </fieldset>
    <button class="knopf" name="aktion" value="aussehen">Speichern</button>
</form>
<?php if (ist_admin()): ?>
<form method="post" class="karte" id="mail" novalidate>
    <h2>E-Mail-Versand</h2>
    <p>Verschickt neue Anfragen, Einladungen und Links für vergessene Passwörter. Beim Speichern wird eine Testnachricht verschickt.</p>
    <?= csrf_feld() ?>
<?php
felder_ausgeben($mailfelder, $mail, $fehler);
formularfeld('postfach_passwort', 'Passwort des Postfachs', '', [
    'typ' => 'password', 'pflicht' => !$gespeichert, 'autocomplete' => 'off', 'fehler' => $fehler['postfach_passwort'] ?? null,
    'hilfe' => $gespeichert ? 'Leer lassen, um das gespeicherte Passwort zu behalten.' : 'Liegt nur auf deinem Server, außerhalb der Website.',
]);
?>
    <div class="knopfreihe">
    <button class="knopf" name="aktion" value="mail">Speichern und testen</button>
<?php if ($gespeichert): ?>
    <button class="knopf zweitrangig" name="aktion" value="mail-aus">Ausschalten</button>
<?php endif; ?>
    </div>
</form>
<?php endif;
admin_fuss();
