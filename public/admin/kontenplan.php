<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

// Liste aller Konten. Mit id wird eins geändert, mit id=neu entsteht eins.
$konten = buchkonten($firma['id']);
$id = aus_adresse('id');
$konto = $konten[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$konto) {
    weiterleiten('/admin/kontenplan.php');
}
$fehler = [];
$problem = null;
$werte = $konto ?? ['nummer' => '', 'name' => '', 'art' => 'aufwand', 'kategorie' => 'Sonstige Ausgaben', 'rolle' => '', 'steuer' => '', 'fremdnummer' => '', 'feld' => '', 'automatik' => '', 'aktiv' => 1];

if ($id !== '' && eingabe('aktion') === 'speichern') {
    // Art und Kategorie stehen in einem Feld, damit beide immer zusammenpassen.
    [$art, $kategorie] = explode('|', eingabe('einordnung') . '|');
    [$neue, $fehler] = buchkonto_pruefen($firma['id'], ['art' => $art, 'kategorie' => $kategorie] + $_POST, $konto);
    $aktiv = !$konto || eingabe('aktiv') === '1';
    if (!$fehler) {
        buchkonto_speichern($firma['id'], $konto, $neue, $aktiv);
        hinweis_setzen('Das Konto ist gespeichert.');
        weiterleiten('/admin/kontenplan.php#konto-' . $neue['nummer']);
    }
    $werte = ['aktiv' => (int) $aktiv] + $neue + $werte;
} elseif (eingabe('aktion') === 'einlesen') {
    anmeldung_verlangen(bereich: 'hochladen');
    $datei = $_FILES['liste'] ?? null;
    $gut = is_array($datei) && ($datei['error'] ?? null) === UPLOAD_ERR_OK && is_uploaded_file($datei['tmp_name']);
    $problem = match (true) {
        !$gut || dateiendung($datei['name']) !== 'csv' => 'Bitte wähle eine CSV-Datei aus. In Excel geht das mit „Speichern unter“ und dem Dateityp CSV.',
        $datei['size'] > IMPORT_MAX_BYTES => 'Die Datei ist zu groß. Erlaubt ist höchstens 1 MB.',
        !datei_inhalt_passt($datei['tmp_name'], 'text') => 'Das ist keine CSV-Datei.',
        default => null,
    };
    $anzahl = $schon = 0;
    if ($problem === null) {
        $meldung = null;
        $problem = buch_versuchen(function () use ($firma, $datei, &$anzahl, &$schon, &$meldung): void {
            [$anzahl, $schon, $meldung] = kontenplan_einlesen($firma['id'], (string) file_get_contents($datei['tmp_name']));
        }) ?? $meldung;
    }
    if ($problem === null) {
        hinweis_setzen(($anzahl === 1 ? 'Ein Konto ist' : $anzahl . ' Konten sind') . ' neu dabei.' . ($schon ? ' ' . $schon . ' Nummern gab es schon, sie bleiben unverändert.' : ''));
        weiterleiten('/admin/kontenplan.php');
    }
}

if ($id === ''):
    admin_kopf('Kontenplan', zurueck: ['/admin/bucheinrichtung.php', 'Zurück zur Einrichtung'], aktion: '<a class="knopf" href="/admin/kontenplan.php?id=neu">' . symbol('plus') . 'Konto anlegen</a>');
    fehlermeldung($problem);
    $gruppen = [];
    foreach ($konten as $nummer => $eintrag) {
        $gruppen[$eintrag['art']][$nummer] = $eintrag;
    }
    foreach (array_intersect_key(BUCHKONTO_ARTEN, $gruppen) as $art => [$name]): ?>
<h2><?= e($name) ?></h2>
<ul class="liste">
<?php foreach ($gruppen[$art] as $nummer => $eintrag): ?>
    <li id="konto-<?= e($eintrag['nummer']) ?>"><a class="zeile" href="/admin/kontenplan.php?id=<?= $nummer ?>">
        <span class="haupt"><strong><?= e($eintrag['nummer'] . ' ' . $eintrag['name']) ?></strong><span class="hilfe"><?= e($eintrag['kategorie'] . ($eintrag['fremdnummer'] === '' ? '' : ', beim Steuerbüro ' . $eintrag['fremdnummer'])) ?></span></span>
        <span class="neben"><?= $eintrag['aktiv'] ? e($eintrag['steuer']) : '<span class="marker">Abgeschaltet</span>' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endforeach; ?>
<?php if (darf('hochladen')): ?>
<details class="karte"<?= $problem !== null || !$konten ? ' open' : '' ?>>
    <summary>Kontenplan einlesen</summary>
    <p>Du bekommst ihn zum Beispiel von deinem Steuerbüro. Es muss eine CSV-Datei sein, in der ersten Zeile stehen die Überschriften Nummer, Name und Art. Freiwillig sind Kategorie, Steuer und „Nummer beim Steuerbüro“.</p>
    <p class="hilfe">Als Art gehen Aktiv, Passiv, Aufwand, Ertrag, Steuer und Verrechnung. Nummern, die es schon gibt, bleiben unverändert. Steht etwas Falsches darin, wird nichts eingelesen.</p>
    <form method="post" enctype="multipart/form-data">
        <?= buch_felder($firma) ?>
        <div class="feld"><label for="liste">CSV-Datei</label><input type="file" id="liste" name="liste" accept=".csv" required></div>
        <button class="knopf" name="aktion" value="einlesen">Einlesen</button>
    </form>
