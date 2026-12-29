<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>Downloads</h1>
<?php $dateien = inhalte('downloads') ?>
<?php if (!$dateien): ?>
    <p>Zurzeit gibt es keine Dateien.</p>
<?php else: ?>
    <ul class="eintraege">
<?php foreach ($dateien as $eintrag): ?>
        <li>
            <?= dateilink($eintrag['datei'], $eintrag['name']) ?>

            <p class="datum"><?= e($eintrag['hinweis'] !== '' ? $eintrag['hinweis'] : 'Stand: ' . datum_text($eintrag['stand'])) ?></p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
