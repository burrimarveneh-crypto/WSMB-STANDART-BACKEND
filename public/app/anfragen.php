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
        error_log((string) $fehler);
        $grund = $fehler instanceof MailFehler ? $fehler->getMessage() : 'Unbekannter Fehler.';
        abfrage('UPDATE anfragen SET mail_fehler = ? WHERE id = ?', [$grund, $id]);
    }
}
