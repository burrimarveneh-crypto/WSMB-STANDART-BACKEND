<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

const PRO_SEITE = 50;
$seite = max(1, min(100000, (int) (is_string($_GET['seite'] ?? null) ? $_GET['seite'] : 1)));
$eintraege = abfrage(
    'SELECT * FROM protokoll ORDER BY id DESC LIMIT ? OFFSET ?',
    [PRO_SEITE + 1, ($seite - 1) * PRO_SEITE]
)->fetchAll();
$weitere = count($eintraege) > PRO_SEITE;
$eintraege = array_slice($eintraege, 0, PRO_SEITE);

admin_kopf('Protokoll');
?>
<p>Anmeldungen und Änderungen der letzten <?= PROTOKOLL_TAGE ?> Tage. Ältere Einträge werden automatisch gelöscht.</p>
<?php if (!$eintraege): ?>
<p>Hier gibt es keine Einträge.</p>
<?php else: ?>
<div class="tabelle" tabindex="0" role="region" aria-label="Protokoll">
    <table>
        <thead><tr><th>Zeit</th><th>Wer</th><th>Was</th><th>IP-Adresse</th></tr></thead>
        <tbody>
<?php foreach ($eintraege as $eintrag): ?>
            <tr<?= in_array($eintrag['aktion'], ['Anmeldung fehlgeschlagen', 'Anmeldung gesperrt'], true) ? ' class="warnung"' : '' ?>>
                <td><?= date('d.m.Y H:i', $eintrag['zeit']) ?></td>
                <td><?= e($eintrag['wer']) ?></td>
                <td><strong><?= e($eintrag['aktion']) ?></strong><?= $eintrag['details'] !== '' ? '<br>' . e($eintrag['details']) : '' ?></td>
                <td><?= e($eintrag['ip']) ?></td>
            </tr>
<?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
<?php if ($seite > 1 || $weitere): ?>
<nav class="blaettern" aria-label="Seiten">
<?php if ($seite > 1): ?>
    <a class="knopf klein zweitrangig" href="?seite=<?= $seite - 1 ?>">Neuere</a>
<?php endif; ?>
<?php if ($weitere): ?>
    <a class="knopf klein zweitrangig" href="?seite=<?= $seite + 1 ?>">Ältere</a>
<?php endif; ?>
</nav>
<?php endif;
admin_fuss();
