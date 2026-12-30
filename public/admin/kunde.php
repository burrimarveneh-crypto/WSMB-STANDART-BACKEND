<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(bereich: 'kunden');

$kunde = kunde_aus_adresse();
$id = $kunde['id'];
$notizfeld = ['Neue Notiz', 'mehrzeilig', 'pflicht' => true, 'max' => NOTIZ_MAX];
$notiz = '';
$notizfehler = $dateifehler = $loeschfehler = $nachrichtfehler = null;
$nachrichtfeld = ['Antwort oder neue Nachricht', 'mehrzeilig', 'pflicht' => true, 'max' => KUNDENNACHRICHT_MAX];
$nachricht = '';
if (in_array(eingabe('aktion'), ['einladen', 'sperren', 'zugang-loeschen', 'antworten', 'gelesen', 'daten-uebernehmen', 'daten-verwerfen', 'freigeben'], true)) {
    anmeldung_verlangen(bereich: 'kundenbereich');
}

switch (eingabe('aktion')) {
    case 'notiz':
        [$notiz, $notizfehler] = feld_pruefen($notizfeld, eingabe('notiz'));
        if ($notizfehler === null) {
            notiz_anlegen($id, $notiz, $benutzer['name']);
            akte_protokollieren('Akte geändert', $id);
            hinweis_setzen('Die Notiz ist gespeichert.');
            weiterleiten(kunde_adresse($id, 'notizen'));
        }
        break;
    case 'anheften':
        abfrage('UPDATE kundennotizen SET angeheftet = 1 - angeheftet WHERE id = ? AND kunde = ?', [(int) eingabe('notiz'), $id]);
        weiterleiten(kunde_adresse($id, 'notizen'));
    case 'anfrage':
        $anfrage = darf('anfragen') ? anfrage_laden((int) eingabe('anfrage')) : null;
        if ($anfrage) {
            anfrage_uebernehmen($id, $anfrage, $benutzer['name']);
            akte_protokollieren('Akte geändert', $id);
            hinweis_setzen('Die Anfrage steht jetzt als Notiz in der Akte.');
        }
        weiterleiten(kunde_adresse($id, 'notizen'));
    case 'datei':
        anmeldung_verlangen(bereich: 'hochladen');
        [$datei, $dateifehler] = datei_aus_formular('datei');
        if ($datei) {
            datei_ablegen(kundendatei_bezug($id, bin2hex(random_bytes(8))), $datei);
            akte_protokollieren('Datei in Akte abgelegt', $id);
            hinweis_setzen('Die Datei ist gespeichert.');
            weiterleiten(kunde_adresse($id, 'dateien'));
        }
        $dateifehler ??= 'Bitte eine Datei auswählen.';
        break;
    case 'datei-loeschen':
        $bezug = kundendatei_bezug($id, eingabe('datei'));
        if (in_array($bezug, array_column(kundendateien($id), 'bezug'), true)) {
            datei_loeschen($bezug);
            akte_protokollieren('Datei aus Akte gelöscht', $id);
            hinweis_setzen('Die Datei ist gelöscht.');
        }
        weiterleiten(kunde_adresse($id, 'dateien'));
    case 'freigeben':
        $bezug = kundendatei_bezug($id, eingabe('datei'));
        if (in_array($bezug, array_column(kundendateien($id), 'bezug'), true)) {
            datei_freigeben($bezug, eingabe('an') === '1');
            akte_protokollieren(eingabe('an') === '1' ? 'Datei für den Kundenbereich freigegeben' : 'Freigabe einer Datei beendet', $id);
        }
        weiterleiten(kunde_adresse($id, 'dateien'));
    case 'einladen':
        if (isset(kunde_personen($kunde)[eingabe('email')]) && kundenbereich_aktiv()) {
            hinweis_setzen(kunde_einladen($kunde, eingabe('email')));
            akte_protokollieren('Zum Kundenbereich eingeladen', $id);
        }
        weiterleiten(kunde_adresse($id, 'kundenbereich'));
    case 'sperren':
        abfrage('UPDATE kundenzugaenge SET gesperrt = 1 - gesperrt WHERE id = ? AND kunde = ?', [(int) eingabe('zugang'), $id]);
        abfrage('DELETE FROM kundensitzungen WHERE zugang = ?', [(int) eingabe('zugang')]);
        akte_protokollieren('Zugang zum Kundenbereich gesperrt oder entsperrt', $id);
        weiterleiten(kunde_adresse($id, 'kundenbereich'));
    case 'zugang-loeschen':
        abfrage('DELETE FROM kundenzugaenge WHERE id = ? AND kunde = ?', [(int) eingabe('zugang'), $id]);
        akte_protokollieren('Zugang zum Kundenbereich gelöscht', $id);
        hinweis_setzen('Der Zugang ist gelöscht.');
        weiterleiten(kunde_adresse($id, 'kundenbereich'));
    case 'antworten':
        [$nachricht, $nachrichtfehler] = feld_pruefen($nachrichtfeld, eingabe('nachricht'));
        if ($nachrichtfehler === null) {
            abfrage('UPDATE kundennachrichten SET gelesen = 1 WHERE kunde = ? AND id <= ?', [$id, (int) eingabe('bis')]);
            hinweis_setzen(kunde_antworten($kunde, $benutzer['name'], $nachricht));
            akte_protokollieren('Nachricht im Kundenbereich geschrieben', $id);
            weiterleiten(kunde_adresse($id, 'nachrichten'));
        }
        break;
    case 'gelesen':
        // Nur, was beim Öffnen der Seite schon da war.
        abfrage('UPDATE kundennachrichten SET gelesen = 1 WHERE kunde = ? AND id <= ?', [$id, (int) eingabe('bis')]);
        weiterleiten(kunde_adresse($id, 'nachrichten'));
    case 'daten-uebernehmen':
    case 'daten-verwerfen':
        $vorschlag = kundenaenderung($id);
        // Entschieden wird nur über den Vorschlag, der zu sehen war.
        if ($vorschlag && (string) $vorschlag['zeit'] === eingabe('zeit')) {
            if (eingabe('aktion') === 'daten-uebernehmen') {
                kontaktdaten_uebernehmen($kunde, $vorschlag['werte']);
                akte_protokollieren('Akte geändert', $id);
                hinweis_setzen('Die neuen Kontaktdaten stehen in der Akte.');
            } else {
                abfrage('DELETE FROM kundenaenderungen WHERE kunde = ?', [$id]);
                hinweis_setzen('Der Vorschlag ist verworfen. Die Akte bleibt, wie sie ist.');
            }
        } else {
            hinweis_setzen('Der Vorschlag hat sich inzwischen geändert. Bitte sieh ihn dir noch einmal an.');
        }
        weiterleiten(kunde_adresse($id, 'kundenbereich'));
    case 'loeschen':
        if (!akte_vollstaendig_sichtbar($kunde)) {
            weiterleiten(kunde_adresse($id, 'datenschutz'));
        }
        if (eingabe('sicher') === '1') {
            kunde_loeschen($id, eingabe('mit_anfragen') === '1' && darf('anfragen') ? array_column(anfragen_zum_kunden($kunde), 'id') : []);
            akte_protokollieren('Akte gelöscht', $id);
            hinweis_setzen('Die Akte ist gelöscht.');
            weiterleiten('/admin/kunden.php');
        }
        $loeschfehler = 'Noch nicht gelöscht. Bitte bestätige zuerst mit dem Häkchen.';
}

