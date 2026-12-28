<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'anfragen');

$anfrage = anfrage_laden((int) (is_string($_GET['id'] ?? null) ? $_GET['id'] : 0)) ?? weiterleiten('/admin/anfragen.php');

if (eingabe('aktion') === 'ungelesen') {
    abfrage('UPDATE anfragen SET gelesen = 0 WHERE id = ?', [$anfrage['id']]);
    weiterleiten('/admin/anfragen.php');
} elseif (eingabe('aktion') === 'loeschen') {
    abfrage('DELETE FROM anfragen WHERE id = ?', [$anfrage['id']]);
    protokollieren('Anfrage gelöscht', 'Vom ' . date('d.m.Y, H:i', $anfrage['zeit']) . ' Uhr');
    hinweis_setzen('Die Anfrage ist gelöscht.');
    weiterleiten('/admin/anfragen.php');
}

abfrage('UPDATE anfragen SET gelesen = 1 WHERE id = ? AND gelesen = 0', [$anfrage['id']]);
$email = anfrage_wert($anfrage, 'email');

admin_kopf(anfrage_absender($anfrage), zurueck: ['/admin/anfragen.php', 'Zurück zu allen Anfragen']);
?>
<?php if ($anfrage['mail_fehler'] !== '') {
    fehlermeldung('Zu dieser Anfrage konnte keine E-Mail verschickt werden. ' . $anfrage['mail_fehler']);
} ?>
<section class="karte">
    <h2>Nachricht</h2>
    <p class="hilfe"><?= e($anfrage['formular']) ?>, <?= date('d.m.Y, H:i', $anfrage['zeit']) ?> Uhr, Seite „<?= e(seiten()[$anfrage['seite']]['name'] ?? $anfrage['seite']) ?>“</p>
    <dl class="angaben">
<?php foreach ($anfrage['inhalt'] as $feld): if ($feld['wert'] === '') { continue; } ?>
        <dt><?= e($feld['name']) ?></dt>
        <dd><?= match ($feld['typ']) {
            'email' => '<a href="mailto:' . e(rawurlencode($feld['wert'])) . '">' . e($feld['wert']) . '</a>',
            'telefon' => '<a href="tel:' . e(preg_replace('/[^+0-9]/', '', $feld['wert'])) . '">' . e($feld['wert']) . '</a>',
            'datum' => e(date('d.m.Y', (int) strtotime($feld['wert']))),
            default => nl2br(e($feld['wert'])),
        } ?></dd>
<?php endforeach; ?>
    </dl>
</section>
<div class="knopfreihe">
<?php if ($email !== ''): ?>
    <a class="knopf" href="mailto:<?= e(rawurlencode($email)) ?>?subject=<?= e(rawurlencode('Deine Nachricht an ' . einstellung('firmenname'))) ?>">Per E-Mail antworten</a>
<?php endif; ?>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="ungelesen">Als ungelesen markieren</button>
    </form>
</div>
<details class="karte">
    <summary>Anfrage löschen</summary>
    <p>Die Anfrage wird endgültig gelöscht.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
