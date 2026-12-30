<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechnungen', leitung: true);

// Liste der Konten. Mit id wird eins geändert, mit id=neu entsteht eins.
$konten = konten();
$id = aus_adresse('id');
$konto = $konten[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$konto) {
    weiterleiten('/admin/zahlungskonten.php');
}
$gruppen = konto_felder();
$felder = array_merge(...array_values($gruppen));
// Ein neues Konto beginnt mit den Firmendaten, alles lässt sich ändern.
$werte = $konto ?? ['name' => $konten ? '' : 'Geschäftskonto', 'inhaber' => einstellung('firmenname'), 'ustid' => einstellung('ust_id')]
    + array_intersect_key(alle_einstellungen(), array_flip(['strasse', 'plz', 'ort', 'telefon', 'email']));
$fehler = [];
$problem = null;

if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    foreach ($konten as $nummer => $anderes) {
        if ($nummer !== ($konto['id'] ?? 0) && $anderes['name'] === $werte['name'] || $werte['name'] === KONTO_WIE_VORLAGE) {
            $fehler['name'] = 'Diesen Namen gibt es schon.';
        }
    }
    if ($werte['steuernummer'] === '' && $werte['ustid'] === '') {
        $fehler['steuernummer'] ??= 'Bitte Steuernummer oder Umsatzsteuer-ID eintragen.';
    }
    if (!$fehler) {
        $spalten = array_keys($werte);
        if ($konto) {
            abfrage('UPDATE konten SET ' . implode(' = ?, ', $spalten) . ' = ? WHERE id = ?', [...array_values($werte), $konto['id']]);
        } else {
            abfrage('INSERT INTO konten (' . implode(', ', $spalten) . ') VALUES (' . implode(', ', array_fill(0, count($spalten), '?')) . ')', array_values($werte));
        }
        $geaendert = $konto ? array_keys(array_diff_assoc($werte, array_intersect_key($konto, $werte))) : [];
        // Eine geänderte IBAN soll auffallen. Die Nummer selbst gehört nicht ins Protokoll.
        protokollieren($konto ? 'Konto für Zahlungen geändert' : 'Konto für Zahlungen angelegt', $werte['name'] . ($geaendert ? ': ' . implode(', ', array_map(fn (string $feld): string => $felder[$feld][0], $geaendert)) : ''));
        hinweis_setzen('Das Konto ist gespeichert.' . ($konto ? ' Es gilt so ab der nächsten Rechnung.' : ''));
        weiterleiten('/admin/zahlungskonten.php');
    }
} elseif ($konto && eingabe('aktion') === 'loeschen') {
    if ($benutzt = konto_benutzt($konto['id'])) {
        $problem = 'Dieses Konto wird noch benutzt, und zwar in ' . implode(' und ', $benutzt) . '. Ändere das zuerst.';
    } else {
        abfrage('DELETE FROM konten WHERE id = ?', [$konto['id']]);
        protokollieren('Konto für Zahlungen gelöscht', $konto['name']);
        hinweis_setzen('Das Konto ist gelöscht. Ausgestellte Rechnungen bleiben unverändert.');
        weiterleiten('/admin/zahlungskonten.php');
    }
}

if ($id === ''):
    admin_kopf('Konten', aktion: '<a class="knopf" href="/admin/zahlungskonten.php?id=neu">' . symbol('plus') . 'Konto anlegen</a>');
    zahlung_reiter('zahlungskonten');
    if (!$konten): ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2>Noch keine Konten</h2>
    <p>Ein Konto enthält deine IBAN und alles, was dazu auf der Rechnung steht: Name, Anschrift und Steuernummer. Du kannst mehrere anlegen und bei jedem Vertrag das passende auswählen.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($konten as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/zahlungskonten.php?id=<?= $nummer ?>">
        <span class="zeilensymbol"><?= symbol('zahlung') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= e($eintrag['inhaber'] . ', ' . $eintrag['strasse'] . ', ' . $eintrag['plz'] . ' ' . $eintrag['ort']) ?></span><span class="hilfe"><?= e(iban_text($eintrag['iban'])) ?></span></span>
<?php if (konto_fehlt($eintrag)): ?>
        <span class="neben"><span class="marker farbe-rot">Angaben fehlen</span></span>
<?php elseif (stripe_verbunden($nummer)): ?>
        <span class="neben"><span class="marker<?= stripe_test($nummer) ? '' : ' gut' ?>"><?= stripe_test($nummer) ? 'Testmodus' : 'Mit Abbuchen' ?></span></span>
<?php endif; ?>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
else:
    admin_kopf($konto ? 'Konto ändern' : 'Konto anlegen', zurueck: ['/admin/zahlungskonten.php', 'Zurück zu allen Konten']);
    fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null)); ?>
<form method="post" novalidate>
    <?= csrf_feld() ?>
<?php foreach ($gruppen as $gruppe => $gruppenfelder): ?>
    <fieldset class="karte"><legend><?= e($gruppe) ?></legend>
<?php felder_ausgeben($gruppenfelder, $werte, $fehler); ?>
    </fieldset>
<?php endforeach; ?>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern">Speichern</button></div>
</form>
<?php if ($konto): ?>
<section class="karte">
    <h2>Automatisch abbuchen<span class="marker<?= stripe_verbunden($konto['id']) && !stripe_test($konto['id']) ? ' gut' : '' ?>"><?= stripe_verbunden($konto['id']) ? (stripe_test($konto['id']) ? 'Testmodus' : 'An') : 'Aus' ?></span></h2>
    <p>Beträge für dieses Konto von selbst abbuchen lassen.</p>
    <a class="knopf zweitrangig" href="/admin/zahlungen.php?konto=<?= $konto['id'] ?>"><?= stripe_verbunden($konto['id']) ? 'Ansehen' : 'Einrichten' ?></a>
</section>
<details class="karte">
    <summary>Konto löschen</summary>
    <p>Ausgestellte Rechnungen bleiben unverändert.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
endif;
admin_fuss();
