<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'medien');

$fehler = [];
if (eingabe('aktion') === 'hochladen') {
    [$anzahl, $fehler] = bilder_hochladen();
    if ($anzahl > 0) {
        hinweis_setzen($anzahl === 1 ? '1 Bild ist hochgeladen.' : $anzahl . ' Bilder sind hochgeladen.');
    }
    if (!$fehler) {
        weiterleiten('/admin/medien.php');
    }
}

$bilder = alle_bilder();
admin_kopf('Medien');
foreach ($fehler as $text) {
    fehlermeldung($text);
}
?>
<form method="post" enctype="multipart/form-data" class="karte">
    <h2>Bilder hochladen</h2>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="hochladen">
    <div class="feld">
        <label for="bilder">Bilder auswählen</label>
        <input type="file" id="bilder" name="bilder[]" accept="image/jpeg,image/png,image/webp" multiple required
            aria-describedby="bilder-hilfe">
        <p class="hilfe" id="bilder-hilfe">JPG, PNG oder WebP, je höchstens 15 MB und bis zu 20 auf einmal. Große Bilder werden automatisch verkleinert.</p>
    </div>
    <button class="knopf">Hochladen</button>
</form>
<?php if (!$bilder): ?>
<div class="leer">
    <?= symbol('medien') ?>
    <h2>Noch keine Bilder</h2>
    <p>Lade oben dein erstes Bild hoch.</p>
</div>
<?php else: ?>
<ul class="bilder">
<?php foreach ($bilder as $bild): ?>
    <li><a href="/admin/bild.php?id=<?= $bild['id'] ?>">
        <?= bild_html(['alt' => ''] + $bild, 'klein') ?>
        <span><?= e($bild['name']) ?></span>
<?php if ($bild['alt'] === ''): ?>
        <span class="hilfe">Beschreibung fehlt</span>
<?php endif; ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
admin_fuss();
