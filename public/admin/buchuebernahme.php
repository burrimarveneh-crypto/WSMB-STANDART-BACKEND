<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);
anmeldung_verlangen(bereich: 'rechnungen');

// Rechnungen und Zahlungen aus „Zahlung“ als Entwürfe übernehmen. Mit konto die Regel für ein Zahlungskonto.
$zahlungskonten = konten();
$regeln = uebernahmen();
$aktion = eingabe('aktion');
if ($aktion === 'nachsehen') {
    set_time_limit(300);
    buchungen_uebernehmen();
    hinweis_setzen('Es ist alles nachgesehen.');
    weiterleiten('/admin/buchuebernahme.php');
} elseif ($aktion === 'wiederholen') {
    set_time_limit(300);
    uebernahme_wiederholen($firma['id']);
    buchungen_uebernehmen();
    hinweis_setzen('Verworfene Vorschläge sind wieder da.');
    weiterleiten('/admin/buchuebernahme.php');
} elseif ($aktion === 'auslassen') {
    $schluessel = eingabe('schluessel');
    if (in_array($schluessel, array_column(buch_probleme($firma['id']), 'schluessel'), true)) {
        uebernahme_merken($firma['id'], $schluessel, null, 'Von Hand ausgelassen');
        buchungen_uebernehmen(false);
        hinweis_setzen('Das wird nicht mehr vorgeschlagen.');
    }
    weiterleiten('/admin/buchuebernahme.php');
}

