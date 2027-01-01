<?php
declare(strict_types=1);

/*
 * Liest eingegangene E-Rechnungen nach EN 16931: XRechnung und Peppol (UBL), Factur-X und ZUGFeRD (CII), als XML oder in einem PDF.
 * Die Datei kommt von Fremden: Verweise nach außen und eigene Definitionen (DOCTYPE) werden nicht angenommen.
 */

const ERECHNUNG_MAX = 10 * 1024 * 1024;

/**
 * Gibt null zurück, wenn es keine lesbare E-Rechnung ist, sonst: name, anschrift, ustid, iban, nummer, datum, faellig, gutschrift,
 * brutto (Cent), waehrung, an (Name des Empfängers) und steuern [[Kategorie, Satz in Hundertstel Prozent, Netto, Steuer], …].
 */
function erechnung_lesen(string $pfad, string $endung): ?array
{
    if (!in_array($endung, ['xml', 'pdf'], true) || filesize($pfad) > ($endung === 'xml' ? ERECHNUNG_MAX : 3 * ERECHNUNG_MAX) || !extension_loaded('dom')) {
        return null;
    }
    $inhalt = (string) file_get_contents($pfad);
    if ($endung === 'xml') {
        return erechnung_auswerten($inhalt);
    }
    // Im PDF steckt die Rechnung als angehängte Datei, meistens gepackt.
    $stelle = 0;
    for ($i = 0; $i < 3000 && ($anfang = strpos($inhalt, 'stream', $stelle)) !== false; $i++) {
        $anfang += 6;
        $ende = strpos($inhalt, 'endstream', $anfang);
        if ($ende === false) {
            break;
        }
        $stelle = $ende + 9;
        $teil = ltrim(substr($inhalt, $anfang, $ende - $anfang), "\r\n");
        // Nur gepackte Teile auspacken, die mit „<“ beginnen könnten: Erst ein kleines Stück ansehen.
        if (str_starts_with($teil, "\x78") && function_exists('inflate_init')) {
            $packer = inflate_init(ZLIB_ENCODING_DEFLATE);
            $stueck = (string) @inflate_add($packer, substr($teil, 0, 512), ZLIB_SYNC_FLUSH);
            if (!preg_match('/^(\xEF\xBB\xBF)?\s*</', $stueck)) {
                continue;
            }
            $teil = (string) @gzuncompress($teil, ERECHNUNG_MAX);
        }
        if (str_contains(substr($teil, 0, 2000), 'CrossIndustryInvoice') && ($daten = erechnung_auswerten(rtrim($teil))) !== null) {
            return $daten;
        }
    }
    return null;
}

/** Lädt XML von Fremden. null: nicht lesbar oder mit eigenen Definitionen. */
function fremdes_xml(string $xml): ?DOMDocument
{
    // UTF-16 und Ähnliches könnte einen DOCTYPE verstecken.
    if ($xml === '' || str_contains($xml, "\0") || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false
        || (preg_match('/^\s*(?:\xEF\xBB\xBF)?<\?xml[^>]*encoding\s*=\s*["\']([^"\']+)/i', $xml, $teile) && !in_array(strtolower($teile[1]), ['utf-8', 'us-ascii', 'iso-8859-1', 'iso-8859-15', 'windows-1252'], true))) {
        return null;
    }
    $frueher = libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $klappt = $dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($frueher);
    return $klappt && $dom->doctype === null ? $dom : null;
}

