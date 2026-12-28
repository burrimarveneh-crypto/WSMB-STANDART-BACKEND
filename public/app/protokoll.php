<?php
declare(strict_types=1);

const PROTOKOLL_TAGE = 90;

/** Schreibt einen Eintrag. Niemals Passwörter, Codes oder Links übergeben. */
function protokollieren(string $aktion, string $details = '', string $wer = ''): void
{
    if ($wer === '') {
        $wer = benutzer()['email'] ?? 'Unbekannt';
    }
    abfrage('DELETE FROM protokoll WHERE zeit < ?', [time() - PROTOKOLL_TAGE * 86400]);
    abfrage(
        'INSERT INTO protokoll (zeit, wer, aktion, details, ip) VALUES (?, ?, ?, ?, ?)',
        [time(), $wer, $aktion, $details, $_SERVER['REMOTE_ADDR'] ?? '']
    );
}
