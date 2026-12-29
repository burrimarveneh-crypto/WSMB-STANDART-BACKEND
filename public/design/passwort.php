<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/kopf.php' ?>
<main>
    <h1><?= e(aktuelle_seite()['name']) ?></h1>
    <p>Diese Seite ist mit einem Passwort geschützt.</p>
    <?= passwort_formular() ?>

</main>
<?php require __DIR__ . '/fuss.php' ?>
</body>
</html>
