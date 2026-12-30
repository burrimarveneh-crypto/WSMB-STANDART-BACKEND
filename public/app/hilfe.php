<?php
declare(strict_types=1);
require_once __DIR__ . '/hilfetexte.php';

/** Darf der angemeldete Benutzer diese Anleitung sehen? */
function hilfe_sichtbar(string|array $wer): bool
{
    foreach ((array) $wer as $bedingung) {
        $frei = match ($bedingung) {
            'leitung' => leitet_team(),
            'admin' => ist_admin(),
            'inhalte' => darf_inhalte(),
            default => darf($bedingung),
        };
        if (!$frei) {
            return false;
        }
    }
    return true;
}

/** Name der Gruppe, unter der eine Anleitung in der Übersicht steht. */
function hilfe_gruppe(string|array $wer): string
{
    $bereich = ((array) $wer)[0] ?? '';
    return match ($bereich) {
        '' => 'Grundlagen',
        'inhalte' => 'Inhalte',
        'leitung', 'admin' => 'Verwaltung',
        default => bereiche()[$bereich][0],
    };
}

function hilfe_thema(string $schluessel, array $thema, string $seite): void
{
    [$frage, , $seiten, $schritte, $worte] = $thema;
    $text = fn (string $text): string => e(strtr($text, ['{mehrzahl}' => einstellung('kunden_mehrzahl'), '{einzahl}' => einstellung('kunden_einzahl')]));
    ?>
<details class="hilfethema" data-thema="<?= e($schluessel) ?>" data-worte="<?= e($worte) ?>">
    <summary><?= $text($frage) ?></summary>
    <ol>
<?php foreach ($schritte as $schritt): ?>
        <li><?= $text($schritt) ?></li>
<?php endforeach; ?>
    </ol>
<?php if (isset($thema[5])): ?>
    <p class="hilfe"><?= $text($thema[5]) ?></p>
<?php endif; ?>
<?php if ($seiten[0] !== $seite): ?>
    <a class="knopf klein zweitrangig" href="/admin/<?= $seiten[0] === 'index' ? '' : e($seiten[0]) . '.php' ?>">Seite öffnen<?= symbol('weiter') ?></a>
<?php endif; ?>
</details>
<?php
}

/** Suche und alle Anleitungen, zuerst die zur Seite, auf der die Hilfe geöffnet wurde. Gesucht wird im Browser (hilfe.js). */
function hilfe_ausgeben(string $seite): void
{
    $hier = [];
    $gruppen = [];
    foreach (HILFETEXTE as $schluessel => $thema) {
        if (!hilfe_sichtbar($thema[1])) {
            continue;
        }
        if (in_array($seite, $thema[2], true)) {
            $hier[$schluessel] = $thema;
        } else {
            $gruppen[hilfe_gruppe($thema[1])][$schluessel] = $thema;
        }
    }
    ?>
<div class="hilfesuche" data-hilfesuche hidden>
    <label for="hilfe-frage">Deine Frage</label>
    <input type="search" id="hilfe-frage" placeholder="z. B. Termin absagen" autocomplete="off" maxlength="100">
</div>
<div data-hilfetreffer aria-live="polite" hidden></div>
<div data-hilfethemen>
<?php if ($hier): ?>
    <h2>Zu dieser Seite</h2>
<?php foreach ($hier as $schluessel => $thema) { hilfe_thema($schluessel, $thema, $seite); } ?>
<?php endif; ?>
    <h2><?= $hier ? 'Weitere Themen' : 'Alle Themen' ?></h2>
<?php foreach ($gruppen as $name => $themen): ?>
    <details class="hilfegruppe">
        <summary><?= e($name) ?></summary>
<?php foreach ($themen as $schluessel => $thema) { hilfe_thema($schluessel, $thema, $seite); } ?>
    </details>
<?php endforeach; ?>
</div>
<?php
}
