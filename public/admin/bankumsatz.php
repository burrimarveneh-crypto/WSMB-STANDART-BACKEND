<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
$id = (int) aus_adresse('id');
$umsatz = umsatz_laden($firma['id'], $id) ?? weiterleiten('/admin/bank.php');
$konto = buchkonto_laden($firma['id'], $umsatz['konto']);
$aktion = eingabe('aktion');
$problem = null;
if ($aktion === 'vorschlag') {
    $problem = bank_vorschlag_annehmen($firma['id'], $umsatz, eingabe('schluessel'));
    if ($problem === null) {
        hinweis_setzen('Der Umsatz ist zugeordnet.');
        weiterleiten('/admin/bank.php?konto=' . $umsatz['konto']);
    }
    $umsatz = umsatz_laden($firma['id'], $id);
} elseif ($aktion === 'loesen') {
    umsatz_loesen($firma['id'], $id, (int) eingabe('buchung'));
    hinweis_setzen('Die Zuordnung ist gelöst. Die Buchung selbst gibt es weiterhin.');
    weiterleiten('/admin/bankumsatz.php?id=' . $id);
} elseif ($aktion === 'auslassen') {
    $grund = mb_substr(trim(eingabe('grund')), 0, 200);
    if ($grund === '') {
        $problem = 'Schreib bitte dazu, warum dieser Umsatz nicht gebucht wird.';
    } else {
        umsatz_auslassen($firma['id'], $umsatz, $grund);
        hinweis_setzen('Der Umsatz wird nicht gebucht.');
        weiterleiten('/admin/bank.php?konto=' . $umsatz['konto']);
    }
} elseif ($aktion === 'zurueckholen') {
    umsatz_auslassen($firma['id'], $umsatz, '');
    hinweis_setzen('Der Umsatz ist wieder offen.');
    weiterleiten('/admin/bankumsatz.php?id=' . $id);
}

$offen = $umsatz['rest'] !== 0 && $umsatz['ausgelassen'] === '';
$buchungen = umsatz_buchungen($id);
$kontext = $offen ? bank_kontext($firma['id'], $umsatz['konto']) : null;
$vorschlaege = $offen ? umsatz_vorschlaege($kontext, $umsatz) : [];
$rein = $umsatz['rest'] > 0;
$rechnungen = $offen ? array_filter($kontext['posten'], fn (array $p): bool => (($p['art'] === 'forderung') === $rein) === ($p['offen'] > 0)) : [];
admin_kopf($umsatz['betrag'] > 0 ? 'Geldeingang' : 'Geldausgang', zurueck: ['/admin/bank.php?konto=' . $umsatz['konto'], 'Zurück zur Bank']);
fehlermeldung($problem); ?>
<section class="karte">
    <h2><?= betrag_text($umsatz['betrag']) ?> €<?= umsatz_marker($umsatz) ?></h2>
    <dl class="angaben spalten">
<?php foreach (array_filter(['Datum' => tag_text($umsatz['tag']), 'Bankkonto' => $konto['name'], $umsatz['betrag'] > 0 ? 'Von' : 'An' => $umsatz['name'], 'IBAN' => iban_text($umsatz['iban']), 'Verwendungszweck' => $umsatz['zweck'], 'Noch offen' => $offen && $umsatz['buchungen'] ? betrag_text($umsatz['rest']) . ' €' : '', 'Nicht gebucht, weil' => $umsatz['ausgelassen']], fn (string $wert): bool => $wert !== '') as $name => $wert): ?>
        <div><dt><?= $name ?></dt><dd><?= e($wert) ?></dd></div>
<?php endforeach; ?>
    </dl>
<?php foreach ($buchungen as $buchung): ?>
    <div class="belegzeile"><a class="zeile" href="/admin/buchung.php?id=<?= $buchung['id'] ?>">
        <span class="zeilensymbol"><?= symbol('buchhaltung') ?></span><span class="haupt"><strong><?= e($buchung['text']) ?></strong><span class="hilfe"><?= tag_text($buchung['datum']) ?></span></span>
        <span class="neben"><?= betrag_text($buchung['betrag']) ?> €<?= $buchung['status'] === 'entwurf' ? '<span class="marker">Entwurf</span>' : '' ?></span><?= symbol('weiter') ?>
    </a>
    <form method="post" data-sofort><?= buch_felder($firma) ?><input type="hidden" name="buchung" value="<?= $buchung['id'] ?>"><button class="knopf klein zweitrangig" name="aktion" value="loesen">Zuordnung lösen</button></form></div>
