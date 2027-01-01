# Neuerungen in WSMB-Digital

Das Backend zeigt diese Punkte vor einem Update an. Pro Version ein Abschnitt, die neueste oben, jeder Punkt in einer Zeile.

## 0.14.0
- Jedes Konto im Backend gehört jetzt zu einem echten Postfach. Wer seine E-Mail-Adresse noch nicht bestätigt hat, bekommt beim nächsten Öffnen einmal einen Code per E-Mail. Das gilt auch für bestehende Konten.
- Wer über den Link aus einer Einladung oder aus „Passwort vergessen“ kommt, hat seine Adresse damit schon bestätigt.
- Änderst du deine E-Mail-Adresse, gilt die neue erst, wenn du den Code eingegeben hast. So sperrt dich kein Tippfehler aus.
- Kontaktformulare, Terminanfragen und neue Konten lehnen Adressen ab, deren Domain keine E-Mails annimmt, zum Beispiel bei einem Tippfehler.
- Das Bestätigen braucht den E-Mail-Versand. Ist er nicht eingerichtet, arbeiten alle weiter wie bisher, und Administratoren sehen auf der Übersicht einen Hinweis.
- Ändert ein Administrator die Adresse eines eingeladenen Kontos, gilt der alte Zugangslink nicht mehr.
- Unter „System“ siehst du jetzt, ob die Website verschlüsselt läuft (HTTPS) und ob http:// dorthin umleitet.
- Neu unter „Rechtliches“: Barrierefreiheit. Du wählst aus, ob sie für die Website Pflicht ist. Wenn ja, entsteht aus deinen Angaben der vorgeschriebene Text. Bis du etwas auswählst, erinnert dich das Backend daran.

## 0.13.2
- Sicherung: Fehlt auf dem Server ein Bild, eine Datei oder ein Beleg, warnt dich das Backend jetzt unter „System“, statt es zu verschweigen. Die ZIP-Datei enthält dann eine Liste, was fehlt.
- Unter „System“ steht jetzt genau, was nicht in der ZIP-Datei ist und nach dem Zurückspielen neu eingerichtet wird, zum Beispiel Stripe.

## 0.13.1
- Die Buchhaltung fragt jetzt nach, bevor du etwas Auffälliges festschreibst: wenn eine Rechnung vielleicht schon eingetragen ist, das Datum in der Zukunft liegt oder das Datum auf dem Beleg mehr als ein Jahr abweicht. „RE 7“ und „RE-7“ gelten dabei als dieselbe Nummer.
- E-Rechnungen: Das Backend liest, an wen sie gerichtet sind, und warnt, wenn das nicht deine Firma ist.
- Bank: Ist von jemandem noch eine Rechnung offen, geht sie vor deine Regel. So wird eine Ausgabe nicht zweimal gebucht. Konten bei einer Sparkasse stehen jetzt in der Liste der Bankkonten.
- Hat jemand einen Entwurf geändert, während du ihn ansiehst, wird er nicht mehr ungesehen festgeschrieben.
- Die Umsatzsteuer lässt sich mitten im Jahr umstellen, ab einem Monat deiner Wahl. Alles davor bleibt, wie es war. Auch Konten, mit denen schon gebucht wurde, behalten ihre Verwendung.
- Skonto auf eine Anschaffung senkt jetzt auch die Abschreibung.
- Übernahme aus „Zahlung“: Gibt es eine Rechnungsnummer in der Buchhaltung mehrmals, wird nicht geraten, sondern nachgefragt.

