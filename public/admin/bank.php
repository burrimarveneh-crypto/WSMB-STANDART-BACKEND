<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/buchverwaltung.php';
$firma = buch_starten();

// Umsätze eines Bankkontos: einlesen, Vorschläge übernehmen, mit dem Kontostand vergleichen.
const UMSAETZE_PRO_SEITE = 50;
$konten = bankkonten($firma['id']);
$konto = $konten[(int) aus_adresse('konto')] ?? current($konten);
if (!$konto) {
    admin_kopf('Bank');
    buch_reiter('bank', $firma); ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2>Noch kein Bankkonto</h2>
    <p>Lege im Kontenplan ein Konto mit der Verwendung „<?= BUCHKONTO_ROLLEN['geld'] ?>“ an.</p>
</div>
<?php admin_fuss();
    exit;
}
$ansicht = in_array(aus_adresse('ansicht'), ['alle', 'ausgelassen'], true) ? aus_adresse('ansicht') : 'offen';
$suche = mb_substr(trim(aus_adresse('suche')), 0, 100);
$seite = max(1, min(100000, (int) aus_adresse('seite')));
$hier = fn (array $mehr = []): string => '/admin/bank.php?' . http_build_query(array_filter($mehr + ['konto' => $konto['id'], 'ansicht' => $ansicht === 'offen' ? '' : $ansicht, 'suche' => $suche]));
$aktion = eingabe('aktion');
$fehler = null;
if ($aktion === 'einlesen') {
    anmeldung_verlangen(bereich: 'hochladen');
    set_time_limit(300);
    $datei = $_FILES['bankdatei'] ?? null;
    if (!is_array($datei) || !is_string($datei['name'] ?? null) || $datei['error'] === UPLOAD_ERR_NO_FILE) {
        $fehler = 'Bitte wähle eine Datei aus.';
    } else {
        $fehler = datei_problem($datei, BANK_TYPEN) ?? buch_versuchen(function () use ($firma, $konto, $datei, $hier): void {
            $gelesen = bankdatei_lesen($datei['tmp_name'], dateiendung($datei['name']));
            if (isset($gelesen['kopf'])) {
                $bekannt = json_decode($konto['spalten'], true);
                if (($bekannt['kopf'] ?? null) !== $gelesen['kopf']) {
                    bankdatei_merken($konto['id'], $datei);
                    weiterleiten('/admin/bankspalten.php');
                }
                $gelesen['auszuege'] = [bankcsv_auszug($gelesen['kopf'], $gelesen['zeilen'], $bekannt['spalten'])];
            }
            hinweis_setzen(bank_meldung(bankauszuege_einlesen($firma['id'], $konto['id'], $gelesen['auszuege'], $datei['name'])));
            weiterleiten($hier(['ansicht' => '', 'suche' => '']));
        });
    }
} elseif ($aktion === 'sichere') {
    set_time_limit(300);
    [$fertig, $problem] = umsaetze_sichere_buchen($firma['id'], $konto['id'], (int) eingabe('bis'));
    hinweis_setzen(($fertig === 1 ? 'Ein Umsatz ist' : $fertig . ' Umsätze sind') . ' zugeordnet. Neue Buchungen sind Entwürfe.' . ($problem === null ? '' : ' Nicht alles ging: ' . $problem));
    weiterleiten($hier());
} elseif ($aktion === 'vorschlag') {
    $fehler = bank_vorschlag_annehmen($firma['id'], umsatz_laden($firma['id'], (int) eingabe('umsatz')), eingabe('schluessel'));
    if ($fehler === null) {
        hinweis_setzen('Der Umsatz ist zugeordnet.');
        weiterleiten($hier(['seite' => $seite > 1 ? $seite : '']));
    }
}

[$umsaetze, $anzahl] = umsaetze_laden($konto['id'], $ansicht, $suche, UMSAETZE_PRO_SEITE, ($seite - 1) * UMSAETZE_PRO_SEITE);
$offen = $ansicht === 'offen' && $suche === '' ? $anzahl : umsaetze_laden($konto['id'], 'offen', '', 1, 0)[1];
$kontext = $offen ? bank_kontext($firma['id'], $konto['id']) : null;
$vergleich = bank_vergleich($konto['id']);
$sichere = 0;
if ($offen && $ansicht === 'offen' && $suche === '') {
    foreach ($anzahl > 500 ? [] : umsaetze_laden($konto['id'], 'offen', '', 500, 0)[0] as $umsatz) {
        $sichere += (int) (umsatz_vorschlaege($kontext, $umsatz)[0]['sicher'] ?? false);
    }
    $sichere = $anzahl > 500 ? -1 : $sichere;
}
$gemeldet = darf('rechnungen') ? bank_bezahlte_rechnungen($firma['id']) : [];
$leer = !$konto['benutzt'];
admin_kopf('Bank', aktion: leitet_team() ? '<a class="knopf zweitrangig" href="/admin/bankregeln.php">' . symbol('einstellungen') . 'Regeln</a>' : '');
buch_reiter('bank', $firma);
fehlermeldung($fehler);
if (count($konten) > 1): ?>
<nav class="zeitraum" aria-label="Bankkonto">
<?php foreach ($konten as $id => $wahl): ?>
    <a href="/admin/bank.php?konto=<?= $id ?>"<?= $id === $konto['id'] ? ' aria-current="true"' : '' ?>><?= e($wahl['name']) ?></a>
