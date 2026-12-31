<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();
$konten = bankkonten($firma['id']);
$konto = $konten[(int) aus_adresse('id')] ?? weiterleiten('/admin/bank.php');
$felder = ['iban' => ['IBAN', 'iban', 'max' => 42, 'hilfe' => 'Daran erkennt das Backend, ob eine Datei zu diesem Konto gehört.']];
$werte = ['iban' => iban_text($konto['iban'])];
$fehler = [];
$problem = null;
if (eingabe('aktion') !== '') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
}
if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $iban = strtoupper(str_replace(' ', '', $werte['iban']));
    if (!$fehler && $iban !== '' && array_filter($konten, fn (array $k): bool => $k['id'] !== $konto['id'] && $k['iban'] === $iban)) {
        $fehler['iban'] = 'Diese IBAN gehört schon zu einem anderen Konto.';
    }
    if (!$fehler) {
        transaktion(buch_db(), function () use ($firma, $konto, $iban): void {
            bankkonto_speichern($firma['id'], $konto['id'], ['iban' => $iban]);
            verlauf_schreiben($firma['id'], 'Bankkonto geändert', 'Konto ' . $konto['nummer'], ['iban' => $konto['iban']], ['iban' => $iban]);
        });
        hinweis_setzen('Die IBAN ist gespeichert.');
        weiterleiten('/admin/bankkonto.php?id=' . $konto['id']);
    }
} elseif (eingabe('aktion') === 'zuruecknehmen') {
    $problem = buch_versuchen(fn () => bankdatei_zuruecknehmen($firma['id'], $konto['id'], (int) eingabe('datei')));
    if ($problem === null) {
        hinweis_setzen('Das Einlesen ist zurückgenommen.');
        weiterleiten('/admin/bankkonto.php?id=' . $konto['id']);
    }
} elseif (eingabe('aktion') === 'spalten') {
    bankkonto_speichern($firma['id'], $konto['id'], ['spalten' => '']);
    hinweis_setzen('Bei der nächsten CSV-Datei fragt das Backend wieder nach den Spalten.');
    weiterleiten('/admin/bankkonto.php?id=' . $konto['id']);
}
$dateien = bankdateien($konto['id']);
admin_kopf($konto['name'], zurueck: ['/admin/bank.php?konto=' . $konto['id'], 'Zurück zur Bank']);
fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null));
if (leitet_team()): ?>
<form method="post" class="karte" novalidate>
    <?= buch_felder($firma) ?>
    <h2>Konto bei der Bank</h2>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
<?php if ($konto['spalten'] !== ''): ?>
    <button class="knopf zweitrangig" name="aktion" value="spalten">CSV-Spalten neu zuordnen</button>
<?php endif; ?>
</form>
<?php endif; ?>
<section class="karte">
    <h2>Eingelesene Dateien</h2>
<?php if (!$dateien): ?>
    <p class="hilfe">Noch keine.</p>
<?php else: ?>
    <ul class="liste">
<?php foreach (array_slice($dateien, 0, 100) as $datei): ?>
        <li class="zeile"><span class="haupt"><strong><?= e($datei['name']) ?></strong><span class="hilfe"><?= date('d.m.Y, H:i', $datei['zeit']) ?> Uhr, <?= e($datei['wer']) ?>, <?= $datei['anzahl'] === 1 ? 'ein neuer Umsatz' : $datei['anzahl'] . ' neue Umsätze' ?></span></span>
<?php if (!$datei['gebucht'] && leitet_team()): ?>
            <form method="post" data-sofort><?= buch_felder($firma) ?><input type="hidden" name="datei" value="<?= $datei['id'] ?>"><button class="knopf klein zweitrangig weg" name="aktion" value="zuruecknehmen" aria-label="<?= e($datei['name']) ?> zurücknehmen">Zurücknehmen</button></form>
<?php endif; ?></li>
<?php endforeach; ?>
    </ul>
    <p class="hilfe">Zurücknehmen geht nur, solange kein Umsatz daraus gebucht ist. Das Backend speichert die Umsätze, nicht die Datei. Hebe die Kontoauszüge deiner Bank deshalb selbst auf.</p>
<?php endif; ?>
</section>
<?php admin_fuss();
