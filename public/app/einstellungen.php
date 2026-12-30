<?php
declare(strict_types=1);

/**
 * Alle Einstellungen der Website (nicht des Backends). Ein neues Feld braucht nur einen Eintrag hier.
 * Oberste Ebene ist die Adminseite (firmendaten.php usw.), darunter die Gruppen.
 * Die Feldtypen stehen in felder.php.
 */
function einstellungs_gruppen(): array
{
    return [
        'firmendaten' => [
            'Firma' => [
                'firmenname' => ['Firmenname', 'text', 'standard' => 'Neue Website', 'pflicht' => true],
                'slogan' => ['Slogan', 'text'],
                'inhaber' => ['Inhaber', 'text', 'hilfe' => 'Wird zum Beispiel im Impressum verwendet.'],
            ],
            'Kontakt' => [
                'email' => ['E-Mail', 'email'],
                'telefon' => ['Telefon', 'telefon'],
                'strasse' => ['Straße und Hausnummer', 'text'],
                'plz' => ['Postleitzahl', 'text'],
                'ort' => ['Ort', 'text'],
                'land' => ['Land', 'text'],
                'oeffnungszeiten' => ['Öffnungszeiten', 'mehrzeilig', 'hilfe' => 'Eine Zeile pro Eintrag, z. B. Mo–Fr 9–17 Uhr.'],
            ],
            'Social Media' => [
                'instagram' => ['Instagram', 'url'],
                'facebook' => ['Facebook', 'url'],
                'linkedin' => ['LinkedIn', 'url'],
            ],
        ],
        'rechtliches' => rechtliche_felder(),
        'suchmaschinen' => [
            'Google' => [
                'indexierbar' => ['Website für Google freigeben', 'schalter', 'standard' => '0',
                    'hilfe' => 'Erst einschalten, wenn die Website fertig ist. Auf einer Testadresse von Hostinger bleibt sie immer gesperrt.'],
                'seo_beschreibung' => ['Allgemeine Beschreibung', 'mehrzeilig', 'max' => 300,
                    'hilfe' => 'Für alle Seiten ohne eigene Beschreibung. Am besten höchstens 155 Zeichen.'],
                'seo_branche' => ['Branche', 'auswahl', 'optionen' => array_keys(BRANCHEN),
                    'hilfe' => 'Damit erhält Google die Firmendaten in lesbarer Form und kann die Firma besser einordnen.'],
            ],
            'Vorschau beim Teilen' => [
                'teilen_bild' => ['Bild beim Teilen', 'bild',
                    'hilfe' => 'Erscheint, wenn jemand die Website z. B. in WhatsApp oder Facebook teilt. Am besten 1200 × 630 Pixel, sonst wird es zugeschnitten.'],
            ],
            'Bestätigung bei Suchmaschinen' => [
                'google_bestaetigung' => ['Google Search Console', 'text', 'muster' => ['/^[\w-]{20,100}$/D', 'Bitte nur den Code eingeben, der im HTML-Tag bei content steht.'],
                    'hilfe' => 'Unter search.google.com/search-console die Bestätigung „HTML-Tag“ wählen und nur den Code bei content eintragen.'],
                'bing_bestaetigung' => ['Bing Webmaster Tools', 'text', 'muster' => ['/^[A-Fa-f0-9]{32}$/D', 'Bitte nur den Code mit 32 Zeichen eingeben.'],
                    'hilfe' => 'Nur nötig, wenn du auch Bing auswerten möchtest.'],
            ],
        ],
        // Eigene Seite unter Anfragen.
        'eingangsbestaetigung' => [
            'Eingangsbestätigung' => [
                'bestaetigung_an' => ['Besuchern automatisch antworten', 'schalter', 'standard' => '0',
                    'hilfe' => 'Wer ein Formular mit E-Mail-Adresse abschickt, bekommt diese Antwort. Höchstens eine am Tag je Adresse.'],
                'bestaetigung_betreff' => ['Betreff', 'text', 'pflicht' => true, 'max' => 150, 'standard' => 'Vielen Dank für Ihre Nachricht'],
                'bestaetigung_text' => ['Text', 'mehrzeilig', 'pflicht' => true,
                    'standard' => "Guten Tag,\n\nvielen Dank für Ihre Nachricht. Wir haben sie erhalten und melden uns so schnell wie möglich.",
                    'hilfe' => 'Firmenname, Telefon und E-Mail aus den Firmendaten stehen automatisch darunter.'],
            ],
        ],
        // Eigene Seite unter Websites.
        'websitemeldungen' => [
            'Per E-Mail' => [
                'websites_mail' => ['Meldungen an', 'email', 'hilfe' => 'Du bekommst eine E-Mail, wenn eine Website ausfällt oder wieder läuft, ihr Backend keine Angaben mehr liefert oder keine aktuelle Sicherung hat. Leer lassen, wenn du keine möchtest.'],
            ],
        ],
        // Eigene Seiten unter Kunden.
        'kundenbezeichnung' => [
            'Bezeichnung' => [
                'kunden_mehrzahl' => ['Mehrzahl', 'text', 'pflicht' => true, 'max' => 30, 'standard' => 'Kunden', 'hilfe' => 'So heißt der Menüpunkt, zum Beispiel Mitglieder, Mandanten oder Gäste.'],
                'kunden_einzahl' => ['Einzahl', 'text', 'pflicht' => true, 'max' => 30, 'standard' => 'Kunde', 'hilfe' => 'Zum Beispiel Mitglied, Mandant oder Gast.'],
            ],
        ],
        'vertragserinnerung' => [
            'Erinnerungen' => [
                'vertrag_vorlauf' => ['Wann erinnern?', 'auswahl', 'optionen' => array_keys(VERTRAG_VORLAUF), 'pflicht' => true, 'standard' => '30 Tage vorher',
                    'hilfe' => 'So lange vor einer Frist oder einem Vertragsende steht der Vertrag auf der Übersicht.'],
                'vertrag_mail' => ['Auch per E-Mail an', 'email', 'hilfe' => 'Leer lassen, wenn du keine E-Mails möchtest. Zu jedem Termin kommt eine.'],
            ],
        ],
        'rechnungseinstellungen' => [
            'Zahlungsfrist' => [
                'rechnung_frist' => ['Zu zahlen bis', 'auswahl', 'optionen' => array_keys(RECHNUNG_FRISTEN), 'pflicht' => true, 'standard' => '14 Tage', 'hilfe' => 'Gerechnet ab dem Datum der Rechnung. Gilt für Verträge ohne Vorlage.'],
            ],
            'Nummern' => [
                'rechnung_praefix' => ['Anfang der Nummer', 'text', 'max' => 10, 'standard' => 'RE-', 'muster' => ['/^[A-Za-z0-9-]*$/D', 'Bitte nur Buchstaben, Ziffern und Bindestriche.'], 'hilfe' => 'Danach folgen das Jahr und eine laufende Nummer, zum Beispiel RE-2027-0001. Alle Konten zählen gemeinsam weiter, so ist jede Nummer eindeutig.'],
                'rechnung_start' => ['Laufende Nummer beginnt bei', 'text', 'standard' => '1', 'pflicht' => true, 'muster' => ['/^[1-9]\d{0,5}$/D', 'Bitte eine Zahl eingeben.'], 'hilfe' => 'Hast du in diesem Jahr schon Rechnungen geschrieben, trage die nächste freie Nummer ein. Im nächsten Jahr beginnt die Zählung von selbst bei 1.'],
            ],
        ],
        'kundenbereich-einstellungen' => [
            'Kundenbereich' => [
                'kundenbereich_an' => ['Kundenbereich auf der Website einschalten', 'schalter', 'standard' => '0',
                    'hilfe' => 'Wer einen Zugang hat, sieht dort alle Verträge aus seiner Akte und kann sie kündigen. Anmelden kann sich nur, wen du eingeladen hast.'],
                'kundenbereich_mail' => ['Kündigungen und Nachrichten melden an', 'email', 'hilfe' => 'Leer lassen, wenn sie dorthin gehen sollen, wo auch die Anfragen ankommen.'],
            ],
            'Was es dort außer Verträgen gibt' => [
                'kundenbereich_rechnungen' => ['Rechnungen', 'schalter', 'standard' => '1', 'hilfe' => 'Eigene Rechnungen ansehen und herunterladen.'],
                'kundenbereich_termine' => ['Termine', 'schalter', 'standard' => '1', 'hilfe' => 'Eigene Termine ansehen, absagen und um einen anderen Zeitpunkt bitten.'],
                'kundenbereich_dateien' => ['Dateien', 'schalter', 'standard' => '1', 'hilfe' => 'Nur Dateien, die du in der Akte freigibst.'],
                'kundenbereich_nachrichten' => ['Nachrichten', 'schalter', 'standard' => '1', 'hilfe' => 'Schreiben und Dateien mitschicken. Du antwortest in der Akte.'],
                'kundenbereich_daten' => ['Kontaktdaten', 'schalter', 'standard' => '1', 'hilfe' => 'Änderungen vorschlagen. Sie gelten erst, wenn du sie übernimmst.'],
            ],
        ],
        // Eigene Seite unter Termine.
        'termineinstellungen' => [
            'E-Mails' => [
                'termin_mail' => ['Neue Terminanfragen melden an', 'email', 'hilfe' => 'Leer lassen, wenn sie dorthin gehen sollen, wo auch die anderen Anfragen ankommen.'],
                'termin_erinnerung' => ['Am Tag vorher an den Termin erinnern', 'schalter', 'standard' => '1',
                    'hilfe' => 'Den Anstoß gibt der erste Besuch der Website am Tag. Kommt niemand, geht keine Erinnerung raus.'],
                'termin_zusatz' => ['Zusatz in der Bestätigung', 'mehrzeilig', 'max' => 1000, 'hilfe' => 'Zum Beispiel, was man mitbringen soll oder wo man parken kann.'],
            ],
            'Datenschutz' => [
                'termin_frist' => ['Vergangene Termine löschen', 'auswahl', 'optionen' => array_keys(TERMIN_FRISTEN), 'pflicht' => true, 'standard' => 'Nach 12 Monaten',
                    'hilfe' => 'Gilt auch für Termine, die in einer Akte stehen.'],
            ],
        ],
        // Eigene Seite unter System, nur für Administratoren.
        'wartung' => [
            'Wartungsmodus' => [
                'wartung_an' => ['Wartungsmodus einschalten', 'schalter', 'standard' => '0',
                    'hilfe' => 'Besucher sehen dann nur den Hinweis. Wer im Backend angemeldet ist, sieht die Website weiterhin.'],
                'wartung_text' => ['Text für Besucher', 'mehrzeilig', 'pflicht' => true, 'max' => 1000,
                    'standard' => 'Unsere Website wird gerade überarbeitet. Bitte schauen Sie bald wieder vorbei.'],
            ],
        ],
        'design' => [
            'Logo' => [
                'logo' => ['Logo auf der Website', 'bild', 'hilfe' => 'Am besten ein PNG mit durchsichtigem Hintergrund.'],
            ],
            'Browser-Tab' => [
                'symbol' => ['Symbol im Browser-Tab', 'bild',
                    'hilfe' => 'Das kleine Bild neben dem Seitentitel. Am besten quadratisch, mindestens 192 × 192 Pixel und ohne kleine Schrift.'],
            ],
        ],
    ];
}

