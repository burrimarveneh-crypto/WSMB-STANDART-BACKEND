<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>Über uns</h1>
    <?= absaetze(seitentext('vorstellung')) ?>

<?php if ($team = seitenliste('team')): ?>
    <h2>Team</h2>
    <ul class="team">
<?php foreach ($team as $person): ?>
        <li>
            <?= listenbild($person['foto'], groesse: 'mittel', sizes: '15rem') ?>

            <strong><?= e($person['name']) ?></strong><br><?= e($person['aufgabe']) ?>

        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
