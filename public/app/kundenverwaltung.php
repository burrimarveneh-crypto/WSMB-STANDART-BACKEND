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

/** Umschalter zwischen Kunden, Verträgen und Kundenbereich. Gezeigt wird, was der Benutzer sehen darf. */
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
        && (darf('termine') || !termine_zum_kunden($kunde)) && (darf('kundenbereich') || !kundenbereich_benutzt($kunde['id']));
}

/** Die Ansicht des Kunden zeigt Verträge, Termine und Dateien. Sie darf niemandem mehr zeigen, als er im Backend sieht. */
function darf_kundenansicht(): bool
{
    return darf('vertraege') && darf('termine') && darf('herunterladen');
}
