<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kundenbereich');

$offen = kundenbereich_offen();
$fehlt = array_filter([
    'Das Design der Website hat noch keine Seite dafür. Wie das geht, steht in DESIGN.md.' => kundenbereich_seite() === null,
    'Er ist noch ausgeschaltet. Das änderst du unter „Einstellungen“.' => einstellung('kundenbereich_an') !== '1',
    'Der E-Mail-Versand ist nicht eingerichtet. Ohne ihn bekommt niemand einen Code zum Anmelden.' . (ist_admin() ? '' : ' Einrichten kann ihn ein Administrator.') => mail_einstellungen() === null,
]);
$akten = [];
foreach (abfrage('SELECT DISTINCT kunde FROM kundenzugaenge')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $akten[$id] = kunde_laden($id);
}
uasort($akten, fn (array $a, array $b): int => strnatcasecmp(kunde_name($a), kunde_name($b)));

admin_kopf('Kundenbereich', aktion: leitet_team() ? '<a class="knopf zweitrangig" href="/admin/kundenbereich-einstellungen.php">' . symbol('einstellungen') . 'Einstellungen</a>' : '');
kunden_reiter('kundenbereich');
if ($fehlt): ?>
<div class="tipp">
    <div><strong>Der Kundenbereich ist noch nicht erreichbar</strong>
        <ul><li><?= implode('</li><li>', array_map(e(...), array_keys($fehlt))) ?></li></ul></div>
</div>
<?php endif; ?>
<?php if ($offen): ?>
<section class="karte">
    <h2>Wartet auf dich</h2>
    <ul class="liste">
<?php foreach ($offen as $id => $was): ?>
        <li><a class="zeile" href="<?= kunde_adresse($id, $was['nachrichten'] ? 'nachrichten' : 'kundenbereich') ?>">
            <span class="zeilensymbol"><?= symbol('anfragen') ?></span>
            <span class="haupt"><strong><?= e(kunde_name(kunde_laden($id))) ?></strong><span class="hilfe"><?= implode(', ', array_filter([
                $was['nachrichten'] ? ($was['nachrichten'] === 1 ? '1 neue Nachricht' : $was['nachrichten'] . ' neue Nachrichten') : '', $was['daten'] ? ($was['nachrichten'] ? 'neue Kontaktdaten' : 'Neue Kontaktdaten') : ''])) ?></span></span>
            <?= symbol('weiter') ?>
        </a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php if ($akten): ?>
<h2>Zugänge</h2>
<ul class="liste">
<?php foreach ($akten as $id => $kunde): $gueltig = array_filter(kundenzugaenge($kunde), fn (array $zugang): bool => $zugang['gilt']); ?>
    <li><a class="zeile" href="<?= kunde_adresse($id, 'kundenbereich') ?>">
        <span class="zeilensymbol"><?= symbol('konto') ?></span>
        <span class="haupt"><strong><?= e(kunde_name($kunde)) ?></strong><span class="hilfe"><?= e(implode(', ', array_column($gueltig, 'email'))) ?></span></span>
        <span class="neben"><span class="marker<?= $gueltig ? ' gut' : '' ?>"><?= $gueltig ? 'Aktiv' : 'Kein gültiger Zugang' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<div class="leer">
    <?= symbol('konto') ?>
    <h2>Noch keine Zugänge</h2>
    <p>Einen Zugang vergibst du in der Akte unter „Kundenbereich“.</p>
</div>
<?php endif;
admin_fuss();
