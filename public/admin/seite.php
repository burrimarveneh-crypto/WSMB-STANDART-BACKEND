<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/besuche.php';
admin_starten();
anmeldung_verlangen(bereich: 'seiten');

$schluessel = is_string($_GET['seite'] ?? null) ? $_GET['seite'] : '';
$seite = seite_laden($schluessel) ?? weiterleiten('/admin/seiten.php');
$hier = '/admin/seite.php?seite=' . $schluessel;
$werte = ['google' => (string) $seite['google']] + $seite;
$fehler = [];
$meldung = $schutzfehler = null;
$platz = eingabe('platz');
$medium = $seite['medien'][$platz] ?? null;
// Texte und Listen, die das Design freigibt. Der Vorsatz verhindert doppelte Feldnamen auf dieser Seite.
$listen = array_filter($seite['texte'], fn (array $feld): bool => $feld[1] === 'liste');
$textfelder = $textwerte = $textfehler = [];
foreach (array_diff_key($seite['texte'], $listen) as $name => $feld) {
    $textfelder['text_' . $name] = $feld;
    $textwerte['text_' . $name] = seitentext_wert($schluessel, $name);
}
$feldname = eingabe('feld');

switch (eingabe('aktion')) {
    case 'speichern':
        [$werte, $fehler] = felder_pruefen(SEITEN_FELDER, $_POST);
        if ($fehler) {
            $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.';
            break;
        }
        seite_speichern($schluessel, $werte);
        protokollieren('Titel und SEO geändert', $seite['name']);
        hinweis_setzen('Titel und SEO sind gespeichert.');
        weiterleiten($hier);
    case 'texte':
        $alt = $textwerte;
        [$textwerte, $textfehler] = felder_pruefen($textfelder, $_POST);
        if ($textfehler) {
            $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.';
            break;
        }
        $geaendert = array_keys(array_diff_assoc($textwerte, $alt));
        foreach ($geaendert as $name) {
            seitentext_speichern($schluessel, substr($name, 5), $textwerte[$name]);
        }
        if ($geaendert) {
            protokollieren('Texte geändert', $seite['name'] . ': ' . implode(', ', array_map(fn (string $name): string => $textfelder[$name][0], $geaendert)));
        }
        hinweis_setzen('Die Texte sind gespeichert.');
        weiterleiten($hier . '#texte');
    case 'text-original':
        if (isset($seite['texte'][$feldname])) {
            seitentext_zuruecksetzen($schluessel, $feldname);
            protokollieren('Text zurückgesetzt', $seite['name'] . ': ' . $seite['texte'][$feldname][0]);
            hinweis_setzen('„' . $seite['texte'][$feldname][0] . '“ zeigt wieder den ursprünglichen Inhalt.');
        }
        weiterleiten($hier . '#texte');
    case 'eintrag-hoch':
    case 'eintrag-runter':
        if (isset($listen[$feldname])) {
            $schritt = eingabe('aktion') === 'eintrag-hoch' ? -1 : 1;
            seitenliste_aendern($schluessel, $feldname, function (array $eintraege) use ($schritt): array {
                $von = array_search(eingabe('eintrag'), array_column($eintraege, 'id'), true);
                if ($von !== false && isset($eintraege[$von + $schritt])) {
                    [$eintraege[$von], $eintraege[$von + $schritt]] = [$eintraege[$von + $schritt], $eintraege[$von]];
                }
                return $eintraege;
            });
            protokollieren('Reihenfolge geändert', $seite['name'] . ': ' . $listen[$feldname][0]);
        }
        weiterleiten($hier . '#liste-' . (isset($listen[$feldname]) ? $feldname : ''));
    case 'schutz':
        if (!schutz_moeglich($schluessel)) {
            weiterleiten($hier);
        }
        if (mb_strlen(eingabe('seitenpasswort')) < SCHUTZ_MINDESTLAENGE) {
            $schutzfehler = 'Bitte mindestens ' . SCHUTZ_MINDESTLAENGE . ' Zeichen eingeben.';
            $meldung = 'Noch nicht gespeichert. Das Passwort ist zu kurz.';
            break;
        }
        schutz_setzen($schluessel, eingabe('seitenpasswort'));
        protokollieren('Passwortschutz gesetzt', $seite['name']);
        hinweis_setzen('Die Seite ist jetzt mit diesem Passwort geschützt.');
        weiterleiten($hier . '#schutz');
    case 'schutz-aufheben':
        schutz_setzen($schluessel, '');
        protokollieren('Passwortschutz aufgehoben', $seite['name']);
        hinweis_setzen('Die Seite ist wieder für alle offen.');
        weiterleiten($hier . '#schutz');
    case 'bild':
        [$bild, $problem] = feld_pruefen(['Bild', 'bild', 'pflicht' => true], $_POST['bild'] ?? '');
        if (!$medium || $problem !== null) {
            $meldung = $problem ?? 'Dieses Bild gibt es auf der Seite nicht mehr.';
            break;
        }
        seitenbild_setzen($schluessel, $platz, (int) $bild);
        protokollieren('Seitenbild geändert', $seite['name'] . ': ' . $medium['name']);
        hinweis_setzen('„' . $medium['name'] . '“ ist geändert.');
        weiterleiten($hier . '#medien');
    case 'bild-loeschen':
        if ($medium) {
            seitenbild_setzen($schluessel, $platz, null);
            protokollieren('Seitenbild gelöscht', $seite['name'] . ': ' . $medium['name']);
            hinweis_setzen('„' . $medium['name'] . '“ ist von der Seite gelöscht.');
        }
        weiterleiten($hier . '#medien');
    case 'bild-original':
        if ($medium) {
            seitenbild_zuruecksetzen($schluessel, $platz);
            protokollieren('Seitenbild zurückgesetzt', $seite['name'] . ': ' . $medium['name']);
            hinweis_setzen('„' . $medium['name'] . '“ zeigt wieder das ursprüngliche Bild.');
        }
        weiterleiten($hier . '#medien');
}

