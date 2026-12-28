<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
admin_starten();
anmeldung_verlangen(bereich: 'seiten');

$schluessel = is_string($_GET['seite'] ?? null) ? $_GET['seite'] : '';
$seite = seite_laden($schluessel) ?? weiterleiten('/admin/seiten.php');
$hier = '/admin/seite.php?seite=' . $schluessel;
$werte = ['google' => (string) $seite['google']] + $seite;
$fehler = [];
$meldung = null;
$platz = eingabe('platz');
$medium = $seite['medien'][$platz] ?? null;

switch (eingabe('aktion')) {
    case 'speichern':
        [$werte, $fehler] = felder_pruefen(SEITEN_FELDER, $_POST);
        if ($fehler) {
            $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.';
            break;
        }
        seite_speichern($schluessel, $werte);
        protokollieren('Titel und SEO geändert', $seite['name']);
        hinweis_setzen('Titel und SEO sind gespeichert.');
        weiterleiten($hier);
    case 'bild':
        [$bild, $problem] = feld_pruefen(['Bild', 'bild', 'pflicht' => true], $_POST['bild'] ?? '');
        if (!$medium || $problem !== null) {
            $meldung = $problem ?? 'Dieses Bild gibt es auf der Seite nicht mehr.';
            break;
        }
        seitenbild_setzen($schluessel, $platz, (int) $bild);
        protokollieren('Seitenbild geändert', $seite['name'] . ': ' . $medium['name']);
        hinweis_setzen('„' . $medium['name'] . '“ ist geändert.');
        weiterleiten($hier . '#medien');
    case 'bild-loeschen':
        if ($medium) {
            seitenbild_setzen($schluessel, $platz, null);
            protokollieren('Seitenbild gelöscht', $seite['name'] . ': ' . $medium['name']);
            hinweis_setzen('„' . $medium['name'] . '“ ist von der Seite gelöscht.');
        }
        weiterleiten($hier . '#medien');
    case 'bild-original':
        if ($medium) {
            seitenbild_zuruecksetzen($schluessel, $platz);
            protokollieren('Seitenbild zurückgesetzt', $seite['name'] . ': ' . $medium['name']);
            hinweis_setzen('„' . $medium['name'] . '“ zeigt wieder das ursprüngliche Bild.');
        }
        weiterleiten($hier . '#medien');
}

$zeitraum = is_string($_GET['zeitraum'] ?? null) && isset(ZEITRAEUME[$_GET['zeitraum']]) ? $_GET['zeitraum'] : '30';
$besuche = besuche_auswerten($schluessel, $zeitraum);
$medien = seitenmedien($seite, 'klein');

admin_kopf(
    $seite['name'],
    zurueck: ['/admin/seiten.php', 'Zurück zu allen Seiten'],
    aktion: '<a class="knopf zweitrangig" href="/' . e($seite['adresse']) . '" target="_blank" rel="noopener">Seite ansehen' . symbol('extern') . '</a>'
);
fehlermeldung($meldung);
?>
<form method="post" action="<?= e($hier) ?>" class="karte" novalidate>
    <h2>Titel und SEO</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben(SEITEN_FELDER, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>

<section class="karte" id="medien">
    <h2>Seitenmedien</h2>
<?php if (!$medien): ?>
    <p>Auf dieser Seite gibt es keine Bilder.</p>
<?php endif; ?>
    <ul class="seitenmedien">
<?php foreach ($medien as $name => $eintrag): ?>
        <li>
            <div class="bildplatz"><?= $eintrag['html'] ?: '<span>Gelöscht, wird nicht angezeigt</span>' ?></div>
            <strong><?= e($eintrag['name']) ?></strong>
            <div class="bildaktionen">
                <form method="post" action="<?= e($hier) ?>" data-bildfeld data-sofort>
                    <?= csrf_feld() ?>
                    <input type="hidden" name="aktion" value="bild">
                    <input type="hidden" name="platz" value="<?= e($name) ?>">
                    <input type="hidden" name="bild" data-bildwert>
                    <button type="button" class="knopf klein zweitrangig" data-bild-waehlen aria-label="<?= e($eintrag['name']) ?> ändern"><?= symbol('medien') ?>Ändern</button>
                </form>
                <form method="post" action="<?= e($hier) ?>">
                    <?= csrf_feld() ?>
                    <input type="hidden" name="platz" value="<?= e($name) ?>">
<?php if ($eintrag['zustand'] !== 'geloescht'): ?>
                    <button class="knopf klein zweitrangig weg" name="aktion" value="bild-loeschen" aria-label="<?= e($eintrag['name']) ?> löschen"><?= symbol('loeschen') ?>Löschen</button>
<?php endif; ?>
<?php if ($eintrag['zustand'] !== 'original'): ?>
                    <button class="knopf klein zweitrangig" name="aktion" value="bild-original"><?= symbol('original') ?>Original</button>
<?php endif; ?>
                </form>
<?php if ($eintrag['zustand'] === 'ersetzt' && darf('medien')): ?>
                <a class="knopf klein zweitrangig" href="/admin/bild.php?id=<?= $eintrag['bild']['id'] ?>"><?= symbol('design') ?><?= $eintrag['bild']['alt'] === '' ? 'Beschreibung fehlt' : 'Beschreibung' ?></a>
<?php endif; ?>
            </div>
        </li>
<?php endforeach; ?>
    </ul>
</section>

<section class="karte" id="besucher">
    <h2>Besucher</h2>
    <nav class="zeitraum" aria-label="Zeitraum">
<?php foreach (ZEITRAEUME as $wert => $text): ?>
        <a href="<?= e($hier . '&zeitraum=' . $wert) ?>#besucher"<?= (string) $wert === $zeitraum ? ' aria-current="true"' : '' ?>><?= e($text) ?></a>
<?php endforeach; ?>
    </nav>
<?php besuche_ausgeben($besuche) ?>
</section>
<?php admin_fuss();