$name = kunde_name($kunde);
$partner = ansprechpartner($id);
$notizen = kundennotizen($id);
$dateien = kundendateien($id);
$vertraege = darf('vertraege') ? vertraege_laden($id) : [];
$anfragen = darf('anfragen') ? anfragen_zum_kunden($kunde) : [];
$weg = aus_adresse('weg');
$telefon = fn (string $nummer): string => $nummer === '' ? '' : '<a href="tel:' . e(preg_replace('/[^+0-9]/', '', $nummer)) . '">' . e($nummer) . '</a>';
$email = fn (string $adresse): string => $adresse === '' ? '' : '<a href="mailto:' . e(rawurlencode($adresse)) . '">' . e($adresse) . '</a>';

admin_kopf($name, zurueck: ['/admin/kunden.php', 'Zurück zur Liste'], aktion: '<a class="knopf zweitrangig" href="/admin/kunde-bearbeiten.php?id=' . $id . '">' . symbol('design') . 'Angaben ändern</a>');
fehlermeldung($notizfehler || $dateifehler || $nachrichtfehler ? 'Noch nicht gespeichert. Bitte prüfe das markierte Feld.' : $loeschfehler);
?>
<section class="karte">
    <h2>Nr. <?= kundennummer($id) ?><?= status_marker($kunde['status']) ?></h2>
    <dl class="angaben spalten">
