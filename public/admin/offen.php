<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Offene Rechnungen: wer mir Geld schuldet (forderung) und wem ich Geld schulde (verbindlichkeit).
const POSTEN_PRO_SEITE = 50;
$art = aus_adresse('art') === 'verbindlichkeit' ? 'verbindlichkeit' : 'forderung';
$seite = max(1, min(100000, (int) aus_adresse('seite')));
$summen = posten_summen($firma['id'], $art);
$liste = posten_offen($firma['id'], $art, POSTEN_PRO_SEITE, ($seite - 1) * POSTEN_PRO_SEITE);
$heute = date('Y-m-d');
admin_kopf('Offene Rechnungen', aktion: '<a class="knopf zweitrangig" href="/admin/lieferanten.php">' . symbol('kunden') . 'Lieferanten</a>');
buch_reiter('offen', $firma); ?>
<nav class="zeitraum" aria-label="Welche Rechnungen">
    <a href="/admin/offen.php"<?= $art === 'forderung' ? ' aria-current="true"' : '' ?>>Kunden schulden mir</a>
    <a href="/admin/offen.php?art=verbindlichkeit"<?= $art === 'verbindlichkeit' ? ' aria-current="true"' : '' ?>>Ich schulde</a>
</nav>
<?php if (!$liste): ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2>Alles bezahlt</h2>
    <p><?= $art === 'forderung' ? 'Hier stehen Einnahmen, die du bei „Eingegangen auf“ mit „Forderungen“ gebucht hast.' : 'Hier stehen Ausgaben, die du bei „Bezahlt mit“ mit „Verbindlichkeiten“ gebucht hast.' ?></p>
</div>
<?php else: ?>
<section class="karte">
    <dl class="kennzahlen">
        <div><dt>Offen</dt><dd><?= betrag_text($summen['offen']) ?> €</dd></div>
        <div><dt>Davon überfällig</dt><dd><?= betrag_text($summen['ueberfaellig']) ?> €</dd></div>
        <div><dt>Rechnungen</dt><dd><?= $summen['anzahl'] ?></dd></div>
    </dl>
</section>
<ul class="liste">
<?php foreach ($liste as $posten): ?>
    <li><a class="zeile" href="/admin/buchzahlung.php?posten=<?= $posten['id'] ?>">
        <span class="haupt"><strong><?= e(posten_name($posten)) ?></strong><span class="hilfe"><?= $posten['nummer'] === '' ? '' : e($posten['nummer']) . ', ' ?>fällig am <?= tag_text($posten['faellig']) ?></span></span>
        <span class="neben"><?= betrag_text($posten['offen']) ?> €<?= posten_marker($posten) ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php blaettern('/admin/offen.php', $art === 'forderung' ? [] : ['art' => $art], $seite, (int) ceil($summen['anzahl'] / POSTEN_PRO_SEITE)); ?>
<p class="hilfe">Öffne eine Rechnung, um die Zahlung einzutragen. Entwürfe sind hier schon mitgerechnet.</p>
<?php endif;
admin_fuss();
