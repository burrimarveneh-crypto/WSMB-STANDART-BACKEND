<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Rechtliches', 'rechtliches', function (): void { ?>
<p>Aus diesen Angaben und den Firmendaten entstehen Impressum, Datenschutzerklärung und, wenn nötig, Cookie-Text und Angaben zur Barrierefreiheit. Auf der Website erscheint ein Text erst, wenn du ihn geprüft und übernommen hast.</p>
<?php if ($hinweis = barrierefreiheit_hinweis()): ?>
<div class="tipp">
    <p><strong>Muss diese Website barrierefrei sein?</strong><br><?= e($hinweis) ?></p>
    <a class="knopf klein zweitrangig" href="#barriere_pflicht">Zur Auswahl</a>
</div>
<?php endif; ?>
<ul class="liste">
<?php foreach (rechtstexte() as $art => $name): $zustand = rechtstext_zustand($art); $fassung = rechtstext_laden($art); ?>
    <li><a class="zeile" href="/admin/rechtstext.php?art=<?= $art ?>">
        <span class="zeilensymbol"><?= symbol('rechtliches') ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= !rechtstext_sichtbar($art) ? 'Im Design fehlt noch die Seite dafür' : ($fassung ? 'Übernommen am ' . date('d.m.Y', $fassung['zeit']) : 'Noch nicht auf der Website') ?></span></span>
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
