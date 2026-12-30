<?php
declare(strict_types=1);

/* Gemeinsames der Adminseiten unter „Kunden“. Daten und Regeln stehen in kunden.php und vertraege.php. */

function aus_adresse(string $name): string
{
    return is_string($_GET[$name] ?? null) ? mb_scrub($_GET[$name]) : '';
}

/** Der Kunde aus der Adresse. Gibt es ihn nicht, geht es zurück zur Liste. */
function kunde_aus_adresse(string $name = 'id'): array
{
    return kunde_laden((int) aus_adresse($name)) ?? weiterleiten('/admin/kunden.php');
}

function kunde_adresse(int $id, string $stelle = ''): string
{
    return '/admin/kunde.php?id=' . $id . ($stelle === '' ? '' : '#' . $stelle);
}

/** Fürs Protokoll: nur die Nummer, nie der Name. */
function akte_protokollieren(string $aktion, int $kunde): void
{
    protokollieren($aktion, 'Nummer ' . kundennummer($kunde));
}

/** Umschalter zwischen Kunden, Verträgen, Rechnungen und Kundenbereich. Gezeigt wird, was der Benutzer sehen darf. */
function kunden_reiter(string $aktuell): void
{
    $reiter = array_filter(['kunden' => einstellung('kunden_mehrzahl'), 'vertraege' => 'Verträge', 'kundenbereich' => 'Kundenbereich'], darf(...), ARRAY_FILTER_USE_KEY);
    if (count($reiter) < 2) {
        return;
    }
    echo '<nav class="zeitraum" aria-label="Bereich">';
    foreach ($reiter as $seite => $name) {
        echo '<a href="/admin/' . $seite . '.php"' . ($seite === $aktuell ? ' aria-current="true"' : '') . '>' . e($name) . '</a>';
    }
    echo "</nav>\n";
}

/** Reiter unter „Zahlung“. Konten, Vorlagen und Abbuchen sind Sache der Leitung. */
function zahlung_reiter(string $aktuell): void
{
    if (!leitet_team()) {
        return;
    }
    echo '<nav class="zeitraum" aria-label="Bereich">';
    foreach (['rechnungen' => 'Rechnungen', 'zahlungskonten' => 'Konten', 'rechnungsvorlagen' => 'Vorlagen', 'zahlungen' => 'Abbuchen', 'rechnungseinstellungen' => 'Einstellungen'] as $seite => $name) {
        echo '<a href="/admin/' . $seite . '.php"' . ($seite === $aktuell ? ' aria-current="true"' : '') . '>' . $name . '</a>';
    }
    echo "</nav>\n";
}

function status_marker(string $status): string
{
    return '<span class="marker' . ($status === 'Aktiv' ? ' gut' : '') . '">' . e($status) . '</span>';
}

function vertrag_marker(array $vertrag): string
{
    if (offene_kuendigung($vertrag['id'])) {
        return '<span class="marker farbe-rot">Kündigung prüfen</span>';
    }
    $zustand = vertrag_zustand($vertrag, date('Y-m-d'));
    return '<span class="marker' . ($zustand === 'laufend' ? ' gut' : '') . '">' . VERTRAG_ZUSTAENDE[$zustand] . '</span>';
}

/** Verträge als Liste. $mit_kunde zeigt den Namen des Kunden dazu. */
function vertragsliste(array $vertraege, bool $mit_kunde): void
{
    echo '<ul class="liste">';
    foreach ($vertraege as $vertrag) {
        $termin = vertrag_termin($vertrag, date('Y-m-d'));
        $betrag = vertrag_angaben($vertrag)['Betrag'];
        ?>
    <li><a class="zeile" href="/admin/vertrag.php?id=<?= $vertrag['id'] ?>">
        <span class="zeilensymbol"><?= symbol('vertraege') ?></span>
        <span class="haupt"><strong><?= e($vertrag['titel']) ?></strong><span class="hilfe"><?= e(implode(', ', array_filter([$mit_kunde ? kunde_name(kunde_laden($vertrag['kunde'])) : '', $betrag]))) ?></span></span>
        <span class="neben"><?= vertrag_marker($vertrag) ?><?php if ($termin): ?><span class="hilfe"><?= termin_text($termin) ?></span><?php endif; ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php
    }
    echo "</ul>\n";
}

/** Darf der Benutzer alles sehen, was zu diesem Kunden gespeichert ist? Sonst wären Auskunft und Löschen unvollständig. */
function akte_vollstaendig_sichtbar(array $kunde): bool
{
    return (darf('vertraege') || !vertraege_laden($kunde['id'])) && (darf('anfragen') || !anfragen_zum_kunden($kunde))
        && (darf('termine') || !termine_zum_kunden($kunde)) && (darf('kundenbereich') || !kundenbereich_benutzt($kunde['id'])) && (darf('rechnungen') || !hat_rechnungen($kunde['id']));
}

