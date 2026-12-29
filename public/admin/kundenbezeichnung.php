<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Bezeichnung', 'kundenbezeichnung', bereich: 'kunden', zurueck: ['/admin/kunden.php', 'Zurück zur Liste'], leitung: true);
