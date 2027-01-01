# Ein Frontend für WSMB-Digital bauen

Dieses Handbuch ist für alle, die das Frontend einer Kundenwebsite bauen, vor allem für Claude. Es gehört zum Kern und passt immer zur installierten Version. Was hier nicht steht, gibt es für das Design nicht.

## Grundsatz
- Das Backend liefert Daten und Funktionen. Aufbau, Texte und Aussehen stehen komplett im Design. Einzelne Texte und Listen kann das Design für den Kunden freigeben, siehe „Texte und Listen für den Kunden“.
- Geändert wird nur `public/design/`. **Der Kern bleibt unberührt.** Fehlt eine Funktion, dem Nutzer Bescheid geben, statt sie im Kern oder im Design nachzubauen.
- Im Design ist jedes HTML, CSS und JavaScript erlaubt. Schriften, Skripte und Bilder liegen lokal. Von fremden Servern kommt nur, was in `dienste.php` steht, siehe „Cookies, fremde Dienste und Plugins“.
- Kein direkter Zugriff auf Datenbank, `$_GET`, `$_POST` oder Cookies.

## Ablauf
1. `PROJEKT.md` lesen: Wer ist der Kunde, was ist besprochen?
2. Fehlende Angaben und Texte beim Nutzer erfragen. Keine Fakten, Preise, Kundenstimmen oder rechtlichen Angaben erfinden.
3. Mit dem Nutzer klären, was der Kunde später selbst ändern soll. Feste kleine Dinge (Preise, Team) unter `texte` freigeben, laufend Neues (Neuigkeiten, Stundenpläne, Dateien) als Inhaltsart in `inhalte.php` anlegen. Seiten in `seiten.php` festlegen, Formulare in `formulare.php`, dann `kopf.php`, `fuss.php`, die Seiten und `style.css` bauen. Das mitgelieferte Beispiel wird dabei ganz ersetzt.
4. Braucht die Website Videos, Karten, Statistik, Plugins oder Cookies: `php werkzeuge/dienste.php` ausführen und die Anleitung befolgen.
5. `php werkzeuge/bilder-verkleinern.php` ausführen, dann `php werkzeuge/design-pruefen.php` ausführen und alle Fehler beheben. Hinweise prüfen.
6. Im Browser ansehen: Handy und Desktop, mit und ohne Bilder, mit keinem, einem und vielen Einträgen, Formular mit Fehlern und nach dem Absenden.
7. Dem Nutzer die lokale Vorschau zeigen. Veröffentlicht wird erst nach seiner Freigabe.

## Dateien in `public/design/`
| Datei | Aufgabe |
| --- | --- |
| `seiten.php` | Liste aller Seiten mit Adresse, Bildern und freigegebenen Texten |
| `seiten/SCHLÜSSEL.php` | das komplette HTML einer Seite |
| `inhalte.php` | Inhaltsarten: was der Kunde laufend veröffentlicht (weglassen, wenn es keine gibt) |
| `inhalte/SCHLÜSSEL.php` | das komplette HTML der eigenen Seite eines Eintrags |
| `passwort.php` | optional: Seite, die nach dem Passwort einer geschützten Seite fragt |
| `formulare.php` | Formulare und ihre Felder (weglassen, wenn es keine gibt) |
| `dienste.php` | fremde Dienste, Plugins und Cookies (weglassen, wenn es keine gibt) |
| `nicht-gefunden.php` | Fehlerseite 404, Pflicht |
| `style.css` | Aussehen, wird von `kopfdaten()` eingebunden, Pflicht |
| `bilder/` | Bilder, die mit dem Design ausgeliefert werden |
| `kopf.php`, `fuss.php` | nur Vorschlag: gemeinsame Teile, die die Seiten selbst einbinden |

Weitere Ordner, z. B. `schriften/` oder `skripte/`, sind erlaubt. PHP-Dateien im Design kann niemand direkt aufrufen.

