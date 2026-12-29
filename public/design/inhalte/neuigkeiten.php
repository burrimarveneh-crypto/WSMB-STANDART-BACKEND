<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
<?php $eintrag = eintrag() ?>
    <p><a href="/neuigkeiten">Alle Neuigkeiten</a></p>
    <h1><?= e($eintrag['titel']) ?></h1>
    <p class="datum"><?= $eintrag['tag'] !== '' ? 'Termin: ' . datum_text($eintrag['tag']) : 'Veröffentlicht am ' . datum_text($eintrag['seit']) ?></p>
    <?= listenbild($eintrag['bild']) ?>

    <?= formatiert($eintrag['text']) ?>

<?php if ($eintrag['anhang'] !== ''): ?>
    <p><?= dateilink($eintrag['anhang'], 'Anhang öffnen') ?></p>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
