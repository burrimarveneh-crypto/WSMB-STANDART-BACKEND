<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Liste. Mit id ein Lieferant, mit id=neu ein neuer.
const LIEFERANTEN_PRO_SEITE = 50;
if (aus_adresse('id') === '') {
    $suche = mb_strtolower(mb_substr(trim(aus_adresse('suche')), 0, 100));
    $liste = array_filter(lieferanten($firma['id']), fn (array $l): bool => $suche === '' || str_contains(mb_strtolower($l['name'] . ' ' . $l['ustid'] . ' ' . $l['anschrift']), $suche));
    $seite = max(1, (int) aus_adresse('seite'));
    $konten = buchkonten($firma['id']);
    admin_kopf('Lieferanten', zurueck: ['/admin/offen.php?art=verbindlichkeit', 'Zurück zu den offenen Rechnungen'], aktion: '<a class="knopf" href="/admin/lieferanten.php?id=neu">' . symbol('plus') . 'Anlegen</a>'); ?>
<form method="get" class="suchleiste">
    <input type="search" name="suche" value="<?= e($suche) ?>" placeholder="Name, Ort oder USt-IdNr." aria-label="Suchen">
    <button class="knopf zweitrangig">Suchen</button>
</form>
<?php if (!$liste): ?>
<div class="leer">
    <?= symbol('kunden') ?>
    <h2>Keine Lieferanten</h2>
    <p>Buchst du eine Ausgabe mit einem neuen Namen, entsteht der Lieferant von selbst.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach (array_slice($liste, ($seite - 1) * LIEFERANTEN_PRO_SEITE, LIEFERANTEN_PRO_SEITE) as $lieferant): ?>
    <li><a class="zeile" href="/admin/lieferanten.php?id=<?= $lieferant['id'] ?>">
        <span class="haupt"><strong><?= e($lieferant['name']) ?></strong><span class="hilfe"><?= e($lieferant['anschrift']) ?></span></span>
        <span class="neben"><?= e($konten[$lieferant['konto']]['name'] ?? '') ?></span><?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php blaettern('/admin/lieferanten.php', array_filter(['suche' => $suche]), $seite, (int) ceil(count($liste) / LIEFERANTEN_PRO_SEITE));
    endif;
    admin_fuss();
    exit;
}

$lieferant = aus_adresse('id') === 'neu' ? null : (lieferant_laden($firma['id'], (int) aus_adresse('id')) ?? weiterleiten('/admin/lieferanten.php'));
$felder = [
    'name' => ['Name', 'text', 'pflicht' => true, 'max' => 100],
    'anschrift' => ['Anschrift', 'text', 'max' => 200],
    'ustid' => ['USt-IdNr.', 'text', 'muster' => ['/^[A-Za-z]{2}[A-Za-z0-9+* ]{2,16}$/D', 'Bitte in der Form DE123456789 eingeben.'], 'hilfe' => 'Daran und an der IBAN erkennt das Backend E-Rechnungen wieder.'],
    'iban' => ['IBAN', 'iban', 'max' => 42],
    'frist' => ['Zahlungsfrist in Tagen', 'text', 'pflicht' => true, 'muster' => ['/^\d{1,3}$/D', 'Bitte eine Zahl wie 14 eingeben.'], 'hilfe' => 'Gilt, wenn du beim Buchen kein Datum einträgst.'],
];
$werte = $lieferant ?? ['name' => '', 'anschrift' => '', 'ustid' => '', 'iban' => '', 'frist' => POSTEN_FRIST, 'konto' => 0, 'steuer' => ''];
$werte['iban'] = iban_text($werte['iban']);
$fehler = [];
$konten = konten_fuer(buchkonten($firma['id'], true), 'ausgabe');
$kennungen = array_column(array_filter(steuerschluessel($firma['id']), fn (array $s): bool => STEUERARTEN[$s['art']][2]), 'name', 'kennung');
if (eingabe('aktion') === 'speichern') {
    [$neu, $fehler] = felder_pruefen($felder, $_POST);
    $neu['konto'] = isset($konten[(int) eingabe('konto')]) ? (int) eingabe('konto') : null;
    $neu['steuer'] = isset($kennungen[eingabe('steuer')]) ? eingabe('steuer') : '';
    $werte = $neu;
    foreach (['ustid', 'iban'] as $feld) {
        $neu[$feld] = strtoupper(str_replace(' ', '', $neu[$feld]));
    }
    if (!isset($fehler['name']) && ($gleich = lieferant_finden($firma['id'], $neu['name'])) && $gleich['id'] !== ($lieferant['id'] ?? 0)) {
        $fehler['name'] = 'Diesen Lieferanten gibt es schon.';
    }
    if (!$fehler) {
        lieferant_speichern($firma['id'], $lieferant, ['frist' => (int) $neu['frist']] + $neu);
        hinweis_setzen('Der Lieferant ist gespeichert.');
        weiterleiten('/admin/lieferanten.php');
    }
} elseif (eingabe('aktion') === 'loeschen' && $lieferant) {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
    lieferant_loeschen($firma['id'], $lieferant);
    hinweis_setzen('Der Lieferant ist gelöscht. Seine Buchungen bleiben.');
    weiterleiten('/admin/lieferanten.php');
}
admin_kopf($lieferant ? 'Lieferant ändern' : 'Lieferant anlegen', zurueck: ['/admin/lieferanten.php', 'Zurück zu den Lieferanten']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>Lieferant</legend>
        <div class="nebeneinander">
<?php felder_ausgeben($felder, array_map(strval(...), array_diff_key($werte, ['konto' => 1])), $fehler); ?>
        </div>
    </fieldset>
    <fieldset class="karte"><legend>Vorschlag beim Buchen</legend>
        <div class="nebeneinander">
<?php kontowahl('konto', 'Art der Ausgabe', $konten, (int) $werte['konto']); ?>
        <div class="feld"><label for="steuer">Steuer</label><select id="steuer" name="steuer"><option value="">Wie beim Konto</option>
<?php foreach ($kennungen as $kennung => $name): ?>
            <option value="<?= e((string) $kennung) ?>"<?= (string) $kennung === $werte['steuer'] ? ' selected' : '' ?>><?= e($name . ' (' . $kennung . ')') ?></option>
<?php endforeach; ?>
        </select></div>
        </div>
    </fieldset>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="speichern">Speichern</button>
<?php if ($lieferant && leitet_team()): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="loeschen"><?= symbol('loeschen') ?>Löschen</button>
<?php endif; ?>
    </div>
</form>
<?php admin_fuss();
