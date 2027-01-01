<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/systempruefung.php';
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
        $fehlt = fehlende_dateien();
        $zip = sicherung_erstellen($fehlt);
        protokollieren('Datensicherung heruntergeladen', $fehlt ? 'Unvollständig, es fehlten: ' . count($fehlt) : '');
        sicherung_geladen_merken();
        sicherung_senden($zip);
    }
}

if ($aktion === 'fehler-leeren') {
    fehler_behalten(fn (): bool => false);
    protokollieren('Fehlerliste geleert');
    hinweis_setzen('Die Fehlerliste ist leer.');
    weiterleiten('/admin/system.php#fehler');
}
$punkte = system_pruefen();
$fehlt = fehlende_dateien();
$offen = count(array_filter($punkte, fn (array $punkt): bool => !$punkt[0]));
$letzte = letzte_fehler();
$version_neu = neue_version();
$version_bekannt = version_stand()['version'] !== '';

$php = php_zustand();
admin_kopf('System');
fehlermeldung($fehler);
?>
<section class="karte">
    <h2><?= PRODUKT ?></h2>
    <p>Version <?= VERSION ?></p>
</section>
<ul class="liste">
    <li><a class="zeile" href="/admin/update.php">
        <span class="zeilensymbol"><?= symbol('download') ?></span>
        <span class="haupt"><strong>Updates</strong><span class="hilfe">Neue Versionen ansehen und einspielen</span></span>
        <span class="neben"><span class="marker<?= $version_neu || !$version_bekannt ? '' : ' gut' ?>"><?= $version_neu ? 'Version ' . e($version_neu) . ' ist da' : ($version_bekannt ? 'Aktuell' : 'Noch nicht geprüft') ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
    <li><a class="zeile" href="/admin/wartung.php">
        <span class="zeilensymbol"><?= symbol('einstellungen') ?></span>
        <span class="haupt"><strong>Wartungsmodus</strong><span class="hilfe">Die Website für Besucher vorübergehend schließen</span></span>
        <span class="neben"><span class="marker<?= wartung_aktiv() ? '' : ' gut' ?>"><?= wartung_aktiv() ? 'Eingeschaltet' : 'Aus' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
    <li><a class="zeile" href="/admin/ueberwachung.php">
        <span class="zeilensymbol"><?= symbol('ansehen') ?></span>
        <span class="haupt"><strong>Überwachung</strong><span class="hilfe">Einem anderen Backend zeigen, ob hier alles läuft</span></span>
        <span class="neben"><span class="marker<?= ueberwachung() ? ' gut' : '' ?>"><?= ueberwachung() ? 'Erlaubt' : 'Aus' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
    <li><a class="zeile" href="/admin/websites.php">
        <span class="zeilensymbol"><?= symbol('startseite') ?></span>
        <span class="haupt"><strong>Websites</strong><span class="hilfe">Andere Websites von hier aus im Blick behalten</span></span>
        <?= symbol('weiter') ?>
    </a></li>
</ul>
<section class="karte">
    <h2>PHP <?= e(PHP_VERSION) ?><span class="marker<?= $php['gut'] ? ' gut' : '' ?>"><?= $php['schild'] ?></span></h2>
    <p><?= e($php['text']) ?></p>
    <p class="hilfe">Getestet mit PHP <?= php_empfohlen() ?>.</p>
</section>
<section class="karte" id="pruefung">
    <h2>Systemprüfung<span class="marker<?= $offen ? '' : ' gut' ?>"><?= $offen ? $offen . ' offen' : 'Alles in Ordnung' ?></span></h2>
    <ul class="fehlliste">
<?php foreach ($punkte as [$gut, $name, $text]): ?>
        <li><span><strong><?= e($name) ?></strong><br><span class="hilfe"><?= e($text) ?></span></span><span class="marker<?= $gut ? ' gut' : '' ?>"><?= $gut ? 'In Ordnung' : 'Prüfen' ?></span></li>
<?php endforeach; ?>
    </ul>
</section>
<section class="karte" id="fehler">
    <h2>Letzte Fehler<?= $letzte ? '' : '<span class="marker gut">Keine</span>' ?></h2>
<?php if (!$letzte): ?>
    <p>In den letzten <?= FEHLER_TAGE ?> Tagen ist nichts schiefgegangen.</p>
<?php else: ?>
    <p>Technische Meldungen der letzten <?= FEHLER_TAGE ?> Tage. Sie helfen dem, der die Website betreut.</p>
    <ul class="fehlliste">
<?php foreach ($letzte as $eintrag): ?>
        <li><span><strong><?= e($eintrag['text']) ?></strong><br><span class="hilfe"><?= date('d.m.Y, H:i', $eintrag['zeit']) ?> Uhr, <?= e($eintrag['seite']) ?><br><?= e($eintrag['ort']) ?></span></span><?= $eintrag['anzahl'] > 1 ? '<span class="marker">' . $eintrag['anzahl'] . '×</span>' : '' ?></li>
<?php endforeach; ?>
    </ul>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf klein zweitrangig weg" name="aktion" value="fehler-leeren"><?= symbol('loeschen') ?>Liste leeren</button>
    </form>
<?php endif; ?>
</section>
<section class="karte">
    <h2>Automatische Sicherungen<?= sicherung_fehlt() ? '<span class="marker">Keine aktuelle</span>' : '<span class="marker gut">Aktiv</span>' ?></h2>
    <p>Einmal am Tag und vor jedem Update werden alle Texte und Einstellungen gesichert und <?= SICHERUNG_TAGE ?> Tage aufbewahrt. Gelöschte Bilder und Dateien bleiben genauso lange erhalten.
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
    <p>Lädt eine ZIP-Datei mit Inhalten, Bildern, Dateien, Anfragen, Einstellungen und Konten herunter, dazu die Buchhaltung mit allen Belegen.
        Bewahre sie sicher auf: Sie enthält auch vertrauliche Daten.</p>
    <p>Nicht dabei sind das Passwort für den E-Mail-Versand, die Schlüssel von Stripe und der Code für die Überwachung. Nach dem Zurückspielen richtest du sie neu ein.
        Auch das Design der Website ist nicht enthalten, es liegt in ihrem Repository.</p>
<?php if ($fehlt): ?>
    <p class="meldung fehler" role="alert">Diese Sicherung wird nicht vollständig: <?= count($fehlt) === 1 ? 'Eine Datei fehlt oder ist' : count($fehlt) . ' Dateien fehlen oder sind' ?> auf dem Server beschädigt.
        Welche, steht oben unter <a href="#pruefung">Systemprüfung</a> und in der ZIP-Datei. Lösche deshalb ältere Sicherungen noch nicht.</p>
<?php endif; ?>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="sichern">
    <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
<?php formularfeld('aktuell', 'Dein Passwort zur Bestätigung', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']); ?>
    <button class="knopf">Sicherung herunterladen</button>
</form>
<?php admin_fuss();
