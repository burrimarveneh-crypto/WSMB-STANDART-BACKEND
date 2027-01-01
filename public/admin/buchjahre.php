<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Monate sperren und öffnen. Mit id die Steuereinstellungen eines Geschäftsjahrs.
$jahre = buchjahre($firma['id']);
$aktion = eingabe('aktion');
$problem = null;
$felder = [
    'gewinn' => ['So wird der Gewinn ermittelt', 'auswahl', 'pflicht' => true, 'optionen' => array_values(GEWINN_ARTEN)],
    'umsatzsteuer' => ['Umsatzsteuer', 'auswahl', 'pflicht' => true, 'optionen' => array_values(UMSATZSTEUER_ARTEN)],
    'versteuerung' => ['Wann die Umsatzsteuer fällig wird', 'auswahl', 'pflicht' => true, 'optionen' => array_values(VERSTEUERUNG_ARTEN)],
];

if (aus_adresse('id') !== '') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    $jahr = $jahre[(int) aus_adresse('id')] ?? weiterleiten('/admin/buchjahre.php');
    $werte = ['gewinn' => GEWINN_ARTEN[$jahr['gewinn']], 'umsatzsteuer' => UMSATZSTEUER_ARTEN[$jahr['umsatzsteuer']], 'versteuerung' => VERSTEUERUNG_ARTEN[$jahr['versteuerung']]];
    $fehler = [];
    // Monate, ab denen sich die Umsatzsteuer noch ändern lässt.
    $frei = jahr_steuer_frei_ab($jahr);
    $ab_monate = $frei === null ? [] : array_column(array_filter(buchmonate($firma['id']), fn (array $monat): bool => $monat['jahr'] === $jahr['id'] && $monat['beginn'] >= $frei), null, 'beginn');
    if ($aktion === 'speichern') {
        [$werte, $fehler] = felder_pruefen($felder, $_POST);
        if (!$fehler) {
            $problem = buch_versuchen(fn () => jahr_aendern($firma['id'], $jahr, ['gewinn' => array_search($werte['gewinn'], GEWINN_ARTEN, true), 'umsatzsteuer' => array_search($werte['umsatzsteuer'], UMSATZSTEUER_ARTEN, true), 'versteuerung' => array_search($werte['versteuerung'], VERSTEUERUNG_ARTEN, true)], eingabe('ab')));
            hinweis_setzen($problem ?? 'Gespeichert.');
            weiterleiten('/admin/buchjahre.php');
        }
    }
    admin_kopf('Geschäftsjahr ' . buchjahr_name($jahr), zurueck: ['/admin/buchjahre.php', 'Zurück zu den Monaten']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>So rechnet das Finanzamt</legend>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
<?php if ($ab_monate): ?>
        <div class="feld"><label for="ab">Eine Änderung der Umsatzsteuer gilt ab</label><select id="ab" name="ab" aria-describedby="ab-hilfe">
<?php foreach ($ab_monate as $beginn => $monat): ?>
            <option value="<?= $beginn ?>"<?= eingabe('ab') === $beginn ? ' selected' : '' ?>><?= buchmonat_name($monat) ?></option>
<?php endforeach; ?>
        </select>
        <p class="hilfe" id="ab-hilfe">Zur Wahl stehen nur Monate ohne feste Buchungen. Alles davor bleibt, wie es ist. Muss es früher gelten, storniere zuerst die Buchungen ab diesem Monat.</p></div>
<?php else: ?>
        <p class="hilfe">Die Umsatzsteuer lässt sich in diesem Geschäftsjahr nicht mehr ändern, denn im letzten Monat ist schon fest gebucht.</p>
<?php endif; ?>
    </fieldset>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern">Speichern</button></div>
</form>
<?php admin_fuss();
    exit;
}

if ($aktion === 'sperren') {
    anmeldung_verlangen(bereich: 'festschreiben');
    $problem = buch_versuchen(fn () => monat_sperren($firma['id'], (int) eingabe('monat')));
} elseif ($aktion === 'oeffnen') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    $grund = mb_substr(trim((string) preg_replace('/\s+/u', ' ', eingabe('grund'))), 0, 200);
    $problem = $grund === '' ? 'Bitte schreibe dazu, warum du den Monat wieder öffnest.' : buch_versuchen(fn () => monat_oeffnen($firma['id'], (int) eingabe('monat'), $grund));
} elseif ($aktion === 'jahr') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    // Ein Doppelklick soll kein zweites Jahr anlegen.
    if ((int) eingabe('nach') === array_key_first($jahre)) {
        naechstes_jahr_anlegen($firma['id']);
    }
}
if ($aktion !== '' && $problem === null) {
    hinweis_setzen(['sperren' => 'Der Monat ist gesperrt.', 'oeffnen' => 'Der Monat ist wieder offen.', 'jahr' => 'Das nächste Geschäftsjahr ist angelegt.'][$aktion] ?? 'Es wurde nichts geändert.');
    weiterleiten('/admin/buchjahre.php');
}