## 0.13.0
- Neu unter „Auswertungen“: „Jahresabschluss“. Eine Liste zeigt, was vor dem Abschluss noch fehlt. Danach ist das ganze Jahr gesperrt und der Abschluss als PDF gespeichert.
- Firmen mit Bilanz sehen dort jetzt Bilanz sowie Gewinn- und Verlustrechnung, daneben das Vorjahr.
- Gewinn, Entnahmen und Einlagen kommen beim Abschluss von selbst ins Eigenkapital des neuen Jahres. Alles andere läuft weiter, Anfangsbestände musst du nicht buchen.
- Ein abgeschlossenes Jahr lässt sich mit Begründung wieder öffnen. Der alte Abschluss bleibt erhalten.
- Neu unter „Auswertungen“: „Übergabe“. Du lädst Buchungen, Listen für Excel und alle Belege für dein Steuerbüro in einer Datei herunter, für ein Jahr, ein Quartal oder einen Monat.
- Auf Wunsch ist eine Datei für DATEV dabei. Die Nummern dafür trägt dein Steuerbüro einmal in eine Liste ein, die du unter „Einrichtung“ und „Steuerbüro“ findest. Bitte es, die erste Datei zur Probe einzulesen.
- Jede Übergabe wird vermerkt. Kommt danach etwas dazu, siehst du es und kannst nur das Neue übergeben.
- Für eine Prüfung durch das Finanzamt gibt es ein eigenes Paket mit dem Verlauf aller Änderungen.

## 0.12.0
- Neu in der Buchhaltung: „Auswertungen“ mit Umsatzsteuer, Gewinn, Einnahmenüberschussrechnung und Anschaffungen.
- Umsatzsteuer: Das Backend rechnet die Werte für jede Voranmeldung aus, mit den Kennzahlen des Formulars. Du tippst sie in ELSTER ein und vermerkst die Abgabe. Ändert sich danach etwas, siehst du es.
- Gewinn: Einnahmen und Ausgaben für jeden Zeitraum, daneben das Vorjahr. Hinter jeder Zahl stehen die Buchungen.
- Einnahmenüberschussrechnung: geordnet wie die Anlage EÜR. Es zählt, wann Geld geflossen ist.
- Anschaffungen: Das Backend rechnet die Abschreibungen aus und legt sie als Entwürfe an.
- Neue Steuerschlüssel trennen Waren und Dienstleistungen im Ausland, denn sie stehen in verschiedenen Zeilen. Hast du die alten schon benutzt, zeigt dir die Umsatzsteuer, was noch festzulegen ist.

## 0.11.0
- Neu in der Buchhaltung: „Bank“. Du lädst die Umsätze bei deiner Bank herunter und liest sie ein, als CAMT oder CSV. Was schon da ist, wird übersprungen.
- Das Backend sucht zu jedem Umsatz die passende Rechnung oder Buchung und schlägt sie vor. Sichere Vorschläge übernimmst du mit einem Klick, daraus werden Entwürfe.
- Für Wiederkehrendes wie Miete oder Kontogebühren legst du Regeln an.
- Ein Vergleich zeigt, ob der Kontostand der Bank zu deiner Buchhaltung passt.
- Eine Überweisung, die schon über die Bank gebucht ist, kommt aus „Zahlung“ nicht noch einmal. Umgekehrt siehst du, welche Rechnungen laut Bank bezahlt, dort aber noch offen sind.

## 0.10.1
- Die Buchhaltung aus 0.10.0 ließ sich nicht einrichten, weil im Update zwei Dateien fehlten. Sie sind jetzt dabei. Alles andere war nicht betroffen.

## 0.10.0
- Neuer Menüpunkt „Buchhaltung“, anfangs nur für Administratoren. **Er ist noch im Aufbau und nicht für die echte Buchhaltung gedacht.** Bankumsätze, Gewinnermittlung und die Übergabe an das Steuerbüro folgen.
- Einnahmen und Ausgaben buchst du mit wenigen Angaben, die Steuer rechnet das Backend aus. Für Fachleute gibt es eine Ansicht mit Soll und Haben.
- Jede Buchung ist zuerst ein Entwurf. Nach dem Festschreiben lässt sie sich nicht mehr ändern, nur noch stornieren. Fertige Monate lassen sich sperren.
- Belege lädst du als PDF oder Foto hoch und buchst sie mit dem Beleg daneben. E-Rechnungen liest das Backend selbst und füllt das Formular aus.
- „Offen“ zeigt, wer dir Geld schuldet und wem du etwas schuldest. Teilzahlungen, Skonto und Rückzahlungen rechnet das Backend mit der richtigen Steuer aus, auch wenn die Umsatzsteuer erst mit der Zahlung fällig wird.
- Rechnungen, Zahlungen und Abbuchungen aus „Zahlung“ kommen auf Wunsch als Entwürfe in die Buchhaltung, auch die Gebühren von Stripe.
- Dazu gehören Journal, Kontenblätter, Summen- und Saldenliste, ein einfacher Kontenplan, Steuerschlüssel und ein Verlauf, der jede Änderung dauerhaft festhält. Mehrere Firmen bekommen getrennte Bücher.
- Die Buchhaltung hat eine eigene Datenbank mit eigenen Sicherungen. Spielst du eine Sicherung der Website zurück, bleiben die Buchungen, wie sie sind.

