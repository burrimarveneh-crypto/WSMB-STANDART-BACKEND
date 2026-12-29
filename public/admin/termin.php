<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

$termin = termin_laden((int) aus_adresse('id')) ?? weiterleiten('/admin/termine.php');
$id = $termin['id'];
if ($termin['status'] === 'gesperrt') {
    weiterleiten('/admin/zeit-sperren.php?id=' . $id);
}
$nachrichtfeld = ['Nachricht dazu', 'mehrzeilig', 'max' => 1000, 'hilfe' => 'Freiwillig. Steht mit in der E-Mail.'];
$notizfeld = ['Notiz', 'mehrzeilig', 'hilfe' => 'Nur im Backend zu sehen.'];
$fehler = null;
$kommt_noch = $termin['beginn'] > time();
$offen = $termin['status'] === 'anfrage' && $kommt_noch;
$wunsch = $termin['status'] === 'bestaetigt' && $termin['wunsch'] !== null && $termin['wunsch'] > time() ? $termin['wunsch'] : null;
$aktion = eingabe('aktion');

/** Ändert den Status nur, wenn ihn nicht gerade jemand anderes geändert hat. */
$wechseln = function (string $von, string $nach) use ($id): bool {
    return abfrage('UPDATE termine SET status = ?, wunsch = NULL WHERE id = ? AND status = ?', [$nach, $id, $von])->rowCount() === 1;
};
$fertig = function (string $protokoll, string $hinweis) use ($id): never {
    termin_protokollieren($protokoll, termin_laden($id));
    hinweis_setzen($hinweis);
    weiterleiten('/admin/termin.php?id=' . $id);
};

if ($aktion === 'notiz') {
    [$notiz, $fehler] = feld_pruefen($notizfeld, eingabe('notiz'));
    if ($fehler === null) {
        abfrage('UPDATE termine SET notiz = ? WHERE id = ?', [$notiz, $id]);
        hinweis_setzen('Die Notiz ist gespeichert.');
        weiterleiten('/admin/termin.php?id=' . $id);
    }
    $termin['notiz'] = $notiz;
} elseif ($aktion === 'loeschen') {
    abfrage('DELETE FROM termine WHERE id = ?', [$id]);
    termin_protokollieren('Termin gelöscht', $termin);
    hinweis_setzen('Der Termin ist gelöscht.');
    weiterleiten('/admin/termine.php');
} elseif ($aktion !== '') {
    [$nachricht, $fehler] = feld_pruefen($nachrichtfeld, eingabe('nachricht'));
    if ($fehler === null) {
        if ($aktion === 'bestaetigen' && $offen && $wechseln('anfrage', 'bestaetigt')) {
            abfrage('UPDATE termine SET erinnert = ? WHERE id = ?', [(int) termin_steht_kurz_bevor($termin['beginn']), $id]);
            $fertig('Termin bestätigt', 'Der Termin ist bestätigt. ' . termin_post($id, 'bestaetigt', $nachricht));
        } elseif ($aktion === 'ablehnen' && $offen && $wechseln('anfrage', 'abgelehnt')) {
            $fertig('Terminanfrage abgelehnt', 'Die Anfrage ist abgelehnt. ' . termin_post($id, 'abgelehnt', $nachricht));
        } elseif ($aktion === 'wunsch-annehmen' && $wunsch === (int) eingabe('wunsch') && termin_verschieben($termin, $wunsch)) {
            $fertig('Termin verschoben', 'Der Termin ist verschoben. ' . termin_post($id, 'verschoben', $nachricht));
        } elseif ($aktion === 'wunsch-ablehnen' && $wunsch === (int) eingabe('wunsch')) {
            abfrage('UPDATE termine SET wunsch = NULL WHERE id = ?', [$id]);
            $fertig('Neuer Zeitpunkt abgelehnt', 'Es bleibt beim bisherigen Termin. ' . termin_post($id, 'wunsch_abgelehnt', $nachricht));
        } elseif ($aktion === 'absagen' && $kommt_noch && $wechseln('bestaetigt', 'abgesagt')) {
            $fertig('Termin abgesagt', 'Der Termin ist abgesagt. ' . termin_post($id, 'abgesagt', $nachricht));
        } elseif ($aktion === 'nicht-erschienen' && !$kommt_noch && $wechseln('bestaetigt', 'nicht_erschienen')) {
            $fertig('Termin geändert', 'Der Termin ist als „Nicht erschienen“ vermerkt.');
        } elseif ($aktion === 'doch-erschienen' && $wechseln('nicht_erschienen', 'bestaetigt')) {
            $fertig('Termin geändert', 'Der Vermerk ist entfernt.');
        } elseif ($aktion === 'erneut' && $kommt_noch && $termin['status'] === 'bestaetigt') {
            $fertig('Terminbestätigung noch einmal verschickt', termin_post($id, 'bestaetigt'));
        }
        // Jemand war schneller oder der Termin ist inzwischen vorbei.
        hinweis_setzen('Der Termin hat sich inzwischen geändert. Sieh bitte noch einmal nach.');
        weiterleiten('/admin/termin.php?id=' . $id);
    }
}

