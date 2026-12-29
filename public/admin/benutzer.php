<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(leitung: true);

$fehler = null;
$freigabe = kundenfreigabe();
$name = trim(eingabe('name'));
$email = strtolower(trim(eingabe('email')));
$art = ist_admin() ? eingabe('art') : 'mitarbeiter';
// Beim Einladen vorausgewählt, damit freigegebene Bereiche wie gewohnt funktionieren.
$rechte = array_values(array_intersect($freigabe, array_keys(ERLAUBNISSE)));

if (eingabe('aktion') === 'freigabe' && ist_admin()) {
    $freigabe = gewaehlte_bereiche(array_keys(bereiche()));
    kundenfreigabe_speichern($freigabe);
    protokollieren('Freigabe für den Kunden geändert', bereichsnamen($freigabe));
    hinweis_setzen('Die Freigabe ist gespeichert und gilt sofort.');
    weiterleiten('/admin/benutzer.php');
} elseif (eingabe('aktion') === 'einladen') {
    $rechte = gewaehlte_bereiche($freigabe);
    $fehler = in_array($art, erlaubte_kontoarten(), true) ? benutzerdaten_fehler($name, $email) : 'Bitte die Art des Kontos auswählen.';
    if ($fehler === null) {
        benutzer_einladen($name, $email, $art, $rechte);
        weiterleiten('/admin/benutzer.php');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    weiterleiten('/admin/benutzer.php');
}

// Dass es Administratoren gibt, müssen Kunden hier nicht sehen: Ändern könnten sie daran nichts.
$konten = abfrage('SELECT * FROM benutzer' . (ist_admin() ? '' : " WHERE rolle <> 'admin'") . ' ORDER BY name COLLATE NOCASE')->fetchAll();
$art = isset(KONTOARTEN[$art]) ? $art : (kundenadmin_vorhanden() ? 'mitarbeiter' : 'kundenadmin');

admin_kopf(ist_admin() ? 'Benutzer' : 'Mitarbeiter');
fehlermeldung($fehler);
zugangslink_anzeigen();
?>
<?php if ($konten): ?>
<ul class="liste">
<?php foreach ($konten as $konto):
    $eigenes = $konto['id'] === $benutzer['id'];
    $ziel = match (true) {
        $eigenes => '/admin/konto.php',
        darf_konto_aendern($konto) => '/admin/benutzer-bearbeiten.php?id=' . $konto['id'],
        default => '',
    };
    ?>
    <li><<?= $ziel ? 'a href="' . $ziel . '"' : 'div' ?> class="zeile">
        <span class="zeilensymbol"><?= symbol('konto') ?></span>
        <span class="haupt"><strong><?= e($konto['name']) ?><?= $eigenes ? ' (du)' : '' ?></strong><span class="hilfe"><?= e($konto['email']) ?></span>
<?php if (kontoart($konto) === 'mitarbeiter'): ?>
            <span class="hilfe">Rechte: <?= e(bereichsnamen(mitarbeiter_rechte($konto))) ?></span>
<?php endif; ?>
        </span>
        <span class="neben"><span><?= e(KONTOARTEN[kontoart($konto)][0]) ?></span><span class="hilfe"><?= e(kontostatus($konto)) ?></span></span>
        <?= $ziel ? symbol('weiter') : '' ?>
    </<?= $ziel ? 'a' : 'div' ?>></li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<p>Es gibt noch keine Mitarbeiter.</p>
<?php endif; ?>
<?php if (ist_admin()): ?>
<form method="post" class="karte" id="freigabe">
    <h2>Was der Kunde sieht</h2>
    <?= csrf_feld() ?>
<?php bereichsauswahl('Der Kundenadmin sieht genau diese Bereiche. Seine Mitarbeiter sehen davon, was bei ihrem Konto angekreuzt ist. Alles andere erscheint nicht und lässt sich nicht öffnen.', array_keys(bereiche()), $freigabe); ?>
    <p class="hilfe">Protokoll, System und E-Mail-Versand bleiben immer Administratoren vorbehalten. Ihr eigenes Konto und das Aussehen des Backends können alle einstellen.</p>
    <button class="knopf" name="aktion" value="freigabe">Speichern</button>
</form>
<form method="post" action="/admin/kundenansicht.php" class="karte">
    <h2>Ansicht des Kunden</h2>
    <?= csrf_feld() ?>
    <p>Sieh dir das Backend so an, wie es ein Kundenadmin sieht. Oben auf jeder Seite kommst du wieder zurück.</p>
    <button class="knopf zweitrangig" name="aktion" value="beginnen">Als Kunde ansehen</button>
</form>
<?php endif; ?>
<form method="post" class="karte" id="einladen">
    <h2><?= ist_admin() ? 'Benutzer einladen' : 'Mitarbeiter einladen' ?></h2>
    <?= csrf_feld() ?>
<?php
formularfeld('name', 'Name', $name, ['pflicht' => true, 'autocomplete' => 'off']);
formularfeld('email', 'E-Mail', $email, ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'off']);
kontoart_auswahl($art, $rechte);
?>
    <button class="knopf" name="aktion" value="einladen">Einladen</button>
</form>
<?php admin_fuss();
