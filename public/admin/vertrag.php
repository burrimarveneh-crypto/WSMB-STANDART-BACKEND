<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'vertraege');

$vertrag = vertrag_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/vertraege.php');
$id = $vertrag['id'];
$kunde = kunde_laden($vertrag['kunde']);
$einzahl = einstellung('kunden_einzahl');
$felder = [
    'eingang' => ['Kündigung eingegangen am', 'datum', 'pflicht' => true],
    'von' => ['Wer hat gekündigt?', 'auswahl', 'optionen' => [$einzahl, 'Wir'], 'pflicht' => true],
    'ende' => ['Letzter Vertragstag', 'datum', 'pflicht' => true, 'hilfe' => 'Vorgeschlagen nach den Regeln des Vertrags. Bei einer fristlosen Kündigung oder einer Einigung kannst du den Tag ändern.'],
];
$heute = date('Y-m-d');
$werte = ['eingang' => $heute, 'von' => $einzahl, 'ende' => vertrag_fristen($vertrag, $heute)['ende']];
$fehler = [];
$kuendigung = offene_kuendigung($id);
if ($kuendigung) {
    // Es zählt der Tag, an dem die Kündigung eingegangen ist, nicht der, an dem sie jemand bearbeitet.
    $werte = ['eingang' => date('Y-m-d', $kuendigung['eingang']), 'von' => $einzahl, 'ende' => $kuendigung['ende'] ?: date('Y-m-d', $kuendigung['eingang'])];
}
$aktion = eingabe('aktion');

if ($aktion === 'abrechnen') {
    anmeldung_verlangen(bereich: 'rechnungen');
    $neue = vertrag_abrechnen($id);
    foreach (mail_einstellungen() === null ? [] : $neue as $nummer) {
        rechnung_verschicken(rechnung_laden($nummer));
    }
    akte_protokollieren('Rechnungen geschrieben', $kunde['id']);
    hinweis_setzen(count($neue) === 1 ? 'Die Rechnung ist geschrieben.' : count($neue) . ' Rechnungen sind geschrieben.');
    weiterleiten('/admin/vertrag.php?id=' . $id . '#abrechnung');
} elseif ($aktion === 'einzug-mail') {
    anmeldung_verlangen(bereich: 'rechnungen');
    hinweis_setzen(einzug_moeglich($vertrag) ? einzug_ankuendigen($vertrag) : 'Für diesen Vertrag ist nichts mehr abzubuchen.');
    akte_protokollieren('Um Einrichtung der Zahlung gebeten', $kunde['id']);
    weiterleiten('/admin/vertrag.php?id=' . $id . '#abrechnung');
} elseif ($aktion === 'freigeben') {
    anmeldung_verlangen(bereich: 'kundenbereich');
    datei_freigeben(vertrag_bezug($id), eingabe('an') === '1');
    akte_protokollieren(eingabe('an') === '1' ? 'Vertragsdokument freigegeben' : 'Freigabe eines Vertragsdokuments beendet', $kunde['id']);
    hinweis_setzen(eingabe('an') === '1' ? 'Das Dokument steht jetzt im Kundenbereich.' : 'Das Dokument steht nicht mehr im Kundenbereich.');
    weiterleiten('/admin/vertrag.php?id=' . $id);
} elseif ($aktion === 'ablegen' && $kuendigung) {
    abfrage("UPDATE kuendigungen SET ergebnis = 'abgelegt' WHERE id = ? AND ergebnis = ''", [$kuendigung['id']]);
    akte_protokollieren('Kündigung abgelegt', $kunde['id']);
    hinweis_setzen('Die Kündigung ist abgelegt. Der Vertrag läuft weiter.');
    weiterleiten('/admin/vertrag.php?id=' . $id);
} elseif ($aktion === 'vorschlag' || $aktion === 'kuendigen') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if ($aktion === 'vorschlag') {
        // Hier zählt nur der Eingang, der Rest wird berechnet.
        $fehler = array_intersect_key($fehler, ['eingang' => 1]);
        $werte['ende'] = $fehler ? '' : vertrag_fristen($vertrag, $werte['eingang'])['ende'];
    } elseif (!$fehler && $werte['ende'] < $vertrag['beginn']) {
        $fehler['ende'] = 'Das Ende liegt vor dem Beginn des Vertrags.';
    } elseif (!$fehler) {
        abfrage('UPDATE vertraege SET gekuendigt_am = ?, gekuendigt_von = ?, ende = ? WHERE id = ?', [$werte['eingang'], $werte['von'], $werte['ende'], $id]);
        $hinweis = 'Die Kündigung ist eingetragen.';
        if ($kuendigung) {
            abfrage("UPDATE kuendigungen SET ergebnis = 'eingetragen' WHERE id = ?", [$kuendigung['id']]);
            if (eingabe('bestaetigen') === '1') {
                $problem = kundenbereich_post($kuendigung['email'], 'Bestätigung Ihrer Kündigung', 'Ihr Vertrag „' . $vertrag['titel'] . '“ endet am ' . tag_text($werte['ende'])
                    . '. Ihre Kündigung ist am ' . date('d.m.Y', $kuendigung['eingang']) . ' bei uns eingegangen.');
                $hinweis .= $problem === null ? ' Die Bestätigung ist verschickt.' : ' Die Bestätigung ging aber nicht raus. ' . $problem;
            }
        }
        akte_protokollieren('Kündigung eingetragen', $kunde['id']);
        hinweis_setzen($hinweis);
        weiterleiten('/admin/vertrag.php?id=' . $id);
    }
} elseif ($aktion === 'zuruecknehmen') {
    abfrage("UPDATE vertraege SET gekuendigt_am = '', gekuendigt_von = '', ende = '' WHERE id = ?", [$id]);
    akte_protokollieren('Kündigung zurückgenommen', $kunde['id']);
    hinweis_setzen('Die Kündigung ist zurückgenommen.');
    weiterleiten('/admin/vertrag.php?id=' . $id);
} elseif ($aktion === 'loeschen') {
    einzug_beenden($id);
    abfrage('DELETE FROM vertraege WHERE id = ?', [$id]);
    datei_loeschen(vertrag_bezug($id));
    akte_protokollieren('Vertrag gelöscht', $kunde['id']);
    hinweis_setzen('Der Vertrag ist gelöscht.');
    weiterleiten(kunde_adresse($kunde['id'], 'vertraege'));
}