if (aus_adresse('konto') !== '') {
    $zahlungskonto = $zahlungskonten[(int) aus_adresse('konto')] ?? weiterleiten('/admin/buchuebernahme.php');
    $regel = $regeln[$zahlungskonto['id']] ?? null;
    if ($regel && $regel['firma'] !== $firma['id']) {
        hinweis_setzen('Dieses Konto gehört zur Firma „' . buchfirmen()[$regel['firma']]['name'] . '“. Wechsle zuerst dorthin.');
        weiterleiten('/admin/buchuebernahme.php');
    }
    $konten = buchkonten($firma['id'], true);
    $nach_nummer = array_column($konten, 'id', 'nummer');
    $werte = $regel ?? ['ab' => ($jahre = buchjahre($firma['id'])) ? current($jahre)['beginn'] : date('Y-01-01')] + array_map(fn (array $feld): int => $nach_nummer[$feld[2]] ?? 0, UEBERNAHME_KONTEN);
    $feld = ['ab' => ['Erster Tag', 'datum', 'pflicht' => true, 'hilfe' => 'Rechnungen und Zahlungen ab diesem Tag werden übernommen. Am einfachsten ist der Anfang eines Geschäftsjahrs.']];
    $fehler = [];
    if ($aktion === 'beenden' && $regel) {
        uebernahme_beenden($firma['id'], $zahlungskonto['id']);
        hinweis_setzen('Es wird nichts mehr übernommen. Vorhandene Buchungen bleiben.');
        weiterleiten('/admin/buchuebernahme.php');
    } elseif ($aktion === 'speichern') {
        [$werte, $fehler] = felder_pruefen($feld, $_POST);
        foreach (UEBERNAHME_KONTEN as $name => [, , , $arten]) {
            $werte[$name] = (int) eingabe($name);
            if (!in_array($konten[$werte[$name]]['art'] ?? '', $arten, true)) {
                $fehler[$name] = 'Bitte ein passendes Konto auswählen.';
            }
        }
        if (!isset($fehler['ab']) && !buchmonat_zum_tag($firma['id'], $werte['ab'])) {
            $fehler['ab'] = 'Für dieses Datum gibt es kein Geschäftsjahr.';
        }
        if (!$fehler) {
            uebernahme_speichern($firma['id'], $zahlungskonto['id'], $werte);
            set_time_limit(300);
            buchungen_uebernehmen();
            hinweis_setzen('Gespeichert. Was schon da ist, steht als Entwurf in der Übersicht.');
            weiterleiten('/admin/buchuebernahme.php');
        }
    }
    admin_kopf($zahlungskonto['name'], zurueck: ['/admin/buchuebernahme.php', 'Zurück zur Übernahme']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>Ab wann</legend>
<?php felder_ausgeben($feld, ['ab' => $werte['ab']], $fehler); ?>
    </fieldset>
    <fieldset class="karte"><legend>Auf welche Konten</legend>
        <div class="nebeneinander">
<?php foreach (UEBERNAHME_KONTEN as $name => [$titel, $hilfe, , $arten]) {
        kontowahl($name, $titel, array_filter($konten, fn (array $konto): bool => in_array($konto['art'], $arten, true)), $werte[$name], $fehler[$name] ?? null, $hilfe);
    } ?>
        </div>
    </fieldset>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="speichern">Speichern und übernehmen</button>
<?php if ($regel): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="beenden">Nicht mehr übernehmen</button>
<?php endif; ?>
    </div>
</form>
<?php admin_fuss();
    exit;
}

$probleme = buch_probleme($firma['id']);
$ausgelassen = (int) buch_abfrage("SELECT COUNT(*) FROM uebernommen WHERE firma = ? AND buchung IS NULL AND grund IN ('', 'Von Hand ausgelassen')", [$firma['id']])->fetchColumn();
$stand = uebernahme_stand();
admin_kopf('Rechnungen übernehmen', zurueck: ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung']); ?>
<p>Jede Rechnung, jedes Storno, jede Zahlung und jede Rückzahlung aus „Zahlung“ wird hier zu einem Entwurf. Festgeschrieben wird nie etwas von selbst.</p>
<?php if (!$zahlungskonten): ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2>Noch kein Konto</h2>
    <p>Lege zuerst unter „Zahlung“, „Konten“ ein Konto an.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($zahlungskonten as $id => $konto):
    $regel = $regeln[$id] ?? null; ?>
    <li><a class="zeile" href="/admin/buchuebernahme.php?konto=<?= $id ?>">
        <span class="zeilensymbol"><?= symbol('zahlung') ?></span>
        <span class="haupt"><strong><?= e($konto['name']) ?></strong><span class="hilfe"><?= $regel ? 'Ab dem ' . tag_text($regel['ab']) . ($regel['firma'] === $firma['id'] ? '' : ', Firma ' . e(buchfirmen()[$regel['firma']]['name'])) : e($konto['inhaber']) ?></span></span>
        <span class="neben"><span class="marker<?= $regel ? ' gut' : '' ?>"><?= $regel ? 'Wird übernommen' : 'Aus' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
if ($probleme): ?>
<section class="karte" id="probleme">
    <h2>Das ging nicht<span class="marker farbe-rot"><?= count($probleme) ?></span></h2>
    <ul class="liste">
<?php foreach (array_slice($probleme, 0, 50) as $problem): ?>
        <li class="zeile"><span class="haupt"><?= e($problem['text']) ?></span>
<?php if ($problem['schluessel'] !== 'gebuehren'): ?>
            <form method="post" data-sofort><?= buch_felder($firma) ?><input type="hidden" name="schluessel" value="<?= e($problem['schluessel']) ?>"><button class="knopf klein zweitrangig" name="aktion" value="auslassen">Auslassen</button></form>
<?php endif; ?></li>
<?php endforeach; ?>
    </ul>
    <p class="hilfe">Ist der Grund behoben, kommt der Vorschlag beim nächsten Nachsehen von selbst.</p>
</section>
<?php endif;
if (array_filter($regeln, fn (array $regel): bool => $regel['firma'] === $firma['id'])): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= buch_felder($firma) ?>
    <button class="knopf zweitrangig" name="aktion" value="nachsehen">Jetzt nachsehen</button>
<?php if ($ausgelassen): ?>
    <button class="knopf zweitrangig" name="aktion" value="wiederholen">Verworfene noch einmal vorschlagen (<?= $ausgelassen ?>)</button>
<?php endif; ?>
</form>
<p class="hilfe"><?= $stand['zeit'] ? 'Zuletzt nachgesehen am ' . date('d.m.Y, H:i', $stand['zeit']) . ' Uhr. ' : '' ?>Das Backend sieht auch von selbst nach, einmal am Tag und wenn du die Buchhaltung öffnest.</p>
<?php endif;
admin_fuss();
