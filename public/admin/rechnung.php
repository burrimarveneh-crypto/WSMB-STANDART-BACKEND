<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(bereich: 'rechnungen');

$rechnung = rechnung_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/rechnungen.php');
$id = $rechnung['id'];
if (aus_adresse('art') !== '') {
    anmeldung_verlangen(bereich: 'herunterladen');
    rechnung_senden($rechnung, aus_adresse('art'));
}
$r = $rechnung['inhalt'];
$adresse = '/admin/rechnung.php?id=' . $id;
$offen = rechnung_offen($rechnung);
$felder = [
    'betrag' => ['Betrag in Euro', 'text', 'pflicht' => true, 'muster' => ['/^(\d{1,3}(\.\d{3}){1,2}|\d{1,8})(,\d{1,2})?$/D', 'Bitte einen Betrag wie 49,90 eingeben.']],
    'tag' => ['Datum', 'datum', 'pflicht' => true],
    'art' => ['Art', 'auswahl', 'optionen' => ZAHLUNGSARTEN, 'pflicht' => true, 'hilfe' => '„Rückzahlung“, wenn du dem Kunden Geld zurückgibst.'],
];
$werte = ['betrag' => betrag_text(abs($offen)), 'tag' => date('Y-m-d'), 'art' => $offen < 0 ? 'Rückzahlung' : 'Überweisung'];
$fehler = [];
$protokollieren = fn (string $aktion) => protokollieren($aktion, 'Rechnung ' . $rechnung['nummer']);

switch (eingabe('aktion')) {
    case 'zahlung':
        [$werte, $fehler] = felder_pruefen($felder, $_POST);
        if (!$fehler && ($cent = betrag_in_cent($werte['betrag'])) === 0) {
            $fehler['betrag'] = 'Bitte einen Betrag eingeben.';
        }
        if (!$fehler && $werte['tag'] > date('Y-m-d')) {
            $fehler['tag'] = 'Das Datum liegt in der Zukunft.';
        }
        if (!$fehler) {
            abfrage('INSERT INTO zahlungen (rechnung, tag, betrag, art, wer, zeit) VALUES (?, ?, ?, ?, ?, ?)', [$id, $werte['tag'], $werte['art'] === 'Rückzahlung' ? -$cent : $cent, $werte['art'], $benutzer['name'], time()]);
            $protokollieren('Zahlung eingetragen');
            hinweis_setzen('Die Zahlung ist eingetragen.');
            weiterleiten($adresse);
        }
        break;
    case 'zahlung-weg':
        // Was ein Zahlungsanbieter gemeldet hat, bleibt stehen.
        abfrage('DELETE FROM zahlungen WHERE id = ? AND rechnung = ? AND art IN (' . implode(', ', array_fill(0, count(ZAHLUNGSARTEN), '?')) . ')', [(int) eingabe('zahlung'), $id, ...ZAHLUNGSARTEN]);
        $protokollieren('Zahlung gelöscht');
        weiterleiten($adresse);
    case 'verschicken':
    case 'erinnern':
        $erinnern = eingabe('aktion') === 'erinnern';
        if (!$erinnern || rechnung_mahnbar($rechnung)) {
            $problem = rechnung_verschicken($rechnung, $erinnern);
            $protokollieren($erinnern ? 'Zahlungserinnerung verschickt' : 'Rechnung verschickt');
            hinweis_setzen($problem === null ? ($erinnern ? 'Die Zahlungserinnerung ist verschickt.' : 'Die Rechnung ist verschickt.') : 'Das hat nicht geklappt. ' . $problem);
        }
        weiterleiten($adresse);
    case 'abbuchen':
        $problem = $rechnung['vertrag'] && !$rechnung['storno_zu'] ? einzug_erneut($rechnung) : 'Das geht hier nicht.';
        $protokollieren('Abbuchung ausgelöst');
        hinweis_setzen($problem === null ? 'Die Abbuchung ist beauftragt.' : 'Das hat nicht geklappt. ' . $problem);
        weiterleiten($adresse);
    case 'erstatten':
        $abbuchung = abfrage('SELECT * FROM abbuchungen WHERE id = ? AND rechnung = ?', [(int) eingabe('abbuchung'), $id])->fetch();
        $cent = preg_match('/^\d{1,8}(,\d{1,2})?$/D', eingabe('erstattung')) ? betrag_in_cent(eingabe('erstattung')) : 0;
        $problem = $abbuchung && eingabe('sicher') === '1' ? zahlung_erstatten($abbuchung, (int) $cent) : 'Bitte Betrag und Häkchen prüfen.';
        $protokollieren($problem === null ? 'Geld über Stripe zurückgezahlt' : 'Rückzahlung über Stripe nicht möglich');
        hinweis_setzen($problem === null ? 'Die Rückzahlung ist beauftragt.' : 'Das hat nicht geklappt. ' . $problem);
        weiterleiten($adresse);
    case 'stornieren':
        $neue = rechnung_stornieren($id, eingabe('neu') === '1');
        if ($neue) {
            $protokollieren('Rechnung storniert');
            foreach (mail_einstellungen() === null ? [] : $neue as $nummer) {
                rechnung_verschicken(rechnung_laden($nummer));
            }
            $zu_viel = -rechnung_offen(rechnung_laden($id));
            hinweis_setzen('Die Rechnung ist storniert.' . (count($neue) > 1 ? ' Die neue Rechnung ist geschrieben.' : (eingabe('neu') === '1' ? ' Eine neue ist nicht entstanden: Der Vertrag ist für diesen Zeitraum zu Ende oder es fehlen Angaben.' : ''))
                . ($zu_viel > 0 ? ' Auf der stornierten Rechnung ' . $rechnung['nummer'] . ' liegen noch ' . euro($zu_viel) . ' des Kunden. Zahle sie dort zurück.' : ''));
            weiterleiten('/admin/rechnung.php?id=' . end($neue));
        }
        weiterleiten($adresse);
}

