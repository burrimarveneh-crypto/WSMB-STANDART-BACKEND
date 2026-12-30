<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

if (eingabe('aktion') === 'erlauben') {
    $_SESSION['ueberwachungscode'] = ueberwachung_erlauben();
    protokollieren('Überwachung erlaubt', 'Neuer Code');
    weiterleiten('/admin/ueberwachung.php');
} elseif (eingabe('aktion') === 'beenden') {
    ueberwachung_beenden();
    protokollieren('Überwachung beendet');
    hinweis_setzen('Die Überwachung ist aus. Der Code gilt nicht mehr.');
    weiterleiten('/admin/ueberwachung.php');
}
$code = $_SESSION['ueberwachungscode'] ?? null;
unset($_SESSION['ueberwachungscode']);
$an = ueberwachung();
$abgefragt = ueberwachung_datei('ueberwachung-stand.json')['abgefragt'] ?? 0;

admin_kopf('Überwachung', zurueck: ['/admin/system.php', 'Zurück zu System']);
?>
<?php if ($code !== null): ?>
<section class="karte">
    <h2>Dein Code</h2>
    <p>Kopiere ihn jetzt, er wird nur dieses eine Mal angezeigt. Füge ihn im anderen Backend unter „Websites“ ein.</p>
    <p class="befehl"><code><?= e($code) ?></code></p>
</section>
<?php endif; ?>
<section class="karte">
    <h2>Diese Website überwachen lassen<span class="marker<?= $an ? ' gut' : '' ?>"><?= $an ? 'Erlaubt' : 'Aus' ?></span></h2>
    <p>Ein anderes <?= PRODUKT ?> sieht dann, ob diese Website läuft und ob etwas zu tun ist.</p>
    <p>Mit dem Code lässt sich nur lesen: Version, PHP, letzte Sicherung, Zahl der Fehler, offene Punkte der Systemprüfung und Wartungsmodus. Kundendaten, Anfragen und Inhalte gehören nicht dazu.</p>
<?php if ($an): ?>
    <p class="hilfe">Erlaubt seit <?= date('d.m.Y', $an['seit']) ?>. <?= $abgefragt ? 'Zuletzt abgefragt am ' . date('d.m.Y, H:i', $abgefragt) . ' Uhr.' : 'Noch nicht abgefragt.' ?></p>
<?php endif; ?>
    <form method="post" class="knopfreihe">
        <?= csrf_feld() ?>
        <button class="knopf<?= $an ? ' zweitrangig' : '' ?>" name="aktion" value="erlauben"><?= $an ? 'Neuen Code erstellen' : 'Überwachung erlauben' ?></button>
<?php if ($an): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="beenden">Überwachung beenden</button>
<?php endif; ?>
    </form>
<?php if ($an): ?>
    <p class="hilfe">Mit einem neuen Code gilt der alte nicht mehr.</p>
<?php endif; ?>
</section>
<?php admin_fuss();
