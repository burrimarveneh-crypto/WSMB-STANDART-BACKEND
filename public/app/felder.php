<?php
declare(strict_types=1);

/*
 * Felder für Formulare: [Beschriftung, Typ, weitere Angaben].
 * Typen: text, mehrzeilig, email, telefon, url, bild, schalter ('1' oder '0'),
 * auswahl ('optionen'), datum (JJJJ-MM-TT), uhrzeit (HH:MM, nur im Backend), iban (nur im Backend), formatiert (Text mit einfacher Formatierung, siehe inhalte.php).
 * Weitere Angaben: pflicht, hilfe, standard, max (Zeichen), muster ([regulärer Ausdruck, Fehlertext]).
 */

/** Prüft einen Wert. Gibt [bereinigter Wert, Fehlertext oder null] zurück. */
function feld_pruefen(array $feld, mixed $eingabe): array
{
    $typ = $feld[1];
    if ($typ === 'schalter') {
        $an = $eingabe === '1';
        return [$an ? '1' : '0', !$an && ($feld['pflicht'] ?? false) ? 'Bitte bestätigen.' : null];
    }
    if (!is_string($eingabe) || !mb_check_encoding($eingabe, 'UTF-8')) {
        return ['', 'Ungültige Eingabe.'];
    }
    $wert = trim(str_replace(["\r\n", "\r"], "\n", $eingabe));
    if (!in_array($typ, ['mehrzeilig', 'formatiert'], true)) {
        $wert = (string) preg_replace('/\s+/u', ' ', $wert);
    }
    if ($wert === '') {
        return ['', ($feld['pflicht'] ?? false) ? 'Bitte ausfüllen.' : null];
    }
    $max = $feld['max'] ?? ['mehrzeilig' => 2000, 'formatiert' => 20000][$typ] ?? 200;
    if (mb_strlen($wert) > $max) {
        return [$wert, 'Der Text ist zu lang (höchstens ' . $max . ' Zeichen).'];
    }
    $fehler = match ($typ) {
        'email' => filter_var($wert, FILTER_VALIDATE_EMAIL) ? null : 'Bitte eine gültige E-Mail-Adresse eingeben.',
        'telefon' => preg_match('~^\+?[0-9 ()/.\-]{5,30}$~', $wert) ? null : 'Bitte eine gültige Telefonnummer eingeben.',
        'url' => filter_var($wert, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $wert)
            ? null : 'Bitte die ganze Adresse mit https:// eingeben.',
        'auswahl' => in_array($wert, $feld['optionen'], true) ? null : 'Bitte etwas auswählen.',
        'datum' => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $wert, $d) && checkdate((int) $d[2], (int) $d[3], (int) $d[1])
            ? null : 'Bitte ein gültiges Datum eingeben.',
        'uhrzeit' => ist_uhrzeit($wert) ? null : 'Bitte eine Uhrzeit wie 09:30 eingeben.',
        'iban' => iban_gueltig($wert) ? null : 'Diese IBAN stimmt nicht. Bitte prüfe die Ziffern.',
        'bild' => ctype_digit($wert) && bild_finden($wert) ? null : 'Dieses Bild gibt es nicht mehr.',
        default => null,
    };
    if ($fehler === null && isset($feld['muster']) && !preg_match($feld['muster'][0], $wert)) {
        $fehler = $feld['muster'][1];
    }
    return [$wert, $fehler];
}

/** Prüft alle Felder eines Formulars. Gibt [Werte, Fehlertexte nach Feldname] zurück. */
function felder_pruefen(array $felder, array $eingaben): array
{
    $werte = $fehler = [];
    foreach ($felder as $schluessel => $feld) {
        [$werte[$schluessel], $problem] = feld_pruefen($feld, $eingaben[$schluessel] ?? '');
        if ($problem !== null) {
            $fehler[$schluessel] = $problem;
        }
    }
    return [$werte, $fehler];
}
