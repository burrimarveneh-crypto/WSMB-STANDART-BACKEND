<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

if (eingabe('aktion') === 'wechseln' && isset(buchfirmen()[(int) eingabe('neue_firma')])) {
    $_SESSION['buchfirma'] = (int) eingabe('neue_firma');
    weiterleiten('/admin/buchhaltung.php');
} elseif (eingabe('aktion') === 'festschreiben') {
    anmeldung_verlangen(bereich: 'festschreiben');
    set_time_limit(300);
    $fertig = 0;
    $problem = null;
    // Nur was beim Öffnen der Seite schon da war und niemand seither geändert hat.
    $gesehen = array_filter(buchentwuerfe($firma['id']), fn (array $entwurf): bool => $entwurf['id'] <= (int) eingabe('bis'));
    if (!hash_equals(entwuerfe_pruefsumme($gesehen), eingabe('stand'))) {
        hinweis_setzen('Es wurde nichts festgeschrieben: Inzwischen hat jemand die Entwürfe geändert. Sieh sie dir noch einmal an.');
        weiterleiten('/admin/buchhaltung.php');
    }
    $nummern = rechnungsnummern($firma['id']);
    $zu_pruefen = 0;
    foreach ($gesehen as $entwurf) {
        if ($entwurf['soll'] !== $entwurf['haben']) {
            continue;
        }
        if (buchung_bedenken($firma['id'], $entwurf, $nummern)) {
            $zu_pruefen++;
            continue;
        }
        $problem ??= buch_versuchen(fn () => buchung_festschreiben($firma['id'], $entwurf['id'], entwurf_pruefsumme($entwurf)));
        if ($problem !== null) {
            break;
        }
        $fertig++;
    }
    hinweis_setzen(($fertig === 1 ? 'Eine Buchung ist' : $fertig . ' Buchungen sind') . ' festgeschrieben.' . ($zu_pruefen ? ' ' . ($zu_pruefen === 1 ? 'Einen Entwurf' : $zu_pruefen . ' Entwürfe') . ' musst du dir vorher einzeln ansehen.' : '') . ($problem === null ? '' : ' Dann ging es nicht weiter: ' . $problem));
    weiterleiten('/admin/buchhaltung.php');
}

if (uebernahme_stand()['zeit'] < time() - 300) {
    // Gebühren fragt nur der tägliche Lauf bei Stripe ab, sonst würde die Seite warten.
    buchungen_uebernehmen(false);
}
$zeitraum = buch_zeitraum($firma['id']);
$jahr = $zeitraum['jahr'];
$summen = ['ertrag' => 0, 'aufwand' => 0];
foreach (saldenliste($firma['id'], $jahr['beginn'], $jahr['beginn'], $jahr['ende']) as $zeile) {
    if (isset($summen[$zeile['art']])) {
        $summen[$zeile['art']] += $zeile['ende'];
    }
}
$entwuerfe = buchentwuerfe($firma['id']);
$nummern = $entwuerfe ? rechnungsnummern($firma['id']) : [];
$bedenken = array_filter(array_column($entwuerfe, null, 'id'), fn (array $entwurf): bool => buchung_bedenken($firma['id'], $entwurf, $nummern) !== []);
$fertige = count(array_filter($entwuerfe, fn (array $entwurf): bool => $entwurf['soll'] === $entwurf['haben'] && !isset($bedenken[$entwurf['id']])));
$monat = naechster_monat(buchmonate($firma['id']));
$pruefung = buchpruefung_stand();
$probleme = leitet_team() && darf('rechnungen') ? count(buch_probleme($firma['id'])) : 0;
$im_eingang = belege_laden($firma['id'], true, '', 1, 0)[1];
$posten = ['forderung' => posten_summen($firma['id'], 'forderung'), 'verbindlichkeit' => posten_summen($firma['id'], 'verbindlichkeit')];
$bank_offen = umsaetze_offen($firma['id']);
$firmen = buchfirmen();

