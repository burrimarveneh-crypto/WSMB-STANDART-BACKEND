<?php
// Nur für den Testserver: PHP 8.3 leitet Adressen mit Punkt wie /robots.txt sonst nicht an index.php weiter.
$pfad = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/[\w./-]*\.[\w-]+/?$~D', $pfad) && !file_exists($_SERVER["DOCUMENT_ROOT"] . rtrim($pfad, "/"))) {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
    return true;
}
return false;
