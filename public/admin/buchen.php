<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Neue Buchung (art), Entwurf ändern (id) oder neue Buchung mit den Werten einer anderen (kopie).
$entwurf = aus_adresse('id') === '' ? null : buchung_laden($firma['id'], (int) aus_adresse('id'));
if (aus_adresse('id') !== '' && ($entwurf['status'] ?? '') !== 'entwurf') {
    weiterleiten($entwurf ? '/admin/buchung.php?id=' . $entwurf['id'] : '/admin/buchhaltung.php');
}
$vorlage = $entwurf ?? buchung_laden($firma['id'], (int) aus_adresse('kopie'));
if (($vorlage['eingabe']['art'] ?? '') === BUCHUNGSART_ZAHLUNG) {
    weiterleiten('/admin/buchzahlung.php?' . ($entwurf ? 'id=' . $entwurf['id'] : 'posten=' . $vorlage['eingabe']['posten']));
}
// Belege zu dieser Buchung: einer aus dem Eingang (beleg) oder die der Vorlage.
$belege = $vorlage ? belege_zu_buchung($vorlage['id']) : array_filter([beleg_laden($firma['id'], (int) aus_adresse('beleg'))]);
$aus_beleg = !$vorlage && $belege ? beleg_vorschlag($firma['id'], $belege[0]) : [];
$werte = ($vorlage['eingabe'] ?? $aus_beleg) + ['art' => isset(BUCHUNGSARTEN[aus_adresse('art')]) ? aus_adresse('art') : 'ausgabe', 'datum' => date('Y-m-d'), 'belegdatum' => '', 'belegnummer' => '', 'text' => '',
    'konto' => 0, 'geldkonto' => 0, 'von' => 0, 'nach' => 0, 'betrag' => 0, 'steuer' => -1, 'zeilen' => [], 'name' => '', 'faellig' => ''];