$stand = rechnung_stand($rechnung);
$zahlungen = abfrage('SELECT * FROM zahlungen WHERE rechnung = ? ORDER BY tag, id', [$id])->fetchAll();
$andere = $rechnung['storno_zu'] ? rechnung_laden($rechnung['storno_zu']) : (rechnungen_laden('storno_zu = ?', [$id])[0] ?? null);
$abbuchungen = abfrage('SELECT * FROM abbuchungen WHERE rechnung = ? ORDER BY id DESC', [$id])->fetchAll();
$laeuft = in_array($rechnung['abbuchung'], ['geplant', 'laeuft'], true);
$einzug = $rechnung['vertrag'] ? einzug_laden($rechnung['vertrag']) : null;
$abbuchbar = $offen > 0 && !$laeuft && stripe_verbunden($rechnung['konto']) && $einzug && $einzug['mittel'] !== '' && $einzug['konto'] === $rechnung['konto'];
$hindernis = $offen > 0 && !$laeuft && $rechnung['einzug'] ? abbuchung_hindernis($rechnung) : null;
$fehlt_xml = $r['empfaenger']['firma'] && $rechnung['xml'] === '' ? erechnung_fehlt($r['absender'], $r['empfaenger']) : [];
admin_kopf(($rechnung['storno_zu'] ? 'Stornorechnung ' : 'Rechnung ') . $rechnung['nummer'], zurueck: $rechnung['kunde'] ? [kunde_adresse($rechnung['kunde'], 'rechnungen'), 'Zurück zur Akte'] : ['/admin/rechnungen.php', 'Zurück zu den Rechnungen']);
fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
if ($stand === 'Guthaben'): ?>
<p class="meldung fehler">Hier sind <?= euro(-$offen) ?> zu viel bezahlt. Zahle den Betrag zurück und trage ihn unten als „Rückzahlung“ ein.</p>
<?php endif; ?>
<section class="karte">
    <h2><?= e($r['empfaenger']['name']) ?><?= rechnung_marker($stand) ?></h2>
    <dl class="angaben spalten">
