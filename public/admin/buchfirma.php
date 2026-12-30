<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';

// Mit id=neu eine Firma anlegen, auch die allererste. Sonst die gewählte ändern.
$neu = ($_GET['id'] ?? '') === 'neu';
if ($neu) {
    admin_starten();
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
}
$firma = $neu ? null : buch_starten(leitung: true);
$firmen = buchfirmen();
$felder = ['name' => ['Name der Firma', 'text', 'pflicht' => true, 'max' => 120]];
if ($neu) {
    $felder += [
        'beginn' => ['Beginn des Geschäftsjahrs', 'datum', 'pflicht' => true, 'hilfe' => 'Meist der 1. Januar. Im Jahr der Gründung der Tag, an dem du angefangen hast.'],
        'ende' => ['Ende des Geschäftsjahrs', 'datum', 'pflicht' => true],
        'gewinn' => ['So wird der Gewinn ermittelt', 'auswahl', 'pflicht' => true, 'optionen' => array_values(GEWINN_ARTEN), 'hilfe' => 'Freiberufler und kleine Betriebe machen meist eine EÜR, eine GmbH immer eine Bilanz.'],
        'umsatzsteuer' => ['Umsatzsteuer', 'auswahl', 'pflicht' => true, 'optionen' => array_values(UMSATZSTEUER_ARTEN)],
        'versteuerung' => ['Wann die Umsatzsteuer fällig wird', 'auswahl', 'pflicht' => true, 'optionen' => array_values(VERSTEUERUNG_ARTEN), 'hilfe' => 'Die Istversteuerung muss das Finanzamt erlaubt haben. Bist du unsicher, frage dein Steuerbüro.'],
        'kontenplan' => ['Einfachen Kontenplan mitliefern', 'schalter', 'hilfe' => 'Ohne Haken beginnt die Firma leer. Dann liest du einen eigenen Kontenplan ein.'],
    ];
}
$inhaber = $neu && !$firmen ? (current(konten())['inhaber'] ?? einstellung('firmenname')) : '';
$werte = $neu ? ['name' => $inhaber, 'beginn' => date('Y-01-01'), 'ende' => date('Y-12-31'), 'kontenplan' => '1'] : ['name' => $firma['name']];
$fehler = [];
$problem = null;

if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    foreach ($firmen as $id => $andere) {
        if ($id !== ($firma['id'] ?? 0) && $andere['name'] === $werte['name']) {
            $fehler['name'] = 'Diese Firma gibt es schon.';
        }
    }
    if ($neu && !isset($fehler['beginn']) && !isset($fehler['ende']) && ($text = jahr_problem($werte['beginn'], $werte['ende'])) !== null) {
        $fehler['ende'] = $text;
    }
    if (!$fehler && $neu) {
        $_SESSION['buchfirma'] = firma_anlegen($werte['name'], ['beginn' => $werte['beginn'], 'ende' => $werte['ende'], 'gewinn' => array_search($werte['gewinn'], GEWINN_ARTEN, true),
            'umsatzsteuer' => array_search($werte['umsatzsteuer'], UMSATZSTEUER_ARTEN, true), 'versteuerung' => array_search($werte['versteuerung'], VERSTEUERUNG_ARTEN, true)], $werte['kontenplan'] === '1');
        protokollieren('Firma in der Buchhaltung angelegt');
        hinweis_setzen('Die Firma ist angelegt.');
        weiterleiten($werte['kontenplan'] === '1' ? '/admin/buchhaltung.php' : '/admin/kontenplan.php');
    } elseif (!$fehler) {
        if ($werte['name'] !== $firma['name']) {
            transaktion(buch_db(), function () use ($firma, $werte): void {
                buch_abfrage('UPDATE firmen SET name = ? WHERE id = ?', [$werte['name'], $firma['id']]);
                verlauf_schreiben($firma['id'], 'Firma umbenannt', 'Firma', ['name' => $firma['name']], ['name' => $werte['name']]);
            });
        }
        hinweis_setzen('Der Name ist gespeichert.');
        weiterleiten('/admin/buchfirma.php');
    }
} elseif (!$neu && eingabe('aktion') === 'loeschen') {
    $problem = buch_versuchen(fn () => firma_loeschen($firma['id']));
    if ($problem === null) {
        unset($_SESSION['buchfirma']);
        protokollieren('Firma in der Buchhaltung gelöscht');
        hinweis_setzen('Die Firma ist gelöscht.');
        weiterleiten('/admin/' . (count($firmen) > 1 ? 'buchhaltung.php' : 'buchfirma.php?id=neu'));
    }
}

$zurueck = match (true) {
    !$neu => ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung'],
    $firmen !== [] => ['/admin/buchfirma.php', 'Zurück zur Firma'],
    default => null,
};
admin_kopf($neu ? 'Firma anlegen' : 'Firma', zurueck: $zurueck, aktion: $neu ? '' : '<a class="knopf" href="/admin/buchfirma.php?id=neu">' . symbol('plus') . 'Firma anlegen</a>');
fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null));
if ($neu && !$firmen): ?>
<div class="tipp">
    <p><strong>Willkommen in der Buchhaltung</strong><br>Lege zuerst deine Firma an. Hast du mehrere, bekommt jede eigene Bücher. Dieser Bereich ist noch im Aufbau und nicht für die echte Buchhaltung gedacht.</p>
</div>
<?php endif; ?>
<form method="post" novalidate>
    <?= $neu ? csrf_feld() : buch_felder($firma) ?>
    <fieldset class="karte"><legend><?= $neu ? 'Neue Firma' : e($firma['name']) ?></legend>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    </fieldset>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern"><?= $neu ? 'Anlegen' : 'Speichern' ?></button></div>
</form>
<?php if (!$neu): ?>
<details class="karte">
    <summary>Firma löschen</summary>
    <p>Das geht nur, solange noch nichts festgeschrieben ist. Entwürfe, Konten und Geschäftsjahre dieser Firma verschwinden endgültig.</p>
    <form method="post">
        <?= buch_felder($firma) ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