<?php endforeach; ?>
</nav>
<?php endif;
if (!$leer): ?>
<section class="karte">
    <h2><?= e($konto['name']) ?><?php if ($vergleich): ?><span class="marker<?= $vergleich['offene'] ? '' : ($vergleich['fehlt'] === 0 ? ' gut' : ' farbe-rot') ?>"><?= $vergleich['offene'] ? 'Noch nicht fertig' : ($vergleich['fehlt'] === 0 ? 'Stimmt überein' : 'Weicht ab') ?></span><?php endif; ?></h2>
<?php if ($vergleich): ?>
    <dl class="kennzahlen">
        <div><dt>Bank am <?= tag_text($vergleich['tag']) ?></dt><dd><?= betrag_text($vergleich['stand']) ?> €</dd></div>
        <div><dt>In der Buchhaltung</dt><dd><?= betrag_text($vergleich['gebucht']) ?> €</dd></div>
        <div><dt>Noch nicht zugeordnet</dt><dd><?= betrag_text($vergleich['offen']) ?> €</dd></div>
    </dl>
<?php if ($vergleich['offene']): ?>
    <p class="hilfe">Ob alles stimmt, zeigt sich, wenn jeder Umsatz zugeordnet ist. Entwürfe sind mitgerechnet.</p>
<?php elseif ($vergleich['fehlt'] !== 0): ?>
    <p class="hilfe">Es fehlen <?= betrag_text($vergleich['fehlt']) ?> €. Meistens ist der Anfangsbestand noch nicht gebucht, ein Zeitraum nicht eingelesen, ein Umsatz ausgelassen oder etwas doppelt gebucht.
        Den Anfangsbestand buchst du als Umbuchung vom Konto „Anfangsbestände“.</p>
<?php else: ?>
    <p class="hilfe">Entwürfe sind mitgerechnet.</p>
<?php endif;
else: ?>
    <p class="hilfe">Die Bank hat in den Dateien keinen Kontostand mitgeschickt. Deshalb gibt es keinen Vergleich.</p>
<?php endif; ?>
    <a class="knopf klein zweitrangig" href="/admin/bankkonto.php?id=<?= $konto['id'] ?>">IBAN und eingelesene Dateien</a>
</section>
<?php endif;
if (darf('hochladen')): ?>
<<?= $leer || $fehler ? 'section' : 'details' ?> class="karte">
    <<?= $leer || $fehler ? 'h2' : 'summary' ?>>Umsätze einlesen</<?= $leer || $fehler ? 'h2' : 'summary' ?>>
    <form method="post" enctype="multipart/form-data">
        <?= buch_felder($firma) ?>
        <div class="feld"><label for="bankdatei">Datei der Bank für „<?= e($konto['name']) ?>“</label><input type="file" id="bankdatei" name="bankdatei" accept=".xml,.zip,.csv,.txt" required aria-describedby="bankdatei-hilfe">
            <p class="hilfe" id="bankdatei-hilfe">Lade die Umsätze im Online-Banking herunter, am besten als CAMT (XML oder ZIP), sonst als CSV. Was schon da ist, wird übersprungen.</p></div>
        <button class="knopf" name="aktion" value="einlesen"><?= symbol('plus') ?>Einlesen</button>
    </form>
</<?= $leer || $fehler ? 'section' : 'details' ?>>
<?php endif;
if ($gemeldet): ?>
<div class="tipp">
    <p><strong>Unter „Zahlung“ noch offen</strong><br>Laut Bank bezahlt: <?= e(implode(', ', array_slice($gemeldet, 0, 10))) ?><?= count($gemeldet) > 10 ? ' und ' . (count($gemeldet) - 10) . ' weitere' : '' ?>. Trage die Zahlung auch dort ein. Doppelt gebucht wird sie nicht.</p>
    <a class="knopf klein" href="/admin/rechnungen.php">Rechnungen öffnen</a>
