<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Eingangsbestätigung', 'eingangsbestaetigung', function (): void {
    $mit_email = array_filter(formulare(), fn (array $formular): bool => in_array('email', array_column($formular['felder'], 1), true));
    if (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Der E-Mail-Versand fehlt noch</strong><br>Ohne ihn geht keine Bestätigung raus.<?= ist_admin() ? '' : ' Einrichten kann ihn ein Administrator.' ?></p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
<?php endif; ?>
</div>
<?php elseif (!$mit_email): ?>
<div class="tipp"><p>Kein Formular der Website fragt nach einer E-Mail-Adresse. Deshalb kann keine Bestätigung verschickt werden.</p></div>
<?php endif;
}, bereich: 'anfragen', zurueck: ['/admin/anfragen.php', 'Zurück zu allen Anfragen']);
