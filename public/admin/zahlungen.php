<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/kundenverwaltung.php';
admin_starten();
anmeldung_verlangen(bereich: 'rechnungen', leitung: true);

// Jedes Konto hat seine eigene Verbindung zu Stripe. Gibt es nur eins, steht es gleich auf dieser Seite.
$konten = konten();
$konto = $konten[(int) aus_adresse('konto')] ?? (count($konten) === 1 ? reset($konten) : null);
$adresse = '/admin/zahlungen.php' . ($konto && count($konten) > 1 ? '?konto=' . $konto['id'] : '');
$felder = [
    'sepa' => ['SEPA-Lastschrift anbieten', 'schalter', 'hilfe' => 'Muss auch in deinem Konto bei Stripe eingeschaltet sein.'],
    'karte' => ['Karte anbieten', 'schalter'],
    'einzug_frist' => ['Abbuchen nach', 'auswahl', 'optionen' => array_keys(EINZUG_FRISTEN), 'pflicht' => true, 'hilfe' => 'So lange nach der Rechnung wird abgebucht. Der Kunde weiß dadurch vorher Bescheid.'],
];
$werte = $konto ? array_map(strval(...), array_intersect_key($konto, $felder)) : [];
$fehler = [];
$problem = null;

switch ($konto || eingabe('aktion') === 'abgleichen' ? eingabe('aktion') : '') {
    case 'verbinden':
        $schluessel = trim(eingabe('stripe_schluessel'));
        $problem = stripe_schluessel_pruefen($schluessel) ?? stripe_verbinden($konto['id'], $schluessel);
        if ($problem === null) {
            protokollieren('Stripe verbunden', $konto['name'] . ', ' . (stripe_test($konto['id']) ? 'Testmodus' : 'Echtbetrieb'));
            hinweis_setzen('Stripe ist verbunden. Schalte jetzt bei den Verträgen das Abbuchen ein.');
            weiterleiten($adresse);
        }
        break;
    case 'trennen':
        $problem = eingabe('sicher') === '1' ? stripe_verbinden($konto['id'], '') : 'Bitte bestätige zuerst mit dem Häkchen.';
        if ($problem === null) {
            protokollieren('Stripe getrennt', $konto['name']);
            hinweis_setzen('Die Verbindung zu Stripe ist getrennt. Für dieses Konto wird nichts mehr abgebucht.');
            weiterleiten($adresse);
        }
        break;
    case 'abgleichen':
        $problem = zahlungen_lauf();
        if ($problem === null) {
            hinweis_setzen('Alles ist auf dem neuesten Stand.');
            weiterleiten($adresse);
        }
        break;
    case 'speichern':
        [$werte, $fehler] = felder_pruefen($felder, $_POST);
        if ($werte['sepa'] !== '1' && $werte['karte'] !== '1') {
            $problem = 'Mindestens eine Zahlungsart muss an sein.';
        } elseif (!$fehler) {
            abfrage('UPDATE konten SET sepa = ?, karte = ?, einzug_frist = ? WHERE id = ?', [$werte['sepa'], $werte['karte'], $werte['einzug_frist'], $konto['id']]);
            protokollieren('Einstellungen für Abbuchungen geändert', $konto['name']);
            hinweis_setzen('Die Änderungen sind gespeichert.');
            weiterleiten($adresse);
        }
}

$verbunden = $konto && stripe_verbunden($konto['id']);
$test = $verbunden && stripe_test($konto['id']);
$stand = zahlungen_stand();
$link = fn (string $adresse, string $text): string => '<a href="https://' . $adresse . '" target="_blank" rel="noopener">' . $text . '</a>';
admin_kopf('Automatisch abbuchen', zurueck: $konto && count($konten) > 1 ? ['/admin/zahlungen.php', 'Zurück zu allen Konten'] : null);
zahlung_reiter('zahlungen');
fehlermeldung($problem ?? ($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null));
if ($problem === null) {
    stripe_meldungen();
}
if (!$konten): ?>
<div class="leer">
    <?= symbol('zahlung') ?>
    <h2>Lege zuerst ein Konto an</h2>
    <p>Danach kannst du dafür das automatische Abbuchen einrichten.</p>
    <a class="knopf" href="/admin/zahlungskonten.php?id=neu">Konto anlegen</a>
