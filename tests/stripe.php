<?php
// Nachgestelltes Stripe für tests/abbuchungen.sh. WSMB_ST ist ein Ordner: stand.json enthält alles Angelegte, modus steuert die nächste Zahlung.
$ordner = getenv('WSMB_ST');
$pfad = substr((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), 4);
$methode = $_SERVER['REQUEST_METHOD'];
$schluessel = substr((string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), 7);
$datei = fopen("$ordner/stand.json", 'c+');
flock($datei, LOCK_EX);
$s = json_decode((string) stream_get_contents($datei), true) ?: ['nummer' => 0, 'customers' => [], 'checkout/sessions' => [], 'payment_intents' => [], 'refunds' => [], 'disputes' => [], 'setup_intents' => [], 'einmalig' => []];
$modus = is_file("$ordner/modus") ? trim((string) file_get_contents("$ordner/modus")) : '';
file_put_contents("$ordner/aufrufe", "$methode $pfad" . ($methode === 'POST' ? ' ' . http_build_query($_POST) : '') . "\n", FILE_APPEND);

$antworten = function (array $antwort, int $status = 200) use (&$s, $datei): never {
    ftruncate($datei, 0);
    rewind($datei);
    fwrite($datei, json_encode($s));
    fflush($datei);
    flock($datei, LOCK_UN);
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($antwort);
    exit;
};
$ablehnen = fn (int $status, string $code, array $mehr = []) => $antworten(['error' => ['code' => $code] + $mehr], $status);

if ($modus === 'stoerung') {
    $ablehnen(500, '');
}
if (!str_contains($schluessel, 'gut') && !str_contains($schluessel, 'anderes') && !str_contains($schluessel, 'ohnerecht')) {
    $ablehnen(401, '');
}
if (str_contains($schluessel, 'ohnerecht') && $pfad === 'disputes') {
    $ablehnen(403, '');
}
if (($_SERVER['HTTP_STRIPE_VERSION'] ?? '') === '') {
    $ablehnen(400, 'version_fehlt');
}
$einmalig = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
if ($einmalig !== '' && isset($s['einmalig'][$einmalig])) {
    $antworten($s['einmalig'][$einmalig]);
}
$anlegen = function (string $art, string $anfang, array $werte) use (&$s, $einmalig): array {
    $eintrag = ['id' => $anfang . ++$s['nummer'], 'created' => time()] + $werte;
    $s[$art][$eintrag['id']] = $eintrag;
    if ($einmalig !== '') {
        $s['einmalig'][$einmalig] = $eintrag;
    }
    return $eintrag;
};

if ($methode === 'GET' && isset($s[$pfad])) {
    $liste = array_reverse(array_values(array_filter($s[$pfad], fn (array $e): bool => (!isset($_GET['customer']) || $e['customer'] === $_GET['customer']) && $e['created'] >= (int) ($_GET['created']['gte'] ?? 0))));
    $ab = array_search($_GET['starting_after'] ?? '', array_column($liste, 'id'), true);
    // Immer nur zwei auf einmal, damit auch das Blättern geprüft wird.
    $rest = array_slice($liste, $ab === false ? 0 : $ab + 1);
    $antworten(['data' => array_slice($rest, 0, 2), 'has_more' => count($rest) > 2]);
}
if ($methode === 'POST' && $pfad === 'customers') {
    $antworten($anlegen('customers', 'cus_', ['name' => $_POST['name']]));
}
if ($methode === 'POST' && $pfad === 'checkout/sessions') {
    $sitzung = $anlegen('checkout/sessions', 'cs_', ['status' => 'open', 'arten' => $_POST['payment_method_types'], 'zurueck' => $_POST['success_url'], 'setup_intent' => null]);
    $antworten(['url' => 'http://127.0.0.1:1/einrichten/' . $sitzung['id']] + $sitzung);
}
if ($methode === 'POST' && $pfad === 'payment_intents') {
    $zahlung = ['amount' => (int) $_POST['amount'], 'customer' => $_POST['customer'], 'metadata' => $_POST['metadata'], 'mittel' => $_POST['payment_method'], 'art' => $_POST['payment_method_types'][0] ?? '', 'latest_charge' => null, 'last_payment_error' => null];
    if ($modus === 'abgelehnt') {
        $gescheitert = $anlegen('payment_intents', 'pi_', ['status' => 'requires_payment_method'] + $zahlung);
        $ablehnen(402, 'card_declined', ['decline_code' => 'insufficient_funds', 'payment_intent' => $gescheitert]);
    }
    $fertig = $anlegen('payment_intents', 'pi_', ['status' => $modus === 'sofort' ? 'succeeded' : 'processing', 'amount_received' => $modus === 'sofort' ? $zahlung['amount'] : 0] + $zahlung);
    if ($modus === 'verschluckt') {
        $ablehnen(500, '');
    }
    $antworten($fertig);
}
if ($methode === 'POST' && $pfad === 'refunds') {
    $antworten($anlegen('refunds', ($s['payment_intents'][$_POST['payment_intent']]['art'] ?? '') === 'card' ? 're_' : 'pyr_', ['payment_intent' => $_POST['payment_intent'], 'amount' => (int) $_POST['amount'], 'status' => 'pending']));
}
if ($methode === 'POST' && preg_match('~^payment_methods/\w+/detach$~D', $pfad)) {
    $antworten(['id' => 'pm']);
}
if ($methode === 'GET' && preg_match('~^disputes/(\w+)$~D', $pfad, $t)) {
    $antworten($s['disputes'][$t[1]] ?? []);
}
if (preg_match('~^(customers|checkout/sessions|payment_intents)/(\w+)$~D', $pfad, $t)) {
    if (!isset($s[$t[1]][$t[2]]) || str_contains($schluessel, 'anderes')) {
        $ablehnen(404, 'resource_missing');
    }
    $eintrag = $s[$t[1]][$t[2]];
    if ($methode === 'DELETE') {
        unset($s[$t[1]][$t[2]]);
    }
    $antworten($eintrag);
}
$ablehnen(404, 'unbekannt');
