<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Erinnerungen an Verträge', 'vertragserinnerung', function (): void {
    if (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Der E-Mail-Versand fehlt noch</strong><br>Ohne ihn stehen Erinnerungen nur auf der Übersicht.<?= ist_admin() ? '' : ' Einrichten kann ihn ein Administrator.' ?></p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
<?php endif; ?>
</div>
<?php else: ?>
<p>Einmal am Tag wird geprüft, ob etwas ansteht. Den Anstoß gibt der erste Besuch auf der Website. Kommt an einem Tag niemand, geht die E-Mail erst beim nächsten Besuch raus.</p>
<?php endif;
}, bereich: 'vertraege', zurueck: ['/admin/vertraege.php', 'Zurück zu allen Verträgen'], leitung: true);