## Seiten: `seiten.php`
```php
return [
    'startseite' => [
        'name' => 'Startseite',          // Name im Backend
        'adresse' => '',                 // leer = Startseite, sonst z. B. 'ueber-uns'
        // 'unter' => 'leistungen',      // optional: Schlüssel der übergeordneten Seite, nicht bei der Startseite
        'titel' => 'Holzofenpizza in Musterstadt', // optional: anfänglicher Seitentitel
        'beschreibung' => '…',           // optional: anfängliche Beschreibung für Google
        'google' => true,                // optional: false nimmt die Seite anfangs von Google aus
        'medien' => [                    // jedes Bild und Logo im Inhalt der Seite
            'titelbild' => ['name' => 'Titelbild', 'datei' => 'ofen.webp', 'alt' => 'Pizza im Holzofen'],
        ],
        // 'texte' => […]                // optional: siehe „Texte und Listen für den Kunden“
    ],
];
```
- Gehört eine Seite unter eine andere, `unter` eintragen. Ohne Angabe liegt sie direkt unter der Startseite. Das Backend zeigt die Seiten danach als Baum. Auf Adresse und Menü der Website hat es keinen Einfluss.
- Adressen: nur `a-z`, `0-9` und `-`, ohne Schrägstrich. Links immer als `/adresse`.
- **Den Schlüssel nie ändern**, wenn die Website online ist. Daran hängen Besucherzahlen, Titel und ausgetauschte Bilder. Name und Adresse dürfen sich ändern.
- Titel, Beschreibung und Google-Schalter kann der Kunde im Backend überschreiben. Dann gilt sein Wert.
- `impressum` und `datenschutz` mit genau diesen Adressen braucht praktisch jede Website, siehe „Rechtstexte“.
- `titel` und `beschreibung` für jede Seite passend zum Inhalt schreiben: Titel mit Firmenname höchstens 60 Zeichen, Beschreibung 70 bis 160, beides auf jeder Seite anders. Der SEO-Check im Backend prüft das.
- Sitemap, `robots.txt`, 404, Weiterleitungen (auch von alten Adressen) und Besucherzählung macht der Kern.

## Grundgerüst einer Seite
```php
<!doctype html>
<html lang="de">
<head>
<?php kopfdaten() ?>
</head>
<body>
<?php require __DIR__ . '/../kopf.php' ?>
<main>
    <h1>…</h1>
</main>
<?php require __DIR__ . '/../fuss.php' ?>
</body>
</html>
```
`kopfdaten()` gibt Zeichensatz, Viewport, Titel, Beschreibung, Google-Sperre, Vorschau beim Teilen (`og:…`), Firmenangaben für Google (JSON-LD), Tab-Symbol und `style.css` aus. Nichts davon selbst schreiben. Weitere Angaben, z. B. ein Skript aus dem Design, danach in den `<head>` setzen. Auf der 404-Seite `kopfdaten('Seite nicht gefunden')` verwenden.