function erechnung_auswerten(string $xml): ?array
{
    if (!($dom = fremdes_xml($xml))) {
        return null;
    }
    $xpath = new DOMXPath($dom);
    // Ohne Rücksicht auf die Kürzel der Namensräume: „Party/PostalAddress/CityName“.
    $weg = fn (string $pfad): string => implode('/', array_map(fn (string $teil): string => $teil === '.' || $teil === '' ? $teil
        : (preg_match('/^(\w+)(\[.*\])?$/D', $teil, $t) ? '*[local-name()="' . $t[1] . '"]' . ($t[2] ?? '') : $teil), explode('/', $pfad)));
    $text = function (string $pfad, ?DOMNode $in = null) use ($xpath, $weg, $dom): string {
        $gefunden = $xpath->query($weg($pfad), $in ?? $dom->documentElement);
        return $gefunden && $gefunden->length ? mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $gefunden->item(0)->textContent)), 0, 200) : '';
    };
    $alle = fn (string $pfad): array => iterator_to_array($xpath->query($weg($pfad), $dom->documentElement) ?: [], false);
    $tag = function (string $wert): string {
        $wert = preg_match('/^(\d{4})(\d\d)(\d\d)$/D', $wert, $t) ? "$t[1]-$t[2]-$t[3]" : substr($wert, 0, 10);
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $wert, $t) && checkdate((int) $t[2], (int) $t[3], (int) $t[1]) ? $wert : '';
    };
    // Mehr als zwei Stellen kommen bei Summen nicht vor. Alles andere gilt als unlesbar.
    $cent = fn (string $wert): ?int => preg_match('/^(-?)(\d{1,9})(?:\.(\d{1,2})0*)?$/D', $wert, $t) ? ($t[1] === '-' ? -1 : 1) * ((int) $t[2] * 100 + (int) str_pad($t[3] ?? '', 2, '0')) : null;
    $satz = fn (string $wert): int => (int) round((float) $wert * 100);

    $art = $dom->documentElement->localName;
    if ($art === 'Invoice' || $art === 'CreditNote') {
        $von = $alle('AccountingSupplierParty/Party')[0] ?? null;
        if (!$von) {
            return null;
        }
        $ustid = '';
        foreach ($alle('AccountingSupplierParty/Party/PartyTaxScheme') as $kennung) {
            $ustid = $text('TaxScheme/ID', $kennung) === 'VAT' ? $text('CompanyID', $kennung) : $ustid;
        }
        $daten = ['name' => $text('PartyLegalEntity/RegistrationName', $von) ?: $text('PartyName/Name', $von), 'ustid' => $ustid, 'iban' => $text('PaymentMeans/PayeeFinancialAccount/ID'),
            'anschrift' => [$text('PostalAddress/StreetName', $von), trim($text('PostalAddress/PostalZone', $von) . ' ' . $text('PostalAddress/CityName', $von)), $text('PostalAddress/Country/IdentificationCode', $von)],
            'an' => $text('AccountingCustomerParty/Party/PartyLegalEntity/RegistrationName') ?: $text('AccountingCustomerParty/Party/PartyName/Name'), 'nummer' => $text('ID'), 'datum' => $tag($text('IssueDate')), 'faellig' => $tag($text('DueDate') ?: $text('PaymentMeans/PaymentDueDate')),
            'gutschrift' => $art === 'CreditNote' || $text('InvoiceTypeCode') === '381', 'waehrung' => $text('DocumentCurrencyCode'), 'brutto' => $cent($text('LegalMonetaryTotal/TaxInclusiveAmount'))];
        $steuern = array_map(fn (DOMNode $teil): array => [$text('TaxCategory/ID', $teil), $satz($text('TaxCategory/Percent', $teil)), $cent($text('TaxableAmount', $teil)), $cent($text('TaxAmount', $teil))], $alle('TaxTotal/TaxSubtotal'));
    } elseif ($art === 'CrossIndustryInvoice') {
        $kopf = 'SupplyChainTradeTransaction/ApplicableHeaderTradeAgreement/SellerTradeParty';
        $zahlung = 'SupplyChainTradeTransaction/ApplicableHeaderTradeSettlement';
        $von = $alle($kopf)[0] ?? null;
        if (!$von) {
            return null;
        }
        $daten = ['name' => $text('Name', $von), 'ustid' => $text('SpecifiedTaxRegistration/ID[@schemeID="VA"]', $von), 'iban' => $text($zahlung . '/SpecifiedTradeSettlementPaymentMeans/PayeePartyCreditorFinancialAccount/IBANID'),
            'anschrift' => [$text('PostalTradeAddress/LineOne', $von), trim($text('PostalTradeAddress/PostcodeCode', $von) . ' ' . $text('PostalTradeAddress/CityName', $von)), $text('PostalTradeAddress/CountryID', $von)],
            'an' => $text('SupplyChainTradeTransaction/ApplicableHeaderTradeAgreement/BuyerTradeParty/Name'), 'nummer' => $text('ExchangedDocument/ID'), 'datum' => $tag($text('ExchangedDocument/IssueDateTime/DateTimeString')), 'faellig' => $tag($text($zahlung . '/SpecifiedTradePaymentTerms/DueDateDateTime/DateTimeString')),
            'gutschrift' => $text('ExchangedDocument/TypeCode') === '381', 'waehrung' => $text($zahlung . '/InvoiceCurrencyCode'), 'brutto' => $cent($text($zahlung . '/SpecifiedTradeSettlementHeaderMonetarySummation/GrandTotalAmount'))];
        $steuern = array_map(fn (DOMNode $teil): array => [$text('CategoryCode', $teil), $satz($text('RateApplicablePercent', $teil)), $cent($text('BasisAmount', $teil)), $cent($text('CalculatedAmount', $teil))], $alle($zahlung . '/ApplicableTradeTax'));
    } else {
        return null;
    }
    if ($daten['nummer'] === '' || $daten['brutto'] === null || abs($daten['brutto']) > BUCHUNG_MAX_CENT) {
        return null;
    }
    // Manche schreiben eine Gutschrift als Rechnung mit negativen Beträgen.
    $minus = $daten['brutto'] < 0;
    $steuern = array_filter($steuern, fn (array $teil): bool => $teil[2] !== null && $teil[3] !== null && $teil[1] >= 0 && $teil[1] <= 10000);
    return ['anschrift' => implode(', ', array_filter($daten['anschrift'], fn (string $teil): bool => $teil !== '' && $teil !== 'DE')), 'gutschrift' => $daten['gutschrift'] !== $minus, 'brutto' => abs($daten['brutto']),
        'ustid' => strtoupper(str_replace(' ', '', $daten['ustid'])), 'iban' => iban_gueltig($daten['iban']) ? strtoupper(str_replace(' ', '', $daten['iban'])) : '',
        'steuern' => array_map(fn (array $teil): array => [$teil[0], $teil[1], $minus ? -$teil[2] : $teil[2], $minus ? -$teil[3] : $teil[3]], array_values($steuern))] + $daten;
}

