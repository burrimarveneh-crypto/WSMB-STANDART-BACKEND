<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
admin_starten();
anmeldung_verlangen(bereich: 'seiten');

// Ein Eintrag einer Liste aus dem Design, z. B. ein Preis oder ein Teammitglied. Ohne eintrag entsteht ein neuer.
$aus_adresse = fn (string $name): string => is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
[$schluessel, $name, $id] = [$aus_adresse('seite'), $aus_adresse('liste'), $aus_adresse('eintrag')];
$seite = seite_laden($schluessel) ?? weiterleiten('/admin/seiten.php');
$liste = $seite['texte'][$name] ?? null;
$zurueck = '/admin/seite.php?seite=' . $schluessel . '#liste-' . $name;
if (($liste[1] ?? '') !== 'liste') {
    weiterleiten('/admin/seite.php?seite=' . $schluessel);
}
$werte = array_map(fn (array $feld): string => $feld['standard'] ?? '', $liste['felder']);
if ($id !== '') {
    $werte = array_column(seitentext_wert($schluessel, $name), null, 'id')[$id] ?? weiterleiten($zurueck);
}
$fehler = [];
$meldung = null;
$wo = $seite['name'] . ': ' . $liste[0];

if (eingabe('aktion') === 'speichern') {
    [$werte, $fehler] = felder_pruefen($liste['felder'], $_POST);
    if ($fehler) {
        $meldung = 'Noch nicht gespeichert. Bitte prüfe die markierten Felder.';
    } elseif (!array_filter($werte, fn (string $wert): bool => $wert !== '' && $wert !== '0')) {
        $meldung = 'Noch nicht gespeichert. Der Eintrag ist leer.';
    } else {
        $voll = false;
        seitenliste_aendern($schluessel, $name, function (array $eintraege) use ($id, $werte, &$voll): array {
            $platz = $id === '' ? false : array_search($id, array_column($eintraege, 'id'), true);
            if ($platz === false && count($eintraege) >= LISTE_HOECHSTENS) {
                $voll = true;
                return $eintraege;
            }
            // Hat inzwischen jemand den Eintrag gelöscht, kommt er als neuer dazu, statt verloren zu gehen.
            $eintraege[$platz === false ? count($eintraege) : $platz] = ['id' => $platz === false ? bin2hex(random_bytes(6)) : $id] + $werte;
            return $eintraege;
        });
        if ($voll) {
            $meldung = 'Mehr als ' . LISTE_HOECHSTENS . ' Einträge sind nicht möglich.';
        } else {
            protokollieren($id === '' ? 'Eintrag hinzugefügt' : 'Eintrag geändert', $wo);
            hinweis_setzen('Der Eintrag ist gespeichert.');
            weiterleiten($zurueck);
        }
    }
} elseif (eingabe('aktion') === 'loeschen' && $id !== '') {
    seitenliste_aendern($schluessel, $name, fn (array $eintraege): array => array_filter($eintraege, fn (array $eintrag): bool => $eintrag['id'] !== $id));
    protokollieren('Eintrag gelöscht', $wo);
    hinweis_setzen('Der Eintrag ist gelöscht.');
    weiterleiten($zurueck);
}

admin_kopf($liste[0] . ($id === '' ? ': Neuer Eintrag' : ': Eintrag ändern'), zurueck: [$zurueck, 'Zurück zur Seite „' . $seite['name'] . '“']);
fehlermeldung($meldung);
?>
<form method="post" class="karte" novalidate>
    <h2><?= $id === '' ? 'Neuer Eintrag' : 'Eintrag' ?></h2>
    <?= csrf_feld() ?>
<?php felder_ausgeben($liste['felder'], $werte, $fehler); ?>
    <button class="knopf" name="aktion" value="speichern">Speichern</button>
</form>
<?php if ($id !== ''): ?>
<details class="karte">
    <summary>Eintrag löschen</summary>
    <p>Der Eintrag verschwindet sofort von der Website.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <button class="knopf gefahr" name="aktion" value="loeschen">Endgültig löschen</button>
    </form>
</details>
<?php endif;
admin_fuss();
