# E-Mail-Adressen bestätigen: Code, Nachweis im Link, neue Adresse, Domains, Betrieb ohne E-Mail-Versand.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test46"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten" WSMB_MX=example.com,echt.example; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
php(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; '"$1" -- "${@:2}"; }
php '$h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita","redakteur",null],["ole","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten\x27)",["$m@example.com",$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8047 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2536 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8047; PW=langes-passwort-1; X=/admin/email-bestaetigen.php; K=/admin/konto.php; E=/admin/einstellungen.php; U=/admin/benutzer.php
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -L -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2&passwort=$PW"; }
post(){ "$D/php.exe" -r '$m=array_values(array_filter(explode("=====\n",str_replace("\r","",file_get_contents($argv[1]))),"trim")); preg_match("/^RCPT TO:<(.*)>/m",end($m),$a); preg_match("/base64\n\n(.*?)\n\n?(QUIT|$)/s",end($m),$t); $t=base64_decode($t[1]); echo $argv[2]==="an"?$a[1]:(preg_match($argv[2]==="code"?"/^\d{6}$/m":"/token=\S+/",$t,$c)?$c[0]:"-");' -- "$T/mails.txt" "$1"; }
best(){ sql "select email||':'||(email_bestaetigt>0) from benutzer where id=$1"; }
c(){ local j=$1 t=$2; shift 2; req $j $X -d "csrf=$t&$1"; }
# Ohne E-Mail-Versand bleibt alles wie bisher
ok "ohne Versand wird niemand aufgehalten" "$(ein r rita@example.com)$(req r /admin/)$(req r $X)" "303 /admin/200 303 $K"; r=$(tok r $K)
ok "ohne Versand: neue Adresse gilt sofort, aber unbestaetigt" "$(req r $K -d "csrf=$r&aktion=daten&name=Rita&neue_email=rita2@example.com&daten_passwort=$PW")$(best 2)" "303 ${K}rita2@example.com:0"
ein a chef@example.com >/dev/null; t=$(tok a /admin/bestaetigen.php); req a /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null
ok "ohne Versand: Hinweis fuer Administratoren" "$(req a /admin/)$(hat 'E-Mail-Versand einrichten')$(req r /admin/)$(hat 'E-Mail-Versand einrichten')" "200 ja200 nein"; a=$(tok a $K)
# Versand einrichten: ab jetzt ist die Bestaetigung noetig
ok "nach dem Einrichten gleich bestaetigen" "$(req a $E -d "csrf=$a&aktion=mail&an=chef@example.com&benutzer=web@example.com&port=2536&server=127.0.0.1&postfach_passwort=postfach-geheim")$(req a /admin/)$(req a /admin/system.php)" "303 ${X}303 ${X}303 $X"
ok "Administrator kommt zum E-Mail-Versand, andere nicht" "$(req a $E)$(hat 'postfach_passwort')$(req a $X)$(hat 'E-Mail-Versand prüfen')$(req r $E)$(req r $X)$(hat 'E-Mail-Versand prüfen')" "200 ja200 ja303 ${X}200 nein"
rm "$T/mails.txt"; ok "Ansehen verschickt nichts, Knopf schon" "$(ls "$T" | grep -c mails)$(c r $r aktion=schicken)$(post an)$(sql 'select count(*) from emailcodes')" "0303 ${X}rita2@example.com1"
C=$(post code); F=$([ "$C" = 111111 ] && echo 222222 || echo 111111)
ok "Code steht nicht in der Datenbank" "${#C}$(sql "select count(*) from emailcodes where code like '%$C%'")" 60
ok "falsch, fremdes Konto, ohne CSRF" "$(c r $r "aktion=code&code=$F")$(hat 'Der Code ist falsch')$(c a $a "aktion=code&code=$C")$(hat 'gilt nicht mehr')$(c r x "aktion=code&code=$C")$(best 2)" "200 ja200 ja403 rita2@example.com:0"
ok "richtig, mit Leerzeichen" "$(c r $r "aktion=code&code=${C:0:3}+${C:3}")$(best 2)$(sql 'select count(*) from emailcodes')$(req r /admin/)$(hat 'ist bestätigt')$(req r $X)" "303 /admin/rita2@example.com:10200 ja303 $K"
c a $a aktion=schicken >/dev/null; C=$(post code); sql 'update emailcodes set zeit=zeit-901' >/dev/null
ok "abgelaufen" "$(req a $X)$(hat 'Der letzte Code gilt nicht mehr')$(c a $a "aktion=code&code=$C")$(best 1)" "200 ja200 chef@example.com:0"
c a $a aktion=schicken >/dev/null; C=$(post code); F=$([ "$C" = 111111 ] && echo 222222 || echo 111111); for i in 1 2 3 4 5; do c a $a "aktion=code&code=$F" >/dev/null; done
ok "nach 5 falschen gilt auch der richtige nicht" "$(c a $a "aktion=code&code=$C")$(best 1)" "200 chef@example.com:0"
c a $a aktion=schicken >/dev/null; A=$(post code); c a $a aktion=schicken >/dev/null; C=$(post code)
ok "nur der neueste gilt" "$([ "$A" = "$C" ] && echo gleich; c a $a "aktion=code&code=$A")$(c a $a "aktion=code&code=$C")$(best 1)" "200 303 /admin/chef@example.com:1"
ok "danach ist alles offen" "$(req a /admin/)$(req a /admin/system.php)" "200 200 "
# Falsche Adresse selbst berichtigen
ein o ole@example.com >/dev/null; o=$(tok o $X)
ok "Adresse berichtigen: Passwort, vergeben, Domain" "$(c o $o 'aktion=adresse&neue_email=ole@echt.example&daten_passwort=falsch')$(hat 'richtiges Passwort')$(c o $o "aktion=adresse&neue_email=chef@example.com&daten_passwort=$PW")$(hat 'schon ein Konto')$(c o $o "aktion=adresse&neue_email=ole@gmial.example&daten_passwort=$PW")$(hat 'lassen sich keine E-Mails schicken')" "200 ja200 ja200 ja"
ok "Empfaenger abgelehnt: Fehler, kein Code" "$(c o $o "aktion=adresse&neue_email=ablehnen@example.com&daten_passwort=$PW")$(hat 'konnte nicht verschickt werden')$(sql 'select count(*) from emailcodes')" "200 ja0"
c o $o "aktion=adresse&neue_email=ole@echt.example&daten_passwort=$PW" >/dev/null; ok "Code geht an die neue Adresse, die alte gilt noch" "$(post an)$(best 3)" "ole@echt.exampleole@example.com:0"
C=$(post code); ok "danach gilt die neue, Protokoll ohne Code" "$(c o $o "aktion=code&code=$C")$(best 3)$(sql "select count(*) from protokoll where aktion='Eigene E-Mail-Adresse geändert' and wer='ole@echt.example'")$(sql "select count(*) from protokoll where details like '%$C%'")" "303 /admin/ole@echt.example:110"
# Neue Adresse unter „Mein Konto“
k(){ req o $K -d "csrf=$o&aktion=daten&name=Ole+Neu&neue_email=$1&daten_passwort=$PW"; }
ok "Wechsel: alte gilt weiter, Hinweis im Konto" "$(k o2@example.com)$(best 3)$(sql 'select name from benutzer where id=3')$(req o $K)$(hat 'o2@example.com geschickt')$(req o /admin/)" "303 ${X}ole@echt.example:1Ole Neu200 ja200 "
C=$(post code); ok "Abbrechen, Code gilt nicht mehr" "$(c o $o aktion=abbrechen)$(c o $o "aktion=code&code=$C")$(best 3)$(sql 'select count(*) from emailcodes')" "303 ${K}303 ${K}ole@echt.example:11"
k o3@example.com >/dev/null; C=$(post code); sql "insert into benutzer(email,name,passwort_hash,erstellt_am) values('o3@example.com','X','x',1)" >/dev/null
ok "inzwischen vergeben" "$(c o $o "aktion=code&code=$C")$(hat 'schon ein Konto')$(best 3)" "200 jaole@echt.example:1"; sql "delete from benutzer where email='o3@example.com'" >/dev/null
for i in 1 2 3; do k "viel$i@example.com" >/dev/null; done; ok "hoechstens 5 Codes pro Stunde, auch nach Abbrechen" "$(k viel9@example.com)$(hat 'zu viele Codes')$(sql 'select count(*) from emailcodes where benutzer_id=3')" "200 ja5"
# Einladung: Der Link aus der E-Mail beweist das Postfach, der angezeigte nicht
laden(){ req a $U -d "csrf=$a&name=Neu&email=$1&aktion=einladen&art=mitarbeiter" >/dev/null; req a $U >/dev/null; grep -o 'token=[^"]*' "$T/out"; }
an(){ local t; t=$(tok n "/admin/einladung.php?$1"); req n /admin/einladung.php -d "csrf=$t&$1&passwort=$PW&wiederholung=$PW"; }
L=$(laden m1@example.com); M=$(post link); ok "angezeigter Link ohne Nachweis" "$(echo "$L" | grep -c nachweis)$(echo "$M" | grep -c "^$L&nachweis=")" 01
ok "Link aus der E-Mail bestaetigt" "$(an "$M")$(best 4)$(ein n m1@example.com)$(req n /admin/)" "303 /admin/anmelden.phpm1@example.com:1303 /admin/200 "
L=$(laden m2@example.com); ok "angezeigter oder gefaelschter Link bestaetigt nicht" "$(an "$L&nachweis=${M##*=}")$(best 5)$(ein m m2@example.com)$(req m /admin/)" "303 /admin/anmelden.phpm2@example.com:0303 /admin/303 $X"
ok "Status in der Liste" "$(req a $U)$(hat 'E-Mail noch nicht bestätigt')" "200 ja"
ok "Einladen an falsche Domain" "$(req a $U -d "csrf=$a&name=Z&email=z@gibtsnicht.example&aktion=einladen&art=mitarbeiter")$(hat 'lassen sich keine E-Mails schicken')$(sql 'select count(*) from benutzer')" "200 ja5"
# Ein Administrator ändert eine fremde Adresse
g(){ req a "/admin/benutzer-bearbeiten.php?id=$1" -d "csrf=$a&aktion=daten&name=Neu&email=$2&art=mitarbeiter"; }
g 4 m1@example.com >/dev/null; A=$(best 4); g 4 m9@example.com >/dev/null; t=$(tok w /admin/anmelden.php); ein w m9@example.com >/dev/null; ok "gleiche Adresse bleibt bestaetigt, neue nicht" "$A$(best 4)$(req w /admin/)" "m1@example.com:1m9@example.com:0303 $X"
L=$(laden m3@example.com); M=$(post link); g 6 m4@example.com >/dev/null; ok "neue Adresse: alter Zugangslink ungueltig" "$(req q "/admin/einladung.php?$M")$(req q "/admin/einladung.php?$L")" "404 404 "
# Passwort vergessen
n=$(tok v /admin/vergessen.php); req v /admin/vergessen.php -d "csrf=$n&email=m9@example.com" >/dev/null; sleep .6; ok "Link fuer vergessenes Passwort bestaetigt" "$(an "$(post link)")$(best 4)" "303 /admin/anmelden.phpm9@example.com:1"
req a "/admin/benutzer-bearbeiten.php?id=4" -d "csrf=$a&aktion=link" >/dev/null; req a "/admin/benutzer-bearbeiten.php?id=4" >/dev/null; ok "wer schon bestaetigt ist, bleibt es auch mit dem angezeigten Link" "$(an "$(grep -o 'token=[^"]*' "$T/out")")$(best 4)" "303 /admin/anmelden.phpm9@example.com:1"
# Besucher: nur die Domain, keine E-Mail
st=$(php 'echo formular_stempel("kontakt",time()-10);'); se(){ req x /kontakt -d "formular=kontakt&stempel=$st&feld[name]=Max&feld[nachricht]=Hallo&feld[email]=$1"; }
ok "Kontaktformular: Domain gibt es nicht" "$(se max@gmial.example)$(hat 'lassen sich keine E-Mails schicken')$(sql 'select count(*) from anfragen')$(se max@echt.example)$(sql 'select count(*) from anfragen')" "422 ja0303 /kontakt?gesendet=kontakt#formular-kontakt1"
ok "nur E-Mail-Felder, freiwillige duerfen leer sein" "$(WSMB_MX=echt.example php '$f=["a"=>["A","email"],"b"=>["B","email"],"c"=>["C","text"],"d"=>["D","email"]]; echo implode(",",array_keys(mail_domains_pruefen($f,["a"=>"","b"=>"x@weg.example","c"=>"x@weg.example","d"=>"x@ECHT.example"],[])));')" b
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v MailFehler | cut -c1-300 | head; echo fertig
