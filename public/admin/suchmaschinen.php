<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/einstellungsseite.php';

einstellungsseite('SEO', 'suchmaschinen', function (): void {
    $punkte = seo_pruefen();
    $offen = array_filter($punkte, fn (array $punkt): bool => !$punkt[0]);
    $fertig = array_filter($punkte, fn (array $punkt): bool => $punkt[0]);
    $fehlend = count(fehlende_adressen());
    ?>
<p>SEO sorgt dafür, dass man die Website bei Google und anderen Suchmaschinen gut findet.</p>
<section class="karte" id="check">
    <h2>SEO-Check<?= $offen ? '' : '<span class="marker gut">Alles erledigt</span>' ?></h2>
    <p><strong><?= count($fertig) ?> von <?= count($punkte) ?></strong> Punkten sind erfüllt.</p>
    <progress value="<?= count($fertig) ?>" max="<?= count($punkte) ?>" aria-label="Erfüllte Punkte"></progress>
    <ul class="fehlliste">
<?php foreach ($offen as [, $name, $text, $ziel]): ?>
        <li><span><strong><?= e($name) ?></strong><br><span class="hilfe"><?= e($text) ?></span></span><?php if (darf_oeffnen($ziel)): ?><a class="knopf klein zweitrangig" href="<?= e($ziel) ?>" aria-label="<?= e($name) ?> bearbeiten">Bearbeiten</a><?php endif; ?></li>
<?php endforeach; ?>
    </ul>
<?php if ($fertig): ?>
    <details>
        <summary>Erfüllte Punkte ansehen</summary>
        <ul><?php foreach ($fertig as $punkt) { echo '<li>' . e($punkt[1]) . '</li>'; } ?></ul>
    </details>
<?php endif; ?>
</section>
<section class="karte">
    <h2>So sehen die Seiten bei Google aus</h2>
    <ul class="trefferliste">
<?php foreach (array_keys(seiten()) as $schluessel): $seite = seite_laden((string) $schluessel); ?>
        <li>
            <div class="suchvorschau">
                <p class="adresse"><?= e(preg_replace('~^https?://~', '', basis_adresse()) . '/' . $seite['adresse']) ?></p>
                <p class="titel"><?= e(mb_strimwidth(seitentitel($seite), 0, TITEL_LAENGE + 1, '…')) ?></p>
                <p><?= e(mb_strimwidth(seitenbeschreibung($seite), 0, BESCHREIBUNG_LAENGE[1] + 1, '…')) ?: 'Ohne Beschreibung sucht sich Google selbst einen Text aus.' ?></p>
<?php if (!$seite['google']): ?>
                <p class="hilfe">Diese Seite ist von Google ausgenommen.</p>
<?php endif; ?>
            </div>
<?php if (darf('seiten')): ?>
            <a class="knopf klein zweitrangig" href="/admin/seite.php?seite=<?= e($schluessel) ?>" aria-label="<?= e($seite['name']) ?> bearbeiten">Bearbeiten</a>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
    <p class="hilfe">Das ist eine Annäherung. Google entscheidet selbst, was es anzeigt.</p>
</section>
<ul class="liste">
    <li><a class="zeile" href="/admin/weiterleitungen.php">
        <span class="zeilensymbol"><?= symbol('weiterleitung') ?></span>
        <span class="haupt"><strong>Weiterleitungen</strong><span class="hilfe">Alte Adressen auf neue Seiten führen</span></span>
        <span class="neben"><?= $fehlend ? '<span class="marker">' . $fehlend . ($fehlend === 1 ? ' tote Adresse' : ' tote Adressen') . '</span>' : '' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
    <li><a class="zeile" href="/admin/hauptadresse.php">
        <span class="zeilensymbol"><?= symbol('startseite') ?></span>
        <span class="haupt"><strong>Hauptadresse</strong><span class="hilfe">Festlegen, ob die Website mit oder ohne „www“ läuft</span></span>
        <span class="neben"><span class="hilfe"><?= e(hauptadresse()) ?: 'Nicht festgelegt' ?></span></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php foreach (darf_zu_google() ? ['sitemap.xml' => ['Sitemap', 'Verzeichnis aller Seiten, wird automatisch erstellt'], 'robots.txt' => ['robots.txt', 'Regeln für Suchmaschinen, wird automatisch erstellt']] : [] as $datei => [$name, $text]): ?>
    <li><a class="zeile" href="/<?= $datei ?>" target="_blank" rel="noopener">
        <span class="zeilensymbol"><?= symbol('seiten') ?></span>
        <span class="haupt"><strong><?= $name ?></strong><span class="hilfe"><?= $text ?></span></span>
        <?= symbol('extern') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php });
