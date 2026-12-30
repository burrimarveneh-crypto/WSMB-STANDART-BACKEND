# Hilfezentrum: Anleitungen passen zum Backend und jeder sieht nur seine.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test39"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_DATEN="$T/daten" WSMB_GITHUB=aus; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",0,""],["kai@example.com","redakteur","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",1,""],["mia@example.com","redakteur",null,0,"anfragen,termine"]] as [$m,$r,$t,$l,$b])
 abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team,rechte) VALUES(?,?,?,?,?,?,?,?)",[$m,$m,$h,time(),$r,$t,$l,$b]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27rechte_redakteur\x27,\x27anfragen,termine,kunden,rechnungen,seiten\x27),(\x27kunden_mehrzahl\x27,\x27Gäste\x27),(\x27kunden_einzahl\x27,\x27Gast\x27)");
function benutzer(){return ["email"=>"x"];} firma_anlegen("Test",["beginn"=>date("Y-01-01"),"ende"=>date("Y-12-31"),"gewinn"=>"euer","umsatzsteuer"=>"normal","versteuerung"=>"ist"],true);
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d"));'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8039 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8039
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2&passwort=langes-passwort-1" >/dev/null
 [ "$1" = m ] && return; t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein a chef@example.com; rein k kai@example.com; rein m mia@example.com
# Texte: jede Beschriftung in „…“ und jede Seite gibt es wirklich.
ok "Anleitungen passen zum Backend" "$("$D/php.exe" -r 'require "public/app/hilfetexte.php"; $q=""; foreach(array_merge(glob("public/app/*.php"),glob("public/admin/*.php")) as $f) if(basename($f)!=="hilfetexte.php") $q.=file_get_contents($f);
$da=[]; foreach(HILFETEXTE as $k=>$t){ if(count($t)<5||count($t)>6||!$t[3]||count($t[3])>5) echo "Aufbau $k "; foreach($t[2] as $s){ $da[$s]=1; if(!is_file("public/admin/$s.php")) echo "Seite $k:$s "; }
 preg_match_all("/„([^“]+)“/u",$t[0].implode(" ",$t[3]).($t[5]??""),$m); foreach($m[1] as $x) if(!str_contains($x,"{")&&$x!=="Speichern unter"&&!preg_match("/[>\x27\"\\s]".preg_quote($x,"/")."[<\x27\"\\s,.:?]/u",$q)) echo "Beschriftung $k:$x "; }
foreach(glob("public/admin/*.php") as $f){ $n=basename($f,".php"); if(!isset($da[$n])&&!in_array($n,["hilfe","anmelden","bestaetigen","einladung","einrichten","vergessen","willkommen"],true)&&str_contains(file_get_contents($f),"admin_kopf(")) echo "ohne Anleitung $n "; } echo "fertig";')" "fertig"
# Knopf
ok "Fragezeichen auf jeder Seite nach der Anmeldung" "$(req m /admin/termine.php)$(hat 'class="hilfeknopf" href="/admin/hilfe.php?seite=termine"')$(req m /admin/system.php)$(hat hilfeknopf)$(req m /admin/hilfe.php)$(hat 'class="hilfeknopf"')$(req x /admin/anmelden.php)$(hat hilfeknopf)" "200 ja403 ja200 nein200 nein"
ok "Hilfe nur nach Anmeldung" "$(req x '/admin/hilfe.php?fenster=1')" "303 /admin/anmelden.php"
ok "Fenster ohne Rahmen, Thema der Seite zuerst" "$(req m '/admin/hilfe.php?seite=termine&fenster=1')$(hat '<html')$(hat 'Zu dieser Seite')$(grep -o 'data-thema="[^"]*"' "$T/out" | head -1)" "200 neinjadata-thema=\"termin-bestaetigen\""
ok "unbekannte Seite und fremde Eingaben" "$(req m '/admin/hilfe.php?seite=%3Cscript%3Ealert(1)')$(hat 'alert(1)')$(hat 'Alle Themen')$(req m '/admin/hilfe.php?seite[]=x')" "200 neinja200 "
# Rechte
sieht(){ req "$1" '/admin/hilfe.php?fenster=1' >/dev/null; shift; for x; do hat "data-thema=\"$x\"" | tr -d '\n'; done; }
W="passwort urlaub anfrage-loeschen kunde-anlegen rechnung-stornieren text-aendern mitarbeiter abbuchen terminmails google protokoll freigabe sicherung"
ok "Mitarbeiter sieht nur seine Bereiche" "$(sieht m $W)" "jajajaneinneinneinneinneinneinneinneinneinnein"
ok "Kundenadmin sieht die Freigabe und sein Team" "$(sieht k $W)" "jajajajajajajajajaneinneinneinnein"
ok "Administrator sieht alles" "$(sieht a $W)$(grep -c 'data-thema=' "$T/out")" "jajajajajajajajajajajajaja$("$D/php.exe" -r 'require "public/app/hilfetexte.php"; echo count(HILFETEXTE);')"
ok "Hochladen und Herunterladen zaehlen mit" "$(sieht k kunden-einlesen anfragen-tabelle rechnungen-steuerbuero)$(sieht a kunden-einlesen anfragen-tabelle rechnungen-steuerbuero)" "neinneinneinjajaja"
ok "eigene Bezeichnung der Kunden" "$(sieht k kunde-anlegen)$(hat '„Gäste“')$(hat '„Gast anlegen“')$(hat '{mehrzahl}')" "jajajanein"
# Jeder Knopf führt auf eine Seite, die sich für diese Person öffnet.
# Neue Administratoren leitet die Übersicht einmal zu den ersten Schritten.
ziele(){ req "$1" '/admin/hilfe.php?fenster=1' >/dev/null; grep -o 'href="/admin/[^"]*"' "$T/out" | cut -d'"' -f2 | sort -u > "$T/ziele"; while read -r z; do s=$(curl -s -o /dev/null -w '%{http_code}' -b "$T/$1" "$B$z"); [ "$s" = 200 ] || [ "$z$s" = /admin/303 ] || echo "$z:$s"; done < "$T/ziele"; [ -s "$T/ziele" ] && echo gut; }
ok "alle Knoepfe fuehren zum Ziel" "$(ziele m)$(ziele k)$(ziele a)" "gutgutgut"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