function einstellungs_felder(): array
{
    return array_merge(...array_map(
        fn (array $gruppen): array => array_merge(...array_values($gruppen)),
        array_values(einstellungs_gruppen())
    ));
}

function einstellung(string $schluessel): string
{
    return alle_einstellungen()[$schluessel]
        ?? throw new InvalidArgumentException('Unbekannte Einstellung: ' . $schluessel);
}

function alle_einstellungen(bool $neu_laden = false): array
{
    static $werte = null;
    if ($werte === null || $neu_laden) {
        $felder = einstellungs_felder();
        $gespeichert = abfrage('SELECT schluessel, wert FROM einstellungen')->fetchAll(PDO::FETCH_KEY_PAIR);
        $werte = array_intersect_key($gespeichert, $felder)
            + array_map(fn (array $feld): string => $feld['standard'] ?? '', $felder);
    }
    return $werte;
}

/** true, sobald der Einrichtungsassistent einmal abgeschlossen wurde. */
function ist_eingerichtet(): bool
{
    return (bool) abfrage("SELECT 1 FROM einstellungen WHERE schluessel = 'firmenname'")->fetchColumn();
}

function einstellungen_speichern(array $werte): void
{
    transaktion(db(), function () use ($werte): void {
        foreach (array_intersect_key($werte, einstellungs_felder()) as $schluessel => $wert) {
            abfrage(
                'INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?)
                 ON CONFLICT (schluessel) DO UPDATE SET wert = excluded.wert',
                [$schluessel, $wert]
            );
        }
    });
    alle_einstellungen(true);
}
