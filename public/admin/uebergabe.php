<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
require __DIR__ . '/../app/pdf.php';
require __DIR__ . '/../app/tabelle.php';
$firma = buch_starten();
anmeldung_verlangen(bereich: 'herunterladen');

// Paket für das Steuerbüro oder für eine Prüfung zusammenstellen und herunterladen.
$zeitraum = buch_zeitraum($firma['id']);
$jahr = $zeitraum['jahr'];
$adresse = '/admin/uebergabe.php?' . http_build_query(buch_zeitraum_adresse($zeitraum));
$problem = null;
if (in_array($art = eingabe('aktion'), ['steuerbuero', 'pruefung'], true)) {
    if ($art === 'pruefung') {
        anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    }
    set_time_limit(600);
    $paket = null;
    $problem = buch_versuchen(function () use ($firma, $zeitraum, $art, &$paket): void {
        $paket = uebergabe_packen($firma, $zeitraum, $art, eingabe('umfang') === 'neu');
    });
    if ($paket) {
        register_shutdown_function($paket->aufraeumen(...));
        protokollieren('Paket aus der Buchhaltung heruntergeladen', UEBERGABE_ARTEN[$art] . ', ' . ($art === 'pruefung' ? buchjahr_name($jahr) : $zeitraum['zeiten'][$zeitraum['wahl']][0] . ' ' . buchjahr_name($jahr)));
        session_write_close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . ($art === 'pruefung' ? 'Pruefung' : 'Steuerbuero') . '-' . ($zeitraum['wahl'] === '' || $art === 'pruefung' ? substr($jahr['ende'], 0, 4) : $zeitraum['von'] . '-bis-' . $zeitraum['bis']) . '.zip"');
        header('Content-Length: ' . filesize($paket->zip));
        readfile($paket->zip);
        exit;
    }
}

