# WSMB-Digital

Eigenes Backend für Kundenwebsites, komplett selbst entwickelt mit HTML, CSS, JavaScript und PHP. Es wird pro Kunde einmal bei Hostinger installiert (Ablauf in `ANLEITUNG.md`).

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
- **Kern** (bei jedem Kunden gleich): `public/admin/`, `public/app/`, `public/assets/admin/`, `public/index.php`, `public/bild.php`, `public/.htaccess`, `werkzeuge/`, `ANLEITUNG.md`, `CLAUDE.md`, `DESIGN.md`. Updates ersetzen ihn komplett.
- **Projekt** (pro Kunde): `public/design/` und `PROJEKT.md`.
- **Daten** (pro Kunde, nicht in Git): `daten/` neben `public`.
- Im Kern steht nichts, was nur für einen Kunden gilt: kein Firmenname, keine Domain. So etwas ist eine Einstellung oder gehört ins Design.
- Produktname, Version: `PRODUKT` und `VERSION` in `public/app/bootstrap.php`. Bei jeder Änderung am Kern die Version erhöhen.
- Kommt ein neuer Kernpfad dazu, ihn auch in `werkzeuge/kern-aktualisieren.sh` eintragen.

## Aufbau
- `public/app/bootstrap.php` lädt die Grundlagen, `frontend.php` gibt mit `kopfdaten()` den Kopf für jedes Design aus, `admin.php` ist für Adminseiten.
- Jede Adminseite beginnt mit `admin_starten()` und `anmeldung_verlangen()`. Jedes Formular braucht `csrf_feld()`.
- Rollen: `admin` (wir), `redakteur` (der Kunde). Welche Bereiche Redakteure sehen, stellt ein Administrator unter „Benutzer“ ein.
- Jede Seite eines Bereichs beginnt mit `anmeldung_verlangen(bereich: '…')`. Neue Menüpunkte links in `BEREICHE` (`public/app/rechte.php`) eintragen, anfangs nur freigeben, wenn sie für jeden Kunden passen. Daraus entstehen Menü, Sperre und Auswahl. Links in andere Bereiche nur mit `darf()` oder `darf_oeffnen()` zeigen.
- Benutzer, Protokoll, System und E-Mail-Versand nie freigeben: `anmeldung_verlangen(nur_admin: true)`.
- Änderungen im Adminbereich mit `protokollieren()` festhalten, nie Passwörter, Codes oder Links.
- Menü links (`website_menue()`): alles, was die Website betrifft, abgesetzt darunter die Einstellungen des Backends. Konto, Benutzer, Protokoll und System gehören in `konto_menue()` oben rechts.
- Ausgaben immer mit `e()`, Datenbankzugriffe immer mit `abfrage()` und Platzhaltern.
- Seiten: Aufbau, Texte, Menü und Kopf stehen nur im Design (`public/design/seiten.php` und `seiten/`). Im Backend gibt es pro Seite nur Titel und SEO, Seitenmedien und Besucherzahlen. Keine Bearbeitung von Layout, Menü oder Kopf einbauen.
- Jedes Bild einer Seite in `design/seiten.php` eintragen und mit `seitenbild()` ausgeben. Den Schlüssel einer Seite nie ändern, daran hängen Besucherzahlen und Bilder.
- Besucherzählung (`public/app/besuche.php`): ohne Cookies für Besucher, ohne fremde Dienste, dauerhaft nur Tageszahlen ohne Personenbezug. Neue Kennzahlen nur über `kennzahl_zaehlen()` und dann den Datenschutz-Baustein anpassen.
- Analysen (`public/app/analyse.php`): Seite und PDF zeigen dieselben Daten aus `analyse_daten()`. Das PDF schreibt `public/app/pdf.php` selbst, ohne Bibliothek.
- SEO (`public/app/seo.php`): Angaben im Kopf, robots.txt, Weiterleitungen und SEO-Check. Der Menüpunkt heißt „SEO“, die Datei `suchmaschinen.php`.
- Was ein Design benutzen darf, steht in `DESIGN.md`. Bei jeder Änderung daran Handbuch, Beispieldesign und `werkzeuge/design-pruefen.php` mit anpassen und Vorhandenes nicht umbenennen: Bestehende Kundendesigns müssen nach einem Update weiterlaufen.
- Formulare: Das Design legt in `public/design/formulare.php` die Felder fest, alles andere macht `public/app/formulare.php`. Anfragen immer erst speichern, dann benachrichtigen.
- Rechtstexte: feste Bausteine in `public/app/rechtstexte/`, ein Land pro Datei. Bei jeder Textänderung das Datum `BAUSTEINE_…` hochsetzen. Auf die Website kommt nur die übernommene Fassung. Verarbeitet der Kern neue Daten von Besuchern, den Baustein dazu im selben Schritt anpassen.
- Cookies und fremde Dienste (`public/app/dienste.php`): Das Design trägt sie in `public/design/dienste.php` ein. Daraus entstehen Banner, Cookie-Text, Datenschutzerklärung, CSP und die Anleitung aus `php werkzeuge/dienste.php`. Vor jedem Einbau eines Dienstes oder Plugins diesen Befehl ausführen. Neue bekannte Dienste mit belegten Angaben in `BEKANNTE_DIENSTE` ergänzen. Setzt der Kern selbst ein neues Cookie bei Besuchern, die Rechtstexte anpassen.
- Tägliche Aufgaben (`public/app/aufgaben.php`): Sicherung, Löschfristen und Aufräumen. Den Anstoß gibt der erste Besuch am Tag, einen Zeitplan auf dem Server gibt es nicht.
- Sicherungen (`public/app/sicherung.php`) enthalten nur die Datenbank. Gelöschte Bilder deshalb mit `bilddateien_weglegen()` entfernen, nie direkt.
- Links in E-Mails, die jemand ohne Anmeldung auslöst, nur mit `backend_adresse()` bauen, nie mit `basis_adresse()`.
- Fehlversuche nur mit `anmeldeversuch_erlaubt()` und `versuche_vergessen()` zählen. Bekannte Geräte zählen dort für sich.
- `entwurf.js` schützt Eingaben in allen Adminformularen. Passwörter nie in andere Feldtypen legen, sonst würden sie zwischengespeichert.
- E-Mails nur über `mail_senden()`. Die Zugangsdaten liegen in `daten/mailversand.json` und gehören nie ins Protokoll oder in Fehlermeldungen.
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
- `public/app/voraussetzungen.php` und `public/index.php` müssen auch sehr altes PHP lesen können.

## Arbeitsablauf
1. Änderungen nur lokal machen.
2. Dem Nutzer die lokale Vorschau zeigen.
3. Erst nach seiner ausdrücklichen Freigabe committen und auf `main` pushen.
4. Danach die Testseite prüfen.

## Veröffentlichung
- Hostinger veröffentlicht bei jedem Push auf `main` den Ordner `public/` nach `public_html`.
- Ein Push auf `main` geht also sofort online.
- Der Zielordner wird dabei ersetzt: keine Dateien direkt auf dem Server ablegen.
- `public/app/` und die PHP-Dateien in `public/design/` sind für Besucher per `.htaccess` gesperrt.
- Die Google-Freigabe ist eine Einstellung und anfangs aus. Nur der Nutzer schaltet sie ein.
