<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

// Kalender mit ihren buchbaren Zeiten, z. B. einer pro Mitarbeiter. Mit id wird einer geändert, mit id=neu entsteht einer.
$alle = kalender_alle();
$id = aus_adresse('id');
$kalender = $alle[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$kalender) {
    weiterleiten('/admin/terminzeiten.php');
}
$namensfeld = ['Name', 'text', 'pflicht' => true, 'max' => 60, 'hilfe' => 'Zum Beispiel der Name eines Mitarbeiters. Gibt es mehrere Kalender, sehen ihn auch Besucher bei der Auswahl.'];
$name = $kalender['name'] ?? '';
$zeiten = $kalender['zeiten'] ?? array_fill(1, 5, [['09:00', '17:00']]);
$eingaben = array_map(fn (array $fenster): array => array_merge(...$fenster), $zeiten);
$fehler = [];
$namensfehler = null;
$ziel = '/admin/terminzeiten.php?id=' . ($kalender['id'] ?? 'neu');

if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$name, $namensfehler] = feld_pruefen($namensfeld, eingabe('name'));
    [$zeiten, $fehler] = kalenderzeiten_pruefen($_POST['zeiten'] ?? null);
    foreach (TERMIN_TAGE as $tag => $wochentag) {
        $eingaben[$tag] = array_map(fn (int $i): string => is_string($_POST['zeiten'][$tag][$i] ?? null) ? mb_scrub($_POST['zeiten'][$tag][$i]) : '', range(0, 3));
    }
    foreach ($alle as $anderer) {
        if ($anderer['id'] !== ($kalender['id'] ?? 0) && mb_strtolower($anderer['name']) === mb_strtolower($name)) {
            $namensfehler = 'Einen Kalender mit diesem Namen gibt es schon.';
        }
    }
    if ($namensfehler === null && !$fehler) {
        zeile_speichern('kalender', $kalender['id'] ?? null, ['name' => $name, 'zeiten' => json_encode((object) $zeiten, JSON_THROW_ON_ERROR)]);
        protokollieren($kalender ? 'Buchbare Zeiten geändert' : 'Kalender angelegt', $name);
        hinweis_setzen('Der Kalender ist gespeichert.' . ($kalender ? '' : ' Wähle ihn jetzt noch bei den passenden Terminarten aus.'));
        weiterleiten('/admin/terminzeiten.php');
    }
} elseif ($kalender && in_array(eingabe('aktion'), ['abo-an', 'abo-aus'], true)) {
    $an = eingabe('aktion') === 'abo-an';
    abfrage('UPDATE kalender SET abo = ? WHERE id = ?', [$an ? bin2hex(random_bytes(20)) : '', $kalender['id']]);
    protokollieren($an ? 'Kalender-Abo eingeschaltet' : 'Kalender-Abo abgeschaltet', $kalender['name']);
    hinweis_setzen($an ? 'Der neue Link ist da.' . ($kalender['abo'] === '' ? '' : ' Der alte funktioniert nicht mehr.') : 'Das Abo ist abgeschaltet. Der alte Link funktioniert nicht mehr.');
    weiterleiten($ziel . '#abo');
} elseif ($kalender && eingabe('aktion') === 'loeschen') {
    $kommende = abfrage("SELECT COUNT(*) FROM termine WHERE kalender = ? AND ende > ? AND status IN ('anfrage', 'bestaetigt')", [$kalender['id'], time()])->fetchColumn();
    if (count($alle) < 2 || $kommende) {
        hinweis_setzen($kommende ? 'Nicht gelöscht. In diesem Kalender stehen noch Termine.' : 'Nicht gelöscht. Einen Kalender braucht es immer.');
        weiterleiten($ziel);
    }
    transaktion(db(), function () use ($kalender): void {
        // Gesperrte Zeiten gehören zum Kalender. Ohne ihn würden sie sonst für alle gelten.
        abfrage("DELETE FROM termine WHERE kalender = ? AND status = 'gesperrt'", [$kalender['id']]);
        abfrage('DELETE FROM kalender WHERE id = ?', [$kalender['id']]);
    });
    protokollieren('Kalender gelöscht', $kalender['name']);
    hinweis_setzen('Der Kalender ist gelöscht.');
    weiterleiten('/admin/terminzeiten.php');
}

