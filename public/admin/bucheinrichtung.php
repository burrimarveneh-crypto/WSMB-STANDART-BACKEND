<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

if (eingabe('aktion') === 'pruefen') {
    set_time_limit(300);
    buchhaltung_pruefen(alles: true);
    weiterleiten('/admin/bucheinrichtung.php#pruefung');
}
$stand = buchpruefung_stand();
admin_kopf('Einrichtung');
buch_reiter('bucheinrichtung', $firma); ?>
<ul class="liste">
<?php foreach ([
    ['buchfirma.php', 'firmendaten', 'Firma', 'Name ändern, weitere Firma anlegen'],
    ['buchjahre.php', 'termine', 'Geschäftsjahre und Monate', 'Neues Jahr anlegen, Steuer einstellen, Monate sperren und öffnen'],
    ...(darf('rechnungen') ? [['buchuebernahme.php', 'zahlung', 'Rechnungen übernehmen', 'Rechnungen und Zahlungen aus „Zahlung“ als Entwürfe vorschlagen lassen']] : []),
    ['lieferanten.php', 'kunden', 'Lieferanten', 'Anschrift, IBAN und Vorschläge beim Buchen'],
    ['bankregeln.php', 'einstellungen', 'Regeln für Bankumsätze', 'Wiederkehrendes wie Miete automatisch vorschlagen lassen'],
    ['kontenplan.php', 'buchhaltung', 'Kontenplan', 'Konten anlegen, ändern, abschalten oder einlesen'],
    ['steuerschluessel.php', 'design', 'Steuerschlüssel', 'Steuersätze und ihre Konten'],
    ['steuerbuero.php', 'rechtliches', 'Steuerbüro', 'Beraternummer und Kontonummern für die Übergabe an DATEV'],
    ['buchverlauf.php', 'seiten', 'Verlauf', 'Wer wann was gebucht oder geändert hat'],
] as [$seite, $symbol, $name, $text]): ?>
    <li><a class="zeile" href="/admin/<?= $seite ?>">
        <span class="zeilensymbol"><?= symbol($symbol) ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= $text ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
<?php if (ist_admin()): ?>
    <li><a class="zeile" href="/admin/buchsicherung.php">
        <span class="zeilensymbol"><?= symbol('original') ?></span>
        <span class="haupt"><strong>Sicherungen der Buchhaltung</strong><span class="hilfe">Einen alten Stand zurückspielen</span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endif; ?>
</ul>
<section class="karte" id="pruefung">
    <h2>Echtheit<?= $stand ? '<span class="marker' . ($stand['probleme'] ? ' farbe-rot' : ' gut') . '">' . ($stand['probleme'] ? 'Verändert' : 'In Ordnung') . '</span>' : '' ?></h2>
    <p>Jede feste Buchung bekommt eine Prüfsumme, in der auch die der Buchung davor steckt. Einmal am Tag rechnet das Backend alle nach. So fällt auf, wenn jemand die Datenbank außerhalb des Backends ändert.</p>
<?php foreach ($stand['probleme'] ?? [] as $problem): ?>
    <p class="meldung fehler"><?= e($problem) ?></p>
<?php endforeach; ?>
    <p class="hilfe"><?= $stand ? 'Zuletzt geprüft am ' . date('d.m.Y, H:i', $stand['zeit']) . ' Uhr.' : 'Noch nicht geprüft.' ?> Wer vollen Zugriff auf den Server hat, könnte auch die Prüfsummen neu berechnen.</p>
    <form method="post" data-sofort>
        <?= buch_felder($firma) ?>
        <button class="knopf zweitrangig" name="aktion" value="pruefen">Jetzt prüfen</button>
    </form>
</section>
<?php admin_fuss();
