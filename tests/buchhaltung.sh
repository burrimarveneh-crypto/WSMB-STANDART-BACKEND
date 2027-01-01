# Buchhaltung: Regeln und Beispieljahr (buchhaltung.php), Absicherungen (absicherung.php), dann Seiten, Rechte und Formulare.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test40"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_GITHUB=aus; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip)
mkdir regeln; WSMB_DATEN="$T/regeln" "${P[@]}" -d error_log="$T/php.log" -d display_errors=1 tests/buchhaltung.php
mkdir sicher; WSMB_DATEN="$T/sicher" "${P[@]}" -d date.timezone=Europe/Berlin -d error_log="$T/php.log" -d display_errors=1 tests/absicherung.php > sicher.txt 2>&1; grep -v '^Ende' sicher.txt; grep -q '^Ende' sicher.txt || echo 'FEHL absicherung.php bricht ab'
export WSMB_DATEN="$T/daten"
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",0,""],["kai@example.com","redakteur","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ",1,""],["mia@example.com","redakteur",null,0,"buchhaltung"],["tom@example.com","redakteur",null,0,"anfragen,festschreiben"]] as [$m,$r,$t,$l,$b])
 abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team,rechte) VALUES(?,?,?,?,?,?,?,?)",[$m,$m,$h,time(),$r,$t,$l,$b]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27rechte_redakteur\x27,\x27anfragen,buchhaltung,festschreiben,hochladen\x27),(\x27firmenname\x27,\x27Test\x27)");
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d"));'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8040 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8040
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j.txt" -c "$T/$j.txt" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1.txt" -c "$T/$1.txt" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
stand(){ curl -s -b "$T/k.txt" "$B$1" | grep -o 'name="stand" value="[^"]*"' | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
# Umlaute kommen unter Windows nur so unverändert an.
u(){ "$D/php.exe" -r 'echo rawurlencode($argv[1]);' -- "$1"; }
sq(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(",",$z),buch_abfrage($argv[1])->fetchAll()));' -- "$1"; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2&passwort=langes-passwort-1" >/dev/null
 [ -n "$3" ] && return; t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein a chef@example.com; rein k kai@example.com; rein m mia@example.com ohne; rein o tom@example.com ohne
J=$(date +%Y)
SEITEN="buchhaltung buchen journal buchkonten buchjahre bucheinrichtung buchfirma kontenplan steuerschluessel buchverlauf"

# Erste Firma
ok "ohne Firma entsteht keine Datei von selbst" "$(req k /admin/)$([ -f daten/buchhaltung.sqlite ] && echo da)" "200 "
ok "ohne Firma zum Anlegen, Mitarbeiter zur Uebersicht" "$(req k /admin/buchhaltung.php)$(req m /admin/buchhaltung.php)" "303 /admin/buchfirma.php?id=neu303 /admin/"
t=$(tok k '/admin/buchfirma.php?id=neu')
firma(){ req k '/admin/buchfirma.php?id=neu' -d "csrf=$t&aktion=speichern&beginn=$J-01-01&ende=$2" -d "name=$(u "$1")" -d "gewinn=$(u 'Einnahmenüberschussrechnung (EÜR)')" -d "umsatzsteuer=$(u 'Mit Umsatzsteuer')" -d "versteuerung=$(u 'Istversteuerung: Steuer wird fällig, wenn der Kunde bezahlt')" -d kontenplan=1; }
ok "Firma anlegen, falsches Ende" "$(firma X "$J-12-30")$(hat 'endet am letzten Tag')$(firma 'Müller <b>&</b> Co' "$J-12-31")$(sq 'select count(*) from konten')$(firma 'Müller <b>&</b> Co' "$J-12-31")$(hat 'gibt es schon')" "200 ja303 /admin/buchhaltung.php$("$D/php.exe" -r 'require "public/app/kontenplan.php"; echo count(KONTENPLAN);')200 ja"
ok "alle Seiten, Name sicher ausgegeben" "$(for s in $SEITEN; do req k /admin/$s.php; done | tr -d ' ')$(req k /admin/buchfirma.php)$(hat 'Müller &lt;b&gt;')$(hat 'Müller <b>')$(req k /admin/buchhaltung.php)$(hat 'Bevor es ernst wird')" "200200200200200200200200200200200 janein200 ja"

