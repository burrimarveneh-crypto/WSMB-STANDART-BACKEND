S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test34"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["rita","termine,kunden,anfragen,vertraege,herunterladen"],["kurt","kunden,herunterladen"],["tina","termine"],["anton",""]] as [$n,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,rechte) VALUES(?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),"redakteur",$b]);
abfrage("INSERT INTO einstellungen VALUES(?,?),(?,?),(?,?)",["rechte_redakteur","anfragen,medien","firmenname","Schule; Nord","backend_adresse","https://echt.example"]);'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8033 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2530 >/dev/null 2>&1 & SM=$!
trap 'kill $SV $SM' EXIT; sleep 1.5; B=http://127.0.0.1:8033
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
php(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; '"$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
frei(){ sql "delete from formular_versuche" >/dev/null; }
# E-Mails: Betreff und Text der letzten, die an eine Adresse ging
post(){ "${P[@]}" -r '$m=array_filter(explode("=====\n",(string)@file_get_contents($argv[1])),fn($t)=>str_contains($t,"RCPT TO:<".$argv[2].">")); if($argv[3]==="zahl"){echo count($m);exit;} $l=(string)end($m); echo preg_replace_callback("~^[A-Za-z0-9+/=\r\n]{20,}$~m",fn($x)=>base64_decode($x[0]),$l);' -- "$T/mails.txt" "$1" "${2:-text}"; }
in_post(){ post "$1" | LC_ALL=C grep -qF -- "$2" && echo ja || echo nein; }
r=$(ein r rita); k=$(ein k kurt); t=$(ein t tina)
SEITEN='termine.php termin-bearbeiten.php zeit-sperren.php terminarten.php terminzeiten.php'
alle(){ local j=$1 u; for u in $SEITEN; do req $j "/admin/$u"; done | tr -d ' \r\n'; }
# Rechte
ok "anfangs gesperrt" "$(alle r)$(alle x | sed 's#303/admin/anmelden.php##g')" "403403403403403"
sql "update einstellungen set wert='termine,kunden,anfragen,vertraege,medien,herunterladen' where schluessel='rechte_redakteur'" >/dev/null
ok "nur mit Recht, Einstellungen nur fuer die Leitung" "$(alle r)$(alle k)$(req r /admin/termineinstellungen.php)$(req r '/admin/termin.php?id=9')" "200200200200200403403403403403403 303 /admin/termine.php"
sql "update benutzer set rolle='admin', totp_geheimnis='GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ' where name='Anton'" >/dev/null; ein a anton >/dev/null; a=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$a&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
ok "Einstellungen speichern" "$(req a /admin/termineinstellungen.php)$(req a /admin/termineinstellungen.php -d "csrf=$a&termin_mail=&termin_erinnerung=1&termin_frist=Nach+12+Monaten&termin_zusatz=Bitte+klingeln")$(php 'echo einstellung("termin_zusatz");')" "200 303 /admin/termineinstellungen.phpBitte klingeln"
ok "Website ohne Terminarten" "$(req x /termine)$(hat 'keine Termine online')$(php 'echo count(datenschutz_termine());')" "200 ja0"
# Zeiten und Terminarten
Z='/admin/terminzeiten.php'; ZP=''; for i in 1 2 3 4 5 6 7; do ZP="$ZP&zeiten[$i][0]=08:00&zeiten[$i][1]=12:00"; done
ok "Zeiten: Fehler" "$(req r "$Z?id=1" -g -d "csrf=$r&aktion=speichern&name=Anna&zeiten[1][0]=12:00&zeiten[1][1]=08:00&zeiten[2][0]=08:00&zeiten[2][1]=12:00&zeiten[2][2]=11:00&zeiten[2][3]=13:00&zeiten[3][0]=25:00&zeiten[3][1]=x")$(grep -c 'class="feldfehler"' "$T/out")$(sql 'select name from kalender')" "200 3Kalender"
ok "Zeiten speichern" "$(req r "$Z?id=1" -d "csrf=$r&aktion=speichern&name=Anna$ZP")$(req r "$Z?id=neu" -d "csrf=$r&aktion=speichern&name=anna$ZP")$(hat 'gibt es schon')$(sql 'select count(*) from kalender')" "303 /admin/terminzeiten.php200 ja1"
A='/admin/terminarten.php'; art(){ local w=$1; shift; req r "$A?id=$w" -d "csrf=$r&aktion=speichern&takt=60+Minuten&vorlauf=24+Stunden+vorher&voraus=4+Wochen&farbe=Gr%C3%BCn" "$@"; }
ok "Terminart: Pflichtangaben" "$(art neu -d 'name=&dauer=3&ort=Mond')$(grep -c 'class="feldfehler"' "$T/out")$(sql 'select count(*) from terminarten')" "200 30"
ok "Terminart selbst anlegen" "$(art neu -d 'name=Beratung&dauer=60&pause=30&ort=Telefon&online=1')$(art neu -d 'name=beratung&dauer=60&ort=Telefon')$(hat 'gibt es schon')$(sql "select dauer||'/'||pause||'/'||takt||'/'||vorlauf||'/'||voraus||'/'||online from terminarten")" "303 /admin/terminarten.php200 ja60/30/60/24/28/1"
# TAG(n): Zeitpunkt in n Tagen um H Uhr
zeit(){ php 'echo mktime('$2',0,0,(int)date("n"),(int)date("j")+'$1',(int)date("Y"));'; }
Z8=$(zeit 3 8); Z9=$(zeit 3 9); Z10=$(zeit 3 10); Z11=$(zeit 3 11); W9=$(zeit 5 9); W10=$(zeit 5 10)
zeiten(){ grep -o 'zeit=[0-9]*' "$T/out" | cut -d= -f2 | tr '\n' ' '; }
ok "freie Zeiten" "$(req x /termine)$(zeiten | grep -c "$Z8 $Z9 $Z10 $Z11")$(hat 'zeit='$(zeit 0 11))$(hat nofollow)$(req x '/termine?blatt=5')$(hat '29 Tage')$(php 'echo count(freie_tage(kalender_alle(),terminarten()[1],0,99))<=28?"ja":"nein";')" "200 1neinja200 neinja"
# Buchen
st(){ php 'echo formular_stempel("terminbuchung",time()-'${1:-10}');'; }
buche(){ local z=$1; shift; req x "/termine?art=1&zeit=$z" -d "buchung=anfragen" "$@"; }
G='feld[name]=Max+<b>Muster&feld[email]=max@example.com&feld[telefon]=0171+5566&feld[nachricht]=GEHEIM-SPAM'
ok "Formular" "$(req x "/termine?art=1&zeit=$Z9")$(hat 'Termin anfragen</button>')$(hat 'gilt erst, wenn wir ihn')$(req x "/termine?art=1&zeit=$((Z9+60))")$(hat 'nicht mehr frei')$(hat 'Termin anfragen</button>')" "200 jaja200 janein"
ok "Telefon ist Pflicht, Schutz vor Programmen" "$(buche $Z9 -d "stempel=$(st)&feld[name]=Max&feld[email]=max@example.com")$(hat 'Bitte ausfüllen')$(buche $Z9 -d "stempel=$(st 0)&$G")$(hat 'sehr schnell')$(buche $Z9 -d "stempel=x&$G")$(hat 'zu lange')$(buche $Z9 -d "website=x&stempel=$(st)&$G")$(sql 'select count(*) from termine')" "422 ja422 ja422 ja303 /termine?gesendet=terminbuchung#terminbuchung0"
"${P[@]}" -r 'require "public/app/bootstrap.php"; abfrage("UPDATE benutzer SET email_bestaetigt=1"); mail_einstellungen_speichern(["an"=>"haus@example.com","server"=>"127.0.0.1","port"=>"2530","benutzer"=>"web@example.com","passwort"=>"postfach-geheim"]);'
s1=$(st); ok "Anfrage" "$(buche $Z9 -d "stempel=$s1&$G")$(buche $Z9 -d "stempel=$s1&$G")$(sql "select status||(beginn=$Z9)||(ende-beginn)||pause||kalender from termine")" "303 /termine?gesendet=terminbuchung#terminbuchung303 /termine?gesendet=terminbuchung#terminbuchunganfrage13600301"
sleep 1; ok "noch keine E-Mail an den Besucher, aber ans Haus" "$(post max@example.com zahl)$(post haus@example.com zahl)$(in_post haus@example.com 'admin/termin.php?id=1')$(in_post haus@example.com 'Terminanfrage')" "01jaja"
ok "Dank nennt die Bestaetigung" "$(req x '/termine?gesendet=terminbuchung')$(hat 'gilt erst, wenn wir ihn bestätigt haben')$(hat 'im Spam-Ordner')" "200 jaja"
# 9 bis 10 Uhr und 30 Minuten Pause: 8 Uhr geht wegen der eigenen Pause danach nicht, 10 Uhr auch nicht.
ok "Anfrage haelt die Zeit samt Pause frei" "$(req x /termine)$(zeiten | grep -c "$Z8\|$Z9\|$Z10")$(hat "$Z11")$(buche $Z9 -d "stempel=$(st)&$G")$(hat 'nicht mehr frei')" "200 0ja422 ja"
ok "Kalender und Uebersicht zeigen die Anfrage" "$(req r /admin/termine.php)$(hat 'Wartet auf Bestätigung')$(hat 'Max &lt;b&gt;Muster')$(hat 'class="anzahl">1<')$(req r /admin/)$(hat Terminanfragen)$(req k /admin/)$(hat Terminanfragen)" "200 jajaja200 ja200 nein"
W="/admin/termine.php?tag=$(php 'echo date("Y-m-d",'$Z9');')"
ok "Wochenansicht zeigt Termine" "$(req r "$W")$(hat 'class="kaestchen farbe-rot')$(req r "$W&kalender=2")$(hat 'class="kaestchen farbe-rot')$(req r "/admin/termine.php?tag=2020-01-01")$(hat 'class="kaestchen ')" "200 ja200 ja200 nein"
TE='/admin/termin.php'; tu(){ local i=$1; shift; req r "$TE?id=$i" -d "csrf=$r" "$@"; }
ok "bestaetigen nur mit CSRF und Recht" "$(req r "$TE?id=1" -d aktion=bestaetigen)$(req k "$TE?id=1" -d "csrf=$k&aktion=bestaetigen")$(sql 'select status from termine')" "403 403 anfrage"
ok "bestaetigen" "$(tu 1 -d 'aktion=bestaetigen&nachricht=Bis+dann')$(sql 'select status from termine')$(req r "$TE?id=1")$(hat 'ist verschickt')" "303 /admin/termin.php?id=1bestaetigt200 ja"
ok "Bestaetigung mit Kalenderdatei, ohne Eingaben des Besuchers" "$(post max@example.com zahl)$(in_post max@example.com 'BEGIN:VEVENT')$(in_post max@example.com '/termine?termin=1-')$(in_post max@example.com 'Bis dann')$(in_post max@example.com 'Schule\; Nord')$(in_post max@example.com "DTSTART:$(TZ=UTC date -d @$Z9 +%Y%m%dT%H%M%SZ)")$(in_post max@example.com GEHEIM)$(in_post max@example.com Muster)" "1jajajajajaneinnein"
ok "zweimal bestaetigen geht nicht" "$(tu 1 -d aktion=bestaetigen)$(post max@example.com zahl)" "303 /admin/termin.php?id=11"
# Link des Besuchers
SL=$(php 'echo termin_schluessel(1);'); L="/termine?termin=$SL"
ok "Link" "$(req x "$L")$(hat 'anderen Zeitpunkt')$(hat 'Jetzt absagen')$(req x '/termine?termin=1-00000000000000000000000000000000')$(hat 'gibt es nicht mehr')$(req x "$L&verschieben=1")$(hat "zeit=$Z9")$(hat "zeit=$W9")" "200 jaja200 ja200 jaja"
wu(){ req x "$L&verschieben=1&zeit=$1" -d buchung=wunsch; }
ok "um neuen Zeitpunkt bitten" "$(req x "$L&verschieben=1&zeit=$W9")$(hat 'Neuen Zeitpunkt anfragen')$(wu 123)$(wu $W9 | sed 's/termin=[^&]*/X/')$(sql "select status||(beginn=$Z9)||(wunsch=$W9) from termine")" "200 ja422 303 /termine?X&gesendet=wunsch#terminbuchungbestaetigt11"
sleep 1; ok "beide Zeiten sind belegt, Haus weiss Bescheid" "$(req x /termine)$(zeiten | grep -c "$Z9\|$W9")$(in_post haus@example.com 'anderen Zeitpunkt')$(post max@example.com zahl)" "200 0ja1"
ok "nur den gesehenen Wunsch bestaetigen" "$(tu 1 -d "aktion=wunsch-annehmen&wunsch=$W10")$(sql "select beginn=$Z9 from termine")$(tu 1 -d "aktion=wunsch-annehmen&wunsch=$W9")$(sql "select (beginn=$W9)||(ende-beginn)||(wunsch is null)||folge from termine")$(in_post max@example.com 'SEQUENCE:1')" "303 /admin/termin.php?id=11303 /admin/termin.php?id=11360011ja"
wu $Z9 >/dev/null; ok "Wunsch ablehnen" "$(tu 1 -d "aktion=wunsch-ablehnen&wunsch=$Z9")$(sql "select (beginn=$W9)||(wunsch is null) from termine")$(in_post max@example.com 'passt leider nicht')" "303 /admin/termin.php?id=111ja"
ok "Besucher sagt ab" "$(req x "$L" -d buchung=absagen | sed 's/termin=[^&]*/X/')$(sql 'select status from termine')$(req x "$L")$(hat 'ist abgesagt')$(hat 'Jetzt absagen')$(req x "$L" -d buchung=absagen)$(req x /termine)$(hat "$W9")" "303 /termine?X&gesendet=absage#terminbuchungabgesagt200 janein422 200 ja"
# Ablehnen, Absagen, Grenzen
frei; buche $Z8 -d "stempel=$(st 11)&$G" >/dev/null; ok "ablehnen" "$(tu 2 -d 'aktion=ablehnen&nachricht=Leider+Urlaub')$(sql 'select status from termine where id=2')$(in_post max@example.com 'Leider Urlaub')$(in_post max@example.com 'BEGIN:VEVENT')$(req x /termine)$(hat "$Z8")" "303 /admin/termin.php?id=2abgelehntjanein200 ja"
frei; for i in 6 7 8 9; do buche $(zeit $i 9) -d "stempel=$(st $((i+10)))&${G/max@/Max@}"; done > "$T/viele"; ok "hoechstens drei offene je Adresse" "$(grep -o '303\|422' "$T/viele" | tr '\n' ' ')$(sql "select count(*) from termine where status='anfrage'")" "303 303 303 422 3"
ok "Bremse gegen Massenanfragen" "$(sql "delete from termine where status='anfrage'")$(buche $(zeit 6 9) -d "stempel=$(st 30)&$G")$(buche $(zeit 7 9) -d "stempel=$(st 31)&$G")$(buche $(zeit 8 9) -d "stempel=$(st 32)&${G/max@/moritz@}")$(hat 'zu viele Anfragen')" "303 /termine?gesendet=terminbuchung#terminbuchung303 /termine?gesendet=terminbuchung#terminbuchung422 ja"
sql "delete from termine" >/dev/null; frei
# Mehrere Kalender
req r "$Z?id=neu" -d "csrf=$r&aktion=speichern&name=Bernd$ZP" >/dev/null
ok "zweite Person" "$(art 1 -g -d 'name=Beratung&dauer=60&ort=Telefon&online=1')$(hat 'mindestens einen Kalender')$(art 1 -g -d 'name=Beratung&dauer=60&ort=Telefon&online=1&kalender[]=1&kalender[]=2&kalender[]=99')$(sql 'select count(*) from terminart_kalender')$(req x /termine)$(hat '>Bernd</a>')" "200 ja303 /admin/terminarten.php2200 ja"
for i in 1 2 3; do buche $Z9 -d "stempel=$(st $((i+40)))&$G"; done | grep -o '303\|422' | tr '\n' ' ' > "$T/zwei"; ok "gleiche Zeit nur einmal je Person" "$(cat "$T/zwei")$(sql 'select count(distinct kalender) from termine')" "303 303 422 2"
ok "eigene Auswahl" "$(req x "/termine?art=1&bei=2&zeit=$Z10" -d "buchung=anfragen&stempel=$(st 50)&$G")$(sql "select kalender from termine where beginn=$Z10")" "303 /termine?gesendet=terminbuchung#terminbuchung2"
ok "Kalender einzeln" "$(req r "$W&kalender=2")$(grep -c 'class="kaestchen farbe-rot' "$T/out")$(req r "$W&kalender=1")$(grep -c 'class="kaestchen farbe-rot' "$T/out")$(req r "$W")$(grep -c 'class="kaestchen farbe-rot' "$T/out")" "200 2200 1200 3"
ok "Farben: rot bis zur Bestaetigung, dann die der Terminart" "$(sql "update termine set status='bestaetigt' where kalender=2")$(req r "$W&kalender=2")$(grep -c 'class="kaestchen farbe-rot' "$T/out")$(grep -c 'class="kaestchen farbe-gruen' "$T/out")$(art 1 -d 'name=Beratung&dauer=60&ort=Telefon&online=1&kalender[]=1&farbe=Rot' -g)$(hat 'Bitte etwas auswählen')" "200 02200 ja"
ok "Tagesansicht bleibt gewaehlt" "$(req r "$W&ansicht=tag")$(hat 'ansicht-tag')$(grep -c 'class="tagesspalte' "$T/out")$(req r "$W")$(hat 'ansicht-tag')$(req r "$W&ansicht=woche")$(grep -c 'class="tagesspalte' "$T/out")$(req r "$W&ansicht=quatsch")$(hat ansicht-woche)$(req t "$W" -A 'Handy Mobile')$(hat ansicht-tag)" "200 ja1200 ja200 7200 ja200 ja"
ok "Style nur mit Schluessel" "$(req r "$W")$([ "$(grep -o "'nonce-[0-9a-f]*" "$T/h" | cut -c8-)" = "$(grep -o 'style nonce="[0-9a-f]*' "$T/out" | cut -d'"' -f2)" ] && echo gleich)$(grep -c unsafe "$T/h")" "200 gleich0"
ok "gleichzeitige Termine nebeneinander" "$(php 'require "public/app/terminverwaltung.php"; $k=fn($a,$b)=>["status"=>"bestaetigt","wunsch"=>null,"beginn"=>strtotime("2027-01-04 $a"),"ende"=>strtotime("2027-01-04 $b")]; [$g,$x]=kalendertag([$k("09:00","10:00"),$k("09:30","11:00"),$k("10:00","10:30"),$k("11:00","11:05"),$k("11:10","12:00"),$k("13:00","14:00"),$k("00:00","24:00")],strtotime("2027-01-04"),strtotime("2027-01-05")); echo count($g); foreach($x as $e) echo " $e[von]:$e[spur]/$e[spuren]";')" "1 540:0/2 570:1/2 600:0/2 660:0/2 670:1/2 780:0/1"
ok "Klick in den Kalender fuellt das Formular" "$(req r "/admin/termin-bearbeiten.php?tag=2027-01-04&uhrzeit=14:00&kalender=2")$(hat 'value="2027-01-04"')$(hat 'value="14:00"')$(hat '<option selected>Bernd')" "200 jajaja"
ok "Kalender mit Terminen bleibt" "$(req r "$Z?id=2" -d "csrf=$r&aktion=loeschen")$(sql 'select count(*) from kalender')" "303 /admin/terminzeiten.php?id=22"
sql "delete from termine" >/dev/null
# Sperren und selbst eintragen
TAG=$(php 'echo date("Y-m-d",'$Z9');'); SP='/admin/zeit-sperren.php'
ok "Zeit sperren" "$(req r $SP -d "csrf=$r&aktion=speichern&titel=Urlaub&kalender=Quatsch&von_tag=$TAG")$(req r $SP -d "csrf=$r&aktion=speichern&titel=Urlaub&kalender=Alle+Kalender&von_tag=$TAG&bis_tag=2020-01-01")$(hat 'vor dem Anfang')$(req r $SP -d "csrf=$r&aktion=speichern&titel=Urlaub&kalender=Alle+Kalender&von_tag=$TAG")$(req x /termine)$(hat "$Z9")$(hat Urlaub)$(req r "/admin/termine.php?tag=$TAG")$(hat 'Ganzer Tag')" "200 200 ja303 /admin/termine.php?tag=${TAG}200 neinnein200 ja"
GS=$(sql "select id from termine where status='gesperrt'"); ok "Sperre aendern und aufheben" "$(req r "$SP?id=$GS")$(hat "value=\"$TAG\"")$(req r "$SP?id=$GS" -d "csrf=$r&aktion=speichern&titel=Zahnarzt&kalender=Bernd&von_tag=$TAG&von_zeit=08:00&bis_zeit=09:30")$(req x '/termine?art=1&bei=2')$(hat "$Z9")$(req x '/termine?art=1&bei=1')$(hat "$Z9")$(req r "$SP?id=$GS" -d "csrf=$r&aktion=loeschen")$(sql 'select count(*) from termine')" "200 ja303 /admin/termine.php?tag=${TAG}200 nein200 ja303 /admin/termine.php?tag=${TAG}0"
TB='/admin/termin-bearbeiten.php'; TD="titel=Treffen&kalender=Anna&tag=$TAG&uhrzeit=09:15&dauer=30"; N0=$(post eva@example.com zahl)
ok "selbst eintragen, mit Bestaetigung" "$(req r $TB -d "csrf=$r&$TD&name=Eva&email=eva@example.com&bescheid=1" | sed 's/[0-9]*$//')$(sql 'select status||kalender from termine')$N0$(post eva@example.com zahl)" "303 /admin/termin.php?id=bestaetigt101"
ok "Ueberschneidung nur mit Bestaetigung" "$(req r $TB -d "csrf=$r&$TD")$(hat 'schon etwas eingetragen')$(req r $TB -d "csrf=$r&$TD&trotzdem=1" | cut -c1-3)$(sql 'select count(*) from termine')" "200 ja3032"
ID=$(sql "select id from termine where name='Eva'"); ok "aendern: E-Mail nur, wenn sich etwas Wichtiges aendert" "$(req r "$TB?id=$ID" -d "csrf=$r&$TD&name=Eva+Neu&email=eva@example.com&bescheid=1&trotzdem=1" | cut -c1-3)$(post eva@example.com zahl)$(req r "$TB?id=$ID" -d "csrf=$r&${TD/09:15/11:00}&name=Eva+Neu&email=eva@example.com&bescheid=1" | cut -c1-3)$(post eva@example.com zahl)$(in_post eva@example.com 'Es gilt jetzt')" "30313032ja"
ok "Notiz, Suche, absagen" "$(tu $ID -d 'aktion=notiz&notiz=Kaffee' | cut -c1-3)$(req r '/admin/termine.php?suche=neu+treffen')$(hat 'Eva Neu')$(tu $ID -d aktion=absagen | cut -c1-3)$(in_post eva@example.com 'findet nicht statt')$(sql "select status||notiz from termine where id=$ID")" "303200 ja303jaabgesagtKaffee"
sql "insert into termine(status,titel,beginn,ende,erstellt_am,kalender) values('bestaetigt','Vorbei',1700000000,1700003600,1,1)" >/dev/null; V=$(sql "select id from termine where titel='Vorbei'")
ok "nicht erschienen" "$(tu $V -d aktion=absagen | cut -c1-3)$(sql "select status from termine where id=$V")$(tu $V -d aktion=nicht-erschienen | cut -c1-3)$(sql "select status from termine where id=$V")" "303bestaetigt303nicht_erschienen"
# Kunden
frei; buche $Z9 -d "stempel=$(st 60)&$G" >/dev/null; M=$(sql "select max(id) from termine")
ok "Kunde aus Termin" "$(req r "$TE?id=$M")$(hat "kunde-bearbeiten.php?termin=$M")$(req r "/admin/kunde-bearbeiten.php?termin=$M")$(hat 'value="max@example.com"')$(req r "/admin/kunde-bearbeiten.php?termin=$M" -d "csrf=$r&art=Privatperson&status=Interessent&vorname=Max&nachname=Muster&email=max@example.com")$(sql "select kunde from termine where id=$M")" "200 ja200 ja303 /admin/kunde.php?id=11"
ok "ohne Recht auf Kunden kein Link" "$(req t "$TE?id=$M")$(hat '/admin/kunde')" "200 nein"
ok "Akte" "$(req r '/admin/kunde.php?id=1')$(hat "termin.php?id=$M")$(req k '/admin/kunde.php?id=1')$(hat "termin.php?id=$M")$(hat 'nicht freigegeben sind')$(req k '/admin/kunde-auskunft.php?id=1')" "200 ja200 neinja303 /admin/kunde.php?id=1#datenschutz"
ok "Auskunft" "$(php '$k=kunde_laden(1); $a=auskunft_html($k,[],[]); echo str_contains($a,"Termin: Beratung")?"ja":"nein", str_contains($a,"GEHEIM-SPAM")?"ja":"nein";')" "jaja"
ok "Loeschen nimmt die Termine mit" "$(req r '/admin/kunde.php?id=1' -d "csrf=$r&aktion=loeschen&sicher=1")$(sql "select count(*) from termine where email='max@example.com'")" "303 /admin/kunden.php0"
# Abo
req r "$Z?id=1" -d "csrf=$r&aktion=abo-an" >/dev/null; AB=$(sql 'select abo from kalender where id=1')
sql "insert into termine(status,titel,name,beginn,ende,erstellt_am,kalender) values('bestaetigt','Äußerst langer Termin mit Überlänge für den Umbruch der Zeile im Kalender','Jörg',$Z9,$Z10,1,1)" >/dev/null
ok "Kalender-Abo" "$(req x "/kalender/$AB")$(hat 'Jörg')$(grep -ci 'text/calendar\|noindex\|no-store' "$T/h")$(LC_ALL=C awk 'length>76' "$T/out" | wc -l | tr -d ' ')$(req x "/kalender/$(echo $AB | tr '0-9a-f' '1-9a-f0')")$(req r "$Z?id=1" -d "csrf=$r&aktion=abo-aus" | cut -c1-3)$(req x "/kalender/$AB")" "200 ja30404 303404 "
# Erinnerung und Loeschfrist, einmal am Tag
E1=$(zeit 1 12); sql "delete from termine" >/dev/null; sql "insert into termine(status,titel,email,beginn,ende,erstellt_am,kalender) values('bestaetigt','Morgen','eva@example.com',$E1,$E1+60,1,1),('anfrage','Offen','offen@example.com',$E1,$E1+60,1,1),('bestaetigt','Spaeter','spaeter@example.com',$Z9,$Z10,1,1)" >/dev/null
"${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $s=$d->prepare("insert into termine(status,titel,beginn,ende,erstellt_am) values(?,?,?,?,1)"); foreach([["bestaetigt","Alt","-13 months"],["gesperrt","Altsperre","-13 months"],["bestaetigt","Juengst","-11 months"]] as [$a,$b,$c]) $s->execute([$a,$b,strtotime($c),strtotime($c)+60]);'
sql "update einstellungen set wert='https://echt.example' where schluessel='backend_adresse'" >/dev/null
for i in 1 2; do rm -f "$T/daten/letzter-lauf.txt"; req x / >/dev/null; sleep 1.5; done
ok "Erinnerung genau einmal, Altes weg" "$(in_post eva@example.com 'wir erinnern Sie')$(post eva@example.com zahl)$(post offen@example.com zahl)$(post spaeter@example.com zahl)-$(sql 'select titel from termine order by id')" "ja400-Morgen,Offen,Spaeter,Juengst"
# Datenschutz
ok "Datenschutz" "$(php '$j=json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE); echo substr_count($j,"Terminanfragen"), str_contains($j,"12 Monate nach dem Termin")?"ja":"nein", str_contains($j,"Kalender-App")?"ja":"nein"; abfrage("UPDATE kalender SET abo=? WHERE id=1",["x"]); echo str_contains(json_encode(datenschutz_deutschland()),"Kalender-App")?"ja":"nein";')" "1janeinja"
ok "E-Mail-Fehler wird angezeigt" "$(sql "update termine set email='ablehnen@example.com', status='anfrage', beginn=$Z9, ende=$Z10 where titel='Offen'")$(I=$(sql "select id from termine where titel='Offen'"); tu $I -d aktion=bestaetigen | cut -c1-3; req r "$TE?id=$I" >/dev/null; hat 'ging nicht raus'; sql "select status from termine where id=$I"; grep -c ablehnen@ "$T/daten/fehler.log")" "303
ja
bestaetigt0"
ok "Protokoll ohne Namen" "$(sql "select count(*) from protokoll where details like '%Max%' or details like '%Eva%' or details like '%example.com%'")$(sql "select count(*)>5 from protokoll where aktion like 'Termin%'")" 01
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v 'MailFehler: Der Mailserver lehnt den Empfänger ab: (Empfänger)' | cut -c1-300 | head; echo fertig
