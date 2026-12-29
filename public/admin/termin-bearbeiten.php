<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

// Termin ändern (id) oder selbst eintragen, auf Wunsch mit den Werten einer Terminart (art) oder für einen Kunden (kunde).
$termin = aus_adresse('id') === '' ? null : (termin_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/termine.php'));
if ($termin && !in_array($termin['status'], ['anfrage', 'bestaetigt'], true)) {
    weiterleiten('/admin/termin.php?id=' . $termin['id']);
}
$alle = kalender_alle();
$arten = $termin ? [] : terminarten();
$art = $arten[(int) aus_adresse('art')] ?? null;
$kunde = !$termin && darf('kunden') ? kunde_laden((int) aus_adresse('kunde')) : null;
$felder = [
    'titel' => ['Worum geht es?', 'text', 'pflicht' => true, 'max' => 80],
    'kalender' => ['Kalender', 'auswahl', 'optionen' => array_column($alle, 'name'), 'pflicht' => true],
    'tag' => ['Tag', 'datum', 'pflicht' => true],
    'uhrzeit' => ['Beginn', 'uhrzeit', 'pflicht' => true],
    'dauer' => ['pflicht' => true] + terminart_felder()['dauer'],
    'pause' => terminart_felder()['pause'],
    'ort' => ['Ort', 'auswahl', 'optionen' => TERMIN_ORTE],
    'ort_angabe' => ['Adresse oder Link', 'text', 'max' => 300],
    'name' => ['Name', 'text', 'max' => 100],
    'email' => ['E-Mail', 'email'],
    'telefon' => ['Telefon', 'telefon'],
];
if (count($alle) < 2) {
    unset($felder['kalender']);
}
$minuten = fn (int $wert): string => $wert === 0 ? '' : (string) $wert;
$werte = match (true) {
    $termin !== null => ['kalender' => $alle[$termin['kalender'] ?? 0]['name'] ?? '', 'tag' => date('Y-m-d', $termin['beginn']), 'uhrzeit' => date('H:i', $termin['beginn']),
        'dauer' => (string) intdiv($termin['ende'] - $termin['beginn'], 60), 'pause' => $minuten($termin['pause'])] + $termin,
    default => ($art ? ['titel' => $art['name'], 'dauer' => (string) $art['dauer'], 'pause' => $minuten($art['pause']), 'ort' => $art['ort'], 'ort_angabe' => $art['ort_angabe'],
            'kalender' => $alle[$art['kalender'][0] ?? 0]['name'] ?? ''] : [])
        // Ein Klick in den Kalender bringt Tag, Uhrzeit und Kalender mit.
        + array_filter(['tag' => aus_adresse('tag'), 'uhrzeit' => aus_adresse('uhrzeit'), 'kalender' => $alle[(int) aus_adresse('kalender')]['name'] ?? ''])
        + ($kunde ? ['name' => kunde_name($kunde), 'email' => $kunde['email'], 'telefon' => $kunde['telefon'] ?: $kunde['mobil']] : []),
};
$fehler = [];
$belegt = false;
$bescheid = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $bescheid = eingabe('bescheid') === '1';
    if (!isset($fehler['tag']) && ($werte['tag'] < '2000-01-01' || $werte['tag'] > '2100-01-01')) {
        $fehler['tag'] = 'Bitte ein Datum ab 2000 eingeben.';
    }
    if (!$fehler) {
        $beginn = zeitpunkt($werte['tag'], $werte['uhrzeit']);
        $nummer = kalender_nach_name($werte['kalender'] ?? '');
        $neu = ['kalender' => $nummer, 'beginn' => $beginn, 'ende' => $beginn + (int) $werte['dauer'] * 60, 'pause' => (int) $werte['pause']]
            + array_intersect_key($werte, array_flip(['titel', 'ort', 'ort_angabe', 'name', 'email', 'telefon']));
        $belegt = ist_belegt(belegte_zeiten($nummer, $beginn, $neu['ende'], $termin['id'] ?? 0), $beginn, $neu['ende'] + $neu['pause'] * 60);
        if (!$belegt || eingabe('trotzdem') === '1') {
            $anders = $termin && array_diff_assoc(array_intersect_key($neu, array_flip(['beginn', 'ende', 'ort', 'ort_angabe'])), $termin);
            if (!$termin) {
                $neu += ['status' => 'bestaetigt', 'terminart' => $art['id'] ?? null, 'kunde' => $kunde['id'] ?? null, 'erstellt_am' => time(), 'erinnert' => (int) termin_steht_kurz_bevor($beginn)];
            } elseif ($anders) {
                $neu += ['folge' => $termin['folge'] + 1, 'erinnert' => (int) termin_steht_kurz_bevor($beginn), 'wunsch' => null];
            }
            $id = zeile_speichern('termine', $termin['id'] ?? null, $neu);
            termin_protokollieren($termin ? 'Termin geändert' : 'Termin eingetragen', $neu);
            // Eine offene Anfrage bekommt ihre E-Mail erst mit der Bestätigung.
            $senden = $bescheid && $beginn > time() && $werte['email'] !== '' && (!$termin || ($anders && $termin['status'] === 'bestaetigt'));
            hinweis_setzen('Der Termin ist gespeichert.' . ($senden ? ' ' . termin_post($id, $termin ? 'verschoben' : 'bestaetigt') : ''));
            weiterleiten('/admin/termin.php?id=' . $id);
        }
    }
}

