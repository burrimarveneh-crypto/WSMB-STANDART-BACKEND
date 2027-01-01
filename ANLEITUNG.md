# WSMB-Digital: neue Kundenwebsite einrichten

Backend und Design kommen getrennt auf den Server:

| | Woher | Wohin |
| --- | --- | --- |
| **Backend** (der Kern) | für alle aus dem offiziellen Repository, per Klick unter **Updates** | `public_html` |
| **Design** | eigenes Repository pro Kunde | `public_html/design` |
| **Inhalte, Konten, Bilder** | entstehen im Backend | `daten`, neben `public_html` |

## 1. Projekt anlegen
1. Im Ordner von WSMB-Digital auf **Neuer Kunde.cmd** doppelklicken und den Namen eingeben. Daneben entsteht ein Ordner wie `kunde-mueller` mit dem Beispieldesign, dem Kern für die Vorschau und der Datei `installation.zip`. Ohne Windows: `bash werkzeuge/neuer-kunde.sh ../kunde-mueller`
2. In Claude Code eine neue Sitzung in diesem Ordner öffnen und „Los geht's“ schreiben. Claude führt dann durch alle weiteren Schritte.
3. Auf GitHub ein leeres, **privates** Repository anlegen, z. B. `kunde-mueller`. Claude lädt den Ordner nach der Freigabe dorthin hoch. Der Kern bleibt dabei von selbst draußen.

## 2. Website bei Hostinger anlegen
1. Neue Website vom Typ **PHP/HTML** anlegen, zuerst mit einer vorläufigen Domain.
2. PHP **8.5** einstellen, mindestens nötig ist 8.3. Welche Versionen getestet sind, steht im Backend unter **System**. Dort zeigt die Systemprüfung auch, ob Erweiterungen fehlen.
3. `installation.zip` im Dateimanager nach `public_html` hochladen, dort entpacken und die ZIP-Datei löschen. Das ist nur einmal nötig.
4. Unter **Git** das Repository des Kunden verbinden:
   - Branch: `main`
   - Quellverzeichnis: `public/design`
   - Zielverzeichnis: `design` (**wichtig**, bleibt das Feld leer, überschreibt Hostinger das Backend)
5. Bereitstellen. Vorher zeigt die Website nur „Hier entsteht eine neue Website“.

## 3. Einrichten
1. `https://DOMAIN/admin/` öffnen.
2. Den Einrichtungscode im Dateimanager aus `daten/einrichtungscode.txt` kopieren. Der Ordner `daten` liegt neben `public_html`.
3. Dem Assistenten folgen: Konto, Zwei-Faktor-Anmeldung und Firma.
4. Den E-Mail-Versand unter **Einstellungen** einrichten. Dafür bei Hostinger ein Postfach anlegen, z. B. `website@DOMAIN`. Darüber laufen neue Anfragen, Einladungen und „Passwort vergessen“. Benachrichtigungen können an bis zu fünf Adressen gehen. Eine automatische Antwort an Besucher lässt sich unter **Anfragen** → **Eingangsbestätigung** einschalten. Danach bei Hostinger in den E-Mail-Einstellungen der Domain prüfen, ob SPF, DKIM und DMARC aktiv sind, sonst landen E-Mails im Spam. SPF und DMARC prüft das Backend auch unter **System**. Danach bestätigst du deine eigene E-Mail-Adresse mit einem Code. Ohne E-Mail-Versand lässt sich keine Adresse prüfen.
5. In der Übersicht auf **Kunden einrichten** klicken: auswählen, was der Kunde sieht, und den Kundenadmin einladen. Er legt sein Passwort selbst fest, richtet die Zwei-Faktor-Anmeldung ein und lädt danach seine Mitarbeiter ein.
6. Mit **Benutzer** → **Als Kunde ansehen** prüfen, ob beim Kunden alles richtig erscheint. Dort lässt sich die Freigabe auch später ändern.

## 4. Design bauen
1. `PROJEKT.md` ausfüllen: Kunde, Branche, Wünsche, Domain. `Hauptprojekt` steht dort auf **nein**.
2. Das Projekt in Claude Code öffnen und das Frontend beauftragen. Claude liest `CLAUDE.md`, `PROJEKT.md` und das Handbuch `DESIGN.md`.
3. Zum Schluss prüfen lassen: `php werkzeuge/design-pruefen.php`
4. Logo und Symbol für den Browser-Tab im Backend unter **Design** hochladen.

## 5. Online gehen
1. Mit dem Kunden einen **Vertrag zur Auftragsverarbeitung** (Art. 28 DSGVO) abschließen, bevor echte Daten ins Backend kommen. Als Administrator siehst du Anfragen, Termine und Akten seiner Kunden. Der Vertrag regelt, was du damit tun darfst, wie du sie schützt und welche weiteren Anbieter beteiligt sind, zum Beispiel Hostinger, wenn das Hosting über dich läuft. Den Vertragstext einmal von einem Anwalt erstellen oder prüfen lassen, dann passt er für alle Kunden. Endet die Zusammenarbeit, dein Konto dort löschen.
2. Die richtige Domain verbinden und sich einmal unter der neuen Adresse als Administrator anmelden. Erst dann führen Links aus „Passwort vergessen“ dorthin.
3. Die Domain im Hosting mit und ohne „www“ einrichten, mit SSL-Zertifikat. Unter **System** muss „Verschlüsselung (HTTPS)“ in Ordnung sein. Dann das Backend unter der gewünschten Schreibweise öffnen und sie unter **SEO** → **Hauptadresse** festlegen.
4. Unter **Rechtliches** die Angaben ausfüllen, auswählen, ob die Website barrierefrei sein muss, Impressum, Datenschutzerklärung und, falls vorhanden, den Cookie-Text prüfen und übernehmen. Dort auch festlegen, wann alte Anfragen automatisch gelöscht werden. Danach angemeldet alle Seiten der Website einmal öffnen und unter **Cookies und Dienste** nachsehen, ob etwas blockiert wurde. Die Textbausteine einmal von einem Anwalt prüfen lassen, bevor der erste Kunde sie nutzt.
5. Ersetzt die Website eine alte: unter **SEO** → **Weiterleitungen** die alten Adressen auf die neuen Seiten leiten.
6. Unter **SEO** die offenen Punkte im SEO-Check erledigen und die Website für Google freigeben.

