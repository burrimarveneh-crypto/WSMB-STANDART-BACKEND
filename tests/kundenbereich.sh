S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test35"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); $alle="kunden,vertraege,kundenbereich,termine,medien,hochladen,herunterladen";
foreach([["chef","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",""],["rita","redakteur",null,$alle],["kurt","redakteur",null,"kunden,medien,hochladen"]] as [$n,$r,$t,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),$r,$t,$b]);
abfrage("INSERT INTO einstellungen VALUES(?,?),(?,?),(?,?)",["rechte_redakteur","kunden,vertraege,termine,medien,hochladen,herunterladen","firmenname","Schule Nord","backend_adresse","https://echt.example"]);
$k=fn($v,$n,$e)=>abfrage("INSERT INTO kunden(status,art,vorname,nachname,email,telefon,erstellt_am,geaendert_am) VALUES(?,?,?,?,?,?,1,1)",["Aktiv","Privatperson",$v,$n,$e,"030 1"]);
$k("Max","Muster","Max@example.com"); $k("Eva","Fremd","eva@example.com");
abfrage("INSERT INTO ansprechpartner(kunde,name,email) VALUES(1,?,?)",["Paula Partner","paula@example.com"]);
abfrage("INSERT INTO kundennotizen(kunde,text,wer,zeit) VALUES(1,?,?,1)",["GEHEIMNOTIZ","Rita"]);
$v=fn($k,$t,$b,$m,$d,$vl,$f)=>abfrage("INSERT INTO vertraege(kunde,titel,beginn,mindestlaufzeit,danach,verlaengerung,frist,frist_einheit,bemerkung) VALUES(?,?,?,?,?,?,?,?,?)",[$k,$t,$b,$m,$d,$vl,$f,"Monate","GEHEIMBEMERKUNG"]);
$v(1,"Wartung <b>","2020-01-01",12,VERTRAG_VERLAENGERT,12,1); $v(1,"Kurs",date("Y-m-d",time()-86400*5),12,VERTRAG_ENDET,0,0); $v(2,"Fremdvertrag","2020-01-01",0,VERTRAG_UNBEFRISTET,0,1); $v(1,"Pflege","2020-01-01",0,VERTRAG_UNBEFRISTET,0,1);
$f=$argv[1]; file_put_contents("$f/plan.pdf","%PDF-1.4\n".str_repeat("a",3000)); file_put_contents("$f/x.php","<?php");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8034 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2531 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8034
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
post(){ "${P[@]}" -r '$m=array_filter(explode("=====\n",(string)@file_get_contents($argv[1])),fn($t)=>str_contains($t,"RCPT TO:<".$argv[2].">")); if($argv[3]==="zahl"){echo count($m);exit;} $l=(string)end($m); echo preg_replace_callback("~^[A-Za-z0-9+/=\r\n]{20,}$~m",fn($x)=>base64_decode($x[0]),$l);' -- "$T/mails.txt" "$1" "${2:-text}"; }
in_post(){ post "$1" | LC_ALL=C grep -qF -- "$2" && echo ja || echo nein; }
php(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; '"$1"; }
# Seite des Kunden: k NAME ADRESSE …; Absenden mit Prüfwort: s NAME ADRESSE …
k(){ local j=$1 p=$2; shift 2; req $j "/kundenbereich$p" "$@"; }
sf(){ local j=$1 p=$2 w; shift 2; w=$(curl -s -b "$T/$j" "$B/kundenbereich" | grep -o 'name="pruefwort" value="[^"]*"' | head -1 | cut -d'"' -f4); req $j "/kundenbereich$p" -F "pruefwort=$w" "$@"; }
s(){ local j=$1 p=$2 w; shift 2; w=$(curl -s -b "$T/$j" "$B/kundenbereich" | grep -o 'name="pruefwort" value="[^"]*"' | head -1 | cut -d'"' -f4); req $j "/kundenbereich$p" --data-urlencode "pruefwort=$w" "$@"; }
code(){ k $1 '' -d "kundenaktion=code&email=$2" >/dev/null; curl -s "$B/kontakt" >/dev/null; post "$2" | grep -o 'lautet: [0-9]*' | tail -1 | cut -d' ' -f2; }
rein(){ local c; c=$(code $1 $2); k $1 '' -d "kundenaktion=anmelden&code=$c"; sql "delete from zugangscodes" >/dev/null; }
kopf(){ grep -qi -- "$1" "$T/h" && echo ja || echo nein; }
r=$(ein r rita); m=$(ein m kurt)
ein a chef >/dev/null; a=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$a&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
AKTE='/admin/kunde.php?id=1'; akte(){ req r "$AKTE" -d "csrf=$r" "$@"; }
# Rechte und Einschalten
ok "ohne Freigabe gesperrt" "$(req r /admin/kundenbereich.php)$(req x /admin/kundenbereich.php)$(akte -d 'aktion=einladen&email=max@example.com')$(req r "$AKTE")$(hat 'id="kundenbereich"')" "403 303 /admin/anmelden.php403 200 nein"
sql "update einstellungen set wert=wert||',kundenbereich' where schluessel='rechte_redakteur'" >/dev/null
ok "mit Freigabe, Einstellungen nur fuer die Leitung" "$(req r /admin/kundenbereich.php)$(req m /admin/kundenbereich.php)$(req r /admin/kundenbereich-einstellungen.php)" "200 403 403 "
ok "anfangs aus" "$(k x '')$(hat 'zurzeit nicht')$(req x /)$(hat 'href="/kundenbereich"')$(akte -d 'aktion=einladen&email=max@example.com' | cut -c1-3)$(sql 'select count(*) from kundenzugaenge')$(php 'echo substr_count(json_encode(datenschutz_deutschland()),"Kundenbereich");')" "200 ja200 nein30300"
ok "einschalten" "$(req a /admin/kundenbereich-einstellungen.php -d "csrf=$a&kundenbereich_an=1&kundenbereich_termine=1&kundenbereich_dateien=1&kundenbereich_nachrichten=1&kundenbereich_daten=1&kundenbereich_mail=haus@example.com" | cut -c1-3)$(req x /)$(hat 'href="/kundenbereich"')$(k x '')$(hat 'Code anfordern')$(kopf 'no-store')" "303200 ja200 jaja"
ok "nie bei Google" "$(req x /sitemap.xml)$(hat kundenbereich)$(php 'require "public/app/frontend.php"; echo seite_bei_google(["google"=>true]+kundenbereich_seite())?"ja":"nein";')" "404 neinnein"
ok "Rechtstexte" "$(php '$d=json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE); $c=json_encode(cookies_deutschland(),JSON_UNESCAPED_UNICODE); echo str_contains($d,"Auf Einladung"),str_contains($d,"kundencode"),str_contains($c,"kundencode"),str_contains($c,"30 Tage");')" 1111
# Einladen
ok "nur Adressen aus der Akte" "$(akte -d 'aktion=einladen&email=eva@example.com' | cut -c1-3)$(sql 'select count(*) from kundenzugaenge')" 3030
ok "einladen ohne E-Mail-Versand" "$(akte -d 'aktion=einladen&email=max@example.com' | cut -c1-3)$(req r "$AKTE")$(hat 'nicht eingerichtet')$(sql 'select email from kundenzugaenge')" "303200 jamax@example.com"
"${P[@]}" -r 'require "public/app/bootstrap.php"; abfrage("UPDATE benutzer SET email_bestaetigt=1"); mail_einstellungen_speichern(["an"=>"info@example.com","server"=>"127.0.0.1","port"=>"2531","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]);'
akte -d 'aktion=einladen&email=max@example.com' >/dev/null
ok "Einladung" "$(req r "$AKTE")$(hat 'Einladung verschickt')$(in_post max@example.com '/kundenbereich')$(sql 'select count(*) from kundenzugaenge')" "200 jaja1"
# Anmelden
code x fremd@example.com >/dev/null; cp "$T/h" "$T/h1"
ok "unbekannte Adresse: gleiche Antwort, keine E-Mail" "$(k x '' -d 'kundenaktion=code&email=fremd@example.com')$(kopf 'set-cookie: kundencode=')$(k y '' -d 'kundenaktion=code&email=max@example.com')$(kopf 'set-cookie: kundencode=')$(post fremd@example.com zahl)" "303 /kundenbereich?schritt=code#kundenbereichja303 /kundenbereich?schritt=code#kundenbereichja0"
sql "delete from zugangscodes" >/dev/null
c=$(code x max@example.com)
ok "Code nur im selben Browser" "${#c}$(k z '' -d "kundenaktion=anmelden&code=$c" | cut -c1-3)$(k y '' -d "kundenaktion=anmelden&code=$c" | cut -c1-3)$(sql 'select count(*) from kundensitzungen')$(sql "select count(*) from zugangscodes where code='$c'")" "642242200"
ok "anmelden, Code gilt einmal" "$(cp "$T/x" "$T/x2"; k x '' -d "kundenaktion=anmelden&code=$c")$(kopf 'kundenbereich=[0-9a-f]*;.*HttpOnly')$(k x2 '' -d "kundenaktion=anmelden&code=$c" | cut -c1-3)$(k x '')$(hat 'Nummer 1001')$(sql 'select zuletzt is not null from kundenzugaenge')" "303 /kundenbereich#kundenbereichja422200 ja1"
sql "delete from zugangscodes" >/dev/null; c=$(code w max@example.com); f=000000; [ "$c" = "$f" ] && f=111111
for i in 1 2 3 4 5; do k w '' -d "kundenaktion=anmelden&code=$f" >/dev/null; done
ok "nach fuenf Fehlversuchen ist Schluss" "$(k w '' -d "kundenaktion=anmelden&code=$c" | cut -c1-3)$(hat 'falsch oder abgelaufen')" 422ja
sql "delete from zugangscodes" >/dev/null; c=$(code w max@example.com); sql "update zugangscodes set zeit=zeit-901" >/dev/null
ok "Code laeuft ab" "$(k w '' -d "kundenaktion=anmelden&code=$c" | cut -c1-3)" 422
sql "delete from zugangscodes" >/dev/null
ok "Bremse zaehlt bekannte und unbekannte gleich" "$(for m1 in max fremd; do for i in 1 2 3 4 5 6; do k w '' -d "kundenaktion=code&email=$m1@example.com" | cut -c1-3; done; done | tr -d '\n')" 303303303303303422303303303303303422
sql "delete from zugangscodes" >/dev/null
# Was der Kunde sieht
k x '' >/dev/null
ok "eigene Vertraege, nichts Internes" "$(hat 'Wartung &lt;b&gt;')$(hat Kurs)$(hat Pflege)$(hat Fremdvertrag)$(hat GEHEIM)$(hat 'kuendigen=1')$(kopf no-store)" "jajajaneinneinjaja"
ok "alle Teile" "$(for t in termine dateien nachrichten daten quatsch; do k x "?teil=$t" | cut -c1-3; hat GEHEIM; done | tr -d '\n')" "200nein200nein200nein200nein200nein"
ok "kein Weg ins Backend" "$(req x /admin/)$(req x '/admin/kunde.php?id=1')" "303 /admin/anmelden.php303 /admin/anmelden.php"
# Kündigen
KU='kundenaktion=kuendigen'; N='feld[art]=Zum+n%C3%A4chstm%C3%B6glichen+Zeitpunkt'
ENDE1=$(php '$v=vertrag_laden(1); echo vertrag_fristen($v,date("Y-m-d"))["ende"];')
ok "ohne Anmeldung keine Kuendigung" "$(k z '?kuendigen=1' -d "$KU&sicher=1&ende=$ENDE1&$N" | cut -c1-3)$(hat 'Anmeldung ist abgelaufen')$(sql 'select count(*) from kuendigungen')" 422ja0
ok "ohne Pruefwort nicht" "$(k x '?kuendigen=1' -d "$KU&sicher=1&ende=$ENDE1&$N" | cut -c1-3)$(sql 'select count(*) from kuendigungen')" 4220
ok "fremder Vertrag nicht" "$(k x '?kuendigen=3')$(hat Fremdvertrag)$(s x '?kuendigen=3' -d "$KU&sicher=1&$N" | cut -c1-3)$(hat 'nicht mehr kündigen')$(sql 'select count(*) from kuendigungen')" "200 nein422ja0"
ok "Formular" "$(k x '?kuendigen=1')$(hat 'Vertrag kündigen')$(hat "$(php 'echo tag_text("'$ENDE1'");')")$(s x '?kuendigen=1' -d "$KU&feld[art]=Quatsch" | cut -c1-3)$(s x '?kuendigen=1' -d "$KU&feld[art]=Zu+einem+sp%C3%A4teren+Zeitpunkt" | cut -c1-3)$(hat 'Bitte ein Datum angeben')$(s x '?kuendigen=1' -d "$KU&feld[art]=Fristlos+aus+wichtigem+Grund" | cut -c1-3)$(hat 'Bitte den Grund nennen')" "200 jaja422422ja422ja"
ok "erst pruefen, dann einreichen" "$(s x '?kuendigen=1' -d "$KU&$N")$(hat 'Jetzt kündigen')$(s x '?kuendigen=1' -d "$KU&$N&sicher=1&ende=2020-01-01")$(hat 'Jetzt kündigen')$(sql 'select count(*) from kuendigungen')" "200 ja200 ja0"
ok "einreichen" "$(s x '?kuendigen=1' -d "$KU&$N&sicher=1&ende=$ENDE1")$(sql "select vertrag||ende||ergebnis from kuendigungen")$(s x '?kuendigen=1' -d "$KU&$N&sicher=1&ende=$ENDE1" | cut -c1-3)$(sql 'select count(*) from kuendigungen')" "303 /kundenbereich?gesendet=kuendigung&nummer=1#kundenbereich1${ENDE1}4221"
ok "Bestaetigung an beide" "$(in_post max@example.com 'Hiermit kündige ich')$(in_post max@example.com 'Eingereicht von: Max Muster')$(in_post haus@example.com 'vertrag.php?id=1')$(k x '?gesendet=kuendigung&nummer=1')$(hat 'bei uns eingegangen')$(hat 'Kündigung eingegangen')$(hat 'kuendigen=1')" "jajaja200 jajanein"
ok "Beleg nur fuer den eigenen Kunden" "$(k x '?beleg=1')$(hat 'Hiermit kündige ich')$(kopf 'attachment')$(k z '?beleg=1')$(hat 'Hiermit')" "200 jaja200 nein"
ok "Vertrag der endet: nur wichtiger Grund" "$(k x '?kuendigen=2')$(hat 'endet von selbst')$(s x '?kuendigen=2' -d "$KU&$N" | cut -c1-3)$(s x '?kuendigen=2' -d "$KU&feld[art]=Fristlos+aus+wichtigem+Grund&feld[grund]=Umzug&sicher=1&ende=" | cut -c1-3)$(sql "select ende='' from kuendigungen where vertrag=2")" "200 ja4223031"
ok "spaeteres Ende" "$(php '$v=vertrag_laden(1); echo kuendigungsende($v,"2026-06-01","2028-03-01"),kuendigungsende($v,"2026-06-01"),kuendigungsende(vertrag_laden(4),"2026-06-01","2026-12-24"); $v=["zum_monatsende"=>1]+vertrag_laden(4); echo kuendigungsende($v,"2026-06-01","2026-12-24");')" "2028-12-312026-12-312026-12-242026-12-31"
# Im Backend
ok "Kuendigung im Backend" "$(req r /admin/)$(hat 'Neue Kündigungen')$(req r /admin/vertraege.php)$(hat 'Kündigung prüfen')$(req r '/admin/vertrag.php?id=1')$(hat 'Hiermit kündige ich')$(hat "value=\"$ENDE1\"")$(req r '/admin/vertrag.php?id=2')$(hat 'ob der Grund reicht')$(req m /admin/)$(hat 'Neue Kündigungen')" "200 ja200 ja200 jaja200 ja200 nein"
V1='/admin/vertrag.php?id=1'
req r "$V1" -d "csrf=$r&aktion=kuendigen&eingang=$(date +%F)&von=Kunde&ende=$ENDE1&bestaetigen=1" >/dev/null
ok "Ende eintragen und bestaetigen" "$(sql "select ende||(select ergebnis from kuendigungen where vertrag=1) from vertraege where id=1")$(in_post max@example.com 'endet am')$(k x '')$(hat Gekündigt)$(hat 'beleg=1')" "${ENDE1}eingetragenja200 jaja"
req r '/admin/vertrag.php?id=2' -d "csrf=$r&aktion=ablegen" >/dev/null
ok "ablegen: Vertrag laeuft weiter" "$(sql "select ergebnis||length(ende)||(select ende from vertraege where id=2) from kuendigungen where vertrag=2")$(k x '')$(hat 'kuendigen=2')" "abgelegt0200 ja"
# Dateien
req r "$AKTE" -F "csrf=$r" -F aktion=datei -F "datei=@$T/plan.pdf" >/dev/null; DH=$(sql "select substr(bezug,9) from dateien"); [ -n "$DH" ] || echo "FEHL Datei nicht angelegt"
ok "Datei erst nach Freigabe" "$(k x "?datei=$DH" >/dev/null; hat '%PDF')$(akte -d "aktion=freigeben&datei=$DH&an=1" | cut -c1-3)$(k x '?teil=dateien')$(hat plan.pdf)$(k x "?datei=$DH" >/dev/null; hat '%PDF')$(k z "?datei=$DH" >/dev/null; hat '%PDF')$(akte -d "aktion=freigeben&datei=$DH&an=0" | cut -c1-3)$(k x "?datei=$DH" >/dev/null; hat '%PDF')" "nein303200 jajanein303nein"
# Nachrichten
ok "Nachricht mit Datei" "$(sf x '?teil=nachrichten' -F kundenaktion=nachricht -F 'feld[text]=Hallo <i>Haus' -F "datei=@$T/plan.pdf")$(k x '?teil=nachrichten')$(hat 'Hallo &lt;i&gt;Haus')$(hat plan.pdf)$(in_post haus@example.com 'kunde.php?id=1#nachrichten')$(in_post haus@example.com 'Hallo')" "303 /kundenbereich?teil=nachrichten&gesendet=nachricht#kundenbereich200 jajajanein"
ok "unerlaubte Datei und leerer Text" "$(sf x '?teil=nachrichten' -F kundenaktion=nachricht -F 'feld[text]=x' -F "datei=@$T/x.php" | cut -c1-3)$(sf x '?teil=nachrichten' -F kundenaktion=nachricht -F 'feld[text]=' | cut -c1-3)$(sql 'select count(*) from kundennachrichten')$(sql 'select count(*) from dateien')" 42242212
ok "Zahl am Menue, antworten" "$(req r /admin/)$(hat 'Neues aus dem Kundenbereich')$(hat 'class="anzahl">1<')$(akte -d 'aktion=antworten&bis=1' --data-urlencode 'nachricht=GEHEIMANTWORT' | cut -c1-3)$(k x '?teil=nachrichten')$(hat GEHEIMANTWORT)$(in_post max@example.com 'neue Nachricht')$(in_post max@example.com GEHEIMANTWORT)$(sql 'select sum(gelesen) from kundennachrichten')" "200 jaja303200 jajanein1"
ok "Bremse fuer Nachrichten" "$(for i in 1 2 3 4 5 6 7 8 9 10; do s x '?teil=nachrichten' -d 'kundenaktion=nachricht&feld[text]=y' | cut -c1-3; done | tr -d '\n')" 303303303303303303303303303422
# Kontaktdaten
ok "Vorschlag gilt erst nach Freigabe" "$(s x '?teil=daten' -d 'kundenaktion=daten&feld[email]=neu@example.com&feld[telefon]=030+2&feld[status]=x' | cut -c1-3)$(sql 'select email||telefon from kunden where id=1')$(req r "$AKTE")$(hat 'neu@example.com')$(akte -d 'aktion=daten-uebernehmen&zeit=1' | cut -c1-3)$(sql 'select telefon from kunden where id=1')" "303Max@example.com030 1200 ja303030 1"
akte -d "aktion=daten-uebernehmen&zeit=$(sql 'select zeit from kundenaenderungen')" >/dev/null
ok "uebernehmen, Zugang zieht mit" "$(sql 'select email||telefon||status from kunden where id=1')$(sql 'select email from kundenzugaenge')$(sql 'select count(*) from kundenaenderungen')$(k x '')$(hat 'Nummer 1001')" "neu@example.com030 2Aktivneu@example.com0200 ja"
# Sperren, Teile abschalten, Ansicht
Z=$(sql 'select id from kundenzugaenge where kunde=1')
ok "sperren wirkt sofort" "$(akte -d "aktion=sperren&zugang=$Z" | cut -c1-3)$(k x '')$(hat 'Nummer 1001')$(code x neu@example.com)$(akte -d "aktion=sperren&zugang=$Z" | cut -c1-3)$(rein x neu@example.com | cut -c1-3)" "303200 nein303303"
ok "Adresse aus der Akte entfernt: Zugang ruht" "$(sql "update kunden set email='' where id=1")$(k x '')$(hat 'Nummer 1001')$(req r "$AKTE")$(hat Ruht)$(sql "update kunden set email='neu@example.com' where id=1")$(k x '')$(hat 'Nummer 1001')" "200 nein200 ja200 ja"
ok "Teile abschalten" "$(sql "update einstellungen set wert='0' where schluessel in ('kundenbereich_nachrichten','kundenbereich_dateien')")$(k x '')$(hat 'teil=nachrichten')$(s x '' -d 'kundenaktion=nachricht&feld[text]=z' | cut -c1-3)$(hat 'gibt es hier nicht')$(sql "update einstellungen set wert='1' where schluessel in ('kundenbereich_nachrichten','kundenbereich_dateien')")" "200 nein422ja"
ok "Ansicht nur mit allen Rechten, nur lesen" "$(req m '/admin/kundenbereich-ansicht.php?id=1' -d "csrf=$m")$(req r '/admin/kundenbereich-ansicht.php?id=1' -d "csrf=$r")$(k r '')$(hat 'So sieht es der Kunde')$(s r '?kuendigen=4' -d "$KU&$N&sicher=1" | cut -c1-3)$(hat 'nur eine Ansicht')$(sql 'select count(*) from kuendigungen where vertrag=4')" "403 303 /kundenbereich200 ja422ja0"
ok "abmelden" "$(s x '' -d kundenaktion=abmelden | cut -c1-3)$(k x '')$(hat 'Code anfordern')" "303200 ja"
# Mehrere Akten mit einer Adresse
sql "insert into ansprechpartner(kunde,name,email) values(2,'Max','neu@example.com')" >/dev/null; req r '/admin/kunde.php?id=2' -d "csrf=$r&aktion=einladen&email=neu@example.com" >/dev/null
rein x neu@example.com >/dev/null; Z2=$(sql 'select id from kundenzugaenge where kunde=2'); ZP=$(sql "insert into kundenzugaenge(kunde,email,erstellt_am) values(1,'paula@example.com',1)")$(sql "select id from kundenzugaenge where email='paula@example.com'")
ok "Akte wechseln, aber nur zu eigenen" "$(k x '')$(hat 'Zu Eva Fremd wechseln')$(s x '' -d "kundenaktion=wechseln&zugang=$ZP" | cut -c1-3)$(s x '' -d "kundenaktion=wechseln&zugang=$Z2" | cut -c1-3)$(k x '')$(hat 'Nummer 1002')$(hat Fremdvertrag)$(hat 'Wartung')" "200 ja422303200 jajanein"
# Auskunft, Löschen, Protokoll
ok "Auskunft" "$(req a '/admin/kunde-auskunft.php?id=1'; "${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); $h=$z->getFromName("Auskunft.html"); file_put_contents($argv[1],$h);' -- "$T/out")$(hat 'Hiermit kündige ich')$(hat 'Zugang zum Kundenbereich')$(hat GEHEIMANTWORT)" "200 jajaja"
ok "Vertrag geloescht: Kuendigung bleibt in der Akte" "$(req r "$V1" -d "csrf=$r&aktion=loeschen&sicher=1" | cut -c1-3)$(sql 'select count(*) from kuendigungen where vertrag is null')$(req r "$AKTE")$(hat 'Kündigungen zu gelöschten Verträgen')" "3031200 ja"
code y paula@example.com >/dev/null
req a "$AKTE" -d "csrf=$a&aktion=loeschen&sicher=1" >/dev/null
ok "Akte loeschen nimmt alles mit" "$(sql 'select count(*) from kunden')$(sql 'select count(*) from kuendigungen')$(sql 'select count(*) from kundennachrichten')$(sql 'select count(*) from kundenzugaenge where kunde=1')$(sql "select count(*) from zugangscodes where email='paula@example.com'")$(sql 'select count(*) from dateien')" 100000
ok "Aufraeumen" "$(php 'abfrage("UPDATE kundensitzungen SET bis=1"); abfrage("INSERT INTO zugangscodes(email,browser,code,absender,zeit) VALUES(?,?,?,?,1)",["a","b","c","d"]); kundenbereich_aufraeumen(); echo abfrage("SELECT (SELECT COUNT(*) FROM kundensitzungen)+(SELECT COUNT(*) FROM zugangscodes WHERE zeit<9)")->fetchColumn();')" 0
ok "Protokoll ohne Namen" "$(sql "select count(*) from protokoll where details like '%Muster%' or details like '%neu@%' or details like '%GEHEIM%'")$(sql "select count(*)>5 from protokoll where aktion like '%Kundenbereich%' or aktion like 'Kündigung%'")" 01
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | cut -c1-300 | head; echo fertig