# Rechte
ok "Mitarbeiter ohne Einrichtung" "$(for s in $SEITEN buchsicherung; do req m /admin/$s.php; done | tr -d ' ')" "200200200200200403403403403403403"
ok "ohne Freigabe nichts, Festschreiben allein reicht nicht" "$(for s in $SEITEN buchsicherung; do req o /admin/$s.php; done | tr -d ' ')$(req x /admin/journal.php)" "403403403403403403403403403403403303 /admin/anmelden.php"
ok "Menuepunkt" "$(req m /admin/)$(hat 'href="/admin/buchhaltung.php"')$(req o /admin/)$(hat 'href="/admin/buchhaltung.php"')" "200 ja200 nein"
ok "Sicherungen nur fuer Administratoren" "$(req k /admin/buchsicherung.php)$(req a /admin/buchsicherung.php)" "403 200 "

# Buchen
F=$(sq 'select id from firmen'); ko(){ sq "select id from konten where nummer='$1' and firma=$F"; }; st(){ sq "select id from steuerschluessel where kennung='$1' and firma=$F"; }
BUERO=$(ko 6300); BANK=$(ko 1800); ERLOES=$(ko 4000); V19=$(st V19)
tm=$(tok m /admin/buchen.php); tk=$(tok k /admin/buchen.php)
buchen(){ local j=$1 v=$2; shift 2; req "$j" "/admin/buchen.php$ADR" --data-urlencode "csrf=$([ $j = m ] && echo $tm || echo $tk)" -d "firma=$F&vorgang=$v" "$@"; }
V(){ printf "%032x" "$1"; }
G="datum=$J-01-01&konto=$BUERO&geldkonto=$BANK"
ADR=
ok "Entwurf mit Steuervorschlag" "$(buchen m $(V 1) -d "$G&aktion=entwurf&text=Papier&betrag=119,00&steuer=-1&belegnummer=R1")$(sq 'select konto_nummer,soll,haben,steuerbetrag from zeilen')" "303 /admin/buchung.php?id=16300,10000,0,1900|3100,1900,0,0|1800,0,11900,0"
ok "doppelt abgeschickt" "$(buchen m $(V 1) -d "$G&aktion=entwurf&text=Papier&betrag=119,00&steuer=-1")$(sq 'select count(*) from buchungen')" "303 /admin/buchung.php?id=11"
ok "falsche Eingaben" "$(buchen m $(V 2) -d "$G&aktion=entwurf&text=&betrag=-5&steuer=0")$(hat 'Betrag wie 119,00')$(buchen m $(V 2) -d "datum=$J-01-01&konto=99999&geldkonto=$BANK&aktion=entwurf&text=x&betrag=5&steuer=0")$(hat 'Konto auswählen')$(buchen m $(V 2) -d 'datum[]=x&zeile=x&konto[]=1&aktion=entwurf')$(sq 'select count(*) from buchungen')" "200 ja200 ja200 1"
ok "Mitarbeiter schreibt nicht fest" "$(buchen m $(V 3) -d "$G&aktion=fest&text=x&betrag=5&steuer=0")$(req m '/admin/buchung.php?id=1' -d "csrf=$tm&firma=$F&aktion=festschreiben")$(req m /admin/buchhaltung.php -d "csrf=$tm&firma=$F&bis=99&aktion=festschreiben")$(req m '/admin/buchung.php?id=1')$(hat 'value="festschreiben"')$(sq "select count(*) from buchungen where status='fest'")" "403 403 403 200 nein0"
ok "ohne Token, falsche Firma" "$(req k '/admin/buchung.php?id=1' -d "firma=$F&aktion=festschreiben")$(req k '/admin/buchung.php?id=1' -d "csrf=$tk&firma=99&aktion=festschreiben")$(sq "select count(*) from buchungen where status='fest'")" "403 303 /admin/buchhaltung.php0"
ALT=$(stand '/admin/buchung.php?id=1')
ADR='?id=1'; ok "Entwurf aendern" "$(buchen m $(V 4) -d "$G&aktion=entwurf&text=Papier+neu&betrag=238&steuer=$V19")$(sq 'select sum(soll) from zeilen where buchung=1')$(sq "select count(*) from verlauf where aktion='Entwurf geändert'")" "303 /admin/buchung.php?id=1238001"
ok "festschreiben, danach nicht mehr aenderbar" "$(req k '/admin/buchung.php?id=1' -d "csrf=$tk&firma=$F&aktion=festschreiben&stand=$ALT")$(hat 'inzwischen geändert')$(req k '/admin/buchung.php?id=1' -d "csrf=$tk&firma=$F&aktion=festschreiben&stand=$(stand '/admin/buchung.php?id=1')")$(req k '/admin/buchen.php?id=1')$(req k '/admin/buchung.php?id=1' -d "csrf=$tk&firma=$F&aktion=verwerfen")$(sq 'select nummer,status from buchungen where id=1')" "200 ja303 /admin/buchung.php?id=1303 /admin/buchung.php?id=1200 1,fest"
ADR='?art=fach'
ok "Fachansicht mit leeren Zeilen und Skript im Text" "$(buchen k $(V 5) -d "datum=$J-01-01&aktion=fest&text=%3Cscript%3Ealert(1)&zeile[0][konto]=$BANK&zeile[0][soll]=1.190,00&zeile[0][steuer]=0&zeile[3][konto]=$ERLOES&zeile[3][haben]=1190&zeile[3][steuer]=$(st U19)")$(req k /admin/journal.php)$(hat '<script>alert')$(hat '&lt;script&gt;alert(1)')$(hat '1.428,00')" "303 /admin/buchung.php?id=2200 neinjaja"
ok "Differenz bleibt Entwurf" "$(buchen k $(V 6) -d "datum=$J-01-01&aktion=fest&text=Schief&zeile[0][konto]=$BANK&zeile[0][soll]=10&zeile[1][konto]=$ERLOES&zeile[1][haben]=9")$(req k '/admin/buchung.php?id=3')$(hat 'nicht gleich')$(hat 'value="festschreiben"')" "303 /admin/buchung.php?id=3200 janein"
ok "weitere Zeilen ohne JavaScript" "$(buchen k $(V 7) -d "datum=$J-01-01&aktion=mehr&text=x&zeile[0][konto]=$BANK&zeile[0][soll]=10")$(grep -c 'data-soll' "$T/out")" "200 5"
ADR=
req m '/admin/buchung.php?id=3' -d "csrf=$tm&firma=$F&aktion=verwerfen" >/dev/null
buchen m $(V 8) -d "$G&aktion=entwurf&text=Eins&betrag=1&steuer=0" >/dev/null; STAND=$(stand /admin/buchhaltung.php); buchen m $(V 9) -d "$G&aktion=entwurf&text=Zwei&betrag=2&steuer=0" >/dev/null
EINS=$(sq "select id from buchungen where text='Eins'")
ok "alle Entwuerfe festschreiben, nur gesehene" "$(req k /admin/buchhaltung.php -d "csrf=$tk&firma=$F&bis=$EINS&aktion=festschreiben&stand=falsch")$(sq "select count(*) from buchungen where text='Eins' and status='fest'")$(req k /admin/buchhaltung.php -d "csrf=$tk&firma=$F&bis=$EINS&aktion=festschreiben&stand=$STAND")$(sq "select text,status from buchungen where text in ('Eins','Zwei')")" "303 /admin/buchhaltung.php0303 /admin/buchhaltung.phpEins,fest|Zwei,entwurf"
ok "stornieren und neu buchen" "$(req k '/admin/buchung.php?id=1' -d "csrf=$tk&firma=$F&aktion=berichtigen")$(req k '/admin/buchen.php?kopie=1')$(hat 'value="Papier neu"')$(hat 'value="238,00"')$(req k '/admin/buchung.php?id=1')$(hat 'Storniert mit')$(hat 'Nur stornieren')" "303 /admin/buchen.php?kopie=1200 jaja200 janein"