## Updates
Jedes Backend sieht einmal am Tag im offiziellen Repository nach, ob es eine neue Version gibt, und zeigt sie Administratoren in der Übersicht. Eingespielt wird nie etwas von selbst.

**Einspielen:** im Backend unter **Updates** die Neuerungen ansehen, das Passwort eingeben und aktualisieren. Einrichten muss man dafür nichts. Das passiert dann:
1. Das Backend lädt die neue Version herunter und prüft sie.
2. Es sichert die Datenbank und tauscht den Kern aus. Besucher sehen solange einen kurzen Hinweis.
3. Es ruft jede Seite einmal auf. Läuft eine nicht mehr, kommt der alte Stand zurück.

Design, Inhalte und Bilder ändern sich nicht. Bricht der Server mittendrin ab, bringt sich das Backend nach zehn Minuten beim nächsten Aufruf selbst in Ordnung.

Soll auch der Kunde Updates einspielen, gib den Bereich unter **Benutzer** → **Was der Kunde sieht** frei. Neue Bereiche aus einem Update sieht der Kunde erst, wenn du sie dort freigibst.

**Auf dem PC:** Bevor du am Design weiterarbeitest, im Projekt des Kunden den neuesten Kern für die Vorschau holen. Dasselbe gilt, wenn du das Projekt auf einem anderen PC neu herunterlädst:

    bash werkzeuge/kern-aktualisieren.sh

**Sicherheit:** Alle Backends vertrauen dem offiziellen Repository. Das GitHub-Konto deshalb immer mit Zwei-Faktor-Anmeldung schützen.

Für größere Umbauten lässt sich die Website unter **System** → **Wartungsmodus** vorübergehend schließen. Wer angemeldet ist, sieht sie weiterhin.

Läuft etwas nicht, stehen unter **System** die letzten Fehler.

## Alle Kunden im Blick behalten
Dafür braucht es ein eigenes, dauerhaft laufendes WSMB-Digital, zum Beispiel unter einer eigenen Adresse. Auf einem PC geht es nicht.
1. Im Backend des Kunden unter **System** → **Überwachung** auf **Überwachung erlauben** klicken und den Code kopieren.
2. Im eigenen Backend unter **System** → **Websites** auf **Website hinzufügen** klicken und den Code einfügen.
3. Einmalig unter **Websites** → **Meldungen** eine E-Mail-Adresse eintragen und bei Hostinger einen Cronjob mit dem dort angezeigten Befehl anlegen, alle 15 Minuten.

Der Code erlaubt nur, technische Angaben zu lesen. Updates werden weiterhin im Backend des Kunden eingespielt. Zieht eine Website auf eine andere Domain um, dort einen neuen Code erstellen und eintragen.

## PHP-Version wechseln
Das Backend warnt ein halbes Jahr, bevor es für die eingestellte Version keine Sicherheitsupdates mehr gibt. Dann:
1. Im Backend unter **Updates** die neueste Version einspielen.
2. Bei Hostinger eine neuere, getestete PHP-Version einstellen. Dabei werden die Erweiterungen auf den Standard zurückgesetzt.
3. Unter **System** nachsehen, ob etwas fehlt, und die Website einmal durchklicken.

## Datensicherung zurückspielen
Die Buchhaltung hat eine eigene Datenbank, `daten/buchhaltung.sqlite`, und eigene Sicherungen in `daten/sicherungen-buchhaltung/`. Was hier unter **System** zurückgespielt wird, ändert keine Buchung. Ihre Sicherungen stehen unter **Buchhaltung**, **Einrichtung**, **Sicherungen der Buchhaltung**. Die ZIP-Datei enthält beides, dazu die Belege aus `daten/belege/`. In den täglichen Sicherungen sind Belege nicht enthalten: Lade die ZIP-Datei regelmäßig herunter und bewahre sie an einem zweiten Ort auf.

Einmal am Tag und vor jedem Update entsteht automatisch eine Sicherung der Datenbank in `daten/sicherungen/`, 14 Tage lang. Zurückspielen: im Backend unter **System**.

Diese Sicherungen liegen auf demselben Server. Hochgeladene Bilder und Dateien sind darin nicht enthalten, gelöschte bleiben aber ebenso lange erhalten. Deshalb regelmäßig auch unter **System** eine ZIP-Datei herunterladen, sie enthält alles. So wird sie zurückgespielt:
1. Im Dateimanager den Ordner `daten` umbenennen, z. B. in `daten-alt`.
2. Einen neuen Ordner `daten` anlegen und die ZIP-Datei darin entpacken.
3. Alle melden sich neu an.
4. Neu einrichten, was aus Sicherheitsgründen nicht in der Sicherung steht: den E-Mail-Versand unter **Einstellungen**, die Verbindungen zu Stripe unter **Zahlung**, **Abbuchen**, und den Code für die **Überwachung** unter **System**.

Das Design ist nicht enthalten, es liegt im Repository des Kunden. Steht in der ZIP-Datei eine `UNVOLLSTAENDIG.txt`, fehlten beim Herunterladen schon Dateien auf dem Server. Welche, steht darin.