admin_kopf($termin ? 'Termin ändern' : 'Termin eintragen', zurueck: match (true) {
    $termin !== null => ['/admin/termin.php?id=' . $termin['id'], 'Zurück zum Termin'],
    $kunde !== null => [kunde_adresse($kunde['id'], 'termine'), 'Zurück zur Akte'],
    default => ['/admin/termine.php', 'Zurück zum Kalender'],
});
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : ($belegt ? 'Noch nicht gespeichert. Zu dieser Zeit ist schon etwas eingetragen.' : null));
if ($arten && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
<form method="get" class="suchleiste">
<?php foreach (['kunde', 'tag', 'uhrzeit', 'kalender'] as $angabe): if (aus_adresse($angabe) !== ''): ?>
    <input type="hidden" name="<?= $angabe ?>" value="<?= e(aus_adresse($angabe)) ?>">
<?php endif; endforeach; ?>
    <select name="art" aria-label="Terminart">
        <option value="">Ohne Terminart</option>
<?php foreach ($arten as $nummer => $eintrag): ?>
        <option value="<?= $nummer ?>"<?= $eintrag === $art ? ' selected' : '' ?>><?= e($eintrag['name']) ?></option>
<?php endforeach; ?>
    </select>
    <button class="knopf zweitrangig">Terminart übernehmen</button>
</form>
<?php endif; ?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
<?php foreach (['Termin' => ['titel', 'kalender', 'tag', 'uhrzeit', 'dauer', 'pause', 'ort', 'ort_angabe'], 'Kontakt' => ['name', 'email', 'telefon']] as $name => $gruppe): ?>
    <fieldset class="karte"><legend><?= $name ?></legend>
        <div class="nebeneinander">
<?php felder_ausgeben(array_intersect_key($felder, array_flip($gruppe)), $werte, $fehler); ?>
        </div>
<?php if ($name === 'Kontakt' && mail_einstellungen() !== null && $termin === null) {
    schalter('bescheid', 'Bestätigung per E-Mail schicken', $bescheid);
} elseif ($name === 'Kontakt' && mail_einstellungen() !== null && $termin['status'] === 'bestaetigt') {
    schalter('bescheid', 'Per E-Mail Bescheid geben, wenn sich Zeit oder Ort ändert', $bescheid);
} ?>
    </fieldset>
<?php endforeach; ?>
<?php if ($belegt) { schalter('trotzdem', 'Trotzdem speichern, auch wenn sich Termine überschneiden', false); } ?>
    <div class="speichern"><button class="knopf">Speichern</button></div>
</form>
<?php admin_fuss();