<?php foreach (array_filter([
    'Art' => e($kunde['art']),
    'Kontaktperson' => $kunde['art'] === 'Firma' ? e(trim($kunde['vorname'] . ' ' . $kunde['nachname'])) : '',
    'E-Mail' => $email($kunde['email']),
    'Telefon' => $telefon($kunde['telefon']),
    'Handy' => $telefon($kunde['mobil']),
    'Anschrift' => nl2br(e(implode("\n", array_filter([$kunde['strasse'], trim($kunde['plz'] . ' ' . $kunde['ort']), $kunde['land']])))),
]) as $titel => $html): ?>
        <div><dt><?= $titel ?></dt><dd><?= $html ?></dd></div>
<?php endforeach; ?>
    </dl>
</section>
<?php if ($partner || $kunde['art'] === 'Firma'): ?>
<section class="karte" id="ansprechpartner">
    <h2>Ansprechpartner<a class="knopf klein zweitrangig" href="/admin/ansprechpartner.php?kunde=<?= $id ?>"><?= symbol('plus') ?>Hinzufügen</a></h2>
<?php if (!$partner): ?>
    <p class="hilfe">Noch keine weiteren Personen eingetragen.</p>
<?php else: ?>
    <ul class="akte">
<?php foreach ($partner as $person): ?>
        <li><div><strong><?= e($person['name']) ?></strong><?= $person['funktion'] === '' ? '' : ' <span class="hilfe">' . e($person['funktion']) . '</span>' ?><br><?= implode(', ', array_filter([$email($person['email']), $telefon($person['telefon'])])) ?></div>
            <a class="knopf klein zweitrangig" href="/admin/ansprechpartner.php?kunde=<?= $id ?>&amp;id=<?= $person['id'] ?>" aria-label="<?= e($person['name']) ?> ändern">Ändern</a></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<?php endif; ?>
<?php if (darf('vertraege')): ?>
<section class="karte" id="vertraege">
    <h2>Verträge<a class="knopf klein zweitrangig" href="/admin/vertrag-bearbeiten.php?kunde=<?= $id ?>"><?= symbol('plus') ?>Hinzufügen</a></h2>
<?php $vertraege ? vertragsliste($vertraege, false) : print '<p class="hilfe">Noch keine Verträge eingetragen.</p>'; ?>
</section>
<?php endif; ?>
<?php if (darf('termine')): $termine = termine_zum_kunden($kunde); ?>
<section class="karte" id="termine">
    <h2>Termine<a class="knopf klein zweitrangig" href="/admin/termin-bearbeiten.php?kunde=<?= $id ?>"><?= symbol('plus') ?>Hinzufügen</a></h2>
<?php $termine ? terminliste($termine) : print '<p class="hilfe">Noch keine Termine eingetragen.</p>'; ?>
</section>
<?php endif; ?>
<?php if (darf('vertraege') && ($lose = abfrage('SELECT * FROM kuendigungen WHERE kunde = ? AND vertrag IS NULL ORDER BY id DESC', [$id])->fetchAll())): ?>
<details class="karte">
    <summary>Kündigungen zu gelöschten Verträgen</summary>
    <ul class="akte">
