S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test33"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); $alle="anfragen,kunden,vertraege,medien,hochladen,herunterladen";
foreach([["chef","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",""],["rita","redakteur",null,$alle],["kurt","redakteur",null,"kunden,medien,hochladen"],["vera","redakteur",null,"vertraege,medien,herunterladen"]] as [$n,$r,$t,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),$r,$t,$b]);
abfrage("INSERT INTO einstellungen VALUES(?,?),(?,?),(?,?)",["rechte_redakteur","anfragen,medien,hochladen,herunterladen","firmenname","Schule","backend_adresse","https://echt.example"]);
$a=fn($n,$w,$t)=>["name"=>$n,"wert"=>$w,"typ"=>$t];
foreach([[$a("Vor- und Nachname","Max Peter Muster","text"),$a("E-Mail","Max@example.com","email"),$a("Nachricht","Bitte <b>Angebot</b>","mehrzeilig")],[$a("Firma","Alt GmbH","text"),$a("E-Mail","info@alt.example","email")]] as $i=>$f) abfrage("INSERT INTO anfragen(formular,seite,inhalt,stempel,zeit) VALUES(?,?,?,?,?)",["Kontakt","kontakt",json_encode($f),"s$i",time()-60]);
$f=$argv[1]; file_put_contents("$f/plan.pdf","%PDF-1.4\n".str_repeat("a",3000)); file_put_contents("$f/x.php","<?php");
file_put_contents("$f/liste.csv",mb_convert_encoding("Firma;Name;E-Mail;Telefon;PLZ;Ort;Alte Nr.\r\nMüller AG;Eva Groß;eva@mueller.example;030 1234567;10115;Köln;77\r\n;Jörg Klein;joerg@klein.example;quatsch;;;78\r\nDoppelt GmbH;;max@example.com;;;;79\r\n;;ohne@name.example;;;;80\r\n\r\n","Windows-1252","UTF-8"));' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8032 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8032
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
php(){ "${P[@]}" -r '$_SERVER["HTTP_HOST"]="falsch.example"; require "public/app/bootstrap.php"; '"$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
r=$(ein r rita); k=$(ein k kurt); v=$(ein v vera)
ein a chef >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
menue(){ req $1 /admin/ >/dev/null; sed -n '/aria-label="Website"/,/<\/nav>/p' "$T/out" | grep -o '<span>[^<]*' | sed 's/<span>//' | tr '\n' ' '; }
K='kunden.php kunde.php?id=1 kunde-bearbeiten.php ansprechpartner.php?kunde=1 kundennotiz.php?id=1 kunden-tabelle.php kunde-auskunft.php?id=1 kundendatei.php?kunde=1&datei=x kunden-einlesen.php'
V='vertraege.php vertrag.php?id=1 vertrag-bearbeiten.php?kunde=1 vertragsvorlagen.php kundendatei.php?vertrag=1'
alle(){ local j=$1 u; shift; for u in "$@"; do req $j "/admin/$u"; done | tr -d ' \r\n'; }
# Rechte
ok "ohne Anmeldung" "$(alle x $K $V kundenbezeichnung.php vertragserinnerung.php | sed 's#303/admin/anmelden.php##g')" ""
ok "anfangs nur fuer Administratoren" "$(alle r $K $V | sed 's/403//g')$(menue r)$(menue a)" "Übersicht Anfragen Uploads Übersicht Anfragen Kunden Zahlung Termine Seiten Inhalte Analysen Firmendaten Rechtliches Uploads Design SEO "
sql "update einstellungen set wert='anfragen,kunden,vertraege,medien,hochladen,herunterladen' where schluessel='rechte_redakteur'" >/dev/null
ok "Vertraege wirken nur zusammen mit Kunden" "$(alle v $K $V | sed 's/403//g')$(menue v)" "Übersicht Uploads "
ok "Kunden ohne Vertraege" "$(alle k $V | sed 's/403//g')$(menue k)$(req k /admin/kunden.php)$(hat vertraege.php)" "Übersicht Kunden Uploads 200 nein"
ok "Einstellungen nur fuer die Leitung" "$(req r /admin/kundenbezeichnung.php)$(req r /admin/vertragserinnerung.php)$(req a /admin/kundenbezeichnung.php)$(req a /admin/vertragserinnerung.php)" "403 403 200 200 "
ok "Datenschutz ohne Kunden unveraendert" "$(php 'echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"Verwaltung unserer Kontakte");')" 0
# Anlegen
KB=/admin/kunde-bearbeiten.php
ok "leere Liste, Pflichtfelder" "$(req r /admin/kunden.php)$(hat 'Noch nichts eingetragen')$(req r $KB -d "csrf=$r&art=Firma&status=Aktiv")$(hat 'Bitte ausfüllen')$(req r $KB -d "csrf=$r&art=Quatsch&status=Aktiv&firma=x")$(hat 'Bitte etwas auswählen')$(sql 'select count(*) from kunden')" "200 ja200 ja200 ja0"
ok "Firma anlegen" "$(req r $KB -d "csrf=$r&art=Firma&status=Aktiv&email=info@alt.example&plz=10115&ort=Berlin&telefon=030+123-456" --data-urlencode 'firma=Alt <GmbH>')$(req r '/admin/kunde.php?id=1')$(hat '<h1>Alt &lt;GmbH&gt;</h1>')$(hat 'Nr. 1001')$(hat '10115 Berlin')$(hat 'tel:030123456')" "303 /admin/kunde.php?id=1200 jajajaja"
ok "Datenschutz mit Kunden" "$(php 'echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"Verwaltung unserer Kontakte");')" 2
ok "ohne CSRF" "$(req r $KB -d 'art=Firma&status=Aktiv&firma=x')$(req r '/admin/kunde.php?id=1' -d 'aktion=loeschen&sicher=1')$(sql 'select count(*) from kunden')" "403 403 1"
# Aus einer Anfrage
ok "Anfrage bietet Anlegen an" "$(req r '/admin/anfrage.php?id=1')$(hat 'kunde-bearbeiten.php?anfrage=1')$(req r "$KB?anfrage=1")$(hat 'value="Max Peter"')$(hat 'value="Muster"')$(hat 'value="Max@example.com"')$(hat '<option selected>Interessent')$(hat '<option selected>Privatperson')" "200 ja200 jajajajaja"
ok "ohne Recht auf Anfragen keine Vorbelegung" "$(req k "$KB?anfrage=1")$(hat Muster)$(req k '/admin/kunde.php?id=1' -d "csrf=$k&aktion=anfrage&anfrage=1")$(sql 'select count(*) from kundennotizen')" "200 nein303 /admin/kunde.php?id=1#notizen0"
ok "anlegen mit Nachricht" "$(req r "$KB?anfrage=1" -d "csrf=$r&art=Privatperson&status=Interessent&vorname=Max&nachname=Muster&email=max@example.com&mit_nachricht=1")$(req r '/admin/kunde.php?id=2')$(hat 'Nachricht: Bitte &lt;b&gt;Angebot')$(hat 'Rita, ')$(sql 'select anfrage from kundennotizen')" "303 /admin/kunde.php?id=2200 jaja1"
ok "vorhandene E-Mail wird erkannt" "$(req r '/admin/anfrage.php?id=2')$(hat 'Nr. 1001')$(hat 'In die Akte übernehmen')$(hat 'anfrage=2"')$(req r '/admin/anfrage.php?id=1')$(hat 'Steht in der Akte')" "200 jajanein200 ja"
req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=anfrage&anfrage=2" >/dev/null; req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=anfrage&anfrage=2" >/dev/null; ok "nie doppelt uebernommen" "$(sql 'select count(*) from kundennotizen where kunde=1')" 1
# Ansprechpartner und Suche
ok "Ansprechpartner" "$(req r '/admin/ansprechpartner.php?kunde=1' -d "csrf=$r&aktion=speichern&name=Ulla+Umbau&funktion=Einkauf&email=ulla@alt.example&telefon=0171/55")$(hat 'Bitte eine gültige Telefon')$(req r '/admin/ansprechpartner.php?kunde=1' -d "csrf=$r&aktion=speichern&name=Ulla+Umbau&email=ulla@alt.example&telefon=0171/5566")$(req r '/admin/ansprechpartner.php?kunde=2&id=1')$(req r '/admin/kunde.php?id=1')$(hat 'Ulla Umbau')" "303 /admin/kunde.php?id=1#ansprechpartnernein303 /admin/kunde.php?id=1#ansprechpartner303 /admin/kunde.php?id=2#ansprechpartner200 ja"
su(){ req r "/admin/kunden.php?$1" >/dev/null; grep -o 'Nr. 1[0-9]*' "$T/out" | tr -d 'Nr. \n'; }
ok "Suche" "$(su suche=berlin)-$(su suche=ulla+alt)-$(su suche=030123456)-$(su suche=1002)-$(su suche=MUSTER+max)-$(su suche=gibtesnicht)-$(su status=Interessent)-$(su 'suche[]=x')" "1001-1001-1001-1002-1002--1002-10011002"
# Notizen
N(){ req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=$1&notiz=$2"; }
ok "Notizen" "$(N notiz '')$(hat 'Bitte ausfüllen')$(N notiz Erste)$(N notiz Zweite)$(N anheften "$(sql "select id from kundennotizen where text='Erste'")")$(req r '/admin/kunde.php?id=1')$(grep -o 'Erste\|Zweite' "$T/out" | tr -d '\n')" "200 ja303 /admin/kunde.php?id=1#notizen303 /admin/kunde.php?id=1#notizen303 /admin/kunde.php?id=1#notizen200 ErsteZweite"
NI=$(sql "select id from kundennotizen where text='Zweite'"); ok "Notiz aendern und loeschen" "$(req r "/admin/kundennotiz.php?id=$NI" -d "csrf=$r&aktion=speichern&text=Neu")$(sql "select text||(geaendert_am>0) from kundennotizen where id=$NI")$(req r "/admin/kundennotiz.php?id=$NI" -d "csrf=$r&aktion=loeschen")$(sql "select count(*) from kundennotizen where id=$NI")" "303 /admin/kunde.php?id=1#notizenNeu1303 /admin/kunde.php?id=1#notizen0"
# Dateien
da(){ curl -s -o "$T/out" -w '%{http_code}' -b "$T/$1" -F "csrf=$2" -F aktion=datei -F "datei=@$T/$3" "$B/admin/kunde.php?id=1"; }
ok "Datei hochladen, Verbotenes nicht" "$(da r $r x.php)$(hat 'nicht erlaubt')$(da r $r plan.pdf)$(sql "select count(*) from dateien where bezug like 'kunde/1/%'")" "200ja3031"
DK=$(sql "select replace(bezug,'kunde/1/','') from dateien"); ok "Datei nur mit Recht" "$(curl -s -b "$T/r" "$B/admin/kundendatei.php?kunde=1&datei=$DK" | cmp - "$T/plan.pdf" && echo gleich)$(req r "/admin/kundendatei.php?kunde=2&datei=$DK")$(req k "/admin/kundendatei.php?kunde=1&datei=$DK")$(req v "/admin/kundendatei.php?kunde=1&datei=$DK")$(req x "/admin/kundendatei.php?kunde=1&datei=$DK")$(req x "/dateien/1/$DK")" "gleich303 /admin/kunden.php403 403 303 /admin/anmelden.php404 "
M='/admin/medien.php?ansicht=dateien'; ok "Uploads zeigt sie nur mit Recht auf Kunden" "$(req r "$M")$(hat plan.pdf)$(hat 'Kunden: Alt &lt;GmbH&gt;')$(req k "$M")$(hat plan.pdf)$(hat kundendatei.php)$(req v "$M")$(hat plan.pdf)$(hat 'stehen hier nicht')" "200 jaja200 janein200 neinja"
# Vertraege
VB='/admin/vertrag-bearbeiten.php'; heute=$(date +%F); vt(){ local w=$1; shift; req r "$VB?$w" -d "csrf=$r" "$@"; }
ok "Vertrag: Pflichtangaben" "$(vt kunde=1 -d "titel=&beginn=2026-13-01&danach=")$(grep -c 'class="feldfehler"' "$T/out")$(vt kunde=1 -d "titel=x&beginn=2026-01-01&danach=Endet+von+selbst")$(hat 'kein Ende berechnen')$(vt kunde=1 -d "titel=x&beginn=2026-01-01&mindestlaufzeit=12&frist=3&danach=Verl%C3%A4ngert+sich+um+eine+feste+Zeit&betrag=49.9")$(grep -c 'class="feldfehler"' "$T/out")$(sql 'select count(*) from vertraege')" "200 3200 ja200 30"
R='mindestlaufzeit=12&verlaengerung=12&frist=3&frist_einheit=Monate&danach=Verl%C3%A4ngert+sich+um+eine+feste+Zeit'
ok "Vertrag anlegen" "$(vt kunde=1 -d "titel=Wartung&beginn=2020-01-01&betrag=1.249,90&rhythmus=J%C3%A4hrlich&$R")$(sql 'select betrag from vertraege')$(req r '/admin/vertrag.php?id=1')$(hat '1.249,90 Euro jährlich')$(hat '3 Monate')$(hat 'Regeln prüfen')$(req r "$VB?id=1")$(hat 'value="1.249,90"')" "303 /admin/vertrag.php?id=1124990200 jajanein200 ja"
ok "Hinweis bei Privatpersonen" "$(vt kunde=2 -d "titel=Kurs&beginn=$heute&$R")$(req r '/admin/vertrag.php?id=2')$(hat 'Regeln prüfen')$(hat 'mehr als 1 Monat')$(hat 'mehr als 2 Jahren')" "303 /admin/vertrag.php?id=2200 jajanein"
fr(){ "$D/php.exe" -d date.timezone=Europe/Berlin -r 'require "public/app/vertraege.php"; [,$b,$m,$d,$v,$f,$e,$me,$t]=$argv; $x=vertrag_fristen(["beginn"=>$b,"mindestlaufzeit"=>(int)$m,"danach"=>["e"=>VERTRAG_ENDET,"v"=>VERTRAG_VERLAENGERT,"u"=>VERTRAG_UNBEFRISTET][$d],"verlaengerung"=>(int)$v,"frist"=>(int)$f,"frist_einheit"=>$e,"zum_monatsende"=>(int)$me,"ende"=>""],$t); echo $x["ende"]."/".($x["bis"]??"-");' -- "$@"; }
ok "Frist: letzter Tag zaehlt noch" "$(fr 2026-01-01 12 v 12 3 Monate 0 2026-09-30) $(fr 2026-01-01 12 v 12 3 Monate 0 2026-10-01)" "2026-12-31/2026-09-30 2027-12-31/2027-09-30"
ok "Frist: kurze Monate" "$(fr 2025-07-01 12 v 12 3 Monate 0 2026-03-31) $(fr 2026-01-31 1 e 0 0 Monate 0 2026-02-01) $(fr 2020-01-31 1 v 1 0 Monate 0 2026-12-29) $(fr 2024-02-29 12 v 12 1 Monate 0 2025-03-01)" "2026-06-30/2026-03-31 2026-02-28/- 2026-12-30/2026-12-30 2026-02-28/2026-01-31"
ok "Frist: unbefristet" "$(fr 2025-03-01 12 u 0 1 Monate 0 2026-01-31) $(fr 2025-03-01 12 u 0 1 Monate 0 2026-02-01) $(fr 2025-03-01 12 u 0 1 Monate 1 2026-12-31) $(fr 2025-03-01 0 u 0 14 Tage 0 2026-12-29) $(fr 2025-01-01 1 v 1 4 Wochen 0 2026-12-29)" "2026-02-28/2026-01-31 2026-03-01/- 2027-01-31/2026-12-31 2027-01-12/- 2027-01-31/2027-01-03"
KV='/admin/vertrag.php?id=2'; ok "Kuendigung: Vorschlag und Speichern" "$(req r "$KV" -d "csrf=$r&aktion=vorschlag&eingang=2099-01-01")$(sql 'select ende from vertraege where id=2')$(req r "$KV" -d "csrf=$r&aktion=kuendigen&eingang=$heute&von=Kunde&ende=2001-01-01")$(hat 'vor dem Beginn')$(req r "$KV" -d "csrf=$r&aktion=kuendigen&eingang=$heute&von=Kunde&ende=2098-12-31")$(req r "$KV")$(hat 'Gekündigt</span>')$(hat 31.12.2098)$(req r "$KV" -d "csrf=$r&aktion=zuruecknehmen")$(sql 'select ende||gekuendigt_von from vertraege where id=2')" "200 200 ja303 ${KV}200 jaja303 $KV"
vl(){ req r "/admin/vertragsvorlagen.php?id=$1" -d "csrf=$r&aktion=$2&$3"; }
ok "Vorlage" "$(vl neu speichern "name=")$(vl neu speichern "name=Standard+12&betrag=20&$R")$(req r "$VB?kunde=2&vorlage=1")$(hat 'value="Standard 12"')$(hat 'value="20"')$(vl 1 speichern "name=Anders&danach=L%C3%A4uft+unbefristet+weiter")$(sql "select name from vertragsvorlagen")$(vl 1 loeschen)$(sql "select count(*) from vertragsvorlagen")$(sql "select count(*) from vertraege where mindestlaufzeit=12")" "200 303 /admin/vertragsvorlagen.php200 jaja303 /admin/vertragsvorlagen.phpAnders303 /admin/vertragsvorlagen.php02"
curl -s -o /dev/null -b "$T/r" -F "csrf=$r" -F titel=Wartung -F beginn=2020-01-01 -F betrag=5 -F mindestlaufzeit=12 -F verlaengerung=12 -F frist=3 -F frist_einheit=Monate -F 'danach=Endet von selbst' -F "dokument=@$T/plan.pdf" "$B$VB?id=1"
ok "Dokument zum Vertrag" "$(sql "select bezug from dateien where bezug like 'vertrag/%'")$(req r '/admin/kundendatei.php?vertrag=1')$(req k '/admin/kundendatei.php?vertrag=1')$(req r "$M")$(hat 'vertrag.php?id=1')$(req k "$M")$(hat 'vertrag=1')" "vertrag/1/dokument200 403 200 ja200 nein"
# Erinnerungen
sql "insert into vertraege(kunde,titel,beginn,mindestlaufzeit,danach) values(1,'Bald zu Ende','$(date -d '-1 month +10 days' +%F)',1,'Endet von selbst'),(1,'Laengst vorbei','2020-01-01',1,'Endet von selbst')" >/dev/null
ok "Uebersicht zeigt Fristen, nur mit Recht" "$(req r /admin/)$(hat 'Bald zu Ende')$(hat 'Laengst vorbei')$(req k /admin/)$(hat 'Bald zu Ende')$(req r /admin/vertraege.php)$(hat 'Laengst vorbei')$(req r '/admin/vertraege.php?zeigen=beendet')$(hat 'Laengst vorbei')" "200 janein200 nein200 nein200 ja"
er(){ php 'try { vertraege_erinnern(); echo "gut"; } catch (Throwable $f) { echo "Fehler"; }'; }
ok "ohne Adresse keine E-Mail" "$(er)$(ls "$T/mails.txt" 2>/dev/null | wc -l | tr -d ' ')" gut0
"${P[@]}" -r 'require "public/app/bootstrap.php"; mail_einstellungen_speichern(["an"=>"alle@example.com","server"=>"127.0.0.1","port"=>"2529","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]); einstellungen_speichern(["vertrag_mail"=>"frist@example.com"]);'
# Erst hier starten: Ohne Verbindung beendet sich der Testserver nach einer Weile.
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2529 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1
# E-Mails ohne Verschluesselung gehen nur ueber den Testserver, deshalb laeuft die Aufgabe hier ueber einen Seitenaufruf.
sql "update einstellungen set wert='https://echt.example' where schluessel='backend_adresse'" >/dev/null
rm -f "$T/daten/letzter-lauf.txt"; req x / >/dev/null; sleep 1.5; rm -f "$T/daten/letzter-lauf.txt"; req x / >/dev/null; sleep 1.5
ok "eine E-Mail je Termin, nur mit der gemerkten Adresse" "$(grep -c 'RCPT TO:<frist@example.com>' "$T/mails.txt")$(grep -c 'alle@example.com' "$T/mails.txt")$(sed -n '/^\r*$/,/^\.\|^=====/p' "$T/mails.txt" | grep -v '^=\|^\.' | tr -d '\r\n' | "$D/php.exe" -r '$t=base64_decode(stream_get_contents(STDIN)); echo str_contains($t,"Bald zu Ende, Alt <GmbH>")?"ja":"nein", str_contains($t,"https://echt.example/admin/vertrag.php?id=")?"ja":"nein", str_contains($t,"Laengst")?"ja":"nein";')$(sql "select count(*) from vertraege where gemeldet like 'ende %'")" "10jajanein1"
# Tabelle und Einlesen
ok "Tabelle" "$(req r '/admin/kunden-tabelle.php?status=Aktiv')$(head -c 2 "$T/out")$(hat 'Alt &lt;GmbH&gt;')$(hat Muster)$(req k /admin/kunden-tabelle.php)" "200 PKjanein403 "
IM=/admin/kunden-einlesen.php; ho(){ curl -s -o "$T/out" -w '%{http_code}' -b "$T/r" -F "csrf=$r" -F aktion=lesen -F "liste=@$T/$1" $B$IM; }
ok "Einlesen: Vorschau" "$(ho plan.pdf)$(hat 'CSV-Datei aus')$(ho liste.csv)$(req r $IM)$(hat '2 Einträge werden')$(hat 'Schon vorhanden: 1.')$(hat 'Der Name fehlt: 1.')$(hat 'Köln')$(sql 'select count(*) from kunden')" "200ja303200 jajajaja2"
sp(){ req r $IM -d "csrf=$r&aktion=$1&status=Ehemalig&spalte[0]=firma&spalte[1]=name&spalte[2]=email&spalte[3]=telefon&spalte[4]=plz&spalte[5]=ort&spalte[6]="; }
ok "Einlesen: Speichern, nichts geht verloren" "$(sp speichern)$(sql "select firma||vorname||nachname||status||telefon from kunden where id>2 order by id")$(sql "select replace(text,char(10),'|') from kundennotizen where kunde>2 order by kunde")$(req r $IM)$(hat 'Spalten zuordnen')" "303 /admin/kunden.phpMüller AGEvaGroßEhemalig030 1234567,JörgKleinEhemaligAus der eingelesenen Liste|Alte Nr.: 77,Aus der eingelesenen Liste|Alte Nr.: 78|Telefon (nicht gültig): quatsch200 nein"
ok "Einlesen braucht Hochladen" "$(req v $IM)$(sql "update benutzer set rechte='kunden' where id=3")$(req k $IM)$(req k '/admin/kunde.php?id=1' -d "csrf=$k&aktion=datei")$(req k '/admin/kunde.php?id=1')$(hat 'type="file"')" "403 403 403 200 nein"
# Bezeichnung
ok "Bezeichnung" "$(req a /admin/kundenbezeichnung.php -d "csrf=$a&kunden_mehrzahl=Mitglieder&kunden_einzahl=Mitglied")$(menue r)$(req r /admin/kunden.php)$(hat 'Mitglied anlegen')$(req a /admin/benutzer.php)$(hat '<strong>Mitglieder</strong>')" "303 /admin/kundenbezeichnung.phpÜbersicht Anfragen Mitglieder Uploads 200 ja200 ja"
# Auskunft und Loeschen
ok "Auskunft und Loeschen nur, wer alles sehen darf" "$(sql "update benutzer set rechte='kunden,herunterladen' where id=3")$(req k '/admin/kunde-auskunft.php?id=1')$(req k '/admin/kunde.php?id=1' -d "csrf=$k&aktion=loeschen&sicher=1")$(req k '/admin/kunde.php?id=1')$(hat 'für dich nicht freigegeben')$(sql 'select count(*) from kunden where id=1')" "303 /admin/kunde.php?id=1#datenschutz303 /admin/kunde.php?id=1#datenschutz200 ja1"
req r '/admin/kunde-auskunft.php?id=1' >/dev/null; ok "Auskunft enthaelt alles" "$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); $h=$z->getFromName("Auskunft.html"); echo $z->numFiles; foreach(["Alt &lt;GmbH&gt;","Ulla Umbau","Erste","Wartung","Anfrage vom","01 plan.pdf","Muster"] as $w) echo str_contains($h,$w)?"ja":"nein";' -- "$T/out")$(ls "$T/daten" | grep -c auskunft)" "3jajajajajajanein0"
ok "Loeschen braucht das Haekchen" "$(req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=loeschen")$(hat 'bestätige zuerst')$(sql 'select count(*) from kunden where id=1')" "200 ja1"
ok "endgueltig loeschen" "$(req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=loeschen&sicher=1&mit_anfragen=1")$(sql 'select (select count(*) from kunden where id=1)||(select count(*) from ansprechpartner)||(select count(*) from kundennotizen where kunde=1)||(select count(*) from vertraege where kunde=1)||(select count(*) from dateien)||(select count(*) from anfragen)')$(LC_ALL=C grep -c 'Ulla Umbau' "$T/daten/website.sqlite")" "303 /admin/kunden.php0000010"
req r $KB -d "csrf=$r&art=Firma&status=Aktiv&firma=Danach" >/dev/null; ok "Nummern werden nie neu vergeben" "$(sql "delete from kunden where firma='Danach'")$(req r $KB -d "csrf=$r&art=Firma&status=Aktiv&firma=Danach" | grep -o 'id=.*')" id=6
ok "Protokoll nennt nur Nummern" "$(sql "select count(*) from protokoll where details like '%GmbH%' or details like '%Muster%' or details like '%Ulla%'")$(sql "select details from protokoll where aktion='Akte gelöscht'")" "0Nummer 1001"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | cut -c1-300 | head; echo fertig
