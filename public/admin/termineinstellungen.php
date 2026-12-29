<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';
require __DIR__ . '/../app/terminverwaltung.php';

einstellungsseite('Einstellungen für Termine', 'termineinstellungen', function (): void {
    termin_reiter('termineinstellungen');
    if (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Der E-Mail-Versand fehlt noch</strong><br>Ohne ihn gehen keine Bestätigungen und Erinnerungen raus.<?= ist_admin() ? '' : ' Einrichten kann ihn ein Administrator.' ?></p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
<?php endif; ?>
</div>
<?php endif;
}, bereich: 'termine', leitung: true);
