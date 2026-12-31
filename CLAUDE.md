# WSMB-Digital

Eigenes Backend für Kundenwebsites, komplett selbst entwickelt mit HTML, CSS, JavaScript und PHP. Es wird pro Kunde einmal bei Hostinger installiert und holt sich Updates danach selbst (Ablauf in `ANLEITUNG.md`).

Diese Datei gehört zum Kern und ist bei jedem Kunden gleich. Alles zu diesem Projekt steht in `PROJEKT.md`:

@PROJEKT.md

## Was ist zu tun?
- **Frontend bauen oder ändern:** zuerst `DESIGN.md` vollständig lesen und danach arbeiten. Nur `public/design/` ändern. Am Ende `php werkzeuge/design-pruefen.php` ausführen.
- **Backend ändern:** nur im Hauptprojekt (steht in `PROJEKT.md`), nie in einem Kundenprojekt. Dort würde das nächste Update die Änderung überschreiben. Die folgenden Abschnitte gelten dafür.

## Regeln
- Kein Framework, kein Page-Builder. Neue Abhängigkeiten nur nach Rücksprache.
- Texte auf Deutsch. Mit dem Nutzer Deutsch sprechen.
- Schriften und Skripte lokal einbinden, keine externen CDNs, kein Tracking ohne Rücksprache.
- Zugangsdaten nie committen. Sie liegen auf dem Server außerhalb von `public_html`.

## Kern und Design
- **Kern** (bei jedem Kunden gleich): `public/admin/`, `public/app/`, `public/assets/admin/`, `public/index.php`, `public/bild.php`, `public/.htaccess`, `werkzeuge/`, `ANLEITUNG.md`, `CLAUDE.md`, `DESIGN.md`, `NEUERUNGEN.md`. Updates ersetzen ihn komplett.
- **Projekt** (pro Kunde): `public/design/` und `PROJEKT.md`. Nur das liegt im Repository des Kunden. Den Kern holt dort `bash werkzeuge/kern-aktualisieren.sh`, vor jeder Arbeit am Design einmal ausführen.
- **Daten** (pro Kunde, nicht in Git): `daten/` neben `public`.
- Im Kern steht nichts, was nur für einen Kunden gilt: kein Firmenname, keine Domain. So etwas ist eine Einstellung oder gehört ins Design.
- Produktname, Version: `PRODUKT` und `VERSION` in `public/app/bootstrap.php`. Bei jeder Änderung am Kern die Version erhöhen.
- Kommt ein neuer Kernpfad dazu, ihn auch in `public/app/kernpfade.txt` eintragen.
- Neue Version veröffentlichen: `VERSION` erhöhen, in `NEUERUNGEN.md` oben einen Abschnitt in einfacher Sprache ergänzen, nach der Freigabe pushen und den Stand mit `vX.Y.Z` markieren. Erst die Markierung macht die Version für Kunden sichtbar. Eine veröffentlichte Markierung nie verschieben.