$zeitraum = is_string($_GET['zeitraum'] ?? null) && isset(ZEITRAEUME[$_GET['zeitraum']]) ? $_GET['zeitraum'] : '30';
$besuche = besuche_auswerten($schluessel, $zeitraum);
$medien = seitenmedien($seite, 'klein');

admin_kopf(
    $seite['name'],
    zurueck: ['/admin/seiten.php', 'Zurück zu allen Seiten'],
    aktion: '<a class="knopf zweitrangig" href="/' . e($seite['adresse']) . '" target="_blank" rel="noopener">Seite ansehen' . symbol('extern') . '</a>'
);
fehlermeldung($meldung);
$zuruecksetzen = function (string $name) use ($hier, $schluessel, $seite): void {
    if (!seitentext_geaendert($schluessel, $name)) {
        return;
    } ?>
    <form method="post" action="<?= e($hier) ?>">
        <?= csrf_feld() ?>
        <input type="hidden" name="feld" value="<?= e($name) ?>">
        <button class="knopf klein zweitrangig" name="aktion" value="text-original"><?= symbol('original') ?><?= e($seite['texte'][$name][0]) ?></button>
    </form>
<?php };
$geaenderte = array_filter(array_keys(array_diff_key($seite['texte'], $listen)), fn (string $name): bool => seitentext_geaendert($schluessel, $name));
if ($textfelder): ?>
<section class="karte" id="texte">
    <h2>Texte</h2>
    <form method="post" action="<?= e($hier) ?>" novalidate>
        <?= csrf_feld() ?>
<?php felder_ausgeben($textfelder, $textwerte, $textfehler); ?>
        <button class="knopf" name="aktion" value="texte">Speichern</button>
    </form>
<?php if ($geaenderte): ?>
    <details>
        <summary>Ursprünglichen Text wiederherstellen</summary>
        <div class="bildaktionen"><?php array_map($zuruecksetzen, $geaenderte) ?></div>
    </details>
