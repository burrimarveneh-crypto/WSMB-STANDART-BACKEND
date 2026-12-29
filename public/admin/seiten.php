<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
admin_starten();
anmeldung_verlangen(bereich: 'seiten');

const SICHTBARE_EBENEN = 2;

/** Eine Seite mit allen Unterseiten. Was tiefer als SICHTBARE_EBENEN liegt, steckt gemeinsam in einem Aufklappmenü. */
function seitenzweig(string $schluessel, int $ebene, array $besucher): void
{
    $seite = seiten()[$schluessel];
    $unterseiten = array_keys(unterseiten($schluessel));
    $einklappen = $unterseiten && $ebene === SICHTBARE_EBENEN;
    ?>
<li>
    <a class="zeile" href="/admin/seite.php?seite=<?= e($schluessel) ?>">
        <span class="zeilensymbol"><?= symbol($ebene === 0 ? 'startseite' : 'seiten') ?></span>
        <span class="haupt"><strong><?= e($seite['name']) ?></strong><span class="hilfe">/<?= e($seite['adresse']) ?><?= ist_geschuetzt($schluessel) ? ', mit Passwort geschützt' : '' ?></span></span>
        <span class="neben"><strong><?= zahl((int) ($besucher[$schluessel] ?? 0)) ?> Besucher</strong><span class="hilfe">letzte 30 Tage</span></span>
        <?= symbol('weiter') ?>
    </a>
<?php if ($einklappen): $anzahl = seiten_darunter($schluessel); ?>
    <details class="tiefer">
        <summary><?= $anzahl === 1 ? '1 weitere Unterseite' : $anzahl . ' weitere Unterseiten' ?></summary>
<?php endif; ?>
<?php if ($unterseiten): ?>
    <ul class="unterseiten">
<?php foreach ($unterseiten as $unterseite) { seitenzweig((string) $unterseite, $ebene + 1, $besucher); } ?>
    </ul>
<?php endif; ?>
<?php if ($einklappen): ?>
    </details>
<?php endif; ?>
</li>
    <?php
}

function seiten_darunter(string $schluessel): int
{
    $unterseiten = array_keys(unterseiten($schluessel));
    return count($unterseiten) + array_sum(array_map(fn (int|string $name): int => seiten_darunter((string) $name), $unterseiten));
}

admin_kopf('Seiten');
?>
<ul class="liste">
<?php seitenzweig(seite_nach_adresse('')['schluessel'], 0, besucher_je_seite()); ?>
</ul>
<?php admin_fuss();
