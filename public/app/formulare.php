<?php
declare(strict_types=1);

/*
 * Formulare der Website. Welche es gibt, legt das Design in design/formulare.php fest.
 * Prüfen, Spamschutz, Speichern und Benachrichtigen passiert hier, das Aussehen bestimmt das Design per CSS.
 */

const FORMULAR_TYPEN = ['text', 'mehrzeilig', 'email', 'telefon', 'url', 'auswahl', 'datum', 'schalter'];
const FORMULAR_MIN_SEKUNDEN = 3;
const FORMULAR_MAX_SEKUNDEN = 24 * 60 * 60;
const FORMULAR_MAX_PRO_STUNDE = 5;
const FORMULAR_MAX_GESAMT = 60;

function formulare(): array
{
    static $formulare = null;
    if ($formulare === null) {
        $datei = dirname(__DIR__) . '/design/formulare.php';
        $formulare = is_file($datei) ? require $datei : [];
        foreach ($formulare as $schluessel => $formular) {
            $gueltig = preg_match('/^[a-z0-9-]+$/D', (string) $schluessel) && isset($formular['name']) && !empty($formular['felder']);
            foreach ($formular['felder'] ?? [] as $name => $feld) {
                $gueltig = $gueltig && preg_match('/^[a-z][a-z0-9_]*$/D', (string) $name)
                    && in_array($feld[1] ?? '', FORMULAR_TYPEN, true)
                    && ($feld[1] !== 'auswahl' || !empty($feld['optionen']));
            }
            if (!$gueltig) {
                throw new RuntimeException('Das Formular „' . $schluessel . '“ in design/formulare.php ist nicht richtig angelegt.');
            }
        }
    }
    return $formulare;
}

/** Zufälliger Schlüssel dieser Installation. Er entsteht beim ersten Gebrauch. */
function formular_schluessel(): string
{
    $lesen = fn (): string|false => abfrage("SELECT wert FROM einstellungen WHERE schluessel = 'formular_schluessel'")->fetchColumn();
    $schluessel = $lesen();
    if ($schluessel === false) {
        abfrage("INSERT OR IGNORE INTO einstellungen (schluessel, wert) VALUES ('formular_schluessel', ?)", [bin2hex(random_bytes(32))]);
        $schluessel = $lesen();
    }
    return $schluessel;
}

/** Einmaliger, unterschriebener Zeitstempel. Daran erkennt man Programme, die Formulare blind oder mehrfach absenden. */
function formular_stempel(string $formular, int $zeit): string
{
    $kern = $zeit . '.' . bin2hex(random_bytes(8));
    return $kern . '.' . hash_hmac('sha256', $formular . '|' . $kern, formular_schluessel());
}

/** Alter des Stempels in Sekunden oder null, wenn er gefälscht ist. */
function formular_alter(string $formular, string $stempel): ?int
{
    if (!preg_match('/^((\d{1,12})\.[0-9a-f]{16})\.([0-9a-f]{64})$/D', $stempel, $teile)
        || !hash_equals(hash_hmac('sha256', $formular . '|' . $teile[1], formular_schluessel()), $teile[3])) {
        return null;
    }
    return time() - (int) $teile[2];
}

/** Was beim Absenden herauskam, damit formular() Eingaben und Fehler wieder anzeigen kann. */
function formular_zustand(?array $setzen = null): array
{
    static $zustand = ['formular' => '', 'werte' => [], 'fehler' => [], 'meldung' => null, 'stempel' => ''];
    return $zustand = $setzen ?? $zustand;
}

