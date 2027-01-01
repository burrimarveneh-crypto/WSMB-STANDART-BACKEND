<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen();

if (ist_admin() && !ist_eingerichtet()) {
    weiterleiten('/admin/willkommen.php');
}

taegliche_aufgaben();

$wichtig = ['inhaber', 'email', 'telefon', 'strasse', 'plz', 'ort', 'land'];
$felder = array_merge(...array_values(einstellungs_gruppen()['firmendaten']));
$offen = array_filter($wichtig, fn (string $schluessel): bool => einstellung($schluessel) === '');
$fertig = count($wichtig) - count($offen);
$neu = neue_anfragen();
[$google, $google_text] = match (true) {
    darf_zu_google() => ['Freigegeben', 'Die Website darf bei Google erscheinen.'],
    ist_testadresse() => ['Gesperrt', 'Die Website läuft auf einer Testadresse und ist dort immer für Google gesperrt.'],
    default => ['Gesperrt', 'Die Website erscheint noch nicht bei Google.'],
};

admin_kopf('Hallo ' . $benutzer['name'] . '!');
?>
<?php if (wartung_aktiv()): ?>
<div class="tipp">
    <p><strong>Der Wartungsmodus ist an</strong><br>Besucher sehen nur einen Hinweis. Du siehst die Website wie immer.</p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/wartung.php">Ändern</a>
<?php endif; ?>
</div>
<?php endif; ?>
<?php if (darf('update') && ($version = neue_version())): ?>
<div class="tipp">
    <p><strong><?= PRODUKT ?> <?= e($version) ?> ist da</strong><br>Sieh dir die Neuerungen an und spiele das Update ein, wenn es passt.</p>
    <a class="knopf klein zweitrangig" href="/admin/update.php">Ansehen</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && !kundenadmin_vorhanden() && !ohne_kunden()): ?>
<div class="tipp">
    <p><strong>Backend an den Kunden übergeben</strong><br>Wähle aus, was dein Kunde sieht, und lade ihn ein. Brauchst du das hier nicht, blende den Hinweis dort aus.</p>
    <a class="knopf klein" href="/admin/kunde-einrichten.php">Kunden einrichten</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>E-Mail-Versand einrichten</strong><br>Ohne ihn lässt sich nicht prüfen, ob die E-Mail-Adressen der Konten echt sind, und niemand bekommt Nachrichten.</p>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && sicherung_fehlt()): ?>
<div class="tipp">
    <p><strong>Es gibt keine aktuelle Sicherung</strong><br>Die automatische Sicherung hat nicht geklappt. Vielleicht ist der Speicherplatz voll.</p>
    <a class="knopf klein zweitrangig" href="/admin/system.php">Ansehen</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && !sicherung_fehlt() && sicherung_erinnern()): ?>
<div class="tipp">
    <p><strong>Zeit für eine Sicherung auf deinem PC</strong><br>Hochgeladene Dateien liegen nur auf dem Server. Lade einmal im Monat eine Sicherung herunter.</p>
    <a class="knopf klein zweitrangig" href="/admin/system.php">Zur Sicherung</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && !($php = php_zustand())['gut']): ?>
<div class="tipp">
    <p><strong>PHP-Version prüfen</strong><br><?= e($php['text']) ?></p>
    <a class="knopf klein zweitrangig" href="/admin/system.php">Ansehen</a>
</div>
<?php endif; ?>
<?php if (ist_admin() && ($gestoert = array_values(array_filter(websites_laden(), website_dringend(...))))): ?>
<div class="tipp">
    <p><strong><?= count($gestoert) === 1 ? e($gestoert[0]['name']) . ' braucht Aufmerksamkeit' : count($gestoert) . ' Websites brauchen Aufmerksamkeit' ?></strong><br><?= count($gestoert) === 1 ? e(reset($gestoert[0]['probleme'])[1]) . '.' : e(implode(', ', array_column(array_slice($gestoert, 0, 5), 'name'))) . (count($gestoert) > 5 ? ' und weitere' : '') ?></p>
    <a class="knopf klein" href="/admin/websites.php">Ansehen</a>
</div>
<?php endif; ?>
<?php if (!hat_bereiche()): ?>
<p>Für dich ist noch kein Bereich freigegeben. <?= leitet_team() ? 'Ein Administrator' : 'Wer dich eingeladen hat,' ?> kann das ändern.</p>
<?php endif; ?>
<?php if (darf('vertraege') && ($kuendigungen = kuendigungen_offen())): ?>
<section class="karte">
    <h2><?= symbol('vertraege') ?>Neue Kündigungen</h2>
<?php vertragsliste(array_map(fn (array $kuendigung): array => vertrag_laden($kuendigung['vertrag']), array_slice($kuendigungen, 0, 5)), true); ?>
    <a class="knopf zweitrangig" href="/admin/vertraege.php">Alle Verträge</a>
</section>
<?php endif; ?>
<?php if (darf('rechnungen')) {
    stripe_meldungen();
    rechnungspost_meldung();
    if ($blockiert = abrechnungen_blockiert()) {
        blockierte_abrechnungen($blockiert);
    }
    if ($ueberfaellig = rechnungen_ueberfaellig()): ?>
<section class="karte">
    <h2>Nicht bezahlt<span class="marker farbe-rot"><?= count($ueberfaellig) ?></span></h2>
<?php rechnungsliste(array_slice($ueberfaellig, 0, 5), true); ?>
    <a class="knopf zweitrangig" href="/admin/rechnungen.php">Alle Rechnungen</a>
</section>
<?php endif;
} ?>
<?php if (darf('kundenbereich') && ($anzahl = count(kundenbereich_offen()))): ?>
<div class="tipp">
    <p><strong>Neues aus dem Kundenbereich</strong><br><?= $anzahl === 1 ? 'In einer Akte' : 'In ' . $anzahl . ' Akten' ?> warten Nachrichten oder neue Kontaktdaten.</p>
    <a class="knopf klein" href="/admin/kundenbereich.php">Ansehen</a>
