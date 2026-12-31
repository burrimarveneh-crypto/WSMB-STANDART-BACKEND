<?php
declare(strict_types=1);

/* Hilfen für belege.php und uebernahme.php. */
function benutzer(): array
{
    return ['email' => 'test@example.com'];
}

function ok(string $name, mixed $war, mixed $soll): void
{
    echo $war === $soll ? "OK   $name\n" : "FEHL $name: erwartet " . json_encode($soll, JSON_UNESCAPED_UNICODE) . ', war ' . json_encode($war, JSON_UNESCAPED_UNICODE) . "\n";
}

function meldung(callable $arbeit): string
{
    try {
        $arbeit();
        return 'ging durch';
    } catch (BuchungFehler $fehler) {
        return $fehler->getMessage();
    } catch (PDOException $fehler) {
        return 'Datenbank';
    }
}

/** Gibt [Firma, Konten nach Nummer, Steuerschlüssel nach Kennung, buchen(), zahlen()] zurück. */
function testfirma(string $name, array $jahr): array
{
    $firma = firma_anlegen($name, $jahr, true);
    $k = array_column(buchkonten($firma), 'id', 'nummer');
    $s = array_column(steuerschluessel($firma), 'id', 'kennung') + ['' => 0];
    $nr = 0;
    $buche = function (string $art, string $tag, array $angaben, bool $fest = true) use ($firma, $k, $s, &$nr): int|array {
        $nr++;
        foreach (['konto', 'geldkonto', 'von', 'nach'] as $feld) {
            if (isset($angaben[$feld])) {
                $angaben[$feld] = $k[$angaben[$feld]];
            }
        }
        if (isset($angaben['steuer'])) {
            $angaben['steuer'] = $s[$angaben['steuer']];
        }
        foreach ($angaben['zeilen'] ?? [] as $i => [$konto, $soll, $haben, $steuer]) {
            $angaben['zeilen'][$i] = ['konto' => $k[$konto], 'soll' => $soll, 'haben' => $haben, 'steuer' => $s[$steuer], 'text' => ''];
        }
        [$id, $fehler] = buchung_speichern($firma, null, ['art' => $art, 'datum' => $tag, 'belegdatum' => $tag] + $angaben + ['belegnummer' => 'B-' . $nr, 'text' => 'Beispiel ' . $nr], 'test-' . $firma . '-' . $nr);
        if ($fehler) {
            return $fehler;
        }
        if ($fest) {
            buchung_festschreiben($firma, $id);
        }
        return $id;
    };
    $zahle = fn (int $rechnung, string $tag, int $cent, int $abzug = 0, bool $rueck = false, bool $fest = true): int|array => $buche('zahlung', $tag,
        ['posten' => posten_zu_buchung($rechnung)['id'], 'geldkonto' => '1800', 'betrag' => $cent, 'abzug' => $abzug, 'rueck' => $rueck], $fest);
    return [$firma, $k, $s, $buche, $zahle];
}
