<?php
declare(strict_types=1);

/* Teil der Kundenakte (admin/kunde.php): Zugänge, vorgeschlagene Kontaktdaten und Nachrichten. Benutzt $kunde, $id und die Fehler von dort. */

$zugaenge = kundenzugaenge($kunde);
$einladbar = array_diff_key(kunde_personen($kunde), array_flip(array_column($zugaenge, 'email')));
$vorschlag = kundenaenderung($id);
$nachrichten = kundennachrichten($id);
$ungelesen = array_filter($nachrichten, fn (array $n): bool => $n['vom_kunden'] === 1 && $n['gelesen'] === 0);
?>
<section class="karte" id="kundenbereich">
    <h2>Kundenbereich</h2>
<?php if (!kundenbereich_aktiv()): ?>
    <p class="hilfe">Der Kundenbereich ist auf dieser Website noch nicht eingeschaltet. <a href="/admin/kundenbereich.php">Ansehen, was fehlt</a></p>
<?php endif; ?>
<?php if ($vorschlag): ?>
    <div class="tipp">
        <div><strong>Neue Kontaktdaten von <?= e($vorschlag['wer']) ?></strong>
            <ul>
<?php foreach ($vorschlag['werte'] as $feld => $wert): ?>
                <li><?= e(kunde_felder()[$feld][0]) ?>: <?= $kunde[$feld] === '' ? '' : '<s>' . e($kunde[$feld]) . '</s> ' ?><strong><?= $wert === '' ? 'Leer' : e($wert) ?></strong></li>
<?php endforeach; ?>
            </ul></div>
        <form method="post" class="bildaktionen" data-sofort>
            <?= csrf_feld() ?>
            <input type="hidden" name="zeit" value="<?= $vorschlag['zeit'] ?>">
            <button class="knopf klein" name="aktion" value="daten-uebernehmen">Übernehmen</button>
            <button class="knopf klein zweitrangig" name="aktion" value="daten-verwerfen">Verwerfen</button>
        </form>
    </div>
<?php endif; ?>
<?php if ($zugaenge || $einladbar): ?>
    <ul class="akte">
<?php foreach ($zugaenge as $zugang): ?>
        <li><div><strong><?= e($zugang['name'] ?? $zugang['email']) ?></strong> <span class="marker<?= $zugang['gilt'] ? ' gut' : '' ?>"><?= $zugang['gesperrt'] ? 'Gesperrt' : ($zugang['gilt'] ? 'Aktiv' : 'Ruht') ?></span><br>
                <span class="hilfe"><?= $zugang['name'] === null ? 'Diese Adresse steht nicht mehr in der Akte. Anmelden geht damit nicht.' : e($zugang['email']) . ', ' . ($zugang['zuletzt'] === null ? 'noch nie angemeldet' : 'zuletzt angemeldet am ' . date('d.m.Y', $zugang['zuletzt'])) ?></span></div>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="zugang" value="<?= $zugang['id'] ?>">
                <input type="hidden" name="email" value="<?= e($zugang['email']) ?>">
<?php if ($zugang['gilt'] && kundenbereich_aktiv()): ?>
                <button class="knopf klein zweitrangig" name="aktion" value="einladen">Erneut einladen</button>
<?php endif; ?>
                <button class="knopf klein zweitrangig" name="aktion" value="sperren"><?= $zugang['gesperrt'] ? 'Entsperren' : 'Sperren' ?></button>
                <button class="knopf klein zweitrangig weg" name="aktion" value="zugang-loeschen"><?= symbol('loeschen') ?>Löschen</button>
            </form></li>
<?php endforeach; ?>
<?php foreach (kundenbereich_aktiv() ? $einladbar : [] as $adresse => $person): ?>
        <li><div><strong><?= e($person) ?></strong><br><span class="hilfe"><?= e($adresse) ?>, noch kein Zugang</span></div>
            <form method="post" class="bildaktionen" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="email" value="<?= e($adresse) ?>">
                <button class="knopf klein" name="aktion" value="einladen">Einladen</button>
            </form></li>
<?php endforeach; ?>
    </ul>
<?php elseif (kundenbereich_aktiv()): ?>
    <p class="hilfe">Trage zuerst eine E-Mail-Adresse in die Akte ein. Damit meldet sich der Kunde an.</p>
<?php endif; ?>
<?php if (kundenbereich_aktiv() && darf_kundenansicht($id)): ?>
    <form method="post" action="/admin/kundenbereich-ansicht.php?id=<?= $id ?>" target="_blank" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf klein zweitrangig"><?= symbol('ansehen') ?>So sieht es der Kunde</button>
    </form>
<?php endif; ?>
</section>
<?php if ($zugaenge || $nachrichten): ?>
<section class="karte" id="nachrichten">
    <h2>Nachrichten<?= $ungelesen ? '<span class="marker farbe-rot">' . count($ungelesen) . ' neu</span>' : '' ?></h2>
    <form method="post" novalidate>
        <?= csrf_feld() ?>
        <input type="hidden" name="bis" value="<?= $nachrichten[0]['id'] ?? 0 ?>">
<?php formularfeld('nachricht', $nachrichtfeld[0], $nachricht, ['typ' => 'mehrzeilig', 'pflicht' => true, 'fehler' => $nachrichtfehler, 'hilfe' => 'Der Kunde bekommt eine E-Mail, dass es etwas Neues gibt. Der Text steht nur im Kundenbereich.']); ?>
        <div class="knopfreihe">
            <button class="knopf" name="aktion" value="antworten">Senden</button>
<?php if ($ungelesen): ?>
            <button class="knopf zweitrangig" name="aktion" value="gelesen">Als gelesen markieren</button>
<?php endif; ?>
        </div>
    </form>
<?php if ($nachrichten): ?>
    <ul class="akte notizen">
<?php foreach ($nachrichten as $eintrag): $datei = $eintrag['datei'] === '' ? null : datei_finden($eintrag['datei']); ?>
        <li<?= in_array($eintrag, $ungelesen, true) ? ' class="angeheftet"' : '' ?>><div>
            <p class="hilfe"><strong><?= e($eintrag['wer']) ?></strong>, <?= date('d.m.Y, H:i', $eintrag['zeit']) ?> Uhr<?= $eintrag['vom_kunden'] ? '' : ', von uns' ?></p>
            <p><?= nl2br(e($eintrag['text'])) ?></p>
<?php if ($datei): ?>
            <p><?= darf('herunterladen') ? '<a href="/admin/kundendatei.php?kunde=' . $id . '&amp;datei=' . basename($datei['bezug']) . '" target="_blank" rel="noopener">' . e($datei['name']) . '</a>' : e($datei['name']) ?></p>
<?php endif; ?>
        </div></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<?php endif; ?>