## Funktionen
| Funktion | Ergebnis |
| --- | --- |
| `e($text)` | Text sicher für HTML. Für **jeden** Wert aus dem Backend verwenden |
| `einstellung('telefon')` | Angabe aus dem Backend als Text, leer wenn nicht ausgefüllt |
| `seitenbild('titelbild', 'klasse', 'gross', '100vw')` | fertiges `<img>` eines Platzes aus `seiten.php`. Optional: Klasse, Größe (`gross` bis 2000 px, `mittel` bis 1200, `klein` bis 600) und Anzeigebreite (`sizes`). Leer, wenn das Bild im Backend gelöscht wurde |
| `seitentext('vorstellung')` | freigegebener Text aus `seiten.php`, immer mit `e()` oder `absaetze()` ausgeben. Mit zweitem Wert der Text einer anderen Seite: `seitentext('hinweis', 'startseite')` |
| `seitenliste('preise')` | alle Einträge einer freigegebenen Liste, z. B. `[['name' => '…', 'preis' => '…'], …]`. Kann leer sein |
| `listenbild($eintrag['foto'], 'klasse', 'mittel', '15rem')` | `<img>` für ein Bild aus einer Liste, leer ohne Bild |
| `absaetze($text)` | mehrzeiliger Text als sichere `<p>`-Absätze |
| `menue_aktiv('kontakt')` | Attribut `aria-current="page"`, wenn diese Seite gerade offen ist |
| `inhalte('neuigkeiten')` | alle sichtbaren Einträge einer Inhaltsart aus `inhalte.php`. Mit zweitem Wert höchstens so viele. Kann leer sein |
| `inhalte_stelle('neuigkeiten', 'slider')` | Einträge für eine Stelle, so wie der Kunde sie im Backend eingestellt hat. Kann leer sein |
| `eintrag()` | der Eintrag, dessen eigene Seite offen ist, nur in `inhalte/` |
| `formatiert($text)` | Text aus einem Feld vom Typ `formatiert` als sicheres HTML, Zwischenüberschriften als `<h2>`. Mit zweitem Wert andere Ebene: `formatiert($text, 3)` |
| `kurztext($text, 160)` | Anfang eines Textes ohne Formatierung, mit `e()` ausgeben |
| `dateilink($eintrag['plan'], 'Stundenplan')` | fertiger `<a>` mit Art und Größe der Datei. Optional: Klasse. Leer ohne Datei |
| `dateiadresse($eintrag['plan'])` | nur die Adresse der Datei, mit `e()` ausgeben |
| `datum_text($eintrag['tag'])` | aus `2026-01-31` wird „31. Januar 2026“ |
| `passwort_formular()` | Eingabe des Passworts, nur in `passwort.php` |
| `formular('kontakt')` | komplettes Formular, nach dem Absenden der Dank |
| `terminbuchung()` | komplette Terminbuchung mit freien Zeiten und Formular, nur auf der Seite mit `'termine' => true` |
| `kundenbereich()` | kompletter Kundenbereich mit Anmeldung, nur auf der Seite mit `'kundenbereich' => true` |
| `kundenbereich_aktiv()` | `true`, wenn der Kundenbereich eingeschaltet ist. Links darauf nur dann zeigen |
| `rechtstext('impressum')`, `rechtstext('datenschutz')` | fertiger Rechtstext aus dem Backend, ohne `<h1>` |
| `rechtstext('cookies')` | fertiger Text für die Cookie-Seite |
| `rechtstext('barrierefreiheit')` | fertige Angaben zur Barrierefreiheit, nur wenn sie Pflicht sind, siehe „Rechtstexte“ |
| `cookie_banner()`, `cookie_link()` | Cookie-Banner und Link „Cookie-Einstellungen“. Beide leer, solange kein Dienst eine Zustimmung braucht |
| `dienst_inhalt('youtube', 'https://…', 'Titel')` | Video, Karte oder anderer eingebetteter Inhalt, vor der Zustimmung ein Platzhalter |
| `dienst_erlaubt('buchung')` | `true`, wenn ein Dienst gerade geladen werden darf |
| `bild_finden(einstellung('logo'))` | Logo aus dem Backend oder `null` |
| `bild_html($bild, 'klein', 'klasse')` | `<img>` für so ein Bild |

### Einstellungen
- Firma: `firmenname`, `slogan`, `inhaber`
- Kontakt: `email`, `telefon`, `strasse`, `plz`, `ort`, `land`, `oeffnungszeiten` (mehrzeilig, mit `nl2br(e(…))` ausgeben)
- Social Media: `instagram`, `facebook`, `linkedin` (ganze Adressen)

Firmendaten nie fest ins HTML schreiben, sonst ändert der Kunde sie im Backend vergeblich. Alles kann leer sein, deshalb immer prüfen:
```php
<?php if (einstellung('telefon') !== ''): ?>
<a href="tel:<?= e(preg_replace('/[^+0-9]/', '', einstellung('telefon'))) ?>"><?= e(einstellung('telefon')) ?></a>
<?php endif; ?>
```

### Logo
Im Kopf immer das Logo aus dem Backend zeigen, ohne Logo den Firmennamen:
```php
<?php $logo = bild_finden(einstellung('logo')) ?>
<a href="/"><?= $logo ? bild_html(['alt' => einstellung('firmenname')] + $logo, 'klein', 'logo') : e(einstellung('firmenname')) ?></a>
```

### Bilder
Der Kunde kann jedes Bild aus `seiten.php` austauschen oder löschen. Deshalb:
- Jedes inhaltliche Bild eintragen und nur mit `seitenbild()` ausgeben, nie als eigenes `<img>`.
- Andere Seitenverhältnisse aushalten, z. B. mit `object-fit: cover` und `aspect-ratio`.
- Ohne Bild muss die Seite auch gut aussehen: `<?php if ($bild = seitenbild('titelbild')): ?> … <?= $bild ?> … <?php endif; ?>`
- Reiner Schmuck darf direkt ins CSS.
- `seitenbild()` lädt Bilder erst beim Scrollen. Bilder als WebP oder JPG in höchstens 2000 px Breite ablegen.

