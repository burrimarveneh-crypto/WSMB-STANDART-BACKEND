<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/inhaltsverwaltung.php';
admin_starten();
// Ein Eintrag einer Inhaltsart aus dem Design. Ohne id entsteht ein neuer.
$art = art_aus_adresse();
$schluessel = $art['schluessel'];
$liste = '/admin/inhalte.php?art=' . $schluessel;
$id = is_string($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
$eintrag = $id === 0 ? null : eintrag_laden($schluessel, $id) ?? weiterleiten($liste);
$dateien = dateifelder($art);
// Der Vorsatz verhindert, dass ein Feld aus dem Design wie eins von uns heißt.
$felder = [];
foreach (array_diff_key($art['felder'], $dateien) as $name => $feld) {
    $felder['feld_' . $name] = $feld;
}
$zeitfelder = [
    'ab' => ['Zeigen ab', 'datum', 'hilfe' => 'Leer lassen, um den Eintrag sofort zu zeigen.'],
    'bis' => ['Zeigen bis', 'datum', 'hilfe' => 'Letzter Tag, an dem der Eintrag zu sehen ist. Leer lassen, um ihn dauerhaft zu zeigen.'],
];
$waehlbar = array_filter($art['stellen'], fn (array $stelle): bool => $stelle['auswahl']);
$werte = [];
foreach ($felder as $name => $feld) {
    $werte[$name] = $eintrag['werte'][substr($name, 5)] ?? $feld['standard'] ?? '';
}
$zeiten = ['ab' => $eintrag['ab'] ?? '', 'bis' => $eintrag['bis'] ?? ''];
$stellen = $eintrag['stellen'] ?? [];
$fehler = $dateifehler = [];
$meldung = null;
$aktion = eingabe('aktion');

if (in_array($aktion, ['entwurf', 'sichtbar'], true)) {
    $sichtbar = $aktion === 'sichtbar';
    // Ein Entwurf darf Lücken haben, nur die Überschrift braucht er immer.
    $pruefen = $felder;
    foreach (array_slice(array_keys($felder), 1) as $name) {
        $pruefen[$name]['pflicht'] = $sichtbar && ($felder[$name]['pflicht'] ?? false);
    }
    [$werte, $fehler] = felder_pruefen($pruefen, $_POST);
    [$zeiten, $zeitfehler] = felder_pruefen($zeitfelder, $_POST);
    if (!$zeitfehler && $zeiten['bis'] !== '' && $zeiten['bis'] < $zeiten['ab']) {
        $zeitfehler['bis'] = 'Das Ende liegt vor dem Anfang.';
    }
    $fehler += $zeitfehler;
    $stellen = array_values(array_intersect(array_keys($waehlbar), is_array($_POST['stellen'] ?? null) ? $_POST['stellen'] : []));
    $neue_dateien = $weg = [];
    foreach ($dateien as $name => $feld) {
        [$datei, $problem] = datei_aus_formular('feld_' . $name);
        $da = $eintrag && datei_finden(dateibezug($id, $name));
        if ($datei && !darf('hochladen')) {
            $problem = 'Du darfst keine Dateien hochladen.';
        } elseif ($datei) {
            $neue_dateien[$name] = $datei;
        } elseif ($da && !($feld['pflicht'] ?? false) && eingabe('feld_' . $name . '_weg') === '1') {
            $weg[] = $name;
        } elseif (!$da && $problem === null && $sichtbar && ($feld['pflicht'] ?? false)) {
            $problem = darf('hochladen') ? 'Bitte eine Datei auswählen.' : 'Hier fehlt noch eine Datei. Speichere den Eintrag als Entwurf, damit sie jemand hochladen kann, der das darf.';
        }
        if ($problem !== null) {
            $dateifehler[$name] = $problem;
        }
    }
    if ($fehler || $dateifehler) {
        $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' . ($neue_dateien ? ' Wähle auch die Dateien noch einmal aus.' : '');
    } else {
        $ohne_vorsatz = [];
        foreach ($werte as $name => $wert) {
            $ohne_vorsatz[substr($name, 5)] = $wert;
        }
        $neue_id = eintrag_speichern($art, $id, $ohne_vorsatz, $sichtbar, $zeiten['ab'], $zeiten['bis'], $stellen);
        foreach ($neue_dateien as $name => $datei) {
            datei_ablegen(dateibezug($neue_id, $name), $datei);
        }
        foreach ($weg as $name) {
            datei_loeschen(dateibezug($neue_id, $name));
        }
        $jetzt = eintrag_laden($schluessel, $neue_id);
        protokollieren($eintrag ? 'Eintrag geändert' : 'Eintrag angelegt', $art['name'] . ': ' . $jetzt['titel'] . ' (' . ZUSTAENDE[$jetzt['zustand']] . ')'
            . ($neue_dateien ? ', neue Datei: ' . implode(', ', array_column($neue_dateien, 'name')) : ''));
        hinweis_setzen(match ($jetzt['zustand']) {
            'entwurf' => 'Der Entwurf ist gespeichert. Auf der Website ist er nicht zu sehen.',
            'geplant' => 'Gespeichert. Der Eintrag erscheint am ' . date('d.m.Y', (int) strtotime($jetzt['ab'])) . '.',
            'abgelaufen' => 'Gespeichert. Der Eintrag ist aber schon abgelaufen und deshalb nicht zu sehen.',
            default => 'Gespeichert. Der Eintrag ist auf der Website zu sehen.',
        });
        weiterleiten('/admin/inhalt.php?art=' . $schluessel . '&id=' . $neue_id);
    }
} elseif ($aktion === 'loeschen' && $eintrag) {
    eintrag_loeschen($id);
    protokollieren('Eintrag gelöscht', $art['name'] . ': ' . $eintrag['titel']);
    hinweis_setzen('Der Eintrag ist gelöscht.');
    weiterleiten($liste);
}

$ist_sichtbar = $eintrag && $eintrag['sichtbar'] === 1;
$ansehen = '';
if ($eintrag) {
    [$ziel, $text] = $eintrag['zustand'] === 'sichtbar' ? ['/' . eintragsadresse($art, $eintrag), 'Auf der Website ansehen']
        : ['/admin/inhalt-vorschau.php?art=' . $schluessel . '&id=' . $id, 'Vorschau'];
    $ansehen = '<a class="knopf zweitrangig" href="' . e($ziel) . '" target="_blank" rel="noopener">' . $text . symbol('extern') . '</a>';
}
admin_kopf($eintrag ? $eintrag['titel'] : 'Neu: ' . $art['eintrag'], zurueck: [$liste, 'Zurück zu „' . $art['name'] . '“'], aktion: $ansehen);
fehlermeldung($meldung);
?>
<form method="post" enctype="multipart/form-data" novalidate>
    <?= csrf_feld() ?>
    <section class="karte">
        <h2><?= e($art['eintrag']) ?><?php if ($eintrag): ?><span class="marker<?= $eintrag['zustand'] === 'sichtbar' ? ' gut' : '' ?>"><?= ZUSTAENDE[$eintrag['zustand']] ?></span><?php endif; ?></h2>
<?php foreach ($art['felder'] as $name => $feld) {
    if ($feld[1] !== 'datei') {
        felder_ausgeben(['feld_' . $name => $feld], $werte, $fehler);
        continue;
    }
    dateifeld('feld_' . $name, $feld[0], $eintrag ? datei_finden(dateibezug($id, $name)) : null, '/admin/datei.php?' . http_build_query(['eintrag' => $id, 'feld' => $name]),
        ['pflicht' => $feld['pflicht'] ?? false, 'hilfe' => $feld['hilfe'] ?? null, 'fehler' => $dateifehler[$name] ?? null]);
} ?>
    </section>
    <section class="karte">
        <h2>Veröffentlichen</h2>
        <div class="nebeneinander"><?php felder_ausgeben($zeitfelder, $zeiten, $fehler) ?></div>
<?php if ($waehlbar): ?>
        <fieldset class="feld bereiche"><legend>Auch hier zeigen:</legend>
<?php foreach ($waehlbar as $name => $stelle): ?>
            <label><input type="checkbox" name="stellen[]" value="<?= e($name) ?>"<?= in_array($name, $stellen, true) ? ' checked' : '' ?>><span><strong><?= e($stelle['name']) ?></strong></span></label>
<?php endforeach; ?>
        </fieldset>
<?php endif; ?>
        <div class="knopfreihe">
            <button class="knopf" name="aktion" value="sichtbar"><?= $ist_sichtbar ? 'Speichern' : 'Veröffentlichen' ?></button>
            <button class="knopf zweitrangig" name="aktion" value="entwurf"><?= $ist_sichtbar ? 'Von der Website nehmen' : 'Als Entwurf speichern' ?></button>
        </div>
    </section>
</form>
<?php if ($eintrag): ?>
<details class="karte">
    <summary>Eintrag löschen</summary>
    <p>Der Eintrag und seine Dateien verschwinden sofort von der Website. Zurückholen kann sie nur ein Administrator über eine Sicherung.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
