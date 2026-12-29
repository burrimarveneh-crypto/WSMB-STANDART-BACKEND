<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
require __DIR__ . '/../app/terminverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'termine');

$suche = trim(aus_adresse('suche'));
$kalender = kalender_alle();
$nummer = isset($kalender[(int) aus_adresse('kalender')]) ? (int) aus_adresse('kalender') : 0;
[$tag, $problem] = feld_pruefen(['Tag', 'datum'], aus_adresse('tag'));
$tag = $tag === '' || $problem !== null || $tag < '2000-01-01' || $tag > '2100-01-01' ? date('Y-m-d') : $tag;
// Die zuletzt gewählte Ansicht bleibt bis zum Abmelden. Auf dem Handy ist anfangs der Tag übersichtlicher.
if (in_array(aus_adresse('ansicht'), ['tag', 'woche'], true)) {
    $_SESSION['terminansicht'] = aus_adresse('ansicht');
}
$ansicht = $_SESSION['terminansicht'] ?? (str_contains($_SERVER['HTTP_USER_AGENT'] ?? '', 'Mobi') ? 'tag' : 'woche');

$mittag = strtotime($tag . ' 12:00');
$montag = strtotime('monday this week 12:00', $mittag);
$weiter = fn (int $tage, int $ab): int => strtotime(($tage < 0 ? '' : '+') . $tage . ' days', $ab);
$tage = $ansicht === 'tag' ? [$mittag] : array_map(fn (int $i): int => $weiter($i, $montag), range(0, 6));
$adresse = fn (int $zeit, array $dazu = []): string => e('/admin/termine.php?' . http_build_query(['tag' => date('Y-m-d', $zeit)] + $dazu + ($nummer ? ['kalender' => $nummer] : [])));
$offen = termine_offen();

admin_kopf('Termine', aktion: '<div class="knopfreihe"><a class="knopf zweitrangig" href="/admin/zeit-sperren.php">Zeit sperren</a><a class="knopf" href="/admin/termin-bearbeiten.php">' . symbol('plus') . 'Termin eintragen</a></div>');
termin_reiter('termine');
if ($suche !== ''):
    $treffer = termine_suchen($suche); ?>
<p><?= $treffer ? 'Die neuesten stehen oben.' : 'Kein Termin passt zu dieser Suche.' ?> <a href="/admin/termine.php">Zurück zum Kalender</a></p>
<?php $treffer && terminliste($treffer);
else:
    $termine = termine_im_zeitraum(strtotime('today', $tage[0]), strtotime('tomorrow', end($tage)), $nummer);
    // Wer verschieben möchte, steht zusätzlich beim gewünschten Zeitpunkt, auch wenn der alte in einer anderen Woche liegt.
    foreach ($offen as $termin) {
        if ($termin['wunsch'] !== null && (!$nummer || $termin['kalender'] === $nummer) && !in_array($termin['id'], array_column($termine, 'id'), true)) {
            $termine[] = $termin;
        }
    }
    $inhalt = array_map(fn (int $zeit): array => kalendertag($termine, strtotime('today', $zeit), strtotime('tomorrow', $zeit)), $tage);
    // So viele Stunden, dass alle buchbaren Zeiten und alle Termine zu sehen sind.
    [$erste, $letzte] = [8, 18];
    foreach ($nummer ? [$kalender[$nummer]] : $kalender as $eintrag) {
        foreach (array_merge([], ...array_values($eintrag['zeiten'])) as [$von, $bis]) {
            $erste = min($erste, (int) $von);
            $letzte = max($letzte, (int) $bis + (str_ends_with($bis, ':00') ? 0 : 1));
        }
    }
    foreach (array_merge([], ...array_column($inhalt, 1)) as $kaestchen) {
        $erste = min($erste, intdiv($kaestchen['von'], 60));
        $letzte = max($letzte, (int) ceil($kaestchen['bis'] / 60));
    }
    $farben = array_column(terminarten(), 'farbe', 'id');
    $jetzt = (int) date('G') * 60 + (int) date('i');
    // Die Plätze der Kästchen stehen als Zahlen in einem eigenen Style. Erlaubt ist er nur mit dem einmaligen Schlüssel.
    $schluessel = bin2hex(random_bytes(16));
    header('Content-Security-Policy: ' . ADMIN_CSP . "; style-src 'self' 'nonce-$schluessel'");
    $lage = fn (int $minute): string => 'calc(var(--stunde) * ' . round(($minute - $erste * 60) / 60, 4) . ')';
    $stil = $jetzt >= $erste * 60 && $jetzt < $letzte * 60 ? '.jetzt{top:' . $lage($jetzt) . '}' : '.jetzt{display:none}';
    foreach ($inhalt as $spalte => [, $alle]) {
        foreach ($alle as $platz => $k) {
            $stil .= "#t$spalte-$platz{top:" . $lage($k['von']) . ';height:' . $lage($erste * 60 + $k['bis'] - $k['von'])
                . ';left:' . round($k['spur'] / $k['spuren'] * 100, 3) . '%;width:' . round(100 / $k['spuren'], 3) . '%}';
        }
    }
    $monate = array_unique([explode(' ', tag_lang($tage[0]))[2], explode(' ', tag_lang(end($tage)))[2]]);
    $titel = $ansicht === 'tag' ? tag_lang($mittag) : implode(' / ', $monate) . ' ' . date('Y', end($tage)); ?>
