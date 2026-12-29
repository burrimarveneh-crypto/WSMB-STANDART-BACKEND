<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'vertraege');

// Vertrag ändern (id) oder für einen Kunden anlegen (kunde), auf Wunsch mit den Werten einer Vorlage.
$vertrag = aus_adresse('id') === '' ? null : (vertrag_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/vertraege.php'));
$kunde = $vertrag ? kunde_laden($vertrag['kunde']) : kunde_aus_adresse('kunde');
$vorlagen = $vertrag ? [] : vertragsvorlagen();
$vorlage = $vorlagen[(int) aus_adresse('vorlage')] ?? null;
$werte = match (true) {
    $vertrag !== null => vertrag_formularwerte($vertrag),
    $vorlage !== null => ['titel' => $vorlage['name'], 'beginn' => date('Y-m-d')] + $vorlage['werte'],
    default => ['beginn' => date('Y-m-d')],
};
$dokument = $vertrag ? datei_finden(vertrag_bezug($vertrag['id'])) : null;
$fehler = [];
$dateifehler = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$werte, $fehler] = vertrag_pruefen(vertrag_felder(), $_POST);
    [$datei, $dateifehler] = datei_aus_formular('dokument');
    if ($datei && !darf('hochladen')) {
        [$datei, $dateifehler] = [null, 'Du darfst keine Dateien hochladen.'];
    }
    if (!$fehler && $dateifehler === null) {
        $id = vertrag_speichern($vertrag['id'] ?? null, $kunde['id'], $werte);
        if ($datei) {
            datei_ablegen(vertrag_bezug($id), $datei);
        } elseif (eingabe('dokument_weg') === '1') {
            datei_loeschen(vertrag_bezug($id));
        }
        akte_protokollieren($vertrag ? 'Vertrag geändert' : 'Vertrag angelegt', $kunde['id']);
        hinweis_setzen('Der Vertrag ist gespeichert.');
        weiterleiten('/admin/vertrag.php?id=' . $id);
    }
}

admin_kopf($vertrag ? 'Vertrag ändern' : 'Vertrag anlegen', zurueck: $vertrag ? ['/admin/vertrag.php?id=' . $vertrag['id'], 'Zurück zum Vertrag'] : [kunde_adresse($kunde['id'], 'vertraege'), 'Zurück zur Akte']);
fehlermeldung($fehler || $dateifehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
if ($vorlagen && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
<form method="get" class="suchleiste">
    <input type="hidden" name="kunde" value="<?= $kunde['id'] ?>">
    <select name="vorlage" aria-label="Vorlage">
        <option value="">Ohne Vorlage</option>
<?php foreach ($vorlagen as $nummer => $eintrag): ?>
        <option value="<?= $nummer ?>"<?= $eintrag === $vorlage ? ' selected' : '' ?>><?= e($eintrag['name']) ?></option>
<?php endforeach; ?>
    </select>
    <button class="knopf zweitrangig">Vorlage übernehmen</button>
</form>
<?php endif; ?>
<form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_feld() ?>
<?php $felder = vertrag_felder(); foreach ([
    kunde_name($kunde) => ['titel', 'beginn', 'betrag', 'rhythmus'],
    'Laufzeit und Kündigung' => ['mindestlaufzeit', 'danach', 'verlaengerung', 'frist', 'frist_einheit', 'zum_monatsende'],
] as $name => $gruppe): ?>
    <fieldset class="karte"><legend><?= e($name) ?></legend>
        <div class="nebeneinander">
<?php felder_ausgeben(array_intersect_key($felder, array_flip($gruppe)), $werte, $fehler); ?>
        </div>
    </fieldset>
<?php endforeach; ?>
    <fieldset class="karte"><legend>Dokument und Bemerkung</legend>
<?php
dateifeld('dokument', 'Unterschriebener Vertrag', $dokument, $vertrag ? '/admin/kundendatei.php?vertrag=' . $vertrag['id'] : '', ['fehler' => $dateifehler, 'pflicht' => false]);
felder_ausgeben(['bemerkung' => $felder['bemerkung']], $werte, $fehler);
?>
    </fieldset>
    <div class="speichern"><button class="knopf">Speichern</button></div>
</form>
<?php admin_fuss();
