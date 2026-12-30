<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'vertraege');

const PRO_SEITE = 50;
$beendet = aus_adresse('zeigen') === 'beendet';
$heute = date('Y-m-d');
$alle = vertraege_laden();
$vertraege = array_filter($alle, fn (array $vertrag): bool => (vertrag_zustand($vertrag, $heute) === 'beendet') === $beendet);

$seiten = (int) ceil(count($vertraege) / PRO_SEITE);
$seite = max(1, min($seiten, (int) aus_adresse('seite')));
$kuendigungen = array_column(kuendigungen_offen(), 'vertrag');
admin_kopf('Verträge');
kunden_reiter('vertraege');
?>
<div class="knopfreihe">
    <a class="knopf klein zweitrangig" href="/admin/vertragsvorlagen.php">Vorlagen</a>
<?php if (leitet_team()): ?>
    <a class="knopf klein zweitrangig" href="/admin/vertragserinnerung.php">Erinnerungen</a>
<?php endif; ?>
<?php if ($beendet || count($vertraege) < count($alle)): ?>
    <a class="knopf klein zweitrangig" href="/admin/vertraege.php<?= $beendet ? '' : '?zeigen=beendet' ?>"><?= $beendet ? 'Laufende zeigen' : 'Beendete zeigen' ?></a>
<?php endif; ?>
</div>
<?php if ($kuendigungen): ?>
<section class="karte">
    <h2>Neue Kündigungen</h2>
<?php vertragsliste(array_filter($alle, fn (array $vertrag): bool => in_array($vertrag['id'], $kuendigungen, true)), true); ?>
</section>
<?php endif; ?>
<?php if ($vertraege): ?>
<p><?= $beendet ? 'Diese Verträge sind beendet.' : 'Wo als Nächstes etwas ansteht, steht oben.' ?></p>
<?php vertragsliste(array_slice($vertraege, ($seite - 1) * PRO_SEITE, PRO_SEITE), true); ?>
<?php blaettern('/admin/vertraege.php', $beendet ? ['zeigen' => 'beendet'] : [], $seite, $seiten); ?>
<?php else: ?>
<div class="leer">
    <?= symbol('vertraege') ?>
    <h2><?= $beendet ? 'Keine beendeten Verträge' : 'Keine laufenden Verträge' ?></h2>
    <p>Einen neuen Vertrag legst du in der Akte unter „<?= e(einstellung('kunden_mehrzahl')) ?>“ an.</p>
</div>
<?php endif;
admin_fuss();