<?php foreach (array_filter([
    'Gesamtbetrag' => euro($rechnung['summe']),
    'Davon Umsatzsteuer' => $r['satz'] ? euro($r['steuer']) . ' (' . $r['satz'] . ' %)' : '',
    'Noch offen' => $offen > 0 && $offen !== $rechnung['summe'] ? euro($offen) : '',
    'Datum' => tag_text($rechnung['datum']),
    'Zeitraum' => rechnungszeitraum($r),
    'Konto' => $rechnung['konto'] ? konto_laden($rechnung['konto'])['name'] : iban_text($r['absender']['iban']),
    $rechnung['einzug'] ? 'Wird abgebucht am' : 'Zu zahlen bis' => $rechnung['storno_zu'] ? '' : tag_text($rechnung['faellig']),
    'Verschickt' => $rechnung['verschickt_am'] ? date('d.m.Y, H:i', $rechnung['verschickt_am']) . ' Uhr' : 'Noch nicht',
    'Zuletzt erinnert' => $rechnung['erinnert_am'] ? date('d.m.Y', $rechnung['erinnert_am']) : '',
]) as $name => $wert): ?>
        <div><dt><?= $name ?></dt><dd><?= e($wert) ?></dd></div>
<?php endforeach; ?>
<?php if ($andere): ?>
        <div><dt><?= $rechnung['storno_zu'] ? 'Hebt auf' : 'Storniert mit' ?></dt><dd><a href="/admin/rechnung.php?id=<?= $andere['id'] ?>"><?= e($andere['nummer']) ?></a></dd></div>
<?php endif; ?>
    </dl>
<?php if ($stand === 'Nicht bezahlt'): ?>
    <p class="meldung fehler">Die Abbuchung hat nicht geklappt. <?= e($rechnung['abbuchung_grund']) ?></p>
<?php elseif ($hindernis !== null): ?>
    <p class="meldung fehler">Wird nicht abgebucht. <?= e($hindernis) ?></p>
<?php endif; ?>
<?php if ($rechnung['mail_fehler'] !== ''): ?>
    <p class="meldung fehler">Die E-Mail ging nicht raus: <?= e($rechnung['mail_fehler']) ?></p>
<?php endif; ?>
<?php if ($fehlt_xml): ?>
    <p class="hilfe">Diese Rechnung gibt es nur als PDF. Für die nächste E-Rechnung an diese Firma fehlt: <?= e(implode(', ', $fehlt_xml)) ?>.</p>
<?php endif; ?>
    <form method="post" class="knopfreihe" data-sofort>
        <?= csrf_feld() ?>
<?php if (darf('herunterladen')): ?>
        <a class="knopf" href="<?= $adresse ?>&amp;art=pdf" target="_blank" rel="noopener"><?= symbol('ansehen') ?>PDF ansehen</a>
<?php if ($rechnung['xml'] !== ''): ?>
        <a class="knopf zweitrangig" href="<?= $adresse ?>&amp;art=xml">E-Rechnung</a>
<?php endif; ?>
<?php endif; ?>
<?php if ($rechnung['kunde']): ?>
<?php if (rechnung_mahnbar($rechnung)): ?>
        <button class="knopf zweitrangig" name="aktion" value="erinnern">Zahlungserinnerung schicken</button>
<?php endif; ?>
        <button class="knopf zweitrangig" name="aktion" value="verschicken"><?= $rechnung['verschickt_am'] ? 'Noch einmal schicken' : 'Per E-Mail schicken' ?></button>
<?php endif; ?>
    </form>
