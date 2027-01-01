<?php
declare(strict_types=1);

/*
 * Bausteine für Deutschland. Grundlagen: § 5 DDG, § 18 MStV, § 36 VSBG, Art. 13 und 21 DSGVO, § 25 TDDDG, § 14 und Anlage 3 BFSG.
 * Bei jeder Änderung an den Texten das Datum hochsetzen. Im Backend steht dann, dass neue Fassungen zu prüfen sind.
 */
const BAUSTEINE_DEUTSCHLAND = '03.01.2027';

// Wer für das Unternehmen steht: der Inhaber selbst oder Vertretungsberechtigte. Und ob es ein Register gibt.
const RECHTSFORMEN = [
    'Einzelunternehmen oder Freiberufler' => ['inhaber' => true, 'register' => false],
    'Eingetragener Kaufmann (e. K.)' => ['inhaber' => true, 'register' => true],
    'GbR' => ['inhaber' => false, 'register' => false],
    'eGbR' => ['inhaber' => false, 'register' => true],
    'OHG' => ['inhaber' => false, 'register' => true],
    'KG' => ['inhaber' => false, 'register' => true],
    'GmbH & Co. KG' => ['inhaber' => false, 'register' => true],
    'Partnerschaftsgesellschaft' => ['inhaber' => false, 'register' => true],
    'GmbH' => ['inhaber' => false, 'register' => true],
    'UG (haftungsbeschränkt)' => ['inhaber' => false, 'register' => true],
    'AG' => ['inhaber' => false, 'register' => true],
    'Eingetragene Genossenschaft (eG)' => ['inhaber' => false, 'register' => true],
    'Eingetragener Verein (e. V.)' => ['inhaber' => false, 'register' => true],
];
const STREITBEILEGUNG = [
    'klein' => 'Kein Hinweis nötig (höchstens 10 Beschäftigte)',
    'nein' => 'Wir nehmen nicht teil',
    'ja' => 'Wir nehmen teil',
];

const BARRIERE_PFLICHT = [
    'ja' => 'Ja, Verbraucher können hier etwas kaufen, buchen oder Termine anfragen',
    'klein' => 'Nein, wir sind ein Kleinstunternehmen und bieten Dienstleistungen an',
    'nein' => 'Nein, die Website informiert nur oder richtet sich nur an Firmen',
];
const BARRIERE_ERGEBNIS = [
    'ja' => 'Alle Anforderungen sind erfüllt',
    'teilweise' => 'Einige Anforderungen sind noch nicht erfüllt',
];

