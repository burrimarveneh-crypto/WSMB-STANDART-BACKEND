<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

$jahr = buch_zeitraum($firma['id'])['jahr'];
$bilanz = bilanz_berechnen($firma['id'], $jahr);
$guv = guv_berechnen($firma['id'], $jahr);
$konten = buchkonten($firma['id']);
$abschluss = abschluss_zu_jahr($jahr['id']);
$entwuerfe = buchentwuerfe_zahl($firma['id'], $jahr['beginn'], $jahr['ende']);
$vergleich = $bilanz['vergleich'];
$spalten = $vergleich ? 3 : 2;
$zellen = fn (array $betraege, string $art = 'td'): string => implode('', array_map(fn (int $cent): string => '<' . $art . ' class="zahl">' . betrag_text($cent) . '</' . $art . '>', $vergleich ? $betraege : [$betraege[0]]));
$kopf = '<thead><tr><th>Bezeichnung</th><th class="zahl">' . buchjahr_name($jahr) . '</th>' . ($vergleich ? '<th class="zahl">Vorjahr</th>' : '') . '</tr></thead>';
$konto = fn (int $id, string $name): string => '<a href="/admin/buchkonten.php?id=' . $id . '&amp;jahr=' . $jahr['id'] . '">' . e($name) . '</a>';
// Zusammengefasste Zeilen haben kein eigenes Konto.
$ziele = ['3000' => '/admin/buchkonten.php?jahr=' . $jahr['id'], '9999' => '#guv'];
admin_kopf('Bilanz', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen']);
buch_jahreswahl($firma['id'], $jahr, 'bilanz.php');
if ($jahr['gewinn'] !== 'bilanz'): ?>
<div class="tipp"><p><strong>Für dieses Geschäftsjahr brauchst du keine Bilanz</strong><br>Es läuft als Einnahmenüberschussrechnung. Du siehst die Bilanz hier nur zum Überblick.</p></div>
<?php endif;
if ($bilanz['unklar']): ?>
<section class="karte">
    <h2>Bitte prüfen</h2>
    <p>Diese Konten sind nicht ausgeglichen: <?= implode(', ', array_map($konto, array_keys($bilanz['unklar']), $bilanz['unklar'])) ?>. Buche ihren Stand auf das Konto um, zu dem er gehört. Anfangsbestände gehören meistens zum Eigenkapital.</p>
</section>
<?php endif; ?>
<section class="karte">
    <h2><?= tag_text($jahr['ende']) ?><span class="marker<?= $abschluss ? ' gut' : '' ?>"><?= $abschluss ? 'Abgeschlossen' : 'Vorläufig' ?></span></h2>
    <dl class="kennzahlen">
        <div><dt>Vermögen</dt><dd><?= betrag_text($bilanz['summen']['aktiva'][0]) ?> €</dd></div>
        <div><dt>Eigenkapital</dt><dd><?= betrag_text(array_sum(array_column(array_filter($bilanz['zeilen'], fn (array $zeile): bool => $zeile['abschnitt'] === 'A. Eigenkapital'), 'betrag'))) ?> €</dd></div>
        <div><dt><?= $guv['ergebnis'][0] < 0 ? 'Verlust' : 'Gewinn' ?></dt><dd><?= betrag_text(abs($guv['ergebnis'][0])) ?> €</dd></div>
    </dl>
    <p class="hilfe">Unter „Aktiva“ steht, was der Firma gehört, unter „Passiva“, woher das Geld dafür kommt. Beide Seiten sind immer gleich.<?= $entwuerfe ? ' ' . ($entwuerfe === 1 ? 'Ein Entwurf ist' : $entwuerfe . ' Entwürfe sind') . ' noch nicht enthalten.' : '' ?></p>
</section>
<?php if (!$bilanz['zeilen']): ?>
<div class="leer">
    <?= symbol('rechtliches') ?>
    <h2>Noch nichts gebucht</h2>
    <p>Bis zum Ende dieses Geschäftsjahrs gibt es keine festen Buchungen.</p>
</div>
<?php else: ?>
<div class="bilanzseiten">
<?php foreach (BILANZ_AUFBAU as $seite => $abschnitte): ?>
<div class="tabelle"><table class="buchtabelle">
    <caption><?= BILANZ_SEITEN[$seite] ?></caption>
    <?= $kopf ?>

<?php foreach (array_keys($abschnitte) as $abschnitt):
        $teil = array_filter($bilanz['zeilen'], fn (array $zeile): bool => $zeile['seite'] === $seite && $zeile['abschnitt'] === $abschnitt);
        if (!$teil) {
            continue;
        }
        $gruppe = ''; ?>
    <tbody>
        <tr class="gruppe"><th scope="rowgroup"><?= $abschnitt ?></th><?= $zellen([array_sum(array_column($teil, 'betrag')), array_sum(array_column($teil, 'vorjahr'))], 'th') ?></tr>
<?php foreach ($teil as $zeile):
            if ($zeile['gruppe'] !== $gruppe):
                $gruppe = $zeile['gruppe']; ?>
        <tr><td colspan="<?= $spalten ?>" class="hilfe"><?= $gruppe ?></td></tr>
<?php endif; ?>
        <tr><td><?= $zeile['konto'] ? $konto($zeile['konto'], $zeile['name']) : (isset($ziele[$zeile['nummer']]) ? '<a href="' . $ziele[$zeile['nummer']] . '">' . $zeile['name'] . '</a>' : $zeile['name']) ?></td><?= $zellen([$zeile['betrag'], $zeile['vorjahr']]) ?></tr>
<?php endforeach; ?>
    </tbody>
<?php endforeach; ?>
    <tfoot><tr><th>Summe</th><?= $zellen($bilanz['summen'][$seite], 'th') ?></tr></tfoot>
</table></div>
<?php endforeach; ?>
</div>
<?php endif;
if ($guv['zeilen']): ?>
<div class="tabelle" id="guv"><table class="buchtabelle">
    <caption>Gewinn- und Verlustrechnung</caption>
    <?= $kopf ?>

<?php foreach ($guv['zeilen'] as $name => $zeile): ?>
    <tbody>
        <tr class="gruppe"><th scope="rowgroup"><?= $name ?></th><?= $zellen($zeile['summe'], 'th') ?></tr>
<?php foreach ($zeile['konten'] as $id => $summe): ?>
        <tr><td><?= $konto($id, $konten[$id]['name']) ?></td><?= $zellen($summe) ?></tr>
<?php endforeach; ?>
    </tbody>
<?php endforeach; ?>
    <tfoot><tr><th><?= $guv['ergebnis'][0] < 0 ? 'Verlust' : 'Gewinn' ?></th><?= $zellen($guv['ergebnis'], 'th') ?></tr></tfoot>
</table></div>
<?php endif; ?>
<p class="hilfe">Die Gliederung ist einfach gehalten. Sie ist ein Überblick und eine Vorlage für dein Steuerbüro. Das Finanzamt verlangt eine Bilanz elektronisch in einem eigenen Format, das erzeugt das Backend nicht.</p>
<?php admin_fuss();
