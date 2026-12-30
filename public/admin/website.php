<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(nur_admin: true);

$id = (int) (is_string($_GET['id'] ?? null) ? $_GET['id'] : 0);
$website = $id ? website_laden($id) : null;
if ($id && !$website) {
    hinweis_setzen('Diese Website gibt es hier nicht mehr.');
    weiterleiten('/admin/websites.php');
}
$fehler = null;
$name = $website['name'] ?? '';

if ($website && eingabe('aktion') === 'entfernen') {
    abfrage('DELETE FROM websites WHERE id = ?', [$id]);
    protokollieren('Website nicht mehr überwacht', $website['adresse']);
    hinweis_setzen('Die Website steht nicht mehr in der Liste. An ihr selbst hat sich nichts geändert.');
    weiterleiten('/admin/websites.php');
} elseif (eingabe('aktion') === 'speichern') {
    $name = mb_substr(trim((string) preg_replace('/\s+/u', ' ', eingabe('name'))), 0, 80);
    $eingefuegt = trim(eingabe('code'));
    $code = $eingefuegt === '' && $website ? ['adresse' => $website['adresse'], 'code' => $website['code']] : website_code_lesen($eingefuegt);
    $fehler = match (true) {
        $code === null => 'Dieser Code ist nicht vollständig. Kopiere ihn noch einmal ganz, von https bis zum Ende.',
        $code['adresse'] === basis_adresse() => 'Das ist dieses Backend selbst. Wie es ihm geht, steht unter „System“.',
        (bool) abfrage('SELECT 1 FROM websites WHERE adresse = ? AND id <> ?', [$code['adresse'], $id])->fetchColumn() => 'Diese Website steht schon in der Liste.',
        default => null,
    };
    if ($fehler === null) {
        $name = $name !== '' ? $name : substr($code['adresse'], strpos($code['adresse'], '//') + 2);
        if ($website) {
            abfrage('UPDATE websites SET name = ?, adresse = ?, code = ? WHERE id = ?', [$name, $code['adresse'], $code['code'], $id]);
        } else {
            abfrage('INSERT INTO websites (name, adresse, code, angelegt_am) VALUES (?, ?, ?, ?)', [$name, $code['adresse'], $code['code'], time()]);
            $id = (int) db()->lastInsertId();
        }
        protokollieren($website ? 'Überwachte Website geändert' : 'Website wird überwacht', $code['adresse']);
        website_pruefen(website_laden($id));
        hinweis_setzen($website ? 'Die Änderungen sind gespeichert.' : 'Die Website ist hinzugefügt.');
        weiterleiten('/admin/website.php?id=' . $id);
    }
} elseif ($website && eingabe('aktion') === 'pruefen') {
    website_pruefen($website);
    weiterleiten('/admin/website.php?id=' . $id);
}

admin_kopf($website['name'] ?? 'Website hinzufügen', zurueck: ['/admin/websites.php', 'Zurück zu allen Websites'],
    aktion: $website ? '<a class="knopf" href="' . e($website['adresse']) . '/admin/" target="_blank" rel="noopener">Backend öffnen' . symbol('extern') . '</a>' : '');
fehlermeldung($fehler);
if ($website):
    $probleme = website_probleme($website);
    $daten = $website['stand']['daten'] ?? null; ?>
<section class="karte">
    <h2>Zustand<?= $probleme ? '' : '<span class="marker gut">In Ordnung</span>' ?></h2>
<?php if ($probleme): ?>
    <ul class="fehlliste">