/** Eingaben für die Adminseite „Rechtliches“. Name, Anschrift und Kontakt stehen in den Firmendaten. */
function rechtliche_felder(): array
{
    return [
        'Unternehmen' => [
            'rechtsform' => ['Rechtsform', 'auswahl', 'optionen' => array_keys(RECHTSFORMEN)],
            'rechtsname' => ['Vollständiger Name des Unternehmens', 'text',
                'hilfe' => 'Nur ausfüllen, wenn er anders lautet als der Firmenname, z. B. „Muster Gastronomie GmbH“.'],
            'vertreter' => ['Vertreten durch', 'mehrzeilig',
                'hilfe' => 'Vor- und Nachnamen, z. B. „Geschäftsführerin: Anna Muster“. Bei einer GbR alle Gesellschafter. Bei Einzelunternehmen leer lassen.'],
            'liquidation' => ['Das Unternehmen befindet sich in Liquidation', 'schalter'],
        ],
        'Register und Steuern' => [
            'registergericht' => ['Registergericht', 'text', 'hilfe' => 'Mit Art des Registers, z. B. „Handelsregister, Amtsgericht Köln“.'],
            'registernummer' => ['Registernummer', 'text', 'hilfe' => 'Zum Beispiel „HRB 12345“.'],
            'ust_id' => ['Umsatzsteuer-ID', 'text', 'muster' => ['/^DE ?\d{9}$/D', 'Bitte in der Form DE123456789 eingeben.'],
                'hilfe' => 'Nur wenn vorhanden. Die normale Steuernummer gehört nicht ins Impressum.'],
            'wirtschafts_id' => ['Wirtschafts-ID', 'text', 'muster' => ['/^DE ?\d{9}(-\d{5})?$/D', 'Bitte in der Form DE123456789-00001 eingeben.'],
                'hilfe' => 'Nur wenn schon zugeteilt.'],
        ],
        'Nur bei bestimmten Berufen' => [
            'aufsicht' => ['Zuständige Aufsichtsbehörde', 'mehrzeilig',
                'hilfe' => 'Wenn die Tätigkeit eine behördliche Zulassung braucht, z. B. Makler oder Gastronomie. Name und Anschrift.'],
            'kammer' => ['Kammer', 'text', 'hilfe' => 'Bei geregelten Berufen, z. B. Ärzte, Anwälte, Architekten oder Meisterberufe im Handwerk.'],
            'berufsbezeichnung' => ['Berufsbezeichnung und Staat', 'text', 'hilfe' => 'Zum Beispiel „Architektin, verliehen in Deutschland“.'],
            'berufsregeln' => ['Berufsrechtliche Regelungen', 'mehrzeilig', 'hilfe' => 'Name der Regelungen und wo man sie nachlesen kann.'],
        ],
        'Weitere Angaben' => [
            'redaktion' => ['Verantwortlich für redaktionelle Inhalte', 'mehrzeilig',
                'hilfe' => 'Nur bei einem Blog, Magazin oder Nachrichten. Name und Anschrift einer Person.'],
            'streitbeilegung' => ['Schlichtung bei Streit mit Verbrauchern', 'auswahl', 'optionen' => array_values(STREITBEILEGUNG),
                'hilfe' => 'Es zählt die Zahl der Beschäftigten am 31. Dezember des Vorjahres.'],
            'schlichtungsstelle' => ['Schlichtungsstelle', 'mehrzeilig', 'hilfe' => 'Nur bei Teilnahme: Name, Anschrift und Internetadresse.'],
        ],
        'Barrierefreiheit' => [
            'barriere_pflicht' => ['Muss die Website barrierefrei sein?', 'auswahl', 'optionen' => array_values(BARRIERE_PFLICHT),
                'hilfe' => 'Kleinstunternehmen heißt: weniger als 10 Beschäftigte und höchstens 2 Millionen Euro Umsatz im Jahr oder Bilanzsumme. Im Zweifel einen Anwalt oder die Kammer fragen. Die nächsten vier Felder braucht es nur bei „Ja“.'],
            'barriere_angebot' => ['Was Verbraucher auf der Website tun können', 'mehrzeilig',
                'hilfe' => 'In einfachen Worten, mit Ablauf. Zum Beispiel: „Sie wählen eine Leistung und eine Zeit und schicken uns eine Anfrage. Wir bestätigen den Termin per E-Mail.“'],
            'barriere_geprueft' => ['Wie die Barrierefreiheit geprüft und umgesetzt wurde', 'mehrzeilig',
                'hilfe' => 'Wer hat wann was geprüft, und was wurde dafür getan? Nur eintragen, was stimmt. Der Text steht so auf der Website.'],
            'barriere_ergebnis' => ['Ergebnis der Prüfung', 'auswahl', 'optionen' => array_values(BARRIERE_ERGEBNIS)],
            'barriere_luecken' => ['Was noch nicht barrierefrei ist', 'mehrzeilig', 'hilfe' => 'Nur wenn noch nicht alles erfüllt ist. Diese Stellen müssen verbessert werden, der Hinweis allein reicht nicht.'],
        ],
        'Datenschutz' => [
            'datenschutzbeauftragter' => ['Datenschutzbeauftragte Person', 'mehrzeilig', 'hilfe' => 'Nur wenn es eine gibt: Kontaktdaten.'],
            'hoster' => ['Anbieter des Webservers', 'mehrzeilig',
                'standard' => "Hostinger International Ltd.\n61 Lordou Vironos Str.\n6023 Larnaca, Zypern"],
            'hoster_vertrag' => ['Mit dem Anbieter besteht ein Vertrag zur Auftragsverarbeitung', 'schalter', 'standard' => '0',
                'hilfe' => 'Bei Hostinger heißt er „Data Processing Addendum“. Nur ankreuzen, wenn du das geprüft hast.'],
            'anfragen_frist' => ['Alte Anfragen automatisch löschen', 'auswahl', 'optionen' => array_keys(ANFRAGEN_FRISTEN),
                'hilfe' => 'Löscht Nachrichten aus den Formularen endgültig, auch ungelesene. Ohne Auswahl musst du selbst regelmäßig löschen. Der Datenschutztext passt sich an.'],
            'mailanbieter' => ['Anbieter des E-Mail-Postfachs', 'mehrzeilig', 'hilfe' => 'Nur ausfüllen, wenn es ein anderer ist als beim Webserver.'],
            'datenschutz_zusatz' => ['Eigene Ergänzung', 'mehrzeilig', 'max' => 8000,
                'hilfe' => 'Für alles, was hier fehlt. Eingebundene Dienste wie YouTube stehen schon im Text. Wird als eigener Abschnitt eingefügt.'],
        ],
    ];
}

/* ---------- Barrierefreiheit ---------- */

function barrierefreiheit_fehlt_deutschland(): array
{
    $pflicht = ['barriere_angebot' => 'Was Verbraucher auf der Website tun können', 'barriere_geprueft' => 'Wie die Barrierefreiheit geprüft und umgesetzt wurde', 'barriere_ergebnis' => 'Ergebnis der Prüfung'];
    if (einstellung('barriere_ergebnis') === BARRIERE_ERGEBNIS['teilweise']) {
        $pflicht['barriere_luecken'] = 'Was noch nicht barrierefrei ist';
    }
    return fehlende_grundangaben() + array_filter($pflicht, fn (string $schluessel): bool => einstellung($schluessel) === '', ARRAY_FILTER_USE_KEY);
}

/** Behauptet nichts, was nicht im Backend eingetragen ist. */
function barrierefreiheit_deutschland(): array
{
    $teilweise = einstellung('barriere_ergebnis') === BARRIERE_ERGEBNIS['teilweise'];
    return [
        ['absatz', 'Hier informieren wir nach § 14 des Barrierefreiheitsstärkungsgesetzes (BFSG) darüber, wie barrierefrei unser Angebot auf dieser Website ist.'],
        ['titel', 'Anbieter'],
        ['absatz', anbieter_deutschland()],
        ['titel', 'Unser Angebot und wie es abläuft'],
        ['absatz', einstellung('barriere_angebot')],
        ['titel', 'Welche Anforderungen gelten'],
        ['absatz', 'Die Anforderungen stehen im BFSG und in der Verordnung dazu (BFSGV). Websites müssen danach wahrnehmbar, bedienbar, verständlich und robust sein. Das heißt zum Beispiel:'],
        ['liste', [
            'Inhalte lassen sich auch mit eingeschränktem Seh- oder Hörvermögen erfassen.',
            'Die Website lässt sich auch ohne Maus bedienen.',
            'Texte, Abläufe und Fehlermeldungen sind verständlich.',
            'Hilfsmittel wie Vorleseprogramme kommen mit der Website zurecht.',
        ]],
        ['titel', 'Wie wir die Anforderungen umsetzen'],
        ['absatz', einstellung('barriere_geprueft')],
        ['absatz', $teilweise ? 'Ergebnis: Noch sind nicht alle Anforderungen erfüllt.' : 'Ergebnis: Die Anforderungen sind erfüllt.'],
        ...($teilweise ? [['titel', 'Was noch nicht barrierefrei ist'], ['absatz', einstellung('barriere_luecken')]] : []),
        ['titel', 'Barriere melden'],
        ['absatz', "Kommen Sie an einer Stelle nicht weiter? Dann melden Sie sich bitte bei uns:\n" . kontakt_deutschland()],
        ['titel', 'Zuständige Behörde'],
        ['absatz', "Marktüberwachungsstelle der Länder für die Barrierefreiheit von Produkten und Dienstleistungen (MLBF)\nCarl-Miller-Straße 6\n39112 Magdeburg\nE-Mail: kontakt@mlbf-barrierefrei.de\nhttps://www.mlbf-barrierefrei.de"],
    ];
}

