<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten(leitung: true);

// Regeln für Wiederkehrendes. Mit id eine Regel, mit id=neu eine neue, mit umsatz ausgefüllt nach diesem Umsatz.
$regeln = bankregeln($firma['id']);
$konten = buchkonten($firma['id'], true);
$alle_konten = buchkonten($firma['id']);
if (aus_adresse('id') === '') {
    admin_kopf('Regeln', zurueck: ['/admin/bank.php', 'Zurück zur Bank'], aktion: '<a class="knopf" href="/admin/bankregeln.php?id=neu">' . symbol('plus') . 'Regel anlegen</a>'); ?>
<p>Eine Regel erkennt Wiederkehrendes wie Miete oder Kontogebühren und schlägt die Buchung vor.</p>
<?php if (!$regeln): ?>
<div class="leer">
    <?= symbol('einstellungen') ?>
    <h2>Noch keine Regeln</h2>
    <p>Am einfachsten klickst du bei einem Umsatz auf „Regel anlegen“.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($regeln as $regel): ?>
    <li><a class="zeile" href="/admin/bankregeln.php?id=<?= $regel['id'] ?>">
        <span class="haupt"><strong><?= e($regel['text']) ?></strong><span class="hilfe">Wenn „<?= e($regel['enthaelt']) ?>“ vorkommt<?= $regel['betrag'] === null ? '' : ' und es ' . betrag_text($regel['betrag']) . ' € sind' ?></span></span>
        <span class="neben"><?= e($alle_konten[$regel['konto']]['name']) ?><?= $alle_konten[$regel['konto']]['aktiv'] ? '' : '<span class="marker farbe-rot">Konto abgeschaltet</span>' ?></span><?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
    admin_fuss();
    exit;
}