$auswahl = uebergabe_auswahl($firma['id'], $zeitraum['von'], $zeitraum['bis'], false);
$anzahl = uebergabe_anzahl($auswahl);
$neue = uebergabe_anzahl(['neu' => 1] + $auswahl);
$belege = (int) buch_abfrage('SELECT COUNT(DISTINCT beleg) FROM belegzuordnung WHERE buchung IN (SELECT b.id ' . UEBERGABE_BUCHUNGEN . ')', $auswahl)->fetchColumn();
$entwuerfe = buchentwuerfe_zahl($firma['id'], $zeitraum['von'], $zeitraum['bis']);
$fehlt = datev_fehlend($firma['id'], $jahr, 'SELECT b.id ' . UEBERGABE_BUCHUNGEN, $auswahl);
$buero = steuerbuero_laden($firma['id']);
$pakete = uebergaben($firma['id']);
$dazu = array_filter($pakete, fn (array $paket): bool => $paket['art'] === 'steuerbuero' && $paket['dazu'] > 0);
admin_kopf('Übergabe', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen'], aktion: leitet_team() ? '<a class="knopf zweitrangig" href="/admin/steuerbuero.php">' . symbol('einstellungen') . 'Angaben des Steuerbüros</a>' : '');
fehlermeldung($problem);
if ($dazu):
    $erstes = current($dazu); ?>
<div class="tipp">
    <p><strong>Nach einer Übergabe kam etwas dazu</strong><br>Im Zeitraum <?= tag_text($erstes['von']) ?> bis <?= tag_text($erstes['bis']) ?> <?= $erstes['dazu'] === 1 ? 'gibt es eine neue Buchung' : 'gibt es ' . $erstes['dazu'] . ' neue Buchungen' ?>. Dein Steuerbüro kennt sie noch nicht.</p>
</div>
<?php endif; ?>
<p>Hier packst du alles für dein Steuerbüro in eine Datei. Du lädst sie herunter und gibst sie selbst weiter, das Backend verschickt nichts.</p>
<form method="get" class="suchleiste">
<?php buch_zeitraum_felder($zeitraum); ?>
    <button class="knopf zweitrangig">Anzeigen</button>
</form>
<section class="karte">
    <h2><?= tag_text($zeitraum['von']) ?> bis <?= tag_text($zeitraum['bis']) ?></h2>
<?php if (!$anzahl): ?>
    <p>In diesem Zeitraum gibt es keine festen Buchungen.</p>
<?php else: ?>
    <dl class="kennzahlen">
        <div><dt>Feste Buchungen</dt><dd><?= number_format($anzahl, 0, ',', '.') ?></dd></div>
        <div><dt>Belege</dt><dd><?= number_format($belege, 0, ',', '.') ?></dd></div>
        <div><dt>DATEV-Datei</dt><dd><?= $fehlt ? 'Nicht dabei' : 'Dabei' ?></dd></div>
    </dl>
<?php if ($entwuerfe): ?>
    <p class="hilfe"><?= $entwuerfe === 1 ? 'Ein Entwurf fehlt' : $entwuerfe . ' Entwürfe fehlen' ?> im Paket. Schreibe sie vorher fest oder verwirf sie. <a href="/admin/journal.php?<?= e(http_build_query(buch_zeitraum_adresse($zeitraum) + ['stand' => 'Entwurf'])) ?>">Entwürfe ansehen</a></p>
<?php endif;
    if ($fehlt): ?>
    <p><strong><?= $buero['berater'] === '' ? 'Für die DATEV-Datei fehlen noch Angaben deines Steuerbüros.' : 'Für die DATEV-Datei fehlt noch:' ?></strong> Alles andere kannst du schon herunterladen.</p>
<?php if ($buero['berater'] !== ''): ?>
    <ul>
<?php foreach (array_slice($fehlt, 0, 10) as [$text, $link]): ?>
        <li><?= leitet_team() ? '<a href="/admin/' . $link . '">' . e($text) . '</a>' : e($text) ?></li>
<?php endforeach;
        if (count($fehlt) > 10): ?>
        <li>und <?= count($fehlt) - 10 ?> weitere</li>
<?php endif; ?>
    </ul>
<?php endif;
    elseif ($buero['steuer'] === 'schluessel' && !datev_rechnet_steuer($buero, $jahr)): ?>
    <p class="hilfe">DATEV kann die Steuer in diesem Jahr nicht selbst rechnen, das geht nur bei Sollversteuerung mit Umsatzsteuer. Sie kommt deshalb fertig gebucht an.</p>
<?php endif; ?>
    <form method="post" action="<?= e($adresse) ?>" data-sofort>
        <?= buch_felder($firma) ?>
<?php if ($neue < $anzahl): ?>
        <fieldset class="auswahl"><legend>Aus diesem Zeitraum hast du schon etwas übergeben. Was soll ins Paket?</legend>
            <label><input type="radio" name="umfang" value="neu"<?= $neue ? ' checked' : ' disabled' ?>><span><strong>Nur was neu ist</strong><br><span class="hilfe"><?= $neue ? ($neue === 1 ? 'Eine Buchung' : $neue . ' Buchungen') . ', im Steuerbüro kommt nichts doppelt an' : 'Seit der letzten Übergabe kam nichts dazu' ?></span></span></label>
            <label><input type="radio" name="umfang" value="alles"<?= $neue ? '' : ' checked' ?>><span><strong>Noch einmal alles</strong><br><span class="hilfe">Hat das Steuerbüro die alte DATEV-Datei schon eingelesen, muss es sie vorher löschen</span></span></label>
        </fieldset>
<?php endif; ?>
        <button class="knopf" name="aktion" value="steuerbuero"><?= symbol('download') ?>Paket herunterladen</button>
    </form>
    <p class="hilfe">Im Paket sind auch die Listen für Excel mit Buchungen, Konten und offenen Rechnungen. Beim ganzen Jahr kommt der Jahresabschluss als PDF dazu, wenn das Jahr abgeschlossen ist.</p>
<?php endif; ?>
</section>
<?php if (leitet_team()): ?>
<details class="karte">
    <summary>Für eine Prüfung durch das Finanzamt</summary>
    <p>Dieses Paket enthält das ganze Geschäftsjahr <?= buchjahr_name($jahr) ?>. Dazu kommen Kontenplan, Prüfsummen und der Verlauf, in dem jede Änderung steht.</p>
    <p class="hilfe">Sprich vorher mit deinem Steuerbüro ab, was die Prüfer sehen möchten.</p>
    <form method="post" action="<?= e($adresse) ?>" data-sofort>
        <?= buch_felder($firma) ?>
        <button class="knopf zweitrangig" name="aktion" value="pruefung"><?= symbol('download') ?>Jahr <?= buchjahr_name($jahr) ?> herunterladen</button>
    </form>
</details>
<?php endif;
if ($pakete): ?>
<section class="karte">
    <h2>Bisherige Übergaben</h2>
    <ul class="liste">
<?php foreach (array_slice($pakete, 0, 50) as $paket): ?>
        <li><span class="zeile">
            <span class="haupt"><strong><?= tag_text($paket['von']) ?> bis <?= tag_text($paket['bis']) ?></strong><span class="hilfe"><?= date('d.m.Y, H:i', $paket['zeit']) ?> Uhr, <?= e($paket['wer']) ?>, <?= $paket['anzahl'] === 1 ? 'eine Buchung' : number_format($paket['anzahl'], 0, ',', '.') . ' Buchungen' ?><?= $paket['datev'] ? ', mit DATEV-Datei' : '' ?></span></span>
            <span class="neben"><span class="marker"><?= UEBERGABE_ARTEN[$paket['art']] ?></span><?= $paket['dazu'] && $paket['art'] === 'steuerbuero' ? '<span class="marker farbe-rot">' . $paket['dazu'] . ' neu</span>' : '' ?></span>
        </span></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif;
admin_fuss();
