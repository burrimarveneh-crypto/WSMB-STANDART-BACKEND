# Auswertungen: Beispieljahr (auswertungen.php), dann Seiten und Rechte.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test43"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_GITHUB=aus; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip -d extension=exif)
mkdir regeln
WSMB_DATEN="$T/regeln" "${P[@]}" -d error_log="$T/php.log" -d display_errors=1 tests/auswertungen.php > regeln.txt 2>&1 & A=$!
export WSMB_DATEN="$T/daten"
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["kai",1,""],["mia",0,"buchhaltung,festschreiben"],["ute",0,"buchhaltung"],["tom",0,"kunden"]] as [$n,$l,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team,rechte) VALUES(?,?,?,?,?,?,?,?)",["$n@example.com",$n,$h,time(),"redakteur",$l?"GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ":null,$l,$b]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27rechte_redakteur\x27,?),(\x27firmenname\x27,\x27Test\x27)",["kunden,rechnungen,buchhaltung,festschreiben,hochladen,herunterladen"]);
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d")); function benutzer(){return ["email"=>"x"];}
$f=firma_anlegen("Eins",["beginn"=>"2025-01-01","ende"=>"2025-12-31","gewinn"=>"euer","umsatzsteuer"=>"normal","versteuerung"=>"soll"],true); naechstes_jahr_anlegen($f);
$k=array_column(buchkonten($f),"id","nummer"); $s=array_column(steuerschluessel($f),"id","kennung"); $n=0;
$b=function($art,$tag,$konto,$cent,$steuer,$text) use($f,$k,$s,&$n){$n++; [$id,$x]=buchung_speichern($f,null,["art"=>$art,"datum"=>$tag,"belegdatum"=>$tag,"belegnummer"=>"B-$n","text"=>$text,"konto"=>$k[$konto],"geldkonto"=>$k["1800"],"betrag"=>$cent,"steuer"=>$s[$steuer]],"t$n"); if($x) exit(reset($x)); return $id;};
foreach([["einnahme","2025-02-01","4000",119000,"U19","<b>Auftrag"],["ausgabe","2025-02-02","6300",11900,"V19","Papier"],["ausgabe","2025-04-15","1400",238000,"V19","Schrank"],["ausgabe","2025-12-28","6000",50000,"V0","Miete Januar"],["einnahme","2025-02-03","4300",10000,"UEL","Paris"]] as $z) buchung_festschreiben($f,$b(...$z));
$b("ausgabe","2025-03-01","6300",1190,"V19","Entwurf");'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8044 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1; B=http://127.0.0.1:8044
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j.txt" -c "$T/$j.txt" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1.txt" -c "$T/$1.txt" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sq(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(",",$z),buch_abfrage($argv[1])->fetchAll()));' -- "$1"; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null
 [ -n "$3" ] && return; t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein k kai; rein m mia ohne; rein u ute ohne; rein o tom ohne