# Auswertungen
ok "Journal filtern" "$(req k "/admin/journal.php?suche=papier&stand=Storniert")$(grep -c '<tbody>' "$T/out")$(req k "/admin/journal.php?konto=$ERLOES")$(grep -c '<tbody>' "$T/out")$(req k "/admin/journal.php?suche=%25")$(hat 'keine Buchungen')$(req k '/admin/journal.php?seite=99&zeit[]=x&jahr=abc')" "200 1200 1200 ja200 "
ok "Saldenliste und Kontenblatt" "$(req k /admin/buchkonten.php)$(hat '1.189,00 S')$(hat 'Ein Entwurf ist')$(req k "/admin/buchkonten.php?id=$BANK")$(hat 'Endbestand am')$(req k "/admin/buchkonten.php?id=999")" "200 jaja200 ja303 /admin/buchkonten.php"

# Einrichtung
ok "Konto anlegen, doppelte Nummer" "$(req k '/admin/kontenplan.php?id=neu' -d "csrf=$tk&firma=$F&aktion=speichern&nummer=6399&name=Blumen&rolle=&steuer=V19" -d "einordnung=$(u 'aufwand|Büro und Verwaltung')")$(req k '/admin/kontenplan.php?id=neu' -d "csrf=$tk&firma=$F&aktion=speichern&nummer=6399&name=Blumen" -d "einordnung=$(u 'aufwand|Büro und Verwaltung')")" "303 /admin/kontenplan.php#konto-6399200 "
ok "benutztes Konto behaelt die Nummer" "$(req k "/admin/kontenplan.php?id=$BUERO" -d "csrf=$tk&firma=$F&aktion=speichern&nummer=1&name=Papierkram&aktiv=1&rolle=&steuer=V19" -d "einordnung=$(u 'aufwand|Büro und Verwaltung')" >/dev/null)$(sq "select nummer from konten where id=$BUERO")" "6300"
printf 'Nummer;Name;Art\n8001;Neu;Aufwand\n' > k.csv; printf '<html>' > h.csv
ok "Kontenplan einlesen" "$(req k /admin/kontenplan.php -F "csrf=$tk" -F "firma=$F" -F aktion=einlesen -F 'liste=@k.csv')$(sq "select name from konten where nummer='8001'")$(req k /admin/kontenplan.php -F "csrf=$tk" -F "firma=$F" -F aktion=einlesen -F 'liste=@h.csv')$(req k /admin/kontenplan.php -F "csrf=$tk" -F "firma=$F" -F aktion=einlesen -F 'liste=@k.csv;filename=k.php')$(hat 'CSV-Datei aus')" "303 /admin/kontenplan.phpNeu200 200 ja"
ok "Steuerschluessel anlegen" "$(req k '/admin/steuerschluessel.php?id=neu' -d "csrf=$tk&firma=$F&aktion=speichern&kennung=V16&name=Vorsteuer+16&art=vorsteuer&satz=16&vorsteuerkonto=$(ko 3100)&ab=2020-07-01&bis=2020-12-31")$(sq "select satz from steuerschluessel where kennung='V16'")$(req k "/admin/steuerschluessel.php?id=$V19")$(hat 'schon gebucht')" "303 /admin/steuerschluessel.php1600200 ja"
JA=$(sq 'select id from jahre')
ok "Geschaeftsjahr einmal anhaengen" "$(req k /admin/buchjahre.php -d "csrf=$tk&firma=$F&aktion=jahr&nach=$JA")$(req k /admin/buchjahre.php -d "csrf=$tk&firma=$F&aktion=jahr&nach=$JA")$(sq 'select count(*),max(ende) from jahre')$(req m /admin/buchjahre.php -d "csrf=$tm&firma=$F&aktion=jahr&nach=1")" "303 /admin/buchjahre.php303 /admin/buchjahre.php2,$((J+1))-12-31403 "
ok "Steuer eines Jahres einstellen" "$(req k "/admin/buchjahre.php?id=$JA")$(grep -o '<option value="20[0-9-]*"' "$T/out" | head -1 | cut -d'"' -f2)$(req k "/admin/buchjahre.php?id=$JA" -d "csrf=$tk&firma=$F&aktion=speichern&ab=$J-02-01" -d "gewinn=$(u 'Bilanz')" -d "umsatzsteuer=$(u 'Mit Umsatzsteuer')" -d "versteuerung=$(u 'Sollversteuerung: Steuer wird mit der Rechnung fällig')")$(sq "select gewinn,umsatzsteuer,versteuerung from jahre where id=$JA")$(sq "select versteuerung from monate where jahr=$JA order by beginn limit 2")" "200 $J-02-01303 /admin/buchjahre.phpbilanz,normal,sollist|"
ok "Oeffnen braucht einen Grund" "$(req k /admin/buchjahre.php -d "csrf=$tk&firma=$F&aktion=oeffnen&monat=1")$(hat 'warum du den Monat')" "200 ja"
ok "Verlauf lesbar und vollstaendig" "$(req k /admin/buchverlauf.php)$(hat 'Geschäftsjahr angelegt')$(req k '/admin/buchverlauf.php?seite=2')$(sq "select count(*)>10 from verlauf where wer in ('kai@example.com','mia@example.com')")" "200 ja200 1"
ok "zweite Firma mit eigenen Buechern" "$(firma Zweite "$J-12-31")$(req k /admin/journal.php)$(hat 'keine Buchungen')$(req k '/admin/buchung.php?id=1')$(req k /admin/buchhaltung.php -d "csrf=$tk&firma=$(sq "select id from firmen where name='Zweite'")&aktion=wechseln&neue_firma=$F")$(req k '/admin/buchung.php?id=1')" "303 /admin/buchhaltung.php200 ja303 /admin/buchhaltung.php303 /admin/buchhaltung.php200 "