<?php foreach ($lose as $beleg): ?>
        <li><div><p><?= nl2br(e($beleg['text'])) ?></p></div></li>
<?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
<?php if (darf('rechnungen') && ($rechnungen = rechnungen_laden('kunde = ?', [$id]))): ?>
<section class="karte" id="rechnungen">
    <h2>Rechnungen</h2>
<?php rechnungsliste($rechnungen, false); ?>
</section>
<?php endif; ?>
<?php if (darf('kundenbereich')) { require __DIR__ . '/../app/kundenbereich_akte.php'; } ?>
<section class="karte" id="notizen">
    <h2>Notizen</h2>
    <form method="post" novalidate>
        <?= csrf_feld() ?>
<?php formularfeld('notiz', $notizfeld[0], $notiz, ['typ' => 'mehrzeilig', 'pflicht' => true, 'fehler' => $notizfehler]); ?>
        <button class="knopf" name="aktion" value="notiz">Notiz speichern</button>
    </form>
<?php if ($notizen): ?>
    <ul class="akte notizen">
<?php foreach ($notizen as $eintrag): ?>
        <li<?= $eintrag['angeheftet'] ? ' class="angeheftet"' : '' ?>>
            <div><p class="hilfe"><?= $eintrag['angeheftet'] ? '<strong>Angeheftet</strong>, ' : '' ?><?= e($eintrag['wer']) ?>, <?= date('d.m.Y, H:i', $eintrag['zeit']) ?> Uhr<?= $eintrag['geaendert_am'] ? ', geändert am ' . date('d.m.Y', $eintrag['geaendert_am']) : '' ?></p>
                <p><?= nl2br(e($eintrag['text'])) ?></p></div>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="notiz" value="<?= $eintrag['id'] ?>">
                <button class="knopf klein zweitrangig" name="aktion" value="anheften"><?= $eintrag['angeheftet'] ? 'Lösen' : 'Anheften' ?></button>
                <a class="knopf klein zweitrangig" href="/admin/kundennotiz.php?id=<?= $eintrag['id'] ?>">Ändern</a>
            </form>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<section class="karte" id="dateien">
    <h2>Dateien</h2>
<?php if ($dateien): ?>
    <ul class="akte">
<?php foreach ($dateien as $datei): $schluessel = basename($datei['bezug']); $ziel = '/admin/kundendatei.php?kunde=' . $id . '&amp;datei=' . $schluessel; ?>
        <li><div><?= darf('herunterladen') ? '<a href="' . $ziel . '" target="_blank" rel="noopener">' . e($datei['name']) . '</a>' : '<strong>' . e($datei['name']) . '</strong>' ?>
                <span class="hilfe"><?= datei_groesse($datei['groesse']) ?>, <?= date('d.m.Y', $datei['erstellt_am']) ?><?= $datei['freigegeben'] ? ', im Kundenbereich sichtbar' : '' ?></span></div>
<?php if ($weg === $schluessel): ?>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="datei" value="<?= $schluessel ?>">
                <button class="knopf klein gefahr" name="aktion" value="datei-loeschen">Endgültig löschen</button>
                <a class="knopf klein zweitrangig" href="<?= kunde_adresse($id, 'dateien') ?>">Behalten</a>
            </form>
<?php else: ?>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
<?php if (darf('kundenbereich')): ?>
                <input type="hidden" name="datei" value="<?= $schluessel ?>">
                <input type="hidden" name="an" value="<?= $datei['freigegeben'] ? '0' : '1' ?>">
                <button class="knopf klein zweitrangig" name="aktion" value="freigeben" aria-label="<?= e($datei['name']) ?> <?= $datei['freigegeben'] ? 'im Kundenbereich ausblenden' : 'im Kundenbereich zeigen' ?>"><?= $datei['freigegeben'] ? 'Ausblenden' : 'Freigeben' ?></button>
