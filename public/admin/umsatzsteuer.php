<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Liste der Zeiträume eines Kalenderjahrs. Mit zeit die Werte eines Zeitraums, mit kz dazu die Buchungen hinter einer Zeile.
$jahre = ustjahre($firma['id']);
$wahl = aus_adresse('zeit');
$jahr = (int) ($wahl !== '' ? substr($wahl, 0, 4) : aus_adresse('jahr'));
$jahr = in_array($jahr, $jahre, true) ? $jahr : (in_array((int) date('Y'), $jahre, true) ? (int) date('Y') : $jahre[0]);
$angaben = ustangaben($firma['id'], $jahr);
$zeiten = ustzeitraeume($jahr, $angaben);
$zeit = $zeiten[$wahl] ?? null;
if ($wahl !== '' && !$zeit) {
    weiterleiten('/admin/umsatzsteuer.php?jahr=' . $jahr);
}
$fehler = [];
$problem = null;
if (eingabe('aktion') === 'angaben') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    $sonder = eingabe('sonder') === '' ? 0 : buchbetrag(eingabe('sonder'));
    if (!isset(USTTURNUS[eingabe('turnus')])) {
        $fehler['turnus'] = 'Bitte auswählen.';
    }
    if ($sonder === null) {
        $fehler['sonder'] = 'Bitte einen Betrag wie 150,00 eingeben.';
    }
    if (!$fehler) {
        $dauer = eingabe('turnus') !== 'jahr' && eingabe('dauerfrist') === '1';
        ustangaben_speichern($firma['id'], $jahr, ['turnus' => eingabe('turnus'), 'dauerfrist' => (int) $dauer, 'sonder' => $dauer && eingabe('turnus') === 'monat' ? $sonder : 0]);
        hinweis_setzen('Die Angaben sind gespeichert.');
        weiterleiten('/admin/umsatzsteuer.php?jahr=' . $jahr);
    }
} elseif ($zeit && eingabe('aktion') === 'abgegeben') {
    anmeldung_verlangen(bereich: 'festschreiben');
    $problem = buch_versuchen(fn () => ustmeldung_speichern($firma['id'], $wahl, $zeit, eingabe('gesehen')));
    if ($problem === null) {
        hinweis_setzen('Vermerkt: ' . $zeit['name'] . ' ist abgegeben.');
        weiterleiten('/admin/umsatzsteuer.php?jahr=' . $jahr);
    }
}