</section>
<?php if (!$rechnung['storno_zu']): ?>
<section class="karte" id="zahlungen">
    <h2>Zahlungen</h2>
<?php if ($laeuft): ?>
    <p><?= euro($abbuchungen[0]['betrag']) ?> werden gerade abgebucht. Bei einer Lastschrift dauert das bis zu etwa einer Woche.<?= $abbuchungen[0]['test'] ? ' Testmodus, es fließt kein echtes Geld.' : '' ?></p>
<?php endif; ?>
<?php if ($abbuchbar): ?>
    <form method="post" class="knopfreihe" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf" name="aktion" value="abbuchen"><?= euro($offen) ?> <?= $abbuchungen ? 'noch einmal' : 'jetzt' ?> abbuchen</button>
    </form>
<?php endif; ?>
<?php if ($zahlungen): ?>
    <ul class="akte">
<?php foreach ($zahlungen as $zahlung): ?>
        <li><div><strong><?= euro($zahlung['betrag']) ?></strong><br><span class="hilfe"><?= tag_text($zahlung['tag']) ?>, <?= e($zahlung['art']) ?>, eingetragen von <?= e($zahlung['wer']) ?></span></div>
<?php if (in_array($zahlung['art'], ZAHLUNGSARTEN, true)): ?>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="zahlung" value="<?= $zahlung['id'] ?>">
                <button class="knopf klein zweitrangig weg" name="aktion" value="zahlung-weg" aria-label="Zahlung vom <?= tag_text($zahlung['tag']) ?> löschen"><?= symbol('loeschen') ?>Löschen</button>
            </form>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <form method="post" action="<?= $adresse ?>#zahlungen" novalidate>
        <?= csrf_feld() ?>
        <div class="nebeneinander">
<?php felder_ausgeben($felder, $werte, $fehler); ?>
        </div>
        <button class="knopf<?= $offen === 0 || $abbuchbar || $laeuft ? ' zweitrangig' : '' ?>" name="aktion" value="zahlung">Zahlung eintragen</button>
    </form>
</section>
<?php foreach (stripe_verbunden($rechnung['konto']) ? array_filter($abbuchungen, fn (array $a): bool => erstattbar($a) > 0) : [] as $abbuchung): ?>
<details class="karte"<?= $stand === 'Guthaben' ? ' open' : '' ?>>
    <summary>Geld über Stripe zurückzahlen</summary>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <input type="hidden" name="abbuchung" value="<?= $abbuchung['id'] ?>">
<?php formularfeld('erstattung', 'Betrag in Euro', str_replace('.', '', betrag_text($offen < 0 ? min(-$offen, erstattbar($abbuchung)) : erstattbar($abbuchung))), ['pflicht' => true, 'hilfe' => 'Höchstens ' . euro(erstattbar($abbuchung)) . '. Das Geld geht auf dem Weg zurück, auf dem es kam.']);
schalter('sicher', 'Ja, dieses Geld zurückzahlen', false); ?>
        <button class="knopf gefahr" name="aktion" value="erstatten">Zurückzahlen</button>
    </form>
</details>
<?php endforeach; ?>
<?php if ($rechnung['storniert'] === null && !$laeuft): ?>
<details class="karte">
    <summary>Rechnung stornieren</summary>
    <p>Eine ausgestellte Rechnung lässt sich nicht ändern oder löschen. Stimmt etwas nicht, hebst du sie mit einer Stornorechnung auf. Der Kunde bekommt sie per E-Mail.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
<?php if ($rechnung['vertrag']) {
    schalter('neu', 'Gleich neu schreiben, mit den heutigen Angaben aus Akte und Vertrag', false, 'Zum Beispiel, wenn die Anschrift oder der Betrag falsch war. Ändere das vorher dort.');
} ?>
        <button class="knopf gefahr" name="aktion" value="stornieren">Stornieren</button>
    </form>
</details>
<?php endif; ?>
<?php endif;
admin_fuss();
