<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

const JOURNAL_PRO_SEITE = 50;
$zeitraum = buch_zeitraum($firma['id']);
$konten = buchkonten($firma['id']);
$filter = ['von' => $zeitraum['von'], 'bis' => $zeitraum['bis'], 'konto' => isset($konten[(int) aus_adresse('konto')]) ? (int) aus_adresse('konto') : 0,
    'suche' => mb_substr(trim(aus_adresse('suche')), 0, 100), 'stand' => in_array(aus_adresse('stand'), BUCHUNG_STAENDE, true) ? aus_adresse('stand') : ''];
$seite = max(1, min(100000, (int) aus_adresse('seite')));
[$buchungen, $anzahl, $soll, $haben] = journal($firma['id'], $filter, JOURNAL_PRO_SEITE, ($seite - 1) * JOURNAL_PRO_SEITE);
$seiten = (int) ceil($anzahl / JOURNAL_PRO_SEITE);
if ($seite > 1 && $seite > $seiten) {
    $seite = max(1, $seiten);
    [$buchungen] = journal($firma['id'], $filter, JOURNAL_PRO_SEITE, ($seite - 1) * JOURNAL_PRO_SEITE);
}
$benutzt = array_flip(buch_abfrage('SELECT DISTINCT konto FROM zeilen')->fetchAll(PDO::FETCH_COLUMN));

admin_kopf('Journal');
buch_reiter('journal', $firma); ?>
<form method="get" class="suchleiste">
<?php buch_zeitraum_felder($zeitraum); ?>
    <select name="konto" aria-label="Konto">
        <option value="">Alle Konten</option>
<?php foreach (array_intersect_key($konten, $benutzt) as $id => $konto): ?>
        <option value="<?= $id ?>"<?= $id === $filter['konto'] ? ' selected' : '' ?>><?= e($konto['nummer'] . ' ' . $konto['name']) ?></option>
<?php endforeach; ?>
    </select>
    <select name="stand" aria-label="Stand">
        <option value="">Jeder Stand</option>
<?php foreach (BUCHUNG_STAENDE as $stand): ?>
        <option<?= $stand === $filter['stand'] ? ' selected' : '' ?>><?= $stand ?></option>
<?php endforeach; ?>
    </select>
    <input type="search" name="suche" value="<?= e($filter['suche']) ?>" placeholder="Text, Beleg oder Nummer" aria-label="Suchen">
    <button class="knopf zweitrangig">Anzeigen</button>
</form>
<?php if (!$buchungen): ?>
<p>In dieser Auswahl gibt es keine Buchungen.</p>
<?php else: ?>
<p class="hilfe"><?= $anzahl === 1 ? 'Eine Buchung' : number_format($anzahl, 0, ',', '.') . ' Buchungen' ?>, zusammen Soll <?= betrag_text($soll) ?> € und Haben <?= betrag_text($haben) ?> €.</p>
<div class="tabelle"><table class="journal">
    <thead><tr><th>Buchung</th><th>Datum</th><th>Beleg</th><th>Text</th><th>Konto</th><th class="zahl">Soll</th><th class="zahl">Haben</th></tr></thead>
<?php foreach ($buchungen as $buchung): ?>
    <tbody>
<?php foreach ($buchung['zeilen'] as $i => $zeile): ?>
        <tr>
<?php if ($i === 0): ?>
            <td><a href="/admin/buchung.php?id=<?= $buchung['id'] ?>"><?= $buchung['nummer'] ? 'Nr. ' . $buchung['nummer'] : 'Entwurf' ?></a><?= in_array(buchung_stand($buchung), ['Storno', 'Storniert'], true) ? '<br>' . buchung_marker($buchung) : '' ?></td>
            <td><?= tag_text($buchung['datum']) ?></td><td class="beleg"><?= e($buchung['belegnummer']) ?></td><td><?= e($buchung['text']) ?></td>
<?php else: ?>
            <td></td><td></td><td></td><td><?= e($zeile['text']) ?></td>
<?php endif; ?>
            <td><?= e($zeile['konto_nummer'] . ' ' . $zeile['konto_name']) ?><?= $zeile['schluessel_text'] === '' || $zeile['steuer'] ? '' : ' <span class="hilfe">' . e(strtok($zeile['schluessel_text'], ' ')) . '</span>' ?></td>
            <td class="zahl"><?= $zeile['soll'] ? betrag_text($zeile['soll']) : '' ?></td><td class="zahl"><?= $zeile['haben'] ? betrag_text($zeile['haben']) : '' ?></td>
        </tr>
<?php endforeach; ?>
    </tbody>
<?php endforeach; ?>
</table></div>
<?php blaettern('/admin/journal.php', buch_zeitraum_adresse($zeitraum) + array_filter(['konto' => $filter['konto'], 'suche' => $filter['suche'], 'stand' => $filter['stand']]), $seite, $seiten); ?>
<?php endif;
admin_fuss();
