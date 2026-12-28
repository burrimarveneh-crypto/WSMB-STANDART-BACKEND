# WSMB-Digital: neue Kundenwebsite einrichten

Jeder Kunde bekommt ein eigenes Repository und eine eigene Website bei Hostinger. Inhalte, Konten und Bilder liegen nur dort.

## 1. Projekt anlegen
1. Auf GitHub die Vorlage öffnen und **Use this template → Create a new repository** wählen.
2. Einen Namen vergeben, z. B. `kunde-mueller`, und **Private** auswählen.

## 2. Website bei Hostinger anlegen
1. Neue Website vom Typ **PHP/HTML** anlegen, zuerst mit einer vorläufigen Domain.
2. PHP **8.5** einstellen, mindestens nötig ist 8.3. Welche Versionen getestet sind, steht im Backend unter **System**. Dort steht auch, ob Erweiterungen fehlen.
3. Unter **Git** das neue Repository verbinden:
   - Branch: `main`
   - Quellverzeichnis: `public` (**wichtig**, sonst liegen alle Projektdateien offen im Netz)
   - Zielverzeichnis: leer lassen (`public_html`)
4. Bereitstellen.

## 3. Einrichten
1. `https://DOMAIN/admin/` öffnen.
2. Den Einrichtungscode im Dateimanager aus `daten/einrichtungscode.txt` kopieren. Der Ordner `daten` liegt neben `public_html`.
3. Dem Assistenten folgen: Konto, Zwei-Faktor-Anmeldung und Firma.
4. Den Kunden unter **Benutzer** als **Redakteur** einladen und dort unter **Was Redakteure sehen** die Bereiche auswählen.

## 4. Design bauen
1. `PROJEKT.md` ausfüllen: Kunde, Branche, Wünsche, Domain. `Hauptprojekt` steht dort auf **nein**.
2. Das Projekt in Claude Code öffnen und das Frontend beauftragen. Claude liest `CLAUDE.md`, `PROJEKT.md` und das Handbuch `DESIGN.md`.
3. Zum Schluss prüfen lassen: `php werkzeuge/design-pruefen.php`
4. Logo und Symbol für den Browser-Tab im Backend unter **Design** hochladen.
5. Den E-Mail-Versand unter **Einstellungen** einrichten. Dafür bei Hostinger ein Postfach anlegen, z. B. `website@DOMAIN`. Darüber laufen neue Anfragen, Einladungen und „Passwort vergessen“.

## 5. Online gehen
1. Die richtige Domain verbinden und sich einmal unter der neuen Adresse als Administrator anmelden. Erst dann führen Links aus „Passwort vergessen“ dorthin.
2. Unter **Rechtliches** die Angaben ausfüllen, Impressum, Datenschutzerklärung und, falls vorhanden, den Cookie-Text prüfen und übernehmen. Dort auch festlegen, wann alte Anfragen automatisch gelöscht werden. Danach angemeldet alle Seiten der Website einmal öffnen und unter **Cookies und Dienste** nachsehen, ob etwas blockiert wurde. Die Textbausteine einmal von einem Anwalt prüfen lassen, bevor der erste Kunde sie nutzt.
3. Ersetzt die Website eine alte: unter **SEO** → **Weiterleitungen** die alten Adressen auf die neuen Seiten leiten.
4. Unter **SEO** die offenen Punkte im SEO-Check erledigen und die Website für Google freigeben.

## Updates
Im Projekt des Kunden ausführen:

    bash werkzeuge/kern-aktualisieren.sh ADRESSE-DER-VORLAGE

Vorher unter **System** eine Datensicherung herunterladen. Danach lokal testen, committen und pushen. Die Datenbank wird beim ersten Aufruf gesichert und passt sich selbst an.

## PHP-Version wechseln
Das Backend warnt ein halbes Jahr, bevor es für die eingestellte Version keine Sicherheitsupdates mehr gibt. Dann:
1. Das Projekt auf die neueste Version von WSMB-Digital aktualisieren.
2. Bei Hostinger eine neuere, getestete PHP-Version einstellen. Dabei werden die Erweiterungen auf den Standard zurückgesetzt.
3. Unter **System** nachsehen, ob etwas fehlt, und die Website einmal durchklicken.

## Datensicherung zurückspielen
Einmal am Tag und vor jedem Update entsteht automatisch eine Sicherung in `daten/sicherungen/`, 14 Tage lang. Zurückspielen: im Backend unter **System**.

Diese Sicherungen liegen auf demselben Server. Deshalb regelmäßig auch unter **System** eine ZIP-Datei herunterladen. So wird sie zurückgespielt:
1. Im Dateimanager den Ordner `daten` umbenennen, z. B. in `daten-alt`.
2. Einen neuen Ordner `daten` anlegen und die ZIP-Datei darin entpacken.
3. Alle melden sich neu an.
4. Den E-Mail-Versand unter **Einstellungen** neu einrichten. Sein Passwort ist nicht Teil der Sicherung.
