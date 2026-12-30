<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/tabelle.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechnungen');

$jahre = abfrage('SELECT DISTINCT jahr FROM rechnungen ORDER BY jahr DESC')->fetchAll(PDO::FETCH_COLUMN);
$jahr = in_array((int) aus_adresse('jahr'), $jahre, true) ? (int) aus_adresse('jahr') : ($jahre[0] ?? (int) date('Y'));
$monat = max(0, min(12, (int) aus_adresse('monat')));
$konten = konten();
$konto = isset($konten[(int) aus_adresse('konto')]) ? (int) aus_adresse('konto') : 0;
$rechnungen = rechnungen_laden($konto ? 'konto = ' . $konto . ' AND datum BETWEEN ? AND ?' : 'datum BETWEEN ? AND ?', $monat ? [sprintf('%d-%02d-01', $jahr, $monat), sprintf('%d-%02d-31', $jahr, $monat)] : [$jahr . '-01-01', $jahr . '-12-31']);

if (aus_adresse('laden') === '1' && $rechnungen) {
    // Für den Steuerberater: eine Tabelle, dazu jede Rechnung als PDF und E-Rechnung.
    anmeldung_verlangen(bereich: 'herunterladen');
    set_time_limit(300);
    $zeilen = [['Nummer', 'Datum', 'Von', 'Bis', 'Empfänger', 'Kundennummer', 'Netto', 'Steuersatz', 'Umsatzsteuer', 'Brutto', 'Gezahlt', 'Letzte Zahlung', 'Stand', 'Konto']];
    $zip = daten_pfad('rechnungen-' . bin2hex(random_bytes(8)) . '.zip');
    register_shutdown_function(function () use ($zip): void {
        if (is_file($zip)) {
            unlink($zip);
        }
    });
    $archiv = new ZipArchive();
    if ($archiv->open($zip, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
        throw new RuntimeException('Die Rechnungen können nicht gepackt werden.');
    }
    foreach (array_reverse($rechnungen) as $rechnung) {
        $r = $rechnung['inhalt'];
        $zeilen[] = [$rechnung['nummer'], tag_text($rechnung['datum']), tag_text($r['von']), tag_text($r['bis']), $r['empfaenger']['name'], (string) $r['empfaenger']['nummer'], betrag_text($r['netto']), $r['satz'] . ' %',
            betrag_text($r['steuer']), betrag_text($r['brutto']), betrag_text($rechnung['gezahlt']),
            tag_text((string) abfrage('SELECT MAX(tag) FROM zahlungen WHERE rechnung = ?', [$rechnung['id']])->fetchColumn()), rechnung_stand($rechnung), $konten[$rechnung['konto']]['name'] ?? ''];
        $archiv->addFromString(rechnung_dateiname($rechnung, 'pdf'), rechnung_pdf($r));
        if ($rechnung['xml'] !== '') {
            $archiv->addFromString(rechnung_dateiname($rechnung, 'xml'), $rechnung['xml']);
        }
    }
    $archiv->addFromString('Rechnungen.xlsx', tabelle_xlsx('Rechnungen', $zeilen));
    if (!$archiv->close()) {
        throw new RuntimeException('Die Rechnungen können nicht gepackt werden.');
    }
    protokollieren('Rechnungen heruntergeladen', 'Anzahl: ' . count($rechnungen));
    session_write_close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="Rechnungen-' . $jahr . ($monat ? sprintf('-%02d', $monat) : '') . '.zip"');
    header('Content-Length: ' . filesize($zip));
    readfile($zip);
    exit;
}

$ueberfaellig = rechnungen_ueberfaellig();
$blockiert = abrechnungen_blockiert();
admin_kopf('Rechnungen');
zahlung_reiter('rechnungen');
stripe_meldungen();
rechnungspost_meldung();
if (!$konten): ?>
<div class="tipp">
    <p><strong>Lege zuerst ein Konto an</strong><br>Dort stehen deine IBAN, Anschrift und Steuernummer für die Rechnungen.</p>
<?php if (leitet_team()): ?>
    <a class="knopf klein" href="/admin/zahlungskonten.php?id=neu">Konto anlegen</a>
<?php endif; ?>
</div>
<?php endif;
if ($blockiert) {
    blockierte_abrechnungen($blockiert);
}
if ($ueberfaellig): ?>
<section class="karte">
    <h2>Nicht bezahlt<span class="marker farbe-rot"><?= count($ueberfaellig) ?></span></h2>
<?php rechnungsliste($ueberfaellig, true); ?>
</section>
<?php endif; ?>
<?php if ($jahre): ?>
<form method="get" class="suchleiste">
    <select name="jahr" aria-label="Jahr">
<?php foreach ($jahre as $wahl): ?>
        <option<?= $wahl === $jahr ? ' selected' : '' ?>><?= $wahl ?></option>
<?php endforeach; ?>
    </select>
    <select name="monat" aria-label="Monat">
        <option value="0">Ganzes Jahr</option>
<?php foreach (['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'] as $i => $name): ?>
        <option value="<?= $i + 1 ?>"<?= $i + 1 === $monat ? ' selected' : '' ?>><?= $name ?></option>
<?php endforeach; ?>
    </select>
<?php if (count($konten) > 1): ?>
    <select name="konto" aria-label="Konto">
        <option value="0">Alle Konten</option>
<?php foreach ($konten as $nummer => $wahl): ?>
        <option value="<?= $nummer ?>"<?= $nummer === $konto ? ' selected' : '' ?>><?= e($wahl['name']) ?></option>
<?php endforeach; ?>
    </select>
<?php endif; ?>
    <button class="knopf zweitrangig">Anzeigen</button>
<?php if ($rechnungen && darf('herunterladen')): ?>
    <button class="knopf zweitrangig" name="laden" value="1">Herunterladen</button>
<?php endif; ?>
</form>
<?php if ($rechnungen): ?>
<p class="hilfe">Zusammen <?= euro(array_sum(array_column($rechnungen, 'summe'))) ?>, davon offen <?= euro(array_sum(array_map(fn (array $r): int => max(0, rechnung_offen($r)), $rechnungen))) ?>.</p>
<?php rechnungsliste($rechnungen, true); ?>
<?php else: ?>
<p>In diesem Zeitraum gibt es keine Rechnungen.</p>
<?php endif; ?>
<?php else: ?>
<div class="leer">
    <?= symbol('vertraege') ?>
    <h2>Noch keine Rechnungen</h2>
    <p>Rechnungen entstehen von selbst aus Verträgen. Öffne dafür einen Vertrag und schalte dort die Abrechnung ein.</p>
</div>
<?php endif;
admin_fuss();
