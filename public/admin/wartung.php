<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Wartungsmodus', 'wartung', nur_admin: true, zurueck: ['/admin/system.php', 'Zurück zu System']);
