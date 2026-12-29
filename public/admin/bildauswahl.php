<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
// Alle Bereiche, in denen man ein Bild aussuchen kann.
anmeldung_verlangen(bereich: ['medien', 'seiten', 'design', 'suchmaschinen', ...inhaltsbereiche()]);

// Inhalt des Auswahlfensters, wird von bildauswahl.js geladen.
$fehler = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    anmeldung_verlangen(bereich: 'hochladen');
    [, $fehler] = bilder_hochladen();
}
$bilder = alle_bilder();
?>
<?php if (darf('hochladen')): ?>
<form class="hochladen" enctype="multipart/form-data">
    <?= csrf_feld() ?>
    <label for="neue-bilder">Neue Bilder hochladen</label>
    <input type="file" id="neue-bilder" name="bilder[]" accept="image/jpeg,image/png,image/webp" multiple>
</form>
<?php endif; ?>
<?php foreach ($fehler as $text) {
    fehlermeldung($text);
} ?>
<?php if (!$bilder): ?>
<p>Noch keine Bilder vorhanden.</p>
<?php endif; ?>
<div class="bildwahl">
<?php foreach ($bilder as $bild): ?>
    <button type="button" data-bild="<?= $bild['id'] ?>">
        <?= bild_html(['alt' => ''] + $bild, 'klein') ?>
        <span><?= e($bild['name']) ?></span>
    </button>
<?php endforeach; ?>
</div>
