<?php
declare(strict_types=1);

/*
 * Automatisches Abbuchen über Stripe, für jedes Konto getrennt. Der Kunde richtet die Zahlung einmal pro Vertrag im Kundenbereich ein. Abgebucht wird nur,
 * was auf einer Rechnung steht, am Tag, der darauf steht. Mit dem Ende des Vertrags hört beides auf.
 * Jede Abbuchung steht in 'abbuchungen', bevor Stripe davon erfährt. Bricht etwas ab, wird erst nachgesehen und nie doppelt abgebucht.
 */

/** Tage zwischen Rechnung und Abbuchung. Stripe kündigt Lastschriften mit bis zu 2 Tagen Vorlauf an. */
const EINZUG_FRISTEN = ['2 Tage' => 2, '3 Tage' => 3, '5 Tage' => 5, '7 Tage' => 7, '14 Tage' => 14];
const RUECKZAHLUNG_STRIPE = 'Rückzahlung über Stripe';
const EINZUG_ARTEN = ['sepa_debit' => 'SEPA-Lastschrift', 'card' => 'Karte'];
/** So lange zurück wird nach Rückgaben und Rückzahlungen gesehen. Eine Lastschrift kann der Kunde 8 Wochen ohne Grund zurückgeben. */
const ABGLEICH_TAGE = 120;
/** Sekunden, bis ein abgebrochener Auftrag geklärt wird. Vorher könnte er noch unterwegs sein. */
const ABBUCHUNG_WARTEN = 600;

/* ---------- Verbindung ---------- */

/** Prüft einen Schlüssel bei Stripe. Gibt null oder den Grund zurück. */
function stripe_schluessel_pruefen(#[SensitiveParameter] string $schluessel): ?string
{
    if (str_starts_with($schluessel, 'pk_')) {
        return 'Das ist der öffentliche Schlüssel. Gebraucht wird der geheime, er beginnt mit sk_ oder rk_.';
    }
    if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9_]{10,250}$/D', $schluessel)) {
        return 'Das ist kein Schlüssel von Stripe. Er beginnt mit sk_ oder rk_.';
    }
    if (ist_lokal() && !stripe_ist_test($schluessel)) {
        return 'In der Vorschau auf dem eigenen PC geht nur ein Testschlüssel. Sonst würde hier echtes Geld abgebucht.';
    }
    foreach (['customers' => 'Customers', 'payment_intents' => 'PaymentIntents', 'setup_intents' => 'SetupIntents', 'checkout/sessions' => 'Checkout Sessions', 'refunds' => 'Refunds', 'disputes' => 'Disputes'] as $pfad => $name) {
        try {
            stripe(0, 'GET', $pfad, ['limit' => 1], schluessel: $schluessel);
        } catch (StripeFehler $fehler) {
            return $fehler->getMessage() . ($fehler->art === 'zugang' ? ' Geprüft wurde: ' . $name . '.' : '');
        }
    }
    return null;
}

/**
 * Speichert den Schlüssel für ein Konto, '' trennt die Verbindung. Gehört er zu einem anderen Konto bei Stripe oder Modus, müssen alle Kunden neu einrichten.
 * Gibt null oder den Grund zurück, warum es gerade nicht geht.
 */
