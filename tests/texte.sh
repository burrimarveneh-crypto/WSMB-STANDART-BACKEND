S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test23"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public werkzeuge "$T/"; cd "$T" || exit 1
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,rechte) VALUES(?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",["rita@example.com","Rita",$h,time(),"redakteur"]);
$b=imagecreatetruecolor(1800,900); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"foto.jpg");'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8023 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8023
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
U=/admin/seite.php?seite=ueber-uns; L="/admin/liste.php?seite=ueber-uns&liste=team"
namen(){ curl -s $B/ueber-uns | grep -o '<strong>[^<]*' | cut -c9- | tr '\n' ','; }
ids(){ sql "select wert from seitentexte where feld='team'" | grep -o '"id":"[^"]*' | cut -c7- | sed -n "$1p"; }
ok "ohne Login" "$(req x "$L")" "303 /admin/anmelden.php"
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; r=$(tok r /admin/konto.php)
ok "Standardtext auf der Seite, leere Liste ohne Ueberschrift" "$(req x /ueber-uns)$(hat '<p>Hier stellt sich die Firma vor.</p>')$(hat '<h2>Team')" "200 janein"
ok "Karten im Backend" "$(req r $U)$(hat 'id="texte"')$(hat 'id="liste-team"')$(hat 'Noch keine Einträge')$(req r '/admin/seite.php?seite=kontakt')$(hat 'id="texte"')" "200 jajaja200 nein"
ok "Text aendern, sicher mit Absaetzen" "$(req r $U -d "csrf=$r&aktion=texte" --data-urlencode $'text_vorstellung=Eins <script>\nzwei\n\nDrei')$(req x /ueber-uns)$(hat 'Eins &lt;script&gt;<br')$(hat '<p>Drei</p>')$(sql "select details from protokoll where aktion='Texte geändert'")" "303 $U#texte200 jajaÜber uns: Vorstellung"
ok "leer lassen gilt" "$(req r $U -d "csrf=$r&aktion=texte&text_vorstellung=")$(req x /ueber-uns)$(hat 'stellt sich')" "303 $U#texte200 nein"
ok "zu lang" "$(req r $U -d "csrf=$r&aktion=texte&text_vorstellung=$(printf 'x%.0s' $(seq 2100))")$(hat 'zu lang')$(sql "select length(wert) from seitentexte")" "200 ja0"
ok "Original" "$(req r $U -d "csrf=$r&aktion=text-original&feld=vorstellung")$(req x /ueber-uns)$(hat 'stellt sich die Firma')$(sql 'select count(*) from seitentexte')" "303 $U#texte200 ja0"
ok "ohne CSRF, unbekanntes Feld" "$(req r $U -d "aktion=texte&text_vorstellung=x")$(req r $U -d "csrf=$r&aktion=text-original&feld=quatsch")$(sql 'select count(*) from seitentexte')" "403 303 $U#texte0"
ok "Eintrag: Pflichtfeld" "$(req r "$L")$(hat 'Neuer Eintrag')$(req r "$L" -d "csrf=$r&aktion=speichern&name=&aufgabe=Chefin&foto=")$(hat 'Bitte ausfüllen')$(hat 'value="Chefin"')" "200 ja200 jaja"
for n in Anna Bert Cem; do e=$(req r "$L" -d "csrf=$r&aktion=speichern&name=$n&aufgabe=$n-Job&foto="); done
ok "drei Eintraege in Reihenfolge" "$e$(namen)" "303 $U#liste-teamAnna,Bert,Cem,"
I=$(ids 3); req r $U -d "csrf=$r&aktion=eintrag-hoch&feld=team&eintrag=$I" >/dev/null; ok "nach oben" "$(namen)" "Anna,Cem,Bert,"
req r $U -d "csrf=$r&aktion=eintrag-runter&feld=team&eintrag=$(ids 1)" >/dev/null; ok "nach unten" "$(namen)" "Cem,Anna,Bert,"
ok "ueber den Rand, Unsinn" "$(req r $U -d "csrf=$r&aktion=eintrag-hoch&feld=team&eintrag=$I")$(req r $U -d "csrf=$r&aktion=eintrag-hoch&feld=team&eintrag=xx")$(req r $U -d "csrf=$r&aktion=eintrag-hoch&feld=vorstellung&eintrag=xx")$(namen)" "303 $U#liste-team303 $U#liste-team303 $U#liste-Cem,Anna,Bert,"
ok "aendern behaelt Platz" "$(req r "$L&eintrag=$I")$(hat 'value="Cem"')$(req r "$L&eintrag=$I" -d "csrf=$r&aktion=speichern&name=Cem+<b>&aufgabe=&foto=")$(namen)" "200 ja303 $U#liste-teamCem &lt;b&gt;,Anna,Bert,"
curl -s -b "$T/r" -c "$T/r" -F "csrf=$r" -F aktion=hochladen -F "bilder[]=@foto.jpg" -o /dev/null $B/admin/medien.php; F=$(sql 'select id from medien')
ok "Bild in der Liste" "$(req r "$L&eintrag=$I" -d "csrf=$r&aktion=speichern&name=Cem&aufgabe=&foto=$F")$(req x /ueber-uns)$(hat 'g=mittel" srcset=')$(hat '600w')$(hat 'sizes="15rem"')" "303 $U#liste-team200 jajaja"
ok "benutztes Bild nicht loeschbar" "$(req r "/admin/bild.php?id=$F" -d "csrf=$r&aktion=loeschen")$(hat 'Über uns“: Team')$(sql 'select count(*) from medien')" "200 ja1"
ok "Bild, das es nicht gibt" "$(req r "$L&eintrag=$I" -d "csrf=$r&aktion=speichern&name=Cem&aufgabe=&foto=999")$(hat 'gibt es nicht mehr')" "200 ja"
ok "loeschen" "$(req r "$L&eintrag=$I" -d "csrf=$r&aktion=loeschen")$(namen)$(req r "$L&eintrag=$I")" "303 $U#liste-teamAnna,Bert,303 $U#liste-team"
ok "falsche Adressen" "$(req r "/admin/liste.php?seite=ueber-uns&liste=vorstellung")$(req r "/admin/liste.php?seite=quatsch&liste=team")$(req r "/admin/liste.php?seite[]=x")" "303 ${U}303 /admin/seiten.php303 /admin/seiten.php"
ok "danach Bild frei" "$(req r "/admin/bild.php?id=$F" -d "csrf=$r&aktion=loeschen")$(sql 'select count(*) from medien')" "303 /admin/medien.php0"
sql "update seitentexte set wert='kaputt' where feld='team'" >/dev/null; ok "kaputter Wert schadet nicht" "$(req x /ueber-uns)$(hat '<h2>Team')" "200 nein"
sql "delete from bereiche_rechte" >/dev/null 2>&1; "${P[@]}" -r 'require "public/app/bootstrap.php"; abfrage("INSERT INTO einstellungen VALUES(?,?) ON CONFLICT(schluessel) DO UPDATE SET wert=excluded.wert",["redakteur_bereiche","anfragen"]);' 2>/dev/null
# Prüfbefehl
pr(){ "${P[@]}" werkzeuge/design-pruefen.php 2>&1; }; s=public/design/seiten/ueber-uns.php; cp $s gut.php
ok "Pruefbefehl zufrieden" "$(pr | tail -1)" "Keine Fehler, 7 Seiten geprüft."
sed -i 's/e(\$person\[.aufgabe.\])/$person["aufgabe"]/' $s; ok "findet fehlendes e()" "$(pr | grep -c 'wird ohne e() ausgegeben')" 1
sed "s/absaetze(seitentext('vorstellung'))/'x'/" gut.php > $s; ok "findet unbenutzten Text" "$(pr | grep -c 'Text „vorstellung“ der Seite „ueber-uns“ kommt nirgends vor')" 1
sed "s/absaetze(seitentext('vorstellung'))/seitentext('vorstellung')[0]/" gut.php > $s; ok "findet Fehler bei leerem Text" "$(pr | grep -c 'Texte, Listen und Einträge leer sind')" 1
sed "s/seitentext('vorstellung')/seitentext('team')/" gut.php > $s; ok "falsche Funktion faellt auf" "$(pr | grep -c 'Den Text „team“ gibt es')" 1; cp gut.php $s
cp public/design/seiten.php gut.php; sed -i "s/'liste', 'felder'/'listen', 'felder'/" public/design/seiten.php; ok "unbekannter Typ faellt auf" "$(pr | grep -c 'nicht richtig angelegt')" 1; cp gut.php public/design/seiten.php
cp public/design/kopf.php kopf.php; echo '<?php function menue_design() { return 1; } ?>' >> public/design/kopf.php; ok "eigene Funktionen im Design stoeren nicht" "$(pr | tail -1)" "Keine Fehler, 7 Seiten geprüft."; cp kopf.php public/design/kopf.php
rm public/design/bilder/beispiel-*.webp; ok "Hinweis auf fehlende Bildgroessen" "$(pr | grep -c bilder-verkleinern)$("${P[@]}" werkzeuge/bilder-verkleinern.php | tail -1)$(pr | grep -c bilder-verkleinern)" "1Fertig.0"
req x / >/dev/null; ok "Designbild in drei Groessen" "$(grep -o 'beispiel[^ ]* [0-9]*w' "$T/out" | sed 's/?v=[0-9]*//' | tr '\n' ' ')" "beispiel-1200.webp 1200w beispiel-600.webp 600w beispiel.webp 1600w "
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
