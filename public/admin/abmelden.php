<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (benutzer()) {
        protokollieren('Abgemeldet');
    }
    abmelden();
    hinweis_setzen('Du bist abgemeldet.');
}
weiterleiten('/admin/anmelden.php');