### Bildgrößen für Handys
Große Bilder gibt es in mehreren Größen, der Browser lädt von selbst die passende.
- Bilder aus dem Backend verkleinert der Kern. Für Bilder in `bilder/` nach jeder Änderung `php werkzeuge/bilder-verkleinern.php` ausführen. Es legt z. B. `ofen-600.webp` und `ofen-1200.webp` an. Sie gehören mit ins Repository, aber nicht in `seiten.php`.
- Steht ein Bild nicht über die ganze Breite, die Anzeigebreite angeben, sonst lädt der Browser zu viel: `seitenbild('titelbild', sizes: '(min-width: 60rem) 50vw, 100vw')`.

## Texte und Listen für den Kunden
Nur was hier freigegeben ist, kann der Kunde im Backend ändern. Aufbau und Aussehen bleiben im Design. In `seiten.php` bei der Seite:
```php
'texte' => [
    'hinweis' => ['Hinweis über der Karte', 'mehrzeilig', 'standard' => 'Dienstags Ruhetag.', 'hilfe' => 'Leer lassen, um ihn auszublenden.'],
    'preise' => ['Preise', 'liste', 'felder' => [
        'name' => ['Gericht', 'text', 'pflicht' => true],
        'preis' => ['Preis', 'text', 'hilfe' => 'Zum Beispiel 9,50 €'],
        'foto' => ['Foto', 'bild'],
    ], 'standard' => [
        ['name' => 'Margherita', 'preis' => '9,50 €'],
    ]],
],
```
- Aufbau: `'feld' => ['Name im Backend', Typ, weitere Angaben]`. Feldnamen nur aus `a-z`, `0-9` und `_`, in Listen nicht `id`.
- Typen: `text`, `mehrzeilig`, `email`, `telefon`, `url`, `auswahl` (mit `optionen`), `datum` (kommt als JJJJ-MM-TT), `schalter` (`'1'` oder `'0'`) und `liste`. Nur in Listen auch `bild`. Einzelne Bilder gehören in `medien`.
- Weitere Angaben: `standard` (gilt, bis der Kunde etwas ändert), `hilfe`, `pflicht`, `max` (Zeichen, sonst 200, bei `mehrzeilig` 2000).
- Standardtexte sind echte Texte, keine erfundenen Angaben. Was noch fehlt, leer lassen.
- **Feldnamen nie ändern**, wenn die Website online ist, sonst geht der Text des Kunden verloren.
- Alles kann leer oder viel länger sein als gedacht. Überschriften und Kästen dann weglassen:
```php
<?php if ($preise = seitenliste('preise')): ?>
<h2>Preise</h2>
<ul>
<?php foreach ($preise as $gericht): ?>
    <li><?= listenbild($gericht['foto'], groesse: 'mittel', sizes: '10rem') ?><?= e($gericht['name']) ?> <?= e($gericht['preis']) ?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
```
- Sparsam freigeben: nur, was sich wirklich regelmäßig ändert. Überschriften und Werbetexte bleiben im Design. Telefon, Adresse und Öffnungszeiten stehen schon in den Einstellungen.

