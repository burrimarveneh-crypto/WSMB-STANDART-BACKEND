S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test37"; mkdir -p "$T/st"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten" WSMB_STRIPE=http://127.0.0.1:8037 WSMB_ST="$T/st"; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); $alle="kunden,vertraege,kundenbereich,rechnungen,herunterladen";
foreach([["chef","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",""],["rita","redakteur",null,$alle]] as [$n,$r,$t,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),$r,$t,$b]);
foreach(["rechte_redakteur"=>$alle,"firmenname"=>"Malerei Nord","backend_adresse"=>"https://echt.example","email"=>"info@example.com","telefon"=>"040 12345","kundenbereich_an"=>"1","kundenbereich_rechnungen"=>"1"] as $k=>$w) abfrage("INSERT OR REPLACE INTO einstellungen VALUES(?,?)",[$k,$w]);
abfrage("INSERT INTO konten(name,inhaber,strasse,plz,ort,telefon,email,steuernummer,iban,umsatzsteuer) VALUES(?,?,?,?,?,?,?,?,?,?)",["Eins","Malerei Nord Inh. Eva","Ring 3","20095","Hamburg","040 12345","info@example.com","12/345","DE89370400440532013000",UMSATZSTEUER_NORMAL]);
foreach([["Max","max"],["Eva","eva"]] as [$v,$e]) abfrage("INSERT INTO kunden(status,art,vorname,nachname,email,strasse,plz,ort,erstellt_am,geaendert_am) VALUES(?,?,?,?,?,?,?,?,1,1)",["Aktiv","Privatperson",$v,"Muster","$e@example.com","Weg 1","10115","Berlin"]);
abfrage("INSERT INTO kundenzugaenge(kunde,email,erstellt_am) VALUES(1,?,1),(2,?,1)",["max@example.com","eva@example.com"]);
$h=date("Y-m-d"); foreach([[1,"Wartung",4990],[1,"Pflege",2000],[2,"Fremd",3000]] as [$k,$t,$c]) abfrage("INSERT INTO vertraege(kunde,titel,beginn,mindestlaufzeit,danach,verlaengerung,frist,frist_einheit,betrag,rhythmus,rechnung_an,rechnung_anker,rechnung_naechste,konto) VALUES(?,?,?,0,?,0,1,?,?,?,1,?,?,1)",[$k,$t,"2020-01-01",VERTRAG_UNBEFRISTET,"Monate",$c,"Monatlich",$h,$h]);
$t=str_repeat("ab",32); file_put_contents(daten_pfad("letzter-lauf.txt"),$h); foreach([[1,1,$t],[2,2,str_repeat("cd",32)],[1,null,str_repeat("ef",32)]] as [$k,$z,$c]) abfrage("INSERT INTO kundensitzungen(token,kunde,zugang,bis) VALUES(?,?,?,?)",[hash("sha256",$c),$k,$z,time()+86400]);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8036 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" -d error_log="$T/st.log" -d display_errors=0 -S 127.0.0.1:8037 tests/stripe.php >/dev/null 2>&1 & ST=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2533 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $ST $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8036
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
php(){ local c=$1; shift; "${P[@]}" -r 'require "public/app/bootstrap.php"; '"$c" -- "$@"; }
# Stand bei Stripe ändern: $s ist der ganze Stand
st(){ "$D/php.exe" -r '$f=$argv[1]."/stand.json"; $s=json_decode(file_get_contents($f),true); '"$1"' file_put_contents($f,json_encode($s));' -- "$T/st"; }
modus(){ echo "$1" > "$T/st/modus"; }
zahl(){ grep -c "$1" "$T/st/aufrufe"; }
k(){ local c=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -H "Cookie: kundenbereich=$c" "$@" "$B/kundenbereich$p" | sed "s#$B##"; }
s(){ local c=$1 p=$2 w; shift 2; w=$(curl -s -H "Cookie: kundenbereich=$c" "$B/kundenbereich" | grep -o 'name="pruefwort" value="[^"]*"' | head -1 | cut -d'"' -f4); k $c "$p" -d "pruefwort=$w" "$@"; }
wdh(){ printf "$1%.0s" $(seq 32); }
MAX=$(wdh ab); EVA=$(wdh cd); SICHT=$(wdh ef); HEUTE=$(php 'echo date("Y-m-d");')
lauf(){ php 'echo zahlungen_lauf() ?? "gut";'; }
faellig(){ sql "update rechnungen set faellig='$HEUTE' where id in ($1)" >/dev/null; }
r=$(ein r rita)
ein a chef >/dev/null; a=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$a&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
z(){ req a /admin/zahlungen.php -d "csrf=$a&aktion=$1" "${@:2}"; }
# Verbinden
ok "nur fuer die Leitung" "$(req r /admin/zahlungen.php)$(req x /admin/zahlungen.php)$(req a /admin/zahlungen.php)" "403 303 /admin/anmelden.php200 "
ok "falsche Schluessel" "$(z verbinden -d stripe_schluessel=pk_test_gut1234567890)$(hat 'öffentliche')$(z verbinden -d stripe_schluessel=sk_live_gut1234567890)$(hat 'nur ein Testschlüssel')$(z verbinden -d stripe_schluessel=sk_test_falsch1234567)$(hat 'nicht mehr an')$(z verbinden -d stripe_schluessel=rk_test_ohnerecht1234)$(hat 'Disputes')$([ -e "$T/daten/stripe.json" ] && echo da)" "200 ja200 ja200 ja200 ja"
ok "ohne Verbindung kein Abbuchen" "$(req r '/admin/vertrag-abrechnung.php?id=1')$(hat 'Automatisch abbuchen')$(k $MAX '')$(hat 'Zahlung einrichten')$(lauf)" "200 nein200 neingut"
ok "verbinden, Schluessel nie zu sehen" "$(z verbinden -d stripe_schluessel=sk_test_gut1234567890)$(req a /admin/zahlungen.php)$(hat Testmodus)$(hat sk_test_gut)$(sql "select count(*) from protokoll where details like '%sk_test%'")" "303 /admin/zahlungen.php200 janein0"
ok "Adresse mit .. und Daten gesperrt, Zeitplan nur auf dem Server" "$(req x /app/zeitplan.php | cut -c1-3)" "$(req x /app/bootstrap.php | cut -c1-3)"
php 'abfrage("UPDATE benutzer SET email_bestaetigt=1"); mail_einstellungen_speichern(["an"=>"info@example.com","server"=>"127.0.0.1","port"=>"2533","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]);'
AB="an=1&ab=$HEUTE&steuer=19+%25&preisart=Der+Betrag+enth%C3%A4lt+die+Umsatzsteuer&wann=Im+Voraus&steuergrund=&text=&konto=Eins"
ok "Vertrag freigeben, Kunde bekommt E-Mail" "$(req r '/admin/vertrag-abrechnung.php?id=1' -d "csrf=$r&$AB&einzug=1")$(sql 'select einzug_an from vertraege')$(grep -c 'RCPT TO:<max@example.com>' "$T/mails.txt")" "303 /admin/vertrag.php?id=1#abrechnung1,0,01"
sql "update vertraege set einzug_an=1 where id=3" >/dev/null
# Einrichten
ok "Kunde sieht nur eigene Vertraege" "$(k $MAX '')$(hat '?zahlung=1')$(hat '?zahlung=2')$(s $MAX '?zahlung=3' -d kundenaktion=zahlung | cut -c1-3)$(s $MAX '?zahlung=2' -d kundenaktion=zahlung | cut -c1-3)$(s $SICHT '?zahlung=1' -d kundenaktion=zahlung | cut -c1-3)$(sql 'select count(*) from einzuege')" "200 janein4224224220"
ok "Seite erklaert, was passiert" "$(k $MAX '?zahlung=1')$(hat 'Weiter zu Stripe')$(hat '49,90 Euro')$(hat 'letzten vier Ziffern')" "200 jajaja"
ok "zu Stripe" "$(s $MAX '?zahlung=1' -d kundenaktion=zahlung)$(zahl 'mode=setup.*sepa_debit.*card')$(sql 'select kunde||nummer from stripe_kunden')" "303 http://127.0.0.1:1/einrichten/cs_211cus_1"
ok "Rueckkehr ohne Abschluss richtet nichts ein" "$(k $MAX '?zahlung=1&sitzung=cs_2')$(sql "select mittel='' from einzuege")" "303 /kundenbereich?gesendet=zahlung-offen#kundenbereich1"
fertig(){ st '$s["checkout/sessions"]["'$1'"]["status"]="complete"; $s["checkout/sessions"]["'$1'"]["setup_intent"]=["status"=>"succeeded","payment_method"=>["id"=>"'$2'","type"=>"sepa_debit","sepa_debit"=>["last4"=>"3000"]]];'; }
fertig cs_2 pm_eins
ok "fremde Rueckkehr wirkt nicht" "$(k $EVA '?zahlung=1&sitzung=cs_2' | cut -c1-3)$(sql "select mittel='' from einzuege")" "2001"
ok "eingerichtet" "$(k $MAX '?zahlung=1&sitzung=irgendwas')$(sql "select mittel||anzeige||sitzung from einzuege")$(k $MAX '')$(hat 'Endziffern 3000')" "303 /kundenbereich?gesendet=zahlung#kundenbereichpm_eins3000200 ja"
s $EVA '?zahlung=3' -d kundenaktion=zahlung >/dev/null; fertig cs_4 pm_zwei
ok "Browser zu frueh geschlossen: der Abgleich holt es nach" "$(lauf)$(sql "select mittel from einzuege where vertrag=3")" "gutpm_zwei"
# Rechnung und Abbuchung
php 'rechnungen_schreiben();'
ok "Rechnung kuendigt die Abbuchung an" "$(sql 'select einzug from rechnungen')$(php '$r=rechnung_laden(1); echo $r["faellig"]===tage_weiter(date("Y-m-d"),3)?"ja":"nein", $r["inhalt"]["einzug"], strlen(rechnung_pdf($r["inhalt"]))>1000?"ja":"nein"; $f=["empfaenger"=>["firma"=>true]+$r["inhalt"]["empfaenger"]]+$r["inhalt"]; $x=rechnung_xml($f); echo str_contains($x,">68<")&&!str_contains($x,"PayeeFinancial")&&simplexml_load_string($x)!==false?"ja":"nein";')" "1,0,1jaSEPA-Lastschrift mit den Endziffern 3000jaja"
ok "nicht vor dem Tag" "$(lauf)$(zahl 'POST payment_intents')" "gut0"
faellig 1
ok "am Tag, nur einmal" "$(lauf)$(lauf)$(zahl 'POST payment_intents')$(sql 'select status||betrag||test from abbuchungen')$(zahl 'amount=4990.*pm_eins.*sepa_debit.*off_session=true.*confirm=true')" "gutgut1laeuft499011"
ok "laeuft: keine Meldung, kein Storno, kein zweiter Auftrag" "$(sql "update rechnungen set faellig='2020-01-01' where id=1")$(req r /admin/index.php)$(hat 'Nicht bezahlt')$(req r '/admin/rechnung.php?id=1')$(hat 'Wird abgebucht')$(req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=abbuchen" | cut -c1-3)$(req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=stornieren" | cut -c1-3)$(zahl 'POST payment_intents')$(sql 'select count(*) from rechnungen')" "200 nein200 ja30330313"
PI=$(sql 'select stripe_id from abbuchungen where id=1')
st '$s["payment_intents"]["'$PI'"]["status"]="succeeded"; $s["payment_intents"]["'$PI'"]["amount_received"]=4990;'
ok "bezahlt" "$(lauf)$(lauf)$(sql 'select betrag||art from zahlungen')$(req r '/admin/rechnung.php?id=1')$(hat '>Bezahlt<')$(hat 'zurückzahlen')" "gutgut4990Abbuchung (Test)200 jaja"
# Rueckzahlung
e(){ req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=erstatten&abbuchung=1" "$@" | cut -c1-3; }
ok "Rueckzahlung geprueft" "$(e -d erstattung=10)$(e -d 'erstattung=50,00&sicher=1')$(e -d 'erstattung=-5&sicher=1')$(zahl 'POST refunds')" "3033033030"
ok "Rueckzahlung einmal, Abgleich verdoppelt nicht" "$(e -d 'erstattung=10,00&sicher=1')$(lauf)$(sql 'select sum(betrag) from zahlungen')$(e -d 'erstattung=40,00&sicher=1')$(zahl 'POST refunds')" "303gut39903031"
st '$s["refunds"][array_key_first($s["refunds"])]["status"]="failed";'
ok "Teil einer Lastschrift zurueck: nur der Rest geht noch" "$(sql 'select substr(stripe_id,1,4) from zahlungen where betrag<0')$(php 'echo erstattbar(abfrage("SELECT * FROM abbuchungen WHERE id=1")->fetch());')$(req r '/admin/rechnung.php?id=1')$(hat 'Höchstens 39,90')" "pyr_3990200 ja"
ok "gescheiterte Rueckzahlung zaehlt nicht" "$(lauf)$(sql 'select sum(betrag) from zahlungen')" "gut4990"
# Storniert, aber schon bezahlt: Die neue wird erst abgebucht, wenn das alte Geld zurueck ist
cp "$WSMB_DATEN/website.sqlite" "$T/vorher.sqlite"; cp "$T/st/stand.json" "$T/st/stand.weg"; V=$(zahl 'POST payment_intents')
req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=stornieren&neu=1" >/dev/null; NR=$(sql 'select max(id) from rechnungen'); req r "/admin/rechnung.php?id=$NR" >/dev/null
ok "neu geschrieben: Hinweis auf das alte Geld" "$(hat 'liegen noch 49,90 Euro des Kunden')$(faellig $NR; lauf)$(($(zahl 'POST payment_intents')-V))$(req r "/admin/rechnung.php?id=$NR" -d "csrf=$r&aktion=abbuchen" | cut -c1-3)$(($(zahl 'POST payment_intents')-V))" "jagut03030"
e -d 'erstattung=49,90&sicher=1' >/dev/null; ok "zurueckgezahlt: jetzt wird abgebucht" "$(lauf)$(($(zahl 'POST payment_intents')-V))$(lauf)$(($(zahl 'POST payment_intents')-V))" "gut1gut1"
cp "$T/vorher.sqlite" "$WSMB_DATEN/website.sqlite"; rm -f "$WSMB_DATEN"/website.sqlite-*; mv "$T/st/stand.weg" "$T/st/stand.json"; sed -i '/POST payment_intents/{x;s/^/x/;/^x\{'$((V+1))',\}$/{x;d};x}' "$T/st/aufrufe"
# Von der Bank zurueckgeholt
N=$(grep -c 'RCPT TO:<max@example.com>' "$T/mails.txt")
st '$s["disputes"]["dp_1"]=["id"=>"dp_1","created"=>time(),"payment_intent"=>"'$PI'","amount"=>4990,"status"=>"warning_needs_response","reason"=>"debit_not_authorized"];'
ok "Nachfrage der Bank aendert nichts" "$(lauf)$(sql 'select sum(betrag) from zahlungen')" "gut4990"
st '$s["disputes"]["dp_1"]["status"]="lost";'
ok "Ruecklastschrift: Meldung mit Name, Betrag und Grund" "$(z abgleichen | cut -c1-3)$(lauf)$(sql 'select sum(betrag) from zahlungen')$(req r /admin/index.php)$(hat 'Nicht bezahlt')$(hat 'Max Muster, 49,90 Euro')$(hat 'Bank hat der Abbuchung widersprochen')" "303gut0200 jajaja"
ok "Kunde bekommt Bescheid und die Bankverbindung" "$(php '$t=file_get_contents($argv[1]); $t=preg_replace_callback("~^[A-Za-z0-9+/=\r\n]{20,}$~m",fn($x)=>base64_decode($x[0]),$t); echo substr_count($t,"DE89 3704 0044 0532 0130 00");' "$T/mails.txt")$(k $MAX '')$(hat 'nicht geklappt')$(k $MAX '?teil=rechnungen')$(hat 'DE89 3704')" "1200 ja200 ja"
sql "update vertraege set rechnung_naechste='$HEUTE' where id=1" >/dev/null; php 'rechnungen_schreiben();'
ok "gestoppt: neue Rechnung zum Ueberweisen" "$(sql 'select einzug from rechnungen where id=4')$(lauf)$(zahl 'POST payment_intents')" "0gut1"
modus abgelehnt
ok "noch einmal, wieder abgelehnt" "$(req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=abbuchen" | cut -c1-3)$(req r '/admin/rechnung.php?id=1')$(hat 'nicht gedeckt')$(sql "select gestoppt from einzuege where vertrag=1")" "303200 jaDas Konto war nicht gedeckt."
modus sofort
ok "noch einmal, sofort bezahlt" "$(req r '/admin/rechnung.php?id=1' -d "csrf=$r&aktion=abbuchen" | cut -c1-3)$(req r '/admin/rechnung.php?id=1')$(hat '>Bezahlt<')$(sql "select gestoppt='' from einzuege where vertrag=1")$(req r /admin/index.php)$(hat 'Nicht bezahlt')" "303200 ja1200 nein"
# Abbruch mitten im Auftrag
modus verschluckt; faellig 3; V=$(zahl 'POST payment_intents')
ok "Stoerung mitten im Auftrag: bleibt vorgemerkt" "$(lauf)$(sql 'select status from abbuchungen where rechnung=3')$(lauf)$(($(zahl 'POST payment_intents')-V))" "gutgeplantgut1"
modus ''; sql "update abbuchungen set zeit=zeit-1000 where rechnung=3" >/dev/null
ok "danach gefunden statt doppelt beauftragt" "$(lauf)$(sql 'select status from abbuchungen where rechnung=3')$(($(zahl 'POST payment_intents')-V))" "gutlaeuft1"
sql "delete from abbuchungen where rechnung=3" >/dev/null
ok "auch nach dem Zurueckspielen einer Sicherung" "$(lauf)$(sql 'select status from abbuchungen where rechnung=3')$(($(zahl 'POST payment_intents')-V))" "gutlaeuft1"
modus stoerung
ok "Stripe gestoert: Hinweis auf der Uebersicht" "$(lauf)$(req r /admin/index.php)$(hat 'klappt gerade nicht')" "Stripe hat gerade nicht richtig geantwortet.200 ja"
modus ''; lauf >/dev/null
# Kuendigung
kuend(){ sql "delete from kuendigungen" >/dev/null; sql "insert into kuendigungen(kunde,vertrag,text,email,ende,eingang) values(1,1,'x','max@example.com','$1',1)" >/dev/null; }
sql "update vertraege set rechnung_naechste='$HEUTE' where id=1" >/dev/null; php 'rechnungen_schreiben();'; faellig 5; V=$(zahl 'POST payment_intents')
kuend "$HEUTE"
ok "Kuendigung: ueber das Ende hinaus wird nicht abgebucht" "$(lauf)$(($(zahl 'POST payment_intents')-V))$(req r '/admin/rechnung.php?id=5')$(hat 'Der Vertrag endet am')" "gut0200 ja"
kuend ''
ok "Kuendigung aus wichtigem Grund haelt an" "$(lauf)$(($(zahl 'POST payment_intents')-V))" "gut0"
GESTERN=$(php 'echo tage_weiter(date("Y-m-d"),-1);'); kuend "$GESTERN"
ok "Vertrag zu Ende, noch offen: Zahlungsart bleibt" "$(lauf)$(sql 'select count(*) from einzuege where vertrag=1')$(k $MAX '?zahlung=1')$(hat 'Weiter zu Stripe')" "gut1200 nein"
sql "delete from rechnungen where id in (4,5)" >/dev/null
ok "zu Ende und alles bezahlt: Zahlungsart wird geloescht" "$(lauf)$(sql 'select count(*) from einzuege where vertrag=1')$(zahl 'payment_methods/pm_eins/detach')" "gut01"
# Kunde beendet selbst, Auskunft, Loeschen
ok "Kunde beendet die Abbuchung" "$(s $EVA '?zahlung=3' -d kundenaktion=zahlung-ende | cut -c1-3)$(s $EVA '?zahlung=3' -d 'kundenaktion=zahlung-ende&sicher=1')$(sql 'select count(*) from einzuege')$(sql 'select ende from vertraege where id=3')" "422303 /kundenbereich?gesendet=zahlung-ende#kundenbereich0"
ok "Rechtstext nennt Stripe" "$(php 'echo substr_count(json_encode(datenschutz_deutschland()),"Dublin");')" 1
ok "Akte loeschen loescht auch bei Stripe" "$(php 'kunde_loeschen(1);')$(zahl 'DELETE customers/cus_1')$(sql 'select count(*) from rechnungen where kunde is null')" "12"
# Wechsel und Trennen
ok "neuer Schluessel desselben Kontos" "$(z verbinden -d stripe_schluessel=sk_test_gut_neu1234567)$(sql 'select count(*) from stripe_kunden')" "303 /admin/zahlungen.php1"
sql "insert into einzuege(vertrag,mittel,art,anzeige,konto) values(3,'pm_x','card','1',1)" >/dev/null
ok "anderes Konto: neu einrichten, Testzahlungen zaehlen nicht mehr" "$(z verbinden -d stripe_schluessel=sk_test_anderes1234567)$(sql 'select count(*) from einzuege')$(sql 'select count(*) from stripe_kunden')$(sql 'select count(*) from zahlungen')$(sql 'select count(*) from abbuchungen')$(sql 'select sum(einzug) from rechnungen')" "303 /admin/zahlungen.php00000"
sql "insert into abbuchungen(rechnung,betrag,status,schluessel,test,zeit) values(1,1,'laeuft','x',0,1)" >/dev/null
ok "trennen erst, wenn nichts mehr laeuft" "$(z trennen)$(z trennen -d sicher=1)$(hat 'laufen noch')$(sql 'delete from abbuchungen')$(z trennen -d sicher=1)$([ -e "$T/daten/stripe.json" ] && echo da)" "200 200 ja303 /admin/zahlungen.php"
# Zwei Konten mit eigener Verbindung
sql "insert into konten(name,inhaber,strasse,plz,ort,steuernummer,iban,umsatzsteuer) values('Zwei','Laden','A 1','80331','Ort','9','DE02120300000000202051','Mit Umsatzsteuer')" >/dev/null
z2(){ req a "/admin/zahlungen.php?konto=$1" -d "csrf=$a&aktion=verbinden&stripe_schluessel=$2"; }
ok "Anleitung mit Links" "$(req a '/admin/zahlungen.php?konto=2')$(hat 'https://dashboard.stripe.com/register')$(hat 'DE02 1203')$(req a /admin/zahlungen.php)$(hat '?konto=2')" "200 jaja200 ja"
ok "nur ein Konto verbunden" "$(z2 1 sk_test_gut_eins123456)$(php 'echo (int)stripe_verbunden(1),(int)stripe_verbunden(2),(int)stripe_verbunden(null),(int)stripe_benutzt();')$(req r '/admin/vertrag-abrechnung.php?id=3' -d "csrf=$r&${AB/Eins/Zwei}&einzug=1" | cut -c1-3)$(hat 'noch nicht eingerichtet')" "303 /admin/zahlungen.php?konto=11001200ja"
z2 2 sk_test_gut_zwei123456 >/dev/null
s $EVA '?zahlung=3' -d kundenaktion=zahlung >/dev/null; CS=$(sql 'select sitzung from einzuege where vertrag=3'); fertig $CS pm_drei; lauf >/dev/null
AB3="an=1&ab=$(sql 'select rechnung_naechste from vertraege where id=3')&${AB#*&*&}&einzug=1"
ok "eingerichtet fuer Konto 1" "$(sql 'select konto||mittel from einzuege')$(sql 'select kunde||konto from stripe_kunden')" "1pm_drei21"
ok "Konto gewechselt: Kunde muss neu einrichten" "$(req r '/admin/vertrag-abrechnung.php?id=3' -d "csrf=$r&${AB3/Eins/Zwei}")$(sql 'select count(*) from einzuege')$(zahl 'payment_methods/pm_drei/detach')$(req r '/admin/vertrag.php?id=3')$(hat 'noch einmal einrichten')" "303 /admin/vertrag.php?id=3#abrechnung01200 ja"
s $EVA '?zahlung=3' -d kundenaktion=zahlung >/dev/null; CS=$(sql 'select sitzung from einzuege where vertrag=3'); fertig $CS pm_vier; lauf >/dev/null
sql "update vertraege set rechnung_naechste='$HEUTE' where id=3" >/dev/null; php 'vertrag_abrechnen(3);'; NR=$(sql 'select max(id) from rechnungen'); faellig $NR
ok "abgebucht ueber das zweite Konto" "$(lauf)$(sql "select konto||einzug||(select status from abbuchungen where rechnung=rechnungen.id) from rechnungen where id=$NR")$(zahl 'payment_method=pm_vier')$(sql 'select konto from stripe_kunden')" "gut21laeuft11,2"
sql "insert into abbuchungen(rechnung,betrag,status,schluessel,stripe_id,test,zeit) values(1,1,'laeuft','y','pi_y',1,1)" >/dev/null
php 'stripe_schluessel_speichern(1,"sk_test_kaputt1234567");'; PI=$(sql "select stripe_id from abbuchungen where rechnung=$NR"); st '$s["payment_intents"]["'$PI'"]["status"]="succeeded"; $s["payment_intents"]["'$PI'"]["amount_received"]=3000;'
ok "Problem bei einem Konto haelt das andere nicht auf" "$(lauf | cut -c1-6)$(sql "select sum(betrag) from zahlungen where rechnung=$NR")" "Eins: 3000"
ok "Trennen eines Kontos laesst das andere" "$(req a '/admin/zahlungen.php?konto=1' -d "csrf=$a&aktion=trennen&sicher=1")$(php 'echo (int)stripe_verbunden(1),(int)stripe_verbunden(2);')$(sql 'select count(*) from einzuege')" "303 /admin/zahlungen.php?konto=1011"
ok "Zeitplan laeuft" "$("${P[@]}" public/app/zeitplan.php; echo $?)" 0
ok "Schluessel nirgends vermerkt" "$(grep -l 'sk_test\|rk_test\|sk_live' "$T/php.log" "$T/daten/fehler.log" 2>/dev/null | wc -l)" 0
echo "--- PHP-Fehler:"; cat "$T/st.log" 2>/dev/null | head -5; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v 'MailFehler\|StripeFehler' | cut -c1-300 | head; echo fertig