$dokument = datei_finden(vertrag_bezug($id));
$belege = abfrage("SELECT * FROM kuendigungen WHERE vertrag = ? AND ergebnis <> '' ORDER BY id DESC", [$id])->fetchAll();
$hinweise = $kunde['art'] === 'Privatperson' ? verbraucher_hinweise($vertrag) : [];
admin_kopf($vertrag['titel'], zurueck: [kunde_adresse($kunde['id'], 'vertraege'), 'Zurück zur Akte'], aktion: '<a class="knopf zweitrangig" href="/admin/vertrag-bearbeiten.php?id=' . $id . '">' . symbol('design') . 'Ändern</a>');
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
if ($kuendigung): ?>
<section class="karte" id="kuendigung">
    <h2>Kündigung aus dem Kundenbereich<span class="marker farbe-rot">Bitte prüfen</span></h2>
    <p><?= nl2br(e($kuendigung['text'])) ?></p>
<?php if ($kuendigung['mail_fehler'] !== ''): ?>
    <p class="meldung fehler">Die Eingangsbestätigung ging nicht raus: <?= e($kuendigung['mail_fehler']) ?> Bestätige den Eingang bitte selbst an <?= e($kuendigung['email']) ?>.</p>
<?php endif; ?>
<?php if ($kuendigung['ende'] === ''): ?>
    <p class="meldung fehler">Bei einer Kündigung aus wichtigem Grund musst du prüfen, ob der Grund reicht. Vorgeschlagen ist der Tag des Eingangs.</p>
<?php endif; ?>
    <form method="post" action="/admin/vertrag.php?id=<?= $id ?>#kuendigung" novalidate>
        <?= csrf_feld() ?>
        <input type="hidden" name="eingang" value="<?= e($werte['eingang']) ?>">
        <input type="hidden" name="von" value="<?= e($einzahl) ?>">