## Inhalte, die der Kunde veröffentlicht: `inhalte.php`
Für alles, was laufend dazukommt oder sich ändert: Neuigkeiten, Veranstaltungen, Stundenpläne, Speisekarten als PDF, Stellenangebote. Jede Inhaltsart erscheint im Backend von selbst unter „Inhalte“, mit genau diesen Feldern. Kleine feste Listen, z. B. Preise oder Team, gehören weiter zu `texte`.
```php
return [
    'neuigkeiten' => [
        'name' => 'Neuigkeiten',         // Name im Backend unter „Inhalte“
        'eintrag' => 'Neuigkeit',        // optional: ein einzelner Eintrag
        'hilfe' => 'Veranstaltungen und Termine der Schule.', // optional: Hinweis für den Kunden
        'seite' => 'neuigkeiten',        // Schlüssel der Seite aus seiten.php, auf der die Einträge stehen
        'eigene_seite' => true,          // optional: jeder Eintrag bekommt eine Seite, z. B. /neuigkeiten/sommerfest
        'sortierung' => 'neueste',       // optional: 'neueste', 'hand' (Kunde sortiert) oder ein Datumsfeld (nächster Termin zuerst)
        'ablauf' => 'tag',               // optional: Datumsfeld, nach diesem Tag verschwindet der Eintrag von selbst
        'felder' => [
            'titel' => ['Titel', 'text', 'pflicht' => true],
            'tag' => ['Datum der Veranstaltung', 'datum'],
            'text' => ['Text', 'formatiert', 'pflicht' => true],
            'bild' => ['Bild', 'bild'],
        ],
        'stellen' => [                   // optional: weitere Orte, an denen Einträge erscheinen
            'slider' => ['name' => 'Slider auf der Startseite', 'anzahl' => 5],
        ],
    ],
    'stundenplaene' => [
        'name' => 'Stundenpläne',
        'seite' => 'stundenplaene',
        'sortierung' => 'hand',
        'felder' => [
            'klasse' => ['Klasse', 'text', 'pflicht' => true],
            'stand' => ['Gültig ab', 'datum'],
            'plan' => ['Stundenplan', 'datei', 'pflicht' => true],
        ],
    ],
];
```
- Felder wie bei den Listen, zusätzlich `formatiert` (längerer Text mit Zwischenüberschriften, Listen, fett und Links) und `datei`. Das **erste Feld** ist die Überschrift: Typ `text` oder `auswahl`, mit `pflicht`.
- Nicht erlaubte Feldnamen: `id`, `adresse`, `seit`, `stand`. Diese vier Angaben hat jeder Eintrag von selbst: `adresse` für Links, `seit` (veröffentlicht am) und `stand` (zuletzt geändert) für `datum_text()`.
- **Schlüssel und Feldnamen nie ändern**, wenn die Website online ist. Fehlt eine Inhaltsart im Design, bleiben ihre Einträge gespeichert und sind nur nicht zu sehen.
- Entwürfe, Vorschau, Zeitplan, Löschen, Adressen, Sitemap, Titel für Google und Besucherzahlen macht der Kern. Der Administrator muss jede neue Inhaltsart erst unter „Benutzer“ für den Kunden freigeben.

Ausgabe auf der Seite:
```php
<?php foreach (inhalte('stundenplaene') as $eintrag): ?>
<li><?= dateilink($eintrag['plan'], $eintrag['klasse']) ?></li>
<?php endforeach; ?>
```
Bilder mit `listenbild($eintrag['bild'])`, alles andere mit `e()`, `absaetze()` oder `formatiert()`. Bei `eigene_seite` steht das HTML in `inhalte/neuigkeiten.php`, aufgebaut wie jede Seite, mit `$eintrag = eintrag()` und der Überschrift in `<h1>`.

**Stellen:** Bei jedem Eintrag kann der Kunde ankreuzen, ob er dort erscheint. Mit `'auswahl' => false` erscheinen immer die ersten Einträge der Liste. An, aus und Anzahl stellt der Kunde im Backend ein. Liefert `inhalte_stelle()` nichts, den ganzen Bereich samt Überschrift weglassen. Ein Slider muss auch ohne JavaScript, mit Tastatur und mit nur einem Eintrag funktionieren und darf nicht von selbst weiterlaufen.

**Dateien** liegen geschützt auf dem Server. Links nur mit `dateilink()` oder `dateiadresse()` bauen. Der Link bleibt gleich, wenn der Kunde die Datei austauscht.

**Passwortschutz:** Der Kunde kann im Backend jede Seite außer Startseite und Rechtstexten mit einem Passwort schützen, samt Einträgen und Dateien. Das Design braucht dafür nichts zu tun. Mit `passwort.php` sieht die Abfrage aus wie die Website: aufgebaut wie `nicht-gefunden.php`, mit `<h1><?= e(aktuelle_seite()['name']) ?></h1>` und `<?= passwort_formular() ?>`.

