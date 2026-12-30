<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

if (eingabe('aktion') === 'pruefen') {
    // Die Seite prüft mehrere Websites zur selben Zeit (websites.js), dabei darf keine auf die Sitzung der anderen warten.
    session_write_close();
    $website = website_laden((int) eingabe('id'));
    if ($website) {
        website_pruefen($website);
    }
    http_response_code($website ? 204 : 404);
    exit;
}
if (eingabe('aktion') === 'alle') {
    set_time_limit(300);
    foreach (websites_laden() as $website) {
        website_pruefen($website);
    }
    hinweis_setzen('Alle Websites sind geprüft.');
    weiterleiten('/admin/websites.php');
}
$websites = websites_laden();
$dringend = count(array_filter($websites, website_dringend(...)));
$zeitplan = zeitplan_zuletzt();

admin_kopf('Websites', zurueck: $websites ? null : ['/admin/system.php', 'Zurück zu System'], aktion: '<a class="knopf" href="/admin/website.php">' . symbol('plus') . 'Website hinzufügen</a>');
if (!$websites): ?>
<div class="leer">
    <?= symbol('startseite') ?>
    <h2>Noch keine Website</h2>
    <p>Hier behältst du andere Websites mit <?= PRODUKT ?> im Blick: ob sie laufen, welche Version sie haben und ob es eine Sicherung gibt.</p>
</div>
<?php else: ?>
<?php if (einstellung('websites_mail') === '' || mail_einstellungen() === null || $zeitplan < time() - 2 * 3600): ?>
<div class="tipp">
    <p><strong>Bei Problemen gleich Bescheid bekommen</strong><br><?= $zeitplan < time() - 2 * 3600 ? 'Ohne Zeitplan wird nur einmal am Tag geprüft und wenn du diese Seite öffnest.' : 'Trage eine E-Mail-Adresse ein, dann bekommst du bei einem Ausfall eine Nachricht.' ?></p>
    <a class="knopf klein zweitrangig" href="/admin/websitemeldungen.php">Einrichten</a>
</div>
<?php endif; ?>
<div id="websites" aria-live="polite">
    <p><?= $dringend ? ($dringend === 1 ? '1 Website braucht' : $dringend . ' Websites brauchen') . ' Aufmerksamkeit.' : 'Nichts Dringendes.' ?></p>
    <ul class="liste">
<?php foreach ($websites as $website):
    $daten = $website['stand']['daten'] ?? null;
    [$schwer, $text] = reset($website['probleme']) ?: [false, 'In Ordnung'];
    $weitere = count($website['probleme']) - 1; ?>
        <li><a class="zeile" href="/admin/website.php?id=<?= $website['id'] ?>" data-website="<?= $website['id'] ?>"<?= $website['geprueft_am'] < time() - WEBSITE_FRISCH ? ' data-alt' : '' ?>>
            <span class="zeilensymbol"><?= symbol('startseite') ?></span>
            <span class="haupt"><strong><?= e($website['name']) ?></strong><span class="hilfe"><?= $daten ? 'Version ' . e($daten['version']) . ', Sicherung ' . ($daten['sicherung'] ? 'vom ' . date('d.m.Y', $daten['sicherung']) : 'fehlt') : e(substr($website['adresse'], strpos($website['adresse'], '//') + 2)) ?></span></span>
            <span class="neben"><span class="marker<?= $schwer ? ' farbe-rot' : ($website['probleme'] ? '' : ' gut') ?>"><?= e($text) ?></span><span class="hilfe"><?= $weitere > 0 ? 'und ' . $weitere . ' weitere' : ($website['geprueft_am'] ? 'Geprüft ' . zeitpunkt_text($website['geprueft_am']) : '') ?></span></span>
            <?= symbol('weiter') ?>
        </a></li>
<?php endforeach; ?>
    </ul>
</div>
<form method="post" class="knopfreihe" id="websites-pruefen" data-sofort>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="alle">Jetzt prüfen</button>
    <a class="knopf zweitrangig" href="/admin/websitemeldungen.php">Meldungen</a>
</form>
<script src="/assets/admin/websites.js?v=<?= VERSION ?>" defer></script>
<?php endif;
admin_fuss();
