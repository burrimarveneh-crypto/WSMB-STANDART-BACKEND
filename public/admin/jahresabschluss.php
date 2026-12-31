<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Checkliste, Abschließen und Öffnen. Ohne Auswahl das älteste Jahr, das vorbei und noch offen ist.
$jahre = buchjahre($firma['id']);
$abschluesse = abschluesse($firma['id']);
$zu = array_column(array_filter($abschluesse, fn (array $abschluss): bool => $abschluss['geoeffnet'] === null), null, 'jahr');
$faellig = array_filter($jahre, fn (array $jahr): bool => !isset($zu[$jahr['id']]) && $jahr['ende'] < date('Y-m-d'));
$jahr = $jahre[(int) aus_adresse('jahr')] ?? (end($faellig) ?: (isset($zu[array_key_first($jahre)]) || count($jahre) === 1 ? current($jahre) : buch_zeitraum($firma['id'])['jahr']));
$adresse = '/admin/jahresabschluss.php?jahr=' . $jahr['id'];
$name = buchjahr_name($jahr);
$problem = null;
$geprueft = array_values(array_filter(is_array($_POST['geprueft'] ?? null) ? $_POST['geprueft'] : [], is_string(...)));
if (eingabe('aktion') !== '') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
}
if (eingabe('aktion') === 'abschliessen') {
    set_time_limit(300);
    $problem = buch_versuchen(fn () => jahr_abschliessen($firma['id'], $jahr, $geprueft));
    if ($problem === null) {
        hinweis_setzen('Das Geschäftsjahr ' . $name . ' ist abgeschlossen.');
        weiterleiten($adresse);
    }
} elseif (eingabe('aktion') === 'oeffnen') {
    $grund = mb_substr(trim((string) preg_replace('/\s+/u', ' ', eingabe('grund'))), 0, 200);
    $problem = $grund === '' ? 'Bitte schreibe dazu, warum du das Jahr wieder öffnest.' : buch_versuchen(fn () => jahr_wieder_oeffnen($firma['id'], $jahr, $grund));
    if ($problem === null) {
        hinweis_setzen('Das Geschäftsjahr ' . $name . ' ist wieder offen. Die Monate sind noch gesperrt, öffne den letzten bei Bedarf unter „Monate“.');
        weiterleiten($adresse);
    }
}
$abschluss = $zu[$jahr['id']] ?? null;
$bericht = $jahr['gewinn'] === 'bilanz' ? ['bilanz.php', 'Bilanz ansehen'] : ['euer.php', 'EÜR ansehen'];
admin_kopf('Jahresabschluss', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen']);
fehlermeldung($problem);
buch_jahreswahl($firma['id'], $jahr, 'jahresabschluss.php');
if ($abschluss):
    $werte = abschluss_werte_laden($firma['id'], $abschluss['id']);
    $jetzt = abschluss_werte($firma['id'], $jahr, []);
    $gleich = array_filter(['euer', 'bilanz', 'guv'], fn (string $teil): bool => ($werte[$teil] ?? null) != ($jetzt[$teil] ?? null)) === []; ?>
<section class="karte">
    <h2>Geschäftsjahr <?= $name ?><span class="marker gut">Abgeschlossen</span></h2>
    <dl class="angaben spalten">
        <div><dt><?= $werte['ergebnis'] < 0 ? 'Verlust' : 'Gewinn' ?></dt><dd><?= betrag_text(abs($werte['ergebnis'])) ?> €</dd></div>
        <div><dt>Abgeschlossen</dt><dd><?= date('d.m.Y, H:i', $abschluss['zeit']) ?> Uhr, <?= e($abschluss['wer']) ?></dd></div>
        <div><dt>Fassung</dt><dd><?= $abschluss['fassung'] ?></dd></div>
<?php if ($abschluss['uebertrag']): ?>
        <div><dt>Übertrag ins Eigenkapital</dt><dd><a href="/admin/buchung.php?id=<?= $abschluss['uebertrag'] ?>">Buchung ansehen</a></dd></div>
<?php endif; ?>
    </dl>
<?php if ($werte['hinweise']): ?>
    <p><strong>Beim Abschluss noch offen:</strong></p>
    <ul>
<?php foreach ($werte['hinweise'] as $hinweis): ?>
        <li><?= e($hinweis) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif;
    if (!$gleich): ?>
    <p class="meldung fehler">Im Kontenplan wurde seit dem Abschluss etwas geändert, deshalb zeigen die Auswertungen jetzt andere Zeilen. Es gilt, was im Abschluss steht.</p>
<?php endif; ?>
    <div class="knopfreihe">
<?php if (darf('herunterladen')): ?>
        <a class="knopf" href="/admin/abschlusspdf.php?id=<?= $abschluss['id'] ?>"><?= symbol('download') ?>Als PDF herunterladen</a>
<?php endif; ?>
        <a class="knopf zweitrangig" href="/admin/<?= $bericht[0] ?>?jahr=<?= $jahr['id'] ?>"><?= $bericht[1] ?></a>
    </div>
    <p class="hilfe">In diesem Jahr lässt sich nichts mehr buchen oder ändern. Ein Storno kommt in den nächsten offenen Monat. Bewahre das PDF zehn Jahre auf, am besten auch außerhalb des Backends.</p>
</section>
<?php if (leitet_team() && (abschluss_letzter($firma['id'])['id'] ?? 0) === $abschluss['id']): ?>
<details class="karte"<?= $problem !== null ? ' open' : '' ?>>
    <summary><?= $name ?> wieder öffnen</summary>
    <p>Nur für den Notfall, zum Beispiel wenn dein Steuerbüro noch etwas ändert. Dieser Abschluss bleibt gespeichert, der nächste wird eine neue Fassung. Das Öffnen steht mit deiner Begründung im Verlauf.</p>
    <form method="post" action="<?= $adresse ?>">
        <?= buch_felder($firma) ?>
<?php formularfeld('grund', 'Warum?', eingabe('grund'), ['pflicht' => true]); ?>
        <button class="knopf zweitrangig" name="aktion" value="oeffnen">Jahr wieder öffnen</button>
    </form>
</details>
<?php endif;
else:
    $punkte = abschluss_punkte($firma['id'], $jahr);
    $bereit = !array_filter($punkte, fn (array $punkt): bool => $punkt['muss'] && !$punkt['gut']);
    $hinweise = count(array_filter($punkte, fn (array $punkt): bool => !$punkt['muss'] && !$punkt['gut'])); ?>
<p>Diese Liste zeigt, was vor dem Abschluss von <?= $name ?> noch zu tun ist. Was mit „Fehlt“ markiert ist, muss erledigt sein. „Prüfen“ hält dich nicht auf, steht dann aber als Hinweis im Abschluss.</p>
<ul class="liste">
<?php foreach ($punkte as $punkt):
        $inhalt = '<span class="haupt"><strong>' . $punkt['name'] . '</strong>' . ($punkt['text'] === '' ? '' : '<span class="hilfe">' . e($punkt['text']) . '</span>') . '</span><span class="neben"><span class="marker'
            . ($punkt['gut'] ? ' gut">Fertig' : ($punkt['muss'] ? ' farbe-rot">Fehlt' : '">Prüfen')) . '</span></span>'; ?>
    <li><?= !$punkt['gut'] && $punkt['link'] !== '' ? '<a class="zeile" href="/admin/' . e($punkt['link']) . '">' . $inhalt . symbol('weiter') . '</a>' : '<span class="zeile">' . $inhalt . '</span>' ?></li>
<?php endforeach; ?>
</ul>
<?php if (leitet_team() && $jahr['ende'] < date('Y-m-d')): ?>
<form method="post" class="karte" data-sofort action="<?= $adresse ?>">
    <h2><?= $name ?> abschließen</h2>
    <?= buch_felder($firma) ?>
<?php if ($jahr['gewinn'] === 'bilanz'): ?>
    <p>Das kannst nur du beurteilen:</p>
<?php foreach (ABSCHLUSS_FRAGEN as $frage => [$text, $erklaerung]): ?>
    <div class="feld"><label class="haken"><input type="checkbox" name="geprueft[]" value="<?= $frage ?>" aria-describedby="<?= $frage ?>-hilfe"<?= in_array($frage, $geprueft, true) ? ' checked' : '' ?>> <?= $text ?></label><p class="hilfe" id="<?= $frage ?>-hilfe"><?= $erklaerung ?></p></div>
<?php endforeach;
    endif; ?>
    <p>Danach ist das ganze Jahr gesperrt. Das Backend speichert den Abschluss<?= $jahr['gewinn'] === 'bilanz' ? ' mit Bilanz' : ' mit EÜR' ?> und allen Salden und überträgt Gewinn, Entnahmen und Einlagen im neuen Jahr ins Eigenkapital.<?= $bereit && $hinweise ? ' ' . ($hinweise === 1 ? 'Ein Hinweis ist' : $hinweise . ' Hinweise sind') . ' noch offen.' : '' ?></p>
    <button class="knopf" name="aktion" value="abschliessen"<?= $bereit ? '' : ' disabled' ?>>Jahr abschließen</button>
</form>
<?php elseif ($jahr['ende'] < date('Y-m-d')): ?>
<p class="hilfe">Abschließen darf jemand anderes aus deinem Team.</p>
<?php endif; ?>
<div class="knopfreihe">
<?php if (darf('herunterladen')): ?>
    <a class="knopf zweitrangig" href="/admin/abschlusspdf.php?jahr=<?= $jahr['id'] ?>"><?= symbol('download') ?>Vorläufiges PDF</a>
<?php endif; ?>
    <a class="knopf zweitrangig" href="/admin/<?= $bericht[0] ?>?jahr=<?= $jahr['id'] ?>"><?= $bericht[1] ?></a>
</div>
<?php endif;
$alte = array_filter($abschluesse, fn (array $alt): bool => $alt['jahr'] === $jahr['id'] && $alt['geoeffnet'] !== null);
if ($alte): ?>
<section class="karte">
    <h2>Frühere Fassungen</h2>
    <ul class="liste">
<?php foreach ($alte as $alt):
        $inhalt = '<span class="haupt"><strong>Fassung ' . $alt['fassung'] . ' vom ' . date('d.m.Y', $alt['zeit']) . '</strong><span class="hilfe">Wieder geöffnet am ' . date('d.m.Y', $alt['geoeffnet']) . ' von ' . e($alt['geoeffnet_von']) . ': ' . e($alt['grund']) . '</span></span>'; ?>
        <li><?= darf('herunterladen') ? '<a class="zeile" href="/admin/abschlusspdf.php?id=' . $alt['id'] . '">' . $inhalt . symbol('download') . '</a>' : '<span class="zeile">' . $inhalt . '</span>' ?></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif;
admin_fuss();