## Formulare: `formulare.php`
```php
return [
    'kontakt' => [
        'name' => 'Kontaktformular',     // Name im Backend
        'knopf' => 'Nachricht senden',   // optional
        'danke' => 'Danke! Wir melden uns bald.', // optional
        'felder' => [
            'name' => ['Name', 'text', 'pflicht' => true, 'autocomplete' => 'name'],
            'email' => ['E-Mail', 'email', 'pflicht' => true],
            'tag' => ['Wunschtermin', 'datum'],
            'personen' => ['Personen', 'auswahl', 'optionen' => ['1–2', '3–4', '5 oder mehr']],
            'nachricht' => ['Nachricht', 'mehrzeilig', 'pflicht' => true],
        ],
    ],
];
```
- Feldtypen: `text`, `mehrzeilig`, `email`, `telefon`, `url`, `auswahl`, `datum`, `schalter` (Häkchen).
- Weitere Angaben je Feld: `pflicht`, `hilfe`, `max` (Zeichen), `autocomplete`, bei `auswahl` `optionen`.
- Ausgabe in der Seite: `<?= formular('kontakt') ?>`, jedes Formular höchstens einmal pro Seite. Kein eigenes `<form>` bauen.
- Prüfen, Spamschutz, Speichern unter „Anfragen“ und Benachrichtigen erledigt der Kern. Alles funktioniert ohne JavaScript.
- Ein E-Mail-Feld einbauen, sonst kann der Kunde nicht per Klick antworten und keine Eingangsbestätigung verschicken. Nur abfragen, was wirklich gebraucht wird.
- Neben das Formular gehört ein Link zur Datenschutzerklärung.

Klassen für das Aussehen: `.formular`, darin `.feld` (zusätzlich `.feld-text`, `.feld-schalter` usw.), `label`, `.freiwillig`, `.hilfe`, `.feldfehler`, `[aria-invalid]`, `button`. Meldung oben: `.formular-fehler`. Nach dem Absenden: `.formular-danke`.

## Termine
Sollen Besucher Termine anfragen können, bekommt genau eine Seite in `seiten.php` die Angabe `'termine' => true` und gibt an der gewünschten Stelle die Buchung aus:
```php
'termine' => ['name' => 'Termin anfragen', 'adresse' => 'termine', 'termine' => true],
```
```php
<h1>Termin anfragen</h1>
<?= terminbuchung() ?>
```
- Terminarten, Dauer und freie Zeiten legt der Kunde im Backend unter „Termine“ an. Nichts davon ins Design schreiben. Solange es keine gibt, steht dort ein kurzer Hinweis.
- Jede Buchung ist erst eine Anfrage. Der Besucher bekommt die Bestätigung per E-Mail, sobald sie jemand im Backend bestätigt hat. Auf der Seite deshalb nie schreiben, dass ein Termin sofort gilt.
- Auf derselben Seite sagt der Besucher über den Link aus der E-Mail ab oder bittet um einen anderen Zeitpunkt. Der Baustein braucht deshalb Platz und gehört nicht in einen schmalen Kasten.
- Alles funktioniert ohne JavaScript. Von anderen Seiten einfach mit `/termine` verlinken. Daneben gehört ein Link zur Datenschutzerklärung.
- Ohne diese Seite benutzt der Kunde nur den Kalender im Backend.

Klassen für das Aussehen: `.terminbuchung`, darin `.terminarten` (Liste), `.terminangabe` (Dauer und Ort), `.terminwahl` (was schon gewählt ist), `.terminkalender` (Auswahl der Person), `.termintage` (pro Tag eine `section` mit `h3` und `ul`, jede Zeit ein Link, darin `.uhr`), `.terminblaettern`, `.terminabsage`. Eingaben und Meldungen haben dieselben Klassen wie Formulare.

## Kundenbereich
Sollen sich Kunden anmelden und zum Beispiel Verträge kündigen können, bekommt genau eine Seite in `seiten.php` die Angabe `'kundenbereich' => true` und gibt den Bereich aus:
```php
'kundenbereich' => ['name' => 'Kundenbereich', 'adresse' => 'kundenbereich', 'kundenbereich' => true],
```
```php
<h1>Kundenbereich</h1>
<?= kundenbereich() ?>
```
- Eingeschaltet wird er im Backend unter „Kunden“, „Kundenbereich“. Vorher steht auf der Seite nur ein kurzer Hinweis. Links darauf deshalb mit `<?php if (kundenbereich_aktiv()): ?>` umgeben.
- Anmeldung, Verträge, Kündigung, Rechnungen, Einrichten der Zahlung, Termine, Dateien, Nachrichten und Kontaktdaten macht der Kern. Nichts davon ins Design schreiben und nie eigene Abfragen von Kundendaten einbauen.
- Der Baustein braucht Platz und gehört nicht in einen schmalen Kasten. Alles funktioniert ohne JavaScript. Fremde Dienste gehören nicht auf diese Seite.
- Zum Gestalten im Backend der Vorschau eine Akte anlegen und dort „So sieht es der Kunde“ anklicken.
- Google zeigt die Seite nie. Daneben gehört ein Link zur Datenschutzerklärung.

