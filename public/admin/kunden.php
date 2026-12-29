<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'kunden');

const PRO_SEITE = 50;
$suche = mb_substr(trim(aus_adresse('suche')), 0, 100);
$status = in_array(aus_adresse('status'), KUNDENSTATUS, true) ? aus_adresse('status') : '';
$filter = array_filter(['suche' => $suche, 'status' => $status]);
$adresse = fn (string $datei, array $mehr = []): string => e($datei . ($filter + $mehr ? '?' . http_build_query($filter + $mehr) : ''));
$kunden = kunden_suchen($suche, $status);
$anzahl = count($kunden);
$seite = max(1, min((int) ceil($anzahl / PRO_SEITE), (int) aus_adresse('seite')));
$vorhanden = $anzahl > 0 || abfrage('SELECT 1 FROM kunden LIMIT 1')->fetchColumn();
[$mehrzahl, $einzahl] = [einstellung('kunden_mehrzahl'), einstellung('kunden_einzahl')];

admin_kopf($mehrzahl, aktion: '<a class="knopf" href="/admin/kunde-bearbeiten.php">' . symbol('plus') . e($einzahl) . ' anlegen</a>');
kunden_reiter('kunden');
if ($vorhanden && darf('rechtliches') && rechtstext_zustand('datenschutz') === 'veraltet'): ?>
<div class="tipp">
    <p><strong>Datenschutzerklärung prüfen</strong><br>Sie passt nicht mehr zu den jetzigen Angaben. Seit du hier Daten speicherst, gehört ein Abschnitt dazu hinein.</p>
    <a class="knopf klein zweitrangig" href="/admin/rechtstext.php?art=datenschutz">Ansehen</a>
</div>
<?php endif; ?>
<?php if ($vorhanden): ?>
<form method="get" action="/admin/kunden.php" class="suchleiste" role="search">
    <input type="search" name="suche" value="<?= e($suche) ?>" placeholder="Name, Ort, E-Mail, Telefon oder Nummer" aria-label="<?= e($mehrzahl) ?> durchsuchen" maxlength="100">
    <select name="status" aria-label="Status">
        <option value="">Alle</option>
<?php foreach (KUNDENSTATUS as $name): ?>
        <option<?= $name === $status ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach; ?>
    </select>
    <button class="knopf"><?= symbol('suche') ?>Suchen</button>
<?php if ($filter): ?>
    <a class="knopf zweitrangig" href="/admin/kunden.php">Alle zeigen</a>
<?php endif; ?>
<?php if ($kunden && darf('herunterladen')): ?>
    <a class="knopf zweitrangig" href="<?= $adresse('/admin/kunden-tabelle.php') ?>"><?= symbol('download') ?><?= $filter ? 'Treffer als Tabelle' : 'Als Tabelle' ?></a>
<?php endif; ?>
</form>
<?php endif; ?>
<?php if (!$vorhanden): ?>
<div class="leer">
    <?= symbol('kunden') ?>
    <h2>Noch nichts eingetragen</h2>
    <p>Lege oben den ersten Eintrag an oder lies eine vorhandene Liste ein.</p>
</div>
<?php elseif (!$kunden): ?>
<div class="leer">
    <?= symbol('suche') ?>
    <h2>Nichts gefunden</h2>
    <p>Dazu gibt es keinen Eintrag.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach (array_slice($kunden, ($seite - 1) * PRO_SEITE, PRO_SEITE) as $kunde): ?>
    <li><a class="zeile" href="<?= kunde_adresse($kunde['id']) ?>">
        <span class="zeilensymbol"><?= symbol($kunde['art'] === 'Firma' ? 'firmendaten' : 'konto') ?></span>
        <span class="haupt"><strong><?= e(kunde_name($kunde)) ?></strong><span class="hilfe"><?= e(implode(', ', array_filter([$kunde['ort'], $kunde['email'] ?: ($kunde['telefon'] ?: $kunde['mobil'])]))) ?></span></span>
        <span class="neben"><?= status_marker($kunde['status']) ?><span class="hilfe">Nr. <?= kundennummer($kunde['id']) ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($anzahl > PRO_SEITE): ?>
<nav class="blaettern" aria-label="Seiten">
<?php if ($seite > 1): ?>
    <a class="knopf klein zweitrangig" href="<?= $adresse('/admin/kunden.php', ['seite' => $seite - 1]) ?>">Zurück</a>
<?php endif; ?>
<?php if ($seite * PRO_SEITE < $anzahl): ?>
    <a class="knopf klein zweitrangig" href="<?= $adresse('/admin/kunden.php', ['seite' => $seite + 1]) ?>">Weiter</a>
<?php endif; ?>
</nav>
<?php endif; ?>
<div class="knopfreihe unten">
<?php if (darf('hochladen')): ?>
    <a class="knopf klein zweitrangig" href="/admin/kunden-einlesen.php">Liste einlesen</a>
<?php endif; ?>
<?php if (leitet_team()): ?>
    <a class="knopf klein zweitrangig" href="/admin/kundenbezeichnung.php">Bezeichnung ändern</a>
<?php endif; ?>
</div>
<?php admin_fuss();
