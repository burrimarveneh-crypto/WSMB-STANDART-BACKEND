<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechtliches');

$art = is_string($_GET['art'] ?? null) ? $_GET['art'] : '';
$name = rechtstexte()[$art] ?? weiterleiten('/admin/rechtliches.php');
$fehlt = rechtstext_fehlt($art);
$entwurf = rechtstext_entwurf($art);
$meldung = null;

if (eingabe('aktion') === 'uebernehmen' && !$fehlt) {
    if (hash_equals(rechtstext_kennung($entwurf), eingabe('kennung'))) {
        rechtstext_uebernehmen($art, $entwurf);
        protokollieren('Rechtstext übernommen', $name);
        hinweis_setzen(rechtstext_sichtbar($art) ? 'Der Text ist übernommen und steht jetzt auf der Website.' : 'Der Text ist übernommen. Zu sehen ist er, sobald es im Design die Seite dafür gibt.');
        weiterleiten('/admin/rechtstext.php?art=' . $art);
    }
    $meldung = 'Der Text hat sich inzwischen geändert. Bitte prüfe die neue Vorschau.';
}

$zustand = rechtstext_zustand($art);
$fassung = rechtstext_laden($art);
$firmendaten = array_merge(...array_values(einstellungs_gruppen()['firmendaten']));

admin_kopf($name, zurueck: ['/admin/rechtliches.php', 'Zurück zu Rechtliches'], aktion: rechtstext_marker($zustand));
fehlermeldung($meldung);
?>
<?php if (!rechtstext_sichtbar($art)): ?>
<div class="tipp">
    <p><strong>Im Design fehlt die Seite „<?= $name ?>“</strong><br>Erst wenn es sie gibt, sehen Besucher diesen Text. Wer das Design baut, findet die Anleitung in DESIGN.md unter „Rechtstexte“.</p>
</div>
<?php endif; ?>
<?php if ($fehlt): ?>
<section class="karte">
    <h2>Es fehlen noch Angaben</h2>
    <ul class="fehlliste">
<?php foreach ($fehlt as $schluessel => $text): $bereich = isset($firmendaten[$schluessel]) ? 'firmendaten' : 'rechtliches'; ?>
        <li><span><?= e($text) ?></span><?php if (darf($bereich)): ?><a class="knopf klein zweitrangig" href="/admin/<?= $bereich ?>.php#<?= e($schluessel) ?>" aria-label="<?= e($text) ?> ergänzen">Ergänzen</a><?php else: ?><span class="hilfe">Ändert ein Administrator</span><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
</section>
<?php elseif ($zustand !== 'aktuell'): ?>
<form method="post" class="karte">
    <h2>Prüfen und übernehmen</h2>
    <p><?= $fassung
        ? 'Angaben oder Textbausteine haben sich geändert. Auf der Website steht noch die Fassung vom ' . date('d.m.Y', $fassung['zeit']) . '.'
        : 'Dieser Text steht noch nicht auf der Website.' ?> Lies die Vorschau unten durch, bevor du ihn übernimmst.</p>
    <p class="hilfe">Die Bausteine ersetzen keine Rechtsberatung. Prüfe, ob der Text zu diesem Unternehmen und dieser Website passt.</p>
    <?= csrf_feld() ?>
    <input type="hidden" name="kennung" value="<?= rechtstext_kennung($entwurf) ?>">
    <button class="knopf" name="aktion" value="uebernehmen">Auf die Website übernehmen</button>
</form>
<?php endif; ?>
<section class="karte">
    <h2><?= $zustand === 'aktuell' && rechtstext_sichtbar($art) ? 'Text auf der Website' : 'Vorschau' ?></h2>
    <div class="rechtsvorschau"><?= rechtstext_html($entwurf) ?></div>
    <p class="hilfe">Stand der Bausteine: <?= BAUSTEINE_DEUTSCHLAND ?></p>
</section>
<?php if ($fassung && $zustand !== 'aktuell'): ?>
<details class="karte">
    <summary>Bisherige Fassung auf der Website ansehen</summary>
    <div class="rechtsvorschau"><?= rechtstext_html($fassung['inhalt']) ?></div>
</details>
<?php endif;
admin_fuss();
