<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Die Anlage EÜR eines Geschäftsjahrs. Mit kz die Buchungen hinter einer Zeile.
$jahre = buchjahre($firma['id']);
$jahr = buch_zeitraum($firma['id'])['jahr'];
if (eingabe('aktion') === 'zuordnen') {
    anmeldung_verlangen(bereich: 'festschreiben');
    $problem = buch_versuchen(fn () => euer_jahr_waehlen($firma['id'], (int) eingabe('buchung'), (int) eingabe('gilt')));
    hinweis_setzen($problem ?? 'Gespeichert.');
    weiterleiten('/admin/euer.php?jahr=' . $jahr['id'] . '#wechsel');
}
$euer = euer_berechnen($firma['id'], $jahr);
$konten = buchkonten($firma['id']);
$kz = aus_adresse('kz');
if (isset($euer['felder'][$kz])) {
    $buchungen = [];
    foreach ($euer['bewegungen'] as $bewegung) {
        if ($bewegung['feld'] === $kz) {
            $buchungen[$bewegung['buchung']] = ($buchungen[$bewegung['buchung']] ?? 0) + $bewegung['betrag'];
        }
    }
    admin_kopf(EUER_FELDER[$kz][2] . ', ' . buchjahr_name($jahr), zurueck: ['/admin/euer.php?jahr=' . $jahr['id'], 'Zurück zur EÜR']);
    buchungsliste($firma['id'], $buchungen, '/admin/euer.php', ['jahr' => $jahr['id'], 'kz' => $kz]);
    admin_fuss();
    exit;
}
$mit_zeilen = $jahr['ende'] === '2025-12-31';
$entwuerfe = buchentwuerfe_zahl($firma['id'], $jahr['beginn'], $jahr['ende']);
$fehlt = array_filter(anlagen_jahr($firma['id'], $jahr), fn (array $eintrag): bool => $eintrag['fehlt']);
$bewirtung = [$euer['felder']['175'] ?? 0, $euer['felder']['165'] ?? 0];
$hinweise = $euer['hinweise'];
admin_kopf('Einnahmenüberschussrechnung', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen']);
if (count($jahre) > 1): ?>
<nav class="zeitraum" aria-label="Geschäftsjahr">
<?php foreach ($jahre as $id => $eines): ?>
    <a href="/admin/euer.php?jahr=<?= $id ?>"<?= $id === $jahr['id'] ? ' aria-current="true"' : '' ?>><?= buchjahr_name($eines) ?></a>
<?php endforeach; ?>
</nav>
<?php endif;
if ($jahr['gewinn'] === 'bilanz'): ?>
<div class="tipp"><p><strong>Dieses Geschäftsjahr rechnet mit einer Bilanz</strong><br>Die EÜR gilt dafür nicht. Du siehst sie hier nur zum Vergleich.</p></div>
<?php endif; ?>
<section class="karte">
    <h2><?= buchjahr_name($jahr) ?></h2>
    <dl class="kennzahlen">
        <div><dt>Einnahmen</dt><dd><?= betrag_text($euer['einnahmen']) ?> €</dd></div>
        <div><dt>Ausgaben</dt><dd><?= betrag_text($euer['ausgaben']) ?> €</dd></div>
        <div><dt><?= $euer['gewinn'] < 0 ? 'Verlust' : 'Gewinn' ?></dt><dd><?= betrag_text(abs($euer['gewinn'])) ?> €</dd></div>
    </dl>
    <p class="hilfe">Hier zählt, wann Geld geflossen ist. Eine Rechnung zählt also erst, wenn sie bezahlt ist. Die Umsatzsteuer gehört dazu, so verlangt es das Formular.</p>
</section>
<?php if ($entwuerfe): ?>
<p class="hilfe"><?= $entwuerfe === 1 ? 'Ein Entwurf ist' : $entwuerfe . ' Entwürfe sind' ?> noch nicht enthalten.</p>
<?php endif;
if ($fehlt): ?>
<div class="tipp">
    <p><strong><?= count($fehlt) === 1 ? 'Eine Abschreibung fehlt' : count($fehlt) . ' Abschreibungen fehlen' ?> noch</strong><br>Ohne sie ist der Gewinn zu hoch.</p>
    <a class="knopf klein" href="/admin/anschaffungen.php?jahr=<?= $jahr['id'] ?>">Ansehen</a>
</div>
<?php endif;
if ($hinweise['konten'] || $hinweise['offen'] || $hinweise['ohne_wirkung'] || $bewirtung[0] > 0 && $bewirtung[1] === 0): ?>
<section class="karte">
    <h2>Bitte prüfen</h2>
<?php if ($hinweise['konten']): ?>
    <p>Diese Konten haben noch keine Zeile und stehen unter „<?= EUER_FELDER['183'][2] ?>“: <?= implode(', ', array_map(fn (int $id): string => (leitet_team() ? '<a href="/admin/kontenplan.php?id=' . $id . '">' : '') . e($konten[$id]['nummer'] . ' ' . $konten[$id]['name']) . (leitet_team() ? '</a>' : ''), $hinweise['konten'])) ?>.</p>
<?php endif;
    if ($hinweise['ohne_wirkung']): ?>
    <p>Diese Bewegungen zählen hier nicht. Stehen darin Einnahmen oder Ausgaben, buche sie auf das richtige Konto um:</p>
    <ul>
<?php foreach ($hinweise['ohne_wirkung'] as $id => $cent): ?>
        <li><a href="/admin/buchkonten.php?id=<?= $id ?>&amp;jahr=<?= $jahr['id'] ?>"><?= e($konten[$id]['nummer'] . ' ' . $konten[$id]['name']) ?></a>, <?= saldo_text($cent) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif;
    if ($bewirtung[0] > 0 && $bewirtung[1] === 0): ?>
    <p>Von einer Bewirtung sind nur 70 % abziehbar. Es ist aber nichts als „nicht abziehbar“ gebucht. Buche 30 % auf das Konto „Bewirtung, nicht abziehbar“ um.</p>
<?php endif;
    if ($hinweise['offen']): ?>
    <p>Bei diesen Buchungen ist vielleicht noch kein Geld geflossen. Sie zählen hier trotzdem mit ihrem Datum:</p>
<?php buchungsliste($firma['id'], array_fill_keys(array_slice($hinweise['offen'], 0, 20), null), '', []);
    endif; ?>
</section>
<?php endif;
foreach (['ein' => 'Einnahmen', 'aus' => 'Ausgaben', 'nicht' => 'Nicht abziehbar, zählt nicht mit', 'privat' => 'Zusätzliche Angaben'] as $gruppe => $titel):
    $zeilen = array_filter(EUER_FELDER, fn (array $feld, int $nummer): bool => $feld[0] === $gruppe && ($euer['felder'][$nummer] ?? 0) !== 0, ARRAY_FILTER_USE_BOTH);
    if (!$zeilen) {
        continue;
    } ?>
<div class="tabelle"><table class="formularwerte<?= $mit_zeilen ? ' mit-zeile' : '' ?>">
    <caption><?= $titel ?></caption>
    <thead><tr><?= $mit_zeilen ? '<th>Zeile</th>' : '' ?><th>Bezeichnung</th><th class="zahl">Betrag</th></tr></thead>
    <tbody>
<?php foreach ($zeilen as $feld => [, $zeile, $name]): ?>
        <tr><?= $mit_zeilen ? '<td>' . $zeile . '</td>' : '' ?><td><a href="/admin/euer.php?jahr=<?= $jahr['id'] ?>&amp;kz=<?= $feld ?>"><?= $name ?></a></td><td class="zahl"><?= betrag_text($euer['felder'][$feld]) ?> <span class="kz"><?= $feld ?></span></td></tr>
<?php endforeach; ?>
    </tbody>
<?php if (in_array($gruppe, ['ein', 'aus'], true)): ?>
    <tfoot><tr><?= $mit_zeilen ? '<th></th>' : '' ?><th>Summe</th><th class="zahl"><?= betrag_text($gruppe === 'ein' ? $euer['einnahmen'] : $euer['ausgaben']) ?> <span class="kz"><?= $gruppe === 'ein' ? 159 : 199 ?></span></th></tr></tfoot>
<?php endif; ?>
</table></div>
<?php endforeach; ?>
<p class="hilfe">Die kleinen Nummern sind die Kennzahlen im Formular. <?= $mit_zeilen ? 'Zeilen und Kennzahlen sind mit dem amtlichen Vordruck für 2025 verglichen.' : 'Verglichen sind sie mit dem amtlichen Vordruck für 2025. In anderen Jahren sind die Zeilen verschoben, achte auf die Bezeichnung.' ?> Nicht enthalten sind zum Beispiel ein häusliches Arbeitszimmer, die private Nutzung eines Fahrzeugs und Sonderabschreibungen, wenn du sie nicht selbst gebucht hast.</p>
<?php if ($euer['wechsel']):
    $texte = array_column(buch_abfrage('SELECT id, text FROM buchungen WHERE id IN (' . implode(', ', array_map(intval(...), array_keys($euer['wechsel']))) . ')')->fetchAll(), 'text', 'id'); ?>
<section class="karte" id="wechsel">
    <h2>Rund um den Jahreswechsel</h2>
    <p>Wiederkehrende Zahlungen wie Miete oder Umsatzsteuer zählen zu dem Jahr, für das sie sind. Das gilt nur, wenn Zahlung und Fälligkeit beide zwischen dem 22. Dezember und dem 10. Januar liegen. Entscheide hier, was zu welchem Jahr gehört.</p>
    <ul class="liste">
<?php foreach ($euer['wechsel'] as $id => $eintrag): ?>
        <li class="zeile">
            <span class="haupt"><strong><a href="/admin/buchung.php?id=<?= $id ?>"><?= e($texte[$id]) ?></a></strong><span class="hilfe"><?= tag_text($eintrag['datum']) ?>, <?= betrag_text($eintrag['betrag']) ?> €</span></span>
<?php if (darf('festschreiben')): ?>
            <form method="post" class="knopfreihe" data-sofort action="/admin/euer.php?jahr=<?= $jahr['id'] ?>">
                <?= buch_felder($firma) ?>
                <input type="hidden" name="buchung" value="<?= $id ?>">
                <select name="gilt" aria-label="Zählt zu welchem Jahr">
<?php foreach (array_unique(array_filter([$eintrag['eigenes'], $eintrag['nachbar']])) as $moeglich): ?>
                    <option value="<?= $moeglich ?>"<?= $moeglich === $eintrag['gilt'] ? ' selected' : '' ?>>Zählt zu <?= buchjahr_name($jahre[$moeglich]) ?></option>
<?php endforeach; ?>
                </select>
                <button class="knopf klein zweitrangig" name="aktion" value="zuordnen">Speichern</button>
            </form>
<?php else: ?>
            <span class="neben">Zählt zu <?= buchjahr_name($jahre[$eintrag['gilt']]) ?></span>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif;
admin_fuss();
