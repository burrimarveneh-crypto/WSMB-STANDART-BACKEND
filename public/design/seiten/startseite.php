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

</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
