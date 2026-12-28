<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

if (ist_eingerichtet()) {
    weiterleiten('/admin/');
}

$felder = array_intersect_key(einstellungs_felder(), array_flip(['firmenname', 'inhaber', 'email', 'telefon']));
$werte = ['firmenname' => ''] + alle_einstellungen();
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if (!$fehler) {
        einstellungen_speichern(array_intersect_key($werte, $felder));
        protokollieren('Website eingerichtet', $werte['firmenname']);
        hinweis_setzen('Fertig eingerichtet. Willkommen im Backend!');
        weiterleiten('/admin/');
    }
}

admin_kopf('Website einrichten', false);
?>
<p class="schritt">Schritt 3 von 3</p>
<p>Alle Angaben lassen sich später unter Firmendaten ändern.</p>
<?php fehlermeldung($fehler ? 'Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
    <fieldset class="karte"><legend>Firma</legend>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    </fieldset>
    <button class="knopf">Einrichtung abschließen</button>
</form>
<?php admin_fuss();
