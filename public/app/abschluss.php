<?php
declare(strict_types=1);

/*
 * Jahresabschluss: prüfen, abschließen, wieder öffnen und als PDF ausgeben.
 * Ein Abschluss hält alles fest, was darin steht, und wird nie geändert. Nach dem Öffnen entsteht beim nächsten Mal eine neue Fassung.
 */

/** Das kann nur ein Mensch beurteilen. Bei einer Bilanz muss es vor dem Abschluss bestätigt sein: Kennung => [Frage, Erklärung]. */
const ABSCHLUSS_FRAGEN = [
    'waren' => ['Warenbestand geprüft', 'Zähle, was am letzten Tag noch da war, und buche den Unterschied zum Konto „Warenbestand“. Hast du kein Lager, ist nichts zu tun.'],
    'rueckstellungen' => ['Rückstellungen geprüft', 'Kommen für dieses Jahr noch Kosten, deren Höhe du nur schätzen kannst, zum Beispiel für die Steuerberatung? Buche sie auf „Rückstellungen“.'],
    'abgrenzung' => ['Kosten zwischen zwei Jahren geprüft', 'Hast du etwas bezahlt oder bekommen, das zum neuen Jahr gehört, zum Beispiel eine Versicherung? Buche diesen Teil auf „Im Voraus bezahlte Kosten“ oder „Im Voraus erhaltene Einnahmen“.'],
];

/* ---------- Laden ---------- */

/** Alle Abschlüsse einer Firma, die neuesten zuerst: [id => Abschluss], ohne die Werte. */
function abschluesse(int $firma): array
{
    return array_column(buch_abfrage('SELECT id, jahr, fassung, uebertrag, wer, zeit, geoeffnet, geoeffnet_von, grund FROM abschluesse WHERE firma = ? ORDER BY id DESC', [$firma])->fetchAll(), null, 'id');
}

function abschluss_werte_laden(int $firma, int $id): ?array
{
    $werte = buch_abfrage('SELECT werte FROM abschluesse WHERE firma = ? AND id = ?', [$firma, $id])->fetchColumn();
    return $werte === false ? null : json_decode($werte, true, 16, JSON_THROW_ON_ERROR);
}

/** Der geltende Abschluss eines Geschäftsjahrs oder null. */
function abschluss_zu_jahr(int $jahr): ?array
{
    return buch_abfrage('SELECT id, jahr, fassung, uebertrag, wer, zeit FROM abschluesse WHERE jahr = ? AND geoeffnet IS NULL', [$jahr])->fetch() ?: null;
}

/** Bricht ab, wenn ein Geschäftsjahr abgeschlossen ist. */
function jahr_offen_verlangen(array $jahr): void
{
    if (abschluss_zu_jahr($jahr['id'])) {
        throw new BuchungFehler('Das Geschäftsjahr ' . buchjahr_name($jahr) . ' ist abgeschlossen. Öffne es zuerst unter „Jahresabschluss“ wieder.');
    }
}

/* ---------- Prüfen ---------- */

