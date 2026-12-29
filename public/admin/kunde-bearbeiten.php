<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(bereich: 'kunden');

// Stammdaten ändern. Ohne id entsteht ein neuer Kunde, mit anfrage oder termin sind die Felder daraus vorausgefüllt.
$kunde = aus_adresse('id') === '' ? null : kunde_aus_adresse();
$anfrage = $kunde === null && darf('anfragen') ? anfrage_laden((int) aus_adresse('anfrage')) : null;
$termin = $kunde === null && darf('termine') ? termin_laden((int) aus_adresse('termin')) : null;
$werte = $kunde ?? match (true) {
    $anfrage !== null => kunde_aus_anfrage($anfrage),
    $termin !== null => name_aufteilen(['name' => $termin['name'], 'email' => $termin['email'], 'telefon' => $termin['telefon'], 'art' => 'Privatperson', 'status' => 'Interessent']),
    default => ['status' => 'Aktiv'],
};
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$werte, $fehler] = kunde_pruefen($_POST);
    if (!$fehler) {
        $id = kunde_speichern($kunde['id'] ?? null, $werte);
        if ($anfrage && eingabe('mit_nachricht') === '1') {
            anfrage_uebernehmen($id, $anfrage, $benutzer['name']);
        }
        if ($termin) {
            abfrage('UPDATE termine SET kunde = ? WHERE id = ?', [$id, $termin['id']]);
        }
        akte_protokollieren($kunde ? 'Akte geändert' : 'Akte angelegt', $id);
        hinweis_setzen('Die Angaben sind gespeichert.');
        weiterleiten(kunde_adresse($id));
    }
}

$zurueck = match (true) {
    $kunde !== null => [kunde_adresse($kunde['id']), 'Zurück zur Akte'],
    $anfrage !== null => ['/admin/anfrage.php?id=' . $anfrage['id'], 'Zurück zur Anfrage'],
    $termin !== null => ['/admin/termin.php?id=' . $termin['id'], 'Zurück zum Termin'],
    default => ['/admin/kunden.php', 'Zurück zur Liste'],
};
admin_kopf($kunde ? kunde_name($kunde) . ': Angaben ändern' : einstellung('kunden_einzahl') . ' anlegen', zurueck: $zurueck);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
$gruppen = [
    'Name' => ['art', 'status', 'firma', 'vorname', 'nachname'],
    'Kontakt' => ['email', 'telefon', 'mobil'],
    'Anschrift' => ['strasse', 'plz', 'ort', 'land'],
];
?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
<?php foreach ($gruppen as $name => $felder): ?>
    <fieldset class="karte"><legend><?= $name ?></legend>
        <div class="nebeneinander">
<?php felder_ausgeben(array_intersect_key(kunde_felder(), array_flip($felder)), $werte, $fehler); ?>
        </div>
    </fieldset>
<?php endforeach; ?>
<?php if ($anfrage): ?>
    <section class="karte">
        <h2>Nachricht</h2>
<?php schalter('mit_nachricht', 'Nachricht als Notiz in die Akte übernehmen', $_SERVER['REQUEST_METHOD'] !== 'POST' || eingabe('mit_nachricht') === '1'); ?>
    </section>
<?php endif; ?>
    <div class="speichern"><button class="knopf">Speichern</button></div>
</form>
<?php admin_fuss();
