<?php
declare(strict_types=1);

/* Eine Rechnung als PDF und als E-Rechnung (XRechnung 3.0). Beides entsteht nur aus dem festgehaltenen 'inhalt' einer Rechnung. */

function menge_text(int $menge): string
{
    return number_format($menge, 0, ',', '.');
}

function rechnung_pdf(array $r): string
{
    // Nur hier gebraucht, deshalb nicht bei jedem Aufruf geladen.
    require_once __DIR__ . '/pdf.php';
    require_once __DIR__ . '/qr.php';
    require_once __DIR__ . '/analyse.php';
    $titel = ($r['storno'] ? 'Stornorechnung ' : 'Rechnung ') . $r['nummer'];
    $pdf = new Pdf($titel);
    [$links, $rechts, $leise, $linie] = [57, Pdf::BREITE - 57, '#5b6478', '#d5dae5'];
    $rechtsbuendig = fn (float $x, float $y, string $text, float $groesse = 10, bool $fett = false) => $pdf->text($x - $pdf->textbreite($text, $groesse, $fett), $y, $text, $groesse, $fett);
    [$von, $an] = [$r['absender'], $r['empfaenger']];

    if ($logo = analyse_logo()) {
        [$jpeg, $b, $h] = $logo;
        $faktor = min(170 / $b, 55 / $h);
        $pdf->bild($jpeg, $rechts - $b * $faktor, 45, $b * $faktor, $h * $faktor);
    }
    // Anschriftfeld so, dass es in einen Fensterumschlag passt.
    $pdf->text($links, 133, $pdf->kuerzen($von['name'] . ' · ' . $von['strasse'] . ' · ' . $von['plz'] . ' ' . $von['ort'], 240, 7.5), 7.5, false, $leise);
    $y = 152;
    foreach (array_filter([$an['name'], $an['zusatz'], $an['strasse'], $an['plz'] . ' ' . $an['ort']]) as $zeile) {
        foreach ($pdf->umbrechen($zeile, 240, 10.5) as $teil) {
            $pdf->text($links, $y, $teil, 10.5);
            $y += 14;
        }
    }
    $y = 152;
    $angaben = ['Nummer' => $r['nummer'], 'Datum' => tag_text($r['datum']), 'Kundennummer' => (string) $an['nummer'],
        $r['von'] === $r['bis'] ? 'Leistungsdatum' : 'Leistungszeitraum' => $r['von'] === $r['bis'] ? tag_text($r['von']) : tag_text($r['von']) . ' – ' . tag_text($r['bis'])];
    foreach ($angaben as $name => $wert) {
        $pdf->text(340, $y, $name, 9, false, $leise);
        $rechtsbuendig($rechts, $y, $wert, 9.5);
        $y += 15;
    }

    $y = 262;
    foreach ($pdf->umbrechen($titel, $rechts - $links, 17, true) as $zeile) {
        $pdf->text($links, $y, $zeile, 17, true);
        $y += 21;
    }
    if ($r['storno']) {
        $pdf->text($links, $y + 3, 'Diese Rechnung hebt die Rechnung ' . $r['storno']['nummer'] . ' vom ' . tag_text($r['storno']['datum']) . ' vollständig auf.');
        $y += 18;
    }

    // Nur mit sehr langen Texten braucht eine Rechnung eine zweite Seite.
    $platz = function (float $hoehe) use (&$y, $pdf): void {
        if ($y + $hoehe > Pdf::HOEHE - 90) {
            $pdf->neueSeite();
            $y = 60;
        }
    };
    $absatz = function (string $text) use (&$y, $pdf, $platz, $links, $rechts): void {
        foreach ($text === '' ? [] : explode("\n", $text) as $teil) {
            foreach ($pdf->umbrechen($teil, $rechts - $links, 10) ?: [''] as $zeile) {
                $platz(14);
                $pdf->text($links, $y, $zeile);
                $y += 14;
            }
        }
    };
    if (!$r['storno'] && ($r['einleitung'] ?? '') !== '') {
        $y += 4;
        $absatz($r['einleitung']);
    }

    $y += 12;
    $pdf->rechteck($links, $y, $rechts - $links, 22, '#eef1f7');
    $art = $r['satz'] === 0 ? '' : ($r['nettopreise'] ? ' netto' : ' brutto');
    $pdf->text($links + 8, $y + 14.5, 'Leistung', 9, true);
    $rechtsbuendig(375, $y + 14.5, 'Menge', 9, true);
    $rechtsbuendig(458, $y + 14.5, 'Preis' . $art, 9, true);
    $rechtsbuendig($rechts - 8, $y + 14.5, 'Summe' . $art, 9, true);
    $y += 38;
    foreach ($r['positionen'] as $position) {
        $zeilen = $pdf->umbrechen($position['text'], 245, 10);
        $rechtsbuendig(375, $y, $position['einheit'] === 'pauschal' && abs($position['menge']) === 1 ? ($position['menge'] < 0 ? '-1' : '1') : menge_text($position['menge']) . ' ' . $position['einheit']);
        $rechtsbuendig(458, $y, betrag_text($position['einzel']) . ' €');
        $rechtsbuendig($rechts - 8, $y, betrag_text($position['summe']) . ' €');
        foreach ($zeilen as $zeile) {
            $pdf->text($links + 8, $y, $zeile);
            $y += 13.5;
        }
        $y += 4;
        $pdf->rechteck($links, $y - 6, $rechts - $links, .6, $linie);
        $y += 12;
    }

    $y += 4;
    $platz(70);
    if ($r['satz'] > 0) {
        foreach (['Nettobetrag' => $r['netto'], 'Umsatzsteuer ' . $r['satz'] . ' %' => $r['steuer']] as $name => $wert) {
            $pdf->text(340, $y, $name, 10, false, $leise);
            $rechtsbuendig($rechts - 8, $y, betrag_text($wert) . ' €');
            $y += 16;
        }
    }
    $pdf->text(340, $y + 3, 'Gesamtbetrag', 11.5, true);
    $rechtsbuendig($rechts - 8, $y + 3, betrag_text($r['brutto']) . ' €', 11.5, true);
    $y += 32;
    foreach ($r['grund'] === '' ? [] : $pdf->umbrechen($r['grund'], $rechts - $links, 10) as $zeile) {
        $pdf->text($links, $y, $zeile);
        $y += 14;
    }

    $platz(100);
    if (!$r['storno'] && ($r['einzug'] ?? null)) {
        foreach ($pdf->umbrechen('Sie müssen nichts überweisen: Wir buchen den Gesamtbetrag am ' . tag_text($r['faellig']) . ' ab (' . $r['einzug'] . ').', $rechts - $links, 10) as $zeile) {
            $pdf->text($links, $y + 18, $zeile);
            $y += 15;
        }
    } elseif (!$r['storno']) {
        $y += 10;
        $qr = qr_matrix(implode("\n", ['BCD', '002', '1', 'SCT', '', mb_substr($von['name'], 0, 70), $von['iban'], sprintf('EUR%.2F', $r['brutto'] / 100), '', '', $r['nummer']]));
        foreach (['Bitte überweisen Sie den Gesamtbetrag bis zum ' . tag_text($r['faellig']) . '.' => false, 'Empfänger: ' . $von['name'] => false,
            'IBAN: ' . iban_text($von['iban']) => false, 'Verwendungszweck: ' . $r['nummer'] => true] as $text => $fett) {
            foreach ($pdf->umbrechen($text, 340, 10, $fett) as $zeile) {
                $pdf->text($links, $y + 8, $zeile, 10, $fett);
                $y += 15;
            }
        }
        if ($qr) {
            $punkt = 84 / count($qr);
            $oben = $y - 62;
            foreach ($qr as $zeile => $spalten) {
                foreach ($spalten as $spalte => $dunkel) {
                    if ($dunkel) {
                        // Etwas breiter, damit zwischen den Punkten keine hellen Linien entstehen.
                        $pdf->rechteck($rechts - 92 + $spalte * $punkt, $oben + $zeile * $punkt, $punkt + .15, $punkt + .15, '#000000');
                    }
                }
            }
            $pdf->text($rechts - 92, $oben + 96, 'Mit der Banking-App scannen', 6.5, false, $leise);
        }
    }
    if (!$r['storno'] && ($r['schluss'] ?? '') !== '') {
        $y += 34;
        $absatz($r['schluss']);
    }

    $fuss = array_filter([$von['name'] . ', ' . $von['strasse'] . ', ' . $von['plz'] . ' ' . $von['ort'],
        implode(' · ', array_filter([$von['telefon'] === '' ? '' : 'Telefon: ' . $von['telefon'], $von['email'] === '' ? '' : 'E-Mail: ' . $von['email']])),
        implode(' · ', array_filter([$von['steuernummer'] === '' ? '' : 'Steuernummer: ' . $von['steuernummer'], $von['ustid'] === '' ? '' : 'USt-IdNr.: ' . $von['ustid']]))]);
    $pdf->rechteck($links, Pdf::HOEHE - 78, $rechts - $links, .6, $linie);
    foreach (array_values($fuss) as $i => $zeile) {
        $pdf->text($links, Pdf::HOEHE - 62 + $i * 12, $pdf->kuerzen($zeile, $rechts - $links, 8), 8, false, $leise);
    }
    return $pdf->ausgeben();
}

