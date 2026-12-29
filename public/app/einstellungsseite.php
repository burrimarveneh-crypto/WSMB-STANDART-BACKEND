<?php
declare(strict_types=1);

/**
 * Komplette Adminseite für eine Gruppe aus einstellungs_gruppen(), z. B. 'firmendaten'. $davor gibt etwas über dem Formular aus.
 * $bereich nennt den Bereich aus BEREICHE, wenn er anders heißt als die Seite. $leitung: nur für Kundenadmins und Administratoren.
 */
function einstellungsseite(string $titel, string $seite, ?callable $davor = null, bool $nur_admin = false, ?string $bereich = null, ?array $zurueck = null, bool $leitung = false): void
{
    admin_starten();
    $nur_admin ? anmeldung_verlangen(nur_admin: true) : anmeldung_verlangen(bereich: $bereich ?? $seite, leitung: $leitung);

    $gruppen = einstellungs_gruppen()[$seite];
    $felder = array_merge(...array_values($gruppen));
    $alt = array_intersect_key(alle_einstellungen(), $felder);
    $werte = $alt;
    $fehler = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        [$werte, $fehler] = felder_pruefen($felder, $_POST);
        if (!$fehler) {
            $geaendert = array_keys(array_diff_assoc($werte, $alt));
            if ($geaendert) {
                einstellungen_speichern($werte);
                $namen = array_map(fn (string $schluessel): string => $felder[$schluessel][0], $geaendert);
                protokollieren($titel . ' geändert', implode(', ', $namen));
            }
            hinweis_setzen('Die Änderungen sind gespeichert.');
            weiterleiten('/admin/' . $seite . '.php');
        }
    }

    admin_kopf($titel, zurueck: $zurueck);
    fehlermeldung($fehler ? 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.' : null);
    if ($davor) {
        $davor();
    }
    echo '<form method="post" novalidate>' . csrf_feld();
    foreach ($gruppen as $gruppe => $gruppenfelder) {
        echo '<fieldset class="karte"><legend>' . e($gruppe) . '</legend>';
        felder_ausgeben($gruppenfelder, $werte, $fehler);
        echo '</fieldset>';
    }
    echo '<div class="speichern"><button class="knopf">Speichern</button></div></form>';
    admin_fuss();
}
