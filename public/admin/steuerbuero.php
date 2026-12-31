<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

// Einmal einrichten: Nummern des Steuerbüros. Mit liste=1 kommt die Liste zum Ausfüllen.
if (aus_adresse('liste') === '1') {
    anmeldung_verlangen(bereich: 'herunterladen');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Nummern-Steuerbuero.csv"');
    $strom = fopen('php://output', 'w');
    fwrite($strom, "\xEF\xBB\xBF");
    foreach (steuerbuero_liste($firma['id']) as $zeile) {
        fputcsv($strom, array_map(csv_sicher(...), $zeile), ';', '"', '', "\r\n");
    }
    exit;
}
$werte = array_map(strval(...), steuerbuero_laden($firma['id']));

$fehler = [];
$problem = null;
if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = steuerbuero_pruefen($_POST);
    if (!$fehler) {
        steuerbuero_speichern($firma['id'], $werte);
        hinweis_setzen('Die Angaben sind gespeichert.');
        weiterleiten('/admin/steuerbuero.php');
    }
} elseif (eingabe('aktion') === 'einlesen') {
    anmeldung_verlangen(bereich: 'hochladen');
    $datei = $_FILES['liste'] ?? null;
    $gut = is_array($datei) && ($datei['error'] ?? null) === UPLOAD_ERR_OK && is_uploaded_file($datei['tmp_name']);
    $problem = match (true) {
        !$gut || dateiendung($datei['name']) !== 'csv' => 'Bitte wähle eine CSV-Datei aus. In Excel geht das mit „Speichern unter“ und dem Dateityp CSV.',
        $datei['size'] > IMPORT_MAX_BYTES => 'Die Datei ist zu groß. Erlaubt ist höchstens 1 MB.',
        !datei_inhalt_passt($datei['tmp_name'], 'text') => 'Das ist keine CSV-Datei.',
        default => null,
    };
    if ($problem === null) {
        $anzahl = 0;
        $meldung = null;
        $problem = buch_versuchen(function () use ($firma, $datei, &$anzahl, &$meldung): void {
            [$anzahl, $meldung] = steuerbuero_einlesen($firma['id'], (string) file_get_contents($datei['tmp_name']));
        }) ?? $meldung;
        if ($problem === null) {
            hinweis_setzen($anzahl === 0 ? 'In der Liste steht nichts Neues.' : ($anzahl === 1 ? 'Ein Eintrag ist' : $anzahl . ' Einträge sind') . ' übernommen.');
            weiterleiten('/admin/steuerbuero.php');
        }
    }
}
$benutzt = buch_abfrage('SELECT COUNT(*) AS alle, SUM(fremdnummer <> ?) AS fertig FROM konten WHERE firma = ? AND EXISTS (SELECT 1 FROM zeilen WHERE konto = konten.id)', ['', $firma['id']])->fetch();
admin_kopf('Angaben des Steuerbüros', zurueck: ['/admin/uebergabe.php', 'Zurück zur Übergabe']);
fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null)); ?>
<p>Diese Nummern braucht nur die DATEV-Datei. Du trägst sie einmal ein, dein Steuerbüro kennt sie alle.</p>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>1. Angaben eintragen</legend>
        <div class="nebeneinander">
<?php formularfeld('berater', 'Beraternummer', $werte['berater'], ['pflicht' => true, 'fehler' => $fehler['berater'] ?? null, 'hilfe' => 'Die Nummer des Steuerbüros bei DATEV']);
formularfeld('mandant', 'Mandantennummer', $werte['mandant'], ['pflicht' => true, 'fehler' => $fehler['mandant'] ?? null, 'hilfe' => 'Deine Nummer beim Steuerbüro']); ?>
        </div>
        <div class="nebeneinander">
        <div class="feld"><label for="laenge">Stellen der Konten</label><select id="laenge" name="laenge" aria-describedby="laenge-hilfe">
<?php foreach (range(4, 8) as $laenge): ?>
            <option<?= (string) $laenge === $werte['laenge'] ? ' selected' : '' ?>><?= $laenge ?></option>
<?php endforeach; ?>
        </select><p class="hilfe" id="laenge-hilfe">So viele Ziffern haben die Konten im Steuerbüro, meistens 4</p></div>
<?php formularfeld('rahmen', 'Kontenrahmen', $werte['rahmen'], ['fehler' => $fehler['rahmen'] ?? null, 'hilfe' => 'Freiwillig, zum Beispiel 03 oder 04']); ?>
        </div>
        <fieldset class="auswahl"><legend>Wie soll die Steuer ankommen?</legend>
<?php foreach (DATEV_STEUER as $wahl => [$name, $text]): ?>
            <label><input type="radio" name="steuer" value="<?= $wahl ?>"<?= $werte['steuer'] === $wahl ? ' checked' : '' ?>><span><strong><?= e($name) ?></strong><br><span class="hilfe"><?= e($text) ?></span></span></label>
<?php endforeach; ?>
<?php if (isset($fehler['steuer'])): ?>
            <p class="feldfehler"><?= e($fehler['steuer']) ?></p>
<?php endif; ?>
            <p class="hilfe">Frag dein Steuerbüro, was ihm lieber ist.</p>
        </fieldset>
        <button class="knopf" name="aktion" value="speichern">Speichern</button>
    </fieldset>
</form>
<section class="karte" id="nummern">
    <h2>2. Nummern der Konten<?= $benutzt['alle'] ? '<span class="marker' . ((int) $benutzt['fertig'] === $benutzt['alle'] ? ' gut' : '') . '">' . (int) $benutzt['fertig'] . ' von ' . $benutzt['alle'] . '</span>' : '' ?></h2>
    <p>Dein Steuerbüro benutzt andere Kontonummern als dieses Backend. Lade die Liste herunter, lass sie ausfüllen und lies sie hier wieder ein.</p>
    <dl class="angaben">
        <dt>Nummer beim Steuerbüro</dt><dd>Bei Konten die Kontonummer. Bei Steuerschlüsseln der Schlüssel in DATEV, eine 0 heißt: keiner nötig. Schlüssel braucht das Steuerbüro nur, wenn DATEV die Steuer rechnet.</dd>
        <dt>Automatik</dt><dd>Nur bei Konten, die in DATEV die Steuer selbst rechnen. Dort steht das Kürzel des passenden Steuerschlüssels aus dieser Liste. Passt keiner, steht dort „ja“.</dd>
    </dl>
<?php if (darf('herunterladen')): ?>
    <p><a class="knopf zweitrangig" href="/admin/steuerbuero.php?liste=1"><?= symbol('download') ?>Liste herunterladen</a></p>
<?php endif;
if (darf('hochladen')): ?>
    <form method="post" enctype="multipart/form-data">
        <?= buch_felder($firma) ?>
        <div class="feld"><label for="liste">Ausgefüllte Liste</label><input type="file" id="liste" name="liste" accept=".csv" required aria-describedby="liste-hilfe"><p class="hilfe" id="liste-hilfe">Als CSV-Datei gespeichert. Leere Felder ändern nichts. Steht etwas Falsches darin, wird nichts eingelesen.</p></div>
        <button class="knopf" name="aktion" value="einlesen">Einlesen</button>
    </form>
<?php endif; ?>
    <p class="hilfe">Einzelne Nummern kannst du auch im <a href="/admin/kontenplan.php">Kontenplan</a> und bei den <a href="/admin/steuerschluessel.php">Steuerschlüsseln</a> ändern.</p>
</section>
<?php admin_fuss();
