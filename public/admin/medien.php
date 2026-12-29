<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/inhaltsverwaltung.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
// Menüpunkt „Uploads“: alle Bilder und alle Dateien aus Einträgen, Akten und Verträgen.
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
// Jede Datei mit: sichtbar (für diesen Benutzer), ziel (wo sie hingehört), text, marker (HTML) und laden (Adresse zum Herunterladen).
$alle_dateien = [];
foreach (eintragsdateien() as $datei) {
    $bekannt = $datei['titel'] !== null;
    $alle_dateien[] = $datei + [
        // Fehlt die Inhaltsart im Design, gibt es kein Recht dazu. Diese Dateien sehen nur Administratoren.
        'sichtbar' => $bekannt ? darf(BEREICH_INHALT . $datei['art']) : ist_admin(),
        'ziel' => $bekannt ? '/admin/inhalt.php?' . http_build_query(['art' => $datei['art'], 'id' => $datei['eintrag']]) : '',
        'text' => $bekannt ? inhaltsart($datei['art'])['name'] . ': ' . $datei['titel'] : 'Gehört zu einem Eintrag, den das Design nicht mehr zeigt',
        'marker' => $bekannt ? '<span class="marker' . ($datei['zustand'] === 'sichtbar' ? ' gut' : '') . '">' . ZUSTAENDE[$datei['zustand']] . '</span>' : '',
        'laden' => '/admin/datei.php?' . http_build_query(['eintrag' => $datei['eintrag'], 'feld' => $datei['feld']]),
    ];
}
foreach (akten_dateien() as $datei) {
    $im_vertrag = $datei['vertrag'] !== null;
    $alle_dateien[] = $datei + [
        'sichtbar' => darf($im_vertrag ? 'vertraege' : 'kunden'),
        'ziel' => $im_vertrag ? '/admin/vertrag.php?id=' . $datei['vertrag'] : kunde_adresse($datei['kunde'], 'dateien'),
        'text' => einstellung('kunden_mehrzahl') . ': ' . kunde_name($datei) . ($im_vertrag ? ', ' . $datei['titel'] : ''),
        'marker' => '<span class="marker">Nur im Backend</span>',
        'laden' => '/admin/kundendatei.php?' . ($im_vertrag ? 'vertrag=' . $datei['vertrag'] : http_build_query(['kunde' => $datei['kunde'], 'datei' => basename($datei['bezug'])])),
    ];
}
usort($alle_dateien, fn (array $a, array $b): int => $b['erstellt_am'] <=> $a['erstellt_am']);
$dateien = array_filter($alle_dateien, fn (array $datei): bool => $datei['sichtbar']);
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
    <p>Hier erscheinen Dateien, die zu einem Eintrag oder in einer Akte hochgeladen wurden.</p>
</div>
<?php else: ?>
<p>Austauschen oder entfernen kannst du eine Datei dort, wo sie hingehört. Ein Klick führt dich hin.</p>
<ul class="liste sortierbar">
<?php foreach ($dateien as $datei):
    $ziel = $datei['ziel']; ?>
    <li>
        <<?= $ziel ? 'a href="' . e($ziel) . '"' : 'div' ?> class="zeile">
            <span class="zeilensymbol"><?= symbol('seiten') ?></span>
            <span class="haupt"><strong><?= e($datei['name']) ?></strong><span class="hilfe"><?= e($datei['text']) ?></span></span>
            <span class="neben"><?= $datei['marker'] ?>
                <span class="hilfe"><?= datei_groesse($datei['groesse']) ?>, <?= date('d.m.Y', $datei['erstellt_am']) ?></span></span>
        </<?= $ziel ? 'a' : 'div' ?>>
<?php if (darf('herunterladen')): ?>
        <div class="daneben"><a class="rundknopf" href="<?= e($datei['laden']) ?>" download aria-label="<?= e($datei['name']) ?> herunterladen" title="Herunterladen"><?= symbol('download') ?></a></div>
<?php endif; ?>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if (count($dateien) < count($alle_dateien)): ?>
<p class="hilfe">Dateien aus Bereichen, die für dich nicht freigegeben sind, stehen hier nicht.</p>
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
