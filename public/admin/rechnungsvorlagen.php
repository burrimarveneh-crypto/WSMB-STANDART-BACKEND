<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechnungen', leitung: true);

// Liste der Vorlagen. Mit id wird eine geändert, mit id=neu entsteht eine.
$vorlagen = rechnungsvorlagen();
$konten = array_column(konten(), null, 'name');
$namen = array_column($konten, 'name', 'id');
$id = aus_adresse('id');
$vorlage = $vorlagen[(int) $id] ?? null;
if ($id !== '' && (!$konten || ($id !== 'neu' && !$vorlage))) {
    weiterleiten('/admin/rechnungsvorlagen.php');
}
if ($vorlage && aus_adresse('ansehen') === '1') {
    anmeldung_verlangen(bereich: 'herunterladen');
    $pdf = rechnung_pdf(rechnung_beispiel($vorlage));
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="Musterrechnung.pdf"');
    header('Cache-Control: private, no-store');
    exit($pdf);
}
$felder = [
    'name' => ['Name der Vorlage', 'text', 'pflicht' => true, 'max' => 60, 'hilfe' => 'Nur für dich, zum Beispiel „Wartung“.'],
    'konto' => ['Konto', 'auswahl', 'optionen' => array_keys($konten), 'pflicht' => true, 'hilfe' => 'Daraus kommen IBAN, Name, Anschrift und Steuernummer. Im Vertrag lässt sich trotzdem ein anderes wählen.'],
    'frist' => ['Zu zahlen bis', 'auswahl', 'optionen' => array_keys(RECHNUNG_FRISTEN), 'pflicht' => true, 'hilfe' => 'Gerechnet ab dem Datum der Rechnung. Wird abgebucht, gilt die Frist unter „Abbuchen“.'],
    'einleitung' => ['Text am Anfang', 'mehrzeilig', 'max' => 500, 'hilfe' => 'Steht über den Beträgen, zum Beispiel „Vielen Dank für Ihr Vertrauen.“'],
    'schluss' => ['Text am Ende', 'mehrzeilig', 'max' => 500, 'hilfe' => 'Steht unter den Angaben zur Zahlung.'],
];
$werte = $vorlage ? ['konto' => $namen[$vorlage['konto']]] + $vorlage : ['konto' => count($konten) === 1 ? array_key_first($konten) : '', 'frist' => einstellung('rechnung_frist')];
$fehler = [];

if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    foreach ($vorlagen as $nummer => $andere) {
        if ($nummer !== ($vorlage['id'] ?? 0) && $andere['name'] === $werte['name']) {
            $fehler['name'] = 'Diesen Namen gibt es schon.';
        }
    }
    if ($werte['name'] === OHNE_VORLAGE) {
        $fehler['name'] = 'Bitte einen anderen Namen wählen.';
    }
    if (!$fehler) {
        $neu = [$werte['name'], $konten[$werte['konto']]['id'], $werte['frist'], $werte['einleitung'], $werte['schluss']];
        if ($vorlage) {
            abfrage('UPDATE rechnungsvorlagen SET name = ?, konto = ?, frist = ?, einleitung = ?, schluss = ? WHERE id = ?', [...$neu, $vorlage['id']]);
        } else {
            abfrage('INSERT INTO rechnungsvorlagen (name, konto, frist, einleitung, schluss) VALUES (?, ?, ?, ?, ?)', $neu);
        }
        protokollieren($vorlage ? 'Rechnungsvorlage geändert' : 'Rechnungsvorlage angelegt', $werte['name']);
        hinweis_setzen('Die Vorlage ist gespeichert.' . ($vorlage ? einzuege_anpassen() : ''));
        weiterleiten('/admin/rechnungsvorlagen.php');
    }
} elseif ($vorlage && eingabe('aktion') === 'loeschen') {
    rechnungsvorlage_loeschen($vorlage['id']);
    protokollieren('Rechnungsvorlage gelöscht', $vorlage['name']);
    hinweis_setzen('Die Vorlage ist gelöscht.');
    weiterleiten('/admin/rechnungsvorlagen.php');
}

if ($id === ''):
    admin_kopf('Rechnungsvorlagen', aktion: $konten ? '<a class="knopf" href="/admin/rechnungsvorlagen.php?id=neu">' . symbol('plus') . 'Vorlage anlegen</a>' : '');
    zahlung_reiter('rechnungsvorlagen');
    if (!$vorlagen): ?>
<div class="leer">
    <?= symbol('vertraege') ?>
    <h2>Noch keine Vorlagen</h2>
    <p>In einer Vorlage legst du Konto, Zahlungsfrist und Texte für Rechnungen fest. Bei jedem Vertrag wählst du dann die passende aus.<?= $konten ? '' : ' Lege dafür zuerst ein Konto an.' ?></p>
<?php if (!$konten): ?>
    <a class="knopf" href="/admin/zahlungskonten.php?id=neu">Konto anlegen</a>
<?php endif; ?>
</div>
<?php else: ?>
<p>Änderungen gelten ab der nächsten Rechnung, auch für Verträge, die die Vorlage schon benutzen.</p>
<ul class="liste">
<?php foreach ($vorlagen as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/rechnungsvorlagen.php?id=<?= $nummer ?>">
        <span class="zeilensymbol"><?= symbol('vertraege') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= e($namen[$eintrag['konto']]) ?>, Frist: <?= e($eintrag['frist']) ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
else:
    admin_kopf($vorlage ? 'Vorlage ändern' : 'Vorlage anlegen', zurueck: ['/admin/rechnungsvorlagen.php', 'Zurück zu allen Vorlagen'],
        aktion: $vorlage && darf('herunterladen') ? '<a class="knopf zweitrangig" href="/admin/rechnungsvorlagen.php?id=' . $vorlage['id'] . '&amp;ansehen=1" target="_blank" rel="noopener">' . symbol('ansehen') . 'Muster ansehen</a>' : '');
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" class="karte" novalidate>
    <h2>Rechnungsvorlage</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php if ($vorlage): ?>
<details class="karte">
    <summary>Vorlage löschen</summary>
    <p>Verträge mit dieser Vorlage behalten ihr Konto. Für sie gilt danach die Zahlungsfrist aus den Einstellungen.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
endif;
admin_fuss();