function hat_rechnungen(int $kunde): bool
{
    return (bool) abfrage('SELECT EXISTS (SELECT 1 FROM rechnungen WHERE kunde = ?)', [$kunde])->fetchColumn();
}

/** Rechnungen als Liste. $mit_kunde zeigt den Namen dazu. */
function rechnungsliste(array $rechnungen, bool $mit_kunde): void
{
    echo '<ul class="liste">';
    foreach ($rechnungen as $rechnung) {
        $stand = rechnung_stand($rechnung);
        $hinweis = match (true) {
            $stand === 'Nicht bezahlt' => $rechnung['abbuchung_grund'],
            $rechnung['mail_fehler'] !== '' => 'E-Mail ging nicht raus',
            $stand === 'Überfällig' => 'Fällig seit ' . tag_text($rechnung['faellig']),
            default => tag_text($rechnung['datum']),
        };
        ?>
    <li><a class="zeile" href="/admin/rechnung.php?id=<?= $rechnung['id'] ?>">
        <span class="zeilensymbol"><?= symbol('vertraege') ?></span>
        <span class="haupt"><strong><?= e($rechnung['nummer']) ?></strong><span class="hilfe"><?= e(($mit_kunde ? $rechnung['inhalt']['empfaenger']['name'] . ', ' : '') . euro($rechnung['summe'])) ?></span></span>
        <span class="neben"><?= rechnung_marker($stand) ?><span class="hilfe"><?= e($hinweis) ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php
    }
    echo "</ul>\n";
}

function rechnung_marker(string $stand): string
{
    return '<span class="marker' . (['Bezahlt' => ' gut', 'Überfällig' => ' farbe-rot', 'Nicht bezahlt' => ' farbe-rot', 'Guthaben' => ' farbe-rot'][$stand] ?? '') . '">' . $stand . '</span>';
}

/** Die Ansicht des Kunden zeigt Verträge, Rechnungen, Termine und Dateien. Sie darf niemandem mehr zeigen, als er im Backend sieht. */
function darf_kundenansicht(int $kunde): bool
{
    return (darf('rechnungen') || !hat_rechnungen($kunde)) && darf('vertraege') && darf('termine') && darf('herunterladen');
}

/** Kasten mit Verträgen, deren fällige Rechnung nicht entstehen kann. */
function blockierte_abrechnungen(array $vertraege): void
{
    echo '<section class="karte"><h2>Rechnung kann nicht entstehen<span class="marker farbe-rot">' . count($vertraege) . '</span></h2><ul class="akte">';
    foreach ($vertraege as $vertrag) {
        echo '<li><div><strong><a href="' . kunde_adresse($vertrag['kunde']) . '">' . e(kunde_name(kunde_laden($vertrag['kunde']))) . '</a></strong><br><span class="hilfe">' . e($vertrag['titel']) . ': ' . e(implode('. ', $vertrag['hindernisse'])) . '</span></div></li>';
    }
    echo "</ul></section>\n";
}

