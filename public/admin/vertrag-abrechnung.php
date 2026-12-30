<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'vertraege');
anmeldung_verlangen(bereich: 'rechnungen');

$vertrag = vertrag_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/vertraege.php');
$id = $vertrag['id'];
$zurueck = '/admin/vertrag.php?id=' . $id;
if (!$vertrag['betrag'] || $vertrag['rhythmus'] === '') {
    hinweis_setzen('Trage zuerst Betrag und Zahlung ein.');
    weiterleiten('/admin/vertrag-bearbeiten.php?id=' . $id);
}
$konten = array_column(konten(), null, 'name');
$vorlagen = array_column(rechnungsvorlagen(), null, 'name');
$kleine = array_filter($konten, fn (array $konto): bool => $konto['umsatzsteuer'] === UMSATZSTEUER_KLEIN);
$klein = $kleine && count($kleine) === count($konten);
$kurz = in_array($vertrag['rhythmus'], ['Täglich', 'Wöchentlich'], true);
$brutto = 'Der Betrag enthält die Umsatzsteuer';
$netto = 'Die Umsatzsteuer kommt dazu';
$felder = [
    'an' => ['Rechnungen automatisch schreiben', 'schalter', 'hilfe' => 'Sie entstehen von selbst und gehen per E-Mail an den Kunden.'],
    'ab' => [$vertrag['rhythmus'] === 'Einmalig' ? 'Rechnung am' : 'Berechnen ab', 'datum', 'pflicht' => true, 'hilfe' => $vertrag['rhythmus'] === 'Einmalig' ? null : 'Der erste Tag, der noch nicht berechnet ist. Von hier aus zählen alle Zeiträume.'],
];
if ($vorlagen) {
    $felder['vorlage'] = ['Rechnungsvorlage', 'auswahl', 'optionen' => [OHNE_VORLAGE, ...array_keys($vorlagen)], 'pflicht' => true, 'hilfe' => 'Bestimmt Zahlungsfrist und Texte der Rechnung.'];
}
if ($konten) {
    $felder['konto'] = ['Konto', 'auswahl', 'optionen' => [...($vorlagen ? [KONTO_WIE_VORLAGE] : []), ...array_keys($konten)], 'pflicht' => true, 'hilfe' => 'Hierhin zahlt der Kunde. Auch Name, Anschrift und Steuernummer auf der Rechnung kommen daraus.'];
}
if (!$klein) {
    $felder += [
        'steuer' => ['Umsatzsteuer', 'auswahl', 'optionen' => array_keys(STEUERSAETZE), 'pflicht' => true, 'hilfe' => $kleine ? 'Gilt nicht bei Konten für Kleinunternehmer.' : null],
        'preisart' => ['Betrag im Vertrag', 'auswahl', 'optionen' => [$brutto, $netto], 'pflicht' => true, 'hilfe' => 'Bei Privatpersonen muss der genannte Preis die Umsatzsteuer enthalten.'],
        'steuergrund' => ['Grund der Steuerbefreiung', 'text', 'max' => 200, 'hilfe' => 'Nur bei „Steuerfrei“. Steht auf der Rechnung, zum Beispiel „Steuerfrei nach § 4 Nr. 21 UStG“.'],
    ];
}
if ($vertrag['rhythmus'] !== 'Einmalig') {
    $felder['wann'] = ['Wann entsteht die Rechnung?', 'auswahl', 'pflicht' => true, 'optionen' => $kurz ? ['Jedes Mal im Voraus', 'Jedes Mal im Nachhinein', 'Gesammelt einmal im Monat'] : ['Im Voraus', 'Im Nachhinein']];
}
if (stripe_benutzt()) {
    $felder['einzug'] = ['Automatisch abbuchen', 'schalter', 'hilfe' => 'Der Kunde bekommt eine E-Mail und richtet die Zahlung einmal im Kundenbereich ein. Bis dahin überweist er.'];
}
$felder['text'] = ['Text auf der Rechnung', 'text', 'max' => 200, 'hilfe' => 'Beschreibe die Leistung. Ohne Angabe steht dort „' . $vertrag['titel'] . '“.'];