$kunde = darf('kunden') && $termin['kunde'] ? kunde_laden($termin['kunde']) : null;
$bekannte = darf('kunden') && !$kunde ? kunden_mit_email($termin['email']) : [];
$verschickt = $termin['email'] !== '' && mail_einstellungen() !== null;
$telefon = $termin['telefon'] === '' ? '' : '<a href="tel:' . e(preg_replace('/[^+0-9]/', '', $termin['telefon'])) . '">' . e($termin['telefon']) . '</a>';
$email = $termin['email'] === '' ? '' : '<a href="mailto:' . e(rawurlencode($termin['email'])) . '">' . e($termin['email']) . '</a>';

admin_kopf($termin['name'] !== '' ? $termin['name'] : $termin['titel'], zurueck: ['/admin/termine.php?tag=' . date('Y-m-d', $termin['beginn']), 'Zurück zum Kalender'],
    aktion: in_array($termin['status'], ['anfrage', 'bestaetigt'], true) ? '<a class="knopf zweitrangig" href="/admin/termin-bearbeiten.php?id=' . $id . '">' . symbol('design') . 'Ändern</a>' : '');
fehlermeldung($fehler !== null ? 'Noch nicht gespeichert. ' . $fehler : null);
fehlermeldung($termin['mail_fehler'] !== '' ? 'Die letzte E-Mail zu diesem Termin ging nicht raus. ' . $termin['mail_fehler'] : null);
foreach ($bekannte as $eintrag): ?>
<div class="tipp">
    <p><strong><?= e(kunde_name($eintrag)) ?></strong><br>Diese E-Mail-Adresse steht schon in einer Akte (Nr. <?= kundennummer($eintrag['id']) ?>).</p>
    <a class="knopf klein zweitrangig" href="<?= kunde_adresse($eintrag['id']) ?>">Akte öffnen</a>
</div>
<?php endforeach; ?>
<section class="karte">
    <h2><?= e($termin['titel']) ?><?= termin_marker($termin) ?></h2>
    <dl class="angaben spalten">
<?php foreach (array_filter([
    'Zeit' => e(termin_zeit($termin)),
    'Gewünschter neuer Zeitpunkt' => $wunsch ? '<strong>' . e(zeitraum_text($wunsch, $wunsch + $termin['ende'] - $termin['beginn'])) . '</strong>' : '',
    'Ort' => e(implode(', ', array_filter([$termin['ort'], $termin['ort_angabe']]))),
    'Kalender' => e(kalender_name($termin['kalender'])),
    'Name' => e($termin['name']),
    'E-Mail' => $email,
    'Telefon' => $telefon,
    e(einstellung('kunden_einzahl')) => $kunde ? '<a href="' . kunde_adresse($kunde['id']) . '">' . e(kunde_name($kunde)) . '</a>' : '',
    'Nachricht' => nl2br(e($termin['nachricht'])),
]) as $titel => $html): ?>
        <div><dt><?= $titel ?></dt><dd><?= $html ?></dd></div>
