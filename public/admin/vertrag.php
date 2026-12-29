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
$aktion = eingabe('aktion');

if ($aktion === 'vorschlag' || $aktion === 'kuendigen') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if ($aktion === 'vorschlag') {
        // Hier zählt nur der Eingang, der Rest wird berechnet.
        $fehler = array_intersect_key($fehler, ['eingang' => 1]);
        $werte['ende'] = $fehler ? '' : vertrag_fristen($vertrag, $werte['eingang'])['ende'];
    } elseif (!$fehler && $werte['ende'] < $vertrag['beginn']) {
        $fehler['ende'] = 'Das Ende liegt vor dem Beginn des Vertrags.';
    } elseif (!$fehler) {
        abfrage('UPDATE vertraege SET gekuendigt_am = ?, gekuendigt_von = ?, ende = ? WHERE id = ?', [$werte['eingang'], $werte['von'], $werte['ende'], $id]);
        akte_protokollieren('Kündigung eingetragen', $kunde['id']);
        hinweis_setzen('Die Kündigung ist eingetragen.');
        weiterleiten('/admin/vertrag.php?id=' . $id);
    }
} elseif ($aktion === 'zuruecknehmen') {
    abfrage("UPDATE vertraege SET gekuendigt_am = '', gekuendigt_von = '', ende = '' WHERE id = ?", [$id]);
    akte_protokollieren('Kündigung zurückgenommen', $kunde['id']);
    hinweis_setzen('Die Kündigung ist zurückgenommen.');
    weiterleiten('/admin/vertrag.php?id=' . $id);
} elseif ($aktion === 'loeschen') {
    abfrage('DELETE FROM vertraege WHERE id = ?', [$id]);
    datei_loeschen(vertrag_bezug($id));
    akte_protokollieren('Vertrag gelöscht', $kunde['id']);
    hinweis_setzen('Der Vertrag ist gelöscht.');
    weiterleiten(kunde_adresse($kunde['id'], 'vertraege'));
}

$dokument = datei_finden(vertrag_bezug($id));
$hinweise = $kunde['art'] === 'Privatperson' ? verbraucher_hinweise($vertrag) : [];
admin_kopf($vertrag['titel'], zurueck: [kunde_adresse($kunde['id'], 'vertraege'), 'Zurück zur Akte'], aktion: '<a class="knopf zweitrangig" href="/admin/vertrag-bearbeiten.php?id=' . $id . '">' . symbol('design') . 'Ändern</a>');
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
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
<?php if ($vertrag['ende'] !== ''): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="zuruecknehmen">Kündigung zurücknehmen</button>
</form>
<?php elseif (vertrag_zustand($vertrag, $heute) !== 'beendet'): ?>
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
    <p>Löscht den Vertrag mit seinem Dokument. Verträge musst du oft noch Jahre nach ihrem Ende aufbewahren. Ist er nur beendet, trage stattdessen die Kündigung ein.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