if ($werte['belegdatum'] === $werte['datum']) {
    $werte['belegdatum'] = '';
}
// Zu einem Umsatz der Bank (umsatz): Betrag, Tag und Konto stehen fest.
$umsatz = $vorlage ? null : umsatz_laden($firma['id'], (int) aus_adresse('umsatz'));
if ($umsatz) {
    $rein = $umsatz['rest'] > 0;
    $bekannt = $rein ? null : lieferant_finden($firma['id'], $umsatz['name'], '', $umsatz['iban']);
    $werte = ['datum' => $umsatz['tag'], 'betrag' => abs($umsatz['rest']), 'text' => mb_substr($umsatz['zweck'] ?: $umsatz['name'], 0, 180), 'name' => $bekannt['name'] ?? mb_substr($umsatz['name'], 0, 100), 'konto' => (int) ($bekannt['konto'] ?? 0), 'geldkonto' => $umsatz['konto'],
        $rein ? 'nach' : 'von' => $umsatz['konto'], 'zeilen' => [['konto' => $umsatz['konto'], 'soll' => max(0, $umsatz['rest']), 'haben' => max(0, -$umsatz['rest']), 'steuer' => 0, 'text' => '']]] + $werte;
}
$art = $werte['art'];
$lieferanten = lieferanten($firma['id']);
$kunden = $art !== 'ausgabe' && darf('kunden') ? abfrage('SELECT id, art, firma, vorname, nachname FROM kunden ORDER BY geaendert_am DESC LIMIT 500')->fetchAll() : [];
$partner = $werte['name'] . (isset($werte['kunde']) && $kunden ? ' (' . kundennummer($werte['kunde']) . ')' : '');
$betrag = $werte['betrag'] ? betrag_text($werte['betrag']) : '';
$fehler = [];
$konten = buchkonten($firma['id'], true);
$alle_schluessel = steuerschluessel($firma['id']);
$felder = [
    'datum' => ['Datum', 'datum', 'pflicht' => true, 'hilfe' => $art === 'fach' ? 'Buchungsdatum' : 'Tag der Zahlung oder der Rechnung'],
    'belegnummer' => ['Belegnummer', 'text', 'max' => 60, 'hilfe' => 'Zum Beispiel die Nummer der Rechnung'],
    'belegdatum' => ['Datum auf dem Beleg', 'datum', 'hilfe' => 'Nur ausfüllen, wenn es anders ist'],
];
$partnerfelder = $art === 'umbuchung' ? [] : [
    'partner' => [['ausgabe' => 'Lieferant', 'einnahme' => 'Kunde', 'fach' => 'Lieferant oder Kunde'][$art], 'text', 'max' => 120, 'hilfe' => $art === 'ausgabe' ? 'Von wem die Rechnung ist. Ein neuer Name wird gemerkt.' : 'Freiwillig, hilft bei offenen Rechnungen'],
    'faellig' => ['Zu zahlen bis', 'datum', 'hilfe' => 'Nur wichtig, wenn noch nicht bezahlt ist'],
];
$textfeld = ['text' => ['Wofür?', 'text', 'pflicht' => true, 'max' => 180]];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (eingabe('aktion') === 'fest') {
        anmeldung_verlangen(bereich: 'festschreiben');
    }
    [$allgemein, $fehler] = felder_pruefen($felder + $textfeld + $partnerfelder, $_POST);
    unset($werte['lieferant'], $werte['kunde'], $werte['name']);
    $werte = $allgemein + $werte + ['name' => ''];
    $partner = $allgemein['partner'] ?? '';
    // „Eva Muster (1001)“ meint die Akte mit dieser Nummer.
    $kunde = $kunden && preg_match('/ \((\d{4,9})\)$/D', $partner, $teile) ? kunde_laden((int) $teile[1] - kundennummer(0)) : null;
    $werte['name'] = mb_substr($kunde ? kunde_name($kunde) : $partner, 0, 100);
    $lieferant = $art === 'einnahme' || $kunde || $werte['name'] === '' ? null : lieferant_finden($firma['id'], $werte['name']);
    $werte += ($kunde ? ['kunde' => $kunde['id']] : []) + ($lieferant ? ['lieferant' => $lieferant['id']] : []);
    $betrag = eingabe('betrag');
    if ($art === 'fach') {
        $werte['zeilen'] = [];
        $roh = is_array($_POST['zeile'] ?? null) ? array_slice(array_values(array_filter($_POST['zeile'], is_array(...))), 0, BUCHUNG_MAX_ZEILEN + 1) : [];
        foreach ($roh as $zeile) {
            $lesen = fn (string $feld): string => is_string($zeile[$feld] ?? null) && mb_check_encoding($zeile[$feld], 'UTF-8') ? mb_substr(trim($zeile[$feld]), 0, 180) : '';
            if ($lesen('konto') . $lesen('soll') . $lesen('haben') . $lesen('text') === '') {
                continue;
            }
            foreach (['soll', 'haben'] as $seite) {
                if ($lesen($seite) !== '' && buchbetrag($lesen($seite)) === null) {
                    $fehler['zeile' . count($werte['zeilen'])] = 'Bitte einen Betrag wie 119,00 eingeben.';
                }
            }
            $werte['zeilen'][] = ['konto' => (int) $lesen('konto'), 'soll' => (int) buchbetrag($lesen('soll')), 'haben' => (int) buchbetrag($lesen('haben')), 'steuer' => (int) $lesen('steuer'), 'text' => $lesen('text')];
        }
    } else {
        $werte['betrag'] = (int) buchbetrag($betrag);
        if ($werte['betrag'] === 0) {
            $fehler['betrag'] = 'Bitte einen Betrag wie 119,00 eingeben.';
        }
        foreach (['konto', 'geldkonto', 'von', 'nach', 'steuer'] as $feld) {
            $werte[$feld] = (int) eingabe($feld);
        }
        $werte['konto'] = $werte['konto'] ?: ($lieferant['konto'] ?? 0);
        if ($werte['steuer'] === -1 && $art !== 'umbuchung') {
            // Der Vorschlag des Lieferanten, sonst der des Kontos, wenn er an diesem Tag und für diese Firma gilt.
            $konto = $konten[$werte['konto']] ?? null;
            $regeln = buchmonat_zum_tag($firma['id'], $werte['datum'])['umsatzsteuer'] ?? 'normal';
            $passend = $konto ? array_filter($alle_schluessel, fn (array $s): bool => $s['kennung'] === (($lieferant['steuer'] ?? '') !== '' ? $lieferant['steuer'] : $konto['steuer']) && schluessel_problem($s, $konto, $werte['datum'], $regeln) === null) : [];
            $werte['steuer'] = array_key_first($passend) ?? 0;
        }
    }
    if (!$fehler && eingabe('aktion') !== 'mehr') {
        $eingabe = array_intersect_key($werte, array_flip(['art', 'datum', 'belegdatum', 'belegnummer', 'text', ...match ($art) {
            'umbuchung' => ['von', 'nach', 'betrag'],
            'fach' => ['zeilen'],
            default => ['konto', 'geldkonto', 'betrag', 'steuer'],
        }]));
        $eingabe['belegdatum'] = $eingabe['belegdatum'] ?: $eingabe['datum'];
        $eingabe += array_filter(array_intersect_key($werte, ['name' => 1, 'lieferant' => 1, 'kunde' => 1, 'faellig' => 1]));
        $id = null;
        $problem = buch_versuchen(function () use ($firma, $entwurf, $eingabe, $belege, $lieferant, $art, $umsatz, &$id, &$fehler): void {
            [$zeilen, $fehler] = buchung_berechnen($firma['id'], $eingabe, $entwurf['id'] ?? null);
            if (!$fehler && $umsatz && ($passt_nicht = umsatz_problem($umsatz, buchung_bewegt($zeilen, $umsatz['konto'])))) {
                $fehler['zeilen'] = $passt_nicht;
            }
            if ($fehler) {
                return;
            }
            if ($art === 'ausgabe' && ($eingabe['name'] ?? '') !== '') {
                // Ein neuer Lieferant merkt sich Konto und Steuer für das nächste Mal, mit einer E-Rechnung auch seine Anschrift.
                $kennung = steuerschluessel($firma['id'])[$eingabe['steuer']]['kennung'] ?? '';
                $daten = $belege[0]['daten'] ?? null;
                if (!$lieferant) {
                    $eingabe['lieferant'] = lieferant_speichern($firma['id'], null, ['name' => $eingabe['name'], 'konto' => $eingabe['konto'], 'steuer' => $kennung] + ($daten ? array_intersect_key($daten, ['anschrift' => 1, 'ustid' => 1, 'iban' => 1]) : []));
                } elseif ($lieferant['konto'] === null) {
                    lieferant_speichern($firma['id'], $lieferant, ['konto' => $eingabe['konto'], 'steuer' => $kennung]);
                }
            }
            [$id, $fehler] = buchung_speichern($firma['id'], $entwurf['id'] ?? null, $eingabe, buch_vorgang());
            if (!$fehler && $belege) {
                belege_zuordnen($firma['id'], array_column($belege, 'id'), $id);
            }
            if (!$fehler && $umsatz) {
                umsatz_verbinden($firma['id'], $umsatz['id'], $id);
            }
        });
        if ($problem !== null) {
            hinweis_setzen($problem);
            weiterleiten('/admin/buchhaltung.php');
        }
        if (!$fehler) {
            hinweis_setzen(buch_abschliessen($firma['id'], $id, eingabe('aktion') === 'fest'));
            weiterleiten($umsatz ? '/admin/bank.php?konto=' . $umsatz['konto'] : '/admin/buchung.php?id=' . $id);
        }
    } elseif (eingabe('aktion') === 'mehr') {
        $fehler = [];
    }
}

