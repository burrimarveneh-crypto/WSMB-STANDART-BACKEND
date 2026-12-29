<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

// Urlaub, Feiertage oder eigene Termine: In dieser Zeit lässt sich nichts buchen.
const FUER_ALLE = 'Alle Kalender';
$sperre = aus_adresse('id') === '' ? null : termin_laden((int) aus_adresse('id'));
if ($sperre ? $sperre['status'] !== 'gesperrt' : aus_adresse('id') !== '') {
    weiterleiten('/admin/termine.php');
}
$alle = kalender_alle();
$felder = [
    'titel' => ['Grund', 'text', 'pflicht' => true, 'max' => 80, 'standard' => 'Nicht verfügbar', 'hilfe' => 'Zum Beispiel „Urlaub“. Besucher sehen ihn nicht.'],
    'kalender' => ['Kalender', 'auswahl', 'optionen' => [FUER_ALLE, ...array_column($alle, 'name')], 'pflicht' => true, 'standard' => FUER_ALLE],
    'von_tag' => ['Erster Tag', 'datum', 'pflicht' => true],
    'von_zeit' => ['Ab', 'uhrzeit', 'hilfe' => 'Leer lassen für den ganzen Tag.'],
    'bis_tag' => ['Letzter Tag', 'datum', 'hilfe' => 'Leer lassen, wenn es nur ein Tag ist.'],
    'bis_zeit' => ['Bis', 'uhrzeit', 'hilfe' => 'Leer lassen für den ganzen Tag.'],
];
if (count($alle) < 2) {
    unset($felder['kalender']);
}
$werte = [];
if ($sperre) {
    // Um Mitternacht zu Ende heißt: der Tag davor ist ganz gesperrt.
    $ganz = date('H:i', $sperre['ende']) === '00:00';
    $werte = ['titel' => $sperre['titel'], 'kalender' => $alle[$sperre['kalender'] ?? 0]['name'] ?? FUER_ALLE, 'von_tag' => date('Y-m-d', $sperre['beginn']),
        'von_zeit' => date('H:i', $sperre['beginn']) === '00:00' ? '' : date('H:i', $sperre['beginn']), 'bis_tag' => date('Y-m-d', $sperre['ende'] - ($ganz ? 1 : 0)), 'bis_zeit' => $ganz ? '' : date('H:i', $sperre['ende'])];
}
$fehler = [];

if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if (!$fehler) {
        $bis_tag = $werte['bis_tag'] === '' ? $werte['von_tag'] : $werte['bis_tag'];
        $beginn = zeitpunkt($werte['von_tag'], $werte['von_zeit'] === '' ? '00:00' : $werte['von_zeit']);
        $ende = $werte['bis_zeit'] === '' ? (int) strtotime($bis_tag . ' 00:00 +1 day') : zeitpunkt($bis_tag, $werte['bis_zeit']);
        if ($ende <= $beginn) {
            $fehler[$bis_tag < $werte['von_tag'] ? 'bis_tag' : 'bis_zeit'] = 'Das Ende liegt vor dem Anfang.';
        } elseif ($werte['von_tag'] < '2000-01-01' || $bis_tag > '2100-01-01' || $ende - $beginn > 370 * 86400) {
            $fehler['bis_tag'] = 'Bitte höchstens ein Jahr auf einmal sperren.';
        } else {
            $kalender = count($alle) < 2 || $werte['kalender'] === FUER_ALLE ? null : kalender_nach_name($werte['kalender']);
            zeile_speichern('termine', $sperre['id'] ?? null, ['status' => 'gesperrt', 'kalender' => $kalender, 'titel' => $werte['titel'], 'beginn' => $beginn, 'ende' => $ende] + ($sperre ? [] : ['erstellt_am' => time()]));
            termin_protokollieren('Zeit gesperrt', ['beginn' => $beginn]);
            $darin = array_filter(termine_im_zeitraum($beginn, $ende, $kalender ?? 0), fn (array $termin): bool => $termin['status'] === 'bestaetigt' || $termin['status'] === 'anfrage');
            hinweis_setzen('Die Zeit ist gesperrt.' . ($darin ? ' Darin liegen schon Termine (' . count($darin) . '). Sie bleiben bestehen, bis du sie absagst.' : ''));
            weiterleiten('/admin/termine.php?tag=' . $werte['von_tag']);
        }
    }
} elseif (eingabe('aktion') === 'loeschen' && $sperre) {
    abfrage('DELETE FROM termine WHERE id = ?', [$sperre['id']]);
    termin_protokollieren('Gesperrte Zeit freigegeben', $sperre);
    hinweis_setzen('Die Zeit ist wieder frei.');
    weiterleiten('/admin/termine.php?tag=' . date('Y-m-d', $sperre['beginn']));
}

admin_kopf($sperre ? 'Gesperrte Zeit' : 'Zeit sperren', zurueck: ['/admin/termine.php' . ($sperre ? '?woche=' . date('Y-m-d', $sperre['beginn']) : ''), 'Zurück zum Kalender']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
?>
<form method="post" class="karte" novalidate>
    <h2>Zeitraum</h2>
    <?= csrf_feld() ?>
    <div class="nebeneinander">
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    </div>
    <div class="knopfreihe">
        <button class="knopf" name="aktion" value="speichern">Speichern</button>
<?php if ($sperre): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="loeschen"><?= symbol('loeschen') ?>Wieder freigeben</button>
<?php endif; ?>
    </div>
</form>
<?php admin_fuss();
