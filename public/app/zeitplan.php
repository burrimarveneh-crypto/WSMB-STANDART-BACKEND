<?php
declare(strict_types=1);

/* Für einen Zeitplan (Cronjob) auf dem Server, freiwillig. Den passenden Befehl zeigt zeitplan_befehl(). Über die Website nicht erreichbar. */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/bootstrap.php';
file_put_contents(daten_pfad('zeitplan.txt'), (string) time(), LOCK_EX);
if (aufgaben_faellig()) {
    taegliche_aufgaben();
} else {
    foreach (['zahlungen_lauf', 'buchungen_uebernehmen', 'websites_pruefen'] as $aufgabe) {
        try {
            $aufgabe();
        } catch (Throwable $fehler) {
            fehler_vermerken($fehler);
        }
    }
}
