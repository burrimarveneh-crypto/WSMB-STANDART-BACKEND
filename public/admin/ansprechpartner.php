<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kunden');

// Ein Ansprechpartner eines Kunden. Ohne id entsteht ein neuer.
$kunde = kunde_aus_adresse('kunde');
$zurueck = kunde_adresse($kunde['id'], 'ansprechpartner');
$id = aus_adresse('id');
$werte = $id === '' ? [] : (abfrage('SELECT * FROM ansprechpartner WHERE id = ? AND kunde = ?', [(int) $id, $kunde['id']])->fetch() ?: weiterleiten($zurueck));
$fehler = [];

if (eingabe('aktion') === 'speichern') {
    [$neu, $fehler] = felder_pruefen(ansprechpartner_felder(), $_POST);
    if (!$fehler) {
        if ($werte) {
            abfrage('UPDATE ansprechpartner SET name = ?, funktion = ?, email = ?, telefon = ? WHERE id = ?', [...array_values($neu), $werte['id']]);
        } else {
            abfrage('INSERT INTO ansprechpartner (name, funktion, email, telefon, kunde) VALUES (?, ?, ?, ?, ?)', [...array_values($neu), $kunde['id']]);
        }
        akte_protokollieren('Akte geändert', $kunde['id']);
        hinweis_setzen('Der Ansprechpartner ist gespeichert.');
        weiterleiten($zurueck);
    }
    $werte = $neu;
} elseif (eingabe('aktion') === 'loeschen' && $werte) {
    abfrage('DELETE FROM ansprechpartner WHERE id = ?', [$werte['id']]);
    akte_protokollieren('Akte geändert', $kunde['id']);
    hinweis_setzen('Der Ansprechpartner ist gelöscht.');
    weiterleiten($zurueck);
}

admin_kopf('Ansprechpartner', zurueck: [$zurueck, 'Zurück zur Akte']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
?>
<form method="post" class="karte" novalidate>
    <h2><?= e(kunde_name($kunde)) ?></h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben(ansprechpartner_felder(), $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php if ($id !== ''): ?>
<details class="karte">
    <summary>Ansprechpartner löschen</summary>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
