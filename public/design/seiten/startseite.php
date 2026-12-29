<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1><?= e(einstellung('firmenname')) ?></h1>
    <p>Hier entsteht eine neue Website.</p>
    <?= seitenbild('titelbild') ?>

<?php if ($neuigkeiten = inhalte_stelle('neuigkeiten', 'slider')): ?>
    <h2>Neuigkeiten</h2>
    <ul class="slider" tabindex="0" aria-label="Neuigkeiten, seitlich scrollen">
<?php foreach ($neuigkeiten as $eintrag): ?>
        <li>
            <?= listenbild($eintrag['bild'], groesse: 'mittel', sizes: '20rem') ?>

            <h3><a href="<?= e($eintrag['adresse']) ?>"><?= e($eintrag['titel']) ?></a></h3>
            <p><?= e(kurztext($eintrag['text'], 110)) ?></p>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>

</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
