<?php
// Nachgestelltes GitHub für tests/update.sh. Der Ordner WSMB_GH enthält, was es antwortet, und das Protokoll der Aufrufe.
$ordner = getenv('WSMB_GH');
$pfad = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$lesen = fn (string $name): string => is_file("$ordner/$name") ? trim((string) file_get_contents("$ordner/$name")) : '';
file_put_contents("$ordner/aufrufe", $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
if ($lesen('stoerung') !== '' || ($_SERVER['HTTP_USER_AGENT'] ?? '') === '') {
    http_response_code(500);
} elseif (str_starts_with($pfad, '/git/')) {
    foreach (explode(' ', $lesen('versionen')) as $version) {
        echo str_repeat('a', 40), ' refs/tags/', $version, "\n", str_repeat('b', 40), ' refs/tags/', $version, "^{}\n";
    }
} elseif (str_starts_with($pfad, '/roh/')) {
    echo $lesen('neuerungen');
} elseif (preg_match('~^/paket/.+/zip/refs/tags/v([\d.]+)$~D', $pfad, $teile) && is_file("$ordner/$teile[1].zip")) {
    header('Content-Type: application/zip');
    readfile("$ordner/$teile[1].zip");
} else {
    http_response_code(404);
}
