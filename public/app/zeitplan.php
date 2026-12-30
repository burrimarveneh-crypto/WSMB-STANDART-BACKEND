<?php
declare(strict_types=1);

/* Für einen Zeitplan (Cronjob) auf dem Server, freiwillig. Den passenden Befehl zeigt das Backend unter „Zahlung“, „Abbuchen“. Über die Website nicht erreichbar. */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/bootstrap.php';
if (aufgaben_faellig()) {
    taegliche_aufgaben();
} else {
    zahlungen_lauf();
}
