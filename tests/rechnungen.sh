S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test36"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); $alle="kunden,vertraege,kundenbereich,termine,herunterladen";
foreach([["chef","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",""],["rita","redakteur",null,$alle.",rechnungen"],["kurt","redakteur",null,$alle]] as [$n,$r,$t,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),$r,$t,$b]);
abfrage("INSERT INTO einstellungen VALUES(?,?),(?,?),(?,?)",["rechte_redakteur",$alle,"firmenname","Malerei Nord","backend_adresse","https://echt.example"]);
$k=fn($a,$f,$v,$n,$e,$s)=>abfrage("INSERT INTO kunden(status,art,firma,vorname,nachname,email,strasse,plz,ort,erstellt_am,geaendert_am) VALUES(?,?,?,?,?,?,?,?,?,1,1)",["Aktiv",$a,$f,$v,$n,$e,$s,"10115","Berlin"]);
$k("Privatperson","","Max","Müller & <Sohn>","max@example.com","Weg 1"); $k("Firma","Bäcker GmbH","","","firma@example.com","Weg 2"); $k("Privatperson","","Ohne","Anschrift","ohne@example.com","");
$v=fn($k,$t,$c,$r)=>abfrage("INSERT INTO vertraege(kunde,titel,beginn,mindestlaufzeit,danach,verlaengerung,frist,frist_einheit,betrag,rhythmus) VALUES(?,?,?,0,?,0,1,?,?,?)",[$k,$t,"2020-01-01",VERTRAG_UNBEFRISTET,"Monate",$c,$r]);
$v(1,"Wartung",4990,"Monatlich"); $v(2,"Pflege",10000,"Monatlich"); $v(3,"Kurs",1000,"Einmalig"); $v(1,"Leer",null,"");'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8035 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2532 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8035
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
php(){ local c=$1; shift; "${P[@]}" -r 'require "public/app/bootstrap.php"; '"$c" -- "$@"; }
r=$(ein r rita); m=$(ein m kurt)
ein a chef >/dev/null; a=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$a&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
HEUTE=$(php 'echo date("Y-m-d");'); JAHR=${HEUTE%%-*}
# Zeitraeume
V='$v=fn($r,$ab,$x=[])=>$x+["id"=>999,"beginn"=>$ab,"ende"=>"","danach"=>VERTRAG_UNBEFRISTET,"mindestlaufzeit"=>0,"verlaengerung"=>0,"rhythmus"=>$r,"rechnung_an"=>1,"rechnung_anker"=>$ab,"rechnung_naechste"=>$ab,"rechnung_voraus"=>1,"rechnung_monatlich"=>0,"betrag"=>3000,"titel"=>"T","rechnung_text"=>"","steuer"=>"19","netto"=>0,"steuergrund"=>""]; $z=fn($v,$h,$n=3)=>implode(" ",array_map(fn($a)=>$a["von"]."/".$a["bis"]."/".$a["faellig"]."/".$a["voll"].($a["teil"]?"+".implode(":",$a["teil"]):""),abrechnungen($v,$h,$n)));'
ok "Monatsletzter bleibt Monatsletzter" "$(php "$V"'echo $z($v("Monatlich","2027-01-31"),null);')" "2027-01-31/2027-02-27/2027-01-31/1 2027-02-28/2027-03-30/2027-02-28/1 2027-03-31/2027-04-29/2027-03-31/1"
ok "im Nachhinein" "$(php "$V"'echo $z($v("Vierteljährlich","2027-01-01",["rechnung_voraus"=>0]),"2027-07-01");')" "2027-01-01/2027-03-31/2027-04-01/1 2027-04-01/2027-06-30/2027-07-01/1"
ok "taeglich und woechentlich" "$(php "$V"'echo $z($v("Täglich","2027-03-27"),"2027-03-29")," | ",$z($v("Wöchentlich","2027-01-04"),"2027-01-11");')" "2027-03-27/2027-03-27/2027-03-27/1 2027-03-28/2027-03-28/2027-03-28/1 2027-03-29/2027-03-29/2027-03-29/1 | 2027-01-04/2027-01-10/2027-01-04/1 2027-01-11/2027-01-17/2027-01-11/1"
ok "taeglich gesammelt" "$(php "$V"'$x=$v("Täglich","2027-01-20",["rechnung_monatlich"=>1]); echo $z($x,"2027-02-27")," | ",$z($x,"2027-03-01");')" "2027-01-20/2027-01-31/2027-02-01/12 | 2027-01-20/2027-01-31/2027-02-01/12 2027-02-01/2027-02-28/2027-03-01/28"
ok "letzter Zeitraum anteilig, danach Schluss" "$(php "$V"'echo $z($v("Monatlich","2027-06-01",["ende"=>"2027-07-10"]),"2030-01-01");')" "2027-06-01/2027-06-30/2027-06-01/1 2027-07-01/2027-07-10/2027-07-01/0+10:31"
ok "endet von selbst und einmalig" "$(php "$V"'echo $z($v("Jährlich","2027-01-01",["danach"=>VERTRAG_ENDET,"mindestlaufzeit"=>12]),"2030-01-01")," | ",$z($v("Einmalig","2027-01-01"),"2027-01-01"),"|",$z($v("Einmalig","2027-01-02"),"2027-01-01");')" "2027-01-01/2027-12-31/2027-01-01/1 | 2027-01-01/2027-01-01/2027-01-01/1|"
# Betraege
ok "Steuer aus Brutto, Netto, frei" "$(php "$V"'foreach([["steuer"=>"19"],["steuer"=>"7","netto"=>1],["steuer"=>"0","steuergrund"=>"Grund"]] as $x){$b=rechnung_berechnen($v("Monatlich","2027-01-01",$x+["betrag"=>4990]),1,[10,31]);echo $b["netto"],"+",$b["steuer"],"=",$b["brutto"],$b["grund"]," ";}')" "5546+1054=6600 6600+462=7062 6600+0=6600Grund "
ok "IBAN" "$(php 'echo json_encode(array_map(iban_gueltig(...),["DE89 3704 0044 0532 0130 00","DE88370400440532013000","DE8937040044053201300","AT611904300234573201",""]));')" "[true,false,false,true,false]"
# Rechte
ok "Rechte" "$(req r /admin/rechnungen.php)$(sql "update einstellungen set wert=wert||',rechnungen' where schluessel='rechte_redakteur'")$(req r /admin/rechnungen.php)$(req m /admin/rechnungen.php)$(req m '/admin/vertrag-abrechnung.php?id=1')$(req r /admin/rechnungseinstellungen.php)$(req x /admin/rechnung.php)" "403 200 403 403 403 303 /admin/anmelden.php"
ab(){ req r "/admin/vertrag-abrechnung.php?id=$1" -d "csrf=$r&an=1&steuer=19+%25&preisart=Der+Betrag+enth%C3%A4lt+die+Umsatzsteuer&wann=Im+Voraus&steuergrund=&text=" "${@:2}"; }
ok "Abrechnung nur mit Betrag" "$(req r '/admin/vertrag-abrechnung.php?id=4')" "303 /admin/vertrag-bearbeiten.php?id=4"
ok "Daten geprueft" "$(ab 1 -d ab=2020-01-01)$(hat '31 Tage')$(ab 1 -d ab=2019-01-01)$(hat 'beginnt erst')$(ab 1 -d ab=$HEUTE -d steuer=Steuerfrei)$(hat 'Grund nennen')$(sql 'select sum(rechnung_an) from vertraege')" "200 ja200 ja200 ja0"
ok "einschalten" "$(ab 1 -d ab=$HEUTE)$(ab 2 -d ab=$HEUTE --data-urlencode 'preisart=Die Umsatzsteuer kommt dazu')$(req r '/admin/vertrag-abrechnung.php?id=3' -d "csrf=$r&an=1&ab=$HEUTE&steuer=19+%25&preisart=Der+Betrag+enth%C3%A4lt+die+Umsatzsteuer&text=")$(sql "select rechnung_an||netto from vertraege where id<4")" "303 /admin/vertrag.php?id=1#abrechnung303 /admin/vertrag.php?id=2#abrechnung303 /admin/vertrag.php?id=3#abrechnung10,11,10"
ok "ohne Angaben keine Rechnung, Uebersicht meldet es" "$(php 'rechnungen_schreiben();')$(sql 'select count(*) from rechnungen')$(req r /admin/index.php)$(hat 'Rechnung kann nicht entstehen')$(req m /admin/index.php)$(hat 'Rechnung kann nicht entstehen')" "0200 ja200 nein"
req a /admin/rechnungseinstellungen.php -d "csrf=$a&rechnung_frist=14+Tage&rechnung_praefix=RE-&rechnung_start=7" >/dev/null
# Konten und Vorlagen
KO=/admin/zahlungskonten.php; VO=/admin/rechnungsvorlagen.php
ok "Menuepunkt Zahlung, Einrichten nur fuer die Leitung" "$(req r /admin/index.php)$(hat '<span>Zahlung</span>')$(req m /admin/index.php)$(hat '<span>Zahlung</span>')$(req r $KO)$(req r $VO)$(req x $KO)$(req a $KO)$(req a $VO)$(hat 'zuerst ein Konto')" "200 ja200 nein403 403 303 /admin/anmelden.php200 200 ja"
konto(){ req a "$KO?id=$1" -d "csrf=$a&aktion=speichern&umsatzsteuer=Mit+Umsatzsteuer&telefon=040+12345&email=info@example.com&ustid=" "${@:2}"; }
K1=(-d name=Hauptkonto -d "inhaber=Malerei Nord Inh. Eva" -d "strasse=Ring 3" -d plz=20095 -d ort=Hamburg -d steuernummer=12/345/67890)
ok "Konto geprueft" "$(konto neu "${K1[@]}" -d iban=DE88370400440532013000)$(hat 'Diese IBAN stimmt nicht')$(konto neu "${K1[@]}" -d iban=DE89370400440532013000 -d steuernummer=)$(hat 'Bitte Steuernummer')$(sql 'select count(*) from konten')" "200 ja200 ja0"
ok "zwei Konten mit eigenen Angaben, Namen eindeutig" "$(konto neu "${K1[@]}" -d 'iban=DE89 3704 0044 0532 0130 00')$(konto neu -d name=Zweitkonto -d 'inhaber=Laden Sued' -d 'strasse=Allee 9' -d plz=80331 -d ort=Muenchen -d steuernummer=99/888 -d iban=DE02120300000000202051)$(konto neu "${K1[@]}" -d iban=DE02120300000000202051)$(hat 'gibt es schon')$(sql 'select ort from konten')" "303 ${KO}303 ${KO}200 jaHamburg,Muenchen"
ok "mit zwei Konten muss eins gewaehlt werden" "$(ab 1 -d ab=$HEUTE)$(ab 1 -d ab=$HEUTE -d konto=Quatsch)$(ab 1 -d ab=$HEUTE -d konto=Hauptkonto)$(ab 2 -d ab=$HEUTE -d konto=Hauptkonto --data-urlencode 'preisart=Die Umsatzsteuer kommt dazu')$(sql 'select konto from vertraege')" "200 200 303 /admin/vertrag.php?id=1#abrechnung303 /admin/vertrag.php?id=2#abrechnung1,1,,"
sql 'update vertraege set konto=1 where id=3' >/dev/null
# Schreiben
ok "schreiben, nie doppelt" "$(php 'rechnungen_schreiben(); rechnungen_schreiben();')$(sql 'select nummer||":"||summe from rechnungen')" "RE-$JAHR-0007:4990,RE-$JAHR-0008:11900"
ok "naechster Zeitraum, fehlende Anschrift gemeldet" "$(sql "select rechnung_naechste>'$HEUTE' from vertraege where id<4")$(req r /admin/rechnungen.php)$(hat 'In der Akte: Anschrift')" "1,1,0200 ja"
ok "doppelter Zeitraum gesperrt" "$(ab 1 -d ab=$HEUTE)$(hat 'schon alles berechnet')" "200 ja"
sql "update kunden set strasse='Weg 3' where id=3" >/dev/null; php 'rechnungen_schreiben();'
ok "einmalig nur einmal" "$(sql 'select count(*) from rechnungen where vertrag=3')$(sql "select rechnung_an||'-'||rechnung_naechste from vertraege where id=3")$(req r '/admin/vertrag-abrechnung.php?id=3' -d "csrf=$r&an=1&ab=$HEUTE&steuer=19+%25&preisart=Der+Betrag+enth%C3%A4lt+die+Umsatzsteuer&text=")$(hat 'schon berechnet')" "10-200 ja"
ok "PDF, nur Firmen mit E-Rechnung" "$(req r '/admin/rechnung.php?id=1&art=pdf')$(head -c 5 "$T/out")$(sql "select xml='' from rechnungen")$(req m '/admin/rechnung.php?id=1&art=pdf')" "200 %PDF-1,0,1403 "
req r '/admin/rechnung.php?id=2&art=xml' >/dev/null; cp "$T/out" "$T/re.xml"
ok "E-Rechnung wohlgeformt und richtig" "$("$D/php.exe" -r '$d=new DOMDocument; if(!$d->load($argv[1]))exit("kaputt"); $x=new DOMXPath($d); $x->registerNamespace("c","urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2"); foreach(["ID","InvoiceTypeCode","TaxExclusiveAmount","TaxInclusiveAmount","LineExtensionAmount","PriceAmount","BuyerReference"] as $f) echo $x->evaluate("string((//c:$f)[1])")," ";' "$T/re.xml")" "RE-$JAHR-0008 380 100.00 119.00 100.00 100 1002 "
# Versand
ok "Versand ohne E-Mail-Zugang bleibt offen" "$(php 'rechnungen_verschicken();')$(sql 'select count(*) from rechnungen where verschickt_am is null')" 3
php 'abfrage("UPDATE benutzer SET email_bestaetigt=1"); mail_einstellungen_speichern(["an"=>"info@example.com","server"=>"127.0.0.1","port"=>"2532","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]);'
for i in 1 2; do rm -f "$T/daten/letzter-lauf.txt"; req r /admin/index.php >/dev/null; done
ok "jede Rechnung einmal mit Anhang" "$(sql 'select count(*) from rechnungen where verschickt_am is null')$(grep -c '^RCPT TO' "$T/mails.txt")$(grep -c 'filename="Rechnung-.*pdf"' "$T/mails.txt")$(grep -c 'filename="Rechnung-.*xml"' "$T/mails.txt")" "0331"
# Ueberfaellig und Zahlungen
ok "puenktlich: keine Meldung" "$(req r /admin/index.php)$(hat 'Nicht bezahlt')" "200 nein"
sql "update rechnungen set faellig='2020-01-01' where id=1" >/dev/null
ok "ueberfaellig auf der Uebersicht, nur mit Recht" "$(req r /admin/index.php)$(hat 'Nicht bezahlt')$(hat "RE-$JAHR-0007")$(hat 'Müller &amp; &lt;Sohn&gt;')$(req m /admin/index.php)$(hat 'Nicht bezahlt')" "200 jajaja200 nein"
z(){ req r "/admin/rechnung.php?id=$1" -d "csrf=$r&aktion=$2" "${@:3}"; }
ok "Erinnerung" "$(z 1 erinnern)$(z 2 erinnern)$(sql 'select erinnert_am is not null from rechnungen')$(grep -c '^RCPT TO' "$T/mails.txt")" "303 /admin/rechnung.php?id=1303 /admin/rechnung.php?id=21,0,04"
ok "Zahlung geprueft" "$(z 1 zahlung -d "betrag=0&tag=$HEUTE&art=Bar")$(z 1 zahlung -d "betrag=5&tag=2099-01-01&art=Bar")$(z 1 zahlung -d "betrag=5&tag=$HEUTE&art=Stripe")$(sql 'select count(*) from zahlungen')" "200 200 200 0"
z 1 zahlung -d "betrag=20,00&tag=$HEUTE&art=Bar" >/dev/null
ok "Teilzahlung bleibt ueberfaellig" "$(req r '/admin/rechnung.php?id=1')$(hat '29,90 Euro')$(hat 'Überfällig')" "200 jaja"
z 1 zahlung -d "betrag=29,90&tag=$HEUTE&art=Bar" >/dev/null
ok "bezahlt" "$(req r '/admin/rechnung.php?id=1')$(hat '>Bezahlt<')$(req r /admin/index.php)$(hat 'Nicht bezahlt')" "200 ja200 nein"
sql "update rechnungen set mail_fehler='x',verschickt_am=null where id=1" >/dev/null
ok "nicht verschickt: Meldung auf der Uebersicht" "$(req r /admin/index.php)$(hat 'Eine Rechnung ging nicht per E-Mail raus')$(req m /admin/index.php)$(hat 'nicht per E-Mail raus')" "200 ja200 nein"
sql "update rechnungen set mail_fehler='',verschickt_am=1 where id=1" >/dev/null
# Storno
sql "update vertraege set betrag=3990 where id=1" >/dev/null; VOR=$(sql 'select inhalt from rechnungen where id=1' | md5sum)
ok "Storno und neu" "$(z 1 stornieren -d neu=1)$(sql 'select summe from rechnungen')$(sql 'select bis from rechnungen where id in (1,5) group by bis' | tr -cd , | wc -c)$(z 1 stornieren -d neu=1)$(sql 'select count(*) from rechnungen')" "303 /admin/rechnung.php?id=54990,11900,1000,-4990,39900303 /admin/rechnung.php?id=15"
ok "Original unveraendert, Guthaben gemeldet" "$([ "$VOR" = "$(sql 'select inhalt from rechnungen where id=1' | md5sum)" ] && echo ja)$(req r '/admin/rechnung.php?id=1')$(hat 'zu viel bezahlt')$(z 4 stornieren)$(sql 'select count(*) from rechnungen')" "ja200 ja303 /admin/rechnung.php?id=45"
# Kuendigung
kuend(){ sql "delete from kuendigungen" >/dev/null; sql "insert into kuendigungen(kunde,vertrag,text,email,ende,eingang) values(1,1,'x','max@example.com','$1',1)" >/dev/null; }
MORGEN=$(php 'echo tage_weiter(date("Y-m-d"),1);')
sql "update vertraege set rechnung_naechste='$HEUTE', rechnung_anker='$HEUTE' where id=1" >/dev/null
kuend ''; php 'rechnungen_schreiben();'
ok "Kuendigung aus wichtigem Grund haelt an" "$(sql 'select count(*) from rechnungen')$(req r '/admin/vertrag.php?id=1')$(hat 'Angehalten')" "5200 ja"
kuend "$MORGEN"; php 'rechnungen_schreiben();'
ok "offene Kuendigung: anteilig bis zum Ende, dann nichts mehr" "$(php '$r=rechnung_laden(6); echo $r["bis"]===$argv[1]?"ja":"nein", $r["inhalt"]["teil"][0], $r["summe"]<500?"ja":"nein", count(abrechnungen(vertrag_laden(1),null));' "$MORGEN")$(sql "select rechnung_an from vertraege where id=1")" "ja2ja01"
kuend "$HEUTE"
ok "zu weit berechnet wird gemeldet" "$(req r '/admin/vertrag.php?id=1')$(hat 'nur bis zum Ende berechnet')" "200 ja"
# Kundenbereich
req a /admin/kundenbereich-einstellungen.php -d "csrf=$a&kundenbereich_an=1&kundenbereich_rechnungen=1" >/dev/null
sql "insert into kundenzugaenge(kunde,email,erstellt_am) values(1,'max@example.com',1)" >/dev/null
curl -s -o /dev/null -c "$T/k" -b "$T/k" "$B/kundenbereich" -d "kundenaktion=code&email=max@example.com"; curl -s "$B/kontakt" >/dev/null
c=$("${P[@]}" -r '$t=file_get_contents($argv[1]); $t=preg_replace_callback("~^[A-Za-z0-9+/=\r\n]{20,}$~m",fn($x)=>base64_decode($x[0]),$t); preg_match_all("/lautet: (\d+)/",$t,$x); echo end($x[1]);' -- "$T/mails.txt")
req k /kundenbereich -d "kundenaktion=anmelden&code=$c" >/dev/null
ok "Kunde sieht nur eigene Rechnungen" "$(req k '/kundenbereich?teil=rechnungen')$(hat "RE-$JAHR-0007")$(hat "RE-$JAHR-0008")$(req k '/kundenbereich?rechnung=1&art=pdf')$(head -c 5 "$T/out")$(req k '/kundenbereich?rechnung=2&art=pdf' >/dev/null; head -c 5 "$T/out" | grep -c PDF)$(req x '/kundenbereich?rechnung=1&art=pdf' >/dev/null; head -c 5 "$T/out" | grep -c PDF)" "200 janein200 %PDF-00"
# Herunterladen, Auskunft, Loeschen
ok "Download fuer den Steuerberater" "$(req r "/admin/rechnungen.php?jahr=$JAHR&laden=1")$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); echo $z->count(), $z->locateName("Rechnungen.xlsx")!==false?"ja":"nein";' -- "$T/out")" "200 8ja"
ok "Auskunft" "$(req a '/admin/kunde-auskunft.php?id=1')$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); echo str_contains($z->getFromName("Auskunft.html"),"RE-")?"ja":"nein", $z->locateName("Rechnungen/Rechnung-re-".date("Y")."-0007.pdf")!==false?"ja":"nein";' -- "$T/out")" "200 jaja"
ok "Loeschen nur mit allen Rechten, Rechnungen bleiben" "$(req m '/admin/kunde.php?id=1')$(hat 'value="loeschen"')$(php 'kunde_loeschen(1);')$(sql 'select count(*) from rechnungen where kunde is null')$(req r '/admin/rechnung.php?id=1')$(hat 'Müller')" "200 nein4200 ja"
ok "nach der Frist geloescht, nur ohne Akte" "$(sql "update rechnungen set jahr=jahr-8")$(php 'alte_rechnungen_loeschen();')$(sql 'select count(*) from rechnungen')$(sql "update rechnungen set jahr=jahr-1")$(php 'alte_rechnungen_loeschen();')$(sql 'select group_concat(id) from rechnungen')$(sql 'select count(*) from zahlungen')" "62,30"
ok "Rechtstext" "$(php 'echo str_contains(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"§ 14b UStG")?"ja":"nein";')" ja
ok "Protokoll ohne Namen" "$(sql "select count(*) from protokoll where details like '%ller%' or details like '%GmbH%'")" 0
ok "Kleinunternehmer" "$(php 'abfrage("UPDATE konten SET umsatzsteuer=?",[UMSATZSTEUER_KLEIN]);')$(php '$b=rechnung_berechnen(vertrag_laden(2),1,null); echo $b["steuer"],"/",$b["brutto"],$b["grund"]===KLEINUNTERNEHMER_HINWEIS?"ja":"nein";')$(req r '/admin/vertrag-abrechnung.php?id=2')$(hat 'name="steuer"')" "0/10000ja200 nein"
# Vorlagen und zweites Konto
sql "update konten set umsatzsteuer='Mit Umsatzsteuer'" >/dev/null
vorl(){ req a "$VO?id=$1" -d "csrf=$a&aktion=speichern" "${@:2}"; }
ok "Vorlage geprueft und angelegt" "$(vorl neu -d name=Laden -d konto=Quatsch -d 'frist=30 Tage')$(vorl neu -d name=Laden -d konto=Zweitkonto -d 'frist=30 Tage' -d 'einleitung=Danke <sehr>' -d 'schluss=Bis bald')$(vorl neu -d name=Laden -d konto=Zweitkonto -d 'frist=30 Tage')$(hat 'gibt es schon')$(sql 'select konto||frist from rechnungsvorlagen')" "200 303 ${VO}200 ja230 Tage"
ok "Muster ansehen" "$(req a "$VO?id=1&ansehen=1")$(head -c 5 "$T/out")$(req r "$VO?id=1&ansehen=1")$(sql "select count(*) from rechnungen where nummer='MUSTER'")" "200 %PDF-403 0"
NV=$(sql "insert into vertraege(kunde,titel,beginn,mindestlaufzeit,danach,verlaengerung,frist,frist_einheit,betrag,rhythmus) values(2,'Mit Vorlage','2020-01-01',0,'Läuft unbefristet weiter',0,1,'Monate',5000,'Monatlich')" >/dev/null; sql 'select max(id) from vertraege')
ok "Wie in der Vorlage braucht eine Vorlage" "$(ab $NV -d ab=$HEUTE -d 'vorlage=Ohne Vorlage' -d 'konto=Wie in der Vorlage')$(hat 'bitte ein Konto')$(ab $NV -d ab=$HEUTE -d vorlage=Laden -d 'konto=Wie in der Vorlage')$(sql "select vorlage||ifnull(konto,'-') from vertraege where id=$NV")" "200 ja303 /admin/vertrag.php?id=$NV#abrechnung1-"
php 'vertrag_abrechnen((int)$argv[1]);' $NV; NR=$(sql 'select max(id) from rechnungen')
ok "Rechnung mit Angaben des zweiten Kontos, Frist und Texten" "$(sql "select konto from rechnungen where id=$NR")$(php '$r=rechnung_laden((int)$argv[1]); $i=$r["inhalt"]; echo $i["absender"]["name"],$i["absender"]["ort"],$i["absender"]["steuernummer"],substr($i["absender"]["iban"],-4),$i["schluss"],$r["faellig"]===tage_weiter(date("Y-m-d"),30)?"ja":"nein",str_contains($r["xml"],"<cbc:Note>Danke &lt;sehr&gt;\nBis bald</cbc:Note><cbc:DocumentCurrencyCode>")?"ja":"nein",simplexml_load_string($r["xml"])!==false?"ja":"nein";' $NR)" "2Laden SuedMuenchen99/8882051Bis baldjajaja"
ok "lange Texte: zweite Seite" "$(php '$i=rechnung_laden((int)$argv[1])["inhalt"]; echo substr_count(rechnung_pdf($i),"/Type /Page "),substr_count(rechnung_pdf(["einleitung"=>str_repeat("Zeile\n",30),"schluss"=>str_repeat("Zeile\n",20)]+$i),"/Type /Page ");' $NR)" 12
ok "Konto geaendert: ausgestellte Rechnung bleibt" "$(konto 2 -d name=Zweitkonto -d 'inhaber=Laden Neu' -d 'strasse=Allee 9' -d plz=80331 -d ort=Muenchen -d steuernummer=99/888 -d iban=DE02120300000000202051)$(php 'echo rechnung_laden((int)$argv[1])["inhalt"]["absender"]["name"];' $NR)$(sql "select details from protokoll where aktion='Konto für Zahlungen geändert'")" "303 ${KO}Laden SuedZweitkonto: Vollständiger Name"
ok "Filter nach Konto" "$(req r '/admin/rechnungen.php?konto=2' >/dev/null; grep -c 'class="zeile" href="/admin/rechnung.php' "$T/out")" 1
ok "benutztes Konto bleibt" "$(req a "$KO?id=2" -d "csrf=$a&aktion=loeschen")$(hat 'in einer Vorlage')$(sql 'select count(*) from konten')" "200 ja2"
ok "Vorlage loeschen: Vertrag behaelt das Konto" "$(req a "$VO?id=1" -d "csrf=$a&aktion=loeschen")$(sql "select konto||ifnull(vorlage,'-') from vertraege where id=$NV")" "303 ${VO}2-"
sql "update vertraege set konto=1 where id=$NV" >/dev/null
ok "unbenutztes Konto weg, Rechnung bleibt lesbar" "$(req a "$KO?id=2" -d "csrf=$a&aktion=loeschen")$(sql "select ifnull(konto,'-') from rechnungen where id=$NR")$(req r "/admin/rechnung.php?id=$NR")$(hat 'DE02 1203')" "303 ${KO}-200 ja"
sql "update konten set umsatzsteuer='Kleinunternehmer, ohne Umsatzsteuer'" >/dev/null
ok "Kleinunternehmer gilt je Konto" "$(php '$b=rechnung_berechnen(vertrag_laden((int)$argv[1]),1,null); echo $b["steuer"],$b["brutto"],str_contains($b["grund"],"19 UStG")?"ja":"nein";' $NV)" "05000ja"
# Stornieren und neu schreiben, in einer eigenen Datenbank
NEU='abfrage("INSERT INTO konten(name,inhaber,strasse,plz,ort,telefon,email,steuernummer,iban,umsatzsteuer) VALUES(?,?,?,?,?,?,?,?,?,?)",["A".random_int(1,1000000),"Eva","R 1","20095","Ort","040 12345","i@example.com","12/3","DE89370400440532013000",UMSATZSTEUER_NORMAL]); $k=(int)db()->lastInsertId();
abfrage("INSERT INTO kunden(status,art,vorname,nachname,email,strasse,plz,ort,erstellt_am,geaendert_am) VALUES(?,?,?,?,?,?,?,?,1,1)",["Aktiv","Privatperson","Max","M","m@example.com","W 1","10115","Berlin"]); $kd=(int)db()->lastInsertId(); $h=date("Y-m-d");
$v=function($c,$r)use($k,$kd,$h){ abfrage("INSERT INTO vertraege(kunde,titel,beginn,mindestlaufzeit,danach,verlaengerung,frist,frist_einheit,betrag,rhythmus,rechnung_an,rechnung_anker,rechnung_naechste,rechnung_voraus,konto) VALUES(?,?,?,0,?,0,1,?,?,?,1,?,?,1,?)",[$kd,"T","2020-01-01",VERTRAG_UNBEFRISTET,"Monate",$c,$r,$h,$h,$k]); return (int)db()->lastInsertId(); };
$neu=function($id,$ende)use($h){ [$r]=vertrag_abrechnen($id); abfrage("UPDATE vertraege SET ende=? WHERE id=?",[$ende,$id]); $n=rechnung_stornieren($r,true); $x=isset($n[1])?rechnung_laden($n[1]):null; $w=vertrag_laden($id); return [$x,$w,$r]; }; '
export WSMB_DATEN="$T/daten2"
ok "neu geschrieben nur bis zum Vertragsende, danach Schluss" "$(php "$NEU"'[$x,$w,$r]=$neu($v(10000,"Monatlich"),tage_weiter($h,9)); $i=$x["inhalt"]; $g=tage_dazwischen($h,monate_weiter($h,1)); echo $x["bis"]===tage_weiter($h,9)?"ja":"nein",$x["summe"]===(int)round(10000*10/$g)?"ja":"nein",$w["rechnung_naechste"]===tage_weiter($h,10)?"ja":"nein",count(abrechnungen($w,"2100-01-01")); abfrage("UPDATE vertraege SET ende=? WHERE id=?",["",$w["id"]]); echo abrechnungen(vertrag_laden($w["id"]),null)[0]["von"]===tage_weiter($h,10)?"ja":"nein";')" "jajaja0ja"
ok "Vertrag schon vorher zu Ende: keine neue" "$(php "$NEU"'[$x,$w]=$neu($v(100,"Monatlich"),tage_weiter($h,-5)); echo $x===null?"keine":"neue"; [$x]=$neu($v(100,"Monatlich"),tage_weiter($h,400)); echo $x["summe"]; [$x]=$neu($v(700,"Wöchentlich"),tage_weiter($h,2)); echo " ",$x["summe"]; [$x]=$neu($v(500,"Einmalig"),""); echo " ",$x["summe"];')" "keine100 300 500"
ok "eingestellter Anfang der Nummern gilt nur im ersten Jahr" "$(WSMB_DATEN="$T/daten3" php "$NEU"'abfrage("INSERT INTO einstellungen VALUES(?,?)",["rechnung_start","57"]); $n=fn()=>substr(rechnung_laden(vertrag_abrechnen($v(100,"Monatlich"))[0])["nummer"],-4); echo $n(),$n(); abfrage("UPDATE rechnungen SET jahr=jahr-1,nummer=nummer||?",["x"]); echo $n(),$n();')" "0057005800010002"
export WSMB_DATEN="$T/daten"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | cut -c1-300 | head; echo fertig
