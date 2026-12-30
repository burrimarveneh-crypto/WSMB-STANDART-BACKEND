<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Einstellungen für den Kundenbereich', 'kundenbereich-einstellungen', bereich: 'kundenbereich', zurueck: ['/admin/kundenbereich.php', 'Zurück zum Kundenbereich'], leitung: true);
