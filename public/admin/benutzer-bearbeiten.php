<?php
declare(strict_types=1);
require __DIR__ . '/../app/admin.php';
require __DIR__ . '/../app/benutzerverwaltung.php';
admin_starten();
$benutzer = anmeldung_verlangen(leitung: true);

$id = (int) (is_string($_GET['id'] ?? null) ? $_GET['id'] : 0);
$konto = abfrage('SELECT * FROM benutzer WHERE id = ?', [$id])->fetch();
if (!$konto || !darf_konto_aendern($konto)) {
    weiterleiten('/admin/benutzer.php');
}

$fehler = null;
$hier = '/admin/benutzer-bearbeiten.php?id=' . $id;
$wer = $konto['email'];
$art = kontoart($konto);
$rechte = $art === 'mitarbeiter' ? mitarbeiter_rechte($konto) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Eine andere Kontoart oder ein anderer Zugang erhöht die Sitzungsversion und meldet das Konto überall ab. Rechte gelten sofort.
    $aendern = fn (callable $arbeit) => fremdes_konto_aendern($benutzer, $id, $arbeit);
    switch (eingabe('aktion')) {
        case 'daten':
            [$name, $email] = [trim(eingabe('name')), strtolower(trim(eingabe('email')))];
            $neue_art = ist_admin() ? eingabe('art') : 'mitarbeiter';
            $neue_rechte = gewaehlte_bereiche(kundenfreigabe());
            $fehler = in_array($neue_art, erlaubte_kontoarten(), true)
                ? benutzerdaten_fehler($name, $email, $id) : 'Bitte die Art des Kontos auswählen.';
            if ($fehler === null) {
                $aendern(function () use ($name, $email, $konto, $neue_art, $art, $neue_rechte, $id): void {
                    abfrage(
                        'UPDATE benutzer SET name = ?, sitzungsversion = sitzungsversion + ?, rolle = ?, leitet_team = ?, rechte = ? WHERE id = ?',
                        [$name, (int) ($neue_art !== $art), ...konto_werte($neue_art, $neue_rechte), $id]
                    );
                    if ($email !== $konto['email']) {
                        email_eintragen($id, $email, false);
                    }
                });
                protokollieren('Benutzer geändert', ($wer === $email ? '' : $wer . ' → ') . $email . ', ' . konto_beschreibung($neue_art, $neue_rechte));
                hinweis_setzen('Die Änderungen sind gespeichert.' . match (true) {
                    $email === $wer => '',
                    $konto['passwort_hash'] === '' => ' Der bisherige Zugangslink gilt nicht mehr, erstelle unten einen neuen.',
                    mail_einstellungen() === null => '',
                    default => ' Die Person bestätigt die neue Adresse, wenn sie das Backend das nächste Mal öffnet.',
                });
                weiterleiten($hier);
            }
            [$konto['name'], $konto['email'], $rechte] = [$name, $email, $neue_rechte];
            $art = isset(KONTOARTEN[$neue_art]) ? $neue_art : $art;
            break;
        case 'link':
            // Erst die Berechtigung prüfen. Der Versand läuft danach, damit die Datenbank nicht so lange gesperrt ist.
            $aendern(fn () => null);
            $_SESSION['zugangslink'] = zugangslink_ausgeben($id, $konto['name'], $konto['email'], $konto['passwort_hash'] === '');
            protokollieren('Zugangslink erstellt', $wer);
            weiterleiten($hier);
        case 'zwei_faktor':
            $aendern(function () use ($id): void {
                abfrage('UPDATE benutzer SET totp_geheimnis = NULL, sitzungsversion = sitzungsversion + 1 WHERE id = ?', [$id]);
                abfrage('DELETE FROM notfallcodes WHERE benutzer_id = ?', [$id]);
            });
            protokollieren('Zwei-Faktor-Anmeldung zurückgesetzt', $wer);
            hinweis_setzen('Die Zwei-Faktor-Anmeldung ist zurückgesetzt.');
            weiterleiten($hier);
        case 'sperren':
        case 'entsperren':
            $aktiv = (int) (eingabe('aktion') === 'entsperren');
            $aendern(fn () => abfrage(
                'UPDATE benutzer SET aktiv = ?, sitzungsversion = sitzungsversion + 1 WHERE id = ?',
                [$aktiv, $id]
            ));
            protokollieren($aktiv ? 'Benutzer entsperrt' : 'Benutzer gesperrt', $wer);
            hinweis_setzen($aktiv ? 'Das Konto ist wieder freigegeben.' : 'Das Konto ist gesperrt und überall abgemeldet.');
            weiterleiten($hier);
        case 'loeschen':
            $aendern(fn () => abfrage('DELETE FROM benutzer WHERE id = ?', [$id]));
            protokollieren('Benutzer gelöscht', $wer);
            hinweis_setzen('Das Konto von ' . $konto['name'] . ' ist gelöscht.');
            weiterleiten('/admin/benutzer.php');
    }
}

admin_kopf($konto['name'], zurueck: ['/admin/benutzer.php', ist_admin() ? 'Zurück zu allen Benutzern' : 'Zurück zu den Mitarbeitern']);
fehlermeldung($fehler);
zugangslink_anzeigen();
?>
<form method="post" class="karte">
    <h2>Daten und Rechte</h2>
    <p>Status: <?= e(kontostatus($konto)) ?></p>
    <?= csrf_feld() ?>
    <input type="hidden" name="aktion" value="daten">
<?php
formularfeld('name', 'Name', $konto['name'], ['pflicht' => true, 'autocomplete' => 'off']);
formularfeld('email', 'E-Mail', $konto['email'], ['typ' => 'email', 'pflicht' => true, 'autocomplete' => 'off']);
kontoart_auswahl($art, $rechte);
?>
    <button class="knopf">Speichern</button>
</form>
<form method="post" class="karte">
    <h2>Zugang</h2>
    <?= csrf_feld() ?>
    <p>Passwort vergessen oder Einladung abgelaufen? Mit einem neuen Zugangslink legt die Person ein neues Passwort fest.<?= mail_einstellungen() ? ' Er wird ihr per E-Mail geschickt.' : '' ?></p>
    <p><button class="knopf zweitrangig" name="aktion" value="link">Zugangslink erstellen</button></p>
<?php if ($konto['totp_geheimnis'] !== null): ?>
    <p>Handy und Notfallcodes verloren? Setze die Zwei-Faktor-Anmeldung nur zurück, wenn du sicher bist, dass die Bitte wirklich von dieser Person kommt.</p>
    <p><button class="knopf zweitrangig" name="aktion" value="zwei_faktor">Zwei-Faktor-Anmeldung zurücksetzen</button></p>
<?php endif; ?>
<?php if ($konto['aktiv']): ?>
    <p>Eine Sperre meldet die Person sofort überall ab. Du kannst sie jederzeit aufheben.</p>
    <p><button class="knopf zweitrangig" name="aktion" value="sperren">Konto sperren</button></p>
<?php else: ?>
    <p>Dieses Konto ist gesperrt.</p>
    <p><button class="knopf zweitrangig" name="aktion" value="entsperren">Konto entsperren</button></p>
<?php endif; ?>
</form>
<details class="karte">
    <summary>Konto löschen</summary>
    <p>Das Konto von <?= e($konto['name']) ?> wird endgültig gelöscht. Einträge im Protokoll bleiben erhalten.</p>
    <form method="post">
        <?= csrf_feld() ?>
        <input type="hidden" name="aktion" value="loeschen">
        <button class="knopf gefahr">Endgültig löschen</button>
    </form>
</details>
<?php admin_fuss();