# Echtheit und Sicherung
ok "Pruefung auf Knopfdruck" "$(req k /admin/bucheinrichtung.php -d "csrf=$tk&firma=$F&aktion=pruefen")$(req k /admin/bucheinrichtung.php)$(hat 'In Ordnung')$(req a /admin/system.php)$(hat 'alle Prüfsummen stimmen')" "303 /admin/bucheinrichtung.php#pruefung200 ja200 ja"
ta=$(tok a /admin/buchsicherung.php); req a /admin/buchsicherung.php -d "csrf=$ta&aktion=sichern" >/dev/null; SI=$(ls daten/sicherungen-buchhaltung | head -1); VOR=$(sq 'select count(*) from buchungen')
buchen k $(V 20) -d "$G&aktion=fest&text=Spaeter&betrag=3&steuer=0" >/dev/null
zur(){ req a /admin/buchsicherung.php -d "csrf=$ta&aktion=zurueckspielen&sicherung=$SI&$1"; }
ok "zurueckspielen nur mit Passwort und Haken" "$(zur 'verstanden=1&aktuell=falsch')$(zur 'aktuell=langes-passwort-1')$(sq "select count(*)-$VOR from buchungen")$(zur 'verstanden=1&aktuell=langes-passwort-1')$(sq "select count(*)-$VOR from buchungen")$(sq "select count(*) from verlauf where aktion='Sicherung zurückgespielt'")" "200 200 1303 /admin/buchsicherung.php02"
ok "ZIP enthaelt die Buchhaltung" "$("${P[@]}" -r 'require "public/app/bootstrap.php"; $z=new ZipArchive; $z->open($f=sicherung_erstellen()); echo $z->locateName("buchhaltung.sqlite")!==false?"ja":"nein"; $z->close(); unlink($f);')" "ja"
echo leer > daten/letzter-lauf.txt; curl -s -o /dev/null "$B/"; sleep 2; curl -s -o /dev/null "$B/robots.txt"
ok "taeglich gesichert und geprueft" "$([ "$(ls daten/sicherungen-buchhaltung/*taeglich* | wc -l)" -ge 2 ] && echo ja)$(find daten/buchpruefung.json -mmin -1 | wc -l | tr -d ' ')" "ja1"
ok "Datenbank nicht ueber die Website" "$(cat public/app/.htaccess)$(req x /../daten/buchhaltung.sqlite | cut -c1-3)" "Require all denied404"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