ko(){ sq "select id from konten where nummer='$1'"; }
tk=$(tok k /admin/buchen.php); tm=$(tok m /admin/buchen.php); tu=$(tok u /admin/buchen.php)
alle(){ local s; for s in auswertungen umsatzsteuer gewinn euer anschaffungen; do req $1 /admin/$s.php; done; }
ok "Seiten und Rechte" "$(alle k)$(alle u)$(alle o)$(req x /admin/euer.php)" "200 200 200 200 200 200 200 200 200 200 403 403 403 403 403 303 /admin/anmelden.php"
ok "Uebersicht meldet Fehlendes" "$(req u /admin/auswertungen.php)$(hat 'Ein Kauf fehlt')$(hat 'aria-current="true">Auswertungen')" "200 jaja"
ok "Umsatzsteuer: Jahr und Quartal" "$(req u '/admin/umsatzsteuer.php?jahr=2025')$(hat 'Überfällig')$(req u '/admin/umsatzsteuer.php?zeit=2025-Q1')$(hat '1.000 <span class="kz">81')$(hat '190,00</td>')$(hat '19,00 <span class="kz">66')$(hat '171,00 <span class="kz">83')$(hat 'Ein Entwurf fehlt')$(hat 'Zusammenfassende Meldung')$(hat 'value="abgegeben"')$(req u '/admin/umsatzsteuer.php?zeit=2099-Q1')" "200 ja200 jajajajajajanein303 /admin/umsatzsteuer.php?jahr=$(date +%Y | sed 's/20[3-9][0-9]\|202[789]/2026/')"
ok "Buchungen hinter einer Zeile" "$(req u '/admin/umsatzsteuer.php?zeit=2025-Q1&kz=81')$(hat '&lt;b&gt;Auftrag')$(hat '<b>Auftrag')$(req u '/admin/umsatzsteuer.php?zeit=2025-Q1&kz=steuer-81')$(req u '/admin/euer.php?jahr=1&kz=150')$(hat 'Miete Januar')$(hat 'Papier')" "200 janein200 200 janein"
melden(){ req $1 '/admin/umsatzsteuer.php?zeit=2025-Q1' -d "csrf=$2&firma=1&aktion=abgegeben&gesehen=$3"; }
req m '/admin/umsatzsteuer.php?zeit=2025-Q1' >/dev/null; G=$(grep -o 'name="gesehen" value="[^"]*"' "$T/out" | cut -d'"' -f4)
ok "Abgegeben: nur mit Recht, nur mit gesehenen Werten" "$(melden u $tu $G)$(melden m falsch $G)$(melden m $tm x)$(hat 'gerade geändert')$(melden m $tm $G)$(sq 'select zeitraum,wer from ustmeldungen')$(req u '/admin/umsatzsteuer.php?jahr=2025')$(hat 'Abgegeben')" "403 403 200 ja303 /admin/umsatzsteuer.php?jahr=20252025-Q1,mia@example.com200 ja"
ok "danach geaendert" "$(req m /admin/buchung.php?id=6 -d "csrf=$tm&firma=1&aktion=festschreiben&stand=$(curl -s -b "$T/m.txt" "$B/admin/buchung.php?id=6" | grep -o 'name="stand" value="[^"]*"' | cut -d'"' -f4)" >/dev/null)$(req u '/admin/umsatzsteuer.php?zeit=2025-Q1')$(hat 'berichtigte Anmeldung')" "200 ja"
ang(){ req $1 '/admin/umsatzsteuer.php?jahr=2025' -d "csrf=$2&firma=1&aktion=angaben&$3"; }
ok "Angaben nur die Leitung" "$(ang m $tm 'turnus=monat')$(ang k $tk 'turnus=x')$(ang k $tk 'turnus=monat&dauerfrist=1&sonder=x')$(hat 'Betrag wie 150,00')$(ang k $tk 'turnus=monat&dauerfrist=1&sonder=50')$(sq 'select jahr,turnus,dauerfrist,sonder from ustangaben')" "403 200 200 ja303 /admin/umsatzsteuer.php?jahr=20252025,monat,1,5000"
KAUF="id=neu&kauf=3&konto=$(ko 1400)"
anl(){ req $1 "/admin/anschaffungen.php?$KAUF" -d "csrf=$2&firma=1&aktion=speichern&name=Schrank&datum=2025-04-15&$3"; }
ok "Anschaffung aufnehmen nur die Leitung" "$(req u "/admin/anschaffungen.php?$KAUF")$(req u /admin/anschaffungen.php)$(hat 'Schrank')$(anl m $tm 'kosten=2000&methode=linear&jahre=5')$(req k "/admin/anschaffungen.php?$KAUF")$(hat 'value="2.000,00"')$(anl k $tk 'kosten=2000,01&methode=linear&jahre=5')$(hat 'noch 2.000,00 € frei')$(anl k $tk 'kosten=2000&methode=linear&jahre=')$(anl k $tk 'kosten=2000&methode=linear&jahre=5')" "303 /admin/anschaffungen.php200 ja403 200 ja200 ja200 303 /admin/anschaffungen.php"
ab(){ req $1 "/admin/anschaffungen.php?jahr=$3" -d "csrf=$2&firma=1&aktion=abschreiben"; }
ok "Abschreibung als Entwurf, der Reihe nach" "$(req u '/admin/euer.php?jahr=1')$(hat 'Eine Abschreibung fehlt')$(ab m $tm 1)$(ab k $tk 2)$(hat 'fehlen noch Abschreibungen')$(ab k $tk 1)$(sq "select b.datum,b.status,konto_nummer,soll,haben from zeilen join buchungen b on b.id=zeilen.buchung join abschreibungen a on a.buchung=b.id")" "200 ja403 200 ja303 /admin/anschaffungen.php?jahr=12025-12-31,entwurf,6500,30000,0|2025-12-31,entwurf,1400,0,30000"
ok "gebucht: gesperrt, Abgang" "$(req k '/admin/anschaffungen.php?id=1')$(hat 'value="speichern"')$(hat 'value="loeschen"')$(req k '/admin/anschaffungen.php?id=1' -d "csrf=$tk&firma=1&aktion=abgang&abgang=2025-06-01")$(hat 'schon gebucht')$(req k '/admin/anschaffungen.php?id=1' -d "csrf=$tk&firma=1&aktion=abgang&abgang=x")$(hat 'ein Datum')$(req k '/admin/anschaffungen.php?id=1' -d "csrf=$tk&firma=1&aktion=abgang&abgang=2026-03-05")$(req u '/admin/anschaffungen.php?jahr=2')$(hat '1.600,00')" "200 neinnein200 ja200 ja303 /admin/anschaffungen.php200 ja"
ok "EUER und Jahreswechsel" "$(req u '/admin/euer.php?jahr=1')$(hat '<td>39</td>')$(hat 'Rund um den Jahreswechsel')$(hat 'value="zuordnen"')$(req u '/admin/euer.php?jahr=1' -d "csrf=$tu&firma=1&aktion=zuordnen&buchung=4&gilt=2")$(req m '/admin/euer.php?jahr=1' -d "csrf=$tm&firma=1&aktion=zuordnen&buchung=1&gilt=2")$(req m '/admin/euer.php?jahr=1' -d "csrf=$tm&firma=1&aktion=zuordnen&buchung=4&gilt=2")$(sq 'select * from euerjahre')$(req u '/admin/euer.php?jahr=2')$(hat '500,00 <span class="kz">150')$(hat '<td>39</td>')" "200 jajanein403 303 /admin/euer.php?jahr=1#wechsel303 /admin/euer.php?jahr=1#wechsel4,2200 janein"
ok "Gewinn mit Vorjahr" "$(req u '/admin/gewinn.php?jahr=1')$(hat 'Nach Monaten')$(hat 'Änderung')$(req u '/admin/gewinn.php?jahr=1&zeit=2025-02')$(hat '1.000,00')$(hat 'Nach Monaten')$(req u '/admin/gewinn.php?jahr=2')$(hat 'Änderung')" "200 janein200 janein200 ja"
ok "Zeilen festlegen, Verlauf lesbar" "$(req k "/admin/kontenplan.php?id=$(ko 6000)")$(hat 'value="150" selected')$(req k '/admin/steuerschluessel.php?id=1')$(hat 'value="66" selected')$(req k /admin/buchverlauf.php)$(hat 'Umsatzsteuer als abgegeben vermerkt')$(hat 'Voranmeldung: Jeden Monat')$(hat 'Gleichmäßig über die Nutzungsdauer')" "200 ja200 ja200 jajaja"
wait $A; grep -v "^Ende" regeln.txt; grep -q "^Ende" regeln.txt || echo "FEHL regeln.txt bricht ab"
echo "--- PHP-Fehler:"; cat "$T/php.log" 2>/dev/null; echo fertig
