<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Eine Rechnung mit ihren Zahlungen (posten) und das Formular für die nächste. Mit id einen Entwurf ändern.
$entwurf = aus_adresse('id') === '' ? null : buchung_laden($firma['id'], (int) aus_adresse('id'));
if (aus_adresse('id') !== '' && (($entwurf['status'] ?? '') !== 'entwurf' || $entwurf['eingabe']['art'] !== BUCHUNGSART_ZAHLUNG)) {
    weiterleiten($entwurf ? '/admin/buchung.php?id=' . $entwurf['id'] : '/admin/offen.php');
}
$posten = posten_laden($firma['id'], $entwurf['eingabe']['posten'] ?? (int) aus_adresse('posten')) ?? weiterleiten('/admin/offen.php');
$kunde = $posten['art'] === 'forderung';
$konten = buchkonten($firma['id'], true);
$offen = $posten['offen'];
$bank = konto_mit_rolle($konten, 'geld');
foreach ($konten as $konto) {
    // Lieber die Bank als die Kasse vorschlagen.
    $bank = $konto['rolle'] === 'geld' && str_starts_with($konto['name'], 'Bank') ? $konto : $bank;
}
$werte = $entwurf['eingabe'] ?? ['datum' => date('Y-m-d'), 'belegnummer' => $posten['nummer'], 'text' => mb_substr(($offen < 0 ? 'Rückzahlung' : 'Zahlung') . ($posten['nummer'] === '' ? '' : ' zu Rechnung ' . $posten['nummer']) . ', ' . posten_name($posten), 0, 180),
    'geldkonto' => $bank['id'] ?? 0, 'betrag' => abs($offen), 'abzug' => 0, 'rueck' => $offen < 0];
// Aus einem Umsatz der Bank (umsatz): Betrag, Tag, Konto und Richtung stehen fest.
$umsatz = $entwurf ? null : umsatz_laden($firma['id'], (int) aus_adresse('umsatz'));
if ($umsatz) {
    $werte = array_diff_key(umsatz_zahlung($posten, $umsatz, abs($umsatz['rest']), 0), ['art' => 1, 'posten' => 1, 'belegdatum' => 1]);
}
$roh = ['betrag' => $werte['betrag'] ? betrag_text($werte['betrag']) : '', 'abzug' => $werte['abzug'] ? betrag_text($werte['abzug']) : ''];
$felder = ['datum' => ['Datum der Zahlung', 'datum', 'pflicht' => true], 'text' => ['Text', 'text', 'pflicht' => true, 'max' => 180], 'belegnummer' => ['Belegnummer', 'text', 'max' => 60]];
$fehler = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (eingabe('aktion') === 'fest') {
        anmeldung_verlangen(bereich: 'festschreiben');
    }
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $roh = ['betrag' => eingabe('betrag'), 'abzug' => eingabe('abzug')];
    foreach ($roh as $feld => $text) {
        $werte[$feld] = $text === '' ? 0 : buchbetrag($text);
        if ($werte[$feld] === null) {
            $werte[$feld] = 0;
            $fehler[$feld] = 'Bitte einen Betrag wie 119,00 eingeben.';
        }
    }
    $werte += ['geldkonto' => (int) eingabe('geldkonto'), 'rueck' => eingabe('rueck') === '1'];
    if (!$fehler) {
        $id = null;
        $problem = buch_versuchen(function () use ($firma, $entwurf, $werte, $posten, $umsatz, &$id, &$fehler): void {
            if ($umsatz && ($werte['geldkonto'] !== $umsatz['konto'] || ($passt_nicht = umsatz_problem($umsatz, ($posten['art'] === 'forderung') === !$werte['rueck'] ? $werte['betrag'] : -$werte['betrag'])))) {
                $fehler['zeilen'] = $passt_nicht ?? 'Der Umsatz gehört zu einem anderen Bankkonto.';
                return;
            }
            [$id, $fehler] = buchung_speichern($firma['id'], $entwurf['id'] ?? null, ['art' => BUCHUNGSART_ZAHLUNG, 'belegdatum' => $werte['datum'], 'posten' => $posten['id']] + $werte, buch_vorgang());
            if (!$fehler && $umsatz) {
                umsatz_verbinden($firma['id'], $umsatz['id'], $id);
            }
        });
        if ($problem !== null) {
            hinweis_setzen($problem);
            weiterleiten('/admin/offen.php');
        }
        if (!$fehler) {
            hinweis_setzen(buch_abschliessen($firma['id'], $id, eingabe('aktion') === 'fest'));
            weiterleiten($umsatz ? '/admin/bank.php?konto=' . $umsatz['konto'] : '/admin/buchung.php?id=' . $id);
        }
    }
}
$geldkonten = array_filter($konten, fn (array $konto): bool => in_array($konto['rolle'], ['geld', 'privat'], true) || $konto['id'] === $werte['geldkonto']);
$zahlungen = posten_zahlungen($posten['buchung']);
admin_kopf($entwurf ? 'Zahlung ändern' : ($posten['nummer'] === '' ? 'Offene Rechnung' : 'Rechnung ' . $posten['nummer']),
    zurueck: $entwurf ? ['/admin/buchung.php?id=' . $entwurf['id'], 'Zurück zum Entwurf'] : ($umsatz ? ['/admin/bankumsatz.php?id=' . $umsatz['id'], 'Zurück zum Umsatz'] : ['/admin/offen.php' . ($kunde ? '' : '?art=verbindlichkeit'), 'Zurück zu den offenen Rechnungen']));
