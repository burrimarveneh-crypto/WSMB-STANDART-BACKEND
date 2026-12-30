<?php
declare(strict_types=1);

/*
 * Einmal am Tag: Sicherungen anlegen, die Prüfsummen der Buchhaltung nachrechnen, alte Sicherungen, Bilder, Dateien, Anfragen und Fehlermeldungen löschen, fehlende Bildgrößen
 * ergänzen, an Vertragsfristen und Termine erinnern, fällige Rechnungen schreiben, verschicken und abbuchen, alte Termine und abgelaufene Anmeldungen löschen, nach einer neuen Version sehen und andere Websites prüfen. Ein Zeitplan auf dem Server ist nicht nötig, den Anstoß gibt der erste Besuch der Website oder der Übersicht im Backend.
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
        foreach (['taegliche_sicherung', 'buchhaltung_sichern', 'buchhaltung_pruefen', 'belege_aufraeumen', 'alte_anfragen_loeschen', 'sicherungen_aufraeumen', 'bilder_aufraeumen', 'dateien_aufraeumen', 'bilder_ergaenzen', 'alte_fehler_loeschen', 'vertraege_erinnern', 'alte_termine_loeschen', 'termine_erinnern', 'rechnungen_schreiben', 'rechnungen_verschicken', 'zahlungen_lauf', 'buchungen_uebernehmen', 'alte_rechnungen_loeschen', 'kundenbereich_aufraeumen', 'version_pruefen', 'websites_pruefen'] as $aufgabe) {
            try {
                $aufgabe();
            } catch (Throwable $fehler) {
                fehler_vermerken($fehler);
            }
        }
    }
    fclose($sperre);
}

/** Befehl für einen Cronjob im Hosting. Die Seiten „Abbuchen“ und „Websites“ zeigen ihn an. */
function zeitplan_befehl(): string
{
    return '/usr/bin/php ' . str_replace('\\', '/', (string) realpath(__DIR__ . '/zeitplan.php'));
}

/** Wann der Cronjob zuletzt lief, 0 ohne. */
function zeitplan_zuletzt(): int
{
    $datei = daten_pfad('zeitplan.txt');
    return is_file($datei) ? (int) file_get_contents($datei) : 0;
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

/** Am Ende eines Besuchs der Website. Niemand wartet darauf. */
function tagesaufgaben_anstossen(): void
{
    if (aufgaben_faellig()) {
        verbindung_beenden();
        taegliche_aufgaben();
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