function stripe_verbinden(int $konto, #[SensitiveParameter] string $schluessel): ?string
{
    $wechsel = stripe_verbunden($konto) && ($schluessel === '' || stripe_ist_test($schluessel) !== stripe_test($konto));
    $kunde = (string) abfrage('SELECT nummer FROM stripe_kunden WHERE konto = ? LIMIT 1', [$konto])->fetchColumn();
    if (!$wechsel && $schluessel !== '' && $kunde !== '') {
        try {
            stripe($konto, 'GET', 'customers/' . $kunde, schluessel: $schluessel);
        } catch (StripeFehler $fehler) {
            if ($fehler->kennung !== 'resource_missing') {
                return $fehler->getMessage();
            }
            $wechsel = true;
        }
    }
    if ($wechsel) {
        $eigene = 'rechnung IN (SELECT id FROM rechnungen WHERE konto = ' . $konto . ')';
        if (abfrage("SELECT EXISTS (SELECT 1 FROM abbuchungen WHERE test = 0 AND status IN ('geplant', 'laeuft') AND $eigene)")->fetchColumn()) {
            return 'Es laufen noch Abbuchungen. Warte, bis sie abgeschlossen sind. Das dauert höchstens etwa eine Woche.';
        }
        transaktion(db(), function () use ($konto, $eigene): void {
            // Im Testmodus ist kein Geld geflossen, solche Zahlungen zählen danach nicht mehr. Ihre Rechnungen werden auch nie echt abgebucht.
            abfrage("DELETE FROM zahlungen WHERE stripe_id <> '' AND rechnung IN (SELECT rechnung FROM abbuchungen WHERE test = 1) AND $eigene");
            abfrage('UPDATE rechnungen SET einzug = 0 WHERE konto = ? AND id NOT IN (SELECT rechnung FROM abbuchungen WHERE test = 0)', [$konto]);
            abfrage("DELETE FROM abbuchungen WHERE test = 1 AND $eigene");
            abfrage('DELETE FROM einzuege WHERE konto = ?', [$konto]);
            abfrage('DELETE FROM stripe_kunden WHERE konto = ?', [$konto]);
        });
    }
    stripe_schluessel_speichern($konto, $schluessel);
    return null;
}

/* ---------- Einrichten ---------- */

function einzug_laden(int $vertrag): ?array
{
    return abfrage('SELECT * FROM einzuege WHERE vertrag = ?', [$vertrag])->fetch() ?: null;
}

/** Die eingerichtete Zahlung, wenn für diesen Vertrag gerade abgebucht werden darf, sonst null. */
function einzug_bereit(array $vertrag): ?array
{
    $konto = $vertrag['einzug_an'] ? vertrag_konto($vertrag)['id'] ?? null : null;
    $einzug = stripe_verbunden($konto) ? einzug_laden($vertrag['id']) : null;
    return $einzug && $einzug['konto'] === $konto && $einzug['mittel'] !== '' && $einzug['gestoppt'] === '' ? $einzug : null;
}

/** Kann der Kunde für diesen Vertrag noch eine Zahlung einrichten? */
function einzug_moeglich(array $vertrag): bool
{
    return $vertrag['einzug_an'] && stripe_verbunden(vertrag_konto($vertrag)['id'] ?? null) && abrechnungen($vertrag, null, 1) !== [];
}

function einzug_text(array $einzug): string
{
    return EINZUG_ARTEN[$einzug['art']] . ' mit den Endziffern ' . $einzug['anzeige'];
}

function stripe_kunde(int $kunde, int $konto): string
{
    return (string) abfrage('SELECT nummer FROM stripe_kunden WHERE kunde = ? AND konto = ?', [$kunde, $konto])->fetchColumn();
}

/** Beginnt die Einrichtung und gibt die Adresse bei Stripe zurück, auf der der Kunde seine Daten eingibt. */
function einzug_beginnen(array $vertrag, array $kunde, string $email, string $zurueck): string
{
    $konto = vertrag_konto($vertrag);
    $nummer = stripe_kunde($kunde['id'], $konto['id']);
    if ($nummer === '') {
        $nummer = stripe($konto['id'], 'POST', 'customers', ['name' => kunde_name($kunde), 'email' => $email, 'description' => 'Nummer ' . kundennummer($kunde['id']), 'preferred_locales' => ['de']], bin2hex(random_bytes(16)))['id'];
        abfrage('INSERT OR REPLACE INTO stripe_kunden (kunde, konto, nummer) VALUES (?, ?, ?)', [$kunde['id'], $konto['id'], $nummer]);
    }
    $arten = array_keys(array_filter(['sepa_debit' => $konto['sepa'], 'card' => $konto['karte']])) ?: ['sepa_debit'];
    $sitzung = stripe($konto['id'], 'POST', 'checkout/sessions', [
        'mode' => 'setup', 'customer' => $nummer, 'payment_method_types' => $arten, 'locale' => 'de', 'metadata' => ['vertrag' => $vertrag['id']],
        // Die geschweiften Klammern ersetzt Stripe durch die Nummer der Einrichtung.
        'success_url' => $zurueck . '?zahlung=' . $vertrag['id'] . '&sitzung={CHECKOUT_SESSION_ID}', 'cancel_url' => $zurueck . '?teil=vertraege',
    ], bin2hex(random_bytes(16)));
    if (!str_starts_with((string) $sitzung['url'], 'https://') && stripe_adresse() === 'https://api.stripe.com') {
        throw new StripeFehler('Stripe hat gerade nicht richtig geantwortet.', 'netz');
    }
    abfrage('INSERT INTO einzuege (vertrag, sitzung, konto) VALUES (?, ?, ?) ON CONFLICT (vertrag) DO UPDATE SET sitzung = excluded.sitzung', [$vertrag['id'], $sitzung['id'], $konto['id']]);
    return $sitzung['url'];
}

/** Sieht nach, ob der Kunde die Einrichtung abgeschlossen hat, und übernimmt sie dann. */
function einzug_abschliessen(int $vertrag): bool
{
    $einzug = einzug_laden($vertrag);
    if (!$einzug || $einzug['sitzung'] === '') {
        return false;
    }
    $sitzung = stripe($einzug['konto'], 'GET', 'checkout/sessions/' . $einzug['sitzung'], ['expand' => ['setup_intent.payment_method']]);
    $mittel = $sitzung['setup_intent']['payment_method'] ?? null;
    if ($sitzung['status'] !== 'complete' || !is_array($mittel) || ($sitzung['setup_intent']['status'] ?? '') !== 'succeeded' || !isset(EINZUG_ARTEN[$mittel['type']])) {
        if ($sitzung['status'] === 'expired') {
            abfrage("UPDATE einzuege SET sitzung = '' WHERE vertrag = ? AND sitzung = ?", [$vertrag, $einzug['sitzung']]);
            abfrage("DELETE FROM einzuege WHERE vertrag = ? AND sitzung = '' AND mittel = ''", [$vertrag]);
        }
        return false;
    }
    $neu = abfrage(
        "UPDATE einzuege SET sitzung = '', mittel = ?, art = ?, anzeige = ?, eingerichtet_am = ?, gestoppt = '' WHERE vertrag = ? AND sitzung = ?",
        [$mittel['id'], $mittel['type'], (string) ($mittel[$mittel['type']]['last4'] ?? ''), time(), $vertrag, $einzug['sitzung']]
    )->rowCount() === 1;
    if ($neu) {
        if ($einzug['mittel'] !== '') {
            zahlungsmittel_entfernen($einzug);
        }
        $kunde = kunde_laden(vertrag_laden($vertrag)['kunde']);
        kundenbereich_melden(kunde_name($kunde) . ' hat die Zahlung eingerichtet', "Ab der nächsten Rechnung wird automatisch abgebucht.\n\nIm Backend ansehen:\n" . backend_adresse() . '/admin/vertrag.php?id=' . $vertrag . "#abrechnung\n");
    }
    return $neu;
}

/** Löscht ein Zahlungsmittel bei Stripe. Klappt das nicht, stört es niemanden, benutzt wird es nicht mehr. */
function zahlungsmittel_entfernen(array $einzug): void
{
    try {
        stripe($einzug['konto'], 'POST', 'payment_methods/' . $einzug['mittel'] . '/detach');
    } catch (StripeFehler) {
    }
}

/** Beendet das Abbuchen für einen Vertrag endgültig. Laufende Abbuchungen gehen noch durch. */
function einzug_beenden(int $vertrag): void
{
    $einzug = einzug_laden($vertrag);
    if ($einzug) {
        abfrage('DELETE FROM einzuege WHERE vertrag = ?', [$vertrag]);
        if ($einzug['mittel'] !== '' && stripe_verbunden($einzug['konto'])) {
            zahlungsmittel_entfernen($einzug);
        }
    }
}

/** Nach einem Wechsel des Kontos: Die eingerichtete Zahlung gehört zum alten Konto bei Stripe, der Kunde muss sie neu einrichten. Gibt einen Satz für das Backend zurück. */
function einzuege_anpassen(): string
{
    $anzahl = 0;
    foreach (abfrage('SELECT vertraege.*, einzuege.konto AS altes_konto FROM vertraege JOIN einzuege ON vertrag = vertraege.id')->fetchAll() as $vertrag) {
        if ($vertrag['altes_konto'] !== (vertrag_konto($vertrag)['id'] ?? null)) {
            einzug_beenden($vertrag['id']);
            if (einzug_moeglich($vertrag)) {
                einzug_ankuendigen($vertrag);
            }
            $anzahl++;
        }
    }
    return match ($anzahl) {
        0 => '',
        1 => ' Ein Kunde muss seine Zahlung für das neue Konto noch einmal einrichten.',
        default => ' ' . $anzahl . ' Kunden müssen ihre Zahlung für das neue Konto noch einmal einrichten.',
    };
}

/** Bittet alle Zugänge des Kunden per E-Mail, die Zahlung einzurichten. Gibt einen Satz für das Backend zurück. */
function einzug_ankuendigen(array $vertrag): string
{
    $zugaenge = array_filter(kundenzugaenge(kunde_laden($vertrag['kunde'])), fn (array $zugang): bool => $zugang['gilt']);
    if (!$zugaenge || !kundenbereich_aktiv()) {
        return $zugaenge ? 'Schalte noch den Kundenbereich ein, dort richtet der Kunde die Zahlung ein.' : 'Lade den Kunden noch in den Kundenbereich ein, dort richtet er die Zahlung ein.';
    }
    $problem = null;
    foreach ($zugaenge as $zugang) {
        $problem ??= kundenbereich_post($zugang['email'], 'Bitte Zahlung einrichten: ' . $vertrag['titel'],
            'für Ihren Vertrag „' . $vertrag['titel'] . "“ können Sie jetzt die Zahlung einrichten. Das dauert nur einmal ein paar Minuten, danach buchen wir die Beträge automatisch ab.\n\nSo geht es:\n"
            . kundenbereich_link('vertraege') . "\n\nMelden Sie sich dort mit dieser E-Mail-Adresse an und klicken Sie beim Vertrag auf „Zahlung einrichten“.");
    }
    return $problem === null ? 'Der Kunde hat eine E-Mail bekommen und kann jetzt die Zahlung einrichten.' : 'Die E-Mail an den Kunden ging nicht raus. ' . $problem;
}

/* ---------- Abbuchen ---------- */

/** Warum diese Rechnung gerade nicht abgebucht werden darf, oder null. */
function abbuchung_hindernis(array $rechnung): ?string
{
    $vertrag = $rechnung['vertrag'] ? vertrag_laden($rechnung['vertrag']) : null;
    if (!$vertrag) {
        return 'Den Vertrag gibt es nicht mehr.';
    }
    $ende = abrechnung_ende($vertrag);
    $einzug = einzug_laden($vertrag['id']);
    return match (true) {
        !stripe_verbunden($rechnung['konto']) => 'Das Konto ist nicht mit Stripe verbunden.',
        !$vertrag['einzug_an'] => 'Das Abbuchen ist für diesen Vertrag ausgeschaltet.',
        !$einzug || $einzug['mittel'] === '' || $einzug['konto'] !== $rechnung['konto'] => 'Der Kunde hat für dieses Konto keine Zahlung eingerichtet.',
        $ende === null => 'Der Kunde hat aus wichtigem Grund gekündigt. Entscheide zuerst darüber.',
        $ende !== '' && $rechnung['bis'] > $ende => 'Der Vertrag endet am ' . tag_text($ende) . ', die Rechnung geht aber bis zum ' . tag_text($rechnung['bis']) . '. Storniere sie und lass sie neu schreiben.',
        $einzug['gestoppt'] !== '' => $einzug['gestoppt'],
        // Sonst zahlt der Kunde nach „Stornieren und neu schreiben“ zweimal.
        ($guthaben = storno_guthaben($rechnung['vertrag'])) !== null => 'Auf der stornierten Rechnung ' . $guthaben['nummer'] . ' liegen noch ' . euro(-rechnung_offen($guthaben)) . ' des Kunden. Zahle sie zuerst dort zurück.',
        default => null,
    };
}

/** Bucht den offenen Betrag einer Rechnung ab. Gibt null oder den Grund zurück, warum es nicht ging. */
function rechnung_abbuchen(int $id): ?string
{
    $rechnung = rechnung_laden($id);
    if (!$rechnung || rechnung_offen($rechnung) <= 0) {
        return 'Hier ist nichts offen.';
    }
    if (($hindernis = abbuchung_hindernis($rechnung)) !== null) {
        return $hindernis;
    }
    $abbuchung = transaktion(db(), function () use ($id, $rechnung): ?array {
        // Hier noch einmal nachsehen: Inzwischen kann bezahlt, storniert oder schon abgebucht sein.
        $offen = rechnung_offen(rechnung_laden($id));
        if ($offen <= 0 || abfrage("SELECT EXISTS (SELECT 1 FROM abbuchungen WHERE rechnung = ? AND status IN ('geplant', 'laeuft'))", [$id])->fetchColumn()) {
            return null;
        }
        abfrage("INSERT INTO abbuchungen (rechnung, betrag, status, schluessel, test, zeit) VALUES (?, ?, 'geplant', ?, ?, ?)", [$id, $offen, bin2hex(random_bytes(16)), (int) stripe_test($rechnung['konto']), time()]);
        return abfrage('SELECT * FROM abbuchungen WHERE id = ?', [(int) db()->lastInsertId()])->fetch();
    });
    if ($abbuchung === null) {
        return 'Es läuft schon eine Abbuchung.';
    }
    $konto = $rechnung['konto'];
    $nummer = stripe_kunde($rechnung['kunde'], $konto);
    $einzug = einzug_laden($rechnung['vertrag']);
    try {
        $zahlung = abbuchung_finden($rechnung, $abbuchung, $nummer) ?? stripe($konto, 'POST', 'payment_intents', [
            'amount' => $abbuchung['betrag'], 'currency' => 'eur', 'customer' => $nummer, 'payment_method' => $einzug['mittel'], 'payment_method_types' => [$einzug['art']],
            'off_session' => 'true', 'confirm' => 'true', 'description' => 'Rechnung ' . $rechnung['nummer'], 'metadata' => ['rechnung' => $rechnung['nummer'], 'abbuchung' => $abbuchung['schluessel']],
            'expand' => ['latest_charge'],
        ], $abbuchung['schluessel']);
    } catch (StripeFehler $fehler) {
        if ($fehler->art === 'zugang') {
            abfrage('DELETE FROM abbuchungen WHERE id = ?', [$abbuchung['id']]);
            return $fehler->getMessage();
        }
        if ($fehler->art === 'netz') {
            // Vielleicht kam der Auftrag noch an: Die Abbuchung bleibt vorgemerkt, der nächste Abgleich sieht nach.
            return $fehler->getMessage();
        }
        abbuchung_gescheitert($abbuchung['id'], (string) ($fehler->zahlung['id'] ?? ''), $fehler->getMessage());
        return $fehler->getMessage();
    }
    abbuchung_uebernehmen($abbuchung['id'], $zahlung);
    $stand = abfrage('SELECT status, grund FROM abbuchungen WHERE id = ?', [$abbuchung['id']])->fetch();
    return $stand['status'] === 'fehlgeschlagen' ? $stand['grund'] : null;
}

/**
 * Sucht bei Stripe nach einer Abbuchung zu dieser Rechnung, von der hier nichts bekannt ist: nach einem Abbruch mitten im Aufruf
 * oder nach dem Zurückspielen einer Sicherung.
 */
function abbuchung_finden(array $rechnung, array $abbuchung, string $stripe_kunde): ?array
{
    $bekannt = abfrage("SELECT stripe_id FROM abbuchungen WHERE rechnung = ? AND stripe_id <> ''", [$rechnung['id']])->fetchAll(PDO::FETCH_COLUMN);
    foreach (stripe_liste($rechnung['konto'], 'payment_intents', ['customer' => $stripe_kunde, 'created' => ['gte' => strtotime($rechnung['datum']) - 86400], 'expand' => ['data.latest_charge']]) as $zahlung) {
        if (($zahlung['metadata']['rechnung'] ?? '') === $rechnung['nummer'] && $zahlung['amount'] === $abbuchung['betrag']
            && in_array($zahlung['status'], ['processing', 'succeeded'], true) && !in_array($zahlung['id'], $bekannt, true)) {
            return $zahlung;
        }
    }
    return null;
}

function abbuchung_konto(int $id): int
{
    return abfrage('SELECT konto FROM rechnungen WHERE id = (SELECT rechnung FROM abbuchungen WHERE id = ?)', [$id])->fetchColumn();
}

/** Übernimmt den Stand einer Zahlung von Stripe. */
function abbuchung_uebernehmen(int $id, array $zahlung): void
{
    if ($zahlung['status'] === 'processing') {
        abfrage("UPDATE abbuchungen SET status = 'laeuft', stripe_id = ? WHERE id = ?", [$zahlung['id'], $id]);
    } elseif ($zahlung['status'] === 'succeeded') {
        transaktion(db(), function () use ($id, $zahlung): void {
            abfrage("UPDATE abbuchungen SET status = 'erfolgreich', stripe_id = ? WHERE id = ?", [$zahlung['id'], $id]);
            $abbuchung = abfrage('SELECT * FROM abbuchungen WHERE id = ?', [$id])->fetch();
            stripe_zahlung_eintragen($abbuchung, $zahlung['id'], $zahlung['amount_received'] ?? $abbuchung['betrag'], $abbuchung['test'] ? 'Abbuchung (Test)' : 'Abbuchung', time());
        });
    } else {
        $code = $zahlung['latest_charge']['failure_code'] ?? $zahlung['last_payment_error']['decline_code'] ?? $zahlung['last_payment_error']['code'] ?? ($zahlung['status'] === 'requires_action' ? 'authentication_required' : '');
        abbuchung_gescheitert($id, $zahlung['id'], stripe_grund((string) $code));
        if (in_array($zahlung['status'], ['requires_action', 'requires_confirmation'], true)) {
            // Sonst könnte sie später noch durchgehen, während schon neu abgebucht ist.
            try {
                stripe(abbuchung_konto($id), 'POST', 'payment_intents/' . $zahlung['id'] . '/cancel');
            } catch (StripeFehler $fehler) {
                fehler_vermerken($fehler);
            }
        }
    }
}

function stripe_zahlung_eintragen(array $abbuchung, string $stripe_id, int $betrag, string $art, int $zeit): bool
{
    return abfrage('INSERT OR IGNORE INTO zahlungen (rechnung, tag, betrag, art, wer, zeit, stripe_id) VALUES (?, ?, ?, ?, ?, ?, ?)', [$abbuchung['rechnung'], date('Y-m-d', $zeit), $betrag, $art, 'Stripe', time(), $stripe_id])->rowCount() === 1;
}

/** Hält fest, dass nicht bezahlt wurde, stoppt das Abbuchen für den Vertrag und sagt dem Kunden Bescheid. */
function abbuchung_gescheitert(int $id, string $stripe_id, string $grund, string $status = 'fehlgeschlagen'): void
{
    abfrage("UPDATE abbuchungen SET status = ?, grund = ?, stripe_id = CASE WHEN ? = '' THEN stripe_id ELSE ? END WHERE id = ?", [$status, $grund, $stripe_id, $stripe_id, $id]);
    $rechnung = rechnung_laden((int) abfrage('SELECT rechnung FROM abbuchungen WHERE id = ?', [$id])->fetchColumn());
    if ($rechnung['vertrag']) {
        abfrage('UPDATE einzuege SET gestoppt = ? WHERE vertrag = ?', [$grund, $rechnung['vertrag']]);
    }
    $kunde = $rechnung['kunde'] ? kunde_laden($rechnung['kunde']) : null;
    if ($kunde && $kunde['email'] !== '') {
        kundenbereich_post($kunde['email'], 'Zahlung nicht möglich: Rechnung ' . $rechnung['nummer'],
            'den Betrag der Rechnung ' . $rechnung['nummer'] . ' über ' . euro($rechnung['summe']) . ' konnten wir nicht abbuchen. ' . ($status === 'zurueck' ? 'Die Bank hat das Geld zurückgeholt.' : '')
            . "\n\n" . ueberweisung_text($rechnung) . "\n\nBis Sie im Kundenbereich eine neue Zahlungsart eingerichtet haben, buchen wir nichts mehr ab:\n" . kundenbereich_link('vertraege'));
    }
}

/** Auf Rechnungen mit Abbuchung steht keine Bankverbindung, deshalb kommt sie in die E-Mail. */
function ueberweisung_text(array $rechnung): string
{
    $von = $rechnung['inhalt']['absender'];
    return "Bitte überweisen Sie den offenen Betrag:\n" . euro(rechnung_offen($rechnung)) . "\nEmpfänger: " . $von['name'] . "\nIBAN: " . iban_text($von['iban']) . "\nVerwendungszweck: " . $rechnung['nummer'];
}

/* ---------- Abgleich ---------- */

/** Holt für ein Konto neue Stände von Stripe: Einrichtungen, laufende Abbuchungen, Rückgaben und Rückzahlungen. */
function zahlungen_abgleichen(int $konto): void
{
    $eigene = 'rechnung IN (SELECT id FROM rechnungen WHERE konto = ' . $konto . ')';
    // Lehnt Stripe nur eine Anfrage ab, geht es mit den anderen weiter.
    $einzeln = function (callable $arbeit): void {
        try {
            $arbeit();
        } catch (StripeFehler $fehler) {
            if ($fehler->art !== 'abgelehnt') {
                throw $fehler;
            }
            fehler_vermerken($fehler);
        }
    };
    foreach (abfrage("SELECT vertrag FROM einzuege WHERE sitzung <> '' AND konto = " . $konto)->fetchAll(PDO::FETCH_COLUMN) as $vertrag) {
        $einzeln(fn () => einzug_abschliessen($vertrag));
    }
    foreach (abfrage("SELECT * FROM abbuchungen WHERE status = 'laeuft' AND $eigene")->fetchAll() as $abbuchung) {
        $einzeln(fn () => abbuchung_uebernehmen($abbuchung['id'], stripe($konto, 'GET', 'payment_intents/' . $abbuchung['stripe_id'], ['expand' => ['latest_charge']])));
    }
    // Abgebrochene Aufträge: Kam er bei Stripe an, gilt er. Sonst wird er verworfen und danach neu begonnen.
    foreach (abfrage("SELECT * FROM abbuchungen WHERE status = 'geplant' AND zeit < CAST(? AS INTEGER) AND $eigene", [time() - ABBUCHUNG_WARTEN])->fetchAll() as $abbuchung) {
        $einzeln(function () use ($abbuchung, $konto): void {
            $rechnung = rechnung_laden($abbuchung['rechnung']);
            $nummer = $rechnung['kunde'] ? stripe_kunde($rechnung['kunde'], $konto) : '';
            $zahlung = $nummer !== '' ? abbuchung_finden($rechnung, $abbuchung, $nummer) : null;
            $zahlung ? abbuchung_uebernehmen($abbuchung['id'], $zahlung) : abfrage('DELETE FROM abbuchungen WHERE id = ?', [$abbuchung['id']]);
        });
    }
    if (!abfrage("SELECT EXISTS (SELECT 1 FROM abbuchungen WHERE status IN ('erfolgreich', 'zurueck') AND $eigene)")->fetchColumn()) {
        return;
    }
    $seit = ['created' => ['gte' => time() - ABGLEICH_TAGE * 86400]];
    foreach (stripe_liste($konto, 'refunds', $seit) as $rueck) {
        if ($abbuchung = abbuchung_zu((string) $rueck['payment_intent'])) {
            if (in_array($rueck['status'], ['failed', 'canceled'], true)) {
                abfrage('DELETE FROM zahlungen WHERE stripe_id = ?', [$rueck['id']]);
            } else {
                stripe_zahlung_eintragen($abbuchung, $rueck['id'], -$rueck['amount'], RUECKZAHLUNG_STRIPE, $rueck['created']);
            }
        }
    }
    foreach (stripe_liste($konto, 'disputes', $seit) as $streit) {
        $abbuchung = abbuchung_zu((string) $streit['payment_intent']);
        // warning_… ist nur eine Nachfrage, dabei fließt kein Geld zurück.
        if (!$abbuchung || str_starts_with($streit['status'], 'warning_') || $streit['status'] === 'prevented') {
            continue;
        }
        if ($streit['status'] === 'won') {
            if (abfrage('DELETE FROM zahlungen WHERE stripe_id = ?', [$streit['id']])->rowCount()) {
                abfrage("UPDATE abbuchungen SET status = 'erfolgreich', grund = '' WHERE id = ?", [$abbuchung['id']]);
            }
        } elseif (stripe_zahlung_eintragen($abbuchung, $streit['id'], -$streit['amount'], 'Von der Bank zurückgeholt', $streit['created'])) {
            abbuchung_gescheitert($abbuchung['id'], '', 'Zurückgeholt: ' . stripe_grund((string) $streit['reason']), 'zurueck');
        }
    }
}

function abbuchung_zu(string $stripe_id): ?array
{
    return $stripe_id === '' ? null : (abfrage('SELECT * FROM abbuchungen WHERE stripe_id = ?', [$stripe_id])->fetch() ?: null);
}

/** Tägliche Aufgabe, mit Zeitplan auf dem Server auch öfter. Läuft nie zweimal gleichzeitig. Gibt null oder den Grund zurück, warum abgebrochen wurde. */
function zahlungen_lauf(): ?string
{
    if (!stripe_benutzt()) {
        return null;
    }
    $sperre = fopen(daten_pfad('zahlungen.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) {
        return 'Der Abgleich läuft gerade schon.';
    }
    set_time_limit(300);
    $konten = array_intersect_key(konten(), stripe_alle_schluessel());
    $probleme = [];
    foreach ($konten as $konto) {
        // Ein Problem bei einem Konto hält die anderen nicht auf.
        try {
            zahlungen_abgleichen($konto['id']);
            $faellig = abfrage(
                'SELECT id FROM rechnungen WHERE konto = ? AND einzug = 1 AND storno_zu IS NULL AND faellig <= ? AND id NOT IN (SELECT rechnung FROM abbuchungen) ORDER BY id',
                [$konto['id'], date('Y-m-d')]
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($faellig as $id) {
                rechnung_abbuchen($id);
            }
        } catch (StripeFehler $fehler) {
            $probleme[] = (count($konten) > 1 ? $konto['name'] . ': ' : '') . $fehler->getMessage();
            fehler_vermerken($fehler);
        }
    }
    beendete_einzuege_entfernen();
    $problem = implode(' ', $probleme);
    file_put_contents(daten_pfad('stripe-stand.json'), json_encode(['zeit' => time(), 'problem' => $problem], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    fclose($sperre);
    return $problem === '' ? null : $problem;
}

/** ['zeit' => letzter Abgleich, 'problem' => Text oder leer] */
function zahlungen_stand(): array
{
    $datei = daten_pfad('stripe-stand.json');
    return (is_file($datei) ? (array) json_decode((string) file_get_contents($datei), true) : []) + ['zeit' => 0, 'problem' => ''];
}

/** Ist der Vertrag zu Ende und alles bezahlt, braucht es die Zahlungsart nicht mehr. */
function beendete_einzuege_entfernen(): void
{
    foreach (abfrage("SELECT vertraege.* FROM vertraege JOIN einzuege ON vertrag = vertraege.id WHERE mittel <> ''")->fetchAll() as $vertrag) {
        $ende = abrechnung_ende($vertrag);
        $fertig = $ende !== null && ($ende !== '' && $ende < date('Y-m-d') || $vertrag['rhythmus'] === 'Einmalig' && $vertrag['rechnung_naechste'] === '' && !$vertrag['rechnung_an']);
        if ($fertig && !abrechnungen($vertrag, null, 1) && !array_filter(rechnungen_laden('vertrag = ?', [$vertrag['id']]), fn (array $rechnung): bool => rechnung_offen($rechnung) !== 0)) {
            einzug_beenden($vertrag['id']);
        }
    }
}

/** Was sich über Stripe noch zurückzahlen lässt, in Cent. */
function erstattbar(array $abbuchung): int
{
    if ($abbuchung['status'] !== 'erfolgreich') {
        return 0;
    }
    // Nicht nach der Kennung von Stripe suchen: Sie beginnt bei Karten mit re_, bei Lastschriften mit pyr_.
    $zurueck = (int) abfrage('SELECT SUM(betrag) FROM zahlungen WHERE rechnung = ? AND art = ?', [$abbuchung['rechnung'], RUECKZAHLUNG_STRIPE])->fetchColumn();
    return max(0, $abbuchung['betrag'] + $zurueck);
}

/** Zahlt Geld über Stripe zurück. Gibt null oder den Grund zurück. */
function zahlung_erstatten(array $abbuchung, int $betrag): ?string
{
    $rest = erstattbar($abbuchung);
    if ($betrag <= 0 || $betrag > $rest) {
        return 'Zurückzahlen lassen sich höchstens ' . euro($rest) . '.';
    }
    try {
        // Der Rest im Schlüssel: Ein doppelter Klick zahlt nur einmal zurück.
        $rueck = stripe(abbuchung_konto($abbuchung['id']), 'POST', 'refunds', ['payment_intent' => $abbuchung['stripe_id'], 'amount' => $betrag], 'rueck-' . $abbuchung['schluessel'] . '-' . $rest . '-' . $betrag);
    } catch (StripeFehler $fehler) {
        return $fehler->getMessage();
    }
    stripe_zahlung_eintragen($abbuchung, $rueck['id'], -$betrag, RUECKZAHLUNG_STRIPE, time());
    return null;
}

/** Von Hand ausgelöst: hebt eine Sperre nach einem Fehlschlag auf und bucht gleich ab. Klappt es wieder nicht, gilt die Sperre erneut. */
function einzug_erneut(array $rechnung): ?string
{
    $gestoppt = einzug_laden($rechnung['vertrag'])['gestoppt'] ?? '';
    abfrage("UPDATE einzuege SET gestoppt = '' WHERE vertrag = ?", [$rechnung['vertrag']]);
    $problem = rechnung_abbuchen($rechnung['id']);
    if ($problem !== null && $gestoppt !== '') {
        abfrage("UPDATE einzuege SET gestoppt = ? WHERE vertrag = ? AND gestoppt = ''", [$gestoppt, $rechnung['vertrag']]);
    }
    return $problem;
}