Klassen für das Aussehen: `.kundenbereich`, darin `.kundenkopf` (Name und Abmelden), `.kundenwechsel`, `.kundenmenue` (Teile, `[aria-current]` ist offen), `.kundenliste` (Verträge, Rechnungen und Termine), `.kundenstand`, `.kundenangaben` (`dl`), `.kundenlinks`, `.kundendateien`, `.kundennachrichten` (darin `.antwort` und `.kundenangabe`), `.kundenansicht` (nur in der Ansicht aus dem Backend). Eingaben und Meldungen haben dieselben Klassen wie Formulare.

## Rechtstexte
Impressum und Datenschutzerklärung entstehen im Backend unter „Rechtliches“. Das Design baut nur die beiden Seiten drumherum:
```php
<h1>Impressum</h1>
<?= rechtstext('impressum') ?>
```
- **Nie selbst Rechtstexte schreiben, kürzen oder ergänzen.** Fehlt etwas, gibt es im Backend das Feld „Eigene Ergänzung“.
- Von jeder Seite aus auf beide verlinken, üblicherweise im Fuß. Der Text der Links heißt „Impressum“ und „Datenschutz“.
- Ausgabe: `<div class="rechtstext">` mit `<h2>`, `<p>`, `<ul>` und `<a>`. Lange Wörter umbrechen lassen (`overflow-wrap: anywhere`).
- Vor der ersten Übernahme im Backend steht dort nur ein Platzhalter.

**Barrierefreiheit:** Können Verbraucher auf der Website etwas kaufen, buchen oder Termine anfragen, den Nutzer fragen, ob sie barrierefrei sein muss. Ausgewählt wird das im Backend unter „Rechtliches“. Nur bei „Ja“ eine weitere Seite anlegen: Name „Barrierefreiheit“, Adresse `barrierefreiheit`, Inhalt `<h1>Barrierefreiheit</h1>` und `<?= rechtstext('barrierefreiheit') ?>`, dazu ein Link neben Impressum und Datenschutz. Ob die Website die Anforderungen wirklich erfüllt, muss jemand prüfen. `design-pruefen.php` reicht dafür nicht.

## Cookies, fremde Dienste und Plugins
Alles, was fremde Server einbindet oder auf dem Gerät des Besuchers etwas speichert, steht in `public/design/dienste.php`. Daraus macht der Kern Banner, Cookie-Seite, Datenschutzerklärung und die Sperre im Browser.

**Vor jedem Einbau und nach jeder Änderung daran ausführen:**

    php werkzeuge/dienste.php

Das zeigt den aktuellen Stand, was nicht eingetragen ist, was Banner und Cookie-Seite dieser Website enthalten müssen und wie ein neuer Eintrag aussieht. Die Anleitung passt immer zum aktuellen Design und gilt zusätzlich zu diesem Handbuch.

- Nicht eingetragene Server blockiert der Browser. Den Dienst dann eintragen, nie die Sperre umgehen.
- Schickt der Nutzer eine Anleitung aus dem Backend („Cookies und Dienste“), diese verwenden. Sie enthält zusätzlich, was auf der echten Website blockiert wurde.
- `cookie_link()` und `cookie_banner()` immer schon in den Fuß setzen, auch ohne Dienste.
- Keine eigenen Banner oder fertigen Cookie-Plugins einbauen.

## Qualität
- Eine `<h1>` pro Seite, sinnvolle Reihenfolge der Überschriften, `<header>`, `<nav>`, `<main>`, `<footer>`.
- Auf 360 px Breite ohne seitliches Scrollen. Menü auch per Tastatur bedienbar, Fokus sichtbar, Kontrast mindestens 4,5:1.
- Bewegung nur mit `@media (prefers-reduced-motion: no-preference)`.
- Die Website muss ohne JavaScript lesbar sein.
- Cookies, Tracking, eingebettete Karten und Videos nur nach Rücksprache.
