<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
$benutzer = anmeldung_verlangen(bereich: 'update');

$fehler = null;
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$hier = '/admin/update.php';

if (eingabe('aktion') === 'pruefen') {
    version_pruefen();
    hinweis_setzen(version_stand()['fehler'] ?: (neue_version() ? 'Es gibt eine neue Version.' : 'Du hast die neueste Version.'));
    weiterleiten($hier);
} elseif (eingabe('aktion') === 'einspielen') {
    $version = neue_version();
    $fehler = match (true) {
        $version === null => 'Du hast schon die neueste Version.',
        // Nur die Version einspielen, die auf der Seite stand.
        eingabe('version') !== $version => 'Inzwischen gibt es eine andere neue Version. Bitte sieh dir die Neuerungen noch einmal an.',
        !anmeldeversuch_erlaubt($benutzer['email'], $ip) => ZU_VIELE_VERSUCHE,
        !password_verify(eingabe('aktuell'), $benutzer['passwort_hash']) => 'Das Passwort ist falsch.',
        default => null,
    };
    if ($fehler === null) {
        versuche_vergessen($benutzer['email'], $ip);
        protokollieren('Update gestartet', 'Von ' . VERSION . ' auf ' . $version);
        try {
            update_einspielen($version);
            hinweis_setzen('Version ' . $version . ' ist eingespielt.');
            weiterleiten($hier);
        } catch (UpdateFehler $problem) {
            $fehler = $problem->getMessage();
            protokollieren('Update nicht eingespielt', $fehler);
        }
    }
}

$stand = version_stand();
$neu = neue_version();
$bekannt = $stand['version'] !== '';
$hindernis = $neu ? update_hindernis() : '';

admin_kopf('Updates', zurueck: ist_admin() ? ['/admin/system.php', 'Zurück zu System'] : null);
fehlermeldung($fehler);
?>
<section class="karte">
    <h2>Version <?= VERSION ?><span class="marker<?= $bekannt && !$neu ? ' gut' : '' ?>"><?= $neu ? 'Update verfügbar' : ($bekannt ? 'Aktuell' : 'Noch nicht geprüft') ?></span></h2>
    <p><?= $neu ? 'Version ' . e($neu) . ' ist da.' : ($bekannt ? 'Du hast die neueste Version.' : 'Die neueste Version ist noch nicht bekannt.') ?></p>
<?php if ($stand['fehler'] !== ''): ?>
    <p class="feldfehler">Die letzte Prüfung hat nicht geklappt. <?= e($stand['fehler']) ?></p>
<?php endif; ?>
    <p class="hilfe"><?= $stand['geprueft'] ? 'Zuletzt geprüft am ' . date('d.m.Y, H:i', $stand['geprueft']) . ' Uhr. ' : '' ?>Das Backend sieht einmal am Tag nach neuen Versionen. Es spielt nie von selbst etwas ein.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="pruefen">Jetzt prüfen</button>
    </form>
</section>
<?php if ($neu && ($punkte = neuerungen($stand['neuerungen']))): ?>
<section class="karte">
    <h2>Neuerungen</h2>
<?php foreach ($punkte as $version => $liste): ?>
    <h3>Version <?= e($version) ?></h3>
    <ul><?php foreach ($liste as $punkt) { echo '<li>' . e($punkt) . '</li>'; } ?></ul>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php if ($hindernis !== ''): ?>
<div class="tipp"><p><strong>Einspielen geht hier nicht</strong><br><?= e($hindernis) ?></p></div>
<?php elseif ($neu): ?>
<form method="post" class="karte">
    <h2>Update einspielen</h2>
    <p>Vorher wird eine Sicherung angelegt. Inhalte, Bilder und Design bleiben unverändert. Danach ruft das Backend jede Seite einmal auf. Läuft eine nicht mehr, kommt die jetzige Version zurück.</p>
    <p class="hilfe">Das dauert meist weniger als eine Minute. Besucher sehen solange einen kurzen Hinweis. Lass diese Seite offen.</p>
    <?= csrf_feld() ?>
    <input type="hidden" name="version" value="<?= e($neu) ?>">
    <input type="text" name="email" value="<?= e($benutzer['email']) ?>" autocomplete="username" hidden>
<?php formularfeld('aktuell', 'Dein Passwort zur Bestätigung', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'current-password']); ?>
    <button class="knopf" name="aktion" value="einspielen">Auf Version <?= e($neu) ?> aktualisieren</button>
</form>
<?php endif;
admin_fuss();
