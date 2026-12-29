<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>Neuigkeiten</h1>
<?php $neuigkeiten = inhalte('neuigkeiten') ?>
<?php if (!$neuigkeiten): ?>
    <p>Zurzeit gibt es nichts Neues.</p>
<?php else: ?>
    <ul class="eintraege">
<?php foreach ($neuigkeiten as $eintrag): ?>
        <li>
            <h2><a href="<?= e($eintrag['adresse']) ?>"><?= e($eintrag['titel']) ?></a></h2>
<?php if ($eintrag['tag'] !== ''): ?>
            <p class="datum"><?= datum_text($eintrag['tag']) ?></p>
<?php endif; ?>
            <p><?= e(kurztext($eintrag['text'])) ?></p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
