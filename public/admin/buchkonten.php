<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Summen- und Saldenliste. Mit id das Kontenblatt eines Kontos.
const KONTENBLATT_PRO_SEITE = 100;
$zeitraum = buch_zeitraum($firma['id']);
$konto = aus_adresse('id') === '' ? null : (buchkonto_laden($firma['id'], (int) aus_adresse('id')) ?? weiterleiten('/admin/buchkonten.php'));
$adresse = http_build_query(buch_zeitraum_adresse($zeitraum));
$entwuerfe = (int) buch_abfrage("SELECT COUNT(*) FROM buchungen WHERE firma = ? AND status = 'entwurf' AND datum BETWEEN ? AND ?", [$firma['id'], $zeitraum['von'], $zeitraum['bis']])->fetchColumn();

if ($konto) {
    $seite = max(1, min(100000, (int) aus_adresse('seite')));
    [$anfang, $zeilen, $anzahl, $ende] = kontenblatt($konto, $zeitraum['jahr']['beginn'], $zeitraum['von'], $zeitraum['bis'], KONTENBLATT_PRO_SEITE, ($seite - 1) * KONTENBLATT_PRO_SEITE);
    admin_kopf($konto['nummer'] . ' ' . $konto['name'], zurueck: ['/admin/buchkonten.php?' . $adresse, 'Zurück zu allen Konten']);
} else {
    $zeilen = saldenliste($firma['id'], $zeitraum['jahr']['beginn'], $zeitraum['von'], $zeitraum['bis']);
    admin_kopf('Konten');
    buch_reiter('buchkonten', $firma);
} ?>
<form method="get" class="suchleiste">
<?php if ($konto): ?>
    <input type="hidden" name="id" value="<?= $konto['id'] ?>">
<?php endif; ?>
<?php buch_zeitraum_felder($zeitraum); ?>
    <button class="knopf zweitrangig">Anzeigen</button>
</form>
<?php if ($entwuerfe): ?>
<p class="hilfe"><?= $entwuerfe === 1 ? 'Ein Entwurf ist' : $entwuerfe . ' Entwürfe sind' ?> hier noch nicht enthalten.</p>
<?php endif; ?>
<?php if ($konto): ?>
<p class="hilfe"><?= e(BUCHKONTO_ARTEN[$konto['art']][0]) ?>. Es wächst im <?= konto_seite($konto) === 'soll' ? 'Soll' : 'Haben' ?>, ein Minus beim Saldo steht für die andere Seite.</p>
<div class="tabelle"><table class="buchtabelle">
    <thead><tr><th>Datum</th><th>Buchung</th><th>Text</th><th>Gegenkonto</th><th class="zahl">Soll</th><th class="zahl">Haben</th><th class="zahl">Saldo</th></tr></thead>
    <tbody>
        <tr><td><?= $seite === 1 ? tag_text($zeitraum['von']) : '' ?></td><td></td><td><?= $seite === 1 ? 'Anfangsbestand' : 'Übertrag' ?></td><td></td><td></td><td></td><td class="zahl"><?= betrag_text($anfang) ?></td></tr>
<?php foreach ($zeilen as $zeile): ?>
        <tr><td><?= tag_text($zeile['datum']) ?></td><td><a href="/admin/buchung.php?id=<?= $zeile['buchung'] ?>">Nr. <?= $zeile['nummer'] ?></a><?= $zeile['belegnummer'] === '' ? '' : '<br><span class="hilfe">' . e($zeile['belegnummer']) . '</span>' ?></td>
            <td><?= e($zeile['buchungstext']) ?><?= $zeile['text'] === '' ? '' : '<br><span class="hilfe">' . e($zeile['text']) . '</span>' ?></td><td><?= e(str_replace(',', ', ', (string) $zeile['gegenkonten'])) ?></td>
            <td class="zahl"><?= $zeile['soll'] ? betrag_text($zeile['soll']) : '' ?></td><td class="zahl"><?= $zeile['haben'] ? betrag_text($zeile['haben']) : '' ?></td><td class="zahl"><?= betrag_text($zeile['saldo']) ?></td></tr>
<?php endforeach; ?>
    </tbody>
    <tfoot><tr><th></th><th></th><th colspan="4">Endbestand am <?= tag_text($zeitraum['bis']) ?></th><th class="zahl"><?= betrag_text($ende) ?></th></tr></tfoot>
</table></div>
<?php blaettern('/admin/buchkonten.php', ['id' => $konto['id']] + buch_zeitraum_adresse($zeitraum), $seite, (int) ceil($anzahl / KONTENBLATT_PRO_SEITE)); ?>
<?php elseif (!$zeilen): ?>
<div class="leer">
    <?= symbol('buchhaltung') ?>
    <h2>Noch keine festen Buchungen</h2>
    <p>Sobald du Buchungen festschreibst, stehen hier alle Konten mit ihren Summen.</p>
</div>
<?php else:
    $summe = fn (string $feld): int => array_sum(array_column($zeilen, $feld)); ?>
<div class="tabelle"><table class="buchtabelle">
    <caption>Summen- und Saldenliste vom <?= tag_text($zeitraum['von']) ?> bis <?= tag_text($zeitraum['bis']) ?></caption>
    <thead><tr><th>Konto</th><th>Name</th><th class="zahl">Anfangssaldo</th><th class="zahl">Soll</th><th class="zahl">Haben</th><th class="zahl">Endsaldo</th></tr></thead>
    <tbody>
<?php foreach ($zeilen as $zeile): ?>
        <tr><td><?= $zeile['id'] ? '<a href="/admin/buchkonten.php?id=' . $zeile['id'] . '&amp;' . e($adresse) . '">' . e($zeile['nummer']) . '</a>' : '' ?></td><td><?= e($zeile['name']) ?></td>
            <td class="zahl"><?= saldo_text($zeile['anfang']) ?></td><td class="zahl"><?= betrag_text($zeile['soll']) ?></td><td class="zahl"><?= betrag_text($zeile['haben']) ?></td><td class="zahl"><?= saldo_text($zeile['ende']) ?></td></tr>
<?php endforeach; ?>
    </tbody>
    <tfoot><tr><th></th><th>Summe</th><th class="zahl"><?= saldo_text($summe('anfang')) ?></th><th class="zahl"><?= betrag_text($summe('soll')) ?></th><th class="zahl"><?= betrag_text($summe('haben')) ?></th><th class="zahl"><?= saldo_text($summe('ende')) ?></th></tr></tfoot>
</table></div>
<p class="hilfe">S steht für Soll, H für Haben. Die Liste geht auf, wenn Soll und Haben gleich sind und beide Salden zusammen 0,00 ergeben.</p>
<?php endif;
admin_fuss();