## 0.9.0
- Neu unter „System“: „Websites“. Dort behältst du andere Websites mit WSMB-Digital von einer Stelle aus im Blick: ob sie laufen, welche Version sie haben, wann die letzte Sicherung entstand und ob es Fehler gibt. Was dringend ist, steht oben und auf der Übersicht.
- Dafür erlaubst du auf der anderen Website unter „System“, „Überwachung“ das Mitlesen und bekommst einen Code. Übertragen werden nur technische Angaben, keine Kundendaten. Ohne diesen Schritt ändert sich nichts.
- Fällt eine Website aus oder fehlt eine aktuelle Sicherung, kommt auf Wunsch eine E-Mail. Damit das schnell geht, richtest du im Hosting einmal einen Zeitplan ein. Den Befehl dafür zeigt das Backend.
- Übersicht, „Verträge“ und „Rechnungen“ sind bei vielen Einträgen deutlich schneller. Lange Listen sind jetzt auf Seiten mit je 50 Einträgen verteilt. Bei mehreren Tausend Rechnungen im Jahr konnte die Liste vorher ganz ausfallen.
- Scrollleisten im Backend sind jetzt schmal und unauffällig. Auf niedrigen Bildschirmen rückt das Menü links zusammen und passt meist ganz ohne Scrollen.

## 0.8.0
- Unten rechts gibt es jetzt auf jeder Seite ein Fragezeichen. Dahinter stehen kurze Anleitungen, zuerst die zur geöffneten Seite. Du kannst auch eine Frage eintippen, zum Beispiel „Wie storniere ich eine Rechnung?“.
- Jeder sieht nur Anleitungen zu Bereichen, die für ihn freigegeben sind.
- Unter „System“ siehst du, ob SPF und DMARC für deine Absender-Domain eingetragen sind. Fehlen sie, landen E-Mails an Kunden leicht im Spam-Ordner.
- Wer auf der Website einen Termin anfragt, wird gebeten, auch im Spam-Ordner nach der Bestätigung zu sehen.

## 0.7.0
- Rechnungen aus Verträgen: Beim Vertrag stellst du einmal ein, wie abgerechnet wird. Danach schreibt das Backend jede Rechnung von selbst und schickt sie dem Kunden per E-Mail, täglich, wöchentlich, monatlich, vierteljährlich, halbjährlich, jährlich oder einmalig.
- Neuer Menüpunkt „Zahlung“: Dort findest du alle Rechnungen und richtest Konten, Rechnungsvorlagen und das Abbuchen ein.
- Mehrere Konten: Jedes hat seine eigene IBAN, Anschrift und Steuernummer. Im Vertrag oder in der Rechnungsvorlage wählst du aus, welches gilt. Eine Vorlage legt außerdem Zahlungsfrist und Texte der Rechnung fest.
- Mit dem Ende des Vertrags hören die Rechnungen auf, auch wenn die Kündigung aus dem Kundenbereich noch niemand bearbeitet hat. Der letzte Zeitraum wird auf den Tag genau berechnet.
- Automatisch abbuchen: Unter „Zahlung“, „Abbuchen“ führt dich eine Anleitung mit Links durch die Einrichtung bei Stripe, für jedes Konto einzeln. Danach richtet der Kunde seine Zahlung einmal im Kundenbereich ein, per SEPA-Lastschrift oder Karte. Danach wird jede Rechnung von selbst abgebucht, bis der Vertrag endet. Kontodaten sieht nur Stripe. Mit einem Testschlüssel lässt sich alles ohne echtes Geld ausprobieren.
- Klappt eine Abbuchung nicht, steht der Kunde mit dem Grund auf der Übersicht. Er bekommt eine E-Mail, und es wird erst weiter abgebucht, wenn du es noch einmal auslöst oder er eine neue Zahlungsart einrichtet. Rückzahlungen gehen direkt bei der Rechnung.
- Wer nicht rechtzeitig bezahlt, steht rot auf der Übersicht. Eine Zahlungserinnerung geht mit einem Klick raus.
- Jede Rechnung gibt es als PDF mit QR-Code zum Überweisen, für Firmen zusätzlich als E-Rechnung. Ausgestellte Rechnungen lassen sich nicht ändern, nur stornieren.
- Kunden sehen ihre Rechnungen auch im Kundenbereich. Für den Steuerberater lädst du einen Monat oder ein Jahr als ZIP-Datei herunter.
- „Zahlung“ sehen anfangs nur Administratoren. Lege dort zuerst ein Konto an. Danach muss die Datenschutzerklärung unter „Rechtliches“ einmal neu übernommen werden.

