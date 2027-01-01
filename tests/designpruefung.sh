S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test13"; mkdir -p "$T"; D="${WSMB_PHP:?}"
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
fall(){ # Name, erwarteter Text, Aenderung
 local o="$T/$RANDOM$RANDOM"; mkdir -p "$o"; cp -r public werkzeuge "$o/"; (cd "$o/public/design" && eval "$3"); local a; a=$("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring "$o/werkzeuge/design-pruefen.php" 2>&1); local c=$?
 ok "Pruefung: $1" "$c$(echo "$a" | grep -qF -- "$2" && echo ja || echo "nein: $a")" "${4:-1}ja"; }
fall "Beispiel fehlerfrei" "Keine Fehler, 9 Seiten" ":" 0 &
fall "Bild fest eingebaut" "bleibt nach dem Löschen" "sed -i \"s#<?= seitenbild('titelbild') ?>#<img src=\\\"/design/bilder/beispiel.webp\\\" alt=\\\"\\\">#\" seiten/startseite.php" &
fall "Bild vergessen" "kommt nicht vor" "sed -i '/seitenbild/d' seiten/startseite.php" &
fall "toter Link" "führt ins Leere" "sed -i 's#href=\"/kontakt\"#href=\"/kontackt\"#' kopf.php" &
wait
fall "Tippfehler Einstellung" "Unbekannte Einstellung: telefonn" "sed -i \"s#<h1>Kontakt</h1>#<h1><?= einstellung('telefonn') ?></h1>#\" seiten/kontakt.php" &
fall "Formular nirgends" "steht auf keiner Seite" "sed -i '/formular(/d' seiten/kontakt.php" &
fall "eigenes Formular" "Eigenes <form>" "sed -i 's#</main>#<form></form></main>#' seiten/kontakt.php" &
fall "fremder Server im CSS" "Lädt von einem fremden Server" "echo '@import url(\"https://fonts.example/x.css\");' >> style.css" &
wait
fall "fremdes Skript, zwei h1" "Es gibt 2 Überschriften" "sed -i 's#</main>#<h1>x</h1><script src=\"//cdn.example/a.js\"></script></main>#' seiten/kontakt.php" &
fall "Seite ohne Datei" "ist nicht richtig angelegt" "rm seiten/ueber-uns.php" &
fall "Datenbank im Design" "gehört nicht ins Design" "sed -i 's#</main>#<?php abfrage(\"SELECT 1\") ?></main>#' seiten/kontakt.php" &
fall "PHP-Warnung" "Undefined variable" "sed -i 's#</main>#<?= \$gibtsnicht ?></main>#' seiten/kontakt.php" &
wait
fall "Link aufs Impressum fehlt" "Der Link auf /impressum fehlt" "sed -i /impressum/d fuss.php" &
fall "Barrierefreiheit ohne Link" "Der Link auf /barrierefreiheit fehlt" "sed -i \"s#    'datenschutz' => \[#    'barrierefreiheit' => ['name' => 'B', 'adresse' => 'barrierefreiheit'],\n&#\" seiten.php; sed \"s#'datenschutz'#'barrierefreiheit'#\" seiten/datenschutz.php > seiten/barrierefreiheit.php" &
fall "eigener Rechtstext" "Der Text kommt nicht aus dem Backend" "sed -i s/.*rechtstext.*/x/ seiten/impressum.php" 0 &
wait
Y="printf '<?php return [\\x27youtube\\x27=>[]];' > dienste.php"
fall 'Dienst ohne Cookie-Seite' 'Die Seite /cookies fehlt' "$Y" &
fall 'Banner fehlt' 'Der Cookie-Banner fehlt' "$Y; sed -i /cookie_banner/d fuss.php" &
fall 'Einstellungslink fehlt' 'Cookie-Einstellungen“ fehlt' "$Y; sed -i /cookie_link/d fuss.php" &
fall 'YouTube nicht eingetragen' "'youtube' => []" "echo 'x=\"https://www.youtube.com/embed/a\"' > a.js" &
wait
fall 'localStorage' 'Speichert „farbe“' "echo 'localStorage.setItem(\"farbe\", 1)' > a.js" &
fall 'Google Fonts' 'Bitte herunterladen' "echo '/* x */ @import \"https://fonts.googleapis.com/x\";' > a.css" &
fall 'Link nach aussen erlaubt' 'Keine Fehler, 9' "sed -i 's#</main>#<a class=\"x\" href=\"https://www.youtube.com/x\">x</a></main>#' seiten/kontakt.php" 0 &
fall 'Dienst falsch' 'Es fehlt: anbieter' "printf '<?php return [\\x27neu\\x27=>[\\x27name\\x27=>\\x27N\\x27,\\x27gruppe\\x27=>\\x27medien\\x27]];' > dienste.php" &
wait
fall "Inhaltsart unvollstaendig" "Es fehlen „name“ oder „felder“" "echo '<?php return [\"x\"=>[]];' > inhalte.php" &
fall "Feld eines Eintrags ohne e()" "Der Text „inhalte.neuigkeiten.titel“ wird ohne e()" "sed -i \"s#<h1><?= e(.eintrag\\[.titel.\\]) ?>#<h1><?= \\\$eintrag['titel'] ?>#\" inhalte/neuigkeiten.php" &
fall "Feld vergessen" "Das Feld „hinweis“" "sed -i /hinweis/d seiten/downloads.php" &
fall "Slider vergessen" "Die Stelle „slider“" "sed -i s/inhalte_stelle.*\\\$slider// inhalte.php; sed -i \"s#inhalte_stelle(.neuigkeiten., .slider.)#inhalte('neuigkeiten')#\" seiten/startseite.php" 0 &
wait
fall "Vorlage ohne Inhaltsart" "keine Inhaltsart mit" "cp inhalte/neuigkeiten.php inhalte/quatsch.php" &
fall "Freiwilliges Feld fehlt im Eintrag" "Division by zero" "sed -i \"s#</main>#<?php if (eintrag()['tag'] === '') { echo intdiv(1, 0); } ?></main>#\" inhalte/neuigkeiten.php" &
fall "Passwortseite ohne Feld" "passwort.php: Das Eingabefeld fehlt" "sed -i /passwort_formular/d passwort.php" &
fall "Design ohne Inhaltsarten" "Keine Fehler, 7 Seiten" "rm -r inhalte inhalte.php passwort.php seiten/neuigkeiten.php seiten/downloads.php; sed -i \"/^    .\\(neuigkeiten\\|downloads\\). =>/,/^    \\],/d\" seiten.php; sed -i '/neuigkeiten\\|downloads/d' kopf.php; sed -i '/inhalte_stelle/,/endif/d' seiten/startseite.php" 0 &
wait; echo fertig
fall "Terminbuchung vergessen" "gibt aber terminbuchung() nicht aus" "sed -i '/terminbuchung/d' seiten/termine.php" &
fall "Kundenbereich vergessen" "gibt aber kundenbereich() nicht aus" "sed -i '/kundenbereich/d' seiten/kundenbereich.php" &
fall "Kundenbereich ohne Angabe" "braucht die Seite" "sed -i \"/'kundenbereich' => true/d\" seiten.php" &
fall "zwei Kundenbereiche" "nur bei einer Seite" "sed -i \"s/'adresse' => 'kontakt',/&'kundenbereich' => true,/\" seiten.php" &
fall "Terminbuchung ohne Angabe" "braucht die Seite" "sed -i \"/'termine' => true/d\" seiten.php" &
fall "zwei Terminseiten" "nur bei einer Seite" "sed -i \"s/'adresse' => 'kontakt',/&'termine' => true,/\" seiten.php" &
wait