/* ---------- Impressum ---------- */

function rechtlicher_name(): string
{
    return einstellung('rechtsname') ?: einstellung('firmenname');
}

function anschrift(): string
{
    return einstellung('strasse') . "\n" . einstellung('plz') . ' ' . einstellung('ort') . "\nDeutschland";
}

function anbieter_deutschland(): string
{
    $name = rechtlicher_name();
    $form = RECHTSFORMEN[einstellung('rechtsform')] ?? ['inhaber' => true];
    $inhaber = einstellung('inhaber');
    // Bei Einzelunternehmen steht der Mensch vorne, die Firmenbezeichnung ist nur ein Zusatz.
    $zeilen = $form['inhaber'] && $inhaber !== '' && $inhaber !== $name
        ? (einstellung('rechtsform') === 'Eingetragener Kaufmann (e. K.)' ? $name . "\nInhaber: " . $inhaber : $inhaber . "\n" . $name)
        : $name;
    return $zeilen . (einstellung('liquidation') === '1' ? "\n(in Liquidation)" : '') . "\n" . anschrift();
}

function kontakt_deutschland(): string
{
    return (einstellung('telefon') !== '' ? 'Telefon: ' . einstellung('telefon') . "\n" : '') . 'E-Mail: ' . einstellung('email');
}

function fehlende_grundangaben(): array
{
    $fehlt = [];
    $pflicht = ['strasse' => 'Straße und Hausnummer', 'plz' => 'Postleitzahl', 'ort' => 'Ort', 'email' => 'E-Mail', 'rechtsform' => 'Rechtsform'];
    foreach ($pflicht as $schluessel => $name) {
        if (einstellung($schluessel) === '') {
            $fehlt[$schluessel] = $name;
        }
    }
    if (preg_match('/postfach/i', einstellung('strasse'))) {
        $fehlt['strasse'] = 'Straße und Hausnummer (ein Postfach reicht nicht)';
    }
    $form = RECHTSFORMEN[einstellung('rechtsform')] ?? null;
    if ($form && $form['inhaber'] && einstellung('inhaber') === '') {
        $fehlt['inhaber'] = 'Inhaber mit Vor- und Nachnamen';
    }
    return $fehlt;
}

function impressum_fehlt_deutschland(): array
{
    $fehlt = fehlende_grundangaben();
    $form = RECHTSFORMEN[einstellung('rechtsform')] ?? null;
    if ($form && !$form['inhaber'] && einstellung('vertreter') === '') {
        $fehlt['vertreter'] = 'Vertreten durch';
    }
    foreach (['registergericht' => 'Registergericht', 'registernummer' => 'Registernummer'] as $schluessel => $name) {
        if ($form && $form['register'] && einstellung($schluessel) === '') {
            $fehlt[$schluessel] = $name;
        }
    }
    $beruf = ['kammer' => 'Kammer', 'berufsbezeichnung' => 'Berufsbezeichnung und Staat', 'berufsregeln' => 'Berufsrechtliche Regelungen'];
    $leer = array_filter($beruf, fn (string $schluessel): bool => einstellung($schluessel) === '', ARRAY_FILTER_USE_KEY);
    if (count($leer) < count($beruf)) {
        $fehlt += $leer;
    }
    if (einstellung('streitbeilegung') === '') {
        $fehlt['streitbeilegung'] = 'Schlichtung bei Streit mit Verbrauchern';
    } elseif (einstellung('streitbeilegung') === STREITBEILEGUNG['ja'] && einstellung('schlichtungsstelle') === '') {
        $fehlt['schlichtungsstelle'] = 'Schlichtungsstelle';
    }
    return $fehlt;
}

