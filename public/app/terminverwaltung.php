<?php
declare(strict_types=1);

/* Gemeinsames der Adminseiten unter „Termine“. Daten und Regeln stehen in termine.php, E-Mails in terminpost.php. */

const TERMIN_SEITEN = ['termine' => 'Kalender', 'terminarten' => 'Terminarten', 'terminzeiten' => 'Buchbare Zeiten', 'termineinstellungen' => 'Einstellungen'];

function termin_reiter(string $aktuell): void
{
    echo '<nav class="zeitraum" aria-label="Bereich">';
    foreach (TERMIN_SEITEN as $seite => $name) {
        if ($seite !== 'termineinstellungen' || leitet_team()) {
            echo '<a href="/admin/' . $seite . '.php"' . ($seite === $aktuell ? ' aria-current="true"' : '') . '>' . $name . '</a>';
        }
    }
    echo "</nav>\n";
}

function termin_marker(array $termin): string
{
    $text = match (true) {
        $termin['wunsch'] !== null && $termin['wunsch'] > time() => 'Möchte verschieben',
        $termin['status'] === 'anfrage' && $termin['beginn'] <= time() => 'Nicht beantwortet',
        default => TERMIN_STATUS[$termin['status']],
    };
    return '<span class="marker' . (['Bestätigt' => ' gut', 'Anfrage' => ' farbe-rot', 'Möchte verschieben' => ' farbe-rot'][$text] ?? '') . '">' . $text . '</span>';
}

/** Name des Kalenders, aber nur wenn es mehrere gibt. */
function kalender_name(?int $id): string
{
    $alle = kalender_alle();
    return count($alle) < 2 || $id === null ? '' : ($alle[$id]['name'] ?? '');
}

function terminliste(array $termine): void
{
    echo '<ul class="liste">';
    foreach ($termine as $termin) {
        $zeit = $termin['wunsch'] !== null && $termin['wunsch'] > time() ? zeitraum_text($termin['wunsch'], $termin['wunsch'] + $termin['ende'] - $termin['beginn']) : termin_zeit($termin);
        ?>
    <li><a class="zeile" href="/admin/termin.php?id=<?= $termin['id'] ?>">
        <span class="zeilensymbol"><?= symbol('termine') ?></span>
        <span class="haupt"><strong><?= e($zeit) ?></strong><span class="hilfe"><?= e(implode(', ', array_filter([$termin['titel'], $termin['name'], kalender_name($termin['kalender'])]))) ?></span></span>
        <span class="neben"><?= termin_marker($termin) ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php
    }
    echo "</ul>\n";
}

/** Klasse für die Farbe einer Terminart. Termine ohne Terminart sind blau. */
function farbklasse(string $farbe): string
{
    return 'farbe-' . (['Türkis' => 'tuerkis', 'Grün' => 'gruen'][$farbe] ?? strtolower($farbe ?: 'Blau'));
}

/**
 * Alles, was an einem Tag im Kalender steht: [ganztags, Kästchen]. Ein Kästchen kennt Anfang und Ende in Minuten ab Mitternacht
 * und bekommt mit 'spur' und 'spuren' seinen Platz neben anderen zur selben Zeit.
 */
function kalendertag(array $termine, int $von, int $bis): array
{
    $ganz = $kaestchen = [];
    foreach ($termine as $termin) {
        $zeiten = $termin['status'] !== 'gesperrt' && $termin['wunsch'] !== null && $termin['wunsch'] > time()
            ? [[$termin['beginn'], false], [$termin['wunsch'], true]] : [[$termin['beginn'], false]];
        foreach ($zeiten as [$beginn, $wunsch]) {
            $ende = $beginn + $termin['ende'] - $termin['beginn'];
            if ($beginn >= $bis || $ende <= $von) {
                continue;
            }
            if ($beginn <= $von && $ende >= $bis) {
                $ganz[] = $termin;
                continue;
            }
            // Nach der Uhr gerechnet, damit es auch am Tag der Zeitumstellung stimmt.
            $minute = fn (int $zeit): int => (int) date('G', $zeit) * 60 + (int) date('i', $zeit);
            $anfang = $beginn <= $von ? 0 : $minute($beginn);
            $kaestchen[] = ['termin' => $termin, 'wunsch' => $wunsch, 'von' => $anfang, 'bis' => max($anfang + 5, $ende >= $bis ? 1440 : $minute($ende))];
        }
    }
    usort($kaestchen, fn (array $a, array $b): int => [$a['von'], -$a['bis']] <=> [$b['von'], -$b['bis']]);
    // Was sich überschneidet, bildet eine Gruppe und teilt sich die Breite. Sehr kurze Termine zählen wie 20 Minuten, so hoch sind sie gezeichnet.
    $gruppe = $spuren = [];
    $abschliessen = function () use (&$kaestchen, &$gruppe, &$spuren): void {
        foreach ($gruppe as $nummer) {
            $kaestchen[$nummer]['spuren'] = count($spuren);
        }
        $gruppe = $spuren = [];
    };
    foreach ($kaestchen as $nummer => $eintrag) {
        if ($spuren && $eintrag['von'] >= max($spuren)) {
            $abschliessen();
        }
        for ($spur = 0; ($spuren[$spur] ?? 0) > $eintrag['von']; $spur++);
        $spuren[$spur] = max($eintrag['bis'], $eintrag['von'] + 20);
        $kaestchen[$nummer]['spur'] = $spur;
        $gruppe[] = $nummer;
    }
    $abschliessen();
    return [$ganz, $kaestchen];
}

/** Fürs Protokoll: nur der Zeitpunkt, nie der Name. */
function termin_protokollieren(string $aktion, array $termin): void
{
    protokollieren($aktion, date('d.m.Y, H:i', $termin['beginn']) . ' Uhr');
}

/** Tag und Uhrzeit aus dem Formular als Zeitpunkt. */
function zeitpunkt(string $tag, string $uhrzeit): int
{
    return (int) strtotime($tag . ' ' . $uhrzeit);
}

/** Kalender aus einem Formular mit Namen. Gibt es nur einen, gilt der. */
function kalender_nach_name(string $name): ?int
{
    $alle = kalender_alle();
    foreach ($alle as $kalender) {
        if ($kalender['name'] === $name || count($alle) === 1) {
            return $kalender['id'];
        }
    }
    return null;
}
