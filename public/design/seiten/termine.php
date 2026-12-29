<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>Termin anfragen</h1>
    <?= terminbuchung() ?>

    <p>Wie wir mit den Angaben umgehen, steht in der <a href="/datenschutz">Datenschutzerklärung</a>.</p>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
