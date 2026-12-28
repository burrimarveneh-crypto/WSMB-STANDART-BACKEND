<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();

$wartet = wartet_auf_zweiten_faktor();
if (!$wartet) {
    weiterleiten('/admin/anmelden.php');
}

$fehler = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $zaehler = 'zwei-faktor:' . $wartet['id'];
    if (!anmeldeversuch_erlaubt($zaehler, $ip)) {
        sperre_protokollieren($wartet['email'], $ip);
        $fehler = ZU_VIELE_VERSUCHE;
    } elseif ($art = zweiter_faktor_pruefen($wartet, eingabe('code'))) {
        versuche_vergessen($zaehler, $ip);
        neu_anmelden($wartet, 'Zweiter Faktor: ' . $art, $_SESSION['wartet']['bleiben']);
        if ($art === 'Notfallcode') {
            hinweis_setzen('Notfallcode benutzt. Du hast noch ' . notfallcodes_anzahl($wartet['id']) . ' übrig.');
        }
        weiterleiten('/admin/');
    } else {
        protokollieren('Anmeldung fehlgeschlagen', 'Zweiter Faktor falsch', $wartet['email']);
        $fehler = 'Der Code ist falsch oder wurde schon benutzt. Warte auf den nächsten Code in der App.';
    }
}

admin_kopf('Anmeldung bestätigen', false);
fehlermeldung($fehler);
?>
<form method="post" class="karte">
    <?= csrf_feld() ?>
<?php
formularfeld('code', 'Code', '', [
    'pflicht' => true,
    'autocomplete' => 'one-time-code',
    'hilfe' => 'Die 6 Ziffern aus deiner Authenticator-App. Ohne Handy geht auch einer deiner Notfallcodes.',
]);
?>
    <button class="knopf">Bestätigen</button>
</form>
<form method="post" action="/admin/abmelden.php">
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig">Abbrechen</button>
</form>
<?php admin_fuss();