<?php endforeach;
if ($umsatz['ausgelassen'] !== ''): ?>
    <form method="post" data-sofort><?= buch_felder($firma) ?><button class="knopf zweitrangig" name="aktion" value="zurueckholen">Doch buchen</button></form>
<?php endif; ?>
</section>
<?php if ($offen): ?>
<?php if ($vorschlaege): ?>
<section class="karte">
    <h2>Vorschläge</h2>
    <ul class="liste">
<?php foreach (array_slice($vorschlaege, 0, 8) as $vorschlag): ?>
        <li class="umsatz"><form method="post" class="vorschlag" data-sofort>
            <?= buch_felder($firma) ?>
            <input type="hidden" name="schluessel" value="<?= e($vorschlag['schluessel']) ?>">
            <p><span class="marker<?= $vorschlag['sicher'] ? ' gut' : '' ?>"><?= $vorschlag['sicher'] ? 'Sicher' : 'Vielleicht' ?></span> <?= e($vorschlag['titel']) ?><span class="hilfe"><?= e($vorschlag['text']) ?></span></p>
            <button class="knopf klein" name="aktion" value="vorschlag" aria-label="Vorschlag übernehmen: <?= e($vorschlag['titel']) ?>">Übernehmen</button>
        </form></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<section class="karte">
    <h2>Selbst buchen</h2>
    <div class="knopfreihe">
        <a class="knopf<?= $vorschlaege ? ' zweitrangig' : '' ?>" href="/admin/buchen.php?art=<?= $rein ? 'einnahme' : 'ausgabe' ?>&amp;umsatz=<?= $id ?>">Als <?= $rein ? 'Einnahme' : 'Ausgabe' ?> buchen</a>
        <a class="knopf zweitrangig" href="/admin/buchen.php?art=umbuchung&amp;umsatz=<?= $id ?>">Umbuchung</a>
        <a class="knopf zweitrangig" href="/admin/buchen.php?art=fach&amp;umsatz=<?= $id ?>">Fachansicht</a>
<?php if (leitet_team()): ?>
        <a class="knopf zweitrangig" href="/admin/bankregeln.php?id=neu&amp;umsatz=<?= $id ?>">Regel anlegen</a>
<?php endif; ?>
    </div>
<?php if ($rechnungen): ?>
    <form method="get" action="/admin/buchzahlung.php" class="suchleiste">
        <input type="hidden" name="umsatz" value="<?= $id ?>">
        <select name="posten" aria-label="Offene Rechnung">
<?php foreach (array_slice($rechnungen, 0, 500) as $rechnung): ?>
            <option value="<?= $rechnung['id'] ?>"><?= e(mb_strimwidth(($rechnung['nummer'] === '' ? '' : $rechnung['nummer'] . ', ') . posten_name($rechnung), 0, 60, '…') . ', offen ' . betrag_text(abs($rechnung['offen'])) . ' €') ?></option>
<?php endforeach; ?>
        </select>
        <button class="knopf zweitrangig">Dieser Rechnung zuordnen</button>
    </form>
<?php endif; ?>
    <p class="hilfe">„Umbuchung“ passt zum Beispiel für Privatentnahmen, Steuerzahlungen und Geld, das du auf ein anderes eigenes Konto überweist.</p>
</section>
<details class="karte">
    <summary>Nicht buchen</summary>
    <form method="post">
        <?= buch_felder($firma) ?>
<?php formularfeld('grund', 'Warum nicht?', eingabe('grund'), ['pflicht' => true, 'hilfe' => 'Normalerweise gehört jeder Umsatz eines Geschäftskontos in die Buchhaltung. Privates buchst du als Umbuchung.']); ?>
        <button class="knopf zweitrangig" name="aktion" value="auslassen">Umsatz auslassen</button>
    </form>
</details>
<?php endif;
admin_fuss();
