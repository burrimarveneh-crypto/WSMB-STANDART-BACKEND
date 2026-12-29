<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
require __DIR__ . '/../app/inhaltsverwaltung.php';
admin_starten();
// Ohne art die Übersicht aller Inhaltsarten.
if (!isset($_GET['art'])) {
    inhalte_uebersicht();
    exit;
}
$art = art_aus_adresse();
$schluessel = $art['schluessel'];
$hier = '/admin/inhalte.php?art=' . $schluessel;
$meldung = null;

switch (eingabe('aktion')) {
    case 'hoch':
    case 'runter':
        if ($art['sortierung'] === 'hand') {
            eintrag_verschieben($schluessel, (int) eingabe('eintrag'), eingabe('aktion') === 'hoch' ? -1 : 1);
            protokollieren('Reihenfolge geändert', $art['name']);
        }
        weiterleiten($hier);
    case 'stelle':
        $stelle = eingabe('stelle');
        if (!isset($art['stellen'][$stelle])) {
            weiterleiten($hier);
        }
        $anzahl = filter_var(eingabe('anzahl'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => INHALT_ANZAHL_MAX]]);
        if ($anzahl === false) {
            $meldung = 'Noch nicht gespeichert. Bitte gib eine Anzahl von 1 bis ' . INHALT_ANZAHL_MAX . ' ein.';
            break;
        }
        stelle_speichern($schluessel, $stelle, eingabe('an') === '1', $anzahl, eingabe('welche') === 'neueste');
        protokollieren('Anzeige geändert', $art['name'] . ': ' . $art['stellen'][$stelle]['name']);
        hinweis_setzen('„' . $art['stellen'][$stelle]['name'] . '“ ist gespeichert.');
        weiterleiten($hier . '#stelle-' . $stelle);
}

$alle = eintraege_laden($schluessel);
$abgelaufen = array_values(array_filter($alle, fn (array $eintrag): bool => $eintrag['zustand'] === 'abgelaufen'));
$aktuelle = array_values(array_filter($alle, fn (array $eintrag): bool => $eintrag['zustand'] !== 'abgelaufen'));
$besucher = $art['eigene_seite'] ? besucher_je_seite() : [];
$neu = '<a class="knopf" href="/admin/inhalt.php?art=' . e($schluessel) . '">' . symbol('plus') . 'Neu: ' . e($art['eintrag']) . '</a>';
$seite = seiten()[$art['seite']];

$liste = function (array $eintraege) use ($art, $schluessel, $besucher, $hier): void {
    $sortierbar = $art['sortierung'] === 'hand' && count($eintraege) > 1;
    echo '<ul class="liste' . ($sortierbar ? ' sortierbar' : '') . '">';
    foreach ($eintraege as $i => $eintrag):
        $mit_datei = array_filter(array_keys(dateifelder($art)), fn (string $feld): bool => datei_finden(dateibezug($eintrag['id'], $feld)) !== null);
        $abrufe = $mit_datei ? abrufe_30_tage($eintrag['id']) : null; ?>
    <li>
        <a class="zeile" href="/admin/inhalt.php?art=<?= e($schluessel) ?>&amp;id=<?= $eintrag['id'] ?>">
            <span class="haupt"><strong><?= e($eintrag['titel']) ?></strong><span class="hilfe"><?= e(eintrag_nebentext($art, $eintrag)) ?></span></span>
            <span class="neben"><span class="marker<?= $eintrag['zustand'] === 'sichtbar' ? ' gut' : '' ?>"><?= ZUSTAENDE[$eintrag['zustand']] ?></span>
<?php if ($art['eigene_seite']): $anzahl = (int) ($besucher[$schluessel . '/' . $eintrag['id']] ?? 0); ?>
                <span class="hilfe"><?= zahl($anzahl) ?> Besucher in 30 Tagen</span>
<?php endif; ?>
<?php if ($abrufe !== null): ?>
                <span class="hilfe"><?= $abrufe === 1 ? '1 Download' : zahl($abrufe) . ' Downloads' ?> in 30 Tagen</span>
<?php endif; ?></span>
            <?= symbol('weiter') ?>
        </a>
<?php if ($sortierbar): ?>
        <form method="post" action="<?= e($hier) ?>" data-sofort>
            <?= csrf_feld() ?>
            <input type="hidden" name="eintrag" value="<?= $eintrag['id'] ?>">
            <button class="rundknopf" name="aktion" value="hoch" aria-label="<?= e($eintrag['titel']) ?> nach oben" title="Nach oben"<?= $i === 0 ? ' disabled' : '' ?>><?= symbol('hoch') ?></button>
            <button class="rundknopf" name="aktion" value="runter" aria-label="<?= e($eintrag['titel']) ?> nach unten" title="Nach unten"<?= $i === count($eintraege) - 1 ? ' disabled' : '' ?>><?= symbol('runter') ?></button>
        </form>
<?php endif; ?>
    </li>
<?php endforeach;
    echo '</ul>';
};