<style nonce="<?= $schluessel ?>"><?= $stil ?></style>
<section class="kalenderfenster ansicht-<?= $ansicht ?>" aria-label="Kalender">
    <div class="kalenderkopf">
        <a class="knopf klein zweitrangig" href="<?= $adresse(time()) ?>">Heute</a>
        <div class="kalenderblaettern">
<?php $schritt = $ansicht === 'tag' ? 1 : 7; ?>
            <a class="rundknopf" href="<?= $adresse($weiter(-$schritt, $mittag)) ?>" aria-label="<?= $ansicht === 'tag' ? 'Voriger Tag' : 'Vorige Woche' ?>"><?= symbol('zurueck') ?></a>
            <a class="rundknopf" href="<?= $adresse($weiter($schritt, $mittag)) ?>" aria-label="<?= $ansicht === 'tag' ? 'Nächster Tag' : 'Nächste Woche' ?>"><?= symbol('weiter') ?></a>
        </div>
        <details class="kalendertitel">
            <summary title="Zu einem Datum springen"><h2><?= e($titel) ?></h2><?= $ansicht === 'woche' ? '<span class="hilfe">Woche ' . (int) date('W', $montag) . '</span>' : '' ?></summary>
            <form method="get">
                <?php if ($nummer): ?><input type="hidden" name="kalender" value="<?= $nummer ?>"><?php endif; ?>
                <input type="date" name="tag" value="<?= $tag ?>" aria-label="Datum">
                <button class="knopf klein">Öffnen</button>
            </form>
        </details>
        <nav class="zeitraum" aria-label="Ansicht">
<?php foreach (['tag' => 'Tag', 'woche' => 'Woche'] as $art => $name): ?>
            <a href="<?= $adresse($mittag, ['ansicht' => $art]) ?>"<?= $art === $ansicht ? ' aria-current="true"' : '' ?>><?= $name ?></a>
<?php endforeach; ?>
        </nav>
    </div>
<?php if ($offen): ?>
    <div class="kalenderoffen">
        <strong><?= count($offen) === 1 ? 'Wartet auf Bestätigung:' : count($offen) . ' warten auf Bestätigung:' ?></strong>
<?php foreach (array_slice($offen, 0, 6) as $termin): $zeit = $termin['wunsch'] ?? $termin['beginn']; ?>
        <a class="farbe-rot" href="/admin/termin.php?id=<?= $termin['id'] ?>"><?= mb_substr(TERMIN_TAGE[(int) date('N', $zeit)], 0, 2) . date(' j.n., H:i', $zeit) ?><?= $termin['name'] === '' ? '' : ' ' . e($termin['name']) ?></a>
<?php endforeach; ?>
<?php if (count($offen) > 6): ?>
        <a class="mehr" href="/admin/termine.php?suche=Anfrage">Alle ansehen</a>
<?php endif; ?>
    </div>
<?php endif; ?>
<?php if (count($kalender) > 1): ?>
    <nav class="zeitraum kalenderwahl" aria-label="Kalender">
<?php foreach ([0 => 'Alle'] + array_column($kalender, 'name', 'id') as $id => $name): ?>
        <a href="<?= e('/admin/termine.php?' . http_build_query(['tag' => $tag, 'kalender' => $id])) ?>"<?= $id === $nummer ? ' aria-current="true"' : '' ?>><?= e($name) ?></a>
<?php endforeach; ?>
    </nav>
<?php endif; ?>
<?php if ($ansicht === 'tag'): ?>
    <nav class="tagesleiste" aria-label="Tag wählen">
<?php foreach (range(0, 6) as $i): $zeit = $weiter($i, $montag); ?>
        <a href="<?= $adresse($zeit) ?>" class="<?= date('Ymd', $zeit) === date('Ymd') ? 'heute' : '' ?>"<?= date('Ymd', $zeit) === date('Ymd', $mittag) ? ' aria-current="date"' : '' ?> aria-label="<?= tag_lang($zeit) ?>"><span><?= mb_substr(TERMIN_TAGE[$i + 1], 0, 2) ?></span><b><?= date('j', $zeit) ?></b></a>
<?php endforeach; ?>
    </nav>
<?php endif; ?>
    <div class="kalenderflaeche">
        <div class="kalendergitter">
<?php if ($ansicht === 'woche'): ?>
            <div class="uhrspalte"></div>
<?php foreach ($tage as $i => $zeit): ?>
            <a class="tageskopf<?= date('Ymd', $zeit) === date('Ymd') ? ' heute' : '' ?>" href="<?= $adresse($zeit, ['ansicht' => 'tag']) ?>" aria-label="<?= tag_lang($zeit) ?>"><span><?= mb_substr(TERMIN_TAGE[$i + 1], 0, 2) ?></span><b><?= date('j', $zeit) ?></b></a>