function impressum_deutschland(): array
{
    $text = [['titel', 'Angaben gemäß § 5 DDG'], ['absatz', anbieter_deutschland()]];
    $abschnitt = function (string $titel, string $inhalt) use (&$text): void {
        if ($inhalt !== '') {
            array_push($text, ['titel', $titel], ['absatz', $inhalt]);
        }
    };
    $form = RECHTSFORMEN[einstellung('rechtsform')] ?? ['inhaber' => true, 'register' => false];
    if (!$form['inhaber']) {
        $abschnitt('Vertreten durch', einstellung('vertreter'));
    }
    $abschnitt('Kontakt', kontakt_deutschland());
    if (einstellung('registernummer') !== '') {
        $abschnitt('Registereintrag', einstellung('registergericht') . "\nRegisternummer: " . einstellung('registernummer'));
    }
    if (einstellung('ust_id') !== '') {
        $abschnitt('Umsatzsteuer-ID', 'Umsatzsteuer-Identifikationsnummer gemäß § 27a Umsatzsteuergesetz: ' . einstellung('ust_id'));
    }
    if (einstellung('wirtschafts_id') !== '') {
        $abschnitt('Wirtschafts-ID', 'Wirtschafts-Identifikationsnummer gemäß § 139c Abgabenordnung: ' . einstellung('wirtschafts_id'));
    }
    $abschnitt('Aufsichtsbehörde', einstellung('aufsicht'));
    if (einstellung('kammer') !== '') {
        $abschnitt('Angaben zum Beruf', 'Kammer: ' . einstellung('kammer') . "\nBerufsbezeichnung: " . einstellung('berufsbezeichnung')
            . "\nBerufsrechtliche Regelungen: " . einstellung('berufsregeln'));
    }
    $abschnitt('Verantwortlich nach § 18 Abs. 2 MStV', einstellung('redaktion'));
    $abschnitt('Verbraucherstreitbeilegung', match (einstellung('streitbeilegung')) {
        STREITBEILEGUNG['nein'] => 'Wir sind nicht bereit oder verpflichtet, an Streitbeilegungsverfahren vor einer Verbraucherschlichtungsstelle teilzunehmen.',
        STREITBEILEGUNG['ja'] => "Wir nehmen an Streitbeilegungsverfahren vor folgender Verbraucherschlichtungsstelle teil:\n" . einstellung('schlichtungsstelle'),
        default => '',
    });
    return $text;
}

/* ---------- Datenschutzerklärung ---------- */

function datenschutz_fehlt_deutschland(): array
{
    return fehlende_grundangaben() + (einstellung('hoster') === '' ? ['hoster' => 'Anbieter des Webservers'] : []);
}

function datenschutz_deutschland(): array
{
    $text = [
        ['titel', 'Verantwortlicher'],
        ['absatz', "Verantwortlich für die Verarbeitung personenbezogener Daten auf dieser Website ist:\n" . anbieter_deutschland()],
        ['absatz', kontakt_deutschland()],
    ];
    if (einstellung('datenschutzbeauftragter') !== '') {
        array_push($text, ['titel', 'Datenschutzbeauftragte Person'], ['absatz', einstellung('datenschutzbeauftragter')]);
    }

    array_push(
        $text,
        ['titel', 'Aufruf der Website und Hosting'],
        ['absatz', 'Wenn Sie diese Website aufrufen, überträgt Ihr Browser technisch notwendige Daten an den Webserver: IP-Adresse, Datum und Uhrzeit, aufgerufene Seite, zuvor besuchte Seite, Browser und Betriebssystem. Ohne diese Daten kann die Website nicht angezeigt werden. Der Server kann sie außerdem in Protokollen speichern, um Fehler zu finden und Angriffe abzuwehren.'],
        ['absatz', 'Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist der sichere und fehlerfreie Betrieb der Website. Protokolle werden gelöscht, sobald sie für diese Zwecke nicht mehr gebraucht werden.'],
        ['absatz', "Die Website liegt auf Servern dieses Anbieters:\n" . einstellung('hoster')],
        ['absatz', (einstellung('hoster_vertrag') === '1' ? 'Mit ihm besteht ein Vertrag zur Auftragsverarbeitung nach Art. 28 DSGVO. ' : '')
            . 'Soweit dabei Daten außerhalb der Europäischen Union und des Europäischen Wirtschaftsraums verarbeitet werden, geschieht das auf Grundlage eines Angemessenheitsbeschlusses der Europäischen Kommission oder der Standardvertragsklauseln nach Art. 46 DSGVO.'],
        ['titel', 'Cookies'],
        ...datenschutz_cookies()
    );
    array_push(
        $text,
        ['titel', 'Besucherzählung'],
        ['absatz', 'Wir zählen, wie oft unsere Seiten aufgerufen werden. Dafür nutzen wir ein eigenes Programm auf unserem Server und keine fremden Dienste. Dauerhaft speichern wir nur Zahlen pro Tag, die sich keiner Person zuordnen lassen: Besucher und Aufrufe je Seite, von welcher Website die Besucher kommen, ob sie Computer, Handy oder Tablet nutzen, auf welcher Seite sie beginnen, wie viele Anfragen eingehen und welche nicht vorhandenen Adressen aufgerufen werden.'
            . (array_filter(inhaltsarten(), dateifelder(...)) ? ' Außerdem zählen wir, wie oft unsere Dateien heruntergeladen werden.' : '')],
        ['absatz', 'Damit niemand am selben Tag doppelt gezählt wird, bilden wir aus IP-Adresse und Browserkennung mit einem täglich wechselnden Zufallswert eine verschlüsselte Kennung. Die IP-Adresse selbst speichern wir dafür nicht. Kennungen und Zufallswert werden beim ersten Seitenaufruf an einem folgenden Tag gelöscht. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist, unser Angebot zu verbessern.']
    );

    array_push($text, ...datenschutz_formulare());
    array_push(
        $text,
        ['titel', 'Kontakt per E-Mail oder Telefon'],
        ['absatz', 'Wenn Sie uns schreiben oder anrufen, verarbeiten wir Ihre Angaben, um Ihr Anliegen zu bearbeiten. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO, wenn es um einen Vertrag oder dessen Vorbereitung geht, sonst Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist die Beantwortung von Anfragen. Wir löschen die Angaben, sobald Ihr Anliegen erledigt ist und keine gesetzlichen Aufbewahrungspflichten entgegenstehen.']
    );
    array_push($text, ...datenschutz_termine(), ...datenschutz_kunden(), ...datenschutz_kundenbereich(), ...datenschutz_dienste());
    if (einstellung('datenschutz_zusatz') !== '') {
        array_push($text, ['titel', 'Weitere Informationen'], ['absatz', einstellung('datenschutz_zusatz')]);
    }

    array_push(
        $text,
        ['titel', 'Ihre Rechte'],
        ['absatz', 'Sie haben uns gegenüber folgende Rechte:'],
        ['liste', [
            'Auskunft über Ihre Daten (Art. 15 DSGVO)',
            'Berichtigung falscher Daten (Art. 16 DSGVO)',
            'Löschung (Art. 17 DSGVO)',
            'Einschränkung der Verarbeitung (Art. 18 DSGVO)',
            'Datenübertragbarkeit (Art. 20 DSGVO)',
            'Widerruf einer Einwilligung jederzeit für die Zukunft (Art. 7 Abs. 3 DSGVO)',
        ]],
        ['absatz', 'Außerdem können Sie sich bei einer Datenschutz-Aufsichtsbehörde beschweren (Art. 77 DSGVO), zum Beispiel in dem Bundesland, in dem Sie wohnen oder in dem wir unseren Sitz haben.'],
        ['titel', 'Widerspruchsrecht'],
        ['wichtig', 'Soweit wir Daten auf Grundlage von Art. 6 Abs. 1 Buchst. f DSGVO verarbeiten, können Sie dem aus Gründen, die sich aus Ihrer besonderen Situation ergeben, jederzeit widersprechen (Art. 21 DSGVO). Gegen Direktwerbung können Sie jederzeit ohne Angabe von Gründen Widerspruch einlegen.'],
        ['titel', 'Automatisierte Entscheidungen'],
        ['absatz', 'Eine automatisierte Entscheidungsfindung einschließlich Profiling nach Art. 22 DSGVO findet nicht statt.']
    );
    return $text;
}

