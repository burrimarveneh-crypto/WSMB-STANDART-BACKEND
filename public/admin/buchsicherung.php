<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen(nur_admin: true);
if (!buchhaltung_da()) {
    weiterleiten('/admin/buchhaltung.php');
}

$sicherungen = buchsicherungen();
$fehler = null;
if (eingabe('aktion') === 'sichern') {
    buchsicherung_anlegen(buch_db(), 'taeglich');
    hinweis_setzen('Die Sicherung ist angelegt.');
    weiterleiten('/admin/buchsicherung.php');
} elseif (eingabe('aktion') === 'zurueckspielen') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $wahl = $sicherungen[eingabe('sicherung')] ?? null;
    if (!anmeldeversuch_erlaubt($benutzer['email'], $ip)) {
        $fehler = ZU_VIELE_VERSUCHE;
    } elseif (!password_verify(eingabe('aktuell'), $benutzer['passwort_hash'])) {
        $fehler = 'Das Passwort ist falsch.';
    } else {
        versuche_vergessen($benutzer['email'], $ip);
        $fehler = match (true) {
            $wahl === null => 'Bitte wähle eine Sicherung aus.',
            eingabe('verstanden') !== '1' => 'Bitte bestätige, dass neuere Buchungen verschwinden.',
            default => null,
        };
    }
    if ($fehler === null) {
        set_time_limit(300);
        buchsicherung_zurueckspielen(eingabe('sicherung'), $benutzer['email']);
        buchhaltung_pruefen();
        protokollieren('Sicherung der Buchhaltung zurückgespielt', 'Stand vom ' . date('d.m.Y, H:i', $wahl['zeit']) . ' Uhr');
        hinweis_setzen('Die Buchhaltung hat wieder den Stand vom ' . date('d.m.Y, H:i', $wahl['zeit']) . ' Uhr.');
        weiterleiten('/admin/buchsicherung.php');
    }
}

admin_kopf('Sicherungen der Buchhaltung', zurueck: ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung']);
fehlermeldung($fehler); ?>
<section class="karte">
    <h2>Automatische Sicherungen</h2>
    <p>Die Buchhaltung hat eine eigene Datenbank. Sie wird einmal am Tag gesichert und <?= BUCHSICHERUNG_TAGE ?> Tage aufbewahrt, die erste Sicherung jedes Monats ein Jahr. Spielst du unter „System“ eine Sicherung der Website zurück, ändert sich hier nichts.</p>
    <p><?= $sicherungen ? 'Letzte Sicherung: ' . date('d.m.Y, H:i', reset($sicherungen)['zeit']) . ' Uhr' : 'Noch keine Sicherung.' ?></p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="sichern">Jetzt sichern</button>
    </form>
    <p class="hilfe">Diese Sicherungen liegen auf demselben Server. Die Datei aus „System“, „Sicherung herunterladen“ enthält die Buchhaltung auch.</p>
</section>
<?php if ($sicherungen): ?>
<details class="karte"<?= $fehler ? ' open' : '' ?>>
    <summary>Sicherung zurückspielen</summary>
    <p><strong>Alle Buchungen, die danach dazukamen, verschwinden</strong>, auch feste. Mach das nur, wenn die Buchhaltung beschädigt ist. Das Zurückspielen steht im Verlauf, und der jetzige Stand bleibt dauerhaft als Sicherung liegen.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
        <div class="feld"><label for="sicherung">Stand</label>
            <select id="sicherung" name="sicherung" required>
                <option value="">Bitte wählen</option>
<?php foreach ($sicherungen as $name => $sicherung): ?>
                <option value="<?= e($name) ?>"><?= date('d.m.Y, H:i', $sicherung['zeit']) ?> Uhr, <?= BUCHSICHERUNG_ARTEN[$sicherung['art']] ?></option>
<?php endforeach; ?>
            </select></div>
<?php schalter('verstanden', 'Ich weiß, dass neuere Buchungen verschwinden', false);
    formularfeld('aktuell', 'Dein Passwort zur Bestätigung', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']); ?>
        <button class="knopf gefahr" name="aktion" value="zurueckspielen">Zurückspielen</button>
    </form>
</details>
<?php endif;
admin_fuss();