$regel = aus_adresse('id') === 'neu' ? null : ($regeln[(int) aus_adresse('id')] ?? weiterleiten('/admin/bankregeln.php'));
$umsatz = $regel ? null : umsatz_laden($firma['id'], (int) aus_adresse('umsatz'));
$zurueck = $umsatz ? '/admin/bankumsatz.php?id=' . $umsatz['id'] : '/admin/bankregeln.php';
$bankkonten = bankkonten($firma['id']);
$arten = array_intersect_key(BUCHUNGSARTEN, ['ausgabe' => 1, 'einnahme' => 1, 'umbuchung' => 1]);
$wunsch = isset($arten[aus_adresse('art')]) ? aus_adresse('art') : null;
$werte = $regel ?? ['bankkonto' => null, 'enthaelt' => $umsatz ? mb_substr($umsatz['name'] ?: $umsatz['zweck'], 0, 80) : '', 'betrag' => null, 'art' => ($umsatz['betrag'] ?? -1) > 0 ? 'einnahme' : 'ausgabe', 'konto' => 0, 'steuer' => '', 'text' => $umsatz ? mb_substr($umsatz['name'], 0, 100) : ''];
$werte['art'] = $wunsch ?? $werte['art'];
$betrag = $werte['betrag'] === null ? '' : betrag_text($werte['betrag']);
$felder = [
    'enthaelt' => ['Text, an dem du den Umsatz erkennst', 'text', 'pflicht' => true, 'max' => 80, 'hilfe' => 'Ein Teil von Name, IBAN oder Verwendungszweck. Groß und klein ist egal.'],
    'text' => ['Text der Buchung', 'text', 'pflicht' => true, 'max' => 180],
];
$fehler = [];
if (eingabe('aktion') === 'speichern') {
    [$neu, $fehler] = felder_pruefen($felder, $_POST);
    if (!isset($fehler['enthaelt']) && strlen(bank_vergleichstext($neu['enthaelt'])) < 3) {
        $fehler['enthaelt'] = 'Bitte mindestens drei Buchstaben oder Ziffern eingeben.';
    }
    $betrag = eingabe('betrag');
    $neu['betrag'] = $betrag === '' ? null : buchbetrag($betrag);
    if ($betrag !== '' && !$neu['betrag']) {
        $fehler['betrag'] = 'Bitte einen Betrag wie 119,00 eingeben.';
    }
    $neu['art'] = $werte['art'];
    $neu['bankkonto'] = isset($bankkonten[(int) eingabe('bankkonto')]) ? (int) eingabe('bankkonto') : null;
    $neu['konto'] = (int) eingabe('konto');
    if (!isset(bankregel_konten($konten, $neu['art'])[$neu['konto']])) {
        $fehler['konto'] = 'Bitte ein Konto auswählen.';
    }
    $neu['steuer'] = $neu['art'] !== 'umbuchung' && in_array(eingabe('steuer'), ['-', ...array_column(steuerschluessel($firma['id']), 'kennung')], true) ? eingabe('steuer') : '';
    $werte = $neu;
    if (!$fehler) {
        bankregel_speichern($firma['id'], $regel, $neu);
        hinweis_setzen('Die Regel ist gespeichert.');
        weiterleiten($zurueck);
    }
} elseif (eingabe('aktion') === 'loeschen' && $regel) {
    bankregel_speichern($firma['id'], $regel, null);
    hinweis_setzen('Die Regel ist gelöscht. Buchungen bleiben.');
    weiterleiten('/admin/bankregeln.php');
}
$kennungen = array_column(array_filter(steuerschluessel($firma['id']), fn (array $s): bool => STEUERARTEN[$s['art']][2] === ($werte['art'] === 'ausgabe')), 'name', 'kennung');
admin_kopf($regel ? 'Regel ändern' : 'Regel anlegen', zurueck: [$zurueck, 'Zurück']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<nav class="zeitraum" aria-label="Art der Buchung">
<?php foreach ($arten as $wahl => $name): ?>
    <a href="/admin/bankregeln.php?<?= e(http_build_query(array_filter(['id' => $regel['id'] ?? 'neu', 'umsatz' => $umsatz['id'] ?? null, 'art' => $wahl]))) ?>"<?= $wahl === $werte['art'] ? ' aria-current="true"' : '' ?>><?= $name ?></a>
<?php endforeach; ?>
</nav>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>Woran erkennst du ihn?</legend>
<?php felder_ausgeben(['enthaelt' => $felder['enthaelt']], $werte, $fehler); ?>
        <div class="nebeneinander">
<?php formularfeld('betrag', 'Nur bei diesem Betrag in Euro', $betrag, ['fehler' => $fehler['betrag'] ?? null, 'hilfe' => 'Leer lassen, wenn er sich ändert']); ?>
        <div class="feld"><label for="bankkonto">Bankkonto</label><select id="bankkonto" name="bankkonto"><option value="">Alle</option>
<?php foreach ($bankkonten as $id => $bankkonto): ?>
            <option value="<?= $id ?>"<?= $id === $werte['bankkonto'] ? ' selected' : '' ?>><?= e($bankkonto['name']) ?></option>
<?php endforeach; ?>
        </select></div>
        </div>
    </fieldset>
    <fieldset class="karte"><legend>Wie wird gebucht?</legend>
<?php felder_ausgeben(['text' => $felder['text']], $werte, $fehler); ?>
        <div class="nebeneinander">
<?php kontowahl('konto', ['ausgabe' => 'Art der Ausgabe', 'einnahme' => 'Art der Einnahme', 'umbuchung' => 'Anderes Konto'][$werte['art']], bankregel_konten($konten, $werte['art']), $werte['konto'], $fehler['konto'] ?? null, $werte['art'] === 'umbuchung' ? 'Wohin das Geld geht oder woher es kommt' : '');
if ($werte['art'] !== 'umbuchung'): ?>
        <div class="feld"><label for="steuer">Steuer</label><select id="steuer" name="steuer"><option value="">Wie beim Konto</option><option value="-"<?= $werte['steuer'] === '-' ? ' selected' : '' ?>>Ohne Steuerschlüssel</option>
<?php foreach ($kennungen as $kennung => $name): ?>
            <option value="<?= e((string) $kennung) ?>"<?= (string) $kennung === $werte['steuer'] ? ' selected' : '' ?>><?= e($name . ' (' . $kennung . ')') ?></option>
<?php endforeach; ?>
        </select></div>
<?php endif; ?>
        </div>
    </fieldset>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="speichern">Speichern</button>
<?php if ($regel): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="loeschen"><?= symbol('loeschen') ?>Löschen</button>
<?php endif; ?>
    </div>
</form>
<?php admin_fuss();