function datenschutz_cookies(): array
{
    $verwaltung = 'Personen, die sich im geschützten Verwaltungsbereich anmelden, erhalten dafür notwendige Cookies.';
    $geschuetzt = kundenbereich_aktiv() ? [['absatz', 'Wenn Sie sich im Kundenbereich anmelden, speichern wir auf Ihrem Gerät zwei Cookies: „' . KUNDENCODE_COOKIE . '“ für höchstens ' . KUNDENCODE_MINUTEN . ' Minuten, bis Sie den Code eingegeben haben, und „' . KUNDENBEREICH_COOKIE . '“ für die Dauer der Anmeldung. Es gilt, bis Sie sich abmelden oder den Browser schließen, längstens ' . KUNDENSITZUNG_STUNDEN . ' Stunden. Möchten Sie angemeldet bleiben, gilt es ' . KUNDENSITZUNG_TAGE . ' Tage. Beide sind für die Anmeldung notwendig (§ 25 Abs. 2 Nr. 2 TDDDG).']] : [];
    $geschuetzt = [...$geschuetzt, ...(geschuetzte_seiten() ? [['absatz', 'Einzelne Seiten sind mit einem Passwort geschützt. Nach der Eingabe speichern wir auf Ihrem Gerät ein Cookie, dessen Name mit „' . SCHUTZ_COOKIE . '“ beginnt, damit Sie das Passwort nicht auf jeder Seite neu eingeben müssen. Es gilt, bis Sie den Browser schließen, und ist für diese Funktion notwendig (§ 25 Abs. 2 Nr. 2 TDDDG). Bei einer falschen Eingabe speichern wir Ihre IP-Adresse kurzzeitig, um Angriffe abzuwehren. Rechtsgrundlage ist jeweils Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist der Schutz dieser Inhalte.']] : [])];
    if (!array_filter(dienste(), fn (array $dienst): bool => $dienst['cookies'] !== []) && !dienste_mit_einwilligung()) {
        return $geschuetzt ? [...$geschuetzt, ['absatz', 'Sonst setzen wir beim Besuch dieser Website keine Cookies und speichern nichts auf Ihrem Gerät. ' . $verwaltung]]
            : [['absatz', 'Wir setzen beim Besuch dieser Website keine Cookies und speichern nichts auf Ihrem Gerät. ' . $verwaltung]];
    }
    $text = [['absatz', 'Welche Cookies und ähnlichen Speicher diese Website nutzt, wozu und wie lange, steht auf unserer Cookie-Seite. ' . $verwaltung], ...$geschuetzt];
    if (dienste_mit_einwilligung()) {
        $text[] = ['absatz', 'Dienste, die Ihre Einwilligung brauchen, laden wir erst, wenn Sie zugestimmt haben. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. a DSGVO und, soweit etwas auf Ihrem Gerät gespeichert oder dort ausgelesen wird, § 25 Abs. 1 TDDDG. Die Einwilligung ist freiwillig. Sie können sie jederzeit unter „Cookie-Einstellungen“ für die Zukunft widerrufen.'];
        $text[] = ['absatz', 'Ihre Entscheidung speichern wir in dem Cookie „' . COOKIE_WAHL . '“ für ' . COOKIE_WAHL_TAGE . ' Tage auf Ihrem Gerät. Das ist nötig, damit wir sie beachten können (§ 25 Abs. 2 Nr. 2 TDDDG, Art. 6 Abs. 1 Buchst. f DSGVO). Unser berechtigtes Interesse ist, Ihre Entscheidung einzuhalten und Sie nicht auf jeder Seite neu zu fragen.'];
    }
    return $text;
}