<?php endforeach; ?>
    </dl>
</section>
<?php if ($offen || $wunsch): ?>
<form method="post" class="karte" data-sofort>
    <h2><?= $offen ? 'Anfrage beantworten' : 'Neuen Zeitpunkt beantworten' ?></h2>
    <?= csrf_feld() ?>
<?php if ($wunsch): // Damit niemand einen Zeitpunkt bestätigt, den er noch gar nicht gesehen hat. ?>
    <input type="hidden" name="wunsch" value="<?= $wunsch ?>">
<?php endif; ?>
    <p><?= $offen ? 'Bis du entscheidest, ist die Zeit für andere gesperrt.' : 'Bis du entscheidest, sind beide Zeiten für andere gesperrt.' ?>
        <?= $verschickt ? 'Die Antwort geht per E-Mail raus.' : ($termin['email'] === '' ? 'Eine E-Mail-Adresse fehlt, gib bitte selbst Bescheid.' : 'Der E-Mail-Versand ist nicht eingerichtet, gib bitte selbst Bescheid.') ?></p>
<?php if ($verschickt) { felder_ausgeben(['nachricht' => $nachrichtfeld], [], []); } ?>
    <div class="knopfreihe">
        <button class="knopf" name="aktion" value="<?= $offen ? 'bestaetigen' : 'wunsch-annehmen' ?>"><?= $offen ? 'Termin bestätigen' : 'Termin verschieben' ?></button>
        <button class="knopf zweitrangig weg" name="aktion" value="<?= $offen ? 'ablehnen' : 'wunsch-ablehnen' ?>"><?= $offen ? 'Ablehnen' : 'Beim alten Termin bleiben' ?></button>
    </div>
</form>
<?php endif; ?>
<?php if (darf('kunden') && !$kunde && !$bekannte && $termin['name'] !== ''): ?>
<div class="knopfreihe">
    <a class="knopf zweitrangig" href="/admin/kunde-bearbeiten.php?termin=<?= $id ?>"><?= symbol('kunden') ?><?= e(einstellung('kunden_einzahl')) ?> anlegen</a>
</div>
<?php endif; ?>
<form method="post" class="karte">
    <h2>Notiz</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben(['notiz' => $notizfeld], $termin, []); ?>
    <button class="knopf" name="aktion" value="notiz">Notiz speichern</button>
</form>
<?php if ($termin['status'] === 'bestaetigt' && !$kommt_noch || $termin['status'] === 'nicht_erschienen'): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="<?= $termin['status'] === 'bestaetigt' ? 'nicht-erschienen' : 'doch-erschienen' ?>"><?= $termin['status'] === 'bestaetigt' ? 'Nicht erschienen' : 'War doch da' ?></button>
</form>
<?php endif; ?>
<?php if ($termin['status'] === 'bestaetigt' && $kommt_noch): ?>
<?php if ($verschickt): ?>
<form method="post" class="knopfreihe" data-sofort>
    <?= csrf_feld() ?>
    <button class="knopf zweitrangig" name="aktion" value="erneut">Bestätigung noch einmal schicken</button>
</form>
<?php endif; ?>
<details class="karte">
    <summary>Termin absagen</summary>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <p>Die Zeit wird wieder frei. <?= $verschickt ? 'Die Absage geht per E-Mail raus.' : 'Gib bitte selbst Bescheid.' ?></p>
<?php if ($verschickt) { felder_ausgeben(['nachricht' => $nachrichtfeld], [], []); } ?>
        <button class="knopf gefahr" name="aktion" value="absagen">Termin absagen</button>
    </form>
</details>
<?php endif; ?>
<details class="karte">
    <summary>Termin löschen</summary>
    <p>Löscht alle Angaben zu diesem Termin endgültig. Dabei geht keine E-Mail raus.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
