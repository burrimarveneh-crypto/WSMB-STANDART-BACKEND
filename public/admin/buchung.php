<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
$id = (int) aus_adresse('id');
$buchung = buchung_laden($firma['id'], $id) ?? weiterleiten('/admin/buchhaltung.php');
$aktion = eingabe('aktion');
$problem = null;

if ($aktion === 'verwerfen') {
    $problem = buch_versuchen(fn () => buchung_verwerfen($firma['id'], $id));
    if ($problem === null) {
        hinweis_setzen('Der Entwurf ist verworfen.');
        weiterleiten('/admin/buchhaltung.php');
    }
} elseif ($aktion === 'festschreiben') {
    anmeldung_verlangen(bereich: 'festschreiben');
    $problem = $buchung['status'] === 'entwurf' && eingabe('geprueft') !== '1' && buchung_bedenken($firma['id'], $buchung) ? 'Bitte sieh dir den Hinweis an und bestätige, dass die Buchung so stimmt.'
        : buch_versuchen(fn () => buchung_festschreiben($firma['id'], $id, eingabe('stand')));
    if ($problem === null) {
        hinweis_setzen('Die Buchung ist festgeschrieben.');
        weiterleiten('/admin/buchung.php?id=' . $id);
    }
} elseif ($aktion === 'stornieren' || $aktion === 'berichtigen') {
    anmeldung_verlangen(bereich: 'festschreiben');
    $problem = buch_versuchen(fn () => buchung_stornieren($firma['id'], $id));
    if ($problem === null) {
        hinweis_setzen('Die Buchung ist storniert.' . ($aktion === 'berichtigen' ? ' Trage sie hier richtig ein.' : ''));
        weiterleiten($aktion === 'berichtigen' ? (($buchung['eingabe']['art'] ?? '') === BUCHUNGSART_ZAHLUNG ? '/admin/buchzahlung.php?posten=' . $buchung['eingabe']['posten'] : '/admin/buchen.php?kopie=' . $id) : '/admin/buchung.php?id=' . $id);
    }
}

if ($aktion === 'beleg' || $aktion === 'beleg_hochladen') {
    [$neue, $fehler] = $aktion === 'beleg' ? [[(int) eingabe('beleg')], []] : belege_hochladen($firma['id']);
    $problem = buch_versuchen(fn () => belege_zuordnen($firma['id'], $neue, $id)) ?? ($fehler ? implode(' ', $fehler) : null);
} elseif ($aktion === 'beleg_weg') {
    $problem = buch_versuchen(fn () => beleg_loesen($firma['id'], (int) eingabe('beleg'), $id));
}
if (str_starts_with($aktion, 'beleg') && $problem === null) {
    hinweis_setzen($aktion === 'beleg_weg' ? 'Der Beleg liegt wieder im Eingang.' : 'Der Beleg gehört jetzt zu dieser Buchung.');
    weiterleiten('/admin/buchung.php?id=' . $id);
}

$fest = $buchung['status'] === 'fest';
$gleich = array_sum(array_column($buchung['zeilen'], 'soll')) === array_sum(array_column($buchung['zeilen'], 'haben'));
$andere = buchung_laden($firma['id'], (int) ($buchung['storno_zu'] ?? $buchung['storniert_von']));
$zahlung = ($buchung['eingabe']['art'] ?? '') === BUCHUNGSART_ZAHLUNG;
$formular = '/admin/' . ($zahlung ? 'buchzahlung.php' : 'buchen.php');
$posten = $zahlung ? posten_laden($firma['id'], $buchung['eingabe']['posten']) : posten_zu_buchung($id);
$belege = belege_zu_buchung($id);
$umsaetze = umsaetze_zu_buchung($id);
$im_eingang = $buchung['storno_zu'] === null ? belege_laden($firma['id'], true, '', 50, 0)[0] : [];
$bedenken = $fest ? [] : buchung_bedenken($firma['id'], $buchung);
admin_kopf($fest ? 'Buchung ' . $buchung['nummer'] : 'Entwurf', zurueck: ['/admin/' . ($fest ? 'journal.php?jahr=' . $buchung['jahr'] : 'buchhaltung.php'), $fest ? 'Zurück zum Journal' : 'Zurück zur Übersicht'],
    aktion: $fest ? '' : '<a class="knopf zweitrangig" href="' . $formular . '?id=' . $id . '">' . symbol('design') . 'Ändern</a>');
fehlermeldung($problem);
if (!$gleich): ?>
<p class="meldung fehler">Soll und Haben sind nicht gleich. Ändere den Entwurf, bevor du ihn festschreibst.</p>
<?php endif;
foreach ($bedenken as [$text, $nummer]): ?>
<div class="tipp"><p><strong>Bitte prüfen</strong><br><?= e($text) ?></p><?php if ($nummer): ?><a class="knopf klein zweitrangig" href="/admin/buchung.php?id=<?= $nummer ?>">Ansehen</a><?php endif; ?></div>
<?php endforeach; ?>
<section class="karte">
    <h2><?= e($buchung['text']) ?><?= buchung_marker($buchung) ?></h2>
    <dl class="angaben spalten">
        <div><dt>Datum</dt><dd><?= tag_text($buchung['datum']) ?></dd></div>
        <div><dt>Belegnummer</dt><dd><?= e($buchung['belegnummer'] ?: 'Keine') ?></dd></div>
        <div><dt>Datum auf dem Beleg</dt><dd><?= tag_text($buchung['belegdatum']) ?></dd></div>
<?php if ($andere): ?>
        <div><dt><?= $buchung['storno_zu'] ? 'Storno zu' : 'Storniert mit' ?></dt><dd><a href="/admin/buchung.php?id=<?= $andere['id'] ?>">Buchung <?= $andere['nummer'] ?></a></dd></div>
