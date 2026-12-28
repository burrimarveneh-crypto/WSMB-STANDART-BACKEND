<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>Kontakt</h1>
    <p>Wie wir mit deinen Angaben umgehen, steht in der <a href="/datenschutz">Datenschutzerklärung</a>.</p>
    <?= formular('kontakt') ?>

</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