</div>
<?php endif; ?>
<?php if (darf('vertraege') && ($faellig = vertraege_faellig())): ?>
<section class="karte">
    <h2><?= symbol('vertraege') ?>Verträge, bei denen etwas ansteht</h2>
<?php vertragsliste(array_slice($faellig, 0, 5), true); ?>
    <a class="knopf zweitrangig" href="/admin/vertraege.php"><?= count($faellig) > 5 ? 'Alle ' . count($faellig) . ' ansehen' : 'Alle Verträge' ?></a>
</section>
<?php endif; ?>
<?php if (darf('termine') && ([$fragen, $naechste] = [termine_offen(), termine_naechste(5)]) && ($fragen || $naechste)): ?>
<section class="karte">
    <h2><?= symbol('termine') ?><?= $fragen ? 'Terminanfragen' : 'Nächste Termine' ?></h2>
<?php terminliste(array_slice($fragen ?: $naechste, 0, 5)); ?>
<?php if ($fragen && $naechste): ?>
    <h3>Nächste Termine</h3>
<?php terminliste($naechste); ?>
<?php endif; ?>
    <a class="knopf zweitrangig" href="/admin/termine.php">Kalender öffnen</a>
</section>
<?php endif; ?>
<div class="kacheln">
<?php if (darf('anfragen')): ?>
<section class="karte">
    <h2><?= symbol('anfragen') ?>Anfragen</h2>
    <p class="grosse-zahl"><?= zahl($neu) ?></p>
    <p><?= $neu === 1 ? 'neue Anfrage' : 'neue Anfragen' ?></p>
    <a class="knopf<?= $neu ? '' : ' zweitrangig' ?>" href="/admin/anfragen.php"><?= $neu ? 'Jetzt lesen' : 'Alle Anfragen' ?></a>
</section>
<?php endif; ?>
<?php if (darf('analysen')): ?>
<section class="karte">
    <h2><?= symbol('analysen') ?>Besucher</h2>
    <p class="grosse-zahl"><?= zahl(kennzahl_summe('besucher', ...array_slice(zeitraum_grenzen('30'), 0, 2))) ?></p>
    <p>in den letzten 30 Tagen</p>
    <a class="knopf zweitrangig" href="/admin/analysen.php">Analysen öffnen</a>
</section>
<?php endif; ?>
<?php if (darf('suchmaschinen')): ?>
<section class="karte">
    <h2><?= symbol('suche') ?>Google<span class="marker<?= darf_zu_google() ? ' gut' : '' ?>"><?= $google ?></span></h2>
    <p><?= $google_text ?></p>
<?php if (einstellung('seo_beschreibung') === ''): ?>
    <p>Die allgemeine Beschreibung fehlt noch.</p>
<?php endif; ?>
    <a class="knopf zweitrangig" href="/admin/suchmaschinen.php">SEO öffnen</a>
</section>
<?php endif; ?>
</div>
<?php if (darf('firmendaten')): ?>
<section class="karte">
    <h2><?= symbol('firmendaten') ?>Firmendaten<?= $offen ? '' : '<span class="marker gut">Vollständig</span>' ?></h2>
<?php if ($offen): ?>
    <p><strong><?= $fertig ?> von <?= count($wichtig) ?></strong> wichtigen Angaben sind ausgefüllt.</p>
    <progress value="<?= $fertig ?>" max="<?= count($wichtig) ?>" aria-label="Ausgefüllte Firmendaten"></progress>
    <p class="hilfe">Es fehlen noch: <?= e(implode(', ', array_map(fn (string $schluessel): string => $felder[$schluessel][0], $offen))) ?></p>
    <a class="knopf" href="/admin/firmendaten.php#<?= e(reset($offen)) ?>">Angaben ergänzen</a>
<?php else: ?>
    <p>Alle wichtigen Angaben sind ausgefüllt.</p>
    <a class="knopf zweitrangig" href="/admin/firmendaten.php">Firmendaten öffnen</a>
<?php endif; ?>
</section>
<?php endif; ?>
<?php if (darf('rechtliches')): ?>
<section class="karte">
    <h2><?= symbol('rechtliches') ?>Rechtliches</h2>
    <dl class="zustaende">
<?php foreach (rechtstexte() as $art => $name): ?>
        <div><dt><?= $name ?></dt><dd><?= rechtstext_marker(rechtstext_zustand($art)) ?></dd></div>
<?php endforeach; ?>
<?php if (barrierefreiheit_hinweis()): ?>
        <div><dt>Barrierefreiheit</dt><dd><?= rechtstext_marker('offen') ?></dd></div>
<?php endif; ?>
        <div><dt>Cookies und Dienste</dt><dd><?= rechtstext_marker(dienste_zustand()) ?></dd></div>
    </dl>
    <a class="knopf zweitrangig" href="/admin/rechtliches.php">Rechtliches öffnen</a>
</section>
<?php endif;
admin_fuss();
