<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';
require __DIR__ . '/../app/kundenverwaltung.php';

einstellungsseite('Einstellungen für Rechnungen', 'rechnungseinstellungen', function (): void {
    zahlung_reiter('rechnungseinstellungen');
}, bereich: 'rechnungen', leitung: true);
