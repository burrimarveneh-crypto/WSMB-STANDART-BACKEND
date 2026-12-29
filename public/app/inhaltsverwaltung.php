<?php
declare(strict_types=1);

/* Gemeinsames für die Adminseiten der Inhaltsarten: inhalte.php, inhalt.php, inhalt-vorschau.php und medien.php. */

const ZUSTAENDE = ['entwurf' => 'Entwurf', 'geplant' => 'Geplant', 'sichtbar' => 'Sichtbar', 'abgelaufen' => 'Abgelaufen'];

/** Die Inhaltsart aus der Adresse. Prüft zugleich die Anmeldung und das Recht dafür. */
function art_aus_adresse(): array
{
    $schluessel = is_string($_GET['art'] ?? null) ? $_GET['art'] : '';
    if (!in_array(BEREICH_INHALT . $schluessel, inhaltsbereiche(), true)) {
        anmeldung_verlangen();
        weiterleiten('/admin/inhalte.php');
    }
    anmeldung_verlangen(bereich: BEREICH_INHALT . $schluessel);
    return inhaltsart($schluessel);
}

/** Alles, was das Design zum Veröffentlichen anbietet und der Benutzer sehen darf. */
function inhalte_uebersicht(): void
{
    $bereiche = inhaltsbereiche();
    anmeldung_verlangen(nur_admin: !$bereiche, bereich: $bereiche);
    admin_kopf('Inhalte');
    if (!$bereiche) {
        $problem = null;
        try {
            inhaltsarten();
        } catch (Throwable $fehler) {
            $problem = $fehler->getMessage();
        }
        ?>
<div class="leer">
    <?= symbol('inhalte') ?>
    <h2><?= $problem === null ? 'Diese Funktion ist nicht eingerichtet' : 'Diese Funktion ist falsch eingerichtet' ?></h2>
    <p><?= $problem === null ? 'Hier lassen sich zum Beispiel Neuigkeiten oder Dateien veröffentlichen. Das Design dieser Website bietet das bisher nicht an.' : e($problem) ?></p>
</div>
        <?php
        admin_fuss();
        return;
    }
    echo '<p>Das kannst du auf der Website veröffentlichen:</p><ul class="liste">';
    foreach (array_filter($bereiche, darf(...)) as $bereich):
        $schluessel = substr($bereich, strlen(BEREICH_INHALT));
        $art = inhaltsart($schluessel);
        $anzahl = array_count_values(array_column(eintraege_laden($schluessel), 'zustand'));
        $weitere = array_filter([
            ($anzahl['geplant'] ?? 0) ? $anzahl['geplant'] . ' geplant' : '',
            ($anzahl['entwurf'] ?? 0) === 0 ? '' : ($anzahl['entwurf'] === 1 ? '1 Entwurf' : $anzahl['entwurf'] . ' Entwürfe'),
        ]);
        $orte = ['Seite „' . seiten()[$art['seite']]['name'] . '“', ...array_column($art['stellen'], 'name')]; ?>
    <li><a class="zeile" href="/admin/inhalte.php?art=<?= e($schluessel) ?>">
        <span class="zeilensymbol"><?= symbol('inhalte') ?></span>
        <span class="haupt"><strong><?= e($art['name']) ?></strong><span class="hilfe"><?= e(implode(', ', $orte)) ?></span></span>
        <span class="neben"><strong><?= $anzahl['sichtbar'] ?? 0 ?> sichtbar</strong><?php if ($weitere): ?><span class="hilfe"><?= implode(', ', $weitere) ?></span><?php endif; ?></span>
        <?= symbol('weiter') ?>
    </a></li>
    <?php endforeach;
    echo '</ul>';
    admin_fuss();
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