## 0.6.0
- Neuer Kundenbereich auf der Website: Kunden melden sich mit einem Code aus einer E-Mail an, ein Passwort gibt es nicht. Hinein kommt nur, wen du in der Akte einlädst.
- Verträge kündigen: Der Kunde sieht die Verträge, die du in seiner Akte eingetragen hast, und kann sie dort kündigen. Das Vertragsende berechnet das Backend. Er bekommt sofort eine Eingangsbestätigung, du prüfst die Kündigung und trägst das Ende mit einem Klick ein.
- Außerdem gibt es dort Termine, freigegebene Dateien, Nachrichten und Kontaktdaten. Jeder Teil lässt sich abschalten. Geänderte Kontaktdaten gelten erst, wenn du sie übernimmst.
- „So sieht es der Kunde“ in der Akte zeigt dir genau seine Ansicht.
- Der Kundenbereich ist anfangs aus, und nur Administratoren sehen ihn im Backend. Er braucht eine Seite im Design und den E-Mail-Versand. Nach dem Einschalten muss die Datenschutzerklärung unter „Rechtliches“ einmal neu übernommen werden.

## 0.5.0
- Neuer Menüpunkt „Termine“ mit einem Kalender wie in einer Kalender-App, nach Tag oder Woche. Ein Klick auf eine freie Stelle trägt einen Termin ein, Urlaub und andere Zeiten lassen sich sperren.
- Terminarten legst du selbst an, mit Dauer, Ort, Pause danach, Vorlauf und eigener Farbe im Kalender. Was noch nicht bestätigt ist, ist immer rot. Arbeiten mehrere Personen mit Terminen, bekommt jede einen eigenen Kalender mit eigenen Zeiten.
- Besucher können auf der Website freie Zeiten ansehen und einen Termin anfragen, wenn das Design eine Seite dafür hat. Jede Buchung ist erst eine Anfrage und hält die Zeit frei. Erst nach deiner Bestätigung bekommt der Besucher eine E-Mail mit Kalenderdatei.
- Über einen Link in der E-Mail kann er absagen oder um einen anderen Zeitpunkt bitten. Am Tag vorher geht auf Wunsch eine Erinnerung raus.
- Mit einem geheimen Link siehst du deine Termine auch in der Kalender-App auf dem Handy.
- Termine stehen auch in der Akte des Kunden, samt Auskunft und Löschen. Vergangene Termine löscht das Backend nach 12 Monaten, die Frist ist einstellbar.
- „Termine“ sehen anfangs nur Administratoren. Können Besucher Termine anfragen, muss die Datenschutzerklärung unter „Rechtliches“ einmal neu übernommen werden.

