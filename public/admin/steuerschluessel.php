<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

// Liste der Steuerschlüssel. Mit id wird einer geändert, mit id=neu entsteht einer.
$alle = steuerschluessel($firma['id']);
$id = aus_adresse('id');
$schluessel = $alle[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$schluessel) {
    weiterleiten('/admin/steuerschluessel.php');
}
$fehler = [];
$werte = $schluessel ? ['satz' => rtrim(satz_text($schluessel['satz']), ' %')] + $schluessel : ['kennung' => '', 'name' => '', 'art' => 'vorsteuer', 'satz' => '', 'vorsteuerkonto' => 0, 'umsatzsteuerkonto' => 0, 'feld' => '', 'datev' => '', 'ab' => date('Y-01-01'), 'bis' => ''];
if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$neue, $fehler] = steuerschluessel_pruefen($firma['id'], $_POST, $schluessel);
    if (!$fehler) {
        steuerschluessel_speichern($firma['id'], $schluessel, $neue);
        hinweis_setzen('Der Steuerschlüssel ist gespeichert.');
        weiterleiten('/admin/steuerschluessel.php');
    }
    $werte = ['satz' => eingabe('satz'), 'vorsteuerkonto' => (int) eingabe('vorsteuerkonto'), 'umsatzsteuerkonto' => (int) eingabe('umsatzsteuerkonto')] + $neue;
}

if ($id === ''):
    admin_kopf('Steuerschlüssel', zurueck: ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung'], aktion: '<a class="knopf" href="/admin/steuerschluessel.php?id=neu">' . symbol('plus') . 'Schlüssel anlegen</a>'); ?>
<p>Ein Steuerschlüssel legt fest, wie viel Steuer in einem Betrag steckt und auf welches Konto sie kommt. Ändert sich ein Steuersatz, trägst du beim alten Schlüssel ein, bis wann er gilt, und legst einen neuen an.</p>
<?php foreach ([true => 'Einkauf', false => 'Verkauf'] as $einkauf => $name):
    $gruppe = array_filter($alle, fn (array $s): bool => STEUERARTEN[$s['art']][2] === (bool) $einkauf);
    if (!$gruppe) {
        continue;
    } ?>
<h2><?= $name ?></h2>
<ul class="liste">
<?php foreach ($gruppe as $nummer => $s): ?>
    <li><a class="zeile" href="/admin/steuerschluessel.php?id=<?= $nummer ?>">
        <span class="haupt"><strong><?= e($s['kennung'] . ' ' . $s['name']) ?></strong><span class="hilfe"><?= e(STEUERARTEN[$s['art']][0]) ?>, gilt ab <?= tag_text($s['ab']) ?><?= $s['bis'] === '' ? '' : ' bis ' . tag_text($s['bis']) ?></span></span>
        <span class="neben"><?= satz_text($s['satz']) ?><?= $s['feld'] === '' && $s['art'] !== 'ohne' ? '<span class="marker farbe-rot">Zeile fehlt</span>' : '' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endforeach;
else:
    $steuerkonten = fn (string $kategorie): array => array_filter(buchkonten($firma['id'], true), fn (array $konto): bool => $konto['kategorie'] === $kategorie);
    admin_kopf($schluessel ? 'Steuerschlüssel ändern' : 'Steuerschlüssel anlegen', zurueck: ['/admin/steuerschluessel.php', 'Zurück zu allen Steuerschlüsseln']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend><?= $schluessel ? e($schluessel['kennung'] . ' ' . $schluessel['name']) : 'Neuer Steuerschlüssel' ?></legend>
<?php if ($schluessel && steuerschluessel_benutzt($schluessel['id'])): ?>
        <p class="hilfe">Mit diesem Schlüssel wurde schon gebucht. Ändern lassen sich nur noch der Name, die Zeile im Formular, der Schlüssel bei DATEV und bis wann er gilt. Eine andere Zeile gilt auch für alte Buchungen.</p>
<?php endif; ?>
        <div class="nebeneinander">
<?php formularfeld('kennung', 'Kürzel', $werte['kennung'], ['pflicht' => true, 'fehler' => $fehler['kennung'] ?? null, 'hilfe' => 'Zum Beispiel V19']);
    formularfeld('name', 'Name', $werte['name'], ['pflicht' => true, 'fehler' => $fehler['name'] ?? null]); ?>
        </div>
        <fieldset class="auswahl"><legend>Art</legend>
<?php foreach (STEUERARTEN as $art => [$name, $text]): ?>
            <label><input type="radio" name="art" value="<?= $art ?>"<?= $werte['art'] === $art ? ' checked' : '' ?>><span><strong><?= e($name) ?></strong><br><span class="hilfe"><?= e($text) ?></span></span></label>
<?php endforeach; ?>
<?php if (isset($fehler['art'])): ?>
            <p class="feldfehler"><?= e($fehler['art']) ?></p>
<?php endif; ?>
        </fieldset>
        <div class="feld"><label for="feld">Zeile in der Umsatzsteuer-Voranmeldung</label>
            <select id="feld" name="feld">
                <option value="">Noch nicht festgelegt</option>
<?php foreach (USTFELDER as $feld => [, $name]): ?>
                <option value="<?= $feld ?>"<?= $werte['feld'] === (string) $feld ? ' selected' : '' ?>><?= e($name . ' (' . $feld . ')') ?></option>
<?php endforeach; ?>
            </select>
<?php if (isset($fehler['feld'])): ?>
            <p class="feldfehler"><?= e($fehler['feld']) ?></p>
<?php endif; ?>
        </div>
        <div class="nebeneinander">
<?php formularfeld('satz', 'Steuersatz in Prozent', $werte['satz'], ['fehler' => $fehler['satz'] ?? null, 'hilfe' => 'Bei „ohne“ leer lassen']);
    kontowahl('vorsteuerkonto', 'Konto für die Vorsteuer', $steuerkonten('Vorsteuer'), (int) $werte['vorsteuerkonto'], $fehler['vorsteuerkonto'] ?? null, 'Nur beim Einkauf mit Steuer');
    kontowahl('umsatzsteuerkonto', 'Konto für die Umsatzsteuer', $steuerkonten('Umsatzsteuer'), (int) $werte['umsatzsteuerkonto'], $fehler['umsatzsteuerkonto'] ?? null, 'Beim Verkauf, bei Waren aus der EU und wenn der Empfänger die Steuer schuldet');
    felder_ausgeben(['ab' => ['Gilt ab', 'datum', 'pflicht' => true], 'bis' => ['Gilt bis', 'datum', 'hilfe' => 'Leer lassen, solange er gilt']], $werte, $fehler); ?>
        </div>
<?php formularfeld('datev', 'Schlüssel bei DATEV', $werte['datev'], ['fehler' => $fehler['datev'] ?? null, 'hilfe' => 'Nur für die Übergabe. Den Schlüssel nennt dein Steuerbüro, 0 heißt: keiner nötig.']); ?>
    </fieldset>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern">Speichern</button></div>
</form>
<?php endif;
admin_fuss();
