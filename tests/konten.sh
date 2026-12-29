S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test30"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
# Umstieg von 0.1.1: Redakteure behalten, was sie gesehen haben
umstieg(){ WSMB_DATEN="$T/alt$1" "${P[@]}" -r 'mkdir(getenv("WSMB_DATEN"),0700,true); $d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $n=0; foreach(glob("public/app/migrationen/*.sql") as $m){ if((int)basename($m)>11) break; $d->exec(file_get_contents($m)); $n=(int)basename($m);} $d->exec("PRAGMA user_version=$n");
 $d->exec("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle) VALUES(\x27a\x27,\x27A\x27,\x27x\x27,1,\x27admin\x27),(\x27r\x27,\x27R\x27,\x27x\x27,1,\x27redakteur\x27)"); if($argv[1]!=="") $d->exec("INSERT INTO einstellungen VALUES(\x27rechte_redakteur\x27,\x27".trim($argv[1],"-")."\x27)"); $d=null;
 require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(":",$z),abfrage("SELECT name,rolle,leitet_team,rechte FROM benutzer ORDER BY id")->fetchAll()));' -- "$2"; }
ok "Umstieg mit Standardrechten" "$(umstieg 1 '')" "A:admin:0:|R:redakteur:0:anfragen,seiten,analysen,medien,hochladen,herunterladen"
ok "Umstieg mit eigener Auswahl, auch leer" "$(umstieg 2 medien,update) $(umstieg 3 -)" "A:admin:0:|R:redakteur:0:medien,update,hochladen,herunterladen A:admin:0:|R:redakteur:0:"
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis) VALUES(?,?,?,?,?,?)",["chef@example.com","Chefin",$h,time(),"admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8012 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8012; PW=langes-passwort-1; U=/admin/benutzer.php; H='/admin/benutzer-bearbeiten.php?id='
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
menue(){ req $1 /admin/ >/dev/null; sed -n '/aria-label="Website"/,/<\/nav>/p' "$T/out" | grep -o '<span>[^<]*' | sed 's/<span>//' | tr '\n' ' '; }
code(){ "$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code($argv[1], intdiv(time(),30));' -- "$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=$PW"; }
link(){ req $1 $U >/dev/null; grep -o 'token=[0-9a-f]*' "$T/out"; }
annehmen(){ local t; t=$(tok n "/admin/einladung.php?$1"); req n /admin/einladung.php -d "csrf=$t&$1&passwort=$PW&wiederholung=$PW" >/dev/null; }
ein a chef >/dev/null; t=$(tok a /admin/bestaetigen.php); req a /admin/bestaetigen.php -d "csrf=$t&code=$(code GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ)" >/dev/null; a=$(tok a /admin/konto.php)
# Kunden einrichten
E=/admin/kunde-einrichten.php
ok "Hinweis auf der Uebersicht" "$(req a /admin/)$(hat "$E")" "200 ja"
ok "ungueltige E-Mail: nichts gespeichert, Auswahl bleibt" "$(req a $E -d "csrf=$a&name=Kai&email=quatsch&bereiche[]=design")$(grep -c ' checked' "$T/out")$(sql "select count(*) from benutzer")$(sql "select count(*) from einstellungen where schluessel='rechte_redakteur'")" "200 110"
ok "einrichten" "$(req a $E -d "csrf=$a&name=Kai&email=kai@example.com&bereiche[]=firmendaten&bereiche[]=seiten&bereiche[]=system&bereiche[]=benutzer")$(sql "select rolle||leitet_team||rechte from benutzer where name='Kai'")$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")" "303 ${U}redakteur1seiten,firmendaten"
annehmen "$(link a)"; ok "danach kein Hinweis mehr" "$(req a /admin/)$(hat "$E")$(req a $E)" "200 nein303 $U"
# Kundenadmin
ok "Zwei-Faktor-Pflicht" "$(ein k kai)$(req k /admin/)$(req k $U)$(req k /admin/firmendaten.php)$(req k /admin/zwei-faktor.php)$(hat 'für dich Pflicht')" "303 /admin/303 /admin/zwei-faktor.php303 /admin/zwei-faktor.php303 /admin/zwei-faktor.php200 ja"
G=$(grep -o 'schluessel">[^<]*' "$T/out" | cut -d'>' -f2 | tr -d ' '); k=$(tok k /admin/zwei-faktor.php); req k /admin/zwei-faktor.php -d "csrf=$k&aktion=einrichten&code=$(code $G)" >/dev/null; k=$(tok k /admin/zwei-faktor.php); req k /admin/zwei-faktor.php -d "csrf=$k&aktion=codes_gesichert" >/dev/null; k=$(tok k /admin/konto.php)
ok "sieht genau die Freigabe" "$(menue k)$(hat 'Mitarbeiter</span>')$(hat 'system.php')$(hat 'protokoll.php')" "Übersicht Seiten Firmendaten janeinnein"
ok "gesperrt bleibt gesperrt" "$(for p in protokoll system wartung willkommen kunde-einrichten medien design update; do req k /admin/$p.php; done | tr -d ' ' | sed 's/403/x/g')" "xxxxxxxx"
ok "sieht keine Administratoren und keine Freigabe" "$(req k $U)$(hat chef@example.com)$(hat 'value="freigabe"')$(hat 'name="art"')$(grep -c 'name="bereiche\[\]"' "$T/out")" "200 neinneinnein2"
ok "Freigabe nicht aenderbar" "$(req k $U -d "csrf=$k&aktion=freigabe&bereiche[]=design")$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")" "303 ${U}seiten,firmendaten"
# Mitarbeiter, auch mit manipulierten Formularen
ok "Mitarbeiter einladen: nie mehr als die Freigabe" "$(req k $U -d "csrf=$k&aktion=einladen&name=Mia&email=mia@example.com&art=admin&rolle=admin&leitet_team=1&bereiche[]=seiten&bereiche[]=design&bereiche[]=system")$(sql "select rolle||leitet_team||rechte from benutzer where name='Mia'")" "303 ${U}redakteur0seiten"
annehmen "$(link k)"; ok "Mitarbeiterin ohne Zwei-Faktor-Pflicht" "$(ein m mia)$(menue m)" "303 /admin/Übersicht Seiten "; m=$(tok m /admin/konto.php)
ok "Mitarbeiterin verwaltet niemanden" "$(req m $U)$(req m $U -d "csrf=$m&aktion=einladen&name=X&email=x@example.com")$(req m "${H}2")$(req m "${H}3" -d "csrf=$m&aktion=daten&name=Mia&email=mia@example.com&bereiche[]=firmendaten")$(sql 'select count(*) from benutzer')" "403 403 403 403 3"
ok "Rechte gelten sofort, ohne neue Anmeldung" "$(req k "${H}3" -d "csrf=$k&aktion=daten&name=Mia&email=mia@example.com&art=kundenadmin&bereiche[]=firmendaten&bereiche[]=design")$(menue m)$(sql "select leitet_team||rechte from benutzer where id=3")" "303 ${H}3Übersicht Firmendaten 0firmendaten"
ok "Kundenadmin aendert weder Administrator noch sich selbst" "$(for i in 1 2; do for x in loeschen sperren link zwei_faktor daten; do req k "$H$i" -d "csrf=$k&aktion=$x&name=X&email=x@example.com"; echo; done; done | sort -u)$(sql 'select count(*) from benutzer where aktiv=1 and totp_geheimnis is not null')" "303 ${U}2"
req a $U -d "csrf=$a&aktion=einladen&name=Zoe&email=zoe@example.com&art=kundenadmin" >/dev/null; ok "zweiter Kundenadmin: sichtbar, nicht aenderbar" "$(req k $U)$(hat zoe@example.com)$(hat 'bearbeiten.php?id=4')$(req k "${H}4" -d "csrf=$k&aktion=loeschen")$(sql 'select count(*) from benutzer')" "200 janein303 ${U}4"
ok "sperren und entsperren" "$(req k "${H}3" -d "csrf=$k&aktion=sperren")$(req m /admin/)$(req k "${H}3" -d "csrf=$k&aktion=entsperren")$(sql 'select aktiv from benutzer where id=3')" "303 ${H}3303 /admin/anmelden.php303 ${H}31"
# Der Administrator nimmt etwas weg und gibt es zurück
ein m mia >/dev/null; frei(){ local d="csrf=$a&aktion=freigabe"; for b in "$@"; do d="$d&bereiche[]=$b"; done; req a $U -d "$d" >/dev/null; }
frei seiten; ok "weggenommen: sofort bei allen weg" "$(menue k)$(menue m)$(req m /admin/firmendaten.php)" "Übersicht Seiten Übersicht 403 "
frei seiten firmendaten medien; ok "zurueckgegeben, Neues sieht nur der Kundenadmin" "$(menue k)$(menue m)" "Übersicht Seiten Firmendaten Uploads Übersicht Firmendaten "
# Ansicht des Kunden
V=/admin/kundenansicht.php
ok "Ansicht des Kunden" "$(req a $V -d "csrf=$a&aktion=beginnen")$(menue a)$(hat 'Ansicht beenden')$(req a /admin/system.php)$(req a $U)$(hat chef@example.com)$(hat 'value="freigabe"')" "303 /admin/Übersicht Seiten Firmendaten Uploads ja403 200 neinnein"
ok "darin gelten nur Kundenrechte" "$(req a $U -d "csrf=$a&aktion=freigabe&bereiche[]=design")$(req a "${H}2" -d "csrf=$a&aktion=loeschen")$(req a $U -d "csrf=$a&aktion=einladen&name=Y&email=y@example.com&art=admin")$(sql "select rolle from benutzer where name='Y'")$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")" "303 ${U}303 ${U}303 ${U}redakteurseiten,firmendaten,medien"
ok "zurueck" "$(req a $V -d "csrf=$a&aktion=beenden")$(req a /admin/system.php)$(hat 'Ansicht beenden')" "303 ${U}200 nein"
ok "Kundenansicht nur fuer Administratoren, nur per Formular" "$(req k $V -d "csrf=$k&aktion=beginnen")$(req k /admin/)$(hat 'Ansicht beenden')$(req a $V)$(req a /admin/)$(hat 'Ansicht beenden')$(req x $V)" "303 /admin/200 nein303 /admin/200 nein303 /admin/anmelden.php"
# Umstufen
ok "zum Kundenadmin machen meldet ab" "$(req a "${H}3" -d "csrf=$a&aktion=daten&name=Mia&email=mia@example.com&art=kundenadmin")$(req m /admin/)$(sql 'select leitet_team||rechte from benutzer where id=3')$(ein m mia)$(req m /admin/)" "303 ${H}3303 /admin/anmelden.php1303 /admin/303 /admin/zwei-faktor.php"
ok "Protokoll nennt Art und Rechte" "$(sql "select details from protokoll where aktion='Benutzer eingeladen' and details like 'mia%'")$(sql "select count(*) from protokoll where aktion='Benutzer geändert' and details='mia@example.com, Mitarbeiter (Firmendaten)'")" "mia@example.com als Mitarbeiter (Seiten)1"
sql "update benutzer set leitet_team=0" >/dev/null; ok "Hinweis ausblenden, etwa im eigenen Backend" "$(req a /admin/)$(hat "$E")$(req a $E -d "csrf=$a&aktion=ohne")$(req a /admin/)$(hat "$E")$(req a $E)" "200 ja303 /admin/200 nein200 "
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