$steuern = fn (bool $einkauf): array => array_filter($alle_schluessel, fn (array $s): bool => STEUERARTEN[$s['art']][2] === $einkauf);
admin_kopf($entwurf ? 'Entwurf ändern' : 'Buchen', zurueck: $entwurf ? ['/admin/buchung.php?id=' . $entwurf['id'], 'Zurück zum Entwurf'] : ($umsatz ? ['/admin/bankumsatz.php?id=' . $umsatz['id'], 'Zurück zum Umsatz'] : null));
if ($umsatz) {
    umsatz_hinweis($umsatz);
} elseif (!$entwurf) {
    buch_reiter('buchen', $firma);
}
fehlermeldung($fehler ? 'Noch nicht gespeichert. ' . ($fehler['zeilen'] ?? $fehler['posten'] ?? 'Bitte prüfe die markierten Felder.') : null);
if (!$konten): ?>
<div class="leer">
    <?= symbol('buchhaltung') ?>
    <h2>Der Kontenplan ist leer</h2>
    <p>Lies unter „Einrichtung“, „Kontenplan“ einen ein oder lege Konten an.</p>
</div>
<?php admin_fuss(); exit; endif;
if (!$entwurf): ?>
<nav class="zeitraum" aria-label="Art der Buchung">
<?php foreach (BUCHUNGSARTEN as $wahl => $name): ?>
    <a href="/admin/buchen.php?art=<?= $wahl ?><?= $belege && !$vorlage ? '&amp;beleg=' . $belege[0]['id'] : '' ?><?= $umsatz ? '&amp;umsatz=' . $umsatz['id'] : '' ?>"<?= $wahl === $art ? ' aria-current="true"' : '' ?>><?= $name ?></a>
