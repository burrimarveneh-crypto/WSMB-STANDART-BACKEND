<?php
// Nachgestellter Webserver für die HTTPS-Prüfung: php webserver.php PORT ZERTIFIKAT UMLEITEN(ja|nein). HTTP und HTTPS laufen auf demselben Port.
[, $port, $zertifikat, $umleiten] = $argv;
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $nr, $text, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, stream_context_create(['ssl' => ['local_cert' => $zertifikat]]));
while (true) {
    $kunde = @stream_socket_accept($server, 60);
    if (!$kunde) {
        exit;
    }
    stream_set_timeout($kunde, 3);
    $sicher = stream_socket_recvfrom($kunde, 1, STREAM_PEEK) === "\x16";
    if ($sicher && !@stream_socket_enable_crypto($kunde, true, STREAM_CRYPTO_METHOD_TLS_SERVER)) {
        fclose($kunde);
        continue;
    }
    while (($zeile = fgets($kunde)) !== false && trim($zeile) !== '') {
    }
    fwrite($kunde, $sicher || $umleiten !== 'ja' ? "HTTP/1.1 200 OK\r\nContent-Length: 2\r\nConnection: close\r\n\r\nok"
        : "HTTP/1.1 301 Moved\r\nLocation: https://localhost:$port/robots.txt\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
    fclose($kunde);
}
