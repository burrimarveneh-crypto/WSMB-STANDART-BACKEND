<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Eingangskorb für Belege. Mit ansicht=alle auch die gebuchten.
const BELEGE_PRO_SEITE = 50;
$fehler = [];
if (eingabe('aktion') === 'hochladen') {
    [$neue, $fehler] = belege_hochladen($firma['id']);
    if ($neue) {
        hinweis_setzen(count($neue) === 1 ? 'Der Beleg ist hochgeladen.' : count($neue) . ' Belege sind hochgeladen.');
    }
    if (!$fehler) {
        weiterleiten(count($neue) === 1 ? '/admin/beleg.php?id=' . $neue[0] : '/admin/belege.php');
    }
}
$alle = aus_adresse('ansicht') === 'alle';
$suche = mb_substr(trim(aus_adresse('suche')), 0, 100);
$seite = max(1, min(100000, (int) aus_adresse('seite')));
[$belege, $anzahl] = belege_laden($firma['id'], !$alle, $alle ? $suche : '', BELEGE_PRO_SEITE, ($seite - 1) * BELEGE_PRO_SEITE);
admin_kopf('Belege');
buch_reiter('belege', $firma);
array_map(fehlermeldung(...), $fehler);
if (darf('hochladen')): ?>
<form method="post" enctype="multipart/form-data" class="karte">
    <?= buch_felder($firma) ?>
    <h2>Belege hochladen</h2>
<?php belege_feld(); ?>
    <button class="knopf" name="aktion" value="hochladen"><?= symbol('plus') ?>Hochladen</button>
</form>
<?php endif; ?>
<nav class="zeitraum" aria-label="Welche Belege">
    <a href="/admin/belege.php"<?= $alle ? '' : ' aria-current="true"' ?>>Eingang</a>
    <a href="/admin/belege.php?ansicht=alle"<?= $alle ? ' aria-current="true"' : '' ?>>Alle</a>
</nav>
<?php if ($alle): ?>
<form method="get" class="suchleiste">
    <input type="hidden" name="ansicht" value="alle">
    <input type="search" name="suche" value="<?= e($suche) ?>" placeholder="Dateiname, Text oder Belegnummer" aria-label="Suchen">
    <button class="knopf zweitrangig">Suchen</button>
</form>
<?php endif;
if (!$belege): ?>
<div class="leer">
    <?= symbol('seiten') ?>
    <h2><?= $alle ? 'Keine Belege gefunden' : 'Der Eingang ist leer' ?></h2>
    <p><?= $alle ? 'Hier stehen alle Belege, auch die gebuchten.' : 'Neue Belege warten hier, bis du sie buchst.' ?></p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($belege as $beleg):
    $daten = $beleg['daten']; ?>
    <li><a class="zeile" href="/admin/beleg.php?id=<?= $beleg['id'] ?>">
        <span class="zeilensymbol"><?= symbol('seiten') ?></span>
        <span class="haupt"><strong><?= e($daten ? $daten['name'] . ', ' . $daten['nummer'] : $beleg['name']) ?></strong><span class="hilfe">Beleg <?= $beleg['id'] ?>, hochgeladen am <?= date('d.m.Y', $beleg['zeit']) ?></span></span>
        <span class="neben"><?= $daten ? betrag_text($daten['brutto']) . ' ' . e($daten['waehrung'] === 'EUR' ? '€' : $daten['waehrung']) : '' ?><?= $daten ? '<span class="marker gut">E-Rechnung</span>' : '' ?><?= $alle ? '<span class="marker' . ($beleg['buchung'] ? ' gut' : '') . '">' . ($beleg['buchung'] ? 'Gebucht' : 'Im Eingang') . '</span>' : '' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php blaettern('/admin/belege.php', $alle ? array_filter(['ansicht' => 'alle', 'suche' => $suche]) : [], $seite, (int) ceil($anzahl / BELEGE_PRO_SEITE));
endif;
admin_fuss();