</details>
<?php endif;
else:
    $benutzt = $konto && buchkonto_benutzt($konto['id']);
    admin_kopf($konto ? 'Konto ändern' : 'Konto anlegen', zurueck: ['/admin/kontenplan.php', 'Zurück zum Kontenplan']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend><?= $konto ? e($konto['nummer'] . ' ' . $konto['name']) : 'Neues Konto' ?></legend>
<?php if ($benutzt): ?>
        <p class="hilfe">Mit diesem Konto wurde schon gebucht. Nummer, Art und Verwendung stehen deshalb fest. Der Name in alten Buchungen ändert sich nicht.</p>
<?php endif; ?>
        <div class="nebeneinander">
<?php formularfeld('nummer', 'Nummer', $werte['nummer'], ['pflicht' => true, 'fehler' => $fehler['nummer'] ?? null]);
    formularfeld('name', 'Name', $werte['name'], ['pflicht' => true, 'fehler' => $fehler['name'] ?? null]); ?>
        </div>
        <div class="feld"><label for="einordnung">Art und Kategorie</label>
            <select id="einordnung" name="einordnung">
<?php foreach (BUCHKONTO_ARTEN as $art => [$name, , $kategorien]): ?>
                <optgroup label="<?= e($name) ?>">
<?php foreach ($kategorien as $kategorie): ?>
                    <option value="<?= e($art . '|' . $kategorie) ?>"<?= $werte['art'] === $art && $werte['kategorie'] === $kategorie ? ' selected' : '' ?>><?= e($kategorie) ?></option>
<?php endforeach; ?>
                </optgroup>
<?php endforeach; ?>
            </select>
<?php if ($text = $fehler['art'] ?? $fehler['kategorie'] ?? null): ?>
            <p class="feldfehler"><?= e($text) ?></p>
<?php endif; ?>
        </div>
        <div class="nebeneinander">
        <div class="feld"><label for="rolle">Verwendung beim einfachen Buchen</label>
            <select id="rolle" name="rolle">
<?php foreach (BUCHKONTO_ROLLEN as $rolle => $name): ?>
                <option value="<?= $rolle ?>"<?= $werte['rolle'] === $rolle ? ' selected' : '' ?>><?= e($name) ?></option>
<?php endforeach; ?>
            </select>
<?php if (isset($fehler['rolle'])): ?>
            <p class="feldfehler"><?= e($fehler['rolle']) ?></p>
<?php endif; ?>
        </div>
        <div class="feld"><label for="steuer">Steuerschlüssel vorschlagen</label>
            <select id="steuer" name="steuer">
                <option value="">Keinen</option>
<?php foreach (array_column(steuerschluessel($firma['id']), 'name', 'kennung') as $kennung => $name): ?>
                <option value="<?= e((string) $kennung) ?>"<?= $werte['steuer'] === (string) $kennung ? ' selected' : '' ?>><?= e($name . ' (' . $kennung . ')') ?></option>
<?php endforeach; ?>
            </select></div>
        </div>
        <div class="feld"><label for="feld">Zeile in EÜR oder Abschluss</label>
            <select id="feld" name="feld" aria-describedby="feld-hilfe">
                <option value="">Von selbst</option>
<?php foreach ([['ertrag', '', 'Einnahmen'], ['aufwand', '', 'Ausgaben'], ['aktiv', 'anlage', 'Größere Anschaffungen'], ['aktiv', '', 'Anderes Vermögen'], ['passiv', '', 'Schulden und Kapital'], ['steuer', '', 'Steuerkonten'], ['verrechnung', '', 'Verrechnung']] as [$art, $rolle, $name]): ?>
                <optgroup label="<?= $name ?>">
<?php foreach (kontofelder($art, $rolle) as $feld => $text): ?>
                    <option value="<?= $feld ?>"<?= $werte['feld'] === (string) $feld && $werte['art'] === $art ? ' selected' : '' ?>><?= e($text) ?></option>
<?php endforeach; ?>
                </optgroup>
<?php endforeach; ?>
            </select>
            <p class="hilfe" id="feld-hilfe">„Von selbst“ passt bei den meisten Konten. Ausgaben kommen dann zu „Übrige Ausgaben“.</p>
<?php if (isset($fehler['feld'])): ?>
            <p class="feldfehler"><?= e($fehler['feld']) ?></p>
<?php endif; ?>
        </div>
        <div class="nebeneinander">
<?php formularfeld('fremdnummer', 'Nummer beim Steuerbüro', $werte['fremdnummer'], ['fehler' => $fehler['fremdnummer'] ?? null, 'hilfe' => 'Nur für die Übergabe. Zum Beispiel die Nummer in SKR03 oder SKR04.']); ?>
        <div class="feld"><label for="automatik">Automatik bei DATEV</label>
            <select id="automatik" name="automatik" aria-describedby="automatik-hilfe">
                <option value="">Keine</option>
<?php foreach (array_column(steuerschluessel($firma['id']), 'name', 'kennung') as $kennung => $name): ?>
                <option value="<?= e((string) $kennung) ?>"<?= $werte['automatik'] === (string) $kennung ? ' selected' : '' ?>><?= e($name . ' (' . $kennung . ')') ?></option>
<?php endforeach; ?>
                <option value="ja"<?= $werte['automatik'] === 'ja' ? ' selected' : '' ?>>Andere Automatik</option>
            </select><p class="hilfe" id="automatik-hilfe">Nur wenn dein Steuerbüro sagt, dass dieses Konto die Steuer selbst rechnet.</p></div>
        </div>
<?php
    if ($konto) {
        schalter('aktiv', 'Konto ist eingeschaltet', (bool) $werte['aktiv'], 'Abgeschaltete Konten bleiben in allen Auswertungen, lassen sich aber nicht mehr neu benutzen.');
    } ?>
    </fieldset>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern">Speichern</button></div>
</form>
<?php endif;
admin_fuss();
