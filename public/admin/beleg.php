<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
$beleg = beleg_laden($firma['id'], (int) aus_adresse('id')) ?? weiterleiten('/admin/belege.php');
$problem = null;
if (eingabe('aktion') === 'loeschen') {
    $problem = buch_versuchen(fn () => beleg_loeschen($firma['id'], $beleg['id']));
    if ($problem === null) {
        hinweis_setzen('Der Beleg ist gelöscht.');
        weiterleiten('/admin/belege.php');
    }
}
$daten = $beleg['daten'];
$fach = isset(beleg_vorschlag($firma['id'], $beleg)['zeilen']);
$buchungen = array_filter(array_map(fn (int $id): ?array => buchung_laden($firma['id'], $id), buch_abfrage('SELECT buchung FROM belegzuordnung WHERE beleg = ? ORDER BY buchung', [$beleg['id']])->fetchAll(PDO::FETCH_COLUMN)));
$ziel = '&amp;beleg=' . $beleg['id'];
admin_kopf('Beleg ' . $beleg['id'], zurueck: ['/admin/belege.php', 'Zurück zu den Belegen']);
fehlermeldung($problem); ?>
<div<?= dateiendung($beleg['name']) === 'xml' ? '' : ' class="mitbeleg"' ?>>
<div>
<?php beleg_angaben($beleg); ?>
<?php if ($buchungen): ?>
<section class="karte">
    <h2>Gebucht</h2>
    <ul class="liste">
<?php foreach ($buchungen as $buchung): ?>
        <li><a class="zeile" href="/admin/buchung.php?id=<?= $buchung['id'] ?>">
            <span class="haupt"><strong><?= e($buchung['text']) ?></strong><span class="hilfe"><?= tag_text($buchung['datum']) ?></span></span>
            <span class="neben"><?= buchung_marker($buchung) ?></span><?= symbol('weiter') ?>
        </a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php else: ?>
<div class="knopfreihe">
<?php if ($fach): ?>
    <a class="knopf" href="/admin/buchen.php?art=fach<?= $ziel ?>">Buchen</a>
<?php else: ?>
    <a class="knopf" href="/admin/buchen.php?art=ausgabe<?= $ziel ?>">Als Ausgabe buchen</a>
    <a class="knopf zweitrangig" href="/admin/buchen.php?art=einnahme<?= $ziel ?>">Als Einnahme buchen</a>
<?php endif; ?>
</div>
<form method="post" class="knopfreihe">
    <?= buch_felder($firma) ?>
    <button class="knopf zweitrangig weg" name="aktion" value="loeschen"><?= symbol('loeschen') ?>Beleg löschen</button>
</form>
<p class="hilfe"><?= $fach ? ($daten['gutschrift'] ? 'Eine Gutschrift' : 'Eine Rechnung mit mehreren Steuersätzen') . ' öffnet sich in der Fachansicht, die Beträge sind schon eingetragen. ' : '' ?>Gehört der Beleg zu einer Buchung, die es schon gibt, öffne die Buchung und füge ihn dort hinzu.</p>
<?php endif; ?>
</div>
<?php beleg_vorschau($beleg); ?>
</div>
<?php admin_fuss();
