<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('Meldungen', 'websitemeldungen', function (): void {
    if (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Der E-Mail-Versand fehlt noch</strong><br>Ohne ihn siehst du Probleme nur auf der Übersicht und unter „Websites“.</p>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
</div>
<?php endif;
    $zuletzt = zeitplan_zuletzt(); ?>
<section class="karte">
    <h2>Zeitplan<span class="marker<?= $zuletzt >= time() - 2 * 3600 ? ' gut' : '' ?>"><?= $zuletzt >= time() - 2 * 3600 ? 'Läuft' : 'Läuft nicht' ?></span></h2>
    <p>Damit ein Ausfall schnell auffällt, muss dieses Backend regelmäßig nachsehen. Lege dafür im Hosting einen Cronjob an, der alle 15 Minuten diesen Befehl ausführt:</p>
    <p class="befehl"><code><?= e(zeitplan_befehl()) ?></code></p>
    <p class="hilfe"><?= $zuletzt ? 'Zuletzt gelaufen: ' . zeitpunkt_text($zuletzt) . '.' : 'Bisher ist er noch nicht gelaufen.' ?> Hast du ihn schon für das Abbuchen angelegt, reicht dieser eine. Stelle ihn dann nur auf 15 Minuten.</p>
</section>
<?php
}, nur_admin: true, zurueck: ['/admin/websites.php', 'Zurück zu allen Websites']);
