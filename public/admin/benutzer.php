<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(nur_admin: true);

$fehler = null;
$name = trim(eingabe('name'));
$email = strtolower(trim(eingabe('email')));
$rolle = eingabe('rolle') ?: 'redakteur';

if (eingabe('aktion') === 'rechte') {
    $auswahl = array_intersect(array_keys(BEREICHE), is_array($_POST['bereiche'] ?? null) ? $_POST['bereiche'] : []);
    rechte_speichern($auswahl);
    protokollieren('Rechte der Redakteure geändert', $auswahl ? implode(', ', array_map(fn (string $b): string => BEREICHE[$b][0], $auswahl)) : 'Kein Bereich freigegeben');
    hinweis_setzen('Die Rechte sind gespeichert und gelten sofort.');
    weiterleiten('/admin/benutzer.php');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fehler = benutzerdaten_fehler($name, $email, $rolle);
    if ($fehler === null) {
        abfrage(
            "INSERT INTO benutzer (email, name, passwort_hash, erstellt_am, rolle, sitzungsversion) VALUES (?, ?, '', ?, ?, ?)",
            // Zufälliger Startwert, weil SQLite Nummern gelöschter Konten neu vergibt: Alte Sitzungen passen so nie.
            [$email, $name, time(), $rolle, random_int(1000000, 1000000000000)]
        );
        $_SESSION['zugangslink'] = zugangslink_ausgeben((int) db()->lastInsertId(), $name, $email, true);
        protokollieren('Benutzer eingeladen', $email . ' als ' . ROLLEN[$rolle]);
        weiterleiten('/admin/benutzer.php');
    }
}

$rechte = rechte_redakteur();
$konten = abfrage('SELECT * FROM benutzer ORDER BY name COLLATE NOCASE')->fetchAll();

admin_kopf('Benutzer');
fehlermeldung($fehler);
zugangslink_anzeigen();
?>
<ul class="liste">
<?php foreach ($konten as $konto): $eigenes = $konto['id'] === $benutzer['id']; ?>
    <li><a class="zeile" href="<?= $eigenes ? '/admin/konto.php' : '/admin/benutzer-bearbeiten.php?id=' . $konto['id'] ?>">
        <span class="zeilensymbol"><?= symbol('konto') ?></span>
        <span class="haupt"><strong><?= e($konto['name']) ?><?= $eigenes ? ' (du)' : '' ?></strong><span class="hilfe"><?= e($konto['email']) ?></span></span>
        <span class="neben"><span><?= e(ROLLEN[$konto['rolle']]) ?></span><span class="hilfe"><?= e(kontostatus($konto)) ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<form method="post" class="karte" id="rechte">
    <h2>Was Redakteure sehen</h2>
    <?= csrf_feld() ?>
    <fieldset class="feld bereiche"><legend>Gilt für alle Benutzer mit der Rolle Redakteur. Was du nicht ankreuzt, erscheint bei ihnen nicht und lässt sich nicht öffnen.</legend>
<?php foreach (BEREICHE as $bereich => [$name_im_menue, $erklaerung]): ?>
        <label><input type="checkbox" name="bereiche[]" value="<?= $bereich ?>"<?= in_array($bereich, $rechte, true) ? ' checked' : '' ?>>
            <span><strong><?= e($name_im_menue) ?></strong><span class="hilfe"><?= e($erklaerung) ?></span></span></label>
<?php endforeach; ?>
    </fieldset>
    <p class="hilfe">Benutzer, Protokoll, System und E-Mail-Versand bleiben immer Administratoren vorbehalten. Ihr eigenes Konto und das Aussehen des Backends können alle einstellen.</p>
    <button class="knopf" name="aktion" value="rechte">Speichern</button>
</form>
<form method="post" class="karte">
    <h2>Benutzer einladen</h2>
    <?= csrf_feld() ?>
<?php
formularfeld('name', 'Name', $name, ['pflicht' => true, 'autocomplete' => 'off']);
formularfeld('email', 'E-Mail', $email, ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'off']);
rollenauswahl($rolle);
?>
    <button class="knopf">Einladen</button>
</form>
<?php admin_fuss();
