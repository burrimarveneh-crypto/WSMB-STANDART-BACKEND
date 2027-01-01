S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test25"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_DATEN="$T/daten" WSMB_DNS="$T/dns.json"; echo '{}' > "$T/dns.json"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); abfrage("UPDATE benutzer SET email_bestaetigt=1"); einstellungen_speichern(["firmenname"=>"Pizzeria Roma","telefon"=>"0123 456789"]);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8025 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2528 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8025
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
kopf(){ grep -i "^$1:" "$T/h" | tr -d '\r' | cut -d' ' -f2-; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; r=$(tok r /admin/konto.php)
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
# Konto
K=/admin/konto.php; k(){ req r $K -d "csrf=$r&aktion=daten&$1"; }
ok "nur Name, ohne Passwort" "$(k 'name=Rita+R&neue_email=rita@example.com')$(sql 'select name from benutzer where id=2')" "303 ${K}Rita R"
ok "neue E-Mail braucht Passwort" "$(k 'name=Rita&neue_email=neu@example.com')$(hat 'richtiges Passwort')$(k 'name=Rita&neue_email=neu@example.com&daten_passwort=falsch')$(sql 'select email from benutzer where id=2')" "200 ja200 rita@example.com"
ok "ungueltig, vergeben, leer" "$(k 'name=Rita&neue_email=quatsch&daten_passwort=langes-passwort-1')$(k 'name=Rita&neue_email=CHEF@example.com&daten_passwort=langes-passwort-1')$(hat 'schon ein Konto')$(k 'name=&neue_email=rita@example.com')$(sql 'select email from benutzer where id=2')" "200 200 ja200 rita@example.com"
"${P[@]}" -r 'file_put_contents(getenv("WSMB_DATEN")."/mailversand.json",json_encode(["an"=>"chef@example.com","server"=>"127.0.0.1","port"=>"2528","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]));'
sql "update benutzer set einladung_hash='x',einladung_bis=9999999999 where id=2" >/dev/null
X=/admin/email-bestaetigen.php; ok "neue E-Mail gilt erst nach dem Code" "$(k 'name=Rita&neue_email=Neu@Example.com&daten_passwort=langes-passwort-1')$(sql 'select email from benutzer where id=2')" "303 ${X}rita@example.com"
C=$("$D/php.exe" -r '$m=array_values(array_filter(explode("=====\n",str_replace("\r","",file_get_contents($argv[1]))),"trim")); preg_match("/base64\n\n(.*?)\n\n?(QUIT|$)/s",end($m),$t); preg_match("/^\d{6}$/m",base64_decode($t[1]),$c); echo $c[0];' -- "$T/mails.txt")
ok "mit Code: alte wird benachrichtigt, alter Link ungueltig" "$(req r $X -d "csrf=$r&aktion=code&code=$C")$(sql 'select email from benutzer where id=2')$(sql 'select einladung_hash is null from benutzer where id=2')$(grep -c 'RCPT TO:<rita@example.com>' "$T/mails.txt")$(req r $K)" "303 ${K}neu@example.com11200 "
t=$(tok n /admin/anmelden.php); ok "Anmeldung nur noch mit der neuen" "$(req n /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1")$(t=$(tok n /admin/anmelden.php); req n /admin/anmelden.php -d "csrf=$t&email=neu@example.com&passwort=langes-passwort-1")" "200 303 /admin/"
# Wartung
W=/admin/wartung.php; w(){ req a $W -d "csrf=$a&wartung_text=Bald+<b>wieder&$1"; }
ok "Redakteur darf nicht" "$(req r $W)$(req r $W -d "csrf=$r&wartung_an=1&wartung_text=x")$(sql "select count(*) from einstellungen where schluessel='wartung_an'")" "403 403 0"
"${P[@]}" -r 'require "public/app/bootstrap.php"; rechtstext_uebernehmen("impressum", impressum_deutschland());' 2>"$T/e"
ok "einschalten: Besucher sehen den Hinweis" "$(w wartung_an=1)$(req x /)$(hat 'Bald &lt;b&gt;wieder')$(hat '0123 456789')$(hat 'Hier entsteht')$(kopf Retry-After)" "303 ${W}503 jajanein3600"
ok "auch Unterseiten, unbekannte und Formular" "$(req x /kontakt)$(req x /gibtsnicht)$(req x /kontakt -d 'formular=kontakt')$(req x /robots.txt)" "503 503 503 200 "
ok "Impressum bleibt erreichbar" "$(req x /impressum)$(hat 'class="rechtstext"')$(hat 'Pizzeria Roma')$(req x /datenschutz)" "200 jaja503 "
ok "kein Besuch gezaehlt" "$(curl -s -o /dev/null -A 'Mozilla/5.0 Firefox/140' $B/; sql 'select count(*) from besuche')" 0
ok "Angemeldete sehen die Website" "$(req a /admin/)$(hat 'Der Wartungsmodus ist an')$(req a /)$(hat 'Hier entsteht')$(req r /admin/ >/dev/null; req r /)" "200 ja200 ja200 "
ok "gefaelschtes Cookie" "$(req y / -H "Cookie: vorschau=9999999999.$(printf 'a%.0s' $(seq 64))")" "503 "
V=$(grep vorschau "$T/a" | awk '{print $7}'); ok "abgelaufenes Cookie" "$(req y / -H "Cookie: vorschau=1.${V#*.}")$(req y / -H "Cookie: vorschau=$V")" "503 200 "
ok "Abmelden nimmt die Freigabe" "$(req n /admin/ >/dev/null; t=$(tok n $K); req n /admin/abmelden.php -d "csrf=$t" >/dev/null; req n /)" "503 "
ok "ausschalten" "$(w '')$(req x /)$(kopf Retry-After)" "303 ${W}200 "
# Hauptadresse
H=/admin/hauptadresse.php; h(){ curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: $1" "${@:3}" "$B$2"; }
ok "auf dem eigenen PC nicht festlegbar" "$(req a $H)$(hat 'Testadresse')$(req a $H -d "csrf=$a&aktion=festlegen" >/dev/null; sql "select count(*) from einstellungen where schluessel='hauptadresse'")" "200 ja0"
wa(){ "${P[@]}" -r '$_SERVER["HTTP_HOST"]=$argv[1]; $_SERVER["REMOTE_ADDR"]="8.8.8.8"; require "public/app/bootstrap.php"; echo adresse_mit_oder_ohne_www(aktueller_host()) ?? "-";' -- "$1"; }
ok "Gegenstueck" "$(wa example.com) $(wa www.example.com) $(wa x.hostingersite.com) $(wa 127.0.0.1) $(wa laden.example.de)" "www.example.com example.com - - www.laden.example.de"
sql "insert into einstellungen values('hauptadresse','www.example.com')" >/dev/null
ok "leitet um, mit Unterseite und Parametern" "$(h example.com '/kontakt?a=1')" "301 $(h example.com /x | grep -q 'https' && echo https || echo http)://www.example.com/kontakt?a=1"
ok "Hauptadresse, fremde Domain, Backend, POST bleiben" "$(h www.example.com /)$(h andere.example /)$(h example.com /admin/anmelden.php)$(h example.com /kontakt -d x=1)" "200 200 200 200 "
ok "kein Ausbruch auf fremde Seite" "$(h example.com //boese/x | grep -c '://www.example.com//boese/x')" 1
ok "aufheben" "$(req a $H -d "csrf=$a&aktion=aufheben")$(h example.com /)" "303 ${H}200 "
# System und Fehler
dns(){ echo "$1" > "$T/dns.json"; req a /admin/system.php >/dev/null; hat 'Absender: SPF' | tr -d '\n'; "${P[@]}" -r 'require "public/app/bootstrap.php"; require "public/app/systempruefung.php"; foreach(absender_pruefen($argv[1]) as [$g,,$t]) echo $g?"+":"-",strtok($t," ");' -- "${2:-example.com}"; }
export WSMB_DNS; ok "Absender-Domain geprueft" "$(dns '{}') $(dns '{"example.com":["google=1","v=spf1 -all"],"_dmarc.example.com":["v=DMARC1; p=none"]}') $(dns '{"web.example.com":["v=spf1 a","v=spf1 b"],"_dmarc.example.com":["v=DMARC1; p=none"]}' web.example.com) $(dns '{"example.com":null,"_dmarc.example.com":null}')" "ja-Fehlt-Fehlt ja+Für+Für ja-Für+Für ja-Ließ-Ließ"
MSYS_NO_PATHCONV=1 openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=localhost -addext subjectAltName=DNS:localhost -keyout k.pem -out c.pem 2>/dev/null; cat c.pem k.pem > beides.pem
TLS=(-d extension=openssl); "${P[@]}" "${TLS[@]}" tests/webserver.php 2535 beides.pem ja & S1=$!; "${P[@]}" "${TLS[@]}" tests/webserver.php 2537 beides.pem nein & S2=$!; trap 'kill $SV $SM $S1 $S2' EXIT; sleep 1
hp(){ "${P[@]}" "${TLS[@]}" "${@:2}" -r 'require "public/app/bootstrap.php"; require "public/app/systempruefung.php"; [$g,,$t]=https_pruefen($argv[1]); echo $g?"+":"-",implode(" ",array_slice(explode(" ",$t),0,3));' -- "$1"; }
ok "HTTPS: umgeleitet, nicht umgeleitet, falsches Zertifikat, nicht erreichbar" "$(hp localhost:2535 -d openssl.cafile=c.pem) | $(hp localhost:2537 -d openssl.cafile=c.pem) | $(hp localhost:2535) | $(hp localhost:9)" "+Aktiv. Wer http:// | -Wer http:// aufruft, | -https://localhost:2535 ist nicht | -Ließ sich nicht"
Y=/admin/system.php; ok "Systempruefung" "$(req a $Y)$(hat 'Systemprüfung')$(hat 'Erweiterung gd')$(hat 'Freier Speicherplatz')$(hat 'Beschreibbar')$(hat 'nichts schiefgegangen')" "200 jajajajaja"
s=public/design/seiten/kontakt.php; cp $s gut.php; sed -i 's#<main>#<main><?php throw new RuntimeException("Probe <b>Fehler"); ?>#' $s
ok "schoene Fehlerseite ohne Einzelheiten" "$(req x '/kontakt?geheim=123')$(hat 'Da ist etwas schiefgelaufen')$(hat 'Probe')$(hat '<h1>Kontakt')$(req x /kontakt >/dev/null)" "500 janeinnein"
cp gut.php $s; sed -i 's#<main>#<main><?php ini_set("memory_limit","8M"); str_repeat("x",99999999); ?>#' $s; ok "auch bei zu wenig Speicher" "$(req x /kontakt)$(hat 'Da ist etwas schiefgelaufen')" "500 ja"
cp gut.php $s; sed -i 's#<main>#<main><?php echo $gibtsnicht; ?>#' $s; ok "Warnung stoert die Seite nicht" "$(req x /kontakt)$(hat '<h1>')" "200 ja"; cp gut.php $s
ok "Fehler im Backend, ohne Parameter der Adresse" "$(req a $Y)$(hat 'Probe &lt;b&gt;Fehler')$(hat '2×')$(hat 'design/seiten/kontakt.php:')$(hat 'gibtsnicht')$(hat 'memory size')$(hat 'geheim=123')$(grep -c geheim "$T/daten/fehler.log")" "200 jajajajajanein0"
ok "Redakteur sieht sie nicht" "$(req r $Y)$(hat 'Probe')" "403 nein"
"${P[@]}" -r '$f=getenv("WSMB_DATEN")."/fehler.log"; $e=json_encode(["zeit"=>time()-40*86400,"text"=>"uralt","ort"=>"x:1","seite"=>"/"]); file_put_contents($f,"$e\nkein json\n".file_get_contents($f)); require "public/app/bootstrap.php"; alte_fehler_loeschen();'
ok "alte Fehler verschwinden" "$(grep -c uralt "$T/daten/fehler.log")$(grep -c Probe "$T/daten/fehler.log")" 02
"${P[@]}" -r '$f=getenv("WSMB_DATEN")."/fehler.log"; $e=json_encode(["zeit"=>time(),"text"=>str_repeat("y",200),"ort"=>"x:1","seite"=>"/"]); file_put_contents($f,str_repeat("$e\n",900)); require "public/app/bootstrap.php"; fehler_schreiben("neu","x",1); echo filesize($f)<150000 && str_contains(file_get_contents($f),"\"neu\"") ? "klein" : "gross";' > "$T/g"; ok "Datei waechst nicht endlos" "$(cat "$T/g")" klein
ok "Liste leeren" "$(req a $Y -d "csrf=$a&aktion=fehler-leeren")$(wc -c < "$T/daten/fehler.log" | tr -d ' ')" "303 $Y#fehler0"
# Mittlere Bildgröße für alte Bilder
"${P[@]}" -r '$b=imagecreatetruecolor(1500,700); imagejpeg($b,"foto.jpg"); require "public/app/bootstrap.php"; bild_aufnehmen("foto.jpg","x"); $d=abfrage("select datei from medien")->fetchColumn(); unlink(bild_pfad($d,"mittel")); bilder_ergaenzen(); echo getimagesize(bild_pfad($d,"mittel"))[0], count(glob(daten_pfad("medien")."/*")); echo substr_count(bild_html(bild_finden(1)),"w,"), str_contains(bild_html(bild_finden(1),"klein"),"srcset")?"ja":"nein";' > "$T/g"; ok "mittlere Groesse wird ergaenzt" "$(cat "$T/g")" "120033nein"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v 'Probe\|gibtsnicht\|memory size' | grep . | head -20; echo fertig