/** Kasten „Abrechnung“ auf der Seite eines Vertrags. */
function abrechnung_kasten(array $vertrag): void
{
    $heute = date('Y-m-d');
    $hindernisse = $vertrag['rechnung_an'] ? abrechnung_hindernisse($vertrag, kunde_laden($vertrag['kunde'])) : [];
    $naechste = abrechnungen($vertrag, null);
    $ende = abrechnung_ende($vertrag);
    $rechnungen = rechnungen_laden('vertrag = ?', [$vertrag['id']]);
    // Im Voraus berechnet und danach gekündigt: Das muss sich jemand ansehen.
    $zu_weit = $ende ? array_filter($rechnungen, fn (array $r): bool => $r['bis'] > $ende && !$r['storno_zu'] && $r['storniert'] === null) : [];
    ?>
<section class="karte" id="abrechnung">
    <h2>Abrechnung<span class="marker<?= $vertrag['rechnung_an'] ? ' gut' : '' ?>"><?= $vertrag['rechnung_an'] ? 'Automatisch' : 'Aus' ?></span></h2>
<?php if ($ende === null): ?>
    <p class="meldung fehler">Angehalten, bis du über die Kündigung entschieden hast.</p>
<?php endif; ?>
<?php if ($hindernisse): ?>
    <p class="meldung fehler">Es kann noch keine Rechnung entstehen. <?= e(implode('. ', $hindernisse)) ?>.</p>
<?php endif; ?>
<?php foreach ($zu_weit as $rechnung): ?>
    <p class="meldung fehler">Der Vertrag endet am <?= tag_text($ende) ?>, die Rechnung <a href="/admin/rechnung.php?id=<?= $rechnung['id'] ?>"><?= e($rechnung['nummer']) ?></a> geht aber bis zum <?= tag_text($rechnung['bis']) ?>. Storniere sie und lass sie neu schreiben, dann wird nur bis zum Ende berechnet.</p>
<?php endforeach; ?>
<?php if ($naechste): ?>
    <p>So geht es weiter:</p>
    <ul class="akte">
<?php foreach ($naechste as $zeitraum): ?>
        <li><div><strong><?= euro(rechnung_berechnen($vertrag, $zeitraum['voll'], $zeitraum['teil'])['brutto']) ?></strong> <?= $zeitraum['faellig'] <= $heute ? 'ist jetzt fällig' : 'am ' . tag_text($zeitraum['faellig']) ?><br>
            <span class="hilfe">Für <?= rechnungszeitraum($zeitraum) ?><?= $zeitraum['teil'] ? ', der letzte Zeitraum anteilig' : '' ?></span></div></li>
<?php endforeach; ?>
    </ul>
<?php elseif ($vertrag['rechnung_an'] && $ende): ?>
    <p>Der Vertrag endet am <?= tag_text($ende) ?>. Bis dahin ist alles berechnet.</p>
<?php elseif (!$vertrag['rechnung_an']): ?>
    <p>Für diesen Vertrag entstehen keine Rechnungen von selbst.</p>
<?php endif; ?>
    <form method="post" class="knopfreihe" data-sofort>
        <?= csrf_feld() ?>
        <a class="knopf zweitrangig" href="/admin/vertrag-abrechnung.php?id=<?= $vertrag['id'] ?>"><?= $vertrag['rechnung_an'] ? 'Ändern' : 'Einrichten' ?></a>
<?php if (!$hindernisse && $naechste && $naechste[0]['faellig'] <= $heute): ?>
        <button class="knopf" name="aktion" value="abrechnen">Fällige Rechnungen jetzt schreiben</button>
<?php endif; ?>
    </form>
<?php einzug_kasten($vertrag); ?>
<?php if ($rechnungen) {
    rechnungsliste(array_slice($rechnungen, 0, 12), false);
} ?>
</section>
<?php
}

/** Konto, Vorlage und Stand der automatischen Abbuchung im Kasten „Abrechnung“. */
function einzug_kasten(array $vertrag): void
{
    $konto = vertrag_konto($vertrag);
    if (!$konto) {
        return;
    }
    $vorlage = vertrag_vorlage($vertrag);
    echo '<p><strong>Konto:</strong> ' . e($konto['name']) . ($vorlage ? '<br><strong>Vorlage:</strong> ' . e($vorlage['name']) : '') . "</p>\n";
    if (!$vertrag['einzug_an'] || !stripe_verbunden($konto['id'])) {
        return;
    }
    $einzug = einzug_laden($vertrag['id']);
    $da = $einzug && $einzug['mittel'] !== '';
    if ($da && $einzug['gestoppt'] !== '') {
        echo '<p class="meldung fehler">Es wird nicht mehr abgebucht. ' . e($einzug['gestoppt']) . " Der Kunde kann im Kundenbereich eine neue Zahlungsart einrichten.</p>\n";
    }
    echo '<p><strong>Abbuchung:</strong> ' . ($da ? e(einzug_text($einzug)) . ', eingerichtet am ' . date('d.m.Y', $einzug['eingerichtet_am']) : 'Der Kunde hat die Zahlung noch nicht eingerichtet. Bis dahin bekommt er Rechnungen zum Überweisen.')
        . (stripe_test($konto['id']) ? ' <span class="marker">Testmodus</span>' : '') . "</p>\n";
    if (!$da && einzug_moeglich($vertrag)) {
        echo '<form method="post" class="knopfreihe" data-sofort>' . csrf_feld() . '<button class="knopf klein zweitrangig" name="aktion" value="einzug-mail">Kunden per E-Mail bitten</button></form>' . "\n";
    }
}

/** Meldung, wenn Rechnungen nicht beim Kunden ankamen, für Übersicht und Rechnungen. */
function rechnungspost_meldung(): void
{
    $anzahl = (int) abfrage("SELECT COUNT(*) FROM rechnungen WHERE mail_fehler <> '' AND verschickt_am IS NULL AND kunde IS NOT NULL")->fetchColumn();
    if ($anzahl > 0) {
        echo '<p class="meldung fehler">' . ($anzahl === 1 ? 'Eine Rechnung ging' : $anzahl . ' Rechnungen gingen') . ' nicht per E-Mail raus. Der Grund steht bei der Rechnung unter „Zahlung“. Morgen wird es noch einmal versucht.</p>' . "\n";
    }
}

/** Meldung, wenn die Verbindung mit Stripe gestört ist, für Übersicht und Rechnungen. */
function stripe_meldungen(): void
{
    $problem = stripe_benutzt() ? zahlungen_stand()['problem'] : '';
    if ($problem !== '') {
        echo '<p class="meldung fehler">Das Abbuchen über Stripe klappt gerade nicht: ' . e($problem) . "</p>\n";
    }
}
