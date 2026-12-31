<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

$zeitraum = buch_zeitraum($firma['id']);
$jahr = $zeitraum['jahr'];
$konten = buchkonten($firma['id']);
// Derselbe Zeitraum ein Jahr früher. Endet er am Monatsletzten, gilt das auch für das Vorjahr.
$frueher = [date('Y-m-d', strtotime($zeitraum['von'] . ' -1 year')), date('Y-m-t', strtotime(substr($zeitraum['bis'], 0, 8) . '01 -1 year'))];
$summen = erfolg_summen($firma['id'], [[$zeitraum['von'], $zeitraum['bis']], $frueher]);
$gruppen = [];
$gesamt = ['ertrag' => [0, 0], 'aufwand' => [0, 0]];
foreach ($konten as $id => $konto) {
    if (isset($summen[$id]) && $summen[$id] !== [0, 0]) {
        $gruppen[$konto['art']][$konto['kategorie']][$id] = $summen[$id];
        $gesamt[$konto['art']][0] += $summen[$id][0];
        $gesamt[$konto['art']][1] += $summen[$id][1];
    }
}
$vergleich = $gesamt['ertrag'][1] !== 0 || $gesamt['aufwand'][1] !== 0;
$ergebnis = [$gesamt['ertrag'][0] - $gesamt['aufwand'][0], $gesamt['ertrag'][1] - $gesamt['aufwand'][1]];
$entwuerfe = buchentwuerfe_zahl($firma['id'], $zeitraum['von'], $zeitraum['bis']);
$adresse = http_build_query(buch_zeitraum_adresse($zeitraum));
$aenderung = function (int $neu, int $alt): string {
    if ($alt <= 0) {
        return '';
    }
    $prozent = (int) round(($neu - $alt) * 100 / $alt);
    return ($prozent > 0 ? '+' : ($prozent < 0 ? '−' : '')) . number_format(abs($prozent), 0, ',', '.') . ' %';
};
admin_kopf('Gewinn', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen']); ?>
<form method="get" class="suchleiste">
<?php buch_zeitraum_felder($zeitraum); ?>
    <button class="knopf zweitrangig">Anzeigen</button>
</form>
<section class="karte">
    <h2><?= tag_text($zeitraum['von']) ?> bis <?= tag_text($zeitraum['bis']) ?></h2>
    <dl class="kennzahlen">
<?php foreach (['Einnahmen' => $gesamt['ertrag'], 'Ausgaben' => $gesamt['aufwand'], $ergebnis[0] < 0 ? 'Verlust' : 'Gewinn' => $ergebnis] as $name => [$jetzt, $vorher]): ?>
        <div><dt><?= $name ?></dt><dd><?= betrag_text($name === 'Verlust' ? -$jetzt : $jetzt) ?> €</dd><?= $vergleich ? '<dd class="hilfe">Vorjahr ' . betrag_text($vorher) . ' €</dd>' : '' ?></div>
<?php endforeach; ?>
    </dl>
    <p class="hilfe">Hier zählt das Datum der Rechnung, Umsatzsteuer ist nicht enthalten.<?= $jahr['gewinn'] === 'euer' ? ' Für das Finanzamt zählt, wann Geld geflossen ist. Das zeigt die <a href="/admin/euer.php?jahr=' . $jahr['id'] . '">Einnahmenüberschussrechnung</a>.' : '' ?><?= $entwuerfe ? ' ' . ($entwuerfe === 1 ? 'Ein Entwurf ist' : $entwuerfe . ' Entwürfe sind') . ' noch nicht enthalten.' : '' ?></p>
</section>
<?php if (!$gruppen): ?>
<div class="leer">
    <?= symbol('analysen') ?>
    <h2>Noch nichts gebucht</h2>
    <p>In diesem Zeitraum gibt es keine festen Buchungen mit Einnahmen oder Ausgaben.</p>
</div>
<?php endif;
foreach (['ertrag' => 'Einnahmen', 'aufwand' => 'Ausgaben'] as $art => $titel):
    if (!isset($gruppen[$art])) {
        continue;
    } ?>
<div class="tabelle"><table class="buchtabelle">
    <caption><?= $titel ?></caption>
    <thead><tr><th>Konto</th><th class="zahl">Betrag</th><?= $vergleich ? '<th class="zahl">Vorjahr</th><th class="zahl">Änderung</th>' : '' ?></tr></thead>
<?php foreach ($gruppen[$art] as $kategorie => $eintraege): ?>
    <tbody>
        <tr class="gruppe"><th scope="rowgroup"><?= e($kategorie) ?></th><th class="zahl"><?= betrag_text(array_sum(array_column($eintraege, 0))) ?></th><?= $vergleich ? '<th class="zahl">' . betrag_text(array_sum(array_column($eintraege, 1))) . '</th><th class="zahl">' . $aenderung(array_sum(array_column($eintraege, 0)), array_sum(array_column($eintraege, 1))) . '</th>' : '' ?></tr>
<?php foreach ($eintraege as $id => [$jetzt, $vorher]): ?>
        <tr><td><a href="/admin/buchkonten.php?id=<?= $id ?>&amp;<?= e($adresse) ?>"><?= e($konten[$id]['nummer'] . ' ' . $konten[$id]['name']) ?></a></td><td class="zahl"><?= betrag_text($jetzt) ?></td><?= $vergleich ? '<td class="zahl">' . betrag_text($vorher) . '</td><td class="zahl">' . $aenderung($jetzt, $vorher) . '</td>' : '' ?></tr>
<?php endforeach; ?>
    </tbody>
<?php endforeach; ?>
    <tfoot><tr><th>Summe</th><th class="zahl"><?= betrag_text($gesamt[$art][0]) ?></th><?= $vergleich ? '<th class="zahl">' . betrag_text($gesamt[$art][1]) . '</th><th class="zahl">' . $aenderung(...$gesamt[$art]) . '</th>' : '' ?></tr></tfoot>
</table></div>
<?php endforeach;
$monate = array_filter($zeitraum['zeiten'], fn (string $wahl): bool => strlen($wahl) === 7, ARRAY_FILTER_USE_KEY);
if ($zeitraum['wahl'] === '' && $gruppen && count($monate) > 1):
    $je_monat = erfolg_summen($firma['id'], array_map(fn (array $monat): array => [$monat[1], $monat[2]], array_values($monate))); ?>
<div class="tabelle"><table class="buchtabelle">
    <caption>Nach Monaten</caption>
    <thead><tr><th>Monat</th><th class="zahl">Einnahmen</th><th class="zahl">Ausgaben</th><th class="zahl">Ergebnis</th></tr></thead>
    <tbody>
<?php $i = 0;
    foreach ($monate as $wahl => [$name]):
        $teil = ['ertrag' => 0, 'aufwand' => 0];
        foreach ($je_monat as $id => $reihe) {
            $teil[$konten[$id]['art']] += $reihe[$i];
        }
        $i++; ?>
        <tr><td><a href="/admin/gewinn.php?jahr=<?= $jahr['id'] ?>&amp;zeit=<?= $wahl ?>"><?= $name ?></a></td><td class="zahl"><?= betrag_text($teil['ertrag']) ?></td><td class="zahl"><?= betrag_text($teil['aufwand']) ?></td><td class="zahl"><?= betrag_text($teil['ertrag'] - $teil['aufwand']) ?></td></tr>
<?php endforeach; ?>
    </tbody>
</table></div>
<?php endif;
admin_fuss();
