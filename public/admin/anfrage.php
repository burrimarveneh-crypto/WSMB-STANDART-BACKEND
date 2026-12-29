<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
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
$kunden = darf('kunden') ? kunden_mit_email($email) : [];
$einzahl = einstellung('kunden_einzahl');

admin_kopf(anfrage_absender($anfrage), zurueck: ['/admin/anfragen.php', 'Zurück zu allen Anfragen']);
?>
<?php if ($anfrage['mail_fehler'] !== '') {
    fehlermeldung('Nicht jede E-Mail zu dieser Anfrage ging raus. ' . $anfrage['mail_fehler']);
} ?>
<?php foreach ($kunden as $kunde): ?>
<div class="tipp">
    <p><strong><?= e(kunde_name($kunde)) ?></strong><br>Diese E-Mail-Adresse steht schon in einer Akte (Nr. <?= kundennummer($kunde['id']) ?>).</p>
    <a class="knopf klein zweitrangig" href="<?= kunde_adresse($kunde['id']) ?>">Akte öffnen</a>
<?php if (anfrage_uebernommen($kunde['id'], $anfrage['id'])): ?>
    <span class="marker gut">Steht in der Akte</span>
<?php else: ?>
    <form method="post" action="<?= kunde_adresse($kunde['id']) ?>">
        <?= csrf_feld() ?>
        <input type="hidden" name="anfrage" value="<?= $anfrage['id'] ?>">
        <button class="knopf klein" name="aktion" value="anfrage">In die Akte übernehmen</button>
    </form>
<?php endif; ?>
</div>
<?php endforeach; ?>
<section class="karte">
    <h2>Nachricht</h2>
    <p class="hilfe"><?= e($anfrage['formular']) ?>, <?= date('d.m.Y, H:i', $anfrage['zeit']) ?> Uhr, Seite „<?= e(seiten()[$anfrage['seite']]['name'] ?? $anfrage['seite']) ?>“</p>
    <dl class="angaben">
<?php foreach ($anfrage['inhalt'] as $feld): if ($feld['wert'] === '') { continue; } ?>
        <dt><?= e($feld['name']) ?></dt>
        <dd><?= match ($feld['typ']) {
            'email' => '<a href="mailto:' . e(rawurlencode($feld['wert'])) . '">' . e($feld['wert']) . '</a>',
            'telefon' => '<a href="tel:' . e(preg_replace('/[^+0-9]/', '', $feld['wert'])) . '">' . e($feld['wert']) . '</a>',
            default => nl2br(e(anfrage_anzeigewert($feld))),
        } ?></dd>
<?php endforeach; ?>
    </dl>
</section>
<div class="knopfreihe">
<?php if ($email !== ''): ?>
    <a class="knopf" href="mailto:<?= e(rawurlencode($email)) ?>?subject=<?= e(rawurlencode('Deine Nachricht an ' . einstellung('firmenname'))) ?>">Per E-Mail antworten</a>
<?php endif; ?>
<?php if (darf('kunden') && !$kunden): ?>
    <a class="knopf zweitrangig" href="/admin/kunde-bearbeiten.php?anfrage=<?= $anfrage['id'] ?>"><?= symbol('kunden') ?><?= e($einzahl) ?> anlegen</a>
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