$monate = buchmonate($firma['id']);
$naechster = naechster_monat($monate)['id'] ?? 0;
$gesperrt = array_filter($monate, fn (array $monat): bool => (bool) $monat['gesperrt']);
$letzter = $gesperrt ? array_key_last($gesperrt) : 0;
$heute = date('Y-m-d');
admin_kopf('Monate', aktion: !leitet_team() ? '' : '<form method="post" data-sofort>' . buch_felder($firma) . '<input type="hidden" name="nach" value="' . array_key_first($jahre) . '"><button class="knopf zweitrangig" name="aktion" value="jahr">' . symbol('plus') . 'Nächstes Geschäftsjahr</button></form>');
buch_reiter('buchjahre', $firma);
fehlermeldung($problem); ?>
<p>Ist ein Monat fertig gebucht, sperre ihn. Danach lässt sich darin nichts mehr buchen. Gesperrt wird immer der Reihe nach. Ist das ganze Jahr fertig, geht es mit dem <a href="/admin/jahresabschluss.php">Jahresabschluss</a> weiter.</p>
<?php foreach ($jahre as $id => $jahr): ?>
<section class="karte">
    <h2>Geschäftsjahr <?= buchjahr_name($jahr) ?><?php if (abschluss_zu_jahr($id)): ?><span class="marker gut">Abgeschlossen</span><?php elseif (leitet_team()): ?><a class="knopf klein zweitrangig" href="/admin/buchjahre.php?id=<?= $id ?>">Steuer einstellen</a><?php endif; ?></h2>
    <p class="hilfe"><?= e(trim(strtok(GEWINN_ARTEN[$jahr['gewinn']], '('))) ?>, <?= e(lcfirst(UMSATZSTEUER_ARTEN[$jahr['umsatzsteuer']])) ?><?= $jahr['umsatzsteuer'] === 'klein' ? '' : ', ' . strtok(VERSTEUERUNG_ARTEN[$jahr['versteuerung']], ':') ?><?= jahr_steuer_gemischt($jahr) ? '. In den ersten Monaten galt noch etwas anderes' : '' ?></p>
    <ul class="fehlliste">
<?php foreach (array_filter($monate, fn (array $monat): bool => $monat['jahr'] === $id) as $monat): ?>
        <li><span><strong><?= buchmonat_name($monat) ?></strong><?= $monat['entwuerfe'] ? '<br><span class="hilfe">' . ($monat['entwuerfe'] === 1 ? 'Ein Entwurf' : $monat['entwuerfe'] . ' Entwürfe') . '</span>' : '' ?></span>
<?php if ($monat['id'] === $naechster && $monat['ende'] < $heute && !$monat['entwuerfe'] && darf('festschreiben')): ?>
            <form method="post" data-sofort>
                <?= buch_felder($firma) ?>
                <input type="hidden" name="monat" value="<?= $monat['id'] ?>">
                <button class="knopf klein" name="aktion" value="sperren">Monat sperren</button>
            </form>
<?php else: ?>
            <span class="marker<?= $monat['gesperrt'] ? ' gut' : '' ?>"><?= $monat['gesperrt'] ? 'Gesperrt' : 'Offen' ?></span>
<?php endif; ?></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endforeach; ?>
<?php if ($letzter && leitet_team() && !abschluss_zu_jahr($monate[$letzter]['jahr'])): ?>
<details class="karte"<?= $problem !== null && $aktion === 'oeffnen' ? ' open' : '' ?>>
    <summary><?= buchmonat_name($monate[$letzter]) ?> wieder öffnen</summary>
    <p>Nur für den Notfall. Einen Fehler berichtigst du besser, indem du die Buchung stornierst. Das Öffnen steht mit deiner Begründung im Verlauf.</p>
    <form method="post">
        <?= buch_felder($firma) ?>
        <input type="hidden" name="monat" value="<?= $letzter ?>">
<?php formularfeld('grund', 'Warum?', eingabe('grund'), ['pflicht' => true]); ?>
        <button class="knopf zweitrangig" name="aktion" value="oeffnen">Monat öffnen</button>
    </form>
</details>
<?php endif;
admin_fuss();