/** Nimmt ein abgesendetes Formular an. Bei Erfolg endet der Aufruf hier mit einer Weiterleitung. */
function formular_annehmen(array $seite): void
{
    $schluessel = $_POST['formular'] ?? null;
    $formular = is_string($schluessel) ? formulare()[$schluessel] ?? null : null;
    if ($formular === null) {
        return;
    }
    if (($_POST['website'] ?? '') !== '') {
        // Das unsichtbare Feld füllen nur Programme aus. Sie sollen glauben, es hätte geklappt.
        formular_fertig($seite, $schluessel);
        exit;
    }
    $eingaben = is_array($_POST['feld'] ?? null) ? $_POST['feld'] : [];
    [$werte, $fehler] = felder_pruefen($formular['felder'], $eingaben);
    $fehler = mail_domains_pruefen($formular['felder'], $werte, $fehler);
    $stempel = is_string($_POST['stempel'] ?? null) ? $_POST['stempel'] : '';
    $alter = formular_alter($schluessel, $stempel);
    $meldung = match (true) {
        $alter === null, $alter > FORMULAR_MAX_SEKUNDEN => 'Das Formular war zu lange offen. Bitte noch einmal absenden.',
        $alter < FORMULAR_MIN_SEKUNDEN => 'Das ging sehr schnell. Bitte noch einmal absenden.',
        $fehler !== [] => 'Bitte die markierten Felder prüfen.',
        default => null,
    };
    if ($meldung === null) {
        $id = anfrage_speichern($schluessel, $seite['schluessel'], $formular, $werte, $stempel);
        if ($id !== null) {
            formular_fertig($seite, $schluessel);
            if ($id > 0) {
                anfrage_melden($id);
                anfrage_bestaetigen($id);
            }
            exit;
        }
        $meldung = 'Es sind gerade zu viele Nachrichten eingegangen. Bitte in einer Stunde noch einmal versuchen oder anrufen.';
    }
    http_response_code(422);
    formular_zustand([
        'formular' => $schluessel, 'werte' => $werte, 'fehler' => $fehler, 'meldung' => $meldung,
        // Wer das Formular schon einmal abgesendet hat, muss nicht noch einmal warten.
        'stempel' => formular_stempel($schluessel, time() - FORMULAR_MIN_SEKUNDEN),
    ]);
}

/** Leitet auf die Dankeseite weiter und beendet die Verbindung, damit niemand auf den E-Mail-Versand wartet. */
function formular_fertig(array $seite, string $schluessel): void
{
    header('Location: /' . $seite['adresse'] . '?gesendet=' . $schluessel . '#formular-' . $schluessel, true, 303);
    header('Content-Length: 0');
    verbindung_beenden();
}

