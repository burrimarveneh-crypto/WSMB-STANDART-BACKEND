S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test27"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); abfrage("UPDATE benutzer SET email_bestaetigt=1"); einstellungen_speichern(["firmenname"=>"Pizzeria Roma","telefon"=>"0123 456789","email"=>"info@example.com"]);
$n=fn($name,$text,$zeit,$gelesen)=>abfrage("INSERT INTO anfragen(formular,seite,inhalt,stempel,zeit,gelesen) VALUES(?,?,?,?,?,?)",["Kontaktformular","kontakt",json_encode([["name"=>"Name","typ"=>"text","wert"=>$name],["name"=>"E-Mail","typ"=>"email","wert"=>"alt@example.com"],["name"=>"Nachricht","typ"=>"mehrzeilig","wert"=>$text]],JSON_UNESCAPED_UNICODE),bin2hex(random_bytes(8)),$zeit,$gelesen]);
$alt=mktime(9,30,0,3,14,2025); for($i=1;$i<=33;$i++) $n("Gast $i","Tisch",$alt+$i,1); $n("Jürgen MÜLLER","Hochzeit für 80 Personen",$alt+99,1); $n("=1+1","=HYPERLINK(\"http://boese\")\n<b>&\x01",$alt+100,0);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8027 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2527 >/dev/null 2>&1 & SM=$!; trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8027
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; r=$(tok r /admin/konto.php)
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
A=/admin/anfragen.php; X=/admin/anfragen-tabelle.php; z(){ grep -c 'class="zeile" href="/admin/anfrage.php' "$T/out"; }
ok "Seiten weiterhin" "$(req r $A)$(z)$(hat 'seite=2')$(req r "$A?seite=2")$(z)" "200 30ja200 5"
ok "Umlaute, Gross und Klein, mehrere Woerter" "$(req r "$A?suche=m%C3%BCller+HOCHZEIT")$(z)$(hat 'value="müller HOCHZEIT"')" "200 1ja"
ok "Datum und Blaettern behaelt die Suche" "$(req r "$A?suche=14.03.2025")$(z)$(hat 'suche=14.03.2025&amp;seite=2')" "200 30ja"
ok "nur neue, nichts gefunden, Unsinn" "$(req r "$A?zeigen=neue")$(z)$(req r "$A?suche=gibtsnicht")$(z)$(hat 'Nichts gefunden')$(req r "$A?suche[]=x&zeigen[]=y&seite[]=3")$(z)" "200 1200 0ja200 30"
ok "Eingabe sicher" "$(req r "$A?suche=%22%3E%3Cscript%3E%FF")$(hat '"><script>')" "200 nein"
ok "Tabelle ohne Login" "$(req x $X)" "303 /admin/anmelden.php"
req r "$X" >/dev/null; cp "$T/out" "$T/alle.xlsx"
ok "Tabelle: Inhalt, Typ, Protokoll" "$(grep -ci 'spreadsheetml.sheet' "$T/h")$("${P[@]}" -r '$z=new ZipArchive; echo $z->open($argv[1],ZipArchive::CHECKCONS)===true?"zip":"kaputt"; $s=simplexml_load_string($z->getFromName("xl/worksheets/sheet1.xml")); echo count($s->sheetData->row); $t=fn($r,$c)=>(string)$s->sheetData->row[$r]->c[$c]->is->t; echo $t(0,4),$t(1,4),"|",str_replace("\n","/",$t(1,6)),"|",$t(2,4); echo isset($s->sheetData->row[1]->c[4]->f)?"Formel":"Text"; foreach(["[Content_Types].xml","_rels/.rels","xl/workbook.xml","xl/_rels/workbook.xml.rels","xl/styles.xml"] as $f) if(!simplexml_load_string($z->getFromName($f))) echo "FEHLT $f"; echo gmdate("d.m.Y H:i",(int)round(((float)$s->sheetData->row[1]->c[0]->v-25569)*86400));' -- "$T/alle.xlsx")$(sql "select details from protokoll where aktion='Anfragen heruntergeladen'")" '1zip36Name=1+1|=HYPERLINK("http://boese")/<b>&|Jürgen MÜLLERText14.03.2025 09:31Anzahl: 35'
req r "$X?suche=hochzeit" >/dev/null; ok "Tabelle nur mit Treffern" "$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); echo substr_count($z->getFromName("xl/worksheets/sheet1.xml"),"<row ");' -- "$T/out")$(req r "$X?suche=gibtsnicht")" "2303 $A"
# Mehrere Empfänger
H=/admin/einstellungen.php; ms(){ req a $H -d "csrf=$a&aktion=mail&benutzer=web@example.com&port=2527&server=127.0.0.1&postfach_passwort=postfach-geheim" --data-urlencode "an=$1"; }
ok "ungueltige Empfaenger, zu viele" "$(ms 'chef@example.com, quatsch')$(hat 'Keine gültige E-Mail-Adresse: quatsch')$(ms 'a@x.de,b@x.de,c@x.de,d@x.de,e@x.de,f@x.de')$(hat 'Bitte 1 bis 5')$(ls "$T/daten" | grep -c mailversand)" "200 ja200 ja0"
ok "ein abgelehnter: nicht gespeichert" "$(ms 'chef@example.com, ablehnen@example.com')$(hat 'lehnt den Empfänger ab: ablehnen@example.com')$(ls "$T/daten" | grep -c mailversand)" "200 ja0"
rm -f "$T/mails.txt"; ok "zwei Empfaenger" "$(ms 'chef@example.com; koch@example.com chef@example.com')$(sleep .3; grep -c '^RCPT' "$T/mails.txt")$(tr -d '\r\n' < "$T/mails.txt" | grep -c 'To: <chef@example.com>, <koch@example.com>')$(req a $H)$(hat 'value="chef@example.com, koch@example.com"')" "303 ${H}21200 ja"
# Eingangsbestätigung
E=/admin/eingangsbestaetigung.php; st(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo formular_stempel("kontakt",time()-10);'; }
se(){ rm -f "$T/mails.txt"; req x /kontakt -d "formular=kontakt&stempel=$(st)&feld[name]=Boeser+Text&feld[nachricht]=Kauf+bei+uns&feld[email]=$1" >/dev/null; sleep 1; grep '^RCPT' "$T/mails.txt" | tr -d '\r\n'; }
ok "anfangs aus" "$(se max@example.com)" "RCPT TO:<chef@example.com>RCPT TO:<koch@example.com>"
ok "einschalten als Redakteurin" "$(req r $E)$(req r $E -d "csrf=$r&bestaetigung_an=1&bestaetigung_betreff=Danke&bestaetigung_text=Wir+melden+uns.")" "200 303 $E"
ok "Besucher bekommt Bestaetigung" "$(se eva@example.com)" "RCPT TO:<chef@example.com>RCPT TO:<koch@example.com>RCPT TO:<eva@example.com>"
ok "ohne Text des Besuchers, mit Kennzeichen" "$("$D/php.exe" -r '$m=explode("=====",file_get_contents($argv[1]))[1]; $t=base64_decode(explode("\n\n",str_replace("\r","",explode("DATA",$m)[1]),2)[1]); foreach(["Wir melden uns.","Pizzeria Roma","0123 456789","Kauf","Boeser"] as $s) echo str_contains($t,$s)?"ja":"nein"; echo substr_count($m,"Auto-Submitted: auto-replied"),substr_count($m,"Reply-To: <info@example.com>");' -- "$T/mails.txt")" "jajajaneinnein11"
ok "nur eine am Tag, auch anders geschrieben" "$(se EVA@example.com)" "RCPT TO:<chef@example.com>RCPT TO:<koch@example.com>"
sql 'delete from formular_versuche' >/dev/null; ok "Fehler dabei steht an der Anfrage" "$(se ablehnen@example.com >/dev/null; req r "/admin/anfrage.php?id=$(sql 'select max(id) from anfragen')")$(hat 'Eingangsbestätigung: Der Mailserver lehnt')" "200 ja"
ok "Datenschutztext nennt sie" "$("${P[@]}" -r 'require "public/app/bootstrap.php"; echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"automatisch eine Bestätigung");')" 1
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v MailFehler | head; echo fertig