<?php felder_ausgeben(['ende' => ['Letzter Vertragstag', 'datum', 'pflicht' => true]], $werte, $fehler);
schalter('bestaetigen', 'Vertragsende per E-Mail bestätigen', $aktion !== 'kuendigen' || eingabe('bestaetigen') === '1'); ?>
        <button class="knopf" name="aktion" value="kuendigen">Vertragsende eintragen</button>
    </form>
    <details class="abschnitt">
        <summary>Der Vertrag soll weiterlaufen</summary>
        <p>Nur, wenn ihr euch darauf geeinigt habt oder die Kündigung zurückgezogen wurde. Der Text bleibt als Nachweis gespeichert.</p>
        <form method="post" data-sofort>
            <?= csrf_feld() ?>
            <button class="knopf zweitrangig" name="aktion" value="ablegen">Kündigung ablegen</button>
        </form>
    </details>
</section>
<?php endif;
if ($hinweise): ?>
<div class="tipp">
    <div><strong>Regeln prüfen</strong><br>Bei Privatpersonen sind in Deutschland in vorformulierten Verträgen meist unwirksam:
        <ul><li><?= implode('</li><li>', array_map(e(...), $hinweise)) ?></li></ul>
        Das ist nur ein Hinweis und keine Rechtsberatung.</div>
</div>
<?php endif; ?>
<section class="karte">
    <h2><a href="<?= kunde_adresse($kunde['id']) ?>"><?= e(kunde_name($kunde)) ?></a><?= vertrag_marker($vertrag) ?></h2>
    <dl class="angaben spalten">
<?php foreach (array_filter(vertrag_angaben($vertrag), fn (string $wert): bool => $wert !== '') as $name => $wert): ?>
        <div><dt><?= $name ?></dt><dd><?= nl2br(e($wert)) ?></dd></div>
<?php endforeach; ?>
<?php if ($dokument): ?>
        <div><dt>Dokument</dt><dd><?= darf('herunterladen') ? '<a href="/admin/kundendatei.php?vertrag=' . $id . '" target="_blank" rel="noopener">' . e($dokument['name']) . '</a>' : e($dokument['name']) ?></dd></div>
<?php endif; ?>
    </dl>
</section>
<?php if (darf('rechnungen')) {
    abrechnung_kasten($vertrag);
} ?>
<?php if ($dokument && darf('kundenbereich')): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= csrf_feld() ?>
    <input type="hidden" name="an" value="<?= $dokument['freigegeben'] ? '0' : '1' ?>">
    <button class="knopf zweitrangig" name="aktion" value="freigeben"><?= $dokument['freigegeben'] ? 'Dokument im Kundenbereich ausblenden' : 'Dokument im Kundenbereich zeigen' ?></button>
</form>
<?php endif; ?>
<?php if ($belege): ?>
<details class="karte">
    <summary>Kündigungen aus dem Kundenbereich</summary>
    <ul class="akte">
<?php foreach ($belege as $beleg): ?>
        <li><div><strong><?= $beleg['ergebnis'] === 'eingetragen' ? 'Eingetragen' : 'Abgelegt' ?></strong><p><?= nl2br(e($beleg['text'])) ?></p></div></li>
<?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
<?php if ($vertrag['ende'] !== ''): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="zuruecknehmen">Kündigung zurücknehmen</button>
</form>
<?php elseif (!$kuendigung && vertrag_zustand($vertrag, $heute) !== 'beendet'): ?>
<details class="karte" id="kuendigung"<?= $aktion !== '' ? ' open' : '' ?>>
    <summary>Kündigung eintragen</summary>
    <form method="post" action="/admin/vertrag.php?id=<?= $id ?>#kuendigung" novalidate>
        <?= csrf_feld() ?>
        <div class="nebeneinander">
<?php felder_ausgeben($felder, $werte, $fehler); ?>
        </div>
        <div class="knopfreihe">
            <button class="knopf" name="aktion" value="kuendigen">Kündigung speichern</button>
            <button class="knopf zweitrangig" name="aktion" value="vorschlag">Vertragsende neu berechnen</button>
        </div>
    </form>
</details>
<?php endif; ?>
<details class="karte">
    <summary>Vertrag löschen</summary>
    <p>Löscht den Vertrag mit seinem Dokument. Rechnungen dazu bleiben, neue entstehen nicht mehr. Verträge musst du oft noch Jahre nach ihrem Ende aufbewahren. Ist er nur beendet, trage stattdessen die Kündigung ein.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