<?php endforeach; ?>
</nav>
<?php endif;
if ($belege): ?>
<div class="mitbeleg">
<?php endif; ?>
<form method="post" novalidate data-buchen="<?= $art ?>">
    <?= buch_felder($firma) ?>
    <input type="hidden" name="vorgang" value="<?= buch_vorgang() ?>">
    <fieldset class="karte"><legend><?= BUCHUNGSARTEN[$art] ?></legend>
<?php felder_ausgeben($textfeld, $werte, $fehler); ?>
        <div class="nebeneinander">
<?php if ($art !== 'fach') {
    formularfeld('betrag', $art === 'umbuchung' ? 'Betrag in Euro' : 'Betrag auf der Rechnung in Euro', $betrag, ['fehler' => $fehler['betrag'] ?? null, 'pflicht' => true, 'hilfe' => $art === 'umbuchung' ? null : 'So, wie er bezahlt wird, mit Umsatzsteuer']);
}
felder_ausgeben($felder, $werte, $fehler);
if ($partnerfelder) {
    formularfeld('partner', $partnerfelder['partner'][0], $partner, ['fehler' => $fehler['partner'] ?? null, 'hilfe' => $partnerfelder['partner']['hilfe'], 'liste' => 'partnerliste']);
    felder_ausgeben(['faellig' => $partnerfelder['faellig']], $werte, $fehler);
} ?>
        </div>
<?php if ($partnerfelder): ?>
        <datalist id="partnerliste">
<?php foreach ($art === 'einnahme' ? [] : $lieferanten as $eintrag): ?>
            <option value="<?= e($eintrag['name']) ?>" data-konto="<?= $eintrag['konto'] ?>" data-steuer="<?= e($eintrag['steuer']) ?>"></option>
<?php endforeach;
    foreach ($kunden as $eintrag): ?>
            <option value="<?= e(kunde_name($eintrag) . ' (' . kundennummer($eintrag['id']) . ')') ?>"></option>
<?php endforeach; ?>
        </datalist>
<?php endif; ?>
<?php if ($art === 'umbuchung'): ?>
        <div class="nebeneinander">
<?php kontowahl('von', 'Von Konto', $konten, $werte['von'], $fehler['von'] ?? null, 'Hier geht der Betrag weg (Haben)');
    kontowahl('nach', 'Nach Konto', $konten, $werte['nach'], $fehler['nach'] ?? null, 'Hier kommt er an (Soll)'); ?>
        </div>
        <p class="hilfe">Zum Beispiel Geld von der Bank in die Kasse. Zahlungen zu einer Rechnung, die schon gebucht ist, trägst du unter „Offen“ ein.</p>
<?php elseif ($art !== 'fach'): ?>
        <div class="nebeneinander">
