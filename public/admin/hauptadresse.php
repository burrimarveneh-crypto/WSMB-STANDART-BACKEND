<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'suchmaschinen');

$hier = aktueller_host();
$andere = adresse_mit_oder_ohne_www($hier);
$haupt = hauptadresse();

if (eingabe('aktion') === 'festlegen' && $andere !== null) {
    // Nur die Adresse, unter der das Backend gerade läuft: So ist sicher, dass sie wirklich funktioniert.
    abfrage(
        "INSERT INTO einstellungen (schluessel, wert) VALUES ('hauptadresse', ?) ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert",
        [$hier]
    );
    protokollieren('Hauptadresse festgelegt', $hier);
    hinweis_setzen('Besucher von ' . $andere . ' kommen jetzt automatisch auf ' . $hier . '.');
    weiterleiten('/admin/hauptadresse.php');
} elseif (eingabe('aktion') === 'aufheben') {
    abfrage("DELETE FROM einstellungen WHERE schluessel = 'hauptadresse'");
    protokollieren('Hauptadresse aufgehoben', $haupt);
    hinweis_setzen('Es ist keine Hauptadresse mehr festgelegt.');
    weiterleiten('/admin/hauptadresse.php');
}

admin_kopf('Hauptadresse', zurueck: ['/admin/suchmaschinen.php', 'Zurück zu SEO']);
?>
<p>Eine Website ist oft unter zwei Adressen erreichbar, mit und ohne „www“. Google sieht darin zwei Websites. Mit einer Hauptadresse landen alle Besucher auf derselben.</p>
<section class="karte">
    <h2>Hauptadresse<?= $haupt !== '' ? '<span class="marker gut">Festgelegt</span>' : '' ?></h2>
    <p><strong><?= e($haupt) ?: 'Noch nicht festgelegt' ?></strong></p>
<?php if ($andere === null): ?>
    <p>Gerade läuft das Backend auf einer Testadresse. Festlegen kannst du die Hauptadresse, sobald die Website ihre eigene Domain hat.</p>
<?php elseif ($haupt === $hier): ?>
    <p>Besucher von <?= e($andere) ?> werden hierher geleitet. Das gilt, sobald beide Adressen im Hosting auf diese Website zeigen.</p>
<?php else: ?>
    <p>Du bist gerade auf <strong><?= e($hier) ?></strong>. Soll das die Hauptadresse sein, lege sie hier fest.</p>
<?php endif; ?>
<?php if ($andere !== null && $haupt !== $andere): ?>
    <p class="hilfe">Lieber <?= e($andere) ?>? Dann öffne das Backend dort, melde dich an und lege sie dort fest. Öffnet es sich nicht, muss die Adresse erst im Hosting eingerichtet werden.</p>
<?php endif; ?>
    <form method="post" class="knopfreihe">
        <?= csrf_feld() ?>
<?php if ($andere !== null && $haupt !== $hier): ?>
        <button class="knopf" name="aktion" value="festlegen"><?= e($hier) ?> festlegen</button>
<?php endif; ?>
<?php if ($haupt !== ''): ?>
        <button class="knopf zweitrangig" name="aktion" value="aufheben">Aufheben</button>
<?php endif; ?>
    </form>
</section>
<?php admin_fuss();