admin_kopf('Buchhaltung', aktion: '<a class="knopf" href="/admin/buchen.php">' . symbol('plus') . 'Buchen</a>');
buch_reiter('buchhaltung', $firma);
if ($pruefung && $pruefung['probleme']): ?>
<p class="meldung fehler" role="alert"><?= e(implode(' ', $pruefung['probleme'])) ?> Jemand hat die Datenbank außerhalb des Backends geändert. Bitte sprich mit dem, der die Website betreut.</p>
<?php endif; ?>
<?php if (!uebergaben($firma['id'])): ?>
<div class="tipp">
    <p><strong>Bevor es ernst wird</strong><br>Lass Kontenplan, Steuerschlüssel und die erste Übergabe von einem Steuerbüro prüfen. Dieser Hinweis verschwindet nach der ersten Übergabe.</p>
<?php if (darf('herunterladen')): ?>
    <a class="knopf klein" href="/admin/uebergabe.php">Zur Übergabe</a>
<?php endif; ?>
</div>
<?php endif; ?>
<?php if (count($firmen) > 1): ?>
<form method="post" class="suchleiste" data-sofort>
    <?= buch_felder($firma) ?>
    <select name="neue_firma" aria-label="Firma">
<?php foreach ($firmen as $id => $wahl): ?>
        <option value="<?= $id ?>"<?= $id === $firma['id'] ? ' selected' : '' ?>><?= e($wahl['name']) ?></option>
<?php endforeach; ?>
    </select>
    <button class="knopf zweitrangig" name="aktion" value="wechseln">Firma wechseln</button>
</form>
<?php endif; ?>
<section class="karte">
    <h2><?= e($firma['name']) ?>, <?= buchjahr_name($jahr) ?></h2>
    <dl class="kennzahlen">
        <div><dt>Einnahmen</dt><dd><?= betrag_text(-$summen['ertrag']) ?> €</dd></div>
        <div><dt>Ausgaben</dt><dd><?= betrag_text($summen['aufwand']) ?> €</dd></div>
        <div><dt>Ergebnis</dt><dd><?= betrag_text(-$summen['ertrag'] - $summen['aufwand']) ?> €</dd></div>
    </dl>
    <p class="hilfe">Ohne Umsatzsteuer und nur aus festen Buchungen. Was für das Finanzamt zählt, steht unter „Auswertungen“.</p>
</section>
<?php if ($probleme): ?>
<div class="tipp">
    <p><strong><?= $probleme === 1 ? 'Ein Vorgang' : $probleme . ' Vorgänge' ?> aus „Zahlung“ ließen sich nicht übernehmen</strong><br>Sieh nach, woran es liegt.</p>
    <a class="knopf klein" href="/admin/buchuebernahme.php#probleme">Ansehen</a>
</div>
<?php elseif (leitet_team() && darf('rechnungen') && !uebernahmen() && konten()): ?>
<div class="tipp">
    <p><strong>Rechnungen aus „Zahlung“ übernehmen</strong><br>Das Backend kann deine Rechnungen und ihre Zahlungen als Entwürfe vorschlagen.</p>
    <a class="knopf klein" href="/admin/buchuebernahme.php">Einrichten</a>
</div>
<?php endif; ?>
<ul class="liste">
<?php foreach ([
    ['belege.php', 'seiten', 'Belege im Eingang', $im_eingang ? ($im_eingang === 1 ? 'Einer wartet' : $im_eingang . ' warten') . ' auf eine Buchung' : 'Alles gebucht', '', 0],
    ['bank.php', 'zahlung', 'Bank', $bank_offen ? ($bank_offen === 1 ? 'Ein Umsatz wartet' : $bank_offen . ' Umsätze warten') . ' auf eine Zuordnung' : 'Alles zugeordnet', '', 0],
    ['offen.php', 'kunden', 'Kunden schulden mir', $posten['forderung']['anzahl'] === 1 ? 'Eine Rechnung' : $posten['forderung']['anzahl'] . ' Rechnungen', betrag_text($posten['forderung']['offen']) . ' €', $posten['forderung']['ueberfaellige']],
    ['offen.php?art=verbindlichkeit', 'zahlung', 'Ich schulde', $posten['verbindlichkeit']['anzahl'] === 1 ? 'Eine Rechnung' : $posten['verbindlichkeit']['anzahl'] . ' Rechnungen', betrag_text($posten['verbindlichkeit']['offen']) . ' €', $posten['verbindlichkeit']['ueberfaellige']],
] as [$seite, $symbol, $name, $text, $summe, $faellig]): ?>
    <li><a class="zeile" href="/admin/<?= $seite ?>">
        <span class="zeilensymbol"><?= symbol($symbol) ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= $text ?></span></span>
        <span class="neben"><?= $summe ?><?= $faellig ? '<span class="marker farbe-rot">' . $faellig . ' überfällig</span>' : '' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php if ($entwuerfe): ?>