admin_kopf($art['name'], zurueck: ['/admin/inhalte.php', 'Zurück zu allen Inhalten'], aktion: $neu);
fehlermeldung($meldung);
?>
<p><?= e($art['hilfe'] !== '' ? $art['hilfe'] . ' ' : '') ?>Zu sehen auf der Seite <a href="/<?= e($seite['adresse']) ?>" target="_blank" rel="noopener">„<?= e($seite['name']) ?>“</a><?= ist_geschuetzt($art['seite']) ? ', geschützt mit einem Passwort' : '' ?>.</p>
<?php if (!$alle): ?>
<div class="leer">
    <?= symbol('inhalte') ?>
    <h2>Noch keine Einträge</h2>
    <p>Lege oben den ersten an. Du kannst ihn erst als Entwurf speichern.</p>
</div>
<?php elseif ($aktuelle): $liste($aktuelle); else: ?>
<p>Zurzeit ist nichts zu sehen. Alle Einträge sind abgelaufen.</p>
<?php endif; ?>
<?php if ($abgelaufen): ?>
<details class="karte">
    <summary>Abgelaufen (<?= count($abgelaufen) ?>)</summary>
    <p>Sie sind nicht mehr auf der Website. Ändere das Datum, um sie wieder zu zeigen.</p>
    <?php $liste($abgelaufen) ?>
</details>
<?php endif; ?>
<?php foreach ($art['stellen'] as $name => $stelle):
    $ist = stelle_einstellungen($art, $name); ?>
<form method="post" action="<?= e($hier) ?>#stelle-<?= e($name) ?>" class="karte" id="stelle-<?= e($name) ?>" novalidate>
    <h2><?= e($stelle['name']) ?><?= $ist['eingeschaltet'] ? '<span class="marker gut">An</span>' : '<span class="marker">Aus</span>' ?></h2>
    <?= csrf_feld() ?>
    <input type="hidden" name="stelle" value="<?= e($name) ?>">
    <div class="feld"><label class="haken"><input type="checkbox" name="an" value="1"<?= $ist['eingeschaltet'] ? ' checked' : '' ?>> Anzeigen</label></div>
<?php if ($stelle['auswahl']): ?>
    <div class="feld">
        <label for="welche-<?= e($name) ?>">Welche Einträge?</label>
        <select id="welche-<?= e($name) ?>" name="welche">
            <option value="">Nur die, bei denen es angekreuzt ist</option>
            <option value="neueste"<?= $ist['neueste'] ? ' selected' : '' ?>>Automatisch die ersten aus der Liste</option>
        </select>
    </div>
<?php endif; ?>
    <div class="feld">
        <label for="anzahl-<?= e($name) ?>">Höchstens so viele</label>
        <input type="number" id="anzahl-<?= e($name) ?>" name="anzahl" min="1" max="<?= INHALT_ANZAHL_MAX ?>" value="<?= $ist['anzahl'] ?>">
    </div>
    <button class="knopf" name="aktion" value="stelle">Speichern</button>
</form>
<?php endforeach;
admin_fuss();