<?php endif; ?>
</section>
<?php endif;
foreach ($listen as $name => $feld):
    $eintraege = seitentext_wert($schluessel, $name);
    $ziel = '/admin/liste.php?' . http_build_query(['seite' => $schluessel, 'liste' => $name]); ?>
<section class="karte" id="liste-<?= e($name) ?>">
    <h2><?= e($feld[0]) ?></h2>
<?php if (isset($feld['hilfe'])): ?>
    <p class="hilfe"><?= e($feld['hilfe']) ?></p>
<?php endif; ?>
<?php if (!$eintraege): ?>
    <p>Noch keine Einträge.</p>
<?php else: ?>
    <ul class="liste sortierbar">
<?php foreach ($eintraege as $i => $eintrag): [$haupttext, $nebentext] = eintrag_kurz($feld, $eintrag); ?>
        <li>
            <a class="zeile" href="<?= e($ziel . '&eintrag=' . rawurlencode($eintrag['id'])) ?>">
                <span class="haupt"><strong><?= e($haupttext) ?></strong><?php if ($nebentext !== ''): ?><span class="hilfe"><?= e($nebentext) ?></span><?php endif; ?></span>
                <?= symbol('weiter') ?>
            </a>
<?php if (count($eintraege) > 1): ?>
            <form method="post" action="<?= e($hier) ?>" data-sofort>
                <?= csrf_feld() ?>
                <input type="hidden" name="feld" value="<?= e($name) ?>">
                <input type="hidden" name="eintrag" value="<?= e($eintrag['id']) ?>">
                <button class="rundknopf" name="aktion" value="eintrag-hoch" aria-label="<?= e($haupttext) ?> nach oben" title="Nach oben"<?= $i === 0 ? ' disabled' : '' ?>><?= symbol('hoch') ?></button>
                <button class="rundknopf" name="aktion" value="eintrag-runter" aria-label="<?= e($haupttext) ?> nach unten" title="Nach unten"<?= $i === count($eintraege) - 1 ? ' disabled' : '' ?>><?= symbol('runter') ?></button>
            </form>
<?php endif; ?>
        </li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
    <div class="bildaktionen">
<?php if (count($eintraege) < LISTE_HOECHSTENS): ?>
        <a class="knopf" href="<?= e($ziel) ?>"><?= symbol('plus') ?>Hinzufügen</a>
<?php endif; ?>
<?php if (seitentext_geaendert($schluessel, $name)): ?>
        <details class="klein-klappe"><summary>Ursprüngliche Liste wiederherstellen</summary>
            <p class="hilfe">Alle eigenen Einträge verschwinden.</p>
            <?php $zuruecksetzen($name) ?>
        </details>
<?php endif; ?>
    </div>