if ($umsatz) {
    umsatz_hinweis($umsatz);
}
fehlermeldung($fehler ? 'Noch nicht gespeichert. ' . ($fehler['posten'] ?? $fehler['zeilen'] ?? 'Bitte prüfe die markierten Felder.') : null); ?>
<section class="karte">
    <h2><?= e(posten_name($posten)) ?><?= posten_marker($posten) ?></h2>
    <dl class="kennzahlen">
        <div><dt><?= $posten['betrag'] < 0 ? 'Gutschrift' : 'Rechnung' ?></dt><dd><?= betrag_text(abs($posten['betrag'])) ?> €</dd></div>
        <div><dt><?= $offen < 0 && $posten['betrag'] > 0 ? 'Zu viel bezahlt' : 'Offen' ?></dt><dd><?= betrag_text(abs($offen)) ?> €</dd></div>
        <div><dt>Fällig am</dt><dd><?= tag_text($posten['faellig']) ?></dd></div>
    </dl>
    <ul class="liste">
        <li><a class="zeile" href="/admin/buchung.php?id=<?= $posten['buchung'] ?>">
            <span class="haupt"><strong>Rechnung ansehen</strong><span class="hilfe"><?= tag_text($posten['datum']) ?></span></span><span class="neben"><?= $posten['status'] === 'entwurf' ? '<span class="marker">Entwurf</span>' : '' ?></span><?= symbol('weiter') ?>
        </a></li>
<?php foreach ($zahlungen as $zahlung): ?>
        <li><a class="zeile" href="/admin/buchung.php?id=<?= $zahlung['id'] ?>">
            <span class="haupt"><strong><?= e($zahlung['text']) ?></strong><span class="hilfe"><?= tag_text($zahlung['datum']) ?></span></span>
            <span class="neben"><?= $zahlung['betrag'] ? betrag_text($zahlung['betrag']) . ' €' : '' ?><?= $zahlung['abzug'] ? '<span class="hilfe">Abzug ' . betrag_text($zahlung['abzug']) . ' €</span>' : '' ?><?= $zahlung['status'] === 'entwurf' ? '<span class="marker">Entwurf</span>' : '' ?></span>
            <?= symbol('weiter') ?>
        </a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php if ($offen !== 0 || $entwurf || $umsatz || $fehler): ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <input type="hidden" name="vorgang" value="<?= buch_vorgang() ?>">
    <fieldset class="karte"><legend><?= $entwurf ? 'Zahlung' : ($offen < 0 ? 'Rückzahlung eintragen' : 'Zahlung eintragen') ?></legend>
        <div class="nebeneinander">
<?php formularfeld('betrag', 'Gezahlt in Euro', $roh['betrag'], ['fehler' => $fehler['betrag'] ?? null, 'hilfe' => 'Weniger als offen? Der Rest bleibt stehen.']);
felder_ausgeben(['datum' => $felder['datum']], $werte, $fehler);
kontowahl('geldkonto', $kunde ? 'Eingegangen auf' : 'Bezahlt mit', $geldkonten, $werte['geldkonto'], $fehler['geldkonto'] ?? null);
if ($posten['betrag'] > 0) {
    formularfeld('abzug', 'Skonto oder Nachlass in Euro', $roh['abzug'], ['fehler' => $fehler['abzug'] ?? null, 'hilfe' => 'Was nicht mehr bezahlt wird. Es mindert auch die Steuer.']);
} ?>
        </div>
<?php felder_ausgeben(['text' => $felder['text'], 'belegnummer' => $felder['belegnummer']], $werte, $fehler);
schalter('rueck', 'Das Geld fließt zurück', $werte['rueck'], $kunde ? 'Du zahlst dem Kunden Geld zurück.' : 'Der Lieferant zahlt dir Geld zurück.'); ?>
    </fieldset>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="entwurf">Als Entwurf speichern</button>
<?php if (darf('festschreiben')): ?>
        <button class="knopf zweitrangig" name="aktion" value="fest">Speichern und festschreiben</button>
<?php endif; ?>
    </div>
</form>
<?php endif;
admin_fuss();