/**
 * Ist eine E-Rechnung vielleicht an jemand anderen gerichtet? Gibt den Hinweis zurück oder null. Verglichen wird mit dem Namen der Firma.
 * Kommt ein Wort daraus vor, genügt das, außer eine andere Firma in diesem Backend passt besser.
 */
function beleg_empfaenger_problem(int $firma, ?array $daten): ?string
{
    $an = namensworte($daten['an'] ?? '', 10);
    if (!$an) {
        return null;
    }
    $treffer = array_map(fn (array $eine): int => count(array_intersect(array_unique(namensworte($eine['name'], 10)), $an)), buchfirmen());
    $beste = max($treffer);
    if ($treffer[$firma] > 0 && $treffer[$firma] === $beste) {
        return null;
    }
    return 'Diese E-Rechnung ist an „' . $daten['an'] . '“ gerichtet, nicht an „' . buchfirmen()[$firma]['name'] . '“.' . ($beste > 0 ? ' Gehört sie zu „' . buchfirmen()[array_search($beste, $treffer, true)]['name'] . '“?' : ' Gehört sie wirklich hierher?');
}

/** Der Steuerschlüssel für den Einkauf, der zu Kategorie und Satz einer E-Rechnung passt: id oder null, wenn es keinen eindeutigen gibt. */
function erechnung_schluessel(int $firma, string $kategorie, int $satz, string $tag, bool $klein): ?int
{
    // AE: Der Empfänger schuldet die Steuer, K: Lieferung aus der EU. Dort steht kein Satz, es gilt der übliche.
    [$art, $satz] = match (true) {
        $kategorie === 'AE' => ['empfaenger', 1900],
        $kategorie === 'K' => ['eu', 1900],
        $satz === 0, $klein => ['ohne', 0],
        default => ['vorsteuer', $satz],
    };
    foreach (steuerschluessel($firma, $tag) as $id => $schluessel) {
        if ($schluessel['art'] === $art && $schluessel['satz'] === $satz) {
            return $id;
        }
    }
    return null;
}

/** Werte für das Buchungsformular aus einem Beleg. Ohne E-Rechnung ist nur wenig bekannt. */
function beleg_vorschlag(int $firma, array $beleg): array
{
    $daten = $beleg['daten'];
    if (!$daten) {
        return [];
    }
    $datum = $daten['datum'] ?: date('Y-m-d');
    $monat = buchmonat_zum_tag($firma, $datum);
    $lieferant = lieferant_finden($firma, $daten['name'], $daten['ustid'], $daten['iban']);
    $euro = in_array($daten['waehrung'], ['EUR', ''], true);
    $werte = ['datum' => $datum, 'belegnummer' => mb_substr($daten['nummer'], 0, 60), 'text' => mb_substr(($daten['gutschrift'] ? 'Gutschrift ' : 'Rechnung ') . $daten['name'], 0, 180), 'name' => $lieferant['name'] ?? mb_substr($daten['name'], 0, 100),
        'faellig' => $daten['faellig'], 'betrag' => $euro ? $daten['brutto'] : 0, 'konto' => $lieferant['konto'] ?? 0];
    $schluessel = array_map(fn (array $teil): int => erechnung_schluessel($firma, $teil[0], $teil[1], $datum, ($monat['umsatzsteuer'] ?? '') === 'klein') ?? 0, $daten['steuern']);
    if (count($schluessel) === 1 && $schluessel[0]) {
        $werte['steuer'] = $schluessel[0];
    }
    if ($euro && ($daten['gutschrift'] || count($schluessel) > 1)) {
        // Mehrere Steuersätze oder eine Gutschrift passen nur in die Fachansicht.
        [$soll, $haben] = $daten['gutschrift'] ? ['haben', 'soll'] : ['soll', 'haben'];
        $zeilen = [];
        foreach ($daten['steuern'] as $i => [, , $netto, $steuer]) {
            $zeilen[] = ['konto' => $werte['konto'], $soll => $netto + $steuer, $haben => 0, 'steuer' => $schluessel[$i], 'text' => ''];
        }
        $gegen = konto_mit_rolle(buchkonten($firma, true), 'verbindlichkeit');
        $werte['zeilen'] = [...$zeilen, ['konto' => $gegen['id'] ?? 0, $soll => 0, $haben => $daten['brutto'], 'steuer' => 0, 'text' => '']];
    }
    return $werte;
}
