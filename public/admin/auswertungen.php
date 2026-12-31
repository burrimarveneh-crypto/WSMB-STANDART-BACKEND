<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

$offen = 0;
$naechste = null;
foreach (ustjahre($firma['id']) as $jahr) {
    if ($jahr < (int) date('Y') - 1 || $jahr > (int) date('Y')) {
        continue;
    }
    foreach (ustuebersicht($firma['id'], $jahr) as $schluessel => $zeit) {
        if ($zeit['stand']['offen'] && strlen((string) $schluessel) > 4) {
            $offen++;
            $naechste = $naechste === null || $zeit['faellig'] < $naechste ? $zeit['faellig'] : $naechste;
        }
    }
}
$fehlend = count(anlagen_fehlend($firma['id']));
admin_kopf('Auswertungen');
buch_reiter('auswertungen', $firma); ?>
<ul class="liste">
<?php foreach ([
    ['umsatzsteuer.php', 'rechtliches', 'Umsatzsteuer', 'Die Werte für die Voranmeldung zum Eintippen in ELSTER', $offen ? ($offen === 1 ? 'Eine offen, fällig am ' : $offen . ' offen, die erste fällig am ') . tag_text($naechste) : ''],
    ['gewinn.php', 'analysen', 'Gewinn', 'Einnahmen und Ausgaben im Vergleich zum Vorjahr', ''],
    ['euer.php', 'seiten', 'Einnahmenüberschussrechnung', 'Die Werte für die Anlage EÜR deiner Steuererklärung', ''],
    ['anschaffungen.php', 'medien', 'Anschaffungen', 'Computer, Möbel, Fahrzeuge und ihre Abschreibung', $fehlend ? ($fehlend === 1 ? 'Ein Kauf fehlt' : $fehlend . ' Käufe fehlen') . ' in der Liste' : ''],
] as [$seite, $symbol, $name, $text, $stand]): ?>
    <li><a class="zeile" href="/admin/<?= $seite ?>">
        <span class="zeilensymbol"><?= symbol($symbol) ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= $text ?></span></span>
        <span class="neben"><?= $stand === '' ? '' : '<span class="marker">' . $stand . '</span>' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<p class="hilfe">Hier zählen nur feste Buchungen, Entwürfe nicht. Das Backend rechnet, sendet aber nichts an das Finanzamt. Lass die Zahlen am Anfang von einem Steuerbüro prüfen.</p>
<?php admin_fuss();
