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
        . (isset($optionen['liste']) ? ' list="' . e($optionen['liste']) . '" autocomplete="off"' : '')
        . (isset($optionen['autocomplete']) ? ' autocomplete="' . e($optionen['autocomplete']) . '"' : '')
        . ($beschreibung ? ' aria-describedby="' . e(implode(' ', $beschreibung)) . '"' : '')
        . ($fehler ? ' aria-invalid="true"' : '');

    echo '<div class="feld"><label for="' . e($name) . '">' . e($beschriftung) . '</label>';
    if (in_array($typ, ['mehrzeilig', 'formatiert'], true)) {
        // Die Knöpfe zum Formatieren setzt admin.js dazu.
        echo '<textarea rows="' . ($typ === 'formatiert' ? '12" data-formatieren' : '4"') . $attribute . ">\n" . e($wert) . '</textarea>';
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

const FORMAT_HILFE = '## am Zeilenanfang macht eine Zwischenüberschrift, - einen Listenpunkt, **Text** fett und [Text](https://…) einen Link. Eine Leerzeile beginnt einen neuen Absatz.';

/** Gibt Formularfelder aus einer Felddefinition aus, siehe felder.php. */
function felder_ausgeben(array $felder, array $werte, array $fehler): void
{
    foreach ($felder as $name => $feld) {
        $wert = $werte[$name] ?? $feld['standard'] ?? '';
        $optionen = [
            'typ' => ['telefon' => 'tel', 'datum' => 'date', 'uhrzeit' => 'time', 'iban' => 'text'][$feld[1]] ?? $feld[1],
            'pflicht' => $feld['pflicht'] ?? false,
            'hilfe' => trim(($feld['hilfe'] ?? '') . ($feld[1] === 'formatiert' ? ' ' . FORMAT_HILFE : '')) ?: null,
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

/** Feld zum Hochladen. $datei ist die vorhandene Datei oder null, $adresse öffnet sie. Was der Benutzer nicht darf, fehlt. */
function dateifeld(string $name, string $beschriftung, ?array $datei, string $adresse, array $optionen): void
{
    $fehler = $optionen['fehler'];
    $pflicht = $optionen['pflicht'];
    $endungen = implode(',', array_map(fn (string $endung): string => '.' . $endung, array_keys(DATEI_TYPEN)));
    ?>
<div class="feld">
<?php if (darf('hochladen')): ?>
    <label for="<?= e($name) ?>"><?= e($beschriftung) ?></label>
<?php else: ?>
    <span class="beschriftung"><?= e($beschriftung) ?></span>
<?php endif; ?>
<?php if ($datei): ?>
    <p class="datei-da"><?= symbol('seiten') ?><?php if (darf('herunterladen')): ?><a href="<?= e($adresse) ?>" target="_blank" rel="noopener"><?= e($datei['name']) ?></a><?php else: ?><strong><?= e($datei['name']) ?></strong><?php endif; ?> <span class="hilfe"><?= datei_groesse($datei['groesse']) ?>, <?= date('d.m.Y, H:i', $datei['erstellt_am']) ?> Uhr</span></p>
<?php endif; ?>
<?php if (darf('hochladen')): ?>
    <input type="file" id="<?= e($name) ?>" name="<?= e($name) ?>" accept="<?= e($endungen) ?>"<?= $fehler ? ' aria-invalid="true"' : '' ?> aria-describedby="<?= e($name) ?>-hilfe">
    <p class="hilfe" id="<?= e($name) ?>-hilfe"><?= e(trim(($optionen['hilfe'] ?? '') . ($datei ? ' Eine neue Datei ersetzt die alte, der Link bleibt gleich.' : '')
        . ' PDF, Word, Excel, PowerPoint, Bild, Text oder ZIP, höchstens ' . datei_groesse(datei_hoechstgroesse()) . '.')) ?></p>
<?php elseif (!$datei): ?>
    <p class="hilfe">Noch keine Datei. Hochladen ist für dich nicht freigegeben.</p>
<?php endif; ?>
<?php if ($datei && !$pflicht): ?>
    <label class="haken"><input type="checkbox" name="<?= e($name) ?>_weg" value="1"> Datei entfernen</label>
<?php endif; ?>
<?php if ($fehler): ?>
    <p class="feldfehler"><?= e($fehler) ?></p>
<?php endif; ?>
</div>
    <?php
}

/** Zeigt das gewählte Bild. Die Auswahl öffnet bildauswahl.js als Fenster mit allen Bildern. */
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
