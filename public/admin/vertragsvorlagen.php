<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'vertraege');

// Liste der Vorlagen. Mit id wird eine geändert, mit id=neu entsteht eine.
$vorlagen = vertragsvorlagen();
$id = aus_adresse('id');
$vorlage = $vorlagen[(int) $id] ?? null;
if ($id !== '' && $id !== 'neu' && !$vorlage) {
    weiterleiten('/admin/vertragsvorlagen.php');
}
$felder = ['name' => ['Name der Vorlage', 'text', 'pflicht' => true, 'hilfe' => 'Steht bei neuen Verträgen als Titel, zum Beispiel „Wartung, 12 Monate“.']] + vertrag_regelfelder();
$werte = $vorlage ? ['name' => $vorlage['name']] + $vorlage['werte'] : [];
$fehler = [];

if ($id !== '' && eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = vertrag_pruefen($felder, $_POST);
    if (!$fehler) {
        $regeln = json_encode(array_diff_key($werte, ['name' => 1]), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if ($vorlage) {
            abfrage('UPDATE vertragsvorlagen SET name = ?, werte = ? WHERE id = ?', [$werte['name'], $regeln, (int) $id]);
        } else {
            abfrage('INSERT INTO vertragsvorlagen (name, werte) VALUES (?, ?)', [$werte['name'], $regeln]);
        }
        protokollieren($vorlage ? 'Vertragsvorlage geändert' : 'Vertragsvorlage angelegt', $werte['name']);
        hinweis_setzen('Die Vorlage ist gespeichert.');
        weiterleiten('/admin/vertragsvorlagen.php');
    }
} elseif ($vorlage && eingabe('aktion') === 'loeschen') {
    abfrage('DELETE FROM vertragsvorlagen WHERE id = ?', [(int) $id]);
    protokollieren('Vertragsvorlage gelöscht', $vorlage['name']);
    hinweis_setzen('Die Vorlage ist gelöscht.');
    weiterleiten('/admin/vertragsvorlagen.php');
}

if ($id === ''):
    admin_kopf('Vorlagen für Verträge', zurueck: ['/admin/vertraege.php', 'Zurück zu allen Verträgen'], aktion: '<a class="knopf" href="/admin/vertragsvorlagen.php?id=neu">' . symbol('plus') . 'Vorlage anlegen</a>');
    if (!$vorlagen): ?>
<div class="leer">
    <?= symbol('vertraege') ?>
    <h2>Noch keine Vorlagen</h2>
    <p>Lege Laufzeit und Kündigungsregeln einmal fest und wähle sie bei neuen Verträgen aus.</p>
</div>
<?php else: ?>
<p>Änderungen an einer Vorlage gelten nur für neue Verträge. Bestehende bleiben, wie sie sind.</p>
<ul class="liste">
<?php foreach ($vorlagen as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/vertragsvorlagen.php?id=<?= $nummer ?>">
        <span class="zeilensymbol"><?= symbol('vertraege') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= e($eintrag['werte']['danach']) ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php endif;
else:
    admin_kopf($vorlage ? 'Vorlage ändern' : 'Vorlage anlegen', zurueck: ['/admin/vertragsvorlagen.php', 'Zurück zu allen Vorlagen']);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null); ?>
<form method="post" class="karte" novalidate>
    <h2>Regeln</h2>
    <?= csrf_feld() ?>
    <div class="nebeneinander">
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    </div>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php if ($vorlage): ?>
<details class="karte">
    <summary>Vorlage löschen</summary>
    <p>Bestehende Verträge bleiben unverändert.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
endif;
admin_fuss();