/** Gibt die Nummer zurück, 0 bei doppeltem Absenden und null, wenn zu viele Nachrichten kommen. */
function anfrage_speichern(string $schluessel, string $seite, array $formular, array $werte, string $stempel): ?int
{
    $inhalt = [];
    foreach ($formular['felder'] as $name => $feld) {
        $wert = $feld[1] === 'schalter' ? ($werte[$name] === '1' ? 'Ja' : 'Nein') : $werte[$name];
        $inhalt[] = ['name' => $feld[0], 'typ' => $feld[1], 'wert' => $wert];
    }
    return transaktion(db(), function () use ($schluessel, $seite, $formular, $inhalt, $stempel): ?int {
        if (abfrage('SELECT 1 FROM anfragen WHERE stempel = ?', [$stempel])->fetchColumn()) {
            return 0;
        }
        if (!formular_bremse()) {
            return null;
        }
        abfrage(
            'INSERT INTO anfragen (formular, seite, inhalt, stempel, zeit) VALUES (?, ?, ?, ?, ?)',
            [$formular['name'], $seite, json_encode($inhalt, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $stempel, time()]
        );
        $id = (int) db()->lastInsertId();
        // Eigene Zählung, damit die Analyse auch nach dem Löschen von Anfragen stimmt.
        kennzahl_zaehlen('anfrage', $formular['name']);
        return $id;
    });
}

/** Zählt ein Absenden mit. false, wenn in der letzten Stunde zu viel kam. Nur in einer Transaktion benutzen. */
function formular_bremse(): bool
{
    $kennung = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', formular_schluessel());
    abfrage('DELETE FROM formular_versuche WHERE zeit < ?', [time() - 3600]);
    $anzahl = abfrage('SELECT COUNT(*) AS gesamt, COALESCE(SUM(kennung = ?), 0) AS eigene FROM formular_versuche', [$kennung])->fetch();
    if ($anzahl['eigene'] >= FORMULAR_MAX_PRO_STUNDE || $anzahl['gesamt'] >= FORMULAR_MAX_GESAMT) {
        return false;
    }
    abfrage('INSERT INTO formular_versuche (kennung, zeit) VALUES (?, ?)', [$kennung, time()]);
    return true;
}

/** Unsichtbares Feld, das nur Programme ausfüllen. */
function formular_falle(): string
{
    return '<div style="position:absolute;left:-9999px" aria-hidden="true"><label>Bitte leer lassen'
        . ' <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>' . "\n";
}

/** Das fertige Formular als HTML, nach dem Absenden stattdessen der Dank. Klassen für das Aussehen stehen in DESIGN.md. */
function formular(string $schluessel): string
{
    $formular = formulare()[$schluessel]
        ?? throw new InvalidArgumentException('Das Formular „' . $schluessel . '“ steht nicht in design/formulare.php.');
    $id = 'formular-' . $schluessel;
    if (($_GET['gesendet'] ?? '') === $schluessel && $_SERVER['REQUEST_METHOD'] === 'GET') {
        return '<p class="formular-danke" id="' . $id . '" role="status">'
            . e($formular['danke'] ?? 'Danke für die Nachricht! Wir melden uns so schnell wie möglich.') . '</p>';
    }
    $zustand = formular_zustand();
    if ($zustand['formular'] !== $schluessel) {
        $zustand = ['werte' => [], 'fehler' => [], 'meldung' => null, 'stempel' => formular_stempel($schluessel, time())];
    }
    $html = '<form class="formular" id="' . $id . '" method="post" action="#' . $id . '">' . "\n"
        . '<input type="hidden" name="formular" value="' . $schluessel . '">'
        . '<input type="hidden" name="stempel" value="' . e($zustand['stempel']) . '">' . "\n" . formular_falle();
    if ($zustand['meldung'] !== null) {
        $html .= '<p class="formular-fehler" role="alert">' . e($zustand['meldung']) . "</p>\n";
    }
    foreach ($formular['felder'] as $name => $feld) {
        $html .= formular_feld_html($id . '-' . $name, $name, $feld, $zustand['werte'][$name] ?? '', $zustand['fehler'][$name] ?? null);
    }
    return $html . '<button type="submit">' . e($formular['knopf'] ?? 'Absenden') . "</button>\n</form>";
}

function formular_feld_html(string $id, string $name, array $feld, string $wert, ?string $fehler): string
{
    $typ = $feld[1];
    $pflicht = $feld['pflicht'] ?? false;
    $hilfe = $feld['hilfe'] ?? '';
    $beschreibung = trim(($hilfe !== '' ? $id . '-hilfe ' : '') . ($fehler !== null ? $id . '-fehler' : ''));
    $fuellen = $feld['autocomplete'] ?? ['email' => 'email', 'telefon' => 'tel'][$typ] ?? '';
    $attribute = ' id="' . $id . '" name="feld[' . $name . ']"' . ($pflicht ? ' required' : '')
        . ($fuellen !== '' ? ' autocomplete="' . e($fuellen) . '"' : '')
        . ($beschreibung !== '' ? ' aria-describedby="' . $beschreibung . '"' : '')
        . ($fehler !== null ? ' aria-invalid="true"' : '');
    $beschriftung = e($feld[0]) . ($pflicht || $typ === 'schalter' ? '' : ' <span class="freiwillig">(freiwillig)</span>');
    $html = '<div class="feld feld-' . $typ . '">';
    if ($typ === 'schalter') {
        $html .= '<label><input type="checkbox" value="1"' . $attribute . ($wert === '1' ? ' checked' : '') . '> ' . $beschriftung . '</label>';
    } else {
        $html .= '<label for="' . $id . '">' . $beschriftung . '</label>' . match ($typ) {
            'mehrzeilig' => '<textarea rows="6"' . $attribute . ">\n" . e($wert) . '</textarea>',
            'auswahl' => '<select' . $attribute . '><option value="">Bitte wählen</option>' . implode('', array_map(
                fn (string $option): string => '<option' . ($option === $wert ? ' selected' : '') . '>' . e($option) . '</option>',
                $feld['optionen']
            )) . '</select>',
            default => '<input type="' . (['telefon' => 'tel', 'datum' => 'date'][$typ] ?? $typ) . '" value="' . e($wert) . '"' . $attribute . '>',
        };
    }
    return $html . ($hilfe !== '' ? '<p class="hilfe" id="' . $id . '-hilfe">' . e($hilfe) . '</p>' : '')
        . ($fehler !== null ? '<p class="feldfehler" id="' . $id . '-fehler">' . e($fehler) . '</p>' : '') . "</div>\n";
}
