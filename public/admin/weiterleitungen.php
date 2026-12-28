<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'suchmaschinen');

$ziele = [];
foreach (seiten() as $schluessel => $seite) {
    $ziele[$seite['name'] . ' (/' . $seite['adresse'] . ')'] = (string) $schluessel;
}
$felder = [
    'alt' => ['Alte Adresse', 'text', 'pflicht' => true, 'max' => 300, 'hilfe' => 'Der Teil nach der Domain, z. B. /leistungen/pizza.html. Du kannst auch die ganze Adresse einfügen.'],
    'ziel' => ['Führt zu', 'auswahl', 'pflicht' => true, 'optionen' => array_keys($ziele)],
];
$werte = ['alt' => is_string($_GET['alt'] ?? null) && mb_check_encoding($_GET['alt'], 'UTF-8') ? '/' . alte_adresse($_GET['alt']) : ''];
$fehler = [];

if (eingabe('aktion') === 'loeschen') {
    if (abfrage('DELETE FROM weiterleitungen WHERE alt = ?', [eingabe('alt')])->rowCount()) {
        protokollieren('Weiterleitung gelöscht', '/' . eingabe('alt'));
        hinweis_setzen('Die Weiterleitung ist gelöscht.');
    }
    weiterleiten('/admin/weiterleitungen.php');
} elseif (eingabe('aktion') === 'anlegen') {
    [$werte, $fehler] = felder_pruefen($felder, $_POST);
    $alt = alte_adresse($werte['alt']);
    if (!isset($fehler['alt'])) {
        $fehler += array_filter(['alt' => match (true) {
            $alt === '' => 'Die Startseite lässt sich nicht weiterleiten.',
            in_array($alt, array_column(seiten(), 'adresse'), true) => 'Unter dieser Adresse gibt es schon eine Seite.',
            // Echte Dateien und Ordner beantwortet der Webserver selbst, eine Weiterleitung würde nie greifen.
            (bool) preg_match('~^(admin|app|assets|design|cookie-wahl|blockiert|index\.php|bild\.php|sitemap\.xml|robots\.txt)(/|$)~', $alt) => 'Diese Adresse braucht das Backend selbst.',
            default => null,
        }]);
    }
    if (!$fehler) {
        abfrage('INSERT INTO weiterleitungen (alt, ziel) VALUES (?, ?) ON CONFLICT (alt) DO UPDATE SET ziel = excluded.ziel', [$alt, $ziele[$werte['ziel']]]);
        protokollieren('Weiterleitung gespeichert', '/' . $alt . ' → ' . $werte['ziel']);
        hinweis_setzen('Die Weiterleitung ist gespeichert.');
        weiterleiten('/admin/weiterleitungen.php');
    }
}

$vorhanden = abfrage('SELECT alt, ziel FROM weiterleitungen ORDER BY alt')->fetchAll();
$fehlend = fehlende_adressen();
$namen = array_flip($ziele);

admin_kopf('Weiterleitungen', zurueck: ['/admin/suchmaschinen.php', 'Zurück zu SEO']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
?>
<p>Hatte die Firma vorher eine andere Website, führen alte Links und Google-Treffer sonst ins Leere. Eine Weiterleitung schickt Besucher und Suchmaschinen auf die passende neue Seite.</p>
<form method="post" class="karte" novalidate>
    <h2>Neue Weiterleitung</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="anlegen">Speichern</button>
</form>
<?php if ($fehlend): ?>
<section class="karte">
    <h2>Aufgerufen, aber nicht vorhanden</h2>
    <p>Diese Adressen haben Besucher in den letzten 30 Tagen vergeblich geöffnet.</p>
    <ul class="fehlliste">
<?php foreach ($fehlend as $adresse => $anzahl): ?>
        <li><span><strong>/<?= e($adresse) ?></strong><br><span class="hilfe"><?= (int) $anzahl ?>-mal aufgerufen</span></span><a class="knopf klein zweitrangig" href="/admin/weiterleitungen.php?alt=<?= e(rawurlencode('/' . $adresse)) ?>#alt" aria-label="/<?= e($adresse) ?> weiterleiten">Weiterleiten</a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<section class="karte">
    <h2>Eingerichtet</h2>
<?php if (!$vorhanden): ?>
    <p class="leer">Es gibt noch keine Weiterleitungen.</p>
<?php endif; ?>
    <ul class="fehlliste">
<?php foreach ($vorhanden as $zeile): ?>
        <li>
            <span><strong>/<?= e($zeile['alt']) ?></strong><br><span class="hilfe">führt zu <?= e($namen[$zeile['ziel']] ?? 'einer Seite, die es nicht mehr gibt') ?></span></span>
            <form method="post"><?= csrf_feld() ?><input type="hidden" name="alt" value="<?= e($zeile['alt']) ?>"><button class="knopf klein zweitrangig weg" name="aktion" value="loeschen" aria-label="/<?= e($zeile['alt']) ?> löschen"><?= symbol('loeschen') ?>Löschen</button></form>
        </li>
<?php endforeach; ?>
    </ul>
</section>
<?php admin_fuss();
