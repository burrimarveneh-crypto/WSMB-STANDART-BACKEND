<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Rechtliches', 'rechtliches', function (): void { ?>
<p>Aus diesen Angaben und den Firmendaten entstehen Impressum, Datenschutzerklärung und, wenn nötig, der Cookie-Text. Auf der Website erscheint ein Text erst, wenn du ihn geprüft und übernommen hast.</p>
<ul class="liste">
<?php foreach (rechtstexte() as $art => $name): $zustand = rechtstext_zustand($art); $fassung = rechtstext_laden($art); ?>
    <li><a class="zeile" href="/admin/rechtstext.php?art=<?= $art ?>">
        <span class="zeilensymbol"><?= symbol('rechtliches') ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= $fassung ? 'Übernommen am ' . date('d.m.Y', $fassung['zeit']) : 'Noch nicht auf der Website' ?></span></span>
        <span class="neben"><?= rechtstext_marker($zustand) ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
    <li><a class="zeile" href="/admin/dienste.php">
        <span class="zeilensymbol"><?= symbol('dienste') ?></span>
        <span class="haupt"><strong>Cookies und Dienste</strong><span class="hilfe"><?= dienste() ? e(implode(', ', array_column(dienste(), 'name'))) : 'Keine fremden Dienste, kein Banner nötig' ?></span></span>
        <span class="neben"><?= rechtstext_marker(dienste_zustand()) ?></span>
        <?= symbol('weiter') ?>
    </a></li>
</ul>
<?php });
