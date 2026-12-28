<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen(nur_admin: true);

$fehler = null;
$aktion = eingabe('aktion');
$sicherungen = sicherungen();
if (in_array($aktion, ['sichern', 'zurueckspielen'], true)) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!anmeldeversuch_erlaubt($benutzer['email'], $ip)) {
        $fehler = ZU_VIELE_VERSUCHE;
    } elseif (!password_verify(eingabe('aktuell'), $benutzer['passwort_hash'])) {
        $fehler = 'Das Passwort ist falsch.';
    } elseif ($aktion === 'zurueckspielen') {
        versuche_vergessen($benutzer['email'], $ip);
        $wahl = $sicherungen[eingabe('sicherung')] ?? null;
        if ($wahl === null) {
            $fehler = 'Bitte wähle eine Sicherung aus.';
        } else {
            set_time_limit(300);
            sicherung_zurueckspielen(eingabe('sicherung'));
            protokollieren('Sicherung zurückgespielt', 'Stand vom ' . date('d.m.Y, H:i', $wahl['zeit']) . ' Uhr', $benutzer['email']);
            abmelden();
            hinweis_setzen('Der Stand vom ' . date('d.m.Y, H:i', $wahl['zeit']) . ' Uhr ist wieder da. Bitte melde dich neu an.');
            weiterleiten('/admin/anmelden.php');
        }
    } else {
        versuche_vergessen($benutzer['email'], $ip);
        set_time_limit(300);
        $zip = sicherung_erstellen();
        protokollieren('Datensicherung heruntergeladen');
        sicherung_senden($zip);
    }
}

$bytes = filesize(daten_pfad('website.sqlite'));
foreach (glob(daten_pfad('medien') . '/*.webp') ?: [] as $bild) {
    $bytes += filesize($bild);
}

$php = php_zustand();
admin_kopf('System');
fehlermeldung($fehler);
?>
<section class="karte">
    <h2><?= PRODUKT ?></h2>
    <p>Version <?= VERSION ?><br>Belegter Speicher: <?= number_format($bytes / 1048576, 1, ',', '.') ?> MB</p>
</section>
<section class="karte">
    <h2>PHP <?= e(PHP_VERSION) ?><span class="marker<?= $php['gut'] ? ' gut' : '' ?>"><?= $php['schild'] ?></span></h2>
    <p><?= e($php['text']) ?></p>
    <p class="hilfe">Getestet mit PHP <?= php_empfohlen() ?>.</p>
<?php if ($ohne = php_erweiterungen_fehlen()): ?>
    <p>Auf diesem Server fehlen Erweiterungen. Schalte sie in der Verwaltung des Hostings ein:</p>
    <ul>
<?php foreach ($ohne as $erweiterung => $wofuer): ?>
        <li><strong><?= $erweiterung ?></strong>: <?= $wofuer ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<section class="karte">
    <h2>Automatische Sicherungen<?= sicherung_fehlt() ? '<span class="marker">Keine aktuelle</span>' : '<span class="marker gut">Aktiv</span>' ?></h2>
    <p>Einmal am Tag und vor jedem Update werden alle Inhalte und Einstellungen gesichert und <?= SICHERUNG_TAGE ?> Tage aufbewahrt.
        Die Sicherungen liegen auf demselben Server. Lade deshalb ab und zu auch selbst eine herunter.</p>
<?php if ($sicherungen): ?>
    <p>Letzte Sicherung: <?= date('d.m.Y, H:i', reset($sicherungen)['zeit']) ?> Uhr</p>
    <details>
        <summary>Sicherung zurückspielen</summary>
        <p>Alle Inhalte, Einstellungen, Benutzer und Anfragen bekommen wieder den Stand der Sicherung. <strong>Was danach dazukam, verschwindet</strong>, auch neue Anfragen.
            Der jetzige Stand wird vorher gesichert. Danach müssen sich alle neu anmelden, mit dem Passwort von damals.</p>
        <form method="post">
            <?= csrf_feld() ?>
            <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
            <div class="feld"><label for="sicherung">Stand</label>
                <select id="sicherung" name="sicherung" required>
                    <option value="">Bitte wählen</option>
<?php foreach ($sicherungen as $name => $sicherung): ?>
                    <option value="<?= e($name) ?>"><?= date('d.m.Y, H:i', $sicherung['zeit']) ?> Uhr, <?= SICHERUNG_ARTEN[$sicherung['art']] ?></option>
<?php endforeach; ?>
                </select></div>
            <div class="feld"><label for="aktuell-zurueck">Dein Passwort zur Bestätigung</label>
                <input type="password" id="aktuell-zurueck" name="aktuell" required autocomplete="current-password"></div>
            <button class="knopf gefahr" name="aktion" value="zurueckspielen">Zurückspielen</button>
        </form>
    </details>
<?php else: ?>
    <p>Die erste Sicherung entsteht beim nächsten Besuch der Website.</p>
<?php endif; ?>
</section>
<form method="post" class="karte">
    <h2>Sicherung herunterladen</h2>
    <p>Lädt eine ZIP-Datei mit Inhalten, Bildern, Anfragen, Einstellungen und Konten herunter.
        Bewahre sie sicher auf: Sie enthält auch vertrauliche Daten. Nur das Passwort für den E-Mail-Versand ist nicht dabei.</p>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="sichern">
    <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
<?php formularfeld('aktuell', 'Dein Passwort zur Bestätigung', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']); ?>
    <button class="knopf">Sicherung herunterladen</button>
</form>
<?php admin_fuss();
