<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(bereich: 'kunden');
anmeldung_verlangen(bereich: 'hochladen');

// Zuerst die Datei, dann eine Vorschau mit Zuordnung der Spalten. Bis zum Speichern liegt die Liste nur in der Sitzung.
$auswahl = ['' => 'Als Notiz übernehmen', 'name' => 'Ganzer Name'] + array_map(fn (array $feld): string => $feld[0], array_diff_key(kunde_felder(), ['art' => 1, 'status' => 1]));
$meldung = null;
$aktion = eingabe('aktion');

if ($aktion === 'abbrechen') {
    unset($_SESSION['import']);
    weiterleiten('/admin/kunden.php');
} elseif ($aktion === 'lesen') {
    $datei = $_FILES['liste'] ?? null;
    $gut = is_array($datei) && ($datei['error'] ?? null) === UPLOAD_ERR_OK && is_uploaded_file($datei['tmp_name']);
    $meldung = match (true) {
        !$gut => 'Bitte wähle eine CSV-Datei aus.',
        dateiendung($datei['name']) !== 'csv' => 'Bitte wähle eine CSV-Datei aus. In Excel geht das mit „Speichern unter“ und dem Dateityp CSV.',
        $datei['size'] > IMPORT_MAX_BYTES => 'Die Datei ist zu groß. Erlaubt ist höchstens 1 MB.',
        !datei_inhalt_passt($datei['tmp_name'], 'text') => 'Das ist keine CSV-Datei.',
        default => null,
    };
    if ($meldung === null) {
        [$zeilen, $meldung] = csv_lesen((string) file_get_contents($datei['tmp_name']));
        if ($meldung === null) {
            $_SESSION['import'] = $zeilen;
            weiterleiten('/admin/kunden-einlesen.php');
        }
    }
}

$zeilen = $_SESSION['import'] ?? null;
if ($zeilen !== null) {
    $zuordnung = [];
    foreach ($zeilen[0] as $spalte => $name) {
        $gewaehlt = $_POST['spalte'][$spalte] ?? null;
        $zuordnung[$spalte] = is_string($gewaehlt) && isset($auswahl[$gewaehlt]) ? $gewaehlt : ($aktion === '' ? kundenfeld_erkennen($name) : '');
    }
    $status = in_array(eingabe('status'), KUNDENSTATUS, true) ? eingabe('status') : 'Aktiv';
    $eintraege = import_auswerten($zeilen, $zuordnung, $status);
    $neue = array_filter($eintraege, fn (array $eintrag): bool => $eintrag['problem'] === null);
    if ($aktion === 'speichern' && $neue) {
        transaktion(db(), function () use ($neue, $benutzer): void {
            foreach ($neue as $eintrag) {
                $id = kunde_speichern(null, $eintrag['werte']);
                if ($eintrag['notiz'] !== '') {
                    notiz_anlegen($id, "Aus der eingelesenen Liste\n" . $eintrag['notiz'], $benutzer['name']);
                }
            }
        });
        unset($_SESSION['import']);
        protokollieren('Liste in die Kundenverwaltung eingelesen', 'Anzahl: ' . count($neue));
        hinweis_setzen(count($neue) === 1 ? 'Ein Eintrag ist angelegt.' : count($neue) . ' Einträge sind angelegt.');
        weiterleiten('/admin/kunden.php');
    }
}

admin_kopf('Liste einlesen', zurueck: ['/admin/kunden.php', 'Zurück zur Liste']);
fehlermeldung($meldung);
if ($zeilen === null): ?>
<form method="post" enctype="multipart/form-data" class="karte">
    <h2>Datei auswählen</h2>
    <?= csrf_feld() ?>
    <p>Die Liste muss eine CSV-Datei sein, jede Zeile ein Eintrag und in der ersten Zeile die Überschriften. In Excel speicherst du sie mit „Speichern unter“ und dem Dateityp CSV.</p>
    <div class="feld"><label for="liste">CSV-Datei</label>
        <input type="file" id="liste" name="liste" accept=".csv" required aria-describedby="liste-hilfe">
        <p class="hilfe" id="liste-hilfe">Höchstens 1 MB und <?= IMPORT_MAX_ZEILEN ?> Zeilen. Vor dem Speichern siehst du eine Vorschau.</p></div>
    <button class="knopf" name="aktion" value="lesen">Vorschau ansehen</button>
</form>
<?php else:
    $probleme = array_count_values(array_filter(array_column($eintraege, 'problem'))); ?>
<form method="post" data-sofort>
    <?= csrf_feld() ?>
    <section class="karte">
        <h2>Spalten zuordnen</h2>
        <p>Prüfe, ob jede Spalte im richtigen Feld landet. Was in kein Feld passt, steht später als Notiz in der Akte.</p>
        <div class="nebeneinander">
<?php foreach ($zeilen[0] as $spalte => $name): ?>
            <div class="feld"><label for="spalte-<?= $spalte ?>"><?= e($name === '' ? 'Spalte ' . ($spalte + 1) : $name) ?></label>
                <select id="spalte-<?= $spalte ?>" name="spalte[<?= $spalte ?>]">
<?php foreach ($auswahl as $feld => $text): ?>
                    <option value="<?= $feld ?>"<?= $feld === $zuordnung[$spalte] ? ' selected' : '' ?>><?= e($text) ?></option>
<?php endforeach; ?>
                </select></div>
<?php endforeach; ?>
            <div class="feld"><label for="status">Status für alle</label>
                <select id="status" name="status">
<?php foreach (KUNDENSTATUS as $name): ?>
                    <option<?= $name === $status ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach; ?>
                </select></div>
        </div>
        <button class="knopf zweitrangig" name="aktion" value="vorschau">Vorschau aktualisieren</button>
    </section>
    <section class="karte">
        <h2>Vorschau</h2>
        <p><strong><?= count($neue) === 1 ? '1 Eintrag wird' : count($neue) . ' Einträge werden' ?> angelegt.</strong>
<?php foreach ($probleme as $problem => $anzahl): ?>
            <?= e($problem) ?>: <?= $anzahl ?>.
<?php endforeach; ?>
<?= $probleme ? 'Diese Zeilen werden übersprungen.' : '' ?></p>
        <div class="tabelle"><table>
            <thead><tr><th>Name</th><th>E-Mail</th><th>Telefon</th><th>Ort</th><th>Notiz</th></tr></thead>
            <tbody>
<?php foreach (array_slice($eintraege, 0, 10) as $eintrag): $w = $eintrag['werte']; ?>
                <tr><td><?= e(kunde_name($w)) ?><?= $eintrag['problem'] ? ' <span class="marker">' . e($eintrag['problem']) . '</span>' : '' ?></td><td><?= e($w['email']) ?></td><td><?= e($w['telefon'] ?: $w['mobil']) ?></td><td><?= e(trim($w['plz'] . ' ' . $w['ort'])) ?></td><td><?= nl2br(e(mb_strimwidth($eintrag['notiz'], 0, 120, '…'))) ?></td></tr>
<?php endforeach; ?>
            </tbody>
        </table></div>
<?php if (count($eintraege) > 10): ?>
        <p class="hilfe">Die ersten 10 von <?= count($eintraege) ?> Zeilen.</p>
<?php endif; ?>
    </section>
    <div class="knopfreihe">
<?php if ($neue): ?>
        <button class="knopf" name="aktion" value="speichern">Jetzt anlegen</button>
<?php endif; ?>
        <button class="knopf zweitrangig" name="aktion" value="abbrechen">Abbrechen</button>
    </div>
</form>
<?php endif;
admin_fuss();