</section>
<?php endforeach; ?>
<form method="post" action="<?= e($hier) ?>" class="karte" novalidate>
    <h2>Titel und SEO</h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben(SEITEN_FELDER, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>

<section class="karte" id="medien">
    <h2>Seitenmedien</h2>
<?php if (!$medien): ?>
    <p>Auf dieser Seite gibt es keine Bilder.</p>
<?php endif; ?>
    <ul class="seitenmedien">
<?php foreach ($medien as $name => $eintrag): ?>
        <li>
            <div class="bildplatz"><?= $eintrag['html'] ?: '<span>Gelöscht, wird nicht angezeigt</span>' ?></div>
            <strong><?= e($eintrag['name']) ?></strong>
            <div class="bildaktionen">
                <form method="post" action="<?= e($hier) ?>" data-bildfeld data-sofort>
                    <?= csrf_feld() ?>
                    <input type="hidden" name="aktion" value="bild">
                    <input type="hidden" name="platz" value="<?= e($name) ?>">
                    <input type="hidden" name="bild" data-bildwert>
                    <button type="button" class="knopf klein zweitrangig" data-bild-waehlen aria-label="<?= e($eintrag['name']) ?> ändern"><?= symbol('medien') ?>Ändern</button>
                </form>
                <form method="post" action="<?= e($hier) ?>">
                    <?= csrf_feld() ?>
                    <input type="hidden" name="platz" value="<?= e($name) ?>">
<?php if ($eintrag['zustand'] !== 'geloescht'): ?>
                    <button class="knopf klein zweitrangig weg" name="aktion" value="bild-loeschen" aria-label="<?= e($eintrag['name']) ?> löschen"><?= symbol('loeschen') ?>Löschen</button>
<?php endif; ?>
<?php if ($eintrag['zustand'] !== 'original'): ?>
                    <button class="knopf klein zweitrangig" name="aktion" value="bild-original"><?= symbol('original') ?>Original</button>
<?php endif; ?>
                </form>
<?php if ($eintrag['zustand'] === 'ersetzt' && darf('medien')): ?>
                <a class="knopf klein zweitrangig" href="/admin/bild.php?id=<?= $eintrag['bild']['id'] ?>"><?= symbol('design') ?><?= $eintrag['bild']['alt'] === '' ? 'Beschreibung fehlt' : 'Beschreibung' ?></a>
<?php endif; ?>
            </div>
        </li>
<?php endforeach; ?>
    </ul>
</section>

<?php if (schutz_moeglich($schluessel)): $geschuetzt = ist_geschuetzt($schluessel); ?>
<section class="karte" id="schutz">
    <h2>Passwortschutz<?= $geschuetzt ? '<span class="marker gut">Geschützt</span>' : '' ?></h2>
    <p><?= $geschuetzt ? 'Besucher sehen diese Seite und ihre Dateien nur mit dem Passwort. Google zeigt sie nicht.' : 'Mit einem Passwort sehen nur die Leute diese Seite, denen du es gibst. Das gilt auch für Einträge und Dateien, die zu ihr gehören.' ?></p>
    <form method="post" action="<?= e($hier) ?>#schutz" novalidate>
        <?= csrf_feld() ?>
<?php formularfeld('seitenpasswort', $geschuetzt ? 'Neues Passwort' : 'Passwort', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'new-password', 'fehler' => $schutzfehler,
    'hilfe' => 'Mindestens ' . SCHUTZ_MINDESTLAENGE . ' Zeichen, nicht dein eigenes. Notiere es dir, es lässt sich später nicht mehr anzeigen.' . ($geschuetzt ? ' Nach einer Änderung müssen alle das neue eingeben.' : '')]); ?>
        <button class="knopf" name="aktion" value="schutz"><?= $geschuetzt ? 'Passwort ändern' : 'Seite schützen' ?></button>
    </form>
    <p class="hilfe">Bilder sind nicht geschützt, wenn jemand ihre genaue Adresse kennt. Vertrauliches deshalb nur als Text oder Datei.<?= $geschuetzt ? '' : ' Beim ersten Mal ändert sich auch die Datenschutzerklärung. ' . (darf('rechtliches') ? 'Prüfe und übernimm sie danach unter „Rechtliches“.' : 'Sag dem Bescheid, der sich um die Rechtstexte kümmert.') ?></p>
<?php if ($geschuetzt): ?>
    <details>
        <summary>Schutz aufheben</summary>
        <p>Danach kann jeder diese Seite und ihre Dateien sehen.</p>
        <form method="post" action="<?= e($hier) ?>">
            <?= csrf_feld() ?>
            <button class="knopf gefahr" name="aktion" value="schutz-aufheben">Für alle öffnen</button>
        </form>
    </details>
<?php endif; ?>
</section>
<?php endif; ?>

<section class="karte" id="besucher">
    <h2>Besucher</h2>
    <nav class="zeitraum" aria-label="Zeitraum">
<?php foreach (ZEITRAEUME as $wert => $text): ?>
        <a href="<?= e($hier . '&zeitraum=' . $wert) ?>#besucher"<?= (string) $wert === $zeitraum ? ' aria-current="true"' : '' ?>><?= e($text) ?></a>
<?php endforeach; ?>
    </nav>
<?php besuche_ausgeben($besuche, '/admin/besuche-tabelle.php?' . http_build_query(['zeitraum' => $zeitraum, 'seite' => $schluessel])) ?>
</section>
<?php admin_fuss();
