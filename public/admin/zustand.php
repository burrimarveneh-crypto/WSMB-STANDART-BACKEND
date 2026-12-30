<?php
declare(strict_types=1);

/* Technische Angaben für die Überwachung. Ohne passenden Code gibt es diese Adresse nicht. Keine Anmeldung, keine Sitzung, nichts Persönliches. */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/php_version.php';
require __DIR__ . '/../app/systempruefung.php';

header_remove('X-Powered-By');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private');

$angaben = zustand_melden((string) ($_SERVER['HTTP_X_UEBERWACHUNG'] ?? ''));
if ($angaben === null) {
    http_response_code(404);
}
echo json_encode($angaben, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