/** Punkte der Checkliste: ['name', 'text', 'gut', 'muss', 'link']. Was nicht muss, kommt als Hinweis in den Abschluss. */
function abschluss_punkte(int $firma, array $jahr): array
{
    $punkte = [];
    $dazu = function (bool $muss, string $name, bool $gut, string $text, string $link = '') use (&$punkte): void {
        $punkte[] = ['name' => $name, 'text' => $gut ? '' : $text, 'gut' => $gut, 'muss' => $muss, 'link' => $link];
    };
    $anzahl = fn (int $zahl, string $eins, string $mehrere): string => $zahl === 1 ? $eins : $zahl . ' ' . $mehrere;
    $jahre = buchjahre($firma);
    $vorjahr = vorjahr($firma, $jahr);
    $monate = array_filter(buchmonate($firma), fn (array $monat): bool => $monat['jahr'] === $jahr['id']);
    $offene_monate = count(array_filter($monate, fn (array $monat): bool => !$monat['gesperrt']));
    $entwuerfe = array_sum(array_column($monate, 'entwuerfe'));
    $dazu(true, 'Das Jahr ist vorbei', $jahr['ende'] < date('Y-m-d'), 'Es endet am ' . tag_text($jahr['ende']) . '.');
    $dazu(true, 'Es gibt feste Buchungen', (bool) buch_abfrage("SELECT EXISTS (SELECT 1 FROM buchungen WHERE jahr = ? AND status = 'fest')", [$jahr['id']])->fetchColumn(), 'In diesem Jahr ist nichts fest gebucht.', 'journal.php?jahr=' . $jahr['id']);
    $dazu(true, 'Alle Entwürfe sind festgeschrieben', $entwuerfe === 0, $anzahl($entwuerfe, 'Ein Entwurf wartet', 'Entwürfe warten') . '. Schreibe sie fest oder verwirf sie.', 'journal.php?jahr=' . $jahr['id'] . '&stand=Entwurf');
    $dazu(true, 'Alle Monate sind gesperrt', $offene_monate === 0, $anzahl($offene_monate, 'Ein Monat ist', 'Monate sind') . ' noch offen.', 'buchjahre.php');
    if ($vorjahr) {
        $dazu(true, 'Das Jahr davor ist abgeschlossen', abschluss_zu_jahr($vorjahr['id']) !== null, buchjahr_name($vorjahr) . ' ist noch offen.', 'jahresabschluss.php?jahr=' . $vorjahr['id']);
    }

    $fehlend = count(array_filter(anlagen_fehlend($firma), fn (array $kauf): bool => $kauf['datum'] <= $jahr['ende']));
    $abschreibungen = count(array_filter(anlagen_jahr($firma, $jahr), fn (array $eintrag): bool => $eintrag['fehlt']));
    $dazu(false, 'Anschaffungen und Abschreibungen', !$fehlend && !$abschreibungen, implode(' ', array_filter([
        $fehlend ? $anzahl($fehlend, 'Ein Kauf fehlt', 'Käufe fehlen') . ' in der Liste der Anschaffungen.' : '', $abschreibungen ? $anzahl($abschreibungen, 'Eine Abschreibung fehlt', 'Abschreibungen fehlen') . '.' : ''])), 'anschaffungen.php?jahr=' . $jahr['id']);
    $minus = array_filter(anlagen_jahr($firma, $jahr), fn (array $eintrag): bool => $eintrag['ende'] < 0);
    $dazu(false, 'Buchwerte', !$minus, 'Bei ' . implode(', ', array_map(fn (array $eintrag): string => '„' . $eintrag['anlage']['name'] . '“', $minus)) . ' ist mehr abgeschrieben, als es gekostet hat. Meist wurde der Preis später gemindert. Frage dein Steuerbüro.', 'anschaffungen.php?jahr=' . $jahr['id']);
    $offen = $unklar = 0;
    for ($kalender = (int) substr($jahr['beginn'], 0, 4); $kalender <= (int) substr($jahr['ende'], 0, 4); $kalender++) {
        foreach (ustuebersicht($firma, $kalender) as $schluessel => $zeit) {
            if (strlen((string) $schluessel) === 4 || $zeit['bis'] < $jahr['beginn'] || $zeit['bis'] > $jahr['ende']) {
                continue;
            }
            // Kleinunternehmer melden nur, wenn sie etwas schulden.
            $offen += $zeit['stand']['offen'] && ((buchmonat_zum_tag($firma, $zeit['bis'])['umsatzsteuer'] ?? 'normal') === 'normal' || $zeit['zahllast'] !== 0) ? 1 : 0;
            $unklar += $zeit['unklar'];
        }
    }
    $dazu(false, 'Umsatzsteuer', !$offen && !$unklar, implode(' ', array_filter([$offen ? $anzahl($offen, 'Eine Voranmeldung ist', 'Voranmeldungen sind') . ' nicht als abgegeben vermerkt.' : '', $unklar ? $anzahl($unklar, 'Eine Buchung ist', 'Buchungen sind') . ' unklar.' : ''])),
        'umsatzsteuer.php?jahr=' . substr($jahr['ende'], 0, 4));
    $ohne_beleg = (int) buch_abfrage("SELECT COUNT(*) FROM buchungen AS b WHERE jahr = ? AND status = 'fest' AND storno_zu IS NULL AND json_extract(eingabe, '$.art') = 'ausgabe'
        AND NOT EXISTS (SELECT 1 FROM buchungen AS s WHERE s.storno_zu = b.id) AND NOT EXISTS (SELECT 1 FROM belegzuordnung AS z WHERE z.buchung = b.id)", [$jahr['id']])->fetchColumn();
    $dazu(false, 'Belege', !$ohne_beleg, $anzahl($ohne_beleg, 'Eine Ausgabe hat', 'Ausgaben haben') . ' keinen Beleg.', 'journal.php?jahr=' . $jahr['id']);
    $umsaetze = (int) buch_abfrage('SELECT COUNT(*) FROM (' . UMSATZ_SQL . ' WHERE firma = ? AND tag BETWEEN ? AND ?) WHERE ' . UMSATZ_OFFEN, [$firma, $jahr['beginn'], $jahr['ende']])->fetchColumn();
    $abweichend = 0;
    foreach (array_keys(bankkonten($firma)) as $konto) {
        $vergleich = bank_vergleich($konto);
        $abweichend += $vergleich && !$vergleich['offene'] && $vergleich['fehlt'] !== 0 ? 1 : 0;
    }
    $dazu(false, 'Bank', !$umsaetze && !$abweichend, implode(' ', array_filter([$umsaetze ? $anzahl($umsaetze, 'Ein Umsatz ist', 'Umsätze sind') . ' noch nicht zugeordnet.' : '', $abweichend ? 'Der Kontostand der Bank weicht ab.' : ''])), 'bank.php');
    if ($jahr['gewinn'] === 'bilanz') {
        $bilanz = bilanz_berechnen($firma, $jahr);
        $dazu(false, 'Bilanz', !$bilanz['unklar'], 'Diese Konten sind nicht ausgeglichen: ' . implode(', ', $bilanz['unklar']) . '. Buche ihren Stand auf das passende Konto um.', 'bilanz.php?jahr=' . $jahr['id']);
    } else {
        $hinweise = euer_berechnen($firma, $jahr)['hinweise'];
        $dazu(false, 'Einnahmenüberschussrechnung', !array_filter($hinweise), 'Dort steht noch etwas unter „Bitte prüfen“.', 'euer.php?jahr=' . $jahr['id']);
    }
    if ($vorjahr && $vorjahr['gewinn'] !== $jahr['gewinn']) {
        $dazu(false, 'Wechsel der Gewinnermittlung', false, 'Das Jahr davor lief als ' . strtok(GEWINN_ARTEN[$vorjahr['gewinn']], ' (') . '. Beim Wechsel fallen Korrekturen an, die ein Steuerbüro rechnen sollte.');
    }
    return $punkte;
}

/** Alles, was in den Abschluss kommt. Dieselben Werte zeigt vorher schon das vorläufige PDF. */
function abschluss_werte(int $firma, array $jahr, array $punkte, array $geprueft = []): array
{
    $konten = buchkonten($firma);
    $werte = ['firma' => buchfirmen()[$firma]['name'], 'jahr' => buchjahr_name($jahr)] + array_intersect_key($jahr, ['beginn' => 1, 'ende' => 1, 'gewinn' => 1, 'umsatzsteuer' => 1, 'versteuerung' => 1]) + [
        'hinweise' => array_values(array_map(fn (array $punkt): string => $punkt['name'] . ': ' . $punkt['text'], array_filter($punkte, fn (array $punkt): bool => !$punkt['muss'] && !$punkt['gut']))),
        'geprueft' => array_map(fn (string $frage): string => ABSCHLUSS_FRAGEN[$frage][0], $geprueft),
        'pruefsumme' => letzte_pruefsumme($firma),
        'salden' => array_map(fn (array $saldo): array => [$saldo['nummer'], $saldo['name'], $saldo['anfang'], $saldo['soll'], $saldo['haben'], $saldo['ende']], saldenliste($firma, $jahr['beginn'], $jahr['beginn'], $jahr['ende'])),
    ];
    if ($jahr['gewinn'] === 'bilanz') {
        $bilanz = bilanz_berechnen($firma, $jahr);
        $guv = guv_berechnen($firma, $jahr);
        return $werte + ['ergebnis' => $guv['ergebnis'][0], 'vergleich' => $bilanz['vergleich'], 'summen' => $bilanz['summen'],
            'bilanz' => array_map(fn (array $zeile): array => [$zeile['seite'], $zeile['abschnitt'], $zeile['gruppe'], $zeile['name'], $zeile['betrag'], $zeile['vorjahr']], $bilanz['zeilen']),
            'guv' => array_map(fn (string $name, array $zeile): array => [$name, ...$zeile['summe']], array_keys($guv['zeilen']), $guv['zeilen']), 'guv_ergebnis' => $guv['ergebnis']];
    }
    $euer = euer_berechnen($firma, $jahr);
    $felder = array_filter(EUER_FELDER, fn (int $kz): bool => ($euer['felder'][$kz] ?? 0) !== 0, ARRAY_FILTER_USE_KEY);
    return $werte + ['ergebnis' => $euer['gewinn'], 'einnahmen' => $euer['einnahmen'], 'ausgaben' => $euer['ausgaben'],
        'euer' => array_map(fn (int $kz, array $feld): array => [$feld[0], $kz, $feld[2], $euer['felder'][$kz]], array_keys($felder), $felder)];
}

/* ---------- Abschließen und öffnen ---------- */

function abschluss_konto(array $konten, string $feld): array
{
    return current(array_filter($konten, fn (array $konto): bool => $konto['feld'] === $feld && $konto['aktiv']))
        ?: throw new BuchungFehler('Im Kontenplan fehlt ein Konto mit der Zeile „' . (kontofelder('passiv') + kontofelder('verrechnung'))[$feld] . '“.');
}

/**
 * Bringt Gewinn und Privates eines Jahres ins Eigenkapital, gebucht auf den ersten offenen Tag des nächsten. Gibt die Buchung zurück oder null, wenn nichts zu übertragen ist.
 * Bestandskonten laufen von selbst weiter, dafür entstehen keine Buchungen.
 */
function gewinn_uebertragen(int $firma, array $jahr, int $fassung): ?int
{
    $konten = buchkonten($firma);
    $ergebnis = 0;
    $privat = [];
    foreach (saldenliste($firma, $jahr['beginn'], $jahr['beginn'], $jahr['ende']) as $saldo) {
        $konto = $konten[$saldo['id'] ?? 0] ?? null;
        if (!$konto || konto_erfolg($konto) || $konto['feld'] === 'ergebnis') {
            $ergebnis += $saldo['ende'];
        } elseif ($konto['feld'] === 'privat' && $saldo['ende'] !== 0) {
            $privat[$konto['id']] = $saldo['ende'];
        }
    }
    if ($ergebnis === 0 && !$privat) {
        return null;
    }
    $kapital = abschluss_konto($konten, 'kapital')['id'];
    $zeilen = [];
    foreach (($ergebnis ? [abschluss_konto($konten, 'ergebnis')['id'] => $ergebnis] : []) + $privat as $konto => $cent) {
        $text = isset($privat[$konto]) ? $konten[$konto]['name'] : ($ergebnis < 0 ? 'Gewinn ' : 'Verlust ') . buchjahr_name($jahr);
        $zeile = fn (int $auf, int $betrag): array => ['konto' => $auf, 'soll' => max($betrag, 0), 'haben' => max(-$betrag, 0), 'steuer' => 0, 'text' => $text];
        $zeilen[] = $zeile($konto, -$cent);
        $zeilen[] = $zeile($kapital, $cent);
    }
    $naechstes = current(array_filter(buchjahre($firma), fn (array $eines): bool => $eines['beginn'] === tage_weiter($jahr['ende'], 1)));
    $monat = current(array_filter(buchmonate($firma), fn (array $monat): bool => $monat['jahr'] === $naechstes['id'] && !$monat['gesperrt']))
        ?: throw new BuchungFehler('Im Geschäftsjahr ' . buchjahr_name($naechstes) . ' sind schon alle Monate gesperrt. Öffne dort zuerst den letzten wieder, damit der Gewinn übertragen werden kann.');
    [$buchung, $fehler] = buchung_speichern($firma, null, ['art' => 'fach', 'datum' => $monat['beginn'], 'belegdatum' => $jahr['ende'], 'belegnummer' => '', 'zeilen' => $zeilen,
        'text' => 'Übertrag ins Eigenkapital aus ' . buchjahr_name($jahr)], 'uebertrag-' . $jahr['id'] . '-' . $fassung);
    if ($fehler) {
        throw new BuchungFehler('Der Übertrag ins Eigenkapital ging nicht: ' . reset($fehler));
    }
    buchung_festschreiben($firma, $buchung);
    return $buchung;
}

/** Schließt ein Geschäftsjahr ab. $geprueft: bestätigte Kennungen aus ABSCHLUSS_FRAGEN. Das nächste Geschäftsjahr entsteht dabei, wenn es noch fehlt. */
function jahr_abschliessen(int $firma, array $jahr, array $geprueft): void
{
    transaktion(buch_db(), function () use ($firma, $jahr, $geprueft): void {
        if (abschluss_zu_jahr($jahr['id'])) {
            return;
        }
        $punkte = abschluss_punkte($firma, $jahr);
        foreach ($punkte as $punkt) {
            if ($punkt['muss'] && !$punkt['gut']) {
                throw new BuchungFehler('Es fehlt noch etwas. ' . $punkt['name'] . ': ' . $punkt['text']);
            }
        }
        $geprueft = $jahr['gewinn'] === 'bilanz' ? array_values(array_intersect(array_keys(ABSCHLUSS_FRAGEN), $geprueft)) : [];
        if ($jahr['gewinn'] === 'bilanz' && count($geprueft) < count(ABSCHLUSS_FRAGEN)) {
            throw new BuchungFehler('Bitte bestätige alle Punkte, die du selbst prüfen musst.');
        }
        $werte = abschluss_werte($firma, $jahr, $punkte, $geprueft);
        if (current(buchjahre($firma))['id'] === $jahr['id']) {
            naechstes_jahr_anlegen($firma);
        }
        $fassung = (int) buch_abfrage('SELECT MAX(fassung) FROM abschluesse WHERE jahr = ?', [$jahr['id']])->fetchColumn() + 1;
        $uebertrag = gewinn_uebertragen($firma, $jahr, $fassung);
        buch_abfrage('INSERT INTO abschluesse (firma, jahr, fassung, werte, uebertrag, wer, zeit) VALUES (?, ?, ?, ?, ?, ?, ?)', [$firma, $jahr['id'], $fassung, buch_json($werte), $uebertrag, buch_wer(), time()]);
        verlauf_schreiben($firma, 'Geschäftsjahr abgeschlossen', 'Geschäftsjahr ' . buchjahr_name($jahr), [], ['Fassung' => $fassung, 'Hinweise' => count($werte['hinweise']), 'letzte Prüfsumme' => $werte['pruefsumme']]);
    });
}

/** Nur das zuletzt abgeschlossene Geschäftsjahr lässt sich wieder öffnen. */
function abschluss_letzter(int $firma): ?array
{
    return buch_abfrage('SELECT a.id, a.jahr, a.uebertrag FROM abschluesse AS a JOIN jahre ON jahre.id = a.jahr WHERE a.firma = ? AND geoeffnet IS NULL ORDER BY beginn DESC LIMIT 1', [$firma])->fetch() ?: null;
}

/** Öffnet ein Geschäftsjahr wieder. Der Abschluss bleibt gespeichert, der Übertrag wird storniert. Die Monate bleiben gesperrt. */
function jahr_wieder_oeffnen(int $firma, array $jahr, string $grund): void
{
    transaktion(buch_db(), function () use ($firma, $jahr, $grund): void {
        $abschluss = abschluss_letzter($firma);
        if (!$abschluss || $abschluss['jahr'] !== $jahr['id']) {
            throw new BuchungFehler('Öffnen lässt sich nur das zuletzt abgeschlossene Geschäftsjahr.');
        }
        buch_abfrage('UPDATE abschluesse SET geoeffnet = ?, geoeffnet_von = ?, grund = ? WHERE id = ?', [time(), buch_wer(), $grund, $abschluss['id']]);
        if ($abschluss['uebertrag']) {
            buchung_stornieren($firma, $abschluss['uebertrag']);
        }
        verlauf_schreiben($firma, 'Geschäftsjahr wieder geöffnet', 'Geschäftsjahr ' . buchjahr_name($jahr), [], ['Grund' => $grund]);
    });
}

/* ---------- PDF ---------- */

/** Der Abschluss als PDF, nur aus seinen festgehaltenen Werten. $abschluss null: vorläufig. */
function abschluss_pdf(array $werte, ?array $abschluss): string
{
    $pdf = new Pdf('Jahresabschluss ' . $werte['jahr'] . ' ' . $werte['firma']);
    [$leise, $grund, $linie] = ['#55607a', '#eef1f7', '#d2d9e6'];
    $links = 48;
    $rechts = Pdf::BREITE - $links;
    $breite = $rechts - $links;
    $y = 0.0;
    $platz = function (float $hoehe) use (&$y, $pdf): void {
        if ($y + $hoehe > Pdf::HOEHE - 62) {
            $pdf->neueSeite();
            $y = 48.0;
        }
    };
    $zahl = function (int $cent, float $x, float $groesse = 9.5, bool $fett = false) use (&$y, $pdf): void {
        $pdf->text($x - $pdf->textbreite(betrag_text($cent), $groesse, $fett), $y, betrag_text($cent), $groesse, $fett);
    };
    $absatz = function (string $text, bool $fett = false) use (&$y, $pdf, $links, $breite, $leise, $platz): void {
        foreach ($pdf->umbrechen($text, $breite, 9.5, $fett) as $zeile) {
            $platz(13);
            $y += 13;
            $pdf->text($links, $y, $zeile, 9.5, $fett, $fett ? '#151c2c' : $leise);
        }
    };
    $titel = function (string $text, array $spalten = []) use (&$y, $pdf, $links, $rechts, $breite, $linie, $leise, $platz): void {
        $platz(70);
        $y += 30;
        $pdf->text($links, $y, $text, 13, true);
        foreach (array_reverse($spalten) as $i => $spalte) {
            $pdf->text($rechts - $i * 90 - $pdf->textbreite($spalte, 9), $y, $spalte, 9, false, $leise);
        }
        $y += 6;
        $pdf->rechteck($links, $y, $breite, .75, $linie);
        $y += 3;
    };
    // Eine Zeile mit einem Betrag oder zweien. $stufe: Einrückung, $fett: Summe.
    $zeile = function (string $text, array $betraege, bool $fett = false, int $stufe = 0) use (&$y, $pdf, $links, $rechts, $breite, $grund, $platz, $zahl): void {
        $platz(17);
        if ($fett && $betraege) {
            $pdf->rechteck($links, $y + 1, $breite, 16, $grund);
        }
        $y += 13;
        $pdf->text($links + 4 + $stufe * 12, $y, $pdf->kuerzen($text, $breite - 90 * max(1, count($betraege)) - $stufe * 12 - 10, 9.5, $fett), 9.5, $fett);
        foreach (array_reverse($betraege) as $i => $betrag) {
            $zahl($betrag, $rechts - 4 - $i * 90, 9.5, $fett);
        }
        $y += 4;
    };

    $y = 66.0;
    $pdf->text($links, $y, 'Jahresabschluss ' . $werte['jahr'], 22, true);
    $y += 22;
    $pdf->text($links, $y, $pdf->kuerzen($werte['firma'], $breite, 12, true), 12, true);
    $y += 6;
    $absatz(tag_text($werte['beginn']) . ' bis ' . tag_text($werte['ende']) . '. ' . GEWINN_ARTEN[$werte['gewinn']] . '. ' . UMSATZSTEUER_ARTEN[$werte['umsatzsteuer']] . '. Alle Beträge in Euro.');
    $absatz($abschluss ? 'Abgeschlossen am ' . date('d.m.Y', $abschluss['zeit']) . ', Fassung ' . $abschluss['fassung'] . '.' . (($abschluss['geoeffnet'] ?? null) ? ' Diese Fassung gilt nicht mehr, das Jahr wurde am ' . date('d.m.Y', $abschluss['geoeffnet']) . ' wieder geöffnet.' : '')
        : 'Vorläufig, Stand ' . date('d.m.Y') . '. Das Jahr ist noch nicht abgeschlossen.', true);

    if ($werte['gewinn'] === 'bilanz') {
        $paar = fn (int $jetzt, int $vorher): array => $werte['vergleich'] ? [$jetzt, $vorher] : [$jetzt];
        $spalten = $werte['vergleich'] ? [tag_text($werte['ende']), 'Vorjahr'] : [tag_text($werte['ende'])];
        foreach (BILANZ_AUFBAU as $seite => $abschnitte) {
            $titel('Bilanz, ' . BILANZ_SEITEN[$seite], $spalten);
            foreach (array_keys($abschnitte) as $abschnitt) {
                $teil = array_filter($werte['bilanz'], fn (array $z): bool => $z[0] === $seite && $z[1] === $abschnitt);
                if (!$teil) {
                    continue;
                }
                $zeile($abschnitt, $paar(array_sum(array_column($teil, 4)), array_sum(array_column($teil, 5))), true);
                $gruppe = '';
                foreach ($teil as $z) {
                    if ($z[2] !== $gruppe) {
                        $gruppe = $z[2];
                        $zeile($gruppe, [], false, 1);
                    }
                    $zeile($z[3], $paar($z[4], $z[5]), false, 2);
                }
            }
            $zeile('Summe', $paar(...$werte['summen'][$seite]), true);
        }
        $titel('Gewinn- und Verlustrechnung', $werte['vergleich'] ? [$werte['jahr'], 'Vorjahr'] : [$werte['jahr']]);
        foreach ($werte['guv'] as [$name, $jetzt, $vorher]) {
            $zeile($name, $paar($jetzt, $vorher));
        }
        $zeile($werte['ergebnis'] < 0 ? 'Verlust' : 'Gewinn', $paar(...$werte['guv_ergebnis']), true);
    } else {
        foreach (EUER_GRUPPEN as $gruppe => $name) {
            $teil = array_filter($werte['euer'], fn (array $z): bool => $z[0] === $gruppe);
            if (!$teil) {
                continue;
            }
            $titel($name);
            foreach ($teil as [, $kz, $text, $betrag]) {
                $zeile($text . ' (' . $kz . ')', [$betrag]);
            }
            if ($gruppe === 'ein' || $gruppe === 'aus') {
                $zeile('Summe', [$werte[$gruppe === 'ein' ? 'einnahmen' : 'ausgaben']], true);
            }
        }
        $titel('Ergebnis');
        $zeile($werte['ergebnis'] < 0 ? 'Verlust' : 'Gewinn', [$werte['ergebnis']], true);
        $y += 6;
        $absatz('In Klammern stehen die Kennzahlen der Anlage EÜR.');
    }

    $titel('Salden aller Konten', ['Anfang', 'Soll', 'Haben', 'Ende']);
    foreach ($werte['salden'] as [$nummer, $name, $anfang, $soll, $haben, $ende]) {
        $platz(15);
        $y += 12;
        $pdf->text($links + 4, $y, $pdf->kuerzen(trim($nummer . ' ' . $name), $breite - 345, 8.5), 8.5);
        foreach ([$ende, $haben, $soll, $anfang] as $i => $betrag) {
            $zahl($betrag, $rechts - 4 - $i * 90 + ($i ? 4 : 0), 8.5);
        }
        $y += 3;
    }
    $y += 6;
    $absatz('Anfang und Ende: positiv steht der Saldo im Soll, negativ im Haben.');

    if ($werte['hinweise'] || $werte['geprueft']) {
        $titel('Hinweise');
        foreach ($werte['hinweise'] as $hinweis) {
            $absatz('Offen beim Abschluss. ' . $hinweis);
        }
        foreach ($werte['geprueft'] as $punkt) {
            $absatz('Bestätigt: ' . $punkt . '.');
        }
    }
    $seiten = $pdf->anzahlSeiten();
    for ($i = 0; $i < $seiten; $i++) {
        $pdf->text($links, Pdf::HOEHE - 40, $pdf->kuerzen($werte['firma'] . ', Jahresabschluss ' . $werte['jahr'] . ($abschluss ? '' : ', vorläufig'), $breite - 100, 8), 8, false, $leise, $i);
        $text = 'Seite ' . ($i + 1) . ' von ' . $seiten;
        $pdf->text($rechts - $pdf->textbreite($text, 8), Pdf::HOEHE - 40, $text, 8, false, $leise, $i);
    }
    return $pdf->ausgeben();
}
