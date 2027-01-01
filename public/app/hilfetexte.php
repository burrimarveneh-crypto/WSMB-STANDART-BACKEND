<?php
declare(strict_types=1);

/*
 * Anleitungen im Hilfezentrum. Aufbau:
 * Schlüssel => [Frage, wer sie sieht, Adminseiten (die erste öffnet der Knopf), Schritte, Suchwörter, Hinweis (freiwillig)]
 *
 * Wer sie sieht: ein oder mehrere Bereiche aus rechte.php (alle nötig), dazu „leitung“ (Kundenadmin und Administrator),
 * „admin“, „inhalte“ oder nichts, wenn die Anleitung für alle gilt.
 * Suchwörter: andere Wörter, mit denen jemand danach fragt. Was schon in Frage oder Schritten steht, braucht es dort nicht.
 * Beschriftungen in „…“ müssen genau so im Backend stehen, das prüft tests/hilfe.sh.
 * {mehrzahl} und {einzahl} stehen für die eingestellte Bezeichnung der Kunden.
 */
const HILFETEXTE = [
    // Für alle
    'anfang' => ['Wie finde ich mich im Backend zurecht?', [], ['index'], [
        'Links im Menü steht alles, was die Website betrifft. Am Handy öffnest du es mit den drei Strichen oben links.',
        'Auf der Übersicht siehst du, was gerade wartet, zum Beispiel neue Nachrichten.',
        'Oben rechts beim Symbol mit der Person findest du dein Konto und „Abmelden“.',
        'Mit „Website ansehen“ öffnest du die Website so, wie Besucher sie sehen.',
    ], 'start anfänger überblick menü navigation bedienung einführung', 'Du siehst nur, was für dich freigegeben ist.'],
    'passwort' => ['Wie ändere ich mein Passwort?', [], ['konto'], [
        'Öffne oben rechts „Mein Konto“.',
        'Trage unter „Passwort ändern“ zuerst dein aktuelles und dann zweimal das neue Passwort ein.',
        'Klicke auf „Passwort ändern“. Auf anderen Geräten wirst du dabei abgemeldet.',
    ], 'kennwort neu wechseln login zugang'],
    'passwort-vergessen' => ['Was mache ich, wenn ich mein Passwort vergessen habe?', [], ['konto'], [
        'Klicke auf der Anmeldeseite auf „Passwort vergessen?“ und gib deine E-Mail-Adresse ein.',
        'Öffne den Link aus der E-Mail. Sieh auch im Spam-Ordner nach.',
        'Lege ein neues Passwort fest.',
    ], 'kennwort verloren zurücksetzen anmelden geht nicht einloggen', 'Kommt keine E-Mail an, kann dir jemand mit Zugriff auf die Benutzer einen neuen Zugangslink geben.'],
    'eigene-email' => ['Wie ändere ich meinen Namen oder meine E-Mail-Adresse?', [], ['konto'], [
        'Öffne oben rechts „Mein Konto“.',
        'Ändere Name oder E-Mail. Für eine neue E-Mail-Adresse brauchst du dein aktuelles Passwort.',
        'Klicke auf „Speichern“. An die neue Adresse geht ein Code.',
        'Gib den Code ein. Ab dann meldest du dich mit der neuen Adresse an.',
    ], 'mail adresse login konto profil', 'Bis du den Code eingibst, gilt die alte Adresse. So sperrt dich kein Tippfehler aus.'],
    'email-bestaetigen' => ['Warum soll ich meine E-Mail-Adresse bestätigen?', [], ['konto', 'email-bestaetigen'], [
        'Klicke auf „Code schicken“ und sieh in dein Postfach, auch in den Spam-Ordner.',
        'Gib die 6 Ziffern aus der neuesten E-Mail ein und klicke auf „Bestätigen“.',
        'Ist die Adresse falsch, klappe „Die Adresse stimmt nicht“ auf und trage die richtige ein.',
    ], 'mail code verifizieren verifikation bestätigung echt prüfen', 'Das ist nur einmal nötig. Ohne echtes Postfach kämst du nicht mehr hinein, wenn du dein Passwort vergisst.'],
    'zwei-faktor' => ['Wie richte ich die Zwei-Faktor-Anmeldung oder ein neues Handy ein?', [], ['zwei-faktor', 'konto'], [
        'Installiere auf dem Handy eine Authenticator-App, zum Beispiel Google Authenticator oder Aegis.',
        'Öffne oben rechts „Mein Konto“ und dort den Punkt zur Zwei-Faktor-Anmeldung.',
        'Bestätige dein Passwort und scanne den Code mit der App.',
        'Bewahre die Notfallcodes sicher auf. Damit kommst du auch ohne Handy in dein Konto.',
    ], '2fa code app authenticator sicherheit handy verloren smartphone notfallcodes', 'Handy und Notfallcodes verloren? Dann kann jemand mit Zugriff auf die Benutzer die Zwei-Faktor-Anmeldung zurücksetzen.'],
    'aussehen' => ['Wie stelle ich das Backend auf dunkel um?', [], ['einstellungen'], [
        'Öffne links „Einstellungen“.',
        'Wähle unter „Aussehen“ zwischen „Hell“ und „Dunkel“.',
        'Klicke auf „Speichern“. Das gilt nur für dich.',
    ], 'dark mode dunkelmodus nachtmodus farbe hell'],

    // Anfragen
    'anfrage-beantworten' => ['Wie beantworte ich eine Anfrage?', 'anfragen', ['anfragen', 'anfrage'], [
        'Öffne links „Anfragen“ und klicke auf die Nachricht.',
        'Klicke auf „Per E-Mail antworten“. Dein E-Mail-Programm öffnet sich.',
        'Schreibe deine Antwort dort und schicke sie ab.',
    ], 'nachricht kontaktformular antworten schreiben lesen besucher', 'Das Backend verschickt die Antwort nicht selbst. Sie steht deshalb nur in deinem E-Mail-Programm.'],
    'anfrage-loeschen' => ['Wie lösche ich Anfragen?', 'anfragen', ['anfragen', 'anfrage'], [
        'Eine einzelne löschst du in der geöffneten Anfrage unter „Anfrage löschen“.',
        'Viele auf einmal löschst du in der Liste ganz unten unter „Alte Anfragen löschen“.',
    ], 'entfernen aufräumen nachricht datenschutz', 'Gelöschte Anfragen kommen nicht zurück.'],
    'anfragen-tabelle' => ['Wie lade ich Anfragen als Tabelle herunter?', ['anfragen', 'herunterladen'], ['anfragen'], [
        'Öffne links „Anfragen“. Grenze die Liste bei Bedarf mit der Suche ein.',
        'Klicke oben auf „Als Tabelle“. Die Datei öffnest du in Excel oder einem ähnlichen Programm.',
    ], 'excel csv export exportieren'],
    'eingangsbestaetigung' => ['Wie bekommen Besucher automatisch eine Antwort?', 'anfragen', ['eingangsbestaetigung', 'anfragen'], [
        'Öffne „Anfragen“ und oben „Eingangsbestätigung“.',
        'Schalte „Besuchern automatisch antworten“ ein und passe Betreff und Text an.',
        'Klicke auf „Speichern“.',
    ], 'autoresponder bestätigung formular danke mail', 'Dafür muss der E-Mail-Versand eingerichtet sein.'],

    // Kunden
    'kunde-anlegen' => ['Wie lege ich eine neue Akte an?', 'kunden', ['kunde-bearbeiten', 'kunden'], [
        'Öffne links „{mehrzahl}“ und klicke oben auf „{einzahl} anlegen“.',
        'Trage den Namen und die Kontaktdaten ein. Bei einer Firma genügt der Firmenname.',
        'Klicke auf „Speichern“. Danach kannst du Notizen und Dateien ergänzen.',
    ], 'kunde neu hinzufügen erstellen eintragen interessent stammdaten'],
    'kunden-einlesen' => ['Wie übernehme ich eine Liste aus Excel?', ['kunden', 'hochladen'], ['kunden-einlesen', 'kunden'], [
        'Speichere die Liste in Excel mit „Speichern unter“ als CSV-Datei. In der ersten Zeile stehen die Überschriften.',
        'Öffne links „{mehrzahl}“ und klicke unten auf „Liste einlesen“.',
        'Wähle die Datei aus und klicke auf „Vorschau ansehen“.',
        'Prüfe, ob jede Spalte im richtigen Feld landet, und klicke auf „Jetzt anlegen“.',
    ], 'import importieren csv kundenliste tabelle hochladen umzug'],
    'akte-notiz' => ['Wie halte ich Notizen und Dateien in einer Akte fest?', 'kunden', ['kunden', 'kunde', 'kundennotiz', 'ansprechpartner'], [
        'Öffne links „{mehrzahl}“ und dort die Akte.',
        'Schreibe unter „Notizen“ deinen Text und klicke auf „Notiz speichern“. Mit „Anheften“ bleibt eine Notiz oben.',
        'Dateien fügst du weiter unten unter „Dateien“ hinzu.',
    ], 'kunde dokument vermerk hochladen telefonat bemerkung', 'Notizen sind immer intern. Dateien sieht der Kunde nur, wenn du sie für den Kundenbereich freigibst.'],
    'akte-loeschen' => ['Wie lösche ich eine Akte oder gebe Auskunft über gespeicherte Daten?', 'kunden', ['kunden', 'kunde'], [
        'Öffne links „{mehrzahl}“ und dort die Akte.',
        'Klappe ganz unten „Auskunft und Löschen“ auf.',
        'Mit „Auskunft herunterladen“ bekommst du alle gespeicherten Angaben als Datei, sofern du Dateien herunterladen darfst.',
        'Zum Löschen setzt du das Häkchen und klickst auf „Endgültig löschen“.',
    ], 'kunde entfernen dsgvo datenschutz auskunft daten', 'Rechnungen bleiben erhalten, bis ihre Aufbewahrungsfrist vorbei ist.'],
    'kundenbezeichnung' => ['Wie nenne ich „Kunden“ anders, zum Beispiel „Mitglieder“?', ['kunden', 'leitung'], ['kundenbezeichnung', 'kunden'], [
        'Öffne die Liste und klicke unten auf „Bezeichnung ändern“.',
        'Trage Mehrzahl und Einzahl ein und klicke auf „Speichern“.',
    ], 'umbenennen patienten mandanten gäste name wort'],

    // Verträge
    'vertrag-anlegen' => ['Wie lege ich einen Vertrag an?', 'vertraege', ['vertraege', 'vertrag-bearbeiten', 'kunde'], [
        'Öffne die Akte und klicke bei „Verträge“ auf „Hinzufügen“.',
        'Trage Titel, Beginn, Betrag und die Regeln zur Kündigung ein.',
        'Klicke auf „Speichern“. Das Ende und die Fristen berechnet das Backend selbst.',
    ], 'abo laufzeit neu hinzufügen kunde erstellen', 'Verträge legst nur du an. Auf der Website kann niemand einen abschließen.'],
    'vertragsvorlage' => ['Wie spare ich mir Arbeit bei gleichen Verträgen?', 'vertraege', ['vertragsvorlagen', 'vertraege'], [
        'Öffne „Verträge“ und oben „Vorlagen“.',
        'Klicke auf „Vorlage anlegen“, trage die Regeln ein und klicke auf „Speichern“.',
        'Beim nächsten Vertrag wählst du die Vorlage aus. Sie füllt die Felder aus.',
    ], 'muster standard wiederholen vertragsvorlage'],
    'kuendigung-eintragen' => ['Wie trage ich eine Kündigung ein?', 'vertraege', ['vertraege', 'vertrag'], [
        'Öffne „Verträge“ und dort den Vertrag.',
        'Klappe „Kündigung eintragen“ auf und trage ein, wann die Kündigung eingegangen ist.',
        'Prüfe den vorgeschlagenen letzten Vertragstag und klicke auf „Kündigung speichern“.',
    ], 'kündigen beenden vertragsende frist brief', 'Eine Kündigung aus dem Kundenbereich steht schon im Vertrag. Prüfe dort den Tag und klicke auf „Vertragsende eintragen“.'],
    'vertragserinnerung' => ['Wie werde ich rechtzeitig an Fristen erinnert?', ['vertraege', 'leitung'], ['vertragserinnerung', 'vertraege'], [
        'Öffne „Verträge“ und oben „Erinnerungen“.',
        'Wähle, wie lange vorher du Bescheid bekommen möchtest, und trage bei Bedarf eine E-Mail-Adresse ein.',
        'Klicke auf „Speichern“.',
    ], 'benachrichtigung verlängerung kündigungsfrist ablauf'],

    // Zahlung
    'zahlung-anfang' => ['Was brauche ich, damit Rechnungen entstehen?', ['rechnungen', 'leitung'], ['zahlungskonten', 'rechnungen'], [
        'Lege unter „Zahlung“ bei „Konten“ ein Konto an. Dort stehen IBAN, Name, Anschrift und Steuernummer.',
        'Lege bei Bedarf unter „Vorlagen“ fest, wie lange der Kunde Zeit zum Bezahlen hat und welche Texte auf der Rechnung stehen.',
        'Öffne den Vertrag, schalte bei der Abrechnung „Rechnungen automatisch schreiben“ ein und wähle Konto und Umsatzsteuer.',
    ], 'rechnung schreiben erstellen einrichten iban konto automatisch', 'Bist du bei der Umsatzsteuer unsicher, frage dein Steuerbüro.'],
    'vertrag-abrechnen' => ['Wie rechne ich einen Vertrag automatisch ab?', ['rechnungen', 'vertraege'], ['vertraege', 'vertrag', 'vertrag-abrechnung'], [
        'Öffne „Verträge“ und dort den Vertrag. Betrag und Zahlung müssen eingetragen sein.',
        'Öffne den Punkt „Abrechnung“ und schalte „Rechnungen automatisch schreiben“ ein.',
        'Wähle, ab wann berechnet wird, dazu Konto und Umsatzsteuer.',
        'Klicke auf „Speichern“. Die Rechnungen entstehen ab jetzt von selbst und gehen per E-Mail raus.',
    ], 'rechnung erstellen schreiben neue rechnung monatlich abo abrechnung', 'Mit einer Kündigung endet die Abrechnung von selbst zum Vertragsende.'],
    'zahlung-eintragen' => ['Wie trage ich ein, dass eine Rechnung bezahlt ist?', 'rechnungen', ['rechnungen', 'rechnung'], [
        'Öffne „Zahlung“ und dort die Rechnung.',
        'Trage unter „Zahlungen“ Betrag, Datum und Art ein.',
        'Klicke auf „Zahlung eintragen“.',
    ], 'überweisung überwiesen geld eingang bar beglichen', 'Bei automatischen Abbuchungen passiert das von selbst.'],
    'zahlungserinnerung' => ['Was mache ich, wenn jemand nicht bezahlt?', 'rechnungen', ['rechnungen', 'rechnung'], [
        'Öffne „Zahlung“. Oben unter „Nicht bezahlt“ stehen alle betroffenen Rechnungen.',
        'Öffne die Rechnung und klicke auf „Zahlungserinnerung schicken“.',
        'Ist eine Abbuchung fehlgeschlagen, steht der Grund in der Rechnung. Dort kannst du sie auch noch einmal beauftragen.',
    ], 'kunde nicht bezahlt zahlt mahnung mahnen überfällig offen säumig rücklastschrift fehlgeschlagen'],
    'rechnung-stornieren' => ['Wie storniere oder korrigiere ich eine Rechnung?', 'rechnungen', ['rechnungen', 'rechnung'], [
        'Öffne „Zahlung“ und dort die Rechnung. Prüfe, was falsch ist.',
        'Soll eine richtige Rechnung nachkommen, ändere zuerst die Angaben in der Akte oder im Vertrag.',
        'Klappe in der Rechnung „Rechnung stornieren“ auf. Für eine neue Rechnung schaltest du „Gleich neu schreiben“ ein.',
        'Klicke auf „Stornieren“. Es entsteht eine Stornorechnung.',
    ], 'storno falsch fehler ändern löschen berichtigen gutschrift', 'Eine ausgestellte Rechnung lässt sich nicht ändern oder löschen. Hat der Kunde schon bezahlt, zahle das Geld auf der stornierten Rechnung zurück.'],
    'geld-zurueck' => ['Wie zahle ich einem Kunden Geld zurück?', 'rechnungen', ['rechnungen', 'rechnung'], [
        'Öffne „Zahlung“ und dort die Rechnung.',
        'Wurde über Stripe abgebucht, klappe „Geld über Stripe zurückzahlen“ auf, trage den Betrag ein und setze das Häkchen. Klicke dann auf „Zurückzahlen“.',
        'Sonst überweise das Geld selbst und trage es unter „Zahlungen“ mit der Art „Rückzahlung“ ein.',
    ], 'erstattung erstatten rückerstattung zurücküberweisen guthaben'],
    'rechnung-schicken' => ['Wie schicke ich eine Rechnung noch einmal?', 'rechnungen', ['rechnungen', 'rechnung'], [
        'Öffne „Zahlung“ und dort die Rechnung.',
        'Klicke auf „Per E-Mail schicken“. Die Rechnung geht an die E-Mail-Adresse aus der Akte.',
        'Mit „PDF ansehen“ kannst du sie auch selbst öffnen, sofern du Dateien herunterladen darfst.',
    ], 'senden versenden pdf drucken herunterladen e-rechnung xrechnung'],
    'rechnungen-steuerbuero' => ['Wie bekommt mein Steuerbüro alle Rechnungen?', ['rechnungen', 'herunterladen'], ['rechnungen'], [
        'Öffne „Zahlung“.',
        'Wähle den Zeitraum und klicke auf „Anzeigen“.',
        'Klicke auf „Herunterladen“. Du bekommst alle Rechnungen dieses Zeitraums in einer Datei.',
    ], 'steuerberater buchhaltung export finanzamt zip'],
    'zahlungskonto' => ['Wie benutze ich mehrere Bankkonten?', ['rechnungen', 'leitung'], ['zahlungskonten'], [
        'Öffne „Zahlung“ und oben „Konten“.',
        'Klicke auf „Konto anlegen“ und trage IBAN, Name, Anschrift und Steuernummer ein.',
        'Wähle das Konto danach in einer Vorlage oder direkt beim Vertrag aus.',
    ], 'bank iban firma zweites konto steuernummer absender'],
    'rechnungsvorlage' => ['Wie ändere ich Texte und Zahlungsfrist auf Rechnungen?', ['rechnungen', 'leitung'], ['rechnungsvorlagen', 'rechnungen'], [
        'Öffne „Zahlung“ und oben „Vorlagen“.',
        'Öffne eine Vorlage oder klicke auf „Vorlage anlegen“.',
        'Ändere Texte und Frist und klicke auf „Speichern“. Das gilt ab der nächsten Rechnung.',
    ], 'rechnungsvorlage zahlungsziel tage begrüßung layout'],
    'rechnungsnummer' => ['Wie ändere ich die Rechnungsnummern?', ['rechnungen', 'leitung'], ['rechnungseinstellungen'], [
        'Öffne „Zahlung“ und oben „Einstellungen“.',
        'Ändere unter „Nummern“ den Anfang der Nummer.',
        'Klicke auf „Speichern“. Schon ausgestellte Rechnungen behalten ihre Nummer.',
    ], 'nummernkreis fortlaufend re'],
    'abbuchen' => ['Wie lasse ich Beträge automatisch abbuchen?', ['rechnungen', 'leitung'], ['zahlungen'], [
        'Öffne „Zahlung“ und oben „Abbuchen“.',
        'Folge der Anleitung auf der Seite. Du brauchst ein Konto beim Zahlungsdienst Stripe.',
        'Probiere alles zuerst mit dem Testschlüssel aus. Dabei fließt kein echtes Geld.',
        'Schalte danach bei der Abrechnung des Vertrags „Automatisch abbuchen“ ein.',
        'Der Kunde bekommt eine E-Mail und richtet seine Zahlung einmal im Kundenbereich ein.',
    ], 'lastschrift sepa einziehen einzug stripe kreditkarte karte schlüssel', 'Den geheimen Schlüssel gibst du nur dort ein und schickst ihn niemandem.'],

    // Buchhaltung
    'buch-anfang' => ['Wie fange ich mit der Buchhaltung an?', ['buchhaltung', 'leitung'], ['buchhaltung', 'buchfirma'], [
        'Öffne links „Buchhaltung“. Beim ersten Mal legst du deine Firma an.',
        'Trage das Geschäftsjahr ein und wähle aus, wie der Gewinn ermittelt wird und ob du Umsatzsteuer berechnest.',
        'Lass den Haken bei „Einfachen Kontenplan mitliefern“ stehen, wenn du keinen eigenen hast.',
        'Klicke auf „Anlegen“. Weitere Firmen legst du später unter „Einrichtung“ an.',
    ], 'buchführung firma anlegen start einrichten geschäftsjahr eür bilanz kleinunternehmer', 'Die Buchhaltung ist noch im Aufbau. Benutze sie zum Ausprobieren, nicht für die echte Steuer.'],
    'buch-ausgabe' => ['Wie buche ich eine Ausgabe oder Einnahme?', 'buchhaltung', ['buchen', 'buchhaltung'], [
        'Öffne „Buchhaltung“ und klicke auf „Buchen“. Wähle oben „Ausgabe“ oder „Einnahme“.',
        'Trage ein, wofür es ist, und den Betrag so, wie er auf der Rechnung steht.',
        'Wähle die Art der Ausgabe und womit du bezahlt hast. Die Steuer schlägt das Backend vor.',
        'Klicke auf „Als Entwurf speichern“ und sieh dir das Ergebnis an.',
    ], 'beleg rechnung eintragen kosten einkauf verkauf umsatz vorsteuer bezahlt quittung', 'Steuerfragen kann das Backend nicht beantworten. Bist du unsicher, frage dein Steuerbüro.'],
    'buch-umbuchung' => ['Wie buche ich Geld von einem Konto auf ein anderes?', 'buchhaltung', ['buchen'], [
        'Klicke in der Buchhaltung auf „Buchen“ und wähle „Umbuchung“.',
        'Unter „Von Konto“ steht, wo das Geld weggeht, unter „Nach Konto“, wo es ankommt.',
        'Trage den Betrag ein und klicke auf „Als Entwurf speichern“.',
    ], 'kasse bank abheben einzahlen überweisen privat transfer rechnung später bezahlt'],
    'buch-fach' => ['Wie buche ich mit Soll und Haben?', 'buchhaltung', ['buchen'], [
        'Klicke in der Buchhaltung auf „Buchen“ und wähle „Fachansicht“.',
        'Trage in jeder Zeile ein Konto und einen Betrag im Soll oder im Haben ein.',
        'Reichen die Zeilen nicht, klicke auf „Weitere Zeilen“.',
        'Unter der Tabelle siehst du, wie viel noch fehlt. Festschreiben geht erst, wenn beide Seiten gleich sind.',
    ], 'buchungssatz doppelte buchführung mehrere zeilen splitten aufteilen profi', 'Mit Steuerschlüssel trägst du den Betrag von der Rechnung ein, die Zeile für die Steuer entsteht von selbst.'],
    'buch-beleg' => ['Wie buche ich einen Beleg?', ['buchhaltung', 'hochladen'], ['belege', 'beleg'], [
        'Öffne „Buchhaltung“ und oben „Belege“.',
        'Wähle eine PDF, ein Foto oder eine E-Rechnung und klicke auf „Hochladen“. Am Handy kannst du den Beleg direkt fotografieren.',
        'Klicke beim Beleg auf „Als Ausgabe buchen“. Daneben siehst du den Beleg.',
        'Trage ein, was noch fehlt, und klicke auf „Als Entwurf speichern“.',
    ], 'rechnung hochladen foto quittung kassenbon scannen pdf xml zugferd xrechnung eingang', 'Eine E-Rechnung füllt das Formular von selbst aus. Einen Beleg zu einer Buchung, die es schon gibt, fügst du in der Buchung unter „Beleg hinzufügen“ dazu.'],
    'buch-offen' => ['Wie sehe ich, was noch nicht bezahlt ist?', 'buchhaltung', ['offen', 'buchzahlung'], [
        'Öffne „Buchhaltung“ und oben „Offen“.',
        'Wähle „Kunden schulden mir“ oder „Ich schulde“. Was am längsten fällig ist, steht oben.',
        'Klicke auf die Rechnung und trage unter „Zahlung eintragen“ ein, was gezahlt wurde.',
        'Wird ein Teil nicht mehr bezahlt, trage ihn bei „Skonto oder Nachlass in Euro“ ein.',
    ], 'offene posten forderungen verbindlichkeiten teilzahlung skonto überzahlung rückzahlung mahnung fällig überfällig', 'In die Liste kommt, was du beim Buchen mit „Forderungen“ oder „Verbindlichkeiten“ statt mit der Bank buchst.'],
    'buch-bank' => ['Wie hole ich meine Bankumsätze in die Buchhaltung?', ['buchhaltung', 'hochladen'], ['bank', 'bankkonto', 'bankspalten'], [
        'Lade im Online-Banking die Umsätze herunter, am besten als „CAMT“ (XML oder ZIP), sonst als CSV.',
        'Öffne „Buchhaltung“ und oben „Bank“. Hast du mehrere Bankkonten, wähle das richtige.',
        'Wähle unter „Umsätze einlesen“ die Datei und klicke auf „Einlesen“.',
        'Bei einer CSV-Datei fragt das Backend beim ersten Mal, was die Spalten bedeuten.',
    ], 'kontoauszug import camt csv mt940 online-banking sparkasse volksbank zahlungseingang einlesen', 'Du kannst Zeiträume doppelt einlesen, vorhandene Umsätze werden übersprungen. Hebe die Kontoauszüge deiner Bank trotzdem auf.'],
    'buch-umsatz' => ['Wie ordne ich einen Bankumsatz zu?', 'buchhaltung', ['bank', 'bankumsatz'], [
        'Öffne „Buchhaltung“ und oben „Bank“. Unter jedem offenen Umsatz steht der beste Vorschlag.',
        'Passt er, klicke auf „Übernehmen“. Mit „Alle übernehmen“ nimmst du alle sicheren auf einmal.',
        'Passt er nicht, klicke auf den Umsatz und wähle „Als Ausgabe buchen“, eine Umbuchung oder eine offene Rechnung.',
        'Prüfe die neuen Entwürfe in der Übersicht und schreibe sie fest.',
    ], 'zuordnen abgleich kontoabgleich zahlung rechnung bezahlt vorschlag offen lösen auslassen', 'Bezahlt jemand mehrere Rechnungen auf einmal, buche eine nach der anderen. Der Rest bleibt so lange offen.'],
    'buch-bankregel' => ['Wie bucht das Backend Miete und andere feste Kosten von selbst?', ['buchhaltung', 'leitung'], ['bankregeln', 'bankumsatz', 'bucheinrichtung'], [
        'Öffne „Buchhaltung“, „Bank“ und klicke auf den Umsatz.',
        'Klicke auf „Regel anlegen“ und prüfe den Text, an dem der Umsatz erkannt wird.',
        'Wähle das Konto, auf das gebucht wird, und klicke auf „Speichern“.',
        'Ab jetzt schlägt das Backend die Buchung bei jedem passenden Umsatz vor.',
    ], 'automatisch wiederkehrend dauerauftrag regel gebühren versicherung telefon', 'Auch mit einer Regel entstehen nur Entwürfe. Ist von demselben noch eine Rechnung offen, geht sie vor.'],
    'buch-kontostand' => ['Warum weicht der Kontostand der Bank ab?', 'buchhaltung', ['bank'], [
        'Prüfe, ob der Anfangsbestand gebucht ist: „Buchen“, „Umbuchung“, von „Anfangsbestände“ nach „Bank“.',
        'Prüfe, ob du alle Zeiträume eingelesen hast.',
        'Sieh unter „Ausgelassen“ nach, ob dort ein Umsatz fehlt.',
        'Suche im „Journal“ nach Buchungen, die doppelt sind.',
    ], 'saldo differenz abweichung stimmt nicht überein anfangsbestand eröffnung'],
    'buch-ust' => ['Wie mache ich die Umsatzsteuer-Voranmeldung?', 'buchhaltung', ['umsatzsteuer', 'auswertungen'], [
        'Schreibe zuerst alle Entwürfe des Zeitraums fest.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Umsatzsteuer“. Klicke auf den Monat oder das Quartal.',
        'Melde dich bei ELSTER an und tippe die Werte ein. Die kleine Nummer hinter jedem Betrag ist die Kennzahl im Formular.',
        'Vergleiche die Zahllast und sende die Voranmeldung bei ELSTER ab.',
        'Klicke hier auf „Habe ich abgegeben“.',
    ], 'elster finanzamt vorsteuer zahllast quartal monatlich ustva kennzahl abgeben frist dauerfristverlängerung berichtigen', 'Ändert sich später etwas, steht dort „Geändert“. Dann gibst du in ELSTER eine berichtigte Anmeldung ab. Wie oft du abgibst, stellst du auf derselben Seite ein.'],
    'buch-ust-zahlen' => ['Wie buche ich die Zahlung der Umsatzsteuer an das Finanzamt?', 'buchhaltung', ['buchen', 'umsatzsteuer'], [
        'Klicke in der Buchhaltung auf „Buchen“ und wähle „Umbuchung“.',
        'Wähle bei „Von Konto“ deine Bank und bei „Nach Konto“ „Umsatzsteuer an das Finanzamt“.',
        'Trage den Betrag ein und speichere. Bei einer Erstattung tauschst du die beiden Konten.',
    ], 'vorauszahlung erstattung überweisung steuer einfuhrumsatzsteuer zoll', 'Einfuhrumsatzsteuer vom Zoll buchst du genauso, aber auf „Einfuhrumsatzsteuer“.'],
    'buch-gewinn' => ['Wie sehe ich, was ich verdient habe?', 'buchhaltung', ['gewinn', 'auswertungen'], [
        'Öffne „Buchhaltung“, „Auswertungen“ und „Gewinn“.',
        'Wähle das Jahr, ein Quartal oder einen Monat und klicke auf „Anzeigen“.',
        'Daneben steht derselbe Zeitraum im Jahr davor. Klicke auf ein Konto, um die Buchungen dahinter zu sehen.',
    ], 'bwa ergebnis verlust umsatz kosten vergleich vorjahr auswertung', 'Hier zählt das Datum der Rechnung. Für die Steuer mit einer EÜR zählt, wann Geld geflossen ist.'],
    'buch-euer' => ['Wie komme ich an die Werte für die Anlage EÜR?', 'buchhaltung', ['euer', 'auswertungen'], [
        'Schreibe alle Entwürfe des Jahres fest und lege die Abschreibungen an.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Einnahmenüberschussrechnung“ und wähle das Jahr.',
        'Sieh nach, ob oben „Bitte prüfen“ steht, und kläre die Punkte.',
        'Entscheide unter „Rund um den Jahreswechsel“, zu welchem Jahr Zahlungen von Ende Dezember und Anfang Januar gehören.',
        'Tippe die Werte in ELSTER ein. Die kleine Nummer ist die Kennzahl im Formular.',
    ], 'einnahmenüberschussrechnung steuererklärung gewinnermittlung formular kennzahl zeile zufluss abfluss 10 tage regel', 'Lass die Werte am Anfang von einem Steuerbüro prüfen.'],
    'buch-anlage' => ['Wie schreibe ich einen Computer oder ein Auto ab?', ['buchhaltung', 'leitung'], ['anschaffungen', 'auswertungen'], [
        'Buche den Kauf als Ausgabe auf ein Konto für Anschaffungen, zum Beispiel „Einrichtung und Geräte“, und schreibe ihn fest.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Anschaffungen“. Klicke auf den Kauf unter „Noch nicht in der Liste“.',
        'Wähle, wie abgeschrieben wird, trage die Nutzungsdauer ein und speichere.',
        'Klicke nach dem Ende des Jahres auf „Entwürfe anlegen“ und schreibe die Entwürfe fest.',
    ], 'afa abschreibung anlagevermögen nutzungsdauer gwg geringwertig sammelposten degressiv laptop möbel fahrzeug', 'Was du schon vor dieser Buchhaltung gekauft hast, trägst du über „Ältere eintragen“ ein. Ziehst du beim Bezahlen Skonto ab, sinkt der Preis hier von selbst.'],
    'buch-anlage-weg' => ['Was mache ich, wenn ich ein Gerät verkaufe oder wegwerfe?', ['buchhaltung', 'leitung'], ['anschaffungen'], [
        'Hast du Geld dafür bekommen, buche es als Einnahme auf „Verkauf von Anschaffungen“.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Anschaffungen“ und klicke auf das Gerät.',
        'Trage unter „Verkauft, weggegeben oder kaputt“ den Tag ein.',
        'Klicke danach in der Liste auf „Entwürfe anlegen“. Der Rest, der noch nicht abgeschrieben war, wird mitgebucht.',
    ], 'abgang verkauf restwert restbuchwert verschrottet defekt entsorgt'],
    'buch-abschluss' => ['Wie schließe ich ein Geschäftsjahr ab?', ['buchhaltung', 'leitung'], ['jahresabschluss', 'auswertungen', 'buchjahre'], [
        'Schreibe alle Entwürfe des Jahres fest und sperre unter „Monate“ alle Monate.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Jahresabschluss“.',
        'Erledige, was mit „Fehlt“ markiert ist, und sieh dir die Punkte mit „Prüfen“ an.',
        'Klicke auf „Jahr abschließen“ und lade das PDF herunter.',
    ], 'jahresende abschließen sperren fertig silvester eigenkapital übertrag anfangsbestand eröffnung neues jahr', 'Bei einer Bilanz bestätigst du vorher, dass du Warenbestand, Rückstellungen und Kosten zwischen zwei Jahren geprüft hast. Lass den Abschluss am Anfang von einem Steuerbüro ansehen.'],
    'buch-abschluss-auf' => ['Wie ändere ich etwas in einem abgeschlossenen Jahr?', ['buchhaltung', 'leitung'], ['jahresabschluss', 'buchjahre'], [
        'Öffne „Buchhaltung“, „Auswertungen“ und „Jahresabschluss“ und wähle das Jahr.',
        'Klicke unten auf „wieder öffnen“ und schreibe dazu, warum.',
        'Öffne unter „Monate“ den letzten Monat, dann kannst du wieder buchen.',
        'Sperre den Monat danach wieder und schließe das Jahr neu ab.',
    ], 'öffnen korrigieren nachbuchen entsperren fehler steuerbüro fassung', 'Es geht nur beim zuletzt abgeschlossenen Jahr. Der alte Abschluss bleibt als frühere Fassung gespeichert.'],
    'buch-uebergabe' => ['Wie bekommt mein Steuerbüro die Buchhaltung?', ['buchhaltung', 'herunterladen'], ['uebergabe', 'auswertungen'], [
        'Schreibe zuerst alle Entwürfe fest, nur feste Buchungen kommen mit.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Übergabe“.',
        'Wähle Jahr und Zeitraum und klicke auf „Anzeigen“.',
        'Klicke auf „Paket herunterladen“ und gib die Datei deinem Steuerbüro.',
    ], 'steuerberater datev excel csv export exportieren belege zip herunterladen weitergeben', 'Bucht später jemand etwas in diesen Zeitraum, erscheint ein Hinweis. Beim nächsten Mal wählst du dann „Nur was neu ist“.'],
    'buch-datev' => ['Wie richte ich die DATEV-Datei ein?', ['buchhaltung', 'leitung'], ['steuerbuero', 'uebergabe', 'bucheinrichtung'], [
        'Öffne „Buchhaltung“, „Einrichtung“ und „Steuerbüro“.',
        'Trage Beraternummer und Mandantennummer ein und klicke auf „Speichern“. Beides nennt dir dein Steuerbüro.',
        'Klicke auf „Liste herunterladen“ und schicke sie dem Steuerbüro zum Ausfüllen.',
        'Wähle die ausgefüllte Liste aus und klicke auf „Einlesen“.',
    ], 'datev steuerberater beraternummer mandantennummer kontonummer skr03 skr04 automatik schlüssel', 'Fehlt eine Nummer, zeigt die Übergabe, welche. Bis dahin gibt es das Paket ohne DATEV-Datei. Bitte das Steuerbüro, die erste Datei zur Probe einzulesen.'],
    'buch-pruefung' => ['Was gebe ich dem Finanzamt bei einer Prüfung?', ['buchhaltung', 'leitung', 'herunterladen'], ['uebergabe'], [
        'Sprich zuerst mit deinem Steuerbüro ab, was die Prüfer sehen möchten.',
        'Öffne „Buchhaltung“, „Auswertungen“ und „Übergabe“ und wähle das Jahr.',
        'Klicke unten auf „Für eine Prüfung durch das Finanzamt“.',
        'Klicke auf „herunterladen“. Die Datei enthält auch den Verlauf aller Änderungen.',
    ], 'betriebsprüfung prüfer außenprüfung verlauf prüfsumme gobd nachweis'],
    'buch-bilanz' => ['Wie lese ich die Bilanz?', 'buchhaltung', ['bilanz', 'auswertungen'], [
        'Öffne „Buchhaltung“, „Auswertungen“ und „Bilanz“ und wähle das Jahr.',
        'Unter „Aktiva“ steht, was der Firma gehört: Geräte, Waren, offene Rechnungen und Geld.',
        'Unter „Passiva“ steht, woher das kommt: dein Eigenkapital, der Gewinn und die Schulden.',
        'Klicke auf eine Zeile, um die Buchungen dahinter zu sehen.',
    ], 'aktiva passiva vermögen schulden eigenkapital guv gewinn und verlustrechnung', 'Die Bilanz erscheint nur, wenn ein Geschäftsjahr so eingestellt ist. Mit einer EÜR brauchst du keine.'],
    'buch-lieferant' => ['Wie ändere ich einen Lieferanten?', 'buchhaltung', ['lieferanten'], [
        'Öffne „Buchhaltung“, dann oben „Offen“ und klicke auf „Lieferanten“.',
        'Klicke auf den Namen.',
        'Unter „Vorschlag beim Buchen“ legst du fest, was beim nächsten Mal vorgeschlagen wird.',
        'Klicke auf „Speichern“.',
    ], 'händler anlegen löschen iban anschrift kreditor', 'Neue Lieferanten entstehen von selbst, wenn du eine Ausgabe mit ihrem Namen buchst.'],
    'buch-uebernahme' => ['Wie kommen meine Rechnungen in die Buchhaltung?', ['buchhaltung', 'rechnungen', 'leitung'], ['buchuebernahme', 'bucheinrichtung'], [
        'Öffne „Buchhaltung“, „Einrichtung“ und „Rechnungen übernehmen“.',
        'Klicke auf das Konto und trage den ersten Tag ein.',
        'Prüfe, auf welche Konten gebucht wird, und klicke auf „Speichern und übernehmen“.',
        'In der Übersicht stehen jetzt Entwürfe. Prüfe sie und schreibe sie fest.',
    ], 'ausgangsrechnungen automatisch stripe gebühren abbuchungen vorschläge entwürfe import', 'Neue Rechnungen und Zahlungen kommen danach von selbst dazu. Festgeschrieben wird nie etwas automatisch.'],
    'buch-fest' => ['Was bedeutet Festschreiben?', ['buchhaltung', 'festschreiben'], ['buchhaltung', 'buchung'], [
        'Eine neue Buchung ist zuerst ein Entwurf. Du kannst sie ändern oder verwerfen, und sie zählt noch nirgends mit.',
        'Öffne den Entwurf, prüfe ihn und klicke auf „Festschreiben“. Er bekommt eine Nummer. Fällt dem Backend etwas auf, bestätigst du vorher, dass es stimmt.',
        'Ab dann lässt sich die Buchung nicht mehr ändern oder löschen. So verlangt es das Gesetz.',
        'Auf der Übersicht der Buchhaltung kannst du auch alle Entwürfe auf einmal festschreiben. Was dort mit „Bitte prüfen“ markiert ist, bleibt übrig.',
    ], 'endgültig abschließen entwurf bestätigen gobd unveränderlich bitte prüfen doppelt', '„Bitte prüfen“ heißt: Die Rechnung ist vielleicht schon eingetragen, ein Datum ist ungewöhnlich, oder die E-Rechnung ist an jemand anderen gerichtet.'],
    'buch-storno' => ['Wie berichtige ich eine falsche Buchung?', ['buchhaltung', 'festschreiben'], ['journal', 'buchung'], [
        'Öffne die Buchung im „Journal“.',
        'Klappe „Stornieren oder berichtigen“ auf.',
        'Klicke auf „Stornieren und neu buchen“. Die alte Buchung wird aufgehoben, und eine neue mit denselben Angaben öffnet sich.',
        'Ändere, was falsch war, und speichere.',
    ], 'fehler korrigieren löschen rückgängig storno falsch ändern', 'Ist es noch ein Entwurf, klickst du einfach auf „Ändern“.'],
    'buch-journal' => ['Wie finde ich eine Buchung wieder?', 'buchhaltung', ['journal'], [
        'Öffne in der Buchhaltung das „Journal“.',
        'Wähle Jahr und Zeitraum, bei Bedarf auch ein Konto.',
        'Suche nach Text, Belegnummer oder Buchungsnummer und klicke auf „Anzeigen“.',
    ], 'suchen liste alle buchungen filter beleg'],
    'buch-konten' => ['Wo sehe ich, wie viel auf einem Konto gebucht ist?', 'buchhaltung', ['buchkonten'], [
        'Öffne in der Buchhaltung „Konten“. Dort stehen alle Konten mit ihren Summen.',
        'Wähle oben Jahr und Zeitraum und klicke auf „Anzeigen“.',
        'Klicke auf eine Kontonummer. Du siehst jede Bewegung und den Stand danach.',
    ], 'saldo kontostand kontenblatt susa summen saldenliste bank kasse auswertung', 'Entwürfe sind darin nicht enthalten.'],
    'buch-monat' => ['Wie schließe ich einen Monat ab?', ['buchhaltung', 'festschreiben'], ['buchjahre'], [
        'Schreibe zuerst alle Entwürfe des Monats fest oder verwirf sie.',
        'Öffne in der Buchhaltung „Monate“.',
        'Klicke beim ersten offenen Monat auf „Monat sperren“. Danach lässt sich darin nichts mehr buchen.',
    ], 'monatsabschluss periode sperren öffnen schließen', 'Den zuletzt gesperrten Monat kann der Kundenadmin mit einer Begründung wieder öffnen.'],
    'buch-jahr' => ['Wie lege ich ein neues Geschäftsjahr an?', ['buchhaltung', 'leitung'], ['buchjahre'], [
        'Öffne in der Buchhaltung „Monate“.',
        'Klicke auf „Nächstes Geschäftsjahr“. Es schließt direkt an das letzte an.',
        'Hat sich bei der Steuer etwas geändert, klicke beim neuen Jahr auf „Steuer einstellen“.',
    ], 'jahreswechsel neues jahr kleinunternehmer umsatzsteuer istversteuerung sollversteuerung mitten im jahr', 'Die Umsatzsteuer kann auch mitten im Jahr wechseln. Du wählst dann den ersten Monat, ab dem es gilt. Monate mit festen Buchungen bleiben, wie sie sind.'],
    'buch-kontenplan' => ['Wie ändere ich den Kontenplan?', ['buchhaltung', 'leitung'], ['kontenplan', 'bucheinrichtung'], [
        'Öffne in der Buchhaltung „Einrichtung“ und dann „Kontenplan“.',
        'Mit „Konto anlegen“ kommt ein neues dazu. Ein vorhandenes änderst du mit einem Klick darauf.',
        'Wähle Art und Kategorie. Mit „Steuerschlüssel vorschlagen“ sparst du dir später Arbeit.',
        'Brauchst du ein Konto nicht mehr, nimm den Haken bei „Konto ist eingeschaltet“ weg.',
    ], 'sachkonto nummer skr03 skr04 kategorie hinzufügen abschalten', 'Wurde mit einem Konto schon gebucht, stehen Nummer, Art und Verwendung fest. Lege dann ein neues Konto an.'],
    'buch-einlesen' => ['Wie lese ich einen eigenen Kontenplan ein?', ['buchhaltung', 'leitung', 'hochladen'], ['kontenplan'], [
        'Bitte dein Steuerbüro um den Kontenplan als CSV-Datei mit den Spalten Nummer, Name und Art.',
        'Öffne in der Buchhaltung „Einrichtung“ und dann „Kontenplan“.',
        'Klappe „Kontenplan einlesen“ auf, wähle die Datei und klicke auf „Einlesen“.',
    ], 'import csv excel skr03 skr04 datev hochladen', 'Steht etwas Falsches in der Datei, wird nichts übernommen und du siehst, in welcher Zeile.'],
    'buch-steuer' => ['Was mache ich, wenn sich ein Steuersatz ändert?', ['buchhaltung', 'leitung'], ['steuerschluessel'], [
        'Öffne in der Buchhaltung „Einrichtung“ und dann „Steuerschlüssel“.',
        'Trage beim alten Schlüssel unter „Gilt bis“ den letzten Tag ein.',
        'Klicke auf „Schlüssel anlegen“ und lege ihn mit dem neuen Satz und demselben Kürzel ab dem nächsten Tag an.',
    ], 'mehrwertsteuer umsatzsteuer vorsteuer prozent satz mwst', 'Alte Buchungen behalten ihren Satz.'],
    'buch-verlauf' => ['Wer hat in der Buchhaltung was geändert?', ['buchhaltung', 'leitung'], ['buchverlauf', 'bucheinrichtung'], [
        'Öffne in der Buchhaltung „Einrichtung“ und dann „Verlauf“.',
        'Dort steht jede Änderung mit Zeit, Person und dem Stand vorher und nachher.',
        'Unter „Einrichtung“, „Echtheit“ siehst du, ob jemand die Daten außerhalb des Backends verändert hat.',
    ], 'protokoll nachvollziehen prüfsumme manipulation prüfung'],
    'buch-sicherung' => ['Wie hole ich einen alten Stand der Buchhaltung zurück?', 'admin', ['buchsicherung'], [
        'Öffne in der Buchhaltung „Einrichtung“ und dann „Sicherungen der Buchhaltung“.',
        'Klappe „Sicherung zurückspielen“ auf und wähle den Stand.',
        'Bestätige es mit deinem Passwort und klicke auf „Zurückspielen“.',
    ], 'backup wiederherstellen beschädigt', 'Alle Buchungen danach verschwinden. Das ist nur für den Notfall gedacht.'],

    // Kundenbereich
    'kundenbereich-einrichten' => ['Wie schalte ich den Kundenbereich ein?', ['kundenbereich', 'leitung'], ['kundenbereich-einstellungen', 'kundenbereich'], [
        'Öffne „{mehrzahl}“, dann „Kundenbereich“ und oben „Einstellungen“.',
        'Schalte „Kundenbereich auf der Website einschalten“ ein.',
        'Wähle, was es dort außer Verträgen gibt, und klicke auf „Speichern“.',
    ], 'login kundenkonto portal anmelden aktivieren', 'Das Design der Website braucht eine Seite dafür, und der E-Mail-Versand muss eingerichtet sein. Fehlt etwas, steht es unter „Kundenbereich“.'],
    'kundenbereich-zugang' => ['Wie bekommt ein Kunde Zugang zum Kundenbereich?', 'kundenbereich', ['kundenbereich', 'kunde'], [
        'Öffne die Akte. Dort muss eine E-Mail-Adresse eingetragen sein.',
        'Klicke unter „Kundenbereich“ auf „Einladen“.',
        'Der Kunde meldet sich mit seiner E-Mail-Adresse und einem Code an, den er per E-Mail bekommt. Ein Passwort braucht er nicht.',
    ], 'einladung login freischalten kundenkonto code'],
    'kundenbereich-ansehen' => ['Was sieht der Kunde im Kundenbereich?', 'kundenbereich', ['kundenbereich', 'kunde'], [
        'Öffne die Akte.',
        'Klicke unter „Kundenbereich“ auf „So sieht es der Kunde“.',
    ], 'ansicht vorschau sichtbar freigeben', 'Notizen und Bemerkungen sind dort nie zu sehen. Dateien nur, wenn du sie freigibst.'],
    'kundenbereich-nachricht' => ['Wie antworte ich auf eine Nachricht aus dem Kundenbereich?', 'kundenbereich', ['kundenbereich', 'kunde'], [
        'Öffne „{mehrzahl}“ und dann „Kundenbereich“. Oben steht, was auf dich wartet.',
        'Klicke auf den Eintrag und schreibe unten in der Akte deine Antwort.',
        'Klicke auf „Senden“. Der Kunde bekommt per E-Mail Bescheid.',
    ], 'chat schreiben antworten kontaktdaten übernehmen'],

    // Termine
    'termin-bestaetigen' => ['Wie bestätige ich eine Terminanfrage?', 'termine', ['termine', 'termin'], [
        'Öffne links „Termine“. Unbestätigte Anfragen sind rot.',
        'Klicke auf die Anfrage und schreibe bei Bedarf eine Nachricht dazu.',
        'Klicke auf „Termin bestätigen“ oder „Ablehnen“. Erst jetzt bekommt der Besucher eine E-Mail.',
    ], 'buchung annehmen zusagen rot unbestätigt', 'Der Besucher findet die E-Mail nicht? Dann liegt sie oft im Spam-Ordner. Mit „Bestätigung noch einmal schicken“ geht sie erneut raus.'],
    'termin-eintragen' => ['Wie trage ich selbst einen Termin ein?', 'termine', ['termin-bearbeiten', 'termine'], [
        'Öffne „Termine“ und klicke auf „Termin eintragen“.',
        'Trage Tag, Beginn und Dauer ein, dazu bei Bedarf Name und Kontakt.',
        'Soll die Person eine E-Mail bekommen, schalte „Bestätigung per E-Mail schicken“ ein.',
        'Klicke auf „Speichern“.',
    ], 'neu anlegen kalender telefonisch hinzufügen'],
    'termin-verschieben' => ['Wie verschiebe ich einen Termin oder sage ihn ab?', 'termine', ['termine', 'termin', 'termin-bearbeiten'], [
        'Öffne „Termine“ und klicke auf den Termin.',
        'Zum Verschieben klickst du oben auf „Ändern“ und wählst die neue Zeit.',
        'Zum Absagen klappst du „Termin absagen“ auf. Die Zeit wird wieder frei.',
    ], 'absagen ändern stornieren löschen verlegen umbuchen ausfallen'],
    'terminart' => ['Wie lege ich fest, welche Termine man buchen kann?', 'termine', ['terminarten', 'termine'], [
        'Öffne „Termine“ und oben „Terminarten“.',
        'Klicke auf „Terminart anlegen“ und trage Name, Dauer und Ort ein.',
        'Wähle Farbe und Kalender und klicke auf „Speichern“.',
    ], 'buchung angebot leistung dauer farbe website', 'Auf der Website erscheint die Buchung nur, wenn das Design eine Seite dafür hat.'],
    'terminzeiten' => ['Wie ändere ich, wann Termine möglich sind?', 'termine', ['terminzeiten', 'termine'], [
        'Öffne „Termine“ und oben „Buchbare Zeiten“.',
        'Öffne den Kalender und trage für jeden Tag die Zeiten ein. Für eine Pause trägst du zwei Zeiten ein.',
        'Klicke auf „Speichern“. Leere Tage sind nicht buchbar.',
    ], 'öffnungszeiten arbeitszeit mitarbeiter kalender anlegen pause uhrzeit'],
    'urlaub' => ['Wie sperre ich Zeiten, zum Beispiel für Urlaub?', 'termine', ['zeit-sperren', 'termine'], [
        'Öffne „Termine“ und klicke auf „Zeit sperren“.',
        'Trage Grund und Zeitraum ein. Für ganze Tage lässt du die Uhrzeiten leer.',
        'Klicke auf „Speichern“.',
    ], 'ferien feiertag krank frei blockieren betriebsurlaub geschlossen', 'Schon eingetragene Termine in dieser Zeit bleiben bestehen, bis du sie absagst.'],
    'handykalender' => ['Wie sehe ich die Termine in meinem Handykalender?', 'termine', ['terminzeiten', 'termine'], [
        'Öffne „Termine“, dann „Buchbare Zeiten“ und deinen Kalender.',
        'Klicke unter „Im Handykalender ansehen“ auf „Link erstellen“.',
        'Füge ihn in deiner Kalender-App als Kalenderabo hinzu.',
    ], 'google kalender outlook iphone apple abo ical synchronisieren', 'Wer den Link hat, sieht alle Termine mit Namen. Gib ihn nicht weiter.'],
    'terminmails' => ['Wer bekommt E-Mails zu Terminen?', ['termine', 'leitung'], ['termineinstellungen', 'termine'], [
        'Öffne „Termine“ und oben „Einstellungen“.',
        'Trage unter „Neue Terminanfragen melden an“ deine Adresse ein.',
        'Mit „Am Tag vorher an den Termin erinnern“ bekommt auch der Kunde eine Erinnerung.',
        'Klicke auf „Speichern“.',
    ], 'benachrichtigung erinnerung bestätigung text mail'],

    // Website
    'text-aendern' => ['Wie ändere ich einen Text auf der Website?', 'seiten', ['seiten', 'seite', 'liste'], [
        'Öffne links „Seiten“ und klicke auf die Seite.',
        'Ändere den Text unter „Texte“ und klicke auf „Speichern“. Er ist sofort auf der Website.',
        'Mit „Ursprünglichen Text wiederherstellen“ machst du alles rückgängig.',
    ], 'inhalt schreiben bearbeiten überschrift startseite homepage liste', 'Du findest nur Texte, die für dich vorgesehen sind. Aufbau und Menü der Website ändert nur, wer sie gestaltet hat.'],
    'seitenbild' => ['Wie tausche ich ein Bild auf einer Seite aus?', 'seiten', ['seiten', 'seite'], [
        'Öffne links „Seiten“ und klicke auf die Seite.',
        'Klicke unter „Seitenmedien“ beim Bild auf „Ändern“.',
        'Wähle ein vorhandenes Bild aus. Ein neues kannst du dort auch hochladen, sofern du das darfst.',
    ], 'foto ersetzen wechseln medien banner', 'Mit „Original“ kommt das ursprüngliche Bild zurück.'],
    'seite-schuetzen' => ['Wie schütze ich eine Seite mit einem Passwort?', 'seiten', ['seiten', 'seite'], [
        'Öffne links „Seiten“ und klicke auf die Seite.',
        'Trage unter „Passwortschutz“ ein Passwort ein und speichere es.',
        'Gib das Passwort an alle weiter, die die Seite sehen dürfen.',
    ], 'geheim intern sperren geschützt zugang nicht öffentlich', 'Nimm nicht dein eigenes Passwort. Notiere es dir, denn es lässt sich später nicht mehr anzeigen.'],
    'eintrag-schreiben' => ['Wie veröffentliche ich einen Beitrag oder eine Datei?', 'inhalte', ['inhalte', 'inhalt'], [
        'Öffne links „Inhalte“ und wähle aus, worum es geht.',
        'Lege einen neuen Eintrag an und fülle die Felder aus.',
        'Klicke auf „Veröffentlichen“ oder zuerst auf „Als Entwurf speichern“.',
        'Mit „Zeigen ab“ und „Zeigen bis“ erscheint oder verschwindet er von selbst.',
    ], 'neuigkeit news blog artikel download post schreiben planen termin entwurf', 'Welche Inhalte es gibt, bestimmt das Design der Website.'],
    'eintrag-entfernen' => ['Wie nehme ich einen Beitrag wieder von der Website?', 'inhalte', ['inhalte', 'inhalt'], [
        'Öffne links „Inhalte“ und dort den Eintrag.',
        'Klicke auf „Von der Website nehmen“. Er bleibt als Entwurf gespeichert.',
        'Brauchst du ihn nie wieder, klappe unten „Eintrag löschen“ auf.',
    ], 'neuigkeit news blog löschen ausblenden verstecken offline'],
    'firmendaten' => ['Wo ändere ich Adresse, Telefon und Öffnungszeiten?', 'firmendaten', ['firmendaten'], [
        'Öffne links „Firmendaten“.',
        'Ändere die Angaben und klicke auf „Speichern“. Auf der Website gilt das sofort.',
    ], 'anschrift nummer kontakt social media instagram facebook umzug firmenname', 'Prüfe danach unter „Rechtliches“, ob das Impressum erneuert werden muss. Für Rechnungen gelten eigene Angaben unter „Zahlung“.'],
    'rechtstexte' => ['Wie kommen Impressum und Datenschutzerklärung auf die Website?', 'rechtliches', ['rechtliches', 'rechtstext'], [
        'Fülle zuerst die Firmendaten und die Felder unter „Rechtliches“ aus.',
        'Öffne oben „Impressum“ oder „Datenschutzerklärung“ und lies die Vorschau durch.',
        'Klicke auf „Auf die Website übernehmen“.',
    ], 'dsgvo recht gesetz veraltet cookie banner', 'Steht dort „Veraltet“, hat sich etwas geändert. Übernimm den Text dann neu. Die Texte ersetzen keine Rechtsberatung.'],
    'barrierefreiheit' => ['Muss meine Website barrierefrei sein?', 'rechtliches', ['rechtliches', 'rechtstext'], [
        'Öffne links „Rechtliches“ und gehe zu „Barrierefreiheit“.',
        'Wähle aus, was für dein Unternehmen gilt, und klicke auf „Speichern“.',
        'Bei „Ja“: Fülle die vier Felder darunter aus. Trage nur ein, was wirklich geprüft wurde.',
        'Öffne oben „Barrierefreiheit“, lies die Vorschau durch und klicke auf „Auf die Website übernehmen“.',
    ], 'bfsg behinderung gesetz pflicht erklärung kleinstunternehmen vorlesen', 'Oft Pflicht ist sie, wenn Verbraucher auf der Website etwas kaufen, buchen oder Termine anfragen können. Im Zweifel frage einen Anwalt oder deine Kammer.'],
    'https' => ['Was bedeutet „Verschlüsselung (HTTPS)“ unter „System“?', 'admin', ['system'], [
        'Steht dort „Aktiv“, musst du nichts tun.',
        'Sonst öffne die Verwaltung deines Hostings und dort die Einstellungen für SSL.',
        'Installiere das Zertifikat und schalte die Umleitung auf HTTPS ein. Bei Hostinger heißt sie Force HTTPS.',
        'Lade „System“ nach ein paar Minuten neu.',
    ], 'ssl zertifikat sicher schloss http anmeldung klappt nicht', 'Ohne Verschlüsselung können andere mitlesen, und die Anmeldung funktioniert nicht.'],
    'bilder-hochladen' => ['Wie lade ich Bilder hoch?', ['medien', 'hochladen'], ['medien'], [
        'Öffne links „Uploads“.',
        'Wähle unter „Bilder hochladen“ bis zu 20 Bilder aus. Erlaubt sind JPG, PNG und WebP bis 15 MB.',
        'Klicke auf „Hochladen“. Große Bilder werden automatisch verkleinert.',
    ], 'foto datei hinzufügen galerie'],
    'bild-loeschen' => ['Warum lässt sich ein Bild nicht löschen?', 'medien', ['medien', 'bild'], [
        'Öffne links „Uploads“ und klicke auf das Bild.',
        'Unter „Wird verwendet“ steht, wo es noch benutzt wird. Entferne oder ersetze es dort zuerst.',
        'Danach kannst du es unter „Bild löschen“ entfernen.',
    ], 'foto entfernen wird verwendet uploads'],
    'logo' => ['Wie ändere ich das Logo der Website?', 'design', ['design'], [
        'Öffne links „Design“.',
        'Klicke beim Logo oder beim Symbol für den Browser-Tab auf „Bild auswählen“.',
        'Klicke auf „Speichern“.',
    ], 'favicon icon marke symbol', 'Farben und Schriften gehören zur Gestaltung der Website und lassen sich hier nicht ändern.'],
    'google' => ['Warum finde ich die Website nicht bei Google?', 'suchmaschinen', ['suchmaschinen'], [
        'Öffne links „SEO“.',
        'Schalte „Website für Google freigeben“ ein und klicke auf „Speichern“. Anfangs ist das aus.',
        'Arbeite die Punkte im „SEO-Check“ ab.',
        'Gedulde dich danach. Bis Google eine neue Website zeigt, dauert es oft Tage bis Wochen.',
    ], 'suchmaschine seite findet gefunden sichtbar index bing ranking'],
    'seo-text' => ['Wie ändere ich, was bei Google über eine Seite steht?', 'seiten', ['seiten', 'seite', 'suchmaschinen'], [
        'Öffne links „Seiten“ und klicke auf die Seite.',
        'Ändere unter „Titel und SEO“ Titel und Beschreibung.',
        'Klicke auf „Speichern“. Google übernimmt das erst nach einiger Zeit.',
    ], 'suchergebnis beschreibung meta suchmaschine'],
    'weiterleitung' => ['Wie leite ich eine alte Adresse weiter?', 'suchmaschinen', ['weiterleitungen', 'suchmaschinen'], [
        'Öffne links „SEO“ und dort „Weiterleitungen“.',
        'Trage die alte Adresse ein und wähle, wohin sie führt.',
        'Klicke auf „Speichern“.',
    ], 'redirect umleitung link kaputt nicht gefunden 404'],
    'hauptadresse' => ['Läuft die Website mit oder ohne „www“?', 'suchmaschinen', ['hauptadresse'], [
        'Öffne das Backend unter der Adresse, die du behalten möchtest.',
        'Öffne dort „SEO“ und dann „Hauptadresse“.',
        'Lege sie als Hauptadresse fest. Alle Besucher landen dann dort.',
    ], 'domain umleiten internetadresse url'],
    'analysen' => ['Wie sehe ich, wie viele Besucher die Website hat?', 'analysen', ['analysen'], [
        'Öffne links „Analysen“ und wähle oben den Zeitraum.',
        'Fahre mit der Maus über das Diagramm oder tippe darauf, um die Zahlen eines Tages zu sehen.',
        'Mit „Als PDF herunterladen“ bekommst du die Auswertung als Datei, sofern du Dateien herunterladen darfst.',
    ], 'statistik besucherzahlen aufrufe zugriffe auswertung bericht', 'Gezählt wird ohne Cookies und ohne Personenbezug.'],
    'updates' => ['Wie spiele ich eine neue Version des Backends ein?', 'update', ['update'], [
        'Öffne oben rechts „Updates“ oder als Administrator „System“ und dort „Updates“.',
        'Klicke auf „Jetzt prüfen“. Gibt es eine neue Version, stehen dort die Neuerungen.',
        'Gib unter „Update einspielen“ dein Passwort ein, starte es und lass die Seite offen.',
    ], 'update installieren aktualisieren version neuerungen upgrade', 'Vorher entsteht eine Sicherung. Läuft danach etwas nicht mehr, kommt die alte Version von selbst zurück.'],

    // Verwaltung
    'mitarbeiter' => ['Wie gebe ich jemandem Zugang zum Backend?', 'leitung', ['benutzer'], [
        'Öffne oben rechts „Mitarbeiter“, als Administrator „Benutzer“.',
        'Trage Name und E-Mail ein und kreuze an, was die Person sehen darf.',
        'Klicke auf „Einladen“. Mit dem Zugangslink legt sie ihr Passwort selbst fest.',
    ], 'neuer mitarbeiter benutzer einladen hinzufügen kollege konto account anlegen rechte', 'Mit dem Link aus der E-Mail ist die Adresse gleich bestätigt. Gibst du den Link selbst weiter, bestätigt die Person sie beim ersten Anmelden mit einem Code.'],
    'rechte-aendern' => ['Wie ändere ich, was jemand sehen darf, oder sperre ein Konto?', 'leitung', ['benutzer', 'benutzer-bearbeiten'], [
        'Öffne oben rechts „Mitarbeiter“, als Administrator „Benutzer“, und klicke auf die Person.',
        'Ändere unter „Daten und Rechte“ die Häkchen und klicke auf „Speichern“.',
        'Mit „Konto sperren“ kommt die Person sofort nicht mehr hinein.',
    ], 'berechtigung freigabe entziehen kündigen mitarbeiter löschen entlassen'],
    'zugangslink' => ['Jemand kommt nicht mehr in sein Konto. Was tun?', 'leitung', ['benutzer', 'benutzer-bearbeiten'], [
        'Öffne oben rechts „Mitarbeiter“, als Administrator „Benutzer“, und klicke auf die Person.',
        'Klicke unter „Zugang“ auf „Zugangslink erstellen“. Damit legt sie ein neues Passwort fest.',
        'Sind Handy und Notfallcodes weg, klappe „Zwei-Faktor-Anmeldung zurücksetzen“ auf.',
    ], 'passwort vergessen mitarbeiter anmelden einladung abgelaufen ausgesperrt', 'Vergewissere dich vorher, dass die Bitte wirklich von dieser Person kommt.'],
    'freigabe' => ['Wie lege ich fest, was der Kunde im Backend sieht?', 'admin', ['benutzer', 'kunde-einrichten'], [
        'Öffne oben rechts „Benutzer“.',
        'Kreuze unter „Was der Kunde sieht“ die Bereiche an und klicke auf „Speichern“.',
        'Mit „Als Kunde ansehen“ prüfst du das Ergebnis.',
    ], 'bereich freischalten menüpunkt fehlt rechte kundenadmin ansicht'],
    'email-versand' => ['Wie richte ich den E-Mail-Versand ein?', 'admin', ['einstellungen'], [
        'Lege beim Hosting ein Postfach für die Website an.',
        'Öffne links „Einstellungen“ und trage unter „E-Mail-Versand“ Postfach, Mailserver und Passwort ein.',
        'Klicke auf „Speichern und testen“. Es kommt eine Testnachricht an.',
    ], 'smtp mail server benachrichtigung postfach senden'],
    'spam' => ['Warum landen E-Mails im Spam-Ordner?', 'admin', ['system'], [
        'Öffne oben rechts „System“ und sieh unter „Systemprüfung“ nach den Punkten zum Absender.',
        'Fehlt dort SPF oder DMARC, trage es beim Hosting in den E-Mail-Einstellungen der Domain ein.',
        'Prüfe beim Hosting auch, ob DKIM aktiv ist.',
        'Verschicke E-Mails nur über ein Postfach mit der Domain der Website.',
    ], 'junk mail kommt nicht an bestätigung zustellung spf dkim dmarc'],
    'sicherung' => ['Wie sichere ich alles oder hole einen alten Stand zurück?', 'admin', ['system'], [
        'Texte und Einstellungen sichert das Backend einmal am Tag und vor jedem Update selbst.',
        'Öffne „System“ und lade unter „Sicherung herunterladen“ ab und zu eine Datei mit allen Inhalten herunter.',
        'Steht dort, dass etwas fehlt, sieh unter „Systemprüfung“ nach, welche Dateien es sind.',
        'Mit „Sicherung zurückspielen“ holst du einen früheren Stand zurück.',
    ], 'backup wiederherstellen datenverlust kopie rückgängig', 'Beim Zurückspielen verschwindet alles, was danach dazukam, auch neue Anfragen.'],
    'wartung' => ['Wie schließe ich die Website vorübergehend?', 'admin', ['wartung', 'system'], [
        'Öffne „System“ und dort „Wartungsmodus“.',
        'Schalte „Wartungsmodus einschalten“ ein und schreibe einen kurzen Text für Besucher.',
        'Klicke auf „Speichern“. Schalte ihn später genauso wieder aus.',
    ], 'offline wartungsseite baustelle abschalten'],
    'ueberwachung' => ['Wie lasse ich diese Website überwachen?', 'admin', ['ueberwachung', 'system'], [
        'Öffne oben rechts „System“ und dort „Überwachung“.',
        'Klicke auf „Überwachung erlauben“ und kopiere den Code. Er wird nur einmal angezeigt.',
        'Füge ihn im anderen Backend unter „Websites“ ein.',
        'Mit „Überwachung beenden“ gilt der Code nicht mehr.',
    ], 'monitoring code agentur zustand fernwartung', 'Der Code erlaubt nur, technische Angaben zu lesen. Kundendaten gehören nicht dazu.'],
    'websites' => ['Wie behalte ich mehrere Websites im Blick?', 'admin', ['websites', 'website'], [
        'Erstelle im Backend der anderen Website unter „System“, „Überwachung“ einen Code.',
        'Öffne in diesem Backend „System“ und dort „Websites“. Klicke auf „Website hinzufügen“.',
        'Füge den Code ein, gib der Website einen Namen und klicke auf „Hinzufügen“.',
        'Danach steht „Websites“ auch oben rechts im Menü. Probleme stehen dort ganz oben.',
    ], 'monitoring überwachen alle kunden ausfall erreichbar offline version übersicht', 'Updates spielst du weiter im Backend der jeweiligen Website ein.'],
    'websitemeldungen' => ['Wie erfahre ich, wenn eine Website ausfällt?', 'admin', ['websitemeldungen', 'websites'], [
        'Öffne „Websites“ und klicke auf „Meldungen“.',
        'Trage deine Adresse unter „Meldungen an“ ein und speichere.',
        'Kopiere den Befehl unter „Zeitplan“ und lege damit im Hosting einen Cronjob an, der alle 15 Minuten läuft.',
        'Nach dem ersten Lauf steht beim Zeitplan „Läuft“.',
    ], 'ausfall offline benachrichtigung cronjob alarm e-mail nicht erreichbar', 'Ohne Zeitplan wird nur einmal am Tag geprüft und wenn du „Websites“ öffnest.'],
    'protokoll' => ['Wo sehe ich, wer was geändert hat?', 'admin', ['protokoll'], [
        'Öffne oben rechts „Protokoll“.',
        'Dort steht, wer wann etwas im Backend geändert hat.',
    ], 'verlauf historie änderungen nachvollziehen log'],
    'dienste' => ['Was ist bei Karten, Videos und anderen fremden Diensten zu beachten?', 'rechtliches', ['dienste'], [
        'Öffne „Rechtliches“ und dort „Cookies und Dienste“.',
        'Dort steht, welche fremden Dienste die Website benutzt.',
        'Neue Dienste baut ein, wer die Website gestaltet. Der Cookie-Hinweis entsteht daraus von selbst.',
        'Übernimm danach die neue Datenschutzerklärung unter „Rechtliches“.',
    ], 'cookie banner google maps youtube plugin tracking'],
];
