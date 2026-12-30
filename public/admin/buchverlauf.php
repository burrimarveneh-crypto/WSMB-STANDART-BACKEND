<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

const VERLAUF_PRO_SEITE = 50;
$anzahl = (int) buch_abfrage('SELECT COUNT(*) FROM verlauf WHERE firma = ?', [$firma['id']])->fetchColumn();
$seiten = (int) ceil($anzahl / VERLAUF_PRO_SEITE);
$seite = max(1, min($seiten, (int) aus_adresse('seite')));
$eintraege = buch_abfrage('SELECT * FROM verlauf WHERE firma = ? ORDER BY id DESC LIMIT ' . VERLAUF_PRO_SEITE . ' OFFSET ' . ($seite - 1) * VERLAUF_PRO_SEITE, [$firma['id']])->fetchAll();

admin_kopf('Verlauf', zurueck: ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung']); ?>
<p>Jede Änderung an der Buchhaltung bleibt hier dauerhaft stehen und lässt sich nicht löschen.</p>
<div class="tabelle"><table class="verlauf">
    <thead><tr><th>Zeit</th><th>Wer</th><th>Was</th><th>Vorher</th><th>Nachher</th></tr></thead>
    <tbody>
<?php foreach ($eintraege as $eintrag): ?>
        <tr><td><?= date('d.m.Y, H:i', $eintrag['zeit']) ?></td><td><?= e($eintrag['wer']) ?></td><td><strong><?= e($eintrag['aktion']) ?></strong><br><?= e($eintrag['was']) ?></td>
            <td><?= e(verlauf_text($firma['id'], $eintrag['alt'])) ?></td><td><?= e(verlauf_text($firma['id'], $eintrag['neu'])) ?></td></tr>
<?php endforeach; ?>
    </tbody>
</table></div>
<?php blaettern('/admin/buchverlauf.php', [], $seite, $seiten);
admin_fuss();
