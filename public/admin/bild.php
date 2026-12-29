<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'medien');

$bild = bild_finden(is_string($_GET['id'] ?? null) ? $_GET['id'] : 0) ?? weiterleiten('/admin/medien.php');
$felder = [
    'name' => ['Name', 'text', 'pflicht' => true, 'hilfe' => 'Nur für dich, zum Wiederfinden.'],
    'alt' => ['Bildbeschreibung', 'text', 'hilfe' => 'Was ist zu sehen? Hilft blinden Menschen und Google.'],
];
$fehler = [];

if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $bild = $werte + $bild;
    if (!$fehler) {
        abfrage('UPDATE medien SET name = ?, alt = ? WHERE id = ?', [$bild['name'], $bild['alt'], $bild['id']]);
        protokollieren('Bild geändert', $bild['name']);
        hinweis_setzen('Das Bild ist gespeichert.');
        weiterleiten('/admin/medien.php');
    }
} elseif (eingabe('aktion') === 'loeschen') {
    $geloescht = transaktion(db(), function () use ($bild): bool {
        if (bild_verwendung($bild['id'])) {
            return false;
        }
        abfrage('DELETE FROM medien WHERE id = ?', [$bild['id']]);
        return true;
    });
    if ($geloescht) {
        bilddateien_weglegen($bild['datei']);
        protokollieren('Bild gelöscht', $bild['name']);
        hinweis_setzen('Das Bild ist gelöscht.');
        weiterleiten('/admin/medien.php');
    }
}

$verwendung = bild_verwendung($bild['id']);
admin_kopf('Bild bearbeiten', zurueck: ['/admin/medien.php', 'Zurück zu allen Uploads']);
?>
<p><?= bild_html($bild, 'klein', 'vorschau') ?></p>
<form method="post" class="karte">
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="speichern">
<?php felder_ausgeben($felder, $bild, $fehler); ?>
    <button class="knopf">Speichern</button>
</form>
<?php if ($verwendung): ?>
<section class="karte">
    <h2>Wird verwendet</h2>
    <p><?= e(implode(', ', $verwendung)) ?>. Zum Löschen musst du das Bild dort zuerst entfernen.</p>
</section>
<?php else: ?>
<details class="karte">
    <summary>Bild löschen</summary>
    <p>Das Bild verschwindet sofort und lässt sich hier nicht wiederherstellen. In den automatischen Sicherungen bleibt es noch <?= SICHERUNG_TAGE ?> Tage.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <input type="hidden" name="aktion" value="loeschen">
        <button class="knopf gefahr">Endgültig löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
