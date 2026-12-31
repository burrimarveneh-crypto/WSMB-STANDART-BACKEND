<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Verzeichnis eines Geschäftsjahrs. Mit id eine Anschaffung, mit id=neu entsteht eine, mit kauf und konto aus einer Buchung.
$jahre = buchjahre($firma['id']);
$jahr = buch_zeitraum($firma['id'])['jahr'];
$anlagen = anlagen($firma['id']);
$fehlend = anlagen_fehlend($firma['id']);
$id = aus_adresse('id');
$anlage = $anlagen[(int) $id] ?? null;
$kauf = $id === 'neu' ? current(array_filter($fehlend, fn (array $eintrag): bool => $eintrag['buchung'] === (int) aus_adresse('kauf') && $eintrag['konto'] === (int) aus_adresse('konto'))) ?: null : null;
if (eingabe('aktion') !== '') {
    anmeldung_verlangen(bereich: 'buchhaltung', leitung: true);
}
if ($id !== '' && (($id !== 'neu' && !$anlage) || ($id === 'neu' && !leitet_team()))) {
    weiterleiten('/admin/anschaffungen.php');
}
$fehler = [];
$problem = null;
$gebucht = $anlage && anlage_gebucht($anlage['id']);
if (eingabe('aktion') === 'speichern' && $id !== '') {
    $quelle = $kauf;
    if ($anlage && $anlage['buchung']) {
        // Beim Ändern ist frei, was vom Kauf noch übrig ist, und der bisherige Preis.
        $rest = current(array_filter($fehlend, fn (array $eintrag): bool => $eintrag['buchung'] === $anlage['buchung'] && $eintrag['konto'] === $anlage['konto']));
        $quelle = ['betrag' => ($rest['betrag'] ?? 0) + $anlage['kosten']] + $anlage;
    }
    [$werte, $fehler] = anlage_pruefen($firma['id'], $_POST, $anlage, $quelle);
    if (!$fehler) {
        $problem = buch_versuchen(fn () => anlage_speichern($firma['id'], $anlage, $werte));
        if ($problem === null) {
            hinweis_setzen('„' . $werte['name'] . '“ ist gespeichert.');
            weiterleiten('/admin/anschaffungen.php');
        }
    }
} elseif (eingabe('aktion') === 'loeschen' && $anlage) {
    $problem = buch_versuchen(fn () => anlage_loeschen($firma['id'], $anlage));
    if ($problem === null) {
        hinweis_setzen('Die Anschaffung ist aus der Liste gelöscht.');
        weiterleiten('/admin/anschaffungen.php');
    }
} elseif (in_array(eingabe('aktion'), ['abgang', 'zurueck'], true) && $anlage) {
    $tag = eingabe('aktion') === 'zurueck' ? '' : eingabe('abgang');
    $problem = $tag !== '' && feld_pruefen(['Tag', 'datum'], $tag)[1] !== null || ($tag === '' && eingabe('aktion') === 'abgang') ? 'Bitte ein Datum eingeben.'
        : buch_versuchen(fn () => anlage_abgang($firma['id'], $anlage, $tag));
    if ($problem === null) {
        hinweis_setzen($tag === '' ? 'Der Abgang ist zurückgenommen.' : 'Der Abgang ist eingetragen. Lege jetzt die Abschreibung für dieses Jahr an.');
        weiterleiten('/admin/anschaffungen.php');
    }
} elseif (eingabe('aktion') === 'abschreiben') {
    $anzahl = 0;
    $problem = buch_versuchen(function () use ($firma, $jahr, &$anzahl): void {
        $anzahl = abschreibungen_anlegen($firma['id'], $jahr);
    });
    if ($problem === null) {
        hinweis_setzen(($anzahl === 1 ? 'Ein Entwurf ist' : $anzahl . ' Entwürfe sind') . ' angelegt. Prüfe sie und schreibe sie fest.');
        weiterleiten('/admin/anschaffungen.php?jahr=' . $jahr['id']);
    }
}

if ($id === ''):
    $liste = anlagen_jahr($firma['id'], $jahr);
    $offen = count(array_filter($liste, fn (array $eintrag): bool => $eintrag['fehlt']));
    admin_kopf('Anschaffungen', zurueck: ['/admin/auswertungen.php', 'Zurück zu den Auswertungen'], aktion: leitet_team() ? '<a class="knopf" href="/admin/anschaffungen.php?id=neu">' . symbol('plus') . 'Ältere eintragen</a>' : '');
    fehlermeldung($problem);
    if (count($jahre) > 1): ?>
