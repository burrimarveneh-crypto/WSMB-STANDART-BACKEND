<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kunden');

$notiz = abfrage('SELECT * FROM kundennotizen WHERE id = ?', [(int) aus_adresse('id')])->fetch() ?: weiterleiten('/admin/kunden.php');
$zurueck = kunde_adresse($notiz['kunde'], 'notizen');
$felder = ['text' => ['Notiz', 'mehrzeilig', 'pflicht' => true, 'max' => NOTIZ_MAX]];
$werte = $notiz;
$fehler = [];

if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if (!$fehler) {
        abfrage('UPDATE kundennotizen SET text = ?, geaendert_am = ? WHERE id = ?', [$werte['text'], time(), $notiz['id']]);
        akte_protokollieren('Akte geändert', $notiz['kunde']);
        hinweis_setzen('Die Notiz ist gespeichert.');
        weiterleiten($zurueck);
    }
} elseif (eingabe('aktion') === 'loeschen') {
    abfrage('DELETE FROM kundennotizen WHERE id = ?', [$notiz['id']]);
    akte_protokollieren('Akte geändert', $notiz['kunde']);
    hinweis_setzen('Die Notiz ist gelöscht.');
    weiterleiten($zurueck);
}

admin_kopf('Notiz ändern', zurueck: [$zurueck, 'Zurück zur Akte']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
?>
<form method="post" class="karte" novalidate>
    <h2><?= e($notiz['wer']) ?>, <?= date('d.m.Y, H:i', $notiz['zeit']) ?> Uhr</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<details class="karte">
    <summary>Notiz löschen</summary>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
