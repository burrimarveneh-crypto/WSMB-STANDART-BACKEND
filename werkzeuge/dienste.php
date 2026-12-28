<?php
declare(strict_types=1);

/*
 * Zeigt, welche fremden Dienste und Cookies die Website nutzt und was Banner und Cookie-Seite enthalten müssen.
 * Aufruf im Projektordner: php werkzeuge/dienste.php
 * Braucht die PHP-Erweiterung mbstring. Greift nicht auf die Datenbank zu.
 */
require dirname(__DIR__) . '/public/app/bootstrap.php';
set_exception_handler(function (Throwable $fehler): void {
    fwrite(STDERR, $fehler->getMessage() . "\n");
    exit(1);
});
echo dienste_anleitung();