<nav class="zeitraum" aria-label="Geschäftsjahr">
<?php foreach ($jahre as $nummer => $eines): ?>
    <a href="/admin/anschaffungen.php?jahr=<?= $nummer ?>"<?= $nummer === $jahr['id'] ? ' aria-current="true"' : '' ?>><?= buchjahr_name($eines) ?></a>
<?php endforeach; ?>
</nav>
<?php endif;
    if ($fehlend): ?>
<section class="karte">
    <h2>Noch nicht in der Liste<span class="marker"><?= count($fehlend) ?></span></h2>
    <p>Diese Käufe sind als größere Anschaffung gebucht. Lege fest, wie lange du sie nutzt, damit das Backend die Abschreibung rechnen kann.</p>
    <ul class="liste">
<?php foreach ($fehlend as $eintrag):
        $inhalt = '<span class="haupt"><strong>' . e($eintrag['text']) . '</strong><span class="hilfe">' . tag_text($eintrag['datum']) . ', ' . e($eintrag['nummer'] . ' ' . $eintrag['name']) . '</span></span><span class="neben">' . betrag_text($eintrag['betrag']) . ' €</span>'; ?>
        <li><?= leitet_team() ? '<a class="zeile" href="/admin/anschaffungen.php?id=neu&amp;kauf=' . $eintrag['buchung'] . '&amp;konto=' . $eintrag['konto'] . '">' . $inhalt . symbol('weiter') . '</a>' : '<span class="zeile">' . $inhalt . '</span>' ?></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif;
    if (!$liste && !$fehlend): ?>
<div class="leer">
    <?= symbol('medien') ?>
    <h2>Noch keine Anschaffungen</h2>
    <p>Kaufst du etwas, das du länger nutzt, zum Beispiel einen Computer oder ein Fahrzeug, buche es auf ein Konto wie „Einrichtung und Geräte“. Dann erscheint es hier.</p>
</div>
<?php elseif ($liste):
        $summe = fn (string $feld): int => array_sum(array_column($liste, $feld)); ?>
<div class="tabelle"><table class="buchtabelle">
    <caption>Verzeichnis für <?= buchjahr_name($jahr) ?></caption>
    <thead><tr><th>Anschaffung</th><th class="zahl">Anfang</th><th class="zahl">Zugang</th><th class="zahl">Abschreibung</th><th class="zahl">Abgang</th><th class="zahl">Ende</th><th>Buchung</th></tr></thead>
    <tbody>
<?php foreach ($liste as $nummer => $eintrag): ?>
        <tr><td><a href="/admin/anschaffungen.php?id=<?= $nummer ?>"><?= e($eintrag['anlage']['name']) ?></a><br><span class="hilfe"><?= tag_text($eintrag['anlage']['datum']) ?>, <?= betrag_text($eintrag['anlage']['kosten']) ?> €<?= $eintrag['anlage']['storniert'] ? ', Kauf storniert' : '' ?></span></td>
            <td class="zahl"><?= betrag_text($eintrag['anfang']) ?></td><td class="zahl"><?= $eintrag['zugang'] ? betrag_text($eintrag['zugang']) : '' ?></td><td class="zahl"><?= betrag_text($eintrag['abschreibung']) ?></td>
            <td class="zahl"><?= $eintrag['abgang'] ? betrag_text($eintrag['abgang']) : '' ?></td><td class="zahl"><?= betrag_text($eintrag['ende']) ?></td>
            <td><?= $eintrag['buchung'] ? '<a href="/admin/buchung.php?id=' . $eintrag['buchung'] . '">' . ($eintrag['fest'] ? 'Fest' : 'Entwurf') . '</a>' : ($eintrag['fehlt'] ? '<span class="marker">Fehlt</span>' : '') ?></td></tr>
<?php endforeach; ?>
    </tbody>
    <tfoot><tr><th>Summe</th><th class="zahl"><?= betrag_text($summe('anfang')) ?></th><th class="zahl"><?= betrag_text($summe('zugang')) ?></th><th class="zahl"><?= betrag_text($summe('abschreibung')) ?></th><th class="zahl"><?= betrag_text($summe('abgang')) ?></th><th class="zahl"><?= betrag_text($summe('ende')) ?></th><th></th></tr></tfoot>
