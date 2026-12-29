<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

// Liste der Terminarten. Mit id wird eine geändert, mit id=neu entsteht eine.
$arten = terminarten();
$alle = kalender_alle();
$id = aus_adresse('id');
$art = $arten[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$art) {
    weiterleiten('/admin/terminarten.php');
}
$felder = terminart_felder();
// Eine neue bekommt eine Farbe, die noch keine andere hat.
$werte = $art ? terminart_formularwerte($art) : ['farbe' => array_values(array_diff(TERMIN_FARBEN, array_column($arten, 'farbe')))[0] ?? 'Blau'];
$gewaehlt = $art['kalender'] ?? array_keys($alle);
$fehler = [];

if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $auswahl = is_array($_POST['kalender'] ?? null) ? $_POST['kalender'] : [];
    $gewaehlt = count($alle) === 1 ? array_keys($alle) : array_values(array_filter(array_keys($alle), fn (int $nummer): bool => in_array((string) $nummer, $auswahl, true)));
    if (!$gewaehlt) {
        $fehler['kalender'] = 'Bitte mindestens einen Kalender auswählen.';
    }
    foreach ($arten as $andere) {
        if ($andere['id'] !== ($art['id'] ?? 0) && mb_strtolower($andere['name']) === mb_strtolower($werte['name'])) {
            $fehler['name'] = 'Eine Terminart mit diesem Namen gibt es schon.';
        }
    }
    if (!$fehler) {
        terminart_speichern($art['id'] ?? null, $werte, $gewaehlt);
        protokollieren($art ? 'Terminart geändert' : 'Terminart angelegt', $werte['name']);
        hinweis_setzen('Die Terminart ist gespeichert.');
        weiterleiten('/admin/terminarten.php');
    }
} elseif ($art && eingabe('aktion') === 'loeschen') {
    abfrage('DELETE FROM terminarten WHERE id = ?', [$art['id']]);
    protokollieren('Terminart gelöscht', $art['name']);
    hinweis_setzen('Die Terminart ist gelöscht.');
    weiterleiten('/admin/terminarten.php');
}

if ($id === ''):
    admin_kopf('Terminarten', aktion: '<a class="knopf" href="/admin/terminarten.php?id=neu">' . symbol('plus') . 'Terminart anlegen</a>');
    termin_reiter('terminarten');
    if (terminseite() === null): ?>
<div class="tipp"><p><strong>Auf der Website ist noch keine Buchung eingebaut</strong><br>Im Backend kannst du Termine trotzdem eintragen. Damit Besucher selbst anfragen können, muss die Buchung ins Design der Website.</p></div>
<?php elseif (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Der E-Mail-Versand fehlt noch</strong><br>Ohne ihn bekommen Besucher keine Bestätigung.<?= ist_admin() ? '' : ' Einrichten kann ihn ein Administrator.' ?></p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
<?php endif; ?>
</div>
<?php endif;
    if (!$arten): ?>
<div class="leer">
    <?= symbol('termine') ?>
    <h2>Noch keine Terminarten</h2>
    <p>Lege fest, welche Termine es gibt, zum Beispiel „Beratung am Telefon, 30 Minuten“.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($arten as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/terminarten.php?id=<?= $nummer ?>">
        <span class="zeilensymbol <?= farbklasse($eintrag['farbe']) ?>"><?= symbol('termine') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= e(dauer_text($eintrag['dauer']) . ', ' . $eintrag['ort']) ?></span></span>
        <span class="neben"><span class="marker<?= $eintrag['online'] ? ' gut' : '' ?>"><?= $eintrag['online'] ? 'Auf der Website' : 'Nur im Backend' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
else:
    admin_kopf($art ? 'Terminart ändern' : 'Terminart anlegen', zurueck: ['/admin/terminarten.php', 'Zurück zu allen Terminarten']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="speichern">
<?php foreach (['Terminart' => ['name', 'dauer', 'ort', 'ort_angabe'], 'Buchung' => ['takt', 'pause', 'vorlauf', 'voraus']] as $name => $gruppe): ?>
    <fieldset class="karte"><legend><?= $name ?></legend>
        <div class="nebeneinander">
<?php felder_ausgeben(array_intersect_key($felder, array_flip($gruppe)), $werte, $fehler); ?>
        </div>
<?php if ($name === 'Terminart') {
    felder_ausgeben(['beschreibung' => $felder['beschreibung']], $werte, $fehler); ?>
        <div class="feld" role="radiogroup" aria-label="Farbe im Kalender"><span class="beschriftung">Farbe im Kalender</span>
            <div class="farbwahl">
<?php foreach (TERMIN_FARBEN as $farbe): ?>
                <label class="<?= farbklasse($farbe) ?>"><input type="radio" name="farbe" value="<?= $farbe ?>"<?= ($werte['farbe'] ?? '') === $farbe ? ' checked' : '' ?>><?= $farbe ?></label>
<?php endforeach; ?>
            </div>
            <p class="hilfe">Noch nicht bestätigte Anfragen sind immer rot.</p>
<?php if (isset($fehler['farbe'])): ?>
            <p class="feldfehler"><?= e($fehler['farbe']) ?></p>
<?php endif; ?>
        </div>
<?php
} else {
    if (count($alle) > 1): ?>
        <div class="feld" role="group" aria-label="Kalender"><span class="beschriftung">In welchen Kalendern?</span>
<?php foreach ($alle as $nummer => $kalender): ?>
            <label class="haken"><input type="checkbox" name="kalender[]" value="<?= $nummer ?>"<?= in_array($nummer, $gewaehlt, true) ? ' checked' : '' ?>> <?= e($kalender['name']) ?></label>
<?php endforeach; ?>
            <p class="hilfe">Bei mehreren kann der Besucher auswählen und sieht dabei die Namen der Kalender.</p>
<?php if (isset($fehler['kalender'])): ?>
            <p class="feldfehler"><?= e($fehler['kalender']) ?></p>
<?php endif; ?>
        </div>
<?php endif;
    felder_ausgeben(['online' => $felder['online']], $werte, $fehler);
} ?>
    </fieldset>
<?php endforeach; ?>
    <div class="speichern"><button class="knopf">Speichern</button></div>
</form>
<?php if ($art): ?>
<details class="karte">
    <summary>Terminart löschen</summary>
    <p>Eingetragene Termine bleiben bestehen.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
endif;
admin_fuss();
