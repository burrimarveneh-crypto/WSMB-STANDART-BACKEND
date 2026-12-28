<?php
declare(strict_types=1);

/*
 * Einmal am Tag: Sicherung anlegen, alte Sicherungen, Bilder und Anfragen löschen. Ein Zeitplan auf dem Server ist
 * nicht nötig, den Anstoß gibt der erste Besuch der Website oder der Übersicht im Backend.
 */

/** Auswahl unter „Rechtliches“ => Monate. Ohne Auswahl wird nichts gelöscht. */
const ANFRAGEN_FRISTEN = ['Nach 6 Monaten' => 6, 'Nach 12 Monaten' => 12, 'Nach 24 Monaten' => 24];

function aufgaben_faellig(): bool
{
    $datei = daten_pfad('letzter-lauf.txt');
    return !is_file($datei) || file_get_contents($datei) !== date('Y-m-d');
}

/** Ein Fehler wird nur vermerkt und stört die Seite nicht. Der nächste Versuch folgt am nächsten Tag. */
function taegliche_aufgaben(): void
{
    if (!aufgaben_faellig()) {
        return;
    }
    $sperre = fopen(daten_pfad('aufgaben.sperre'), 'c');
    if (!$sperre || !flock($sperre, LOCK_EX | LOCK_NB)) {
        return;
    }
    if (aufgaben_faellig()) {
        file_put_contents(daten_pfad('letzter-lauf.txt'), date('Y-m-d'));
        foreach (['taegliche_sicherung', 'alte_anfragen_loeschen', 'sicherungen_aufraeumen', 'bilder_aufraeumen'] as $aufgabe) {
            try {
                $aufgabe();
            } catch (Throwable $fehler) {
                error_log((string) $fehler);
            }
        }
    }
    fclose($sperre);
}

function taegliche_sicherung(): void
{
    sicherung_anlegen(db(), 'taeglich');
}

function alte_anfragen_loeschen(): void
{
    $monate = ANFRAGEN_FRISTEN[einstellung('anfragen_frist')] ?? null;
    if ($monate === null) {
        return;
    }
    $anzahl = anfragen_loeschen_vor($monate);
    if ($anzahl > 0) {
        // Ohne IP-Adresse: Der Besucher, dessen Aufruf den Anstoß gab, hat damit nichts zu tun.
        abfrage(
            "INSERT INTO protokoll (zeit, wer, aktion, details, ip) VALUES (?, 'Automatisch', 'Alte Anfragen gelöscht', ?, '')",
            [time(), 'Anzahl: ' . $anzahl]
        );
    }
}

/** Schickt die Antwort fertig zum Browser, damit niemand auf die Arbeit danach wartet. */
function verbindung_beenden(): void
{
    ignore_user_abort(true);
    foreach (['litespeed_finish_request', 'fastcgi_finish_request'] as $beenden) {
        if (function_exists($beenden)) {
            $beenden();
            return;
        }
    }
    flush();
}