$wann = $felder['wann']['optionen'] ?? [];
$werte = [
    'an' => (string) ($vertrag['rechnung_an'] ?: (int) ($vertrag['rechnung_naechste'] === '')),
    'ab' => $vertrag['rechnung_naechste'] ?: max($vertrag['beginn'], date('Y-m-d')),
    'vorlage' => vertrag_vorlage($vertrag)['name'] ?? OHNE_VORLAGE,
    'konto' => match (true) {
        $vertrag['konto'] !== null => konto_laden($vertrag['konto'])['name'],
        $vertrag['vorlage'] !== null => KONTO_WIE_VORLAGE,
        count($konten) === 1 => array_key_first($konten),
        default => '',
    },
    'steuer' => array_search($vertrag['steuer'], STEUERSAETZE, true),
    'preisart' => $vertrag['netto'] ? $netto : $brutto,
    'steuergrund' => $vertrag['steuergrund'],
    'wann' => $vertrag['rechnung_monatlich'] || ($kurz && $vertrag['rechnung_naechste'] === '') ? ($wann[2] ?? $wann[0] ?? '') : ($wann[$vertrag['rechnung_voraus'] ? 0 : 1] ?? ''),
    'einzug' => (string) $vertrag['einzug_an'],
    'text' => $vertrag['rechnung_text'],
];
$fehler = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    if ($werte['an'] !== '1') {
        abfrage('UPDATE vertraege SET rechnung_an = 0 WHERE id = ?', [$id]);
        akte_protokollieren('Abrechnung ausgeschaltet', $vertrag['kunde']);
        hinweis_setzen('Für diesen Vertrag entstehen keine Rechnungen mehr.');
        weiterleiten($zurueck);
    }
    // Tage, die schon auf einer gültigen Rechnung stehen, werden nie ein zweites Mal berechnet.
    $berechnet = (string) abfrage('SELECT MAX(bis) FROM rechnungen WHERE vertrag = ? AND storno_zu IS NULL AND id NOT IN (SELECT storno_zu FROM rechnungen WHERE storno_zu IS NOT NULL)', [$id])->fetchColumn();
    if (!isset($fehler['ab']) && $werte['ab'] !== $vertrag['rechnung_naechste']) {
        $fehler += array_filter(['ab' => match (true) {
            $werte['ab'] < $vertrag['beginn'] => 'Der Vertrag beginnt erst am ' . tag_text($vertrag['beginn']) . '.',
            $berechnet !== '' && $vertrag['rhythmus'] === 'Einmalig' => 'Dieser Vertrag ist schon berechnet.',
            $berechnet !== '' && $werte['ab'] <= $berechnet => 'Bis zum ' . tag_text($berechnet) . ' ist schon alles berechnet.',
            $werte['ab'] < tage_weiter(date('Y-m-d'), -31) => 'Mehr als 31 Tage zurück geht nicht.',
            $werte['ab'] > '2100-01-01' => 'Bitte ein früheres Datum eingeben.',
            default => null,
        }]);
    }
    $vorlage = $vorlagen[$werte['vorlage'] ?? ''] ?? null;
    $konto = $konten[$werte['konto'] ?? '']['id'] ?? null;
    if (!isset($fehler['konto']) && ($werte['konto'] ?? '') === KONTO_WIE_VORLAGE && !$vorlage) {
        $fehler['konto'] = 'Ohne Vorlage bitte ein Konto auswählen.';
    }
    if (!isset($fehler['konto']) && ($werte['einzug'] ?? '') === '1' && !stripe_verbunden($konto ?? $vorlage['konto'] ?? null)) {
        $fehler['konto'] = 'Mit diesem Konto ist das Abbuchen noch nicht eingerichtet.';
    }
    if (!$klein && !isset($fehler['steuergrund']) && ($werte['steuer'] ?? '') === 'Steuerfrei' && $werte['steuergrund'] === '') {
        $fehler['steuergrund'] = 'Bitte den Grund nennen. Er muss auf der Rechnung stehen.';
    }
    if (!$fehler) {
        $neu = [
            'rechnung_an' => 1,
            'rechnung_anker' => $werte['ab'] === $vertrag['rechnung_naechste'] ? $vertrag['rechnung_anker'] : $werte['ab'],
            'rechnung_naechste' => $werte['ab'],
            'rechnung_voraus' => (int) (($werte['wann'] ?? '') === ($wann[0] ?? '')),
            'rechnung_monatlich' => (int) (isset($wann[2]) && $werte['wann'] === $wann[2]),
            'rechnung_text' => $werte['text'],
            'konto' => $konto,
            'vorlage' => $vorlage['id'] ?? null,
            'einzug_an' => (int) ($werte['einzug'] ?? $vertrag['einzug_an']),
        ] + ($klein ? [] : ['steuer' => STEUERSAETZE[$werte['steuer']], 'netto' => (int) ($werte['preisart'] === $netto), 'steuergrund' => $werte['steuer'] === 'Steuerfrei' ? $werte['steuergrund'] : '']);
        abfrage('UPDATE vertraege SET ' . implode(' = ?, ', array_keys($neu)) . ' = ? WHERE id = ?', [...array_values($neu), $id]);
        akte_protokollieren('Abrechnung geändert', $vertrag['kunde']);
        $ankuendigen = $neu['einzug_an'] && !$vertrag['einzug_an'];
        hinweis_setzen('Die Abrechnung ist gespeichert.' . einzuege_anpassen() . ($ankuendigen ? ' ' . einzug_ankuendigen(vertrag_laden($id)) : ''));
        weiterleiten($zurueck . '#abrechnung');
    }
}

admin_kopf('Abrechnung', zurueck: [$zurueck, 'Zurück zum Vertrag']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
<?php if (!$konten): ?>
    <div class="tipp">
        <p><strong>Es gibt noch kein Konto</strong><br>Ohne Konto entsteht keine Rechnung. Lege es unter „Zahlung“ an und wähle es danach hier aus.</p>
<?php if (leitet_team()): ?>
        <a class="knopf klein" href="/admin/zahlungskonten.php?id=neu">Konto anlegen</a>
<?php endif; ?>
    </div>
<?php endif; ?>
    <fieldset class="karte"><legend><?= e($vertrag['titel']) ?></legend>
        <p><strong><?= euro($vertrag['betrag']) ?> <?= mb_strtolower($vertrag['rhythmus']) ?></strong>. Betrag und Rhythmus änderst du <a href="/admin/vertrag-bearbeiten.php?id=<?= $id ?>">im Vertrag</a>.</p>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
<?php if ($klein): ?>
        <p class="hilfe">Auf der Rechnung steht: <?= KLEINUNTERNEHMER_HINWEIS ?></p>
<?php endif; ?>
    </fieldset>
    <div class="speichern"><button class="knopf">Speichern</button></div>
</form>
<?php admin_fuss();