</table></div>
<p class="hilfe">Diese Tabelle hilft dir auch bei der Anlage AVEÜR, die zur EÜR gehört.</p>
<?php if ($offen && leitet_team()): ?>
<form method="post" class="karte" data-sofort action="/admin/anschaffungen.php?jahr=<?= $jahr['id'] ?>">
    <?= buch_felder($firma) ?>
    <p>Für <?= buchjahr_name($jahr) ?> <?= $offen === 1 ? 'fehlt eine Abschreibung' : 'fehlen ' . $offen . ' Abschreibungen' ?>. Das Backend legt sie als Entwürfe zum <?= tag_text($jahr['ende']) ?> an, bei einem Verkauf zum Tag des Verkaufs.<?= $jahr['ende'] >= date('Y-m-d') ? ' Am besten wartest du damit, bis das Jahr vorbei ist.' : '' ?></p>
    <button class="knopf<?= $jahr['ende'] >= date('Y-m-d') ? ' zweitrangig' : '' ?>" name="aktion" value="abschreiben">Entwürfe anlegen</button>
</form>
<?php endif;
    endif;
elseif ($id === 'neu' || (!$gebucht && leitet_team())):
    $zahl = fn (int $monate): string => rtrim(rtrim(number_format($monate / 12, 1, ',', ''), '0'), ',');
    $werte = $fehler || $problem !== null ? $_POST : ($anlage ? ['kosten' => betrag_text($anlage['kosten']), 'vorher' => $anlage['vorher'] ? betrag_text($anlage['vorher']) : '', 'jahre' => $anlage['monate'] ? $zahl($anlage['monate']) : '', 'satz' => $anlage['satz'] ? rtrim(satz_text($anlage['satz']), ' %') : ''] + $anlage
        : ($kauf ? ['name' => $kauf['text'], 'datum' => $kauf['datum'], 'kosten' => betrag_text($kauf['betrag'])] : []));
    $wert = fn (string $feld): string => is_scalar($werte[$feld] ?? '') ? (string) ($werte[$feld] ?? '') : '';
    $art = $kauf || $anlage ? buchkonto_laden($firma['id'], $kauf['konto'] ?? $anlage['konto'])['feld'] : '';
    $vorschlag = $art === '131' ? 'digital' : ($kauf && $kauf['betrag'] <= ANLAGE_SOFORT_CENT && $art !== '136' ? 'sofort' : 'linear');
    $erstes = end($jahre);
    admin_kopf($anlage ? 'Anschaffung ändern' : ($kauf ? 'Anschaffung aufnehmen' : 'Ältere Anschaffung eintragen'), zurueck: ['/admin/anschaffungen.php', 'Zurück zu den Anschaffungen']);
    fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null)); ?>
<form method="post" novalidate>
    <?= buch_felder($firma) ?>
    <fieldset class="karte"><legend>Angaben</legend>
<?php if (!$kauf && !$anlage): ?>
        <p class="hilfe">Nur für Dinge, die du schon vor dieser Buchhaltung gekauft hast. Neue Käufe buchst du ganz normal, sie erscheinen dann von selbst.</p>
<?php elseif ($kauf): ?>
        <p class="hilfe">Aus der <a href="/admin/buchung.php?id=<?= $kauf['buchung'] ?>">Buchung vom <?= tag_text($kauf['datum']) ?></a>. Waren es mehrere Dinge, trage nur eins mit seinem Preis ein. Der Rest bleibt in der Liste.</p>
<?php endif;
    formularfeld('name', 'Name', $wert('name'), ['pflicht' => true, 'fehler' => $fehler['name'] ?? null]); ?>
        <div class="nebeneinander">
<?php formularfeld('datum', 'Gekauft am', $wert('datum'), ['typ' => 'date', 'pflicht' => true, 'fehler' => $fehler['datum'] ?? null]);
    formularfeld('kosten', 'Preis in Euro', $wert('kosten'), ['pflicht' => true, 'fehler' => $fehler['kosten'] ?? null, 'hilfe' => 'Ohne Vorsteuer, die du zurückbekommst']);
    if (!$kauf && !($anlage['buchung'] ?? null)) {
        kontowahl('konto', 'Konto', array_filter(buchkonten($firma['id'], true), fn (array $konto): bool => $konto['rolle'] === 'anlage'), (int) $wert('konto'), $fehler['konto'] ?? null);
        formularfeld('vorher', 'Schon abgeschrieben', $wert('vorher'), ['fehler' => $fehler['vorher'] ?? null, 'hilfe' => 'Was bis zum ' . tag_text(tage_weiter($erstes['beginn'], -1)) . ' schon abgeschrieben war']);
    } ?>
        </div>
    </fieldset>
    <fieldset class="karte"><legend>Abschreibung</legend>
        <div class="auswahl">