## 0.4.0
- Neue Kundenverwaltung: Akten mit Kontaktdaten, Ansprechpartnern, Notizen und Dateien. Wie der Menüpunkt heißt, zum Beispiel „Mitglieder“, lässt sich einstellen.
- Eine Anfrage von der Website lässt sich mit einem Klick in eine Akte übernehmen. Vorhandene Listen liest das Backend als CSV-Datei ein, die Kundenliste gibt es für Excel.
- Verträge mit Mindestlaufzeit, Verlängerung und Kündigungsfrist. Das Backend berechnet, bis wann gekündigt werden muss, und erinnert auf der Übersicht und auf Wunsch per E-Mail.
- Zu jeder Akte gibt es eine Auskunft mit allen gespeicherten Daten und endgültiges Löschen.
- „Kunden“ und „Verträge“ sehen anfangs nur Administratoren. Freigeben lassen sie sich unter „Benutzer“.
- Sobald die erste Akte angelegt ist, bekommt die Datenschutzerklärung einen passenden Abschnitt. Sie muss danach unter „Rechtliches“ einmal neu übernommen werden.

## 0.3.2
- Das Diagramm in den Analysen, bei jeder Seite und im PDF zeigt Besucher und Aufrufe zusammen, mit Zahlen an der Seite. Die Tabelle dazu lässt sich für Excel herunterladen.
- „Medien“ heißt jetzt „Uploads“ und zeigt neben den Bildern auch alle Dateien, die in Einträgen hochgeladen wurden.
- Unter „Benutzer“ lässt sich einstellen, wer im Backend Dateien hochladen und herunterladen darf. Bisherige Benutzer behalten beides. Für Besucher der Website ändert sich nichts.
- Analysen und SEO sind anfangs nur für Administratoren sichtbar. Wurde die Freigabe für den Kunden noch nie gespeichert, sieht er die Analysen nach dem Update nicht mehr. Eine gespeicherte Freigabe bleibt, wie sie ist.

## 0.3.1
- Alles, was sich veröffentlichen lässt, steht jetzt gesammelt unter „Inhalte“ statt in einzelnen Menüpunkten.
- Bietet das Design nichts zum Veröffentlichen an, sieht der Administrator dort einen Hinweis.

## 0.3.0
- Inhalte wie Neuigkeiten oder Stundenpläne: Welche es gibt, legt das Design fest. Jede Art bekommt einen eigenen Menüpunkt mit den passenden Feldern.
- Einträge als Entwurf speichern, vorher ansehen, sofort oder an einem bestimmten Tag veröffentlichen und von selbst ablaufen lassen.
- Einträge können an mehreren Stellen erscheinen, zum Beispiel zusätzlich in einem Slider auf der Startseite.
- Dateien wie PDF, Word oder Excel hochladen. Beim Austauschen bleibt der Link gleich, Downloads werden gezählt.
- Einzelne Seiten lassen sich mit einem Passwort schützen, samt ihren Dateien.
- Die heruntergeladene Sicherung enthält auch alle Dateien. Das Backend erinnert einmal im Monat daran.
- An bestehenden Websites ändert sich nichts, bis ihr Design solche Inhalte bekommt. Der Kunde sieht sie erst nach der Freigabe unter „Benutzer“.

## 0.2.0
- Kundenadmins sehen genau, was für den Kunden freigegeben ist, und laden ihre Mitarbeiter selbst ein.
- Jeder Mitarbeiter hat eigene Rechte. Bisherige Redakteure sind jetzt Mitarbeiter und sehen dasselbe wie vorher.
- „Kunden einrichten“ und „Ansicht des Kunden“ helfen Administratoren bei der Übergabe.
- Für Kundenadmins ist die Zwei-Faktor-Anmeldung Pflicht.

## 0.1.1
- Neue Kundenprojekte lassen sich per Doppelklick anlegen.

## 0.1.0
- Updates: Das Backend sieht einmal am Tag nach neuen Versionen und spielt sie auf Klick selbst ein.
- Texte und Listen, die das Design freigibt, lassen sich im Backend ändern.
- Anfragen durchsuchen und als Excel-Tabelle herunterladen.
- Benachrichtigungen an mehrere Empfänger und eine Eingangsbestätigung für Besucher.
- Eigenen Namen und eigene E-Mail-Adresse im Konto ändern.
- Handys laden kleinere Bilder.
- Systemprüfung mit den letzten Fehlern, Wartungsmodus und eine schönere Fehlerseite.
- Feste Hauptadresse mit oder ohne „www“.

## 0.0.1
- Erste Version.
