# Mehrere Websites im Blick: A überwacht B. Dazu das Blättern in langen Listen.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test38"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_GITHUB=aus; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip)
a(){ WSMB_DATEN="$T/a" "$@"; }; b(){ WSMB_DATEN="$T/b" "$@"; }
sq(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(",",$z),abfrage($argv[1])->fetchAll()));' -- "$1"; }
for w in a b; do $w "${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["chef@example.com","admin",0],["kai@example.com","redakteur",1]] as [$m,$r,$l]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team) VALUES(?,?,?,?,?,?,?)",[$m,$m,$h,time(),$r,"GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",$l]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27firmenname\x27,\x27Test\x27)");
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d"));'; done
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2534 >/dev/null 2>&1 & SM=$!
start(){ WSMB_DATEN="$T/$1" "${P[@]}" -d error_log="$T/php-$1.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:$2 -t public "$WSMB_ROUTER" >"$T/server-$1.log" 2>&1 & }
start a 8031; SA=$!; start b 8038; SB=$!
trap 'kill $SA $SB $SM 2>/dev/null' EXIT; sleep 1.5; A=http://127.0.0.1:8031; Z=http://127.0.0.1:8038; B=$A
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j.txt" -c "$T/$j.txt" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1.txt" -c "$T/$1.txt" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2&passwort=langes-passwort-1" >/dev/null
 t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein ac chef@example.com; rein ak kai@example.com; B=$Z; rein bc chef@example.com
zst(){ curl -s -o "$T/out" -w '%{http_code}' -H "X-Ueberwachung: $1" "$Z/admin/zustand.php"; }
code(){ B=$Z; t=$(tok bc /admin/ueberwachung.php); req bc /admin/ueberwachung.php -d "csrf=$t&aktion=erlauben" >/dev/null; req bc /admin/ueberwachung.php >/dev/null; B=$A; grep -o '<code>[^<]*' "$T/out" | cut -c7-; }

# Freigabe auf Website B
ok "anfangs aus" "$(zst '')$(zst x)$(cat "$T/out")" "404404null"
C1=$(code); K1=${C1#*#}
ok "Code nur einmal zu sehen, gespeichert nur als Pruefsumme" "${C1%#*} ${#K1} $(B=$Z; req bc /admin/ueberwachung.php)$(hat "$K1")$(hat Erlaubt)$(grep -rlF -- "$K1" b | grep -v sitzungen | wc -l | tr -d ' ')" "$Z 43 200 neinja0"
ok "nur mit Code" "$(zst '')$(zst "${K1}x")$(zst "$K1")" "404404200"
ok "nur technische Angaben" "$("$D/php.exe" -r 'echo implode(",",array_keys(json_decode(file_get_contents($argv[1]),true)));' "$T/out")$(hat chef)$(curl -sI -H "X-Ueberwachung: $K1" "$Z/admin/zustand.php" | grep -ci '^set-cookie')" "version,php,php_gut,sicherung,fehler,offen,wartung""nein0"
C2=$(code); ok "neuer Code ersetzt den alten" "$(zst "$K1")$(zst "${C2#*#}")" "404200"

# Eintragen in Backend A
B=$A
ok "nur fuer Administratoren" "$(for p in websites website websitemeldungen ueberwachung; do req ak /admin/$p.php; req x /admin/$p.php; done | sed 's# */admin/anmelden.php##g; s# ##g')" "403303403303403303403303"
req ac /admin/ >/dev/null; req ac /admin/system.php >/dev/null
ok "Menuepunkt erst mit einer Website" "$(grep -c '^ *<a href="/admin/websites.php"' "$T/out")$(req ac /admin/websites.php)$(hat 'Noch keine Website')" "0200 ja"
t=$(tok ac /admin/website.php)
neu(){ req ac /admin/website.php --data-urlencode "csrf=$t" -d aktion=speichern --data-urlencode "code=$1" --data-urlencode "name=$2"; }
ok "falsche Codes" "$(for c in x "$Z" "${C2}y" "http://192.168.0.1:80#${C2#*#}" "javascript:1#${C2#*#}" "https://a.de/pfad#${C2#*#}"; do neu "$c" n >/dev/null; hat 'nicht vollständig' | tr -d '\n'; done)$(neu "$A#${C2#*#}" n >/dev/null; hat 'dieses Backend selbst')" "jajajajajajaja"
ok "ohne Token nichts" "$(req ac /admin/website.php -d aktion=speichern --data-urlencode "code=$C2")$(a sq 'select count(*) from websites')" "403 0"
ok "hinzufuegen, gleich geprueft" "$(neu " $C2 " 'Laden <b>Sonne</b>')$(a sq 'select geprueft_am>0, ausfall_seit from websites')" "303 /admin/website.php?id=11,0"
ok "nicht doppelt" "$(neu "$C2" n)$(hat 'steht schon in der Liste')" "200 ja"
ok "Name wird sicher ausgegeben, Code nie" "$(req ac /admin/websites.php)$(hat '&lt;b&gt;Sonne')$(hat '<b>Sonne')$(req ac '/admin/website.php?id=1')$(hat "${C2#*#}")$(hat 'href="/admin/websites.php"')" "200 janein200 neinja"
ok "Protokoll ohne Code" "$(a sq "select count(*) from protokoll where details like '%${C2#*#}%'")$(a sq "select count(*) from protokoll where aktion='Website wird überwacht'")" "01"
ok "Prueflauf zaehlt nicht als Besuch" "$(b sq 'select (select count(*) from besuche)+(select count(*) from besucher_heute)')" 0

# Probleme erkennen
pr(){ req ac /admin/websites.php -d "csrf=$t&aktion=pruefen&id=1" | tr -d ' '; }
text(){ req ac '/admin/website.php?id=1' >/dev/null; for x; do hat "$x" | tr -d '\n'; done; }
printf '{"zeit":%s,"text":"Geheimer Text","ort":"x","seite":"/"}\n' "$(date +%s)" >> b/fehler.log
b sq "insert into einstellungen(schluessel,wert) values('wartung_an','1') on conflict(schluessel) do update set wert='1'" >/dev/null
ok "Wartung ist kein Ausfall, Fehler nur als Zahl" "$(pr)$(text 'Wartungsmodus an' '1 Fehler seit gestern' 'Nicht erreichbar' 'Geheimer Text')" "204jajaneinnein"
b sq "update einstellungen set wert='' where schluessel='wartung_an'" >/dev/null
a "${P[@]}" -r 'require "public/app/bootstrap.php"; file_put_contents(daten_pfad("version.json"),json_encode(["geprueft"=>time(),"version"=>"99.0.0","neuerungen"=>"","fehler"=>""]));'
a sq 'update websites set angelegt_am=angelegt_am-200000' >/dev/null
ok "Update und fehlende Sicherung" "$(pr)$(text 'Update verfügbar' 'Keine aktuelle Sicherung' 'Dringend')$(req ac /admin/)$(hat 'braucht Aufmerksamkeit')$(req ak /admin/)$(hat 'braucht Aufmerksamkeit')" "204jajaja200 ja200 nein"
b "${P[@]}" -r 'require "public/app/bootstrap.php"; sicherung_anlegen(db(),"taeglich");'
ok "mit Sicherung nicht mehr dringend" "$(pr)$(text 'Keine aktuelle Sicherung' 'Dringend')" "204neinnein"
ok "beschaedigte und fremde Antworten" "$(a "${P[@]}" -r 'require "public/app/bootstrap.php"; foreach(["","null","[]","{\"version\":1}","{\"version\":\"1.2\"}","<html>"] as $x) echo website_antwort_lesen($x)===null?1:0;
$d=website_antwort_lesen(json_encode(["version"=>"1.2.3","php"=>["x"],"sicherung"=>PHP_INT_MAX,"fehler"=>-5,"offen"=>[["x"],str_repeat("a",500),"<b>"]])); echo $d["php"]==="",$d["sicherung"]<=time(),$d["fehler"],count($d["offen"]),mb_strlen($d["offen"][0]);')" "1111111102""60"

# Meldungen
a "${P[@]}" -r 'require "public/app/bootstrap.php"; abfrage("UPDATE benutzer SET email_bestaetigt=1"); mail_einstellungen_speichern(["an"=>"x@example.com","server"=>"127.0.0.1","port"=>2534,"benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]);'
ok "Adresse fuer Meldungen" "$(req ac /admin/websitemeldungen.php)$(hat 'zeitplan.php')$(hat 'Läuft nicht')$(req ac /admin/websitemeldungen.php -d "csrf=$t&websites_mail=chef@example.com")" "200 jaja303 /admin/websitemeldungen.php"
lauf(){ echo x > a/letzter-lauf.txt; curl -s -o /dev/null "$A/"; sleep 1; curl -s -o /dev/null "$A/robots.txt"; }
mails(){ [ -f "$T/mails.txt" ] && grep -c '^=====' "$T/mails.txt" || echo 0; }
mailtext(){ "$D/php.exe" -r 'echo preg_replace_callback("~^[A-Za-z0-9+/=\r\n]{20,}$~m",fn($x)=>base64_decode($x[0]),file_get_contents($argv[1]));' "$T/mails.txt" > "$T/out"; }
lauf; ok "ohne dringendes Problem keine E-Mail" "$(mails)" 0
kill $SB; wait $SB 2>/dev/null; lauf; mailtext
ok "Ausfall wird gemeldet" "$(mails)$(hat 'Nicht erreichbar seit')$(hat 'Laden')$(text 'Nicht erreichbar seit' 'keine Antwort')" "1jajajaja"
seit=$(a sq 'select ausfall_seit from websites'); sleep 1; lauf
ok "nur einmal, Beginn bleibt" "$(mails)$([ "$seit" = "$(a sq 'select ausfall_seit from websites')" ] && echo gleich)" "1gleich"
start b 8038; SB=$!; sleep 1.5; lauf; mailtext
ok "wieder erreichbar" "$(mails)$(hat 'Wieder erreichbar')$(a sq "select ausfall_seit, gemeldet from websites")" "2ja0,"
B=$Z; tb=$(tok bc /admin/ueberwachung.php); req bc /admin/ueberwachung.php -d "csrf=$tb&aktion=beenden" >/dev/null; B=$A
ok "beendet: Code gilt nicht mehr" "$(zst "${C2#*#}")$(pr)$(text 'Code gilt nicht mehr' 'Nicht erreichbar')" "404204janein"
C3=$(code)
ok "neuer Code, Name bleibt" "$(req ac '/admin/website.php?id=1' --data-urlencode "csrf=$t" -d aktion=speichern --data-urlencode "code=$C3" --data-urlencode "name=Baecker")$(text 'Code gilt nicht mehr' Baecker)" "303 /admin/website.php?id=1neinja"
ok "Zeitplan laeuft" "$(a "${P[@]}" public/app/zeitplan.php; echo $?)$(req ac /admin/websitemeldungen.php)$(hat 'Zuletzt gelaufen')$(hat 'Läuft nicht')" "0200 janein"
ok "entfernen" "$(req ac '/admin/website.php?id=1' -d "csrf=$t&aktion=entfernen")$(a sq 'select count(*) from websites')$(req ac '/admin/website.php?id=1')" "303 /admin/websites.php0303 /admin/websites.php"

# Lange Listen: 120 Verträge und 120 Rechnungen
a "${P[@]}" -r 'require "public/app/bootstrap.php"; db()->beginTransaction(); $j=date("Y");
abfrage("INSERT INTO konten(id,name,inhaber,strasse,plz,ort,iban,umsatzsteuer,steuernummer) VALUES(1,\x27K\x27,\x27I\x27,\x27S\x27,\x2712345\x27,\x27O\x27,\x27DE89370400440532013000\x27,\x27Mit Umsatzsteuer\x27,\x2712/345\x27)");
abfrage("INSERT INTO kunden(id,art,firma,status,strasse,plz,ort,erstellt_am,geaendert_am) VALUES(1,\x27Firma\x27,\x27F\x27,\x27Kunde\x27,\x27S 1\x27,\x2712345\x27,\x27O\x27,1,1)");
for($i=1;$i<=120;$i++){ vertrag_speichern(null,1,["titel"=>"V$i","beginn"=>"2020-01-01","betrag"=>"10,00","rhythmus"=>"Monatlich","mindestlaufzeit"=>"12","danach"=>VERTRAG_VERLAENGERT,"verlaengerung"=>(string)(1+$i%7),"frist"=>"1","frist_einheit"=>"Monate","zum_monatsende"=>"","bemerkung"=>""]); }
db()->commit(); abfrage("UPDATE vertraege SET konto=1, rechnung_an=1, steuer=\x2719\x27, rechnung_anker=date(\x27now\x27,\x27localtime\x27), rechnung_naechste=date(\x27now\x27,\x27localtime\x27)"); rechnungen_schreiben(); $r=vertraege_laden(); $t=array_map(fn($v)=>vertrag_termin($v,date("Y-m-d"))["tag"],$r); $s=$t; sort($s); file_put_contents("sortiert",$t===$s?"ja":"nein");'
ok "Vertraege auf Seiten, nach Frist sortiert" "$(cat sortiert)$(for s in 1 2 3 99 -1; do req ac "/admin/vertraege.php?seite=$s" >/dev/null; grep -c 'class="zeile" href="/admin/vertrag.php' "$T/out" | tr '\n' ' '; done)$(hat 'Seite 1 von 3')" "ja50 50 20 20 50 ja"
r=$(a sq 'select count(*) from rechnungen')
a sq "insert into zahlungen(rechnung,tag,betrag,art,wer,zeit) select id,date('now'),500,'x','x',1 from rechnungen where id<11" >/dev/null
ok "Rechnungen auf Seiten, Summen ueber alle" "$r $(for s in 1 3; do req ac "/admin/rechnungen.php?seite=$s" >/dev/null; grep -c 'class="zeile" href="/admin/rechnung.php' "$T/out" | tr '\n' ' '; done)$(hat 'Seite 3 von 3')$(grep -o 'Zusammen .*Euro\.' "$T/out")" "120 50 20 jaZusammen 1.200,00 Euro, davon offen 1.150,00 Euro."
a sq "update rechnungen set faellig='2020-01-01'" >/dev/null
ok "viele unbezahlte: erst zehn, dann alle auf Seiten" "$(req ac /admin/rechnungen.php >/dev/null; hat 'Alle 120 ansehen')$(req ac '/admin/rechnungen.php?zeigen=nicht-bezahlt&seite=3' >/dev/null; grep -c 'class="zeile" href="/admin/rechnung.php' "$T/out")" "ja20"
echo "--- PHP-Fehler:"; cat "$T"/php-*.log 2>/dev/null | grep -v 'GitHub ist beim Testen' | grep '^\[' ; echo fertig