/** Absätze zu einem Dienst aus design/dienste.php für die Datenschutzerklärung. */
function dienst_beschreibung(array $dienst): array
{
    $notwendig = $dienst['gruppe'] === 'notwendig';
    $text = [
        ['absatz', "Zweck: {$dienst['zweck']}\nVerarbeitete Daten: {$dienst['daten']}\nAnbieter: {$dienst['anbieter']}"],
        ['absatz', $notwendig
            ? 'Der Dienst ist für die Funktion dieser Website nötig. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist, Ihnen diese Funktion anzubieten.'
                . ($dienst['cookies'] ? ' Für das Speichern auf Ihrem Gerät gilt § 25 Abs. 2 Nr. 2 TDDDG.' : '')
            : 'Der Dienst wird erst nach Ihrer Einwilligung geladen (Art. 6 Abs. 1 Buchst. a DSGVO, § 25 Abs. 1 TDDDG). Sie können sie jederzeit unter „Cookie-Einstellungen“ für die Zukunft widerrufen.'],
    ];
    $drittland = [
        '' => '',
        'angemessen' => 'Dabei können Daten in Länder außerhalb der Europäischen Union und des Europäischen Wirtschaftsraums übertragen werden. Grundlage dafür ist ein Angemessenheitsbeschluss der Europäischen Kommission (Art. 45 DSGVO), bei Empfängern in den USA der Beschluss zum EU-US Data Privacy Framework.',
        'klauseln' => 'Dabei können Daten in Länder außerhalb der Europäischen Union und des Europäischen Wirtschaftsraums übertragen werden. Grundlage dafür sind die Standardvertragsklauseln der Europäischen Kommission (Art. 46 DSGVO). Eine Kopie erhalten Sie auf Anfrage bei uns.',
    ][$dienst['drittland']];
    $mehr = $dienst['datenschutz'] !== '' ? 'Mehr dazu: ' . $dienst['datenschutz'] : '';
    if ($drittland . $mehr !== '') {
        $text[] = ['absatz', trim($drittland . ' ' . $mehr)];
    }
    return $text;
}

/* ---------- Cookie-Seite ---------- */

function cookies_deutschland(): array
{
    $text = [['absatz', 'Cookies sind kleine Dateien, die eine Website auf Ihrem Gerät speichert. Ähnlich arbeiten andere Speicher im Browser. Hier steht, was diese Website nutzt.']];
    if (dienste_mit_einwilligung()) {
        $text[] = ['absatz', 'Alles, was nicht notwendig ist, laden wir erst nach Ihrer Zustimmung. Sie können Ihre Entscheidung jederzeit unter „Cookie-Einstellungen“ ändern oder widerrufen.'];
    }
    foreach (DIENST_GRUPPEN as $gruppe => [$name, $erklaerung]) {
        $eintraege = array_filter(dienste(), fn (array $dienst): bool => $dienst['gruppe'] === $gruppe);
        if (!$eintraege && $gruppe !== 'notwendig') {
            continue;
        }
        array_push($text, ['titel', $name], ['absatz', $erklaerung]);
        if ($gruppe === 'notwendig') {
            $eigene = dienste_mit_einwilligung() ? [COOKIE_WAHL . ': Merkt sich Ihre Entscheidung zu Cookies. Dauer: ' . COOKIE_WAHL_TAGE . ' Tage.'] : [];
            if (geschuetzte_seiten()) {
                $eigene[] = SCHUTZ_COOKIE . '…: Merkt sich, dass Sie das Passwort einer geschützten Seite eingegeben haben. Dauer: bis Sie den Browser schließen.';
            }
            if (kundenbereich_aktiv()) {
                $eigene[] = KUNDENCODE_COOKIE . ': Gehört zu dem Code, mit dem Sie sich im Kundenbereich anmelden. Dauer: ' . KUNDENCODE_MINUTEN . ' Minuten.';
                $eigene[] = KUNDENBEREICH_COOKIE . ': Merkt sich, dass Sie im Kundenbereich angemeldet sind. Dauer: bis Sie den Browser schließen oder, wenn Sie angemeldet bleiben möchten, ' . KUNDENSITZUNG_TAGE . ' Tage.';
            }
            array_push($text, ['wichtig', 'Diese Website'], ['liste', [...$eigene, 'Anmeldung im Verwaltungsbereich: Nur wer sich dort anmeldet, erhält dafür notwendige Cookies.']]);
        }
        foreach ($eintraege as $dienst) {
            array_push(
                $text,
                ['wichtig', $dienst['name']],
                ['absatz', "Anbieter: {$dienst['anbieter']}\nZweck: {$dienst['zweck']}\nVerarbeitete Daten: {$dienst['daten']}"
                    . ($dienst['drittland'] !== '' ? "\nÜbertragung in Länder außerhalb der EU: möglich" : '')
                    . ($dienst['datenschutz'] !== '' ? "\nDatenschutz beim Anbieter: " . $dienst['datenschutz'] : '')],
                $dienst['cookies']
                    ? ['liste', array_map(fn (array $c): string => "$c[0]: $c[2]. Dauer: $c[1].", $dienst['cookies'])]
                    : ['absatz', 'Dieser Dienst speichert nach unserer Kenntnis nichts auf Ihrem Gerät.']
            );
        }
    }
    $text[] = ['absatz', 'Welche Rechte Sie haben und wie wir Daten verarbeiten, steht in unserer Datenschutzerklärung.'];
    return $text;
}

