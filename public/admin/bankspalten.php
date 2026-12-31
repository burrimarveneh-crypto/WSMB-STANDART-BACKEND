<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
anmeldung_verlangen(bereich: 'hochladen');

// Was bedeuten die Spalten einer CSV-Datei? Das wird pro Bankkonto einmal gefragt und gemerkt.
$gemerkt = $_SESSION['bankdatei'] ?? null;
$konto = $gemerkt ? bankkonten($firma['id'])[$gemerkt['konto']] ?? null : null;
if (!$konto || !is_file($gemerkt['pfad'])) {
    hinweis_setzen('Wähle die Datei bitte noch einmal aus.');
    weiterleiten('/admin/bank.php');
}
if (eingabe('aktion') === 'abbrechen') {
    bankdatei_vergessen();
    weiterleiten('/admin/bank.php?konto=' . $konto['id']);
}
['kopf' => $kopf, 'zeilen' => $zeilen] = bankdatei_lesen($gemerkt['pfad'], 'csv');
$spalten = bankspalten_raten($kopf);
$fehler = null;
if (eingabe('aktion') === 'einlesen') {
    $roh = is_array($_POST['spalte'] ?? null) ? $_POST['spalte'] : [];
    foreach ($spalten as $i => $_) {
        $spalten[$i] = is_string($roh[$i] ?? null) && isset(BANKSPALTEN[$roh[$i]]) ? $roh[$i] : '';
    }
    set_time_limit(300);
    $fehler = bankspalten_problem($spalten) ?? buch_versuchen(function () use ($firma, $konto, $kopf, $zeilen, $spalten, $gemerkt): void {
        $auszug = bankcsv_auszug($kopf, $zeilen, $spalten);
        if (!$auszug['umsaetze'] && !$auszug['vorgemerkt'] && !$auszug['fremd']) {
            throw new BuchungFehler('So ist kein einziger Umsatz lesbar. Prüfe, ob Buchungstag und Betrag richtig ausgewählt sind.');
        }
        $zahlen = bankauszuege_einlesen($firma['id'], $konto['id'], [$auszug], $gemerkt['name']);
        bankkonto_speichern($firma['id'], $konto['id'], ['spalten' => buch_json(['kopf' => $kopf, 'spalten' => $spalten])]);
        bankdatei_vergessen();
        hinweis_setzen(bank_meldung($zahlen));
        weiterleiten('/admin/bank.php?konto=' . $konto['id']);
    });
}
$beispiele = array_slice($zeilen, 0, 3);
admin_kopf('Spalten zuordnen', zurueck: ['/admin/bank.php?konto=' . $konto['id'], 'Zurück zur Bank']);
fehlermeldung($fehler); ?>
<p>Was steht in den Spalten von „<?= e($gemerkt['name']) ?>“? Das Backend hat schon geraten. Prüfe es, beim nächsten Mal fragt es nicht mehr.</p>
<form method="post">
    <?= buch_felder($firma) ?>
    <div class="tabelle"><table>
        <thead><tr><th>Spalte</th><th>Beispiele aus der Datei</th><th>Bedeutet</th></tr></thead>
        <tbody>
<?php foreach ($spalten as $i => $feld):
    $werte = array_filter(array_map(fn (array $zeile): string => mb_strimwidth($zeile[$i] ?? '', 0, 60, '…'), $beispiele), fn (string $wert): bool => $wert !== '');
    if (!$werte && $kopf[$i] === '') {
        continue;
    } ?>
            <tr><td><strong><?= e($kopf[$i] ?: 'Spalte ' . ($i + 1)) ?></strong></td><td class="hilfe"><?= implode('<br>', array_map(e(...), array_unique($werte))) ?></td>
                <td><select name="spalte[<?= $i ?>]" aria-label="Bedeutung von <?= e($kopf[$i] ?: 'Spalte ' . ($i + 1)) ?>">
<?php foreach (BANKSPALTEN as $wahl => $name): ?>
                    <option value="<?= $wahl ?>"<?= $wahl === $feld ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach; ?>
                </select></td></tr>
<?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="hilfe">„Verwendungszweck“ darfst du mehrmals auswählen. „Name des anderen“ ist der Name von Kunde oder Lieferant.</p>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="einlesen">Einlesen</button>
        <button class="knopf zweitrangig" name="aktion" value="abbrechen">Abbrechen</button>
    </div>
</form>
<?php admin_fuss();
