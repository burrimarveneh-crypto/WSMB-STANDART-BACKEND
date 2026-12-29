<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/inhaltsverwaltung.php';
admin_starten();
// Menüpunkt „Uploads“: alle Bilder und alle Dateien aus Einträgen.
anmeldung_verlangen(bereich: 'medien');

$fehler = [];
if (eingabe('aktion') === 'hochladen') {
    anmeldung_verlangen(bereich: 'hochladen');
    [$anzahl, $fehler] = bilder_hochladen();
    if ($anzahl > 0) {
        hinweis_setzen($anzahl === 1 ? '1 Bild ist hochgeladen.' : $anzahl . ' Bilder sind hochgeladen.');
    }
    if (!$fehler) {
        weiterleiten('/admin/medien.php');
    }
}

$bilder = alle_bilder();
$alle_dateien = eintragsdateien();
// Fehlt die Inhaltsart im Design, gibt es kein Recht dazu. Diese Dateien sehen nur Administratoren.
$dateien = array_filter($alle_dateien, fn (array $datei): bool => $datei['titel'] === null ? ist_admin() : darf(BEREICH_INHALT . $datei['art']));
$zeige_dateien = ($_GET['ansicht'] ?? '') === 'dateien';

admin_kopf('Uploads');
foreach ($fehler as $text) {
    fehlermeldung($text);
}
?>
<nav class="zeitraum" aria-label="Art der Uploads">
    <a href="/admin/medien.php"<?= $zeige_dateien ? '' : ' aria-current="true"' ?>>Bilder (<?= count($bilder) ?>)</a>
    <a href="/admin/medien.php?ansicht=dateien"<?= $zeige_dateien ? ' aria-current="true"' : '' ?>>Dateien (<?= count($dateien) ?>)</a>
</nav>
<?php if ($zeige_dateien): ?>
<?php if (!$dateien): ?>
<div class="leer">
    <?= symbol('seiten') ?>
    <h2>Keine Dateien</h2>
    <p>Hier erscheinen Dateien, die unter „Inhalte“ zu einem Eintrag hochgeladen wurden.</p>
</div>
<?php else: ?>
<p>Diese Dateien gehören zu Einträgen unter „Inhalte“. Austauschen oder entfernen kannst du sie dort.</p>
<ul class="liste sortierbar">
<?php foreach ($dateien as $datei):
    $ziel = $datei['titel'] === null ? '' : '/admin/inhalt.php?' . http_build_query(['art' => $datei['art'], 'id' => $datei['eintrag']]); ?>
    <li>
        <<?= $ziel ? 'a href="' . e($ziel) . '"' : 'div' ?> class="zeile">
            <span class="zeilensymbol"><?= symbol('seiten') ?></span>
            <span class="haupt"><strong><?= e($datei['name']) ?></strong><span class="hilfe"><?= $ziel ? e(inhaltsart($datei['art'])['name'] . ': ' . $datei['titel']) : 'Gehört zu einem Eintrag, den das Design nicht mehr zeigt' ?></span></span>
            <span class="neben"><?php if ($ziel): ?><span class="marker<?= $datei['zustand'] === 'sichtbar' ? ' gut' : '' ?>"><?= ZUSTAENDE[$datei['zustand']] ?></span><?php endif; ?>
                <span class="hilfe"><?= datei_groesse($datei['groesse']) ?>, <?= date('d.m.Y', $datei['erstellt_am']) ?></span></span>
        </<?= $ziel ? 'a' : 'div' ?>>
<?php if (darf('herunterladen')): ?>
        <div class="daneben"><a class="rundknopf" href="/admin/datei.php?<?= e(http_build_query(['eintrag' => $datei['eintrag'], 'feld' => $datei['feld']])) ?>" download aria-label="<?= e($datei['name']) ?> herunterladen" title="Herunterladen"><?= symbol('download') ?></a></div>
<?php endif; ?>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if (count($dateien) < count($alle_dateien)): ?>
<p class="hilfe">Dateien aus Inhalten, die für dich nicht freigegeben sind, stehen hier nicht.</p>
<?php endif; ?>
<?php else: ?>
<?php if (darf('hochladen')): ?>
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
<?php endif; ?>
<?php if (!$bilder): ?>
<div class="leer">
    <?= symbol('medien') ?>
    <h2>Noch keine Bilder</h2>
    <p><?= darf('hochladen') ? 'Lade oben dein erstes Bild hoch.' : 'Hochladen ist für dich nicht freigegeben.' ?></p>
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
<?php endif; ?>
<?php endif;
admin_fuss();