## Aufbau
- `public/app/bootstrap.php` lädt die Grundlagen, `frontend.php` gibt mit `kopfdaten()` den Kopf für jedes Design aus, `admin.php` ist für Adminseiten.
- Jede Adminseite beginnt mit `admin_starten()` und `anmeldung_verlangen()`. Jedes Formular braucht `csrf_feld()`.
- Kontoarten (`kontoart()` in `rechte.php`): Administrator (wir, sieht alles), Kundenadmin (`rolle` `redakteur` mit `leitet_team`, sieht die ganze Freigabe und verwaltet Mitarbeiter), Mitarbeiter (sieht aus der Freigabe nur, was in `rechte` steht). Die Freigabe gilt pro Website. Niemand vergibt mehr, als er selbst hat: Rechte aus Formularen nur mit `gewaehlte_bereiche()` lesen, fremde Konten nur mit `fremdes_konto_aendern()` ändern.
- `ist_admin()` ist in der Ansicht des Kunden false. Für Rechte immer diese Funktion nehmen, nie `rolle` direkt.
- Jede Seite eines Bereichs beginnt mit `anmeldung_verlangen(bereich: '…')`. Neue feste Menüpunkte links in `BEREICHE` (`public/app/rechte.php`) eintragen, neue immer mit `false`, der Administrator gibt sie frei. Daraus entstehen Menü, Sperre und Auswahl. Links in andere Bereiche nur mit `darf()` oder `darf_oeffnen()` zeigen.
- Hochladen und Herunterladen im Backend sind eigene Rechte (`ERLAUBNISSE` in `rechte.php`) und gelten zusätzlich zum Bereich. Jede neue Stelle im Backend, die etwas annimmt oder ausliefert, prüft `hochladen` oder `herunterladen` und blendet den Knopf sonst aus. Auf der Website haben sie keine Wirkung.
- Der Menüpunkt „Uploads“ heißt im Code `medien`. Er zeigt alle Bilder und die Dateien aus Einträgen, Letztere nur aus Inhaltsarten, die der Benutzer sehen darf.
- Updates (`public/app/update.php`, `kernwechsel.php`): Jedes Backend holt neue Versionen direkt aus dem offiziellen Repository, nur auf Klick, nie von selbst. Danach ruft es jede Seite auf und nimmt das Update zurück, wenn eine nicht mehr läuft. `kernwechsel.php` läuft bei jedem Aufruf als Erstes, auch mitten im Austausch: dort nichts aus anderen Dateien benutzen. Ein altes Backend spielt die neue Version ein, deshalb Aufbau des Pakets, `kernpfade.txt`, `X-Kernpruefung` und `X-Kernversion` nicht ändern.
- Protokoll, System und E-Mail-Versand nie freigeben: `anmeldung_verlangen(nur_admin: true)`. Die Benutzerseiten öffnen auch Kundenadmins: `anmeldung_verlangen(leitung: true)`.
- Änderungen im Adminbereich mit `protokollieren()` festhalten, nie Passwörter, Codes oder Links.
- Hilfezentrum (Fragezeichen unten rechts): Alle Anleitungen stehen in `public/app/hilfetexte.php`, Ausgabe in `hilfe.php`, Suche im Browser in `hilfe.js`. Kommt etwas Neues ins Backend oder ändert sich ein Ablauf oder eine Beschriftung, die Anleitung im selben Schritt anpassen, in einfachen Worten und höchstens fünf Schritten. Es geht nichts an fremde Dienste.
- Menü links (`website_menue()`): alles, was die Website betrifft, abgesetzt darunter die Einstellungen des Backends. Konto, Benutzer, Protokoll und System gehören in `konto_menue()` oben rechts.
- Ausgaben immer mit `e()`, Datenbankzugriffe immer mit `abfrage()` und Platzhaltern.
- Seiten: Aufbau, Texte, Menü und Kopf stehen nur im Design (`public/design/seiten.php` und `seiten/`). Im Backend gibt es pro Seite nur Titel und SEO, die vom Design freigegebenen Texte und Listen, Seitenmedien und Besucherzahlen. Keine Bearbeitung von Layout, Menü oder Kopf einbauen.
- Jedes Bild einer Seite in `design/seiten.php` eintragen und mit `seitenbild()` ausgeben. Den Schlüssel einer Seite nie ändern, daran hängen Besucherzahlen und Bilder.
- Besucherzählung (`public/app/besuche.php`): ohne Cookies für Besucher, ohne fremde Dienste, dauerhaft nur Tageszahlen ohne Personenbezug. Neue Kennzahlen nur über `kennzahl_zaehlen()` und dann den Datenschutz-Baustein anpassen.
- Analysen (`public/app/analyse.php`): Seite und PDF zeigen dieselben Daten aus `analyse_daten()`. Das PDF schreibt `public/app/pdf.php` selbst, ohne Bibliothek.
- SEO (`public/app/seo.php`): Angaben im Kopf, robots.txt, Weiterleitungen und SEO-Check. Der Menüpunkt heißt „SEO“, die Datei `suchmaschinen.php`.
- Was ein Design benutzen darf, steht in `DESIGN.md`. Bei jeder Änderung daran Handbuch, Beispieldesign und `werkzeuge/design-pruefen.php` mit anpassen und Vorhandenes nicht umbenennen: Bestehende Kundendesigns müssen nach einem Update weiterlaufen.
- Kunden (`public/app/kunden.php`, Adminseiten mit `kundenverwaltung.php`): Akten sind nie über die Website erreichbar. Das Protokoll nennt nur die Kundennummer, nie Namen oder Inhalte. Speichert der Kern etwas Neues zu einem Kunden, gehört es auch in `auskunft_html()` und `kunde_loeschen()`. Die Bezeichnung ist einstellbar, deshalb `kunden_mehrzahl` und `kunden_einzahl` statt „Kunden“ und keine Sätze, die vom Artikel abhängen.
- Verträge (`public/app/vertraege.php`): „Verträge“ wirkt nur zusammen mit „Kunden“ (`BEREICHE_ZUSATZ`). Fristen immer aus den Regeln berechnen, gespeichert wird nur eine Kündigung. Beträge in Cent.
- Rechnungen (`public/app/rechnungen.php`, PDF und XRechnung in `rechnungsdatei.php`): Sie entstehen nur aus Verträgen. Eine ausgestellte Rechnung nie ändern oder löschen, nur stornieren. Was darauf steht, ist in `inhalt` festgehalten, PDF und E-Rechnung entstehen nur daraus. Zeiträume immer vom Anker aus mit `abrechnungen()` bestimmen, das Ende immer mit `abrechnung_ende()`: Eine offene Kündigung beendet die Abrechnung sofort. Wird eine Rechnung storniert und neu geschrieben, kürzt `zeitraum_kuerzen()` sie auf das Vertragsende. Beim Löschen einer Akte bleiben Rechnungen, bis `RECHNUNG_JAHRE` vorbei sind. Das Protokoll nennt nur die Rechnungsnummer.
- Konten und Rechnungsvorlagen (`public/app/konten.php`): Name, Anschrift, Steuer und IBAN einer Rechnung kommen nur aus dem Konto, nie aus den Firmendaten. Welches gilt, sagt immer `vertrag_konto()`, bei einer ausgestellten Rechnung die Spalte `konto`. Alle Konten teilen sich einen Nummernkreis. Im Menü steht alles unter „Zahlung“, der Bereich heißt im Code `rechnungen`.
- Abbuchen (`public/app/zahlungen.php`, Verbindung in `stripe.php`): Abgebucht wird nur, was auf einer Rechnung steht, und nur über `rechnung_abbuchen()`. Jede Abbuchung erst speichern, dann beauftragen, vor jedem Auftrag bei Stripe nachsehen. Liegt auf einer stornierten Rechnung des Vertrags noch Geld des Kunden, wird nichts abgebucht (`storno_guthaben()`). Rückzahlungen an `RUECKZAHLUNG_STRIPE` erkennen, nie an der Kennung von Stripe. Den Stand sagt immer Stripe, nie die Adresse, mit der ein Kunde zurückkommt. Jedes Konto hat seine eigene Verbindung, wechselt ein Vertrag das Konto, danach `einzuege_anpassen()` aufrufen. Die Schlüssel liegen in `daten/stripe.json` und gehören nie in Protokoll, Fehler oder Ausgabe. In der Vorschau gehen nur Testschlüssel. Tests laufen gegen `tests/stripe.php` (`WSMB_STRIPE`), nie gegen das echte Stripe. Kontonummern und Karten nie selbst abfragen.
- Buchhaltung (`public/app/buchhaltung.php`, Datenbank in `buchdatenbank.php`, Konten und Steuer in `kontenplan.php`, Adminseiten mit `buchverwaltung.php`): eigene Datei `daten/buchhaltung.sqlite`, Zugriff nur mit `buch_abfrage()`, Änderungen am Aufbau als neue Datei in `public/app/buchhaltung/`, die nur ergänzt. Buchungen entstehen nur mit `buchung_speichern()` und `buchung_festschreiben()`, berichtigt wird nur mit `buchung_stornieren()`. Die Felder in `buchung_pruefsumme()` nie ändern, sonst stimmen alte Prüfsummen nicht mehr. Beträge in Cent, Eingaben mit `buchbetrag()`. Jede Änderung mit `verlauf_schreiben()` festhalten, das Protokoll nennt keine Buchungen. Auswertungen nur aus festen Buchungen.
- Offene Rechnungen (`public/app/posten.php`): Sie entstehen mit jeder Buchung über ein Konto für Forderungen oder Verbindlichkeiten, ausgeglichen werden sie nur mit der Buchungsart `zahlung` (`zahlung_berechnen()`), nie mit einer Umbuchung. Bei Istversteuerung wartet die Steuer auf dem Konto mit der Rolle `ust-offen`, jede Zahlung holt ihren Anteil ab.
- Belege (`public/app/belege.php`) liegen unverändert in `daten/belege`, nur mit `beleg_aufnehmen()` und `beleg_loeschen()` anfassen. E-Rechnungen (`erechnung.php`) kommen von Fremden: nie DOCTYPE oder Verweise annehmen, XML nie anzeigen.
- Bankumsätze (`public/app/bank.php`, Dateien lesen in `bankdatei.php`): Was die Bank gemeldet hat, wird nie geändert. Ob ein Umsatz offen ist, ergibt sich immer aus `rest` in `UMSATZ_SQL`, nie aus einem gespeicherten Stand. Zuordnen nur mit `umsatz_verbinden()`. Vorschläge werden immer nur Entwürfe, „sicher“ ist einer nur, wenn nichts anderes genauso gut passt. Lässt sich in einer Datei etwas nicht lesen, bricht das Einlesen ab, statt einen Umsatz wegzulassen. Bankdateien kommen von Fremden: XML nur mit `fremdes_xml()` laden. Eine direkte Verbindung zur Bank nur nach Rücksprache.
- Auswertungen, nur aus festen Buchungen: Umsatzsteuer (`public/app/umsatzsteuer.php`), EÜR und Gewinn (`euer.php`), Anschaffungen (`anlagen.php`). In welche Zeile eines Formulars etwas gehört, steht in der Spalte `feld` des Steuerschlüssels oder Kontos. Kennzahlen und Zeilen nur nach dem amtlichen Vordruck ändern und jedes Jahr neu vergleichen, das Jahr steht am Anfang der Datei. Was sich nicht zuordnen lässt, nie weglassen, sondern als Hinweis zeigen. Eine vermerkte Abgabe wird nie geändert, eine Berichtigung ist eine neue Zeile. Abschreibungen entstehen nur als Entwurf, wie viel abgeschrieben ist, ergibt sich immer aus den Buchungen. An das Finanzamt wird nichts gesendet.
- Bilanz (`public/app/bilanz.php`) und Jahresabschluss (`abschluss.php`): Ein Abschluss hält in `werte` alles fest, das PDF entsteht nur daraus. Er wird nie geändert oder gelöscht, nach dem Öffnen entsteht eine neue Fassung. Was ein abgeschlossenes Jahr ändern würde, ruft vorher `jahr_offen_verlangen()` auf. Bestandskonten laufen von selbst weiter, deshalb nie Anfangsbestände buchen. Ins neue Jahr kommt nur `gewinn_uebertragen()`. Was in der Bilanz keinen Platz hat, steht unter „Noch nicht zugeordnet“, nie weglassen.
- Übergabe (`public/app/uebergabe.php`, DATEV-Dateien in `datev.php`): nur feste Buchungen, jede Übergabe wird in `uebergaben` vermerkt und nie geändert. Kontonummern, Schlüssel und Automatik kommen immer vom Steuerbüro. Fehlt etwas, entsteht keine DATEV-Datei, nie eine Nummer raten. Die Steuer rechnet DATEV nur bei Sollversteuerung, `datev_saetze()` rechnet nach und gleicht jeden Unterschied aus. Was nicht eindeutig ist, kommt fertig gebucht und steht als Hinweis im Paket. Das Format nur nach developer.datev.de ändern. Texte von Fremden in CSV-Listen mit `csv_sicher()` ausgeben. Es wird nichts verschickt.
- Übernahme aus „Zahlung“ (`public/app/uebernahme.php`): macht nur Entwürfe. Jeder Vorgang hat einen festen Schlüssel in `uebernommen`, die Schlüssel nie ändern, sonst kommt alles doppelt. Testzahlungen von Stripe nie übernehmen.
- Kundenbereich auf der Website (`public/app/kundenbereich.php`, Ausgabe und Annahme in `kundenbereich_website.php`, in der Akte `kundenbereich_akte.php`): Kündigen geht nur angemeldet. Alles hängt an `kundensitzung()`, Nummern aus der Adresse gelten nur, wenn sie zur eigenen Akte gehören. Ein Zugang gilt nur, solange die E-Mail-Adresse in der Akte steht. Ob es zu einer Adresse einen Zugang gibt, nie verraten. Notizen und Bemerkungen sind intern und kommen dort nie vor. Dateien nur mit `freigegeben`. Der Wortlaut einer Kündigung wird nie geändert, es zählt ihr Eingang.
- Termine (`public/app/termine.php`, E-Mails und Kalenderdateien in `terminpost.php`, Website in `terminbuchung.php`, Adminseiten mit `terminverwaltung.php`): Was ein Besucher bucht, ist immer erst eine Anfrage. Er bekommt erst eine E-Mail, wenn jemand im Backend entschieden hat, und nie seine eigenen Eingaben zurück. Freie Zeiten nur mit `freie_zeiten()` bestimmen, beim Eintragen in einer Transaktion noch einmal prüfen. Terminarten legt der Kunde selbst an, nie eine fest einbauen. Farben im Kalender nur aus `TERMIN_FARBEN`, Rot bleibt für Unbestätigtes. Das Protokoll nennt nur den Zeitpunkt.
- Formulare: Das Design legt in `public/design/formulare.php` die Felder fest, alles andere macht `public/app/formulare.php`. Anfragen immer erst speichern, dann benachrichtigen.
- Rechtstexte: feste Bausteine in `public/app/rechtstexte/`, ein Land pro Datei. Bei jeder Textänderung das Datum `BAUSTEINE_…` hochsetzen. Auf die Website kommt nur die übernommene Fassung. Verarbeitet der Kern neue Daten von Besuchern, den Baustein dazu im selben Schritt anpassen.
- Cookies und fremde Dienste (`public/app/dienste.php`): Das Design trägt sie in `public/design/dienste.php` ein. Daraus entstehen Banner, Cookie-Text, Datenschutzerklärung, CSP und die Anleitung aus `php werkzeuge/dienste.php`. Vor jedem Einbau eines Dienstes oder Plugins diesen Befehl ausführen. Neue bekannte Dienste mit belegten Angaben in `BEKANNTE_DIENSTE` ergänzen. Setzt der Kern selbst ein neues Cookie bei Besuchern, die Rechtstexte anpassen.
- Tägliche Aufgaben (`public/app/aufgaben.php`): Sicherung, Löschfristen, Aufräumen, Erinnerungen an Verträge und Termine, abgelaufene Anmeldungen, Nachsehen nach neuen Versionen und Prüfen anderer Websites. Den Anstoß gibt der erste Besuch am Tag. Freiwillig ruft ein Cronjob `public/app/zeitplan.php` auf, alles muss auch ohne ihn laufen.
- Mehrere Websites (`public/app/websites.php`): `admin/zustand.php` antwortet nur mit gültigem Code und nur mit technischen Angaben, nie mit Namen, Inhalten oder Fehlertexten. Darüber lässt sich nichts ändern, auch kein Update starten. Andere Backends können eine ältere oder neuere Version haben: vorhandene Angaben nicht umbenennen, neue in `website_antwort_lesen()` mit Vorgabe lesen. Aus einer Antwort nur geprüfte Werte übernehmen.
- Listen, die mit den Jahren wachsen, in Seiten aufteilen (`blaettern()`), Summen in der Datenbank bilden und Rechnungen nie alle auf einmal laden.
- Automatische Sicherungen (`public/app/sicherung.php`) enthalten nur die Datenbank, die heruntergeladene ZIP-Datei auch Bilder und Dateien. Gelöschte Bilder deshalb mit `bilddateien_weglegen()` entfernen, nie direkt.
- Pflegbare Texte (`public/app/texte.php`): Der Kunde ändert nur, was das Design unter `texte` in `design/seiten.php` freigibt. Bilder in Listen zählen in `bild_verwendung()` mit.
- Inhaltsarten (`public/app/inhalte.php`): Das Design legt sie in `public/design/inhalte.php` fest, das Backend erkennt sie. Nie eine Art fest in den Kern einbauen. Jede ist ein eigener Bereich `inhalt-…`, deshalb für Rechte immer `bereiche()` nehmen, nicht `BEREICHE`. Im Menü stehen sie zusammen unter „Inhalte“, siehe `darf_inhalte()`. Einträge einer Art, die im Design fehlt, bleiben gespeichert.
- Dateien (`public/app/dateien.php`) liegen in `daten/dateien` und kommen nur mit `datei_senden()` zum Besucher, nachdem geprüft ist, ob er sie sehen darf. Nur `datei_ablegen()` und `datei_loeschen()` benutzen, nie direkt löschen. Neue Dateitypen in `DATEI_TYPEN` mit Prüfung des Inhalts, nie etwas, das ein Browser ausführt (HTML, SVG).
- Passwortschutz für Seiten (`public/app/schutz.php`): Vor jeder Ausgabe von Einträgen oder Dateien `seite_offen()` fragen. Ob Google eine Seite zeigen darf, sagt `seite_bei_google()`.
- Bilder liegen in den Größen aus `BILD_GROESSEN` vor. Neue Größen erzeugt `bilder_ergaenzen()` für vorhandene Bilder nach.
- Fehler (`public/app/fehler.php`): Abgefangene Ausnahmen mit `fehler_vermerken()` festhalten, nie mit `error_log()`. In `daten/fehler.log` kommen nur Meldung, Stelle und Seite, nie Eingaben. Fehlertexte deshalb ohne persönliche Daten schreiben.
- Störungs- und Wartungsseite (`public/app/meldungsseite.php`) brauchen weder Datenbank noch Design.
- Hauptadresse: Nur die Website wird umgeleitet, nie das Backend. Festlegen lässt sich nur die Adresse, unter der das Backend gerade läuft.
- Eingangsbestätigung: nie Eingaben aus dem Formular in die E-Mail an den Besucher übernehmen, sonst lässt sie sich für Spam missbrauchen.
- Links in E-Mails, die jemand ohne Anmeldung auslöst, nur mit `backend_adresse()` bauen, nie mit `basis_adresse()`.
- Fehlversuche nur mit `anmeldeversuch_erlaubt()` und `versuche_vergessen()` zählen. Bekannte Geräte zählen dort für sich.
- `entwurf.js` schützt Eingaben in allen Adminformularen. Passwörter nie in andere Feldtypen legen, sonst würden sie zwischengespeichert.
- E-Mails nur über `mail_senden()`. Dass sie rausging, heißt nur, dass der Mailserver sie angenommen hat. Ob SPF und DMARC eingetragen sind, prüft `absender_pruefen()` unter „System“, beim Testen mit `WSMB_DNS`.
- Die Zugangsdaten für E-Mails liegen in `daten/mailversand.json` und gehören nie ins Protokoll oder in Fehlermeldungen.
- Neue Einstellung der Website: ein Eintrag in `public/app/einstellungen.php`. Die oberste Ebene dort ist die Adminseite (Firmendaten, Rechtliches, Design, SEO).
- `public/admin/einstellungen.php` gilt nur für das Backend: Aussehen (pro Benutzer) und E-Mail-Versand (nur Administratoren).
- Adminseite „Design“ bleibt ganz einfach: Logo und Symbol im Browser-Tab. Farben und Schriften der Website stehen nur in `public/design/style.css`.
- Farben im Backend nur als Variable in `admin.css`, immer für hell und dunkel.
- Aussehen im Backend: Inhalte in `.karte` mit `<h2>` als Titelzeile, Listen als ganze anklickbare `.zeile`, Aktionen als `.knopf` (`.zweitrangig`, `.klein`, `.weg` zum Löschen), nie als nackter Textlink. „Zurück“ und Aktionen der Seite gehören in `admin_kopf()`. Symbole nur mit `symbol()` aus `public/app/symbole.php`.
- Bilder nur über `bild_aufnehmen()` speichern (zeichnet neu, entfernt Metadaten) und mit `bild_html()` ausgeben.
- Datenbankänderung: neue Datei `public/app/migrationen/NNN_name.sql`. Veröffentlichte Migrationen nie ändern.
- Zum Testen `WSMB_DATEN` auf einen anderen Ordner setzen, nie die echten Daten benutzen.
- Der Code muss mit allen Versionen in `PHP_UPDATES_BIS` (`public/app/php_version.php`) laufen, zurzeit PHP 8.3 bis 8.6. Nichts benutzen, was erst neuere Versionen kennen oder was als veraltet gilt.
- Nach jeder Änderung am Kern `bash tests/alle.sh PHP-ORDNER …` mit allen diesen Versionen ausführen und für Neues Tests ergänzen. Den Ordner `tests/` gibt es nur im Hauptprojekt.
- Jedes Jahr im Herbst erscheint eine neue PHP-Version: Liste der veralteten Funktionen durchgehen, testen, dann in `PHP_UPDATES_BIS` eintragen. Bekommt die älteste keine Sicherheitsupdates mehr, erst alle Kunden umstellen, dann `PHP_MINDESTENS` erhöhen.
- `public/app/voraussetzungen.php`, `public/app/meldungsseite.php` und `public/index.php` müssen auch sehr altes PHP lesen können.

## Arbeitsablauf
1. Änderungen nur lokal machen.
2. Dem Nutzer die lokale Vorschau zeigen.
3. Erst nach seiner ausdrücklichen Freigabe committen und auf `main` pushen.
4. Danach die Testseite prüfen.

## Veröffentlichung
- Im Projekt eines Kunden: Hostinger veröffentlicht bei jedem Push auf `main` den Ordner `public/design` nach `public_html/design`. Ein Push geht also sofort online.
- Der Zielordner wird dabei ersetzt: im Ordner `design` keine Dateien direkt auf dem Server ablegen.
- Im Hauptprojekt: Ein Push geht nirgends online. Erst eine Markierung `vX.Y.Z` bietet allen Kunden die Version als Update an.
- `public/app/` und die PHP-Dateien in `public/design/` sind für Besucher per `.htaccess` gesperrt.
- Die Google-Freigabe ist eine Einstellung und anfangs aus. Nur der Nutzer schaltet sie ein.