if (!$zeit):
    admin_kopf('Umsatzsteuer', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen']); ?>
<?php if (count($jahre) > 1): ?>
<nav class="zeitraum" aria-label="Jahr">
<?php foreach ($jahre as $eines): ?>
    <a href="/admin/umsatzsteuer.php?jahr=<?= $eines ?>"<?= $eines === $jahr ? ' aria-current="true"' : '' ?>><?= $eines ?></a>
<?php endforeach; ?>
</nav>
<?php endif; ?>
<ul class="liste">
<?php foreach (ustuebersicht($firma['id'], $jahr) as $schluessel => $eine): ?>
    <li><a class="zeile" href="/admin/umsatzsteuer.php?zeit=<?= $schluessel ?>">
        <span class="haupt"><strong><?= $eine['name'] ?></strong><span class="hilfe"><?= $eine['zahllast'] < 0 ? 'Du bekommst Geld zurück' : ($eine['zahllast'] > 0 ? 'Zu zahlen' : 'Nichts zu zahlen') ?><?= $eine['unklar'] ? ', ' . ($eine['unklar'] === 1 ? 'eine Buchung ist' : $eine['unklar'] . ' Buchungen sind') . ' unklar' : '' ?></span></span>
        <span class="neben"><?= betrag_text(abs($eine['zahllast'])) ?> €<span class="marker<?= $eine['stand']['farbe'] ?>"><?= $eine['stand']['text'] ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php if (leitet_team()): ?>
<details class="karte"<?= $fehler ? ' open' : '' ?>>
    <summary>Wie oft gibst du ab?</summary>
    <form method="post" action="/admin/umsatzsteuer.php?jahr=<?= $jahr ?>" novalidate>
        <?= buch_felder($firma) ?>
        <p class="hilfe">Das legt das Finanzamt fest. Üblich ist jeden Monat ab 9.000 € Umsatzsteuer im Vorjahr, sonst jedes Quartal. Bis 2.000 € reicht oft die Erklärung für das ganze Jahr. Die Angabe gilt auch für die Jahre danach.</p>
        <div class="feld"><label for="turnus">Voranmeldung</label><select id="turnus" name="turnus">
<?php foreach (USTTURNUS as $turnus => $name): ?>
            <option value="<?= $turnus ?>"<?= ($fehler ? eingabe('turnus') : $angaben['turnus']) === $turnus ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach; ?>
        </select></div>
<?php schalter('dauerfrist', 'Das Finanzamt hat mir eine Dauerfristverlängerung gegeben', $fehler ? eingabe('dauerfrist') === '1' : (bool) $angaben['dauerfrist'], 'Dann ist jede Voranmeldung einen Monat später fällig.');
    formularfeld('sonder', 'Sondervorauszahlung für ' . $jahr, $fehler ? eingabe('sonder') : ($angaben['sonder'] ? betrag_text($angaben['sonder']) : ''), ['fehler' => $fehler['sonder'] ?? null, 'hilfe' => 'Nur bei monatlicher Abgabe mit Dauerfristverlängerung. Sie wird im Dezember abgezogen.']); ?>
        <button class="knopf" name="aktion" value="angaben">Speichern</button>
    </form>
</details>
<?php endif; ?>
<p class="hilfe">Fällt ein Termin auf ein Wochenende, steht hier der Montag danach. Feiertage sind nicht eingerechnet.</p>
<?php else:
    $ergebnis = umsatzsteuer_berechnen($firma['id'], $zeit['von'], $zeit['bis'], $zeit['sonder']);
    $werte = $ergebnis['werte'];
    $ganzes_jahr = strlen($wahl) === 4;
    $meldungen = ustmeldungen($firma['id'], $wahl);
    $stand = ustzeitraum_stand($zeit, $meldungen[0] ?? null, $werte);
    $entwuerfe = buchentwuerfe_zahl($firma['id'], $zeit['von'], $zeit['bis']);
    $kz = aus_adresse('kz');
    if (ctype_digit($kz) && isset($ergebnis['bewegungen'][$kz])) {
        $name = isset(USTVORSTEUER[$kz]) ? USTVORSTEUER[$kz][1] : USTFELDER[$kz][1];
        admin_kopf($name . ', ' . $zeit['name'], zurueck: ['/admin/umsatzsteuer.php?zeit=' . $wahl, 'Zurück zu ' . $zeit['name']]);
        buchungsliste($firma['id'], $ergebnis['bewegungen'][$kz], '/admin/umsatzsteuer.php', ['zeit' => $wahl, 'kz' => $kz]);
        admin_fuss();
        exit;
    }
    admin_kopf('Umsatzsteuer, ' . $zeit['name'], zurueck: ['/admin/umsatzsteuer.php?jahr=' . $jahr, 'Zurück zur Umsatzsteuer']);
    fehlermeldung($problem);
    $wert = fn (int $cent, bool $euro = false): string => $euro ? number_format(intdiv($cent, 100), 0, ',', '.') : betrag_text($cent);
    $link = fn (int $feld, string $text): string => isset($ergebnis['bewegungen'][$feld]) ? '<a href="/admin/umsatzsteuer.php?zeit=' . $wahl . '&amp;kz=' . $feld . '">' . e($text) . '</a>' : e($text); ?>
<section class="karte">
    <h2><?= $werte['83'] < 0 ? 'Du bekommst zurück' : 'Zu zahlen' ?><span class="marker<?= $stand['farbe'] ?>"><?= $stand['text'] ?></span></h2>
    <dl class="kennzahlen">
        <div><dt><?= $werte['83'] < 0 ? 'Überschuss' : 'Zahllast' ?></dt><dd><?= betrag_text(abs($werte['83'])) ?> €</dd></div>
        <div><dt>Fällig am</dt><dd><?= tag_text($zeit['faellig']) ?></dd></div>
    </dl>
    <p class="hilfe">Nach deinen Konten sind es <?= betrag_text($ergebnis['gebucht']) ?> €. Ein kleiner Unterschied ist normal, denn das Formular rechnet mit vollen Euro.</p>
</section>
<?php if ($stand['text'] === 'Geändert'): ?>
<p class="meldung fehler" role="alert">Seit der Abgabe am <?= date('d.m.Y', $meldungen[0]['zeit']) ?> hat sich etwas geändert. Gemeldet waren <?= betrag_text($meldungen[0]['werte']['83']) ?> €, jetzt sind es <?= betrag_text($werte['83']) ?> €. Gib in ELSTER eine berichtigte Anmeldung ab und vermerke sie hier.</p>
<?php endif;
    if ($entwuerfe): ?>
<div class="tipp">
    <p><strong><?= $entwuerfe === 1 ? 'Ein Entwurf fehlt' : $entwuerfe . ' Entwürfe fehlen' ?> in diesen Werten</strong><br>Schreibe sie zuerst fest oder verwirf sie.</p>
    <a class="knopf klein" href="/admin/journal.php?stand=Entwurf">Ansehen</a>
</div>
<?php endif;
    if ($ergebnis['unklar']): ?>
<section class="karte">
    <h2>Unklar<span class="marker farbe-rot"><?= count($ergebnis['unklar']) ?></span></h2>
    <p>Diese Buchungen fehlen unten ganz oder zum Teil. Lege beim Steuerschlüssel fest, in welche Zeile er gehört, oder storniere die Buchung und buche sie mit dem passenden Schlüssel neu.</p>
<?php foreach (array_count_values($ergebnis['unklar']) as $grund => $anzahl): ?>
    <p class="hilfe"><?= e($grund) ?> (<?= $anzahl ?>)</p>
<?php endforeach;
        buchungsliste($firma['id'], array_fill_keys(array_slice(array_keys($ergebnis['unklar']), 0, 20), null), '', []);
        if (leitet_team()): ?>
    <a class="knopf zweitrangig klein" href="/admin/steuerschluessel.php">Steuerschlüssel ansehen</a>
<?php endif; ?>
</section>
<?php endif; ?>
<div class="tabelle"><table class="formularwerte<?= $ganzes_jahr ? '' : ' mit-zeile' ?>">
    <caption><?= $ganzes_jahr ? 'Summen für das ganze Jahr' : 'Werte für die Voranmeldung' ?></caption>
    <thead><tr><?= $ganzes_jahr ? '' : '<th>Zeile</th>' ?><th>Bezeichnung</th><th class="zahl">Betrag ohne Steuer</th><th class="zahl">Steuer</th></tr></thead>
    <tbody>
<?php foreach (USTFELDER as $feld => [$zeile, $name, , $steuerfeld]):
        if ($feld === 66 || (!isset($werte[$feld]) && !isset($werte[$steuerfeld]))) {
            continue;
        }
        $steuer = $steuerfeld === 'elster' ? intdiv(($werte[$feld] ?? 0) * USTFELD_SATZ[$feld], 10000) : ($steuerfeld === '' ? null : $werte[$steuerfeld] ?? 0); ?>
        <tr><?= $ganzes_jahr ? '' : '<td>' . $zeile . '</td>' ?><td><?= $link($feld, $name) ?></td><td class="zahl"><?= $wert($werte[$feld] ?? 0, true) ?><?= $ganzes_jahr ? '' : ' <span class="kz">' . $feld . '</span>' ?></td>
            <td class="zahl"><?= $steuer === null ? '' : $wert($steuer) . ($ganzes_jahr || $steuerfeld === 'elster' ? '' : ' <span class="kz">' . $steuerfeld . '</span>') ?></td></tr>
<?php endforeach;
    if (array_intersect_key($werte, USTVORSTEUER + [39 => 0])): ?>
        <tr class="gruppe"><?= $ganzes_jahr ? '' : '<th></th>' ?><th colspan="3">Davon geht ab</th></tr>
<?php endif;
    foreach (USTVORSTEUER as $feld => [$zeile, $name]):
        if (!isset($werte[$feld])) {
            continue;
        } ?>
        <tr><?= $ganzes_jahr ? '' : '<td>' . $zeile . '</td>' ?><td><?= $link($feld, $name) ?></td><td></td><td class="zahl"><?= $wert($werte[$feld]) ?><?= $ganzes_jahr ? '' : ' <span class="kz">' . $feld . '</span>' ?></td></tr>
<?php endforeach;
    if (isset($werte['39'])): ?>
        <tr><td>49</td><td>Abzug der Sondervorauszahlung</td><td></td><td class="zahl"><?= $wert($werte['39']) ?> <span class="kz">39</span></td></tr>
<?php endif; ?>
    </tbody>
    <tfoot><tr><?= $ganzes_jahr ? '' : '<th>50</th>' ?><th colspan="2"><?= $werte['83'] < 0 ? 'Überschuss' : 'Zahllast' ?></th><th class="zahl"><?= $wert($werte['83']) ?><?= $ganzes_jahr ? '' : ' <span class="kz">83</span>' ?></th></tr></tfoot>
</table></div>
<?php if ($ganzes_jahr): ?>
<p class="hilfe">Die Umsatzsteuererklärung für das Jahr hat eigene Zeilen. Übertrage die Werte nach ihrer Bezeichnung. Sie enthalten noch nicht, was du mit den Voranmeldungen schon gezahlt hast.</p>
<?php else: ?>
<p class="hilfe">Die kleinen Nummern sind die Kennzahlen im Formular. Steht bei der Steuer keine, rechnet ELSTER sie selbst aus. Zeilen und Kennzahlen sind mit dem amtlichen Vordruck für 2026 verglichen.<?= $jahr === 2026 ? '' : ' In anderen Jahren können die Zeilen etwas verschoben sein, achte auf die Bezeichnung.' ?></p>
<?php endif;
    if ($eu = ($werte['41'] ?? 0) + ($werte['21'] ?? 0)): ?>
<div class="tipp"><p><strong>Zusammenfassende Meldung nicht vergessen</strong><br>Verkäufe an Firmen in der EU über <?= $wert($eu, true) ?> € meldest du zusätzlich beim Bundeszentralamt für Steuern, nach Kunden getrennt. Das macht das Backend nicht.</p></div>
<?php endif;
    if ($stand['offen'] && $zeit['bis'] < date('Y-m-d') && darf('festschreiben')): ?>
<form method="post" class="karte" data-sofort>
    <?= buch_felder($firma) ?>
    <input type="hidden" name="gesehen" value="<?= ustwerte_summe($werte) ?>">
    <p>Tippe die Werte bei <a href="https://www.elster.de" target="_blank" rel="noopener">ELSTER</a> ein und sende sie dort ab. Danach vermerkst du es hier. Das Backend merkt sich die Werte und sagt dir, wenn sich später etwas daran ändert.</p>
    <button class="knopf" name="aktion" value="abgegeben">Habe ich abgegeben</button>
</form>
<?php endif;
    if ($meldungen): ?>
<section class="karte">
    <h2>Abgegeben</h2>
    <ul class="liste">
<?php foreach ($meldungen as $i => $meldung): ?>
        <li class="zeile"><span class="haupt"><strong><?= betrag_text($meldung['werte']['83']) ?> €</strong><span class="hilfe"><?= date('d.m.Y, H:i', $meldung['zeit']) ?> Uhr, <?= e($meldung['wer']) ?></span></span><span class="neben"><?= $i < count($meldungen) - 1 ? 'Berichtigung' : '' ?></span></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif;
endif;
admin_fuss();
