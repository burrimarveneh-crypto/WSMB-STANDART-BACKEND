<?php
declare(strict_types=1);

/** Ein Formularfeld mit Beschriftung, Hilfe und Fehlertext. */
function formularfeld(string $name, string $beschriftung, string $wert = '', array $optionen = []): void
{
    $typ = $optionen['typ'] ?? 'text';
    $fehler = $optionen['fehler'] ?? null;
    $hilfe = $optionen['hilfe'] ?? null;
    $beschreibung = array_filter([$hilfe ? $name . '-hilfe' : null, $fehler ? $name . '-fehler' : null]);
    $attribute = ' id="' . e($name) . '" name="' . e($name) . '"'
        . (($optionen['pflicht'] ?? false) ? ' required' : '')
        . (isset($optionen['autocomplete']) ? ' autocomplete="' . e($optionen['autocomplete']) . '"' : '')
        . ($beschreibung ? ' aria-describedby="' . e(implode(' ', $beschreibung)) . '"' : '')
        . ($fehler ? ' aria-invalid="true"' : '');

    echo '<div class="feld"><label for="' . e($name) . '">' . e($beschriftung) . '</label>';
    if ($typ === 'mehrzeilig') {
        echo '<textarea rows="4"' . $attribute . ">\n" . e($wert) . '</textarea>';
    } elseif ($typ === 'auswahl') {
        echo '<select' . $attribute . '><option value="">Bitte wählen</option>';
        foreach ($optionen['optionen'] as $option) {
            echo '<option' . ($option === $wert ? ' selected' : '') . '>' . e($option) . '</option>';
        }
        echo '</select>';
    } else {
        echo '<input type="' . e($typ) . '" value="' . e($wert) . '"' . $attribute . '>';
    }
    if ($hilfe) {
        echo '<p class="hilfe" id="' . e($name) . '-hilfe">' . e($hilfe) . '</p>';
    }
    if ($fehler) {
        echo '<p class="feldfehler" id="' . e($name) . '-fehler">' . e($fehler) . '</p>';
    }
    echo "</div>\n";
}

/** Gibt Formularfelder aus einer Felddefinition aus, siehe felder.php. */
function felder_ausgeben(array $felder, array $werte, array $fehler): void
{
    foreach ($felder as $name => $feld) {
        $wert = $werte[$name] ?? $feld['standard'] ?? '';
        $optionen = [
            'typ' => ['telefon' => 'tel', 'datum' => 'date'][$feld[1]] ?? $feld[1],
            'pflicht' => $feld['pflicht'] ?? false,
            'hilfe' => $feld['hilfe'] ?? null,
            'fehler' => $fehler[$name] ?? null,
            'optionen' => $feld['optionen'] ?? [],
        ];
        match ($feld[1]) {
            'schalter' => schalter($name, $feld[0], $wert === '1', $optionen['hilfe']),
            'bild' => bildfeld($name, $feld[0], $wert, $optionen),
            default => formularfeld($name, $feld[0], $wert, $optionen),
        };
    }
}

function schalter(string $name, string $beschriftung, bool $an, ?string $hilfe = null): void
{
    echo '<div class="feld"><label class="haken"><input type="checkbox" id="' . e($name) . '" name="' . e($name) . '" value="1"'
        . ($an ? ' checked' : '') . ($hilfe ? ' aria-describedby="' . e($name) . '-hilfe"' : '') . '> ' . e($beschriftung) . '</label>'
        . ($hilfe ? '<p class="hilfe" id="' . e($name) . '-hilfe">' . e($hilfe) . '</p>' : '') . "</div>\n";
}

/** Zeigt das gewählte Bild. Die Auswahl öffnet bildauswahl.js als Fenster mit allen Medien. */
function bildfeld(string $name, string $beschriftung, string $wert, array $optionen): void
{
    $bild = $wert !== '' ? bild_finden($wert) : null;
    $fehler = $optionen['fehler'];
    ?>
<div class="feld bildfeld" role="group" aria-label="<?= e($beschriftung) ?>" data-bildfeld>
    <span class="beschriftung"><?= e($beschriftung) ?></span>
    <input type="hidden" id="<?= e($name) ?>" name="<?= e($name) ?>" value="<?= e($wert) ?>" data-bildwert>
    <div class="bildplatz" data-bildplatz><?= $bild ? bild_html(['alt' => ''] + $bild, 'klein') : '' ?></div>
    <div class="knopfreihe">
        <button type="button" class="knopf klein zweitrangig" data-bild-waehlen><?= symbol('medien') ?>Bild auswählen</button>
        <button type="button" class="knopf klein zweitrangig weg" data-bild-entfernen<?= $wert === '' ? ' hidden' : '' ?>><?= symbol('loeschen') ?>Entfernen</button>
    </div>
<?php if ($optionen['hilfe']): ?>
    <p class="hilfe"><?= e($optionen['hilfe']) ?></p>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="feldfehler"><?= e($fehler) ?></p>
<?php endif; ?>
</div>
    <?php
}