<?php foreach ($probleme as $art => [$schwer, $text]): ?>
        <li><span><strong><?= e($text) ?></strong><br><span class="hilfe"><?= e(match ($art) {
            'ausfall' => $website['stand']['start'] ? 'Die Startseite antwortet mit dem Fehler ' . $website['stand']['start'] . '.' : 'Es kommt keine Antwort. Sieh beim Hosting nach, ob Domain und Tarif in Ordnung sind.',
            'angaben' => $website['stand']['antwort'] === 404 ? 'Die Website läuft, aber die Überwachung ist dort beendet oder es gibt einen neuen Code. Trage ihn unten ein.' : 'Die Website läuft, aber das Backend liefert keine Angaben. Öffne es und sieh unter „System“ nach.',
            'sicherung' => 'Öffne das Backend und sieh unter „System“ nach. Vielleicht ist der Speicherplatz voll.',
            'wartung' => 'Besucher sehen nur einen Hinweis. Beenden lässt sich das dort unter „System“.',
            'update' => 'Dort läuft Version ' . $daten['version'] . '. Einspielen lässt sich das Update nur im Backend dieser Website.',
            'php' => 'Dort läuft PHP ' . $daten['php'] . '. Was zu tun ist, steht dort unter „System“.',
            'fehler' => 'Die Meldungen stehen dort unter „System“, „Letzte Fehler“.',
            'system' => implode(', ', $daten['offen']),
            default => 'Klicke auf „Jetzt prüfen“.',
        }) ?></span></span><span class="marker<?= $schwer ? ' farbe-rot' : '' ?>"><?= $schwer ? 'Dringend' : 'Hinweis' ?></span></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <dl class="zustaende">
        <div><dt>Adresse</dt><dd><a href="<?= e($website['adresse']) ?>/" target="_blank" rel="noopener"><?= e(substr($website['adresse'], strpos($website['adresse'], '//') + 2)) ?></a></dd></div>
<?php if ($daten): ?>
        <div><dt><?= PRODUKT ?></dt><dd><?= e($daten['version']) ?></dd></div>
        <div><dt>PHP</dt><dd><?= e($daten['php']) ?></dd></div>
        <div><dt>Letzte Sicherung</dt><dd><?= $daten['sicherung'] ? date('d.m.Y, H:i', $daten['sicherung']) . ' Uhr' : 'Keine' ?></dd></div>
        <div><dt>Fehler seit gestern</dt><dd><?= $daten['fehler'] ?></dd></div>
<?php endif; ?>
        <div><dt>Zuletzt geprüft</dt><dd><?= $website['geprueft_am'] ? zeitpunkt_text($website['geprueft_am']) : 'Noch nie' ?></dd></div>
    </dl>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="pruefen">Jetzt prüfen</button>
    </form>
</section>
<?php else: ?>
<section class="karte">
    <h2>So bekommst du den Code</h2>
    <ol>
        <li>Öffne das Backend der anderen Website und melde dich als Administrator an.</li>
        <li>Klicke oben rechts auf „System“ und dann auf „Überwachung“.</li>
        <li>Klicke auf „Überwachung erlauben“ und kopiere den Code.</li>
    </ol>
</section>
<?php endif; ?>
<form method="post" class="karte">
    <h2><?= $website ? 'Bearbeiten' : 'Website eintragen' ?></h2>
    <?= csrf_feld() ?>
<?php formularfeld('code', $website ? 'Neuer Code' : 'Code', '', ['typ' => 'password', 'pflicht' => !$website, 'autocomplete' => 'off', 'hilfe' => $website ? 'Nur nötig, wenn dort ein neuer Code erstellt wurde oder die Website umgezogen ist.' : 'Aus Sicherheitsgründen siehst du nach dem Einfügen nur Punkte.']);
formularfeld('name', 'Name', $name, ['pflicht' => false, 'hilfe' => $website ? '' : 'Zum Beispiel „Bäckerei Sonnenschein“. Ohne Namen steht dort die Adresse.']); ?>
    <button class="knopf" name="aktion" value="speichern"><?= $website ? 'Speichern' : 'Hinzufügen' ?></button>
</form>
<?php if ($website): ?>
<form method="post" class="karte" data-sofort>
    <h2>Aus der Liste entfernen</h2>
    <p>Die Website selbst bleibt, wie sie ist. Beende die Überwachung auch dort unter „System“, dann gilt der Code nicht mehr.</p>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig weg" name="aktion" value="entfernen"><?= symbol('loeschen') ?>Entfernen</button>
</form>
<?php endif;
admin_fuss();