</div>
<?php elseif (!$konto): ?>
<p>Jedes Konto hat seine eigene Verbindung zu Stripe. Wähle aus, welches du einrichten möchtest.</p>
<ul class="liste">
<?php foreach ($konten as $nummer => $eintrag): ?>
    <li><a class="zeile" href="/admin/zahlungen.php?konto=<?= $nummer ?>">
        <span class="zeilensymbol"><?= symbol('zahlung') ?></span>
        <span class="haupt"><strong><?= e($eintrag['name']) ?></strong><span class="hilfe"><?= e($eintrag['inhaber']) ?></span></span>
        <span class="marker<?= stripe_verbunden($nummer) && !stripe_test($nummer) ? ' gut' : '' ?>"><?= stripe_verbunden($nummer) ? (stripe_test($nummer) ? 'Testmodus' : 'Verbunden') : 'Aus' ?></span>
        <?= symbol('weiter') ?>
    </a></li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<details class="karte"<?= $verbunden ? '' : ' open' ?>>
    <summary>So richtest du es ein</summary>
    <p>Abgebucht wird über den Zahlungsdienst Stripe. Er zieht das Geld beim Kunden ein und zahlt es auf dein Konto aus. Stripe verlangt dafür eine <?= $link('stripe.com/de/pricing', 'Gebühr pro Zahlung') ?>.</p>
    <ol class="anleitung">
        <li><strong>Konto bei Stripe anlegen.</strong> Öffne <?= $link('dashboard.stripe.com/register', 'die Anmeldung bei Stripe') ?> und trage deine Firma ein. Als Bankkonto für die Auszahlung nimmst du am besten dieselbe IBAN wie bei „<?= e($konto['name']) ?>“: <?= e(iban_text($konto['iban'])) ?>.</li>
        <li><strong>Zahlungsarten einschalten.</strong> Schalte bei Stripe unter <?= $link('dashboard.stripe.com/settings/payment_methods', 'Zahlungsmethoden') ?> „SEPA-Lastschrift“ und „Karten“ ein.</li>
        <li><strong>Erst ausprobieren.</strong> Kopiere den geheimen Schlüssel aus dem <?= $link('dashboard.stripe.com/test/apikeys', 'Testmodus') ?>, er beginnt mit <code>sk_test_</code>. Trage ihn hier unten ein. Damit fließt kein echtes Geld.</li>
        <li><strong>Beim Vertrag einschalten.</strong> Öffne einen Vertrag, wähle bei der Abrechnung dieses Konto und schalte „Automatisch abbuchen“ ein. Der Kunde braucht einen Zugang zum Kundenbereich und richtet dort seine Zahlung ein. Zum Testen gibst du bei Stripe die IBAN <code>DE89 3704 0044 0532 0130 00</code> ein.</li>
        <li><strong>Echt starten.</strong> Klappt alles, trage unten den echten Schlüssel ein. Lege dafür bei Stripe unter <?= $link('dashboard.stripe.com/apikeys', 'API-Schlüssel') ?> einen eingeschränkten Schlüssel an. Er braucht Schreibrecht für Customers, Checkout Sessions, SetupIntents, PaymentIntents, PaymentMethods und Refunds und Leserecht für Disputes und Charges.</li>
        <li><strong>Datenschutzerklärung erneuern.</strong> Sie nennt Stripe, sobald ein Konto verbunden ist. Übernimm danach die neue Fassung <?= darf('rechtliches') ? '<a href="/admin/rechtliches.php">unter „Rechtliches“</a>' : 'unter „Rechtliches“' ?>.</li>
    </ol>
    <p class="hilfe">Den geheimen Schlüssel gibst du nur hier ein und schickst ihn niemandem, auch nicht per E-Mail.</p>
</details>
<section class="karte">
    <h2>Stripe für „<?= e($konto['name']) ?>“<span class="marker<?= $verbunden && !$test ? ' gut' : '' ?>"><?= $verbunden ? ($test ? 'Testmodus' : 'Verbunden') : 'Aus' ?></span></h2>
<?php if ($test): ?>
    <p>Im Testmodus fließt kein echtes Geld. Trage den echten Schlüssel ein, sobald alles klappt. Zahlungen aus dem Test zählen danach nicht mehr, und Kunden müssen ihre Zahlung neu einrichten.</p>
<?php elseif ($verbunden): ?>
    <p>Es wird echtes Geld abgebucht. Alle Zahlungen siehst du auch <?= $link('dashboard.stripe.com/payments', 'bei Stripe') ?>.</p>
<?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_feld() ?>
<?php formularfeld('stripe_schluessel', $verbunden ? 'Neuer geheimer Schlüssel' : 'Geheimer Schlüssel', '', ['typ' => 'password', 'pflicht' => true, 'autocomplete' => 'off', 'hilfe' => 'Beginnt mit sk_ oder rk_.']); ?>
        <button class="knopf<?= $verbunden ? ' zweitrangig' : '' ?>" name="aktion" value="verbinden">Prüfen und speichern</button>
    </form>
</section>
<?php if ($verbunden): ?>
<form method="post" class="karte" novalidate>
    <?= csrf_feld() ?>
    <h2>Zahlungsarten</h2>
<?php felder_ausgeben($felder, $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php endif; ?>
<?php endif; ?>
<?php if (stripe_benutzt()): ?>
<section class="karte">
    <h2>Abgleich</h2>
    <p>Einmal am Tag holt das Backend <?= count($konten) > 1 ? 'für alle Konten ' : '' ?>neue Zahlungen und Rückgaben von Stripe und bucht fällige Rechnungen ab.<?= $stand['zeit'] ? ' Zuletzt am ' . date('d.m.Y \u\m H:i', $stand['zeit']) . ' Uhr.' : '' ?></p>
    <form method="post" class="knopfreihe" data-sofort>
        <?= csrf_feld() ?>
        <button class="knopf zweitrangig" name="aktion" value="abgleichen">Jetzt abgleichen</button>
    </form>
    <details>
        <summary>Zuverlässig auch ohne Besucher</summary>
        <p>Den Anstoß gibt der erste Besuch am Tag. Kommt einmal niemand auf die Website, wird erst später abgebucht. Damit es sicher jeden Tag läuft, lege im Hosting einen Cronjob an, zum Beispiel stündlich, mit diesem Befehl:</p>
        <p class="befehl"><code><?= e('/usr/bin/php ' . str_replace('\\', '/', (string) realpath(__DIR__ . '/../app/zeitplan.php'))) ?></code></p>
    </details>
</section>
<?php endif; ?>
<?php if ($verbunden): ?>
<details class="karte">
    <summary>Verbindung trennen</summary>
    <p>Danach wird für dieses Konto nichts mehr abgebucht. Verbindest du es wieder, müssen alle Kunden ihre Zahlung noch einmal einrichten.</p>
    <form method="post" data-sofort>
        <?= csrf_feld() ?>
<?php schalter('sicher', 'Ja, Verbindung trennen', false); ?>
        <button class="knopf gefahr" name="aktion" value="trennen">Trennen</button>
    </form>
</details>
<?php endif;
admin_fuss();