if ($id === ''):
    admin_kopf('Buchbare Zeiten', aktion: '<a class="knopf" href="/admin/terminzeiten.php?id=neu">' . symbol('plus') . 'Kalender anlegen</a>');
    termin_reiter('terminzeiten'); ?>
<p>Ein Kalender reicht, wenn nur eine Person Termine hat. Lege weitere an, wenn mehrere gleichzeitig Termine haben können.</p>
<ul class="liste">
<?php foreach ($alle as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/terminzeiten.php?id=<?= $nummer ?>">
        <span class="zeilensymbol"><?= symbol('termine') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= $eintrag['zeiten'] ? e(implode(', ', array_map(fn (int $tag): string => mb_substr(TERMIN_TAGE[$tag], 0, 2) . ' ' . implode(' und ', array_map(fn (array $f): string => $f[0] . '–' . $f[1], $eintrag['zeiten'][$tag])), array_keys($eintrag['zeiten'])))) : 'Nichts buchbar' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php else:
    admin_kopf($kalender ? $kalender['name'] : 'Kalender anlegen', zurueck: ['/admin/terminzeiten.php', 'Zurück zu allen Kalendern']);
    fehlermeldung($fehler || $namensfehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" class="karte" novalidate>
    <h2>Name und Zeiten</h2>
    <?= csrf_feld() ?>
<?php formularfeld('name', $namensfeld[0], $name, ['pflicht' => true, 'hilfe' => $namensfeld['hilfe'], 'fehler' => $namensfehler]); ?>
    <p>Wann sind Termine möglich? Für eine Pause trägst du zwei Zeiten ein. Leere Tage sind nicht buchbar.</p>
<?php foreach (TERMIN_TAGE as $tag => $wochentag): ?>
    <div class="tageszeiten" role="group" aria-label="<?= $wochentag ?>">
        <strong><?= $wochentag ?></strong>
<?php foreach ([0, 2] as $i): ?>
        <span class="vonbis">
            <input type="time" name="zeiten[<?= $tag ?>][<?= $i ?>]" value="<?= e($eingaben[$tag][$i] ?? '') ?>" aria-label="<?= $wochentag ?>, <?= $i ? 'zweite' : 'erste' ?> Zeit von"<?= isset($fehler[$tag]) ? ' aria-invalid="true"' : '' ?>>
            bis
            <input type="time" name="zeiten[<?= $tag ?>][<?= $i + 1 ?>]" value="<?= e($eingaben[$tag][$i + 1] ?? '') ?>" aria-label="<?= $wochentag ?>, <?= $i ? 'zweite' : 'erste' ?> Zeit bis"<?= isset($fehler[$tag]) ? ' aria-invalid="true"' : '' ?>>
        </span>
<?php endforeach; ?>
<?php if (isset($fehler[$tag])): ?>
        <p class="feldfehler"><?= e($fehler[$tag]) ?></p>
<?php endif; ?>
    </div>
<?php endforeach; ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php if ($kalender): ?>
<section class="karte" id="abo">
    <h2>Im Handykalender ansehen</h2>
<?php if ($kalender['abo'] === ''): ?>
    <p>Mit einem geheimen Link zeigt dein Handy oder Outlook diese Termine an. Ändern lassen sie sich dort nicht, und neue erscheinen oft erst nach Stunden.</p>
<?php else: ?>
    <p>Füge diesen Link in deiner Kalender-App als Kalenderabo hinzu. <strong>Wer ihn hat, sieht alle Termine mit Namen.</strong> Gib ihn nicht weiter.</p>
    <p class="schluessel umbrechen"><?= e(basis_adresse() . '/kalender/' . $kalender['abo']) ?></p>
    <p class="hilfe">Der Anbieter deiner Kalender-App bekommt die Termine dann ebenfalls, zum Beispiel Google oder Apple.</p>
<?php endif; ?>
    <form method="post" class="knopfreihe" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="abo-an"><?= $kalender['abo'] === '' ? 'Link erstellen' : 'Neuen Link erstellen' ?></button>
<?php if ($kalender['abo'] !== ''): ?>
        <button class="knopf zweitrangig weg" name="aktion" value="abo-aus">Abschalten</button>
<?php endif; ?>
    </form>
</section>
<?php if (count($alle) > 1): ?>
<details class="karte">
    <summary>Kalender löschen</summary>
    <p>Geht erst, wenn keine kommenden Termine mehr darin stehen. Gesperrte Zeiten verschwinden mit.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
endif;
endif;
admin_fuss();