<?php foreach (ANLAGE_METHODEN as $methode => [$name, $text]): ?>
        <label><input type="radio" name="methode" value="<?= $methode ?>"<?= ($wert('methode') ?: $vorschlag) === $methode ? ' checked' : '' ?>><span><strong><?= $name ?></strong><br><span class="hilfe"><?= $text ?></span></span></label>
<?php endforeach;
    if (isset($fehler['methode'])): ?>
        <p class="feldfehler"><?= e($fehler['methode']) ?></p>
<?php endif; ?>
        </div>
        <div class="nebeneinander">
<?php formularfeld('jahre', 'Nutzungsdauer in Jahren', $wert('jahre'), ['fehler' => $fehler['jahre'] ?? null, 'hilfe' => 'Nur bei „gleichmäßig“ und „am Anfang mehr“. Das Finanzministerium veröffentlicht dafür die AfA-Tabellen, zum Beispiel 6 Jahre für ein Auto und 13 für Büromöbel.']);
    formularfeld('satz', 'Satz in Prozent', $wert('satz'), ['fehler' => $fehler['satz'] ?? null, 'hilfe' => 'Nur bei „am Anfang mehr“. Leer lassen für den höchsten erlaubten.']); ?>
        </div>
    </fieldset>
    <div class="speichern"><button class="knopf" name="aktion" value="speichern">Speichern</button></div>
</form>
<?php else:
    admin_kopf($anlage['name'], zurueck: ['/admin/anschaffungen.php', 'Zurück zu den Anschaffungen']);
    fehlermeldung($problem);
endif;
if ($anlage): ?>
<section class="karte"><h2>Stand</h2><dl class="angaben spalten">
<?php foreach (array_filter(['Gekauft' => tag_text($anlage['datum']), 'Preis' => betrag_text($anlage['kosten']) . ' €', 'Konto' => $anlage['konto_nummer'] . ' ' . $anlage['konto_name'], 'Abschreibung' => ANLAGE_METHODEN[$anlage['methode']][0],
    'Nutzungsdauer' => $anlage['monate'] ? $anlage['monate'] . ' Monate' : '', 'Satz' => $anlage['satz'] ? satz_text($anlage['satz']) : '', 'Schon vorher abgeschrieben' => $anlage['vorher'] ? betrag_text($anlage['vorher']) . ' €' : '',
    'Abgang' => tag_text($anlage['abgang'])]) as $name => $text): ?>
    <div><dt><?= $name ?></dt><dd><?= e($text) ?></dd></div>
<?php endforeach; ?>
</dl>
<?php if ($anlage['buchung']): ?>
    <a class="knopf klein zweitrangig" href="/admin/buchung.php?id=<?= $anlage['buchung'] ?>">Kauf ansehen</a>
<?php endif;
    if ($anlage['storniert']): ?>
    <p class="meldung fehler">Die Buchung zu diesem Kauf ist storniert. Lösche die Anschaffung aus der Liste oder trage einen Abgang ein.</p>
<?php endif; ?>
</section>
<?php if (leitet_team()): ?>
<form method="post" class="karte" novalidate>
    <h2>Verkauft, weggegeben oder kaputt</h2>
    <?= buch_felder($firma) ?>
<?php if ($anlage['abgang'] !== ''): ?>
    <p>Seit dem <?= tag_text($anlage['abgang']) ?> nicht mehr da.</p>
    <button class="knopf zweitrangig" name="aktion" value="zurueck">Zurücknehmen</button>
<?php else: ?>
    <p class="hilfe">Den Erlös buchst du selbst als Einnahme auf „Verkauf von Anschaffungen“. Hier geht es nur um den Rest, der noch nicht abgeschrieben ist.</p>
<?php formularfeld('abgang', 'Seit wann nicht mehr da?', eingabe('abgang'), ['typ' => 'date']); ?>
    <button class="knopf zweitrangig" name="aktion" value="abgang">Eintragen</button>
<?php endif; ?>
</form>
<?php if (!$gebucht): ?>
<form method="post" class="karte">
    <h2>Aus der Liste löschen</h2>
    <?= buch_felder($firma) ?>
    <p class="hilfe">Der Kauf selbst bleibt gebucht.</p>
    <button class="knopf weg" name="aktion" value="loeschen">Löschen</button>
</form>
<?php endif;
    endif;
endif;
admin_fuss();