/** Nur wenn die Kundenverwaltung benutzt wird. */
function datenschutz_kunden(): array
{
    if (!abfrage('SELECT EXISTS (SELECT 1 FROM kunden)')->fetchColumn()) {
        return [];
    }
    return [
        ['titel', 'Verwaltung unserer Kontakte'],
        ['absatz', 'Wenn Sie mit uns zusammenarbeiten oder sich dafür interessieren, speichern wir Ihre Angaben in einer Verwaltung auf unserem Webserver. Dazu gehören Name, Anschrift und Kontaktdaten, Notizen zur Zusammenarbeit, ausgetauschte Dateien und Angaben zu Verträgen. Wenn Sie uns über ein Formular schreiben, können wir Ihre Nachricht dorthin übernehmen. Dort bleibt sie so lange gespeichert wie die übrigen Angaben.'],
        ['absatz', 'Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO, wenn es um einen Vertrag oder dessen Vorbereitung geht, Art. 6 Abs. 1 Buchst. c DSGVO, soweit wir Unterlagen gesetzlich aufbewahren müssen, sonst Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist die geordnete Verwaltung unserer Kontakte. Wir löschen die Angaben, sobald sie dafür nicht mehr gebraucht werden und keine gesetzlichen Aufbewahrungspflichten entgegenstehen. In den Sicherungen auf dem Webserver sind sie danach noch höchstens ' . (SICHERUNG_TAGE + 1) . ' Tage enthalten.'],
        ...(abfrage('SELECT EXISTS (SELECT 1 FROM rechnungen) OR EXISTS (SELECT 1 FROM vertraege WHERE rechnung_an = 1)')->fetchColumn() ? [['absatz', 'Für Verträge schreiben wir Rechnungen und halten fest, wann sie bezahlt wurden. Rechnungen müssen wir ' . RECHNUNG_JAHRE . ' Jahre aufbewahren, gerechnet ab dem Ende des Jahres, in dem sie ausgestellt wurden (§ 14b UStG). Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b und c DSGVO.']] : []),
        ...(stripe_benutzt() ? [['absatz', 'Haben Sie das automatische Abbuchen eingerichtet, wickelt es unser Zahlungsdienstleister Stripe ab (Stripe Payments Europe, Limited, 1 Grand Canal Street Lower, Grand Canal Dock, Dublin, D02 H210, Irland). Ihre Konto- oder Kartendaten geben Sie direkt dort ein. Wir übermitteln Ihren Namen, Ihre E-Mail-Adresse, Kunden- und Rechnungsnummer und den Betrag und erhalten die Art und die letzten vier Ziffern Ihres Zahlungsmittels sowie die Angabe, ob die Zahlung geklappt hat. Stripe kann Daten auch in die USA übermitteln und stützt sich dafür auf den Angemessenheitsbeschluss zum EU-US-Datenschutzrahmen und auf Standardvertragsklauseln. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO. Mehr dazu: https://stripe.com/de/privacy']] : []),
    ];
}

/** Nur, wenn der Kundenbereich auf der Website eingeschaltet ist. */
function datenschutz_kundenbereich(): array
{
    if (!kundenbereich_aktiv()) {
        return [];
    }
    $teile = array_intersect_key(['rechnungen' => 'Rechnungen', 'termine' => 'Termine', 'dateien' => 'freigegebene Dateien', 'nachrichten' => 'Nachrichten', 'daten' => 'Ihre Kontaktdaten'], kundenbereich_teile());
    return [
        ['titel', 'Kundenbereich'],
        ['absatz', 'Auf Einladung können Sie sich auf unserer Website in einem geschützten Bereich anmelden. Dort sehen Sie Ihre Verträge' . ($teile ? ', ' . implode(', ', $teile) : '')
            . ' und können Verträge kündigen. Für die Anmeldung schicken wir Ihnen einen Code per E-Mail. Wir speichern Ihre E-Mail-Adresse, den Zeitpunkt der letzten Anmeldung und alles, was Sie dort eingeben. Bei jeder Anforderung eines Codes speichern wir außerdem kurzzeitig die eingegebene E-Mail-Adresse und Ihre IP-Adresse in verschlüsselter Form, um Missbrauch abzuwehren.'],
        ['absatz', 'Reichen Sie eine Kündigung ein, speichern wir ihren Inhalt mit Datum und Uhrzeit und bestätigen Ihnen den Eingang per E-Mail. Das brauchen wir als Nachweis.'],
        ['absatz', 'Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO, für die Abwehr von Missbrauch und den Nachweis von Kündigungen Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist ein sicherer Zugang und die Dokumentation von Erklärungen. Wir löschen die Angaben zusammen mit Ihren übrigen Angaben in unserer Verwaltung, soweit keine gesetzlichen Aufbewahrungspflichten entgegenstehen.'],
    ];
}

/** Nur, wenn Besucher Termine anfragen können. */
function datenschutz_termine(): array
{
    if (terminseite() === null || !terminarten(true)) {
        return [];
    }
    $frist = TERMIN_FRISTEN[einstellung('termin_frist')] ?? 12;
    $mail = mail_einstellungen() !== null;
    $text = [
        ['titel', 'Terminanfragen'],
        ['absatz', 'Wenn Sie auf unserer Website einen Termin anfragen, speichern wir den gewünschten Zeitpunkt, die Art des Termins, Ihren Namen, Ihre E-Mail-Adresse und, soweit Sie sie angeben, Ihre Telefonnummer und Ihre Nachricht. Die Pflichtfelder sind gekennzeichnet. Ohne diese Angaben können wir den Termin nicht vereinbaren.'
            . ($mail ? ' Bestätigung, Änderungen und Absage schicken wir Ihnen per E-Mail' . (einstellung('termin_erinnerung') === '1' ? ', ebenso eine Erinnerung vor dem Termin' : '') . '. Über einen persönlichen Link in der Bestätigung können Sie den Termin absagen oder um einen anderen Zeitpunkt bitten.' : '')],
    ];
    if (array_filter(array_column(kalender_alle(), 'abo'))) {
        $text[] = ['absatz', 'Damit wir unsere Termine auch unterwegs sehen, übertragen wir Zeitpunkt, Art des Termins und Ihren Namen an unsere Kalender-App. Je nach App erhält auch deren Anbieter diese Angaben.'];
    }
    $text[] = ['absatz', 'Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO, wenn es um einen Vertrag oder dessen Vorbereitung geht, sonst Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist die Vereinbarung und Organisation von Terminen. Wir löschen die Angaben ' . $frist . ' Monate nach dem Termin. In den Sicherungen auf dem Webserver sind sie danach noch höchstens ' . (SICHERUNG_TAGE + 1) . ' Tage enthalten.'];
    return $text;
}

