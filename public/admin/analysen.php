<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/analyse.php';
admin_starten();
anmeldung_verlangen(bereich: 'analysen');

$zeitraum = is_string($_GET['zeitraum'] ?? null) && isset(ZEITRAEUME[$_GET['zeitraum']]) ? $_GET['zeitraum'] : '30';
$daten = analyse_daten($zeitraum);
$offen = count($daten['seo_offen']);

admin_kopf('Analysen', aktion: darf('herunterladen')
    ? '<a class="knopf" href="/admin/analyse-pdf.php?zeitraum=' . $zeitraum . '">' . symbol('download') . 'Als PDF herunterladen</a>' : '');
?>
<nav class="zeitraum" aria-label="Zeitraum">
<?php foreach (ZEITRAEUME as $wert => $text): ?>
    <a href="/admin/analysen.php?zeitraum=<?= $wert ?>"<?= (string) $wert === $zeitraum ? ' aria-current="true"' : '' ?>><?= e($text) ?></a>
<?php endforeach; ?>
</nav>
<section class="karte">
    <h2>Überblick</h2>
    <dl class="kennzahlen">
<?php foreach (analyse_kennzahlen($daten) as [$name, $wert, $dazu]): ?>
        <div><dt><?= e($name) ?></dt><dd><?= e($wert) ?><?= $dazu !== '' ? '<span class="veraenderung">' . e($dazu) . '</span>' : '' ?></dd></div>
<?php endforeach; ?>
    </dl>
<?php besuche_ausgeben($daten['verlauf'], '/admin/besuche-tabelle.php?zeitraum=' . $zeitraum, false) ?>
</section>
<section class="karte">
    <h2>Das Wichtigste</h2>
    <ul class="erkenntnisse">
<?php foreach ($daten['erkenntnisse'] as $satz): ?>
        <li><?= e($satz) ?></li>
<?php endforeach; ?>
    </ul>
</section>
<div class="kacheln auswertung">
<?php foreach (analyse_listen($daten) as [$name, $werte, $leer]): $werte = analyse_kuerzen($werte, 10); $summe = array_sum($werte); ?>
<section class="karte">
    <h2><?= e($name) ?></h2>
<?php if (!$werte): ?>
    <p class="hilfe"><?= e($leer) ?></p>
<?php else: ?>
    <ul class="anteile">
<?php foreach ($werte as $text => $anzahl): ?>
        <li><span><?= e($text) ?></span><span><strong><?= zahl($anzahl) ?></strong> (<?= anteil($anzahl, $summe) ?> %)</span>
            <svg viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="8"/><rect class="balken" width="<?= $summe ? round($anzahl / $summe * 100, 1) : 0 ?>" height="8"/></svg></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<section class="karte">
    <h2>SEO-Check<?= $offen ? '' : '<span class="marker gut">Alles erledigt</span>' ?></h2>
    <p><strong><?= $daten['seo_gesamt'] - $offen ?> von <?= $daten['seo_gesamt'] ?></strong> Punkten sind erfüllt.</p>
    <progress value="<?= $daten['seo_gesamt'] - $offen ?>" max="<?= $daten['seo_gesamt'] ?>" aria-label="Erfüllte Punkte"></progress>
<?php if (darf('suchmaschinen')): ?>
    <a class="knopf zweitrangig" href="/admin/suchmaschinen.php">SEO öffnen</a>
<?php elseif ($offen): ?>
    <p class="hilfe">Die offenen Punkte stehen im PDF.</p>
<?php endif; ?>
</section>
<?php admin_fuss();