<?php endif; ?>
                <a class="knopf klein zweitrangig weg" href="<?= e('/admin/kunde.php?id=' . $id . '&weg=' . $schluessel . '#dateien') ?>" aria-label="<?= e($datei['name']) ?> löschen"><?= symbol('loeschen') ?>Löschen</a>
            </form>
<?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php elseif (!darf('hochladen')): ?>
    <p class="hilfe">Noch keine Dateien. Hochladen ist für dich nicht freigegeben.</p>
<?php endif; ?>
<?php if (darf('hochladen')): ?>
    <form method="post" enctype="multipart/form-data">
        <?= csrf_feld() ?>
<?php dateifeld('datei', 'Datei hinzufügen', null, '', ['fehler' => $dateifehler, 'pflicht' => true]); ?>
        <button class="knopf" name="aktion" value="datei">Hochladen</button>
    </form>
<?php endif; ?>
</section>
<?php if ($anfragen): ?>
<section class="karte">
    <h2>Anfragen über die Website</h2>
    <ul class="akte">
<?php foreach ($anfragen as $anfrage): ?>
        <li><div><strong><?= e($anfrage['formular']) ?></strong> <span class="hilfe"><?= date('d.m.Y, H:i', $anfrage['zeit']) ?> Uhr</span></div>
            <a class="knopf klein zweitrangig" href="/admin/anfrage.php?id=<?= $anfrage['id'] ?>">Ansehen</a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php $alles = akte_vollstaendig_sichtbar($kunde); ?>
<details class="karte" id="datenschutz"<?= $loeschfehler ? ' open' : '' ?>>
    <summary>Auskunft und Löschen</summary>
<?php if (!$alles): ?>
    <p>Zu dieser Akte gibt es Daten, die für dich nicht freigegeben sind. Auskunft und Löschen kann nur, wer auch Verträge, Anfragen, Termine, Rechnungen und den Kundenbereich sehen darf.</p>
<?php else: ?>
<?php if (darf('herunterladen')): ?>
    <div class="abschnitt">
        <h3>Auskunft</h3>
        <p>Enthält alles, was hier gespeichert ist, auch Notizen und Dateien. Sieh sie dir an, bevor du sie weitergibst: Angaben über andere Personen gehören nicht hinein.</p>
        <a class="knopf zweitrangig" href="/admin/kunde-auskunft.php?id=<?= $id ?>"><?= symbol('download') ?>Auskunft herunterladen</a>
    </div>
<?php endif; ?>
    <form method="post" class="abschnitt" data-sofort>
        <h3>Endgültig löschen</h3>
        <?= csrf_feld() ?>
        <p>Löscht die Akte mit allen Notizen, Dateien, Verträgen, Terminen, Nachrichten und Zugängen. Rechnungen bleiben unter „Rechnungen“ gespeichert, bis die gesetzliche Frist von <?= RECHNUNG_JAHRE ?> Jahren vorbei ist. Das lässt sich nicht rückgängig machen. In den automatischen Sicherungen sind die Daten noch <?= SICHERUNG_TAGE ?> Tage enthalten.</p>
<?php if ($vertraege): ?>
        <p class="meldung fehler">Es gibt Verträge. Geschäftliche Unterlagen musst du oft 6 bis 10 Jahre aufbewahren. Lade sie vorher herunter oder setze den Status auf „Ehemalig“, statt zu löschen.</p>
<?php endif; ?>
<?php if ($anfragen) { schalter('mit_anfragen', count($anfragen) === 1 ? 'Auch die Anfrage über die Website löschen' : 'Auch die ' . count($anfragen) . ' Anfragen über die Website löschen', true); } ?>
<?php schalter('sicher', 'Ja, alles zu „' . $name . '“ löschen', false); ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
<?php endif; ?>
</details>
<?php admin_fuss();