/** Was für eine E-Rechnung an eine Firma noch fehlt. */
function erechnung_fehlt(array $von, array $an): array
{
    return array_keys(array_filter([
        'Telefon im Konto' => strlen((string) preg_replace('/\D/', '', $von['telefon'])) < 3,
        'E-Mail im Konto' => $von['email'] === '',
        'E-Mail in der Akte' => $an['email'] === '',
    ]));
}

/** E-Rechnung nach EN 16931 als XRechnung (UBL). Nur für Firmen, sonst oder wenn Angaben fehlen ''. */
function rechnung_xml(array $r): string
{
    [$von, $an] = [$r['absender'], $r['empfaenger']];
    if (!$an['firma'] || erechnung_fehlt($von, $an)) {
        return '';
    }
    $x = fn (string $text): string => htmlspecialchars((string) preg_replace('/[^\P{C}\n]/u', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $geld = fn (string $feld, int $cent): string => "<cbc:$feld currencyID=\"EUR\">" . sprintf('%.2F', $cent / 100) . "</cbc:$feld>";
    $steuerart = '<cbc:ID>' . ($r['satz'] > 0 ? 'S' : 'E') . '</cbc:ID><cbc:Percent>' . $r['satz'] . '</cbc:Percent>';
    $schema = '<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>';
    $anschrift = fn (array $a): string => '<cac:PostalAddress><cbc:StreetName>' . $x($a['strasse']) . '</cbc:StreetName><cbc:CityName>' . $x($a['ort']) . '</cbc:CityName><cbc:PostalZone>' . $x($a['plz'])
        . '</cbc:PostalZone><cac:Country><cbc:IdentificationCode>DE</cbc:IdentificationCode></cac:Country></cac:PostalAddress>';
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">' . "\n"
        . '<cbc:CustomizationID>urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0</cbc:CustomizationID><cbc:ProfileID>urn:fdc:peppol.eu:2017:poacc:billing:01:1.0</cbc:ProfileID>' . "\n"
        . '<cbc:ID>' . $x($r['nummer']) . '</cbc:ID><cbc:IssueDate>' . $r['datum'] . '</cbc:IssueDate>' . ($r['storno'] ? '' : '<cbc:DueDate>' . $r['faellig'] . '</cbc:DueDate>')
        . '<cbc:InvoiceTypeCode>' . ($r['storno'] ? '384' : '380') . '</cbc:InvoiceTypeCode>' . ($r['storno'] || ($notiz = trim(($r['einleitung'] ?? '') . "\n" . ($r['schluss'] ?? ''))) === '' ? '' : '<cbc:Note>' . $x($notiz) . '</cbc:Note>') . '<cbc:DocumentCurrencyCode>EUR</cbc:DocumentCurrencyCode><cbc:BuyerReference>' . $an['nummer'] . "</cbc:BuyerReference>\n"
        . '<cac:InvoicePeriod><cbc:StartDate>' . $r['von'] . '</cbc:StartDate><cbc:EndDate>' . $r['bis'] . "</cbc:EndDate></cac:InvoicePeriod>\n"
        . ($r['storno'] ? '<cac:BillingReference><cac:InvoiceDocumentReference><cbc:ID>' . $x($r['storno']['nummer']) . '</cbc:ID><cbc:IssueDate>' . $r['storno']['datum'] . "</cbc:IssueDate></cac:InvoiceDocumentReference></cac:BillingReference>\n" : '')
        . '<cac:AccountingSupplierParty><cac:Party><cbc:EndpointID schemeID="EM">' . $x($von['email']) . '</cbc:EndpointID>'
        // Ohne USt-IdNr. verlangt die Norm eine andere Kennung des Verkäufers.
        . ($von['ustid'] === '' ? '<cac:PartyIdentification><cbc:ID>' . $x($von['steuernummer']) . '</cbc:ID></cac:PartyIdentification>' : '')
        . $anschrift($von)
        . ($von['ustid'] === '' ? '' : '<cac:PartyTaxScheme><cbc:CompanyID>' . $x($von['ustid']) . '</cbc:CompanyID>' . $schema . '</cac:PartyTaxScheme>')
        . ($von['steuernummer'] === '' ? '' : '<cac:PartyTaxScheme><cbc:CompanyID>' . $x($von['steuernummer']) . '</cbc:CompanyID><cac:TaxScheme><cbc:ID>FC</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>')
        . '<cac:PartyLegalEntity><cbc:RegistrationName>' . $x($von['name']) . '</cbc:RegistrationName></cac:PartyLegalEntity><cac:Contact><cbc:Name>' . $x($von['name']) . '</cbc:Name><cbc:Telephone>' . $x($von['telefon'])
        . '</cbc:Telephone><cbc:ElectronicMail>' . $x($von['email']) . "</cbc:ElectronicMail></cac:Contact></cac:Party></cac:AccountingSupplierParty>\n"
        . '<cac:AccountingCustomerParty><cac:Party><cbc:EndpointID schemeID="EM">' . $x($an['email']) . '</cbc:EndpointID>' . $anschrift($an)
        . '<cac:PartyLegalEntity><cbc:RegistrationName>' . $x($an['name']) . "</cbc:RegistrationName></cac:PartyLegalEntity></cac:Party></cac:AccountingCustomerParty>\n"
        . (($r['einzug'] ?? null) ? '<cac:PaymentMeans><cbc:PaymentMeansCode name="Online-Zahlungsdienst">68</cbc:PaymentMeansCode><cbc:PaymentID>' . $x($r['nummer']) . '</cbc:PaymentID></cac:PaymentMeans><cac:PaymentTerms><cbc:Note>Wird am '
            . tag_text($r['faellig']) . ' abgebucht</cbc:Note></cac:PaymentTerms>' . "\n"
        : '<cac:PaymentMeans><cbc:PaymentMeansCode>58</cbc:PaymentMeansCode><cbc:PaymentID>' . $x($r['nummer']) . '</cbc:PaymentID><cac:PayeeFinancialAccount><cbc:ID>' . $von['iban'] . '</cbc:ID><cbc:Name>' . $x($von['name']) . "</cbc:Name></cac:PayeeFinancialAccount></cac:PaymentMeans>\n")
        . '<cac:TaxTotal>' . $geld('TaxAmount', $r['steuer']) . '<cac:TaxSubtotal>' . $geld('TaxableAmount', $r['netto']) . $geld('TaxAmount', $r['steuer']) . '<cac:TaxCategory>' . $steuerart
        . ($r['satz'] > 0 ? '' : '<cbc:TaxExemptionReason>' . $x($r['grund']) . '</cbc:TaxExemptionReason>') . $schema . "</cac:TaxCategory></cac:TaxSubtotal></cac:TaxTotal>\n"
        . '<cac:LegalMonetaryTotal>' . $geld('LineExtensionAmount', $r['netto']) . $geld('TaxExclusiveAmount', $r['netto']) . $geld('TaxInclusiveAmount', $r['brutto']) . $geld('PayableAmount', $r['brutto']) . "</cac:LegalMonetaryTotal>\n";
    // Die E-Rechnung kennt nur Nettopreise. Der Rest einer Rundung landet in der letzten Position.
    $rest = $r['netto'];
    foreach ($r['positionen'] as $i => $p) {
        $netto = match (true) {
            $i === array_key_last($r['positionen']) => $rest,
            $r['nettopreise'] => $p['summe'],
            default => (int) round($p['summe'] * 100 / (100 + $r['satz'])),
        };
        $rest -= $netto;
        $xml .= '<cac:InvoiceLine><cbc:ID>' . ($i + 1) . '</cbc:ID><cbc:InvoicedQuantity unitCode="' . $p['code'] . '">' . $p['menge'] . '</cbc:InvoicedQuantity>' . $geld('LineExtensionAmount', $netto)
            . '<cac:Item><cbc:Name>' . $x($p['text']) . '</cbc:Name><cac:ClassifiedTaxCategory>' . $steuerart . $schema . '</cac:ClassifiedTaxCategory></cac:Item><cac:Price><cbc:PriceAmount currencyID="EUR">'
            . rtrim(rtrim(sprintf('%.8F', $netto / 100 / $p['menge']), '0'), '.') . "</cbc:PriceAmount></cac:Price></cac:InvoiceLine>\n";
    }
    return $xml . "</Invoice>\n";
}

/** Schickt eine Rechnung zum Browser. $art 'xml' für die E-Rechnung, sonst das PDF. Vorher prüfen, ob sie der Empfänger sehen darf. */
function rechnung_senden(array $rechnung, string $art): never
{
    $xml = $art === 'xml' && $rechnung['xml'] !== '';
    $datei = $xml ? $rechnung['xml'] : rechnung_pdf($rechnung['inhalt']);
    header('Content-Type: application/' . ($xml ? 'xml' : 'pdf'));
    header('Content-Disposition: ' . ($xml ? 'attachment' : 'inline') . '; filename="' . rechnung_dateiname($rechnung, $xml ? 'xml' : 'pdf') . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Content-Length: ' . strlen($datei));
    echo $datei;
    exit;
}