<?php endforeach; ?>
<?php endif; ?>
<?php if (array_filter(array_column($inhalt, 0))): ?>
            <div class="uhrspalte ganztags">Ganzer Tag</div>
<?php foreach ($inhalt as [$ganz]): ?>
            <div class="ganztags">
<?php foreach ($ganz as $termin): $gesperrt = $termin['status'] === 'gesperrt'; ?>
                <a class="kaestchen <?= $gesperrt ? 'gesperrt' : farbklasse($farben[$termin['terminart']] ?? '') ?>" href="/admin/<?= $gesperrt ? 'zeit-sperren' : 'termin' ?>.php?id=<?= $termin['id'] ?>"><?= e($termin['titel']) ?></a>
<?php endforeach; ?>
            </div>
<?php endforeach; ?>
<?php endif; ?>
            <div class="uhrspalte" aria-hidden="true">
<?php for ($stunde = $erste; $stunde < $letzte; $stunde++): ?>
                <div class="stunde"><span><?= sprintf('%02d:00', $stunde) ?></span></div>
<?php endfor; ?>
            </div>
<?php foreach ($tage as $spalte => $zeit): $heute = date('Ymd', $zeit) === date('Ymd'); ?>
            <div class="tagesspalte<?= $heute ? ' heute' : '' ?>" role="group" aria-label="<?= tag_lang($zeit) ?>">
<?php for ($stunde = $erste; $stunde < $letzte; $stunde++): // Ein Klick auf eine freie Stelle trägt dort einen Termin ein. Mit der Tastatur geht das über den Knopf oben. ?>
                <a class="stunde" tabindex="-1" aria-hidden="true" href="<?= e('/admin/termin-bearbeiten.php?' . http_build_query(['tag' => date('Y-m-d', $zeit), 'uhrzeit' => sprintf('%02d:00', $stunde)] + ($nummer ? ['kalender' => $nummer] : []))) ?>"></a>
<?php endfor; ?>
<?php if ($heute): ?>
                <div class="jetzt"></div>
<?php endif; ?>
<?php foreach ($inhalt[$spalte][1] as $platz => $k):
        $termin = $k['termin'];
        $gesperrt = $termin['status'] === 'gesperrt';
        $unbestaetigt = $k['wunsch'] || $termin['status'] === 'anfrage';
        $uhr = sprintf('%02d:%02d', intdiv($k['von'], 60), $k['von'] % 60);
        $person = $termin['name'] !== '' ? $termin['name'] : $termin['titel'];
        $zusatz = $k['wunsch'] ? 'Möchte hierhin verschieben' : ($unbestaetigt ? 'Nicht bestätigt' : ($termin['status'] === 'nicht_erschienen' ? 'Nicht erschienen' : ''));
        $zeilen = array_filter([$zusatz, $termin['name'] !== '' ? $termin['titel'] : '', $nummer ? '' : kalender_name($termin['kalender'])]);
        $klassen = $gesperrt ? 'gesperrt' : ($unbestaetigt ? 'farbe-rot' : farbklasse($farben[$termin['terminart']] ?? '')) . ($termin['status'] === 'nicht_erschienen' ? ' verpasst' : ''); ?>
                <a id="t<?= $spalte ?>-<?= $platz ?>" class="kaestchen <?= $klassen ?><?= $k['bis'] - $k['von'] < 45 ? ' kurz' : '' ?>" href="/admin/<?= $gesperrt ? 'zeit-sperren' : 'termin' ?>.php?id=<?= $termin['id'] ?>" title="<?= e(implode(', ', [$uhr . ' bis ' . sprintf('%02d:%02d', intdiv($k['bis'], 60), $k['bis'] % 60) . ' Uhr', $person, ...$zeilen])) ?>">
                    <span><?= $uhr ?></span> <strong><?= e($person) ?></strong>
<?php foreach ($zeilen as $zeile): ?>
                    <span><?= e($zeile) ?></span>
<?php endforeach; ?>
                </a>
<?php endforeach; ?>
            </div>
<?php endforeach; ?>
        </div>
    </div>
    <ul class="kalenderlegende" aria-label="Farben">
        <li><i class="farbe-rot"></i>Nicht bestätigt</li>
<?php foreach (terminarten() as $art): ?>
        <li><i class="<?= farbklasse($art['farbe']) ?>"></i><?= e($art['name']) ?></li>
<?php endforeach; ?>
        <li><i class="gesperrt"></i>Gesperrt</li>
    </ul>
</section>
<form method="get" class="suchleiste" role="search">
    <input type="search" name="suche" placeholder="Termin suchen: Name, E-Mail, Datum oder Status" aria-label="Termine suchen">
    <button class="knopf zweitrangig"><?= symbol('suche') ?>Suchen</button>
</form>
<?php endif;
admin_fuss();
