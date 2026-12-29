<?php
declare(strict_types=1);

/* Gemeinsames für die Adminseiten der Inhaltsarten: inhalte.php, inhalt.php, inhalt-vorschau.php und datei.php. */

const ZUSTAENDE = ['entwurf' => 'Entwurf', 'geplant' => 'Geplant', 'sichtbar' => 'Sichtbar', 'abgelaufen' => 'Abgelaufen'];

/** Die Inhaltsart aus der Adresse. Prüft zugleich die Anmeldung und das Recht dafür. */
function art_aus_adresse(): array
{
    $schluessel = is_string($_GET['art'] ?? null) ? $_GET['art'] : '';
    if (!in_array(BEREICH_INHALT . $schluessel, inhaltsbereiche(), true)) {
        anmeldung_verlangen();
        weiterleiten('/admin/');
    }
    anmeldung_verlangen(bereich: BEREICH_INHALT . $schluessel);
    return inhaltsart($schluessel);
}

/** Zweite Zeile in der Liste: Zeitplan, sonst der Anfang des nächsten Feldes mit Text oder Datum. */
function eintrag_nebentext(array $art, array $eintrag): string
{
    $tag = fn (string $wert): string => date('d.m.Y', (int) strtotime($wert));
    if ($eintrag['zustand'] === 'geplant') {
        return 'Erscheint am ' . $tag($eintrag['ab']);
    }
    $teile = [];
    foreach (array_slice($art['felder'], 1) as $name => $feld) {
        $wert = $eintrag['werte'][$name];
        if ($wert !== '' && in_array($feld[1], ['text', 'mehrzeilig', 'formatiert', 'datum', 'auswahl'], true)) {
            $teile[] = $feld[1] === 'datum' ? $tag($wert) : mb_strimwidth(ohne_formatierung($wert), 0, 80, '…');
        }
    }
    if ($eintrag['bis'] !== '') {
        $teile[] = 'bis ' . $tag($eintrag['bis']);
    }
    return implode(', ', array_slice($teile, 0, 2));
}