<?php endif; ?>
<?php if (($buchung['eingabe']['name'] ?? '') !== ''): ?>
        <div><dt><?= isset($buchung['eingabe']['lieferant']) ? 'Lieferant' : 'Name' ?></dt><dd><?= e($buchung['eingabe']['name']) ?></dd></div>
<?php endif; ?>
<?php if ($posten): ?>
        <div><dt><?= $zahlung ? 'Zu Rechnung' : 'Noch offen' ?></dt><dd><a href="/admin/buchzahlung.php?posten=<?= $posten['id'] ?>"><?= $zahlung ? e($posten['nummer'] ?: posten_name($posten)) : betrag_text($posten['offen']) . ' €' ?></a></dd></div>
<?php endif; ?>
<?php foreach ($umsaetze as $umsatz): ?>
        <div><dt>Umsatz der Bank</dt><dd><a href="/admin/bankumsatz.php?id=<?= $umsatz['id'] ?>"><?= tag_text($umsatz['tag']) ?>, <?= betrag_text($umsatz['betrag']) ?> €</a></dd></div>
<?php endforeach; ?>
        <div><dt>Im Verlauf</dt><dd>Vorgang <?= $id ?></dd></div>
        <div><dt>Angelegt</dt><dd><?= date('d.m.Y, H:i', $buchung['erstellt_am']) ?> Uhr, <?= e($buchung['erstellt_von']) ?></dd></div>
<?php if ($fest): ?>
        <div><dt>Festgeschrieben</dt><dd><?= date('d.m.Y, H:i', $buchung['fest_am']) ?> Uhr, <?= e($buchung['fest_von']) ?></dd></div>
<?php endif; ?>
    </dl>
<?php buchungszeilen($buchung); ?>
</section>
<?php if ($belege || ($buchung['storno_zu'] === null && ($im_eingang || darf('hochladen')))): ?>
<section class="karte" id="belege">
    <h2>Belege</h2>
<?php foreach ($belege as $beleg): ?>
    <div class="belegzeile"><a class="zeile" href="/admin/beleg.php?id=<?= $beleg['id'] ?>">
        <span class="zeilensymbol"><?= symbol('seiten') ?></span><span class="haupt"><strong>Beleg <?= $beleg['id'] ?></strong><span class="hilfe"><?= e($beleg['name']) ?></span></span><?= symbol('weiter') ?>
    </a>
<?php if (!$fest): ?>
    <form method="post" data-sofort><?= buch_felder($firma) ?><input type="hidden" name="beleg" value="<?= $beleg['id'] ?>"><button class="knopf klein zweitrangig" name="aktion" value="beleg_weg">Entfernen</button></form>
<?php endif; ?></div>
<?php endforeach;
    if ($buchung['storno_zu'] === null): ?>
    <details<?= $belege ? '' : ' open' ?>>
        <summary>Beleg hinzufügen</summary>
<?php if ($im_eingang): ?>
        <form method="post" class="suchleiste" data-sofort>
            <?= buch_felder($firma) ?>
            <select name="beleg" aria-label="Beleg aus dem Eingang">
<?php foreach ($im_eingang as $beleg): ?>
                <option value="<?= $beleg['id'] ?>">Beleg <?= $beleg['id'] ?>: <?= e(mb_strimwidth($beleg['daten']['name'] ?? $beleg['name'], 0, 50, '…')) ?></option>
<?php endforeach; ?>
            </select>
            <button class="knopf zweitrangig" name="aktion" value="beleg">Aus dem Eingang nehmen</button>
        </form>
<?php endif;
        if (darf('hochladen')): ?>
        <form method="post" enctype="multipart/form-data">
            <?= buch_felder($firma) ?>
<?php belege_feld(); ?>
            <button class="knopf zweitrangig" name="aktion" value="beleg_hochladen">Hochladen</button>
        </form>
<?php endif; ?>
    </details>
<?php endif; ?>
</section>
<?php endif;
if (!$fest): ?>
<form method="post">
    <?= buch_felder($firma) ?>
    <input type="hidden" name="stand" value="<?= entwurf_pruefsumme($buchung) ?>">
<?php if ($bedenken && $gleich && darf('festschreiben')) {
    schalter('geprueft', 'Ich habe den Hinweis geprüft, die Buchung stimmt so', false);
} ?>
    <div class="knopfreihe">
<?php if ($gleich && darf('festschreiben')): ?>
    <button class="knopf" name="aktion" value="festschreiben">Festschreiben</button>
<?php endif; ?>
    <button class="knopf zweitrangig weg" name="aktion" value="verwerfen"><?= symbol('loeschen') ?>Entwurf verwerfen</button>
    </div>
</form>
<p class="hilfe"><?= darf('festschreiben') ? 'Mit dem Festschreiben bekommt die Buchung ihre Nummer und lässt sich nicht mehr ändern.' : 'Festschreiben darf jemand anderes aus deinem Team.' ?></p>
<?php elseif (!$andere && darf('festschreiben')): ?>
<details class="karte">
    <summary>Stornieren oder berichtigen</summary>
    <p>Es entsteht eine Gegenbuchung, die alles aufhebt. Beide bleiben im Journal stehen. Zum Berichtigen öffnet sich danach eine neue Buchung mit denselben Angaben.</p>
    <form method="post" class="knopfreihe">
        <?= buch_felder($firma) ?>
        <button class="knopf" name="aktion" value="berichtigen">Stornieren und neu buchen</button>
        <button class="knopf zweitrangig weg" name="aktion" value="stornieren">Nur stornieren</button>
    </form>
</details>
<?php endif;
admin_fuss();