<?php kontowahl('konto', $art === 'ausgabe' ? 'Art der Ausgabe' : 'Art der Einnahme', konten_fuer($konten, $art), $werte['konto'], $fehler['konto'] ?? null);
    kontowahl('geldkonto', $art === 'ausgabe' ? 'Bezahlt mit' : 'Eingegangen auf', konten_fuer($konten, 'geld-' . $art), $werte['geldkonto'], $fehler['geldkonto'] ?? null,
        $art === 'ausgabe' ? 'Noch nicht bezahlt? Dann das Konto für Verbindlichkeiten wählen.' : 'Noch nicht bezahlt? Dann das Konto für Forderungen wählen.');
    steuerwahl('steuer', $steuern($art === 'ausgabe'), $werte['steuer'], $fehler['steuer'] ?? null); ?>
        </div>
<?php if ($art === 'ausgabe'): ?>
        <p class="hilfe">Steht auf der Rechnung einer Firma aus dem Ausland keine Umsatzsteuer, wähle „Empfänger schuldet“ oder „Waren aus der EU“. Bist du unsicher, frage dein Steuerbüro.</p>
<?php endif; ?>
<?php else: ?>
        <div class="tabelle"><table class="buchzeilen">
            <thead><tr><th>Konto</th><th>Soll</th><th>Haben</th><th>Steuer</th><th>Text</th></tr></thead>
            <tbody data-zeilen>
<?php
    $anzahl = max(4, count($werte['zeilen']) + ($_SERVER['REQUEST_METHOD'] === 'POST' && eingabe('aktion') === 'mehr' ? 4 : ($werte['zeilen'] ? 1 : 0)));
    for ($i = 0; $i < min($anzahl, BUCHUNG_MAX_ZEILEN); $i++):
        $zeile = $werte['zeilen'][$i] ?? ['konto' => 0, 'soll' => 0, 'haben' => 0, 'steuer' => 0, 'text' => '']; ?>
                <tr<?= isset($fehler['zeile' . $i]) ? ' class="falsch"' : '' ?>>
                    <td><?php kontowahl('zeile[' . $i . '][konto]', 'Konto', $konten, $zeile['konto'], null, '', true); ?><?= isset($fehler['zeile' . $i]) ? '<p class="feldfehler">' . e($fehler['zeile' . $i]) . '</p>' : '' ?></td>
                    <td><input type="text" inputmode="decimal" name="zeile[<?= $i ?>][soll]" value="<?= $zeile['soll'] ? betrag_text($zeile['soll']) : '' ?>" aria-label="Soll" data-soll></td>
                    <td><input type="text" inputmode="decimal" name="zeile[<?= $i ?>][haben]" value="<?= $zeile['haben'] ? betrag_text($zeile['haben']) : '' ?>" aria-label="Haben" data-haben></td>
                    <td><?php steuerwahl('zeile[' . $i . '][steuer]', $alle_schluessel, $zeile['steuer'], null, true); ?></td>
                    <td><input type="text" name="zeile[<?= $i ?>][text]" value="<?= e($zeile['text']) ?>" aria-label="Text" maxlength="180"></td>
                </tr>
<?php endfor; ?>
            </tbody>
        </table></div>
        <p class="buchsumme" data-buchsumme aria-live="polite">Soll <?= betrag_text(array_sum(array_column($werte['zeilen'], 'soll'))) ?> €, Haben <?= betrag_text(array_sum(array_column($werte['zeilen'], 'haben'))) ?> €</p>
        <button class="knopf klein zweitrangig" name="aktion" value="mehr" data-mehr><?= symbol('plus') ?>Weitere Zeilen</button>
        <p class="hilfe">Mit Steuerschlüssel trägst du den Betrag von der Rechnung ein. Die Zeile für die Steuer entsteht daraus von selbst. Leere Zeilen werden ignoriert.</p>
<?php endif; ?>
    </fieldset>
    <div class="speichern knopfreihe">
        <button class="knopf" name="aktion" value="entwurf">Als Entwurf speichern</button>
<?php if (darf('festschreiben')): ?>
        <button class="knopf zweitrangig" name="aktion" value="fest">Speichern und festschreiben</button>
<?php endif; ?>
    </div>
</form>
<?php if ($belege) {
    beleg_vorschau($belege[0], true);
    echo "</div>\n";
} ?>
<script src="/assets/admin/buchen.js?v=<?= VERSION ?>" defer></script>
<?php admin_fuss();