<section class="karte">
    <h2>Entwürfe<span class="marker"><?= count($entwuerfe) ?></span></h2>
    <ul class="liste">
<?php $zuerst = array_values($bedenken + array_column($entwuerfe, null, 'id'));
foreach (array_slice($zuerst, 0, 10) as $entwurf): ?>
        <li><a class="zeile" href="/admin/buchung.php?id=<?= $entwurf['id'] ?>">
            <span class="haupt"><strong><?= e($entwurf['text']) ?></strong><span class="hilfe"><?= tag_text($entwurf['datum']) ?><?= $entwurf['belegnummer'] === '' ? '' : ', Beleg ' . e($entwurf['belegnummer']) ?></span></span>
            <span class="neben"><?= betrag_text($entwurf['soll']) ?> €<?= str_starts_with($entwurf['vorgang'], 'uebernahme-') ? '<span class="marker">Vorschlag</span>' : '' ?><?= $entwurf['soll'] === $entwurf['haben'] ? '' : '<span class="marker farbe-rot">Nicht ausgeglichen</span>' ?><?= isset($bedenken[$entwurf['id']]) ? '<span class="marker farbe-rot">Bitte prüfen</span>' : '' ?></span>
            <?= symbol('weiter') ?>
        </a></li>
<?php endforeach; ?>
    </ul>
    <form method="post" class="knopfreihe" data-sofort>
        <?= buch_felder($firma) ?>
        <input type="hidden" name="bis" value="<?= max(array_column($entwuerfe, 'id')) ?>">
        <input type="hidden" name="stand" value="<?= entwuerfe_pruefsumme($entwuerfe) ?>">
<?php if (count($entwuerfe) > 10): ?>
        <a class="knopf zweitrangig" href="/admin/journal.php?stand=Entwurf">Entwürfe im Journal ansehen</a>
<?php endif; ?>
<?php if ($fertige && darf('festschreiben')): ?>
        <button class="knopf" name="aktion" value="festschreiben"><?= $fertige === 1 ? 'Entwurf festschreiben' : ($fertige < count($entwuerfe) ? '' : 'Alle ') . $fertige . ' festschreiben' ?></button>
<?php endif; ?>
    </form>
    <p class="hilfe">Entwürfe zählen in keiner Auswertung mit. Nach dem Festschreiben lässt sich eine Buchung nicht mehr ändern, nur noch stornieren.<?= $bedenken ? ' Was mit „Bitte prüfen“ markiert ist, schreibst du einzeln fest.' : '' ?></p>
</section>
<?php endif; ?>
<?php if ($monat && $monat['ende'] < date('Y-m-d')): ?>
<div class="tipp">
    <p><strong><?= buchmonat_name($monat) ?> ist noch offen</strong><br><?= $monat['entwuerfe'] ? 'Darin gibt es noch ' . ($monat['entwuerfe'] === 1 ? 'einen Entwurf' : $monat['entwuerfe'] . ' Entwürfe') . '.' : 'Ist alles gebucht, kannst du den Monat sperren.' ?></p>
    <a class="knopf klein" href="/admin/buchjahre.php">Ansehen</a>
</div>
<?php endif;
admin_fuss();