</div>
<?php endif;
if (!$leer): ?>
<nav class="zeitraum" aria-label="Welche Umsätze">
<?php foreach (['offen' => 'Offen' . ($offen ? ' (' . $offen . ')' : ''), 'alle' => 'Alle', 'ausgelassen' => 'Ausgelassen'] as $wahl => $name): ?>
    <a href="/admin/bank.php?konto=<?= $konto['id'] ?><?= $wahl === 'offen' ? '' : '&amp;ansicht=' . $wahl ?>"<?= $wahl === $ansicht ? ' aria-current="true"' : '' ?>><?= $name ?></a>
<?php endforeach; ?>
</nav>
<?php if ($ansicht !== 'offen' || $suche !== '' || $anzahl > 10): ?>
<form method="get" class="suchleiste">
    <input type="hidden" name="konto" value="<?= $konto['id'] ?>">
<?php if ($ansicht !== 'offen'): ?>
    <input type="hidden" name="ansicht" value="<?= $ansicht ?>">
<?php endif; ?>
    <input type="search" name="suche" value="<?= e($suche) ?>" placeholder="Name, Verwendungszweck oder Betrag" aria-label="Suchen">
    <button class="knopf zweitrangig">Suchen</button>
</form>
<?php endif;
if ($sichere): ?>
<form method="post" class="tipp" data-sofort>
    <?= buch_felder($firma) ?>
    <input type="hidden" name="bis" value="<?= (int) buch_abfrage('SELECT MAX(id) FROM umsaetze WHERE konto = ?', [$konto['id']])->fetchColumn() ?>">
    <p><strong><?= $sichere === -1 ? 'Sichere Vorschläge übernehmen' : ($sichere === 1 ? 'Ein Vorschlag ist sicher' : $sichere . ' Vorschläge sind sicher') ?></strong><br>Neue Buchungen werden Entwürfe, die du danach prüfst und festschreibst.</p>
    <button class="knopf klein" name="aktion" value="sichere">Alle übernehmen</button>
</form>
<?php endif;
if (!$umsaetze): ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2><?= $ansicht === 'offen' && $suche === '' ? 'Alles zugeordnet' : 'Keine Umsätze gefunden' ?></h2>
    <p><?= $ansicht === 'offen' && $suche === '' ? 'Lies die nächsten Umsätze ein, wenn es neue gibt.' : 'Hier ist nichts, was dazu passt.' ?></p>
</div>
<?php else: ?>
<ul class="liste">
<?php foreach ($umsaetze as $umsatz):
    $ist_offen = $umsatz['rest'] !== 0 && $umsatz['ausgelassen'] === '';
    $bester = $ist_offen ? umsatz_vorschlaege($kontext, $umsatz)[0] ?? null : null; ?>
    <li class="umsatz"><a class="zeile" href="/admin/bankumsatz.php?id=<?= $umsatz['id'] ?>">
        <span class="haupt"><strong><?= e($umsatz['name'] ?: ($umsatz['zweck'] ?: 'Umsatz')) ?></strong><span class="hilfe"><?= tag_text($umsatz['tag']) ?><?= $umsatz['name'] === '' || $umsatz['zweck'] === '' ? '' : ', ' . e(mb_strimwidth($umsatz['zweck'], 0, 110, '…')) ?></span></span>
        <span class="neben"><strong><?= betrag_text($umsatz['betrag']) ?> €</strong><?= umsatz_marker($umsatz) ?></span>
        <?= symbol('weiter') ?>
    </a>
<?php if ($bester): ?>
    <form method="post" class="vorschlag" data-sofort>
        <?= buch_felder($firma) ?>
        <input type="hidden" name="umsatz" value="<?= $umsatz['id'] ?>"><input type="hidden" name="schluessel" value="<?= e($bester['schluessel']) ?>">
        <p><span class="marker<?= $bester['sicher'] ? ' gut' : '' ?>"><?= $bester['sicher'] ? 'Sicher' : 'Vielleicht' ?></span> <?= e($bester['titel']) ?><span class="hilfe"><?= e($bester['text']) ?></span></p>
        <button class="knopf klein zweitrangig" name="aktion" value="vorschlag" aria-label="Vorschlag übernehmen: <?= e($bester['titel']) ?>">Übernehmen</button>
    </form>
<?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php blaettern('/admin/bank.php', array_filter(['konto' => $konto['id'], 'ansicht' => $ansicht === 'offen' ? '' : $ansicht, 'suche' => $suche]), $seite, (int) ceil($anzahl / UMSAETZE_PRO_SEITE));
endif;
endif;
admin_fuss();
