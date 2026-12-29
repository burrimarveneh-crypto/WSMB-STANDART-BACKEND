<?php
declare(strict_types=1);

function anfrage_aufbereiten(array|false $zeile): ?array
{
    if (!$zeile) {
        return null;
    }
    $zeile['inhalt'] = json_decode($zeile['inhalt'], true, 8, JSON_THROW_ON_ERROR);
    return $zeile;
}

function anfrage_laden(int $id): ?array
{
    return anfrage_aufbereiten(abfrage('SELECT * FROM anfragen WHERE id = ?', [$id])->fetch());
}

/** Der erste ausgefüllte Wert eines Typs, z. B. die E-Mail-Adresse zum Antworten. */
function anfrage_wert(array $anfrage, string $typ): string
{
    foreach ($anfrage['inhalt'] as $feld) {
        if ($feld['typ'] === $typ && $feld['wert'] !== '') {
            return $feld['wert'];
        }
    }
    return '';
}

/** Von wem die Anfrage ist: das erste Textfeld, sonst die E-Mail-Adresse. */
function anfrage_absender(array $anfrage): string
{
    return anfrage_wert($anfrage, 'text') ?: anfrage_wert($anfrage, 'email') ?: 'Ohne Namen';
}

function anfragen_grenze(int $monate): int
{
    return (int) strtotime('-' . $monate . ' months');
}

/** Löscht alle Anfragen, die älter sind. Gibt die Anzahl zurück. */
function anfragen_loeschen_vor(int $monate): int
{
    return abfrage('DELETE FROM anfragen WHERE zeit < ?', [anfragen_grenze($monate)])->rowCount();
}

function neue_anfragen(): int
{
    return (int) abfrage('SELECT COUNT(*) FROM anfragen WHERE gelesen = 0')->fetchColumn();
}

/** Alle Wörter müssen vorkommen, egal ob groß oder klein, auch mit Umlauten. Durchsucht Inhalt, Formular und Datum. */
function anfrage_passt(array $anfrage, array $woerter): bool
{
    $text = $anfrage['formular'] . "\n" . date('d.m.Y', $anfrage['zeit']);
    foreach ($anfrage['inhalt'] as $feld) {
        $text .= "\n" . anfrage_anzeigewert($feld);
    }
    $text = mb_strtolower($text);
    return !array_filter($woerter, fn (string $wort): bool => !str_contains($text, $wort));
}

/** Datumsangaben wie gewohnt, alles andere wie eingegeben. */
function anfrage_anzeigewert(array $feld): string
{
    return $feld['typ'] === 'datum' && $feld['wert'] !== '' ? date('d.m.Y', (int) strtotime($feld['wert'])) : $feld['wert'];
}

/** Die neuesten zuerst. Ohne $anzahl alle. */
function anfragen_suchen(string $suche = '', bool $nur_neue = false, int $ueberspringen = 0, ?int $anzahl = null): array
{
    $woerter = preg_split('/\s+/u', mb_strtolower($suche), flags: PREG_SPLIT_NO_EMPTY) ?: [];
    $treffer = [];
    foreach (abfrage('SELECT * FROM anfragen' . ($nur_neue ? ' WHERE gelesen = 0' : '') . ' ORDER BY id DESC') as $zeile) {
        $anfrage = anfrage_aufbereiten($zeile);
        if (($woerter && !anfrage_passt($anfrage, $woerter)) || $ueberspringen-- > 0) {
            continue;
        }
        $treffer[] = $anfrage;
        if ($anzahl !== null && count($treffer) >= $anzahl) {
            break;
        }
    }
    return $treffer;
}

/** Schickt die Benachrichtigung. Die Anfrage ist da längst gespeichert, ein Fehler wird nur vermerkt. */
function anfrage_melden(int $id): void
{
    $einstellungen = mail_einstellungen();
    if ($einstellungen === null) {
        return;
    }
    $anfrage = anfrage_laden($id);
    $text = 'Neue Nachricht über deine Website (' . $anfrage['formular'] . "):\n\n";
    foreach ($anfrage['inhalt'] as $feld) {
        if ($feld['wert'] !== '') {
            $text .= $feld['name'] . ":\n" . $feld['wert'] . "\n\n";
        }
    }
    $text .= "Im Backend ansehen:\n" . basis_adresse() . '/admin/anfrage.php?id=' . $id . "\n";
    try {
        mail_senden(
            $einstellungen,
            'Neue Anfrage von ' . anfrage_absender($anfrage),
            $text,
            anfrage_wert($anfrage, 'email')
        );
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
        anfrage_mailfehler($id, 'Benachrichtigung', $fehler);
    }
}

function anfrage_mailfehler(int $id, string $mail, Throwable $fehler): void
{
    $grund = $fehler instanceof MailFehler ? $fehler->getMessage() : 'Unbekannter Fehler.';
    abfrage("UPDATE anfragen SET mail_fehler = TRIM(mail_fehler || ' ' || ?) WHERE id = ?", [$mail . ': ' . $grund, $id]);
}

/**
 * Automatische Antwort an den Besucher. Der Text ist fest und enthält nichts aus dem Formular, und jede Adresse bekommt
 * höchstens eine am Tag: So kann niemand über das Formular fremde Postfächer mit eigenen Texten füllen.
 */
function anfrage_bestaetigen(int $id): void
{
    $einstellungen = mail_einstellungen();
    $email = strtolower(anfrage_wert(anfrage_laden($id), 'email'));
    if ($einstellungen === null || $email === '' || einstellung('bestaetigung_an') !== '1') {
        return;
    }
    foreach (abfrage('SELECT * FROM anfragen WHERE id < ? AND zeit > ?', [$id, time() - 86400]) as $zeile) {
        if (strtolower(anfrage_wert(anfrage_aufbereiten($zeile), 'email')) === $email) {
            return;
        }
    }
    $text = einstellung('bestaetigung_text') . "\n\n" . implode("\n", array_filter([
        einstellung('firmenname'),
        einstellung('telefon') === '' ? '' : 'Telefon: ' . einstellung('telefon'),
        einstellung('email') === '' ? '' : 'E-Mail: ' . einstellung('email'),
    ])) . "\n";
    try {
        mail_senden(['an' => $email] + $einstellungen, einstellung('bestaetigung_betreff'), $text, einstellung('email'), true);
    } catch (Throwable $fehler) {
        fehler_vermerken($fehler);
        anfrage_mailfehler($id, 'Eingangsbestätigung', $fehler);
    }
}