/** Erkennt die Formulare aus dem Design und ob Nachrichten auch per E-Mail verschickt werden. */
function datenschutz_formulare(): array
{
    $text = [];
    foreach (formulare() as $formular) {
        $pflicht = $freiwillig = [];
        foreach ($formular['felder'] as $feld) {
            if ($feld['pflicht'] ?? false) {
                $pflicht[] = $feld[0];
            } else {
                $freiwillig[] = $feld[0];
            }
        }
        array_push(
            $text,
            ['titel', $formular['name']],
            ['absatz', 'Über dieses Formular können Sie uns eine Nachricht schicken.'
                . ($pflicht ? ' Notwendig sind: ' . implode(', ', $pflicht) . '. Ohne diese Angaben können wir die Nachricht nicht annehmen.' : '')
                . ($freiwillig ? ' Freiwillig sind: ' . implode(', ', $freiwillig) . '.' : '')
                . ' Wir speichern auch, wann und von welcher Seite aus die Nachricht abgeschickt wurde.']
        );
    }
    if (!$text) {
        return [];
    }
    $versand = mail_einstellungen() === null ? '' : ' Zusätzlich erhalten wir eine Kopie per E-Mail.'
        . (einstellung('mailanbieter') !== '' ? " Das Postfach liegt bei diesem Anbieter:\n" . einstellung('mailanbieter') : '');
    $bestaetigung = mail_einstellungen() !== null && einstellung('bestaetigung_an') === '1'
        ? "\nWenn Sie Ihre E-Mail-Adresse angeben, schicken wir Ihnen automatisch eine Bestätigung, dass Ihre Nachricht angekommen ist." : '';
    array_push(
        $text,
        ['titel', 'Umgang mit Nachrichten aus Formularen'],
        ['absatz', 'Nachrichten werden auf unserem Webserver gespeichert.' . $versand . $bestaetigung],
        ['absatz', 'Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. b DSGVO, wenn es um einen Vertrag oder dessen Vorbereitung geht, sonst Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist die Beantwortung von Anfragen. Wir löschen die Nachrichten, sobald Ihr Anliegen erledigt ist und keine gesetzlichen Aufbewahrungspflichten entgegenstehen.'
            . (isset(ANFRAGEN_FRISTEN[einstellung('anfragen_frist')]) ? ' Auf dem Webserver werden sie spätestens nach ' . ANFRAGEN_FRISTEN[einstellung('anfragen_frist')] . ' Monaten automatisch gelöscht.' : '')
            . ' In den Sicherungen auf dem Webserver sind sie danach noch höchstens ' . (SICHERUNG_TAGE + 1) . ' Tage enthalten.'],
        ['absatz', 'Zum Schutz vor massenhaft verschickten Nachrichten speichern wir beim Absenden eine verschlüsselte Kennung Ihrer IP-Adresse. Sie wird nach einer Stunde nicht mehr verwendet und bei der nächsten eingehenden Nachricht gelöscht. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist der Schutz vor Missbrauch.']
    );
    return $text;
}

function datenschutz_dienste(): array
{
    $text = [];
    foreach (dienste() as $dienst) {
        array_push($text, ['titel', $dienst['name']], ...dienst_beschreibung($dienst));
    }
    $netzwerke = array_filter([
        'Instagram (Meta Platforms Ireland Limited, Merrion Road, Dublin 4, D04 X2K5, Irland)' => einstellung('instagram'),
        'Facebook (Meta Platforms Ireland Limited, Merrion Road, Dublin 4, D04 X2K5, Irland)' => einstellung('facebook'),
        'LinkedIn (LinkedIn Ireland Unlimited Company, Wilton Place, Dublin 2, Irland)' => einstellung('linkedin'),
    ]);
    if ($netzwerke) {
        array_push(
            $text,
            ['titel', 'Profile in sozialen Netzwerken'],
            ['absatz', 'Wir haben Profile in diesen Netzwerken:'],
            ['liste', array_keys($netzwerke)],
            ['absatz', 'Auf dieser Website verlinken wir sie nur. Beim bloßen Besuch unserer Website werden keine Daten an die Netzwerke übertragen. Wenn Sie ein Profil besuchen, verarbeitet das Netzwerk Ihre Daten nach seinen eigenen Regeln. Für Besucherstatistiken unserer Profile können wir gemeinsam mit dem Netzwerk verantwortlich sein (Art. 26 DSGVO). Wenn Sie uns dort schreiben, verwenden wir Ihre Angaben, um zu antworten. Rechtsgrundlage ist Art. 6 Abs. 1 Buchst. f DSGVO. Unser berechtigtes Interesse ist der Austausch mit Interessierten.']
        );
    }
    return $text;
}
