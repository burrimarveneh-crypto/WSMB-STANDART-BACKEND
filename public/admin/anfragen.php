<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
admin_starten();
anmeldung_verlangen(bereich: 'anfragen');

const ALTE_ANFRAGEN = [3, 6, 12, 24];
if (eingabe('aktion') === 'alte-loeschen') {
    $monate = (int) eingabe('monate');
    if (in_array($monate, ALTE_ANFRAGEN, true)) {
        $anzahl = anfragen_loeschen_vor($monate);
        protokollieren('Alte Anfragen gelöscht', 'Älter als ' . $monate . ' Monate, Anzahl: ' . $anzahl);
        hinweis_setzen($anzahl === 1 ? 'Eine Anfrage ist gelöscht.' : $anzahl . ' Anfragen sind gelöscht.');
    }
    weiterleiten('/admin/anfragen.php');
}

const PRO_SEITE = 30;
$seite = max(1, min(100000, (int) (is_string($_GET['seite'] ?? null) ? $_GET['seite'] : 1)));
$suche = is_string($_GET['suche'] ?? null) ? mb_substr(trim(mb_scrub($_GET['suche'])), 0, 100) : '';
$nur_neue = ($_GET['zeigen'] ?? '') === 'neue';
$filter = array_filter(['suche' => $suche, 'zeigen' => $nur_neue ? 'neue' : '']);
$adresse = fn (string $datei, array $mehr = []): string => e($datei . ($filter + $mehr ? '?' . http_build_query($filter + $mehr) : ''));
$anfragen = anfragen_suchen($suche, $nur_neue, ($seite - 1) * PRO_SEITE, PRO_SEITE + 1);
$vorhanden = (bool) abfrage('SELECT 1 FROM anfragen LIMIT 1')->fetchColumn();
$weitere = count($anfragen) > PRO_SEITE;
$anfragen = array_slice($anfragen, 0, PRO_SEITE);

admin_kopf('Anfragen', aktion: '<a class="knopf zweitrangig" href="/admin/eingangsbestaetigung.php">Eingangsbestätigung</a>');
if (mail_einstellungen() === null): ?>
<div class="tipp">
    <p><strong>Keine Anfrage verpassen</strong><br>Du kannst dich bei jeder neuen Anfrage per E-Mail benachrichtigen lassen.<?= ist_admin() ? '' : ' Einrichten kann das ein Administrator.' ?></p>
<?php if (ist_admin()): ?>
    <a class="knopf klein zweitrangig" href="/admin/einstellungen.php#mail">Einrichten</a>
<?php endif; ?>
</div>
<?php endif; ?>
<?php if ($vorhanden): ?>
<form method="get" action="/admin/anfragen.php" class="suchleiste" role="search">
    <input type="search" name="suche" value="<?= e($suche) ?>" placeholder="Name, E-Mail, Text oder Datum" aria-label="Anfragen durchsuchen" maxlength="100">
    <select name="zeigen" aria-label="Welche Anfragen?">
        <option value="">Alle</option>
        <option value="neue"<?= $nur_neue ? ' selected' : '' ?>>Nur neue</option>
    </select>
    <button class="knopf"><?= symbol('suche') ?>Suchen</button>
<?php if ($filter): ?>
    <a class="knopf zweitrangig" href="/admin/anfragen.php">Alle zeigen</a>
<?php endif; ?>
<?php if ($anfragen && darf('herunterladen')): ?>
    <a class="knopf zweitrangig" href="<?= $adresse('/admin/anfragen-tabelle.php') ?>"><?= symbol('download') ?><?= $filter ? 'Treffer als Tabelle' : 'Als Tabelle' ?></a>
<?php endif; ?>
</form>
<?php endif; ?>
<?php if (!$anfragen && $vorhanden): ?>
<div class="leer">
    <?= symbol('suche') ?>
    <h2>Nichts gefunden</h2>
    <p>Dazu gibt es keine Anfragen.</p>
</div>
<?php elseif (!$anfragen): ?>
<div class="leer">
    <?= symbol('anfragen') ?>
    <h2>Noch keine Anfragen</h2>
    <p>Hier erscheinen die Nachrichten aus den Formularen deiner Website.</p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($anfragen as $anfrage): ?>
    <li<?= $anfrage['gelesen'] ? '' : ' class="neu"' ?>>
<a class="zeile" href="/admin/anfrage.php?id=<?= $anfrage['id'] ?>">
        <span class="zeilensymbol"><?= symbol('anfragen') ?></span>
        <span class="haupt"><span class="name"><?= e(anfrage_absender($anfrage)) ?></span><span class="hilfe"><?= e(mb_strimwidth(anfrage_wert($anfrage, 'mehrzeilig') ?: $anfrage['formular'], 0, 90, '…')) ?></span></span>
        <span class="neben"><?= $anfrage['gelesen'] ? '' : '<span class="marker">Neu</span>' ?><span class="hilfe"><?= date('d.m.Y, H:i', $anfrage['zeit']) ?></span></span>
        <?= symbol('weiter') ?>
    </a>    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php if ($seite > 1 || $weitere): ?>
<nav class="blaettern" aria-label="Seiten">
<?php if ($seite > 1): ?>
    <a class="knopf klein zweitrangig" href="<?= $adresse('/admin/anfragen.php', ['seite' => $seite - 1]) ?>">Neuere</a>
<?php endif; ?>
<?php if ($weitere): ?>
    <a class="knopf klein zweitrangig" href="<?= $adresse('/admin/anfragen.php', ['seite' => $seite + 1]) ?>">Ältere</a>
<?php endif; ?>
</nav>
<?php endif;
$alte = array_filter(array_combine(ALTE_ANFRAGEN, array_map(
    fn (int $monate): int => (int) abfrage('SELECT COUNT(*) FROM anfragen WHERE zeit < ?', [anfragen_grenze($monate)])->fetchColumn(),
    ALTE_ANFRAGEN
)));
if ($alte): ?>
<details class="karte">
    <summary>Alte Anfragen löschen</summary>
    <p>Die Anfragen werden endgültig gelöscht, auch ungelesene. Die Zahlen unter Analysen bleiben erhalten.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <div class="feld"><label for="monate">Welche?</label>
            <select id="monate" name="monate" required>
                <option value="">Bitte wählen</option>
<?php foreach ($alte as $monate => $anzahl): ?>
                <option value="<?= $monate ?>">Älter als <?= $monate ?> Monate (<?= zahl($anzahl) ?>)</option>
<?php endforeach; ?>
            </select></div>
        <button class="knopf gefahr" name="aktion" value="alte-loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
