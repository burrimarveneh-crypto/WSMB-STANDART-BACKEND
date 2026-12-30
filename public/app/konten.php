<?php
declare(strict_types=1);

/*
 * Konten, auf die Kunden zahlen, und Vorlagen für Rechnungen. Jedes Konto hat eigene Angaben: Name, Anschrift, Steuer und IBAN.
 * Welches gilt, steht am Vertrag oder in seiner Vorlage. Änderungen wirken ab der nächsten Rechnung, ausgestellte bleiben, wie sie sind.
 */

const KONTO_WIE_VORLAGE = 'Wie in der Vorlage';
const OHNE_VORLAGE = 'Ohne Vorlage';

function konto_felder(): array
{
    return [
        'Konto' => [
            'name' => ['Name des Kontos', 'text', 'pflicht' => true, 'max' => 60, 'hilfe' => 'Nur für dich, zum Beispiel „Geschäftskonto“. Daran erkennst du es bei Verträgen und Vorlagen.'],
            'iban' => ['IBAN', 'iban', 'pflicht' => true, 'max' => 42, 'hilfe' => 'Hierhin überweisen die Kunden.'],
        ],
        'Angaben auf der Rechnung' => [
            'inhaber' => ['Vollständiger Name', 'text', 'pflicht' => true, 'max' => 100, 'hilfe' => 'Wie im Handelsregister oder beim Finanzamt, zum Beispiel „Malerbetrieb Muster, Inh. Eva Muster“.'],
            'strasse' => ['Straße und Hausnummer', 'text', 'pflicht' => true, 'max' => 100],
            'plz' => ['Postleitzahl', 'text', 'pflicht' => true, 'muster' => ['/^\d{5}$/D', 'Bitte fünf Ziffern eingeben.']],
            'ort' => ['Ort', 'text', 'pflicht' => true, 'max' => 100],
            'telefon' => ['Telefon', 'telefon', 'hilfe' => 'Telefon und E-Mail sind Pflicht für E-Rechnungen an Firmen.'],
            'email' => ['E-Mail', 'email'],
        ],
        'Steuer' => [
            'umsatzsteuer' => ['Umsatzsteuer', 'auswahl', 'optionen' => [UMSATZSTEUER_NORMAL, UMSATZSTEUER_KLEIN], 'pflicht' => true, 'standard' => UMSATZSTEUER_NORMAL, 'hilfe' => 'Bist du unsicher, frage deinen Steuerberater.'],
            'steuernummer' => ['Steuernummer', 'text', 'max' => 30, 'hilfe' => 'Steuernummer oder Umsatzsteuer-ID muss auf der Rechnung stehen.'],
            'ustid' => ['Umsatzsteuer-ID', 'text', 'muster' => ['/^DE ?\d{9}$/D', 'Bitte in der Form DE123456789 eingeben.']],
        ],
    ];
}

/** Nummer => Konto */
function konten(): array
{
    return array_column(abfrage('SELECT * FROM konten ORDER BY name COLLATE NOCASE, id')->fetchAll(), null, 'id');
}

function konto_laden(int $id): ?array
{
    return abfrage('SELECT * FROM konten WHERE id = ?', [$id])->fetch() ?: null;
}

/** Was im Konto fehlt, bevor damit eine Rechnung entstehen darf. */
function konto_fehlt(array $konto): array
{
    return array_keys(array_filter([
        'Name' => $konto['inhaber'] === '',
        'Anschrift' => in_array('', [$konto['strasse'], $konto['plz'], $konto['ort']], true),
        'Steuernummer oder Umsatzsteuer-ID' => $konto['steuernummer'] === '' && $konto['ustid'] === '',
        'gültige IBAN' => !iban_gueltig($konto['iban']),
    ]));
}

function iban_text(string $iban): string
{
    return trim(chunk_split(strtoupper(str_replace(' ', '', $iban)), 4, ' '));
}

/** Nummer => Vorlage */
function rechnungsvorlagen(): array
{
    return array_column(abfrage('SELECT * FROM rechnungsvorlagen ORDER BY name COLLATE NOCASE, id')->fetchAll(), null, 'id');
}

function vertrag_vorlage(array $vertrag): ?array
{
    return ($vertrag['vorlage'] ?? null) ? rechnungsvorlagen()[$vertrag['vorlage']] ?? null : null;
}

/** Das Konto eines Vertrags: das eigene oder das seiner Vorlage. null, wenn noch keins gewählt ist. */
function vertrag_konto(array $vertrag): ?array
{
    $nummer = $vertrag['konto'] ?? vertrag_vorlage($vertrag)['konto'] ?? null;
    return $nummer ? konto_laden($nummer) : null;
}

/** Wo ein Konto noch gebraucht wird, in Worten. Leer: Es darf gelöscht werden. */
function konto_benutzt(int $id): array
{
    $vertraege = (int) abfrage('SELECT COUNT(*) FROM vertraege WHERE konto = ?', [$id])->fetchColumn();
    $vorlagen = (int) abfrage('SELECT COUNT(*) FROM rechnungsvorlagen WHERE konto = ?', [$id])->fetchColumn();
    return array_values(array_filter([
        $vertraege ? ($vertraege === 1 ? 'einem Vertrag' : $vertraege . ' Verträgen') : '',
        $vorlagen ? ($vorlagen === 1 ? 'einer Vorlage' : $vorlagen . ' Vorlagen') : '',
        stripe_verbunden($id) ? 'der Verbindung zu Stripe' : '',
    ]));
}

/** Löscht eine Vorlage. Verträge, die ihr Konto daraus hatten, behalten es. */
function rechnungsvorlage_loeschen(int $id): void
{
    transaktion(db(), function () use ($id): void {
        abfrage('UPDATE vertraege SET konto = COALESCE(konto, (SELECT konto FROM rechnungsvorlagen WHERE id = vertraege.vorlage)), vorlage = NULL WHERE vorlage = ?', [$id]);
        abfrage('DELETE FROM rechnungsvorlagen WHERE id = ?', [$id]);
    });
}

/** Inhalt einer erfundenen Rechnung, um eine Vorlage anzusehen. */
function rechnung_beispiel(array $vorlage): array
{
    $heute = date('Y-m-d');
    $vertrag = ['konto' => $vorlage['konto'], 'betrag' => 10000, 'rhythmus' => 'Monatlich', 'titel' => 'Beispielleistung', 'rechnung_text' => '', 'steuer' => '19', 'netto' => 1, 'steuergrund' => ''];
    return ['nummer' => 'MUSTER', 'datum' => $heute, 'faellig' => tage_weiter($heute, RECHNUNG_FRISTEN[$vorlage['frist']]), 'von' => $heute, 'bis' => tage_weiter(monate_weiter($heute, 1), -1), 'storno' => null, 'einzug' => null,
        'einleitung' => $vorlage['einleitung'], 'schluss' => $vorlage['schluss'], 'absender' => rechnung_absender(konto_laden($vorlage['konto'])),
        'empfaenger' => ['name' => 'Erika Beispiel', 'zusatz' => '', 'firma' => false, 'email' => '', 'nummer' => 1000, 'strasse' => 'Beispielweg 1', 'plz' => '12345', 'ort' => 'Beispielstadt']]
        + rechnung_berechnen($vertrag, 1, null);
}
