<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechtliches');

if (eingabe('aktion') === 'leeren') {
    abfrage('DELETE FROM blockierte_server');
    protokollieren('Blockierte Server zurückgesetzt');
    hinweis_setzen('Die Liste ist leer. Wird wieder etwas blockiert, erscheint es hier erneut.');
    weiterleiten('/admin/dienste.php');
}

$dienste = dienste();
$funde = dienste_pruefen();
$blockiert = blockierte_server();

admin_kopf('Cookies und Dienste', zurueck: ['/admin/rechtliches.php', 'Zurück zu Rechtliches'], aktion: rechtstext_marker(dienste_zustand()));
?>
<p>Hier steht, welche fremden Dienste und Plugins die Website nutzt. Eingetragen werden sie von Claude im Design. Banner, Cookie-Text und Datenschutzerklärung richten sich danach.</p>
<?php if ($funde || $blockiert): ?>
<section class="karte">
    <h2>Nicht geklärt</h2>
    <ul class="fehlliste">
<?php foreach (array_keys($funde) as $text): ?>
        <li><span><?= e($text) ?></span></li>
<?php endforeach; ?>
<?php foreach ($blockiert as $zeile): ?>
        <li><span><strong><?= e($zeile['host']) ?></strong> wurde auf <?= e($zeile['seite']) ?> blockiert, zuletzt am <?= date('d.m.Y', $zeile['zeit']) ?>. Das kann auch von einer Erweiterung in deinem Browser kommen.</span></li>
<?php endforeach; ?>
    </ul>
<?php if ($blockiert): ?>
    <form method="post"><?= csrf_feld() ?><button class="knopf klein zweitrangig" name="aktion" value="leeren">Blockierte Server zurücksetzen</button></form>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="karte">
    <h2>Eingetragene Dienste</h2>
<?php if (!$dienste): ?>
    <p class="leer">Die Website nutzt keine fremden Dienste. Ein Cookie-Banner ist nicht nötig und erscheint nicht.</p>
<?php else: ?>
    <ul class="fehlliste">
<?php foreach ($dienste as $dienst): ?>
        <li><span><strong><?= e($dienst['name']) ?></strong><br><span class="hilfe"><?= e($dienst['zweck']) ?><?= $dienst['cookies'] ? ', Cookies: ' . e(implode(', ', array_column($dienst['cookies'], 0))) : '' ?></span></span>
            <span class="marker"><?= $dienst['gruppe'] === 'notwendig' ? 'Immer aktiv' : 'Mit Zustimmung' ?></span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<section class="karte">
    <h2>Anleitung für Claude</h2>
    <p>Diese Anleitung passt sich dem aktuellen Stand an. Kopiere sie in Claude Code, wenn oben etwas nicht geklärt ist oder ein neuer Dienst dazukommen soll.</p>
    <label for="anleitung">Anleitung</label>
    <textarea id="anleitung" rows="14" readonly><?= e(dienste_anleitung($blockiert)) ?></textarea>
</section>
<?php admin_fuss();
