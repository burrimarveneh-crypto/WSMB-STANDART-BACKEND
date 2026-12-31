# Jahresabschluss: zwei Beispieljahre (abschluss.php), dann Seiten, PDF und Rechte.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test44"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_GITHUB=aus; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip -d extension=exif)
mkdir regeln
WSMB_DATEN="$T/regeln" "${P[@]}" -d error_log="$T/php.log" -d display_errors=1 tests/abschluss.php > regeln.txt 2>&1 & A=$!
export WSMB_DATEN="$T/daten"
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["kai",1,""],["mia",0,"buchhaltung,festschreiben"],["ute",0,"buchhaltung"],["tom",0,"kunden"]] as [$n,$l,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team,rechte) VALUES(?,?,?,?,?,?,?,?)",["$n@example.com",$n,$h,time(),"redakteur",$l?"GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ":null,$l,$b]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27rechte_redakteur\x27,?),(\x27firmenname\x27,\x27Test\x27)",["kunden,rechnungen,buchhaltung,festschreiben,hochladen,herunterladen"]);
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d")); function benutzer(){return ["email"=>"x"];}
$n=0; foreach(["bilanz","euer"] as $art){ $f=firma_anlegen("<i>".$art,["beginn"=>"2024-01-01","ende"=>"2024-12-31","gewinn"=>$art,"umsatzsteuer"=>"klein","versteuerung"=>"soll"],true);
$k=array_column(buchkonten($f),"id","nummer");
foreach([["einnahme","2024-02-01","4000",100000,"Auftrag"],["ausgabe","2024-02-02","6300",30000,"Papier"]] as [$a,$tag,$konto,$cent,$text]){ $n++; [$id,$x]=buchung_speichern($f,null,["art"=>$a,"datum"=>$tag,"belegdatum"=>$tag,"belegnummer"=>"","text"=>$text,"konto"=>$k[$konto],"geldkonto"=>$k["1800"],"betrag"=>$cent,"steuer"=>0],"t$n"); if($x) exit(reset($x)); buchung_festschreiben($f,$id);}
foreach(array_keys(buchmonate($f)) as $i=>$m) if($i<11||$art==="euer") monat_sperren($f,$m); }'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8045 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1; B=http://127.0.0.1:8045
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j.txt" -c "$T/$j.txt" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1.txt" -c "$T/$1.txt" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sq(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(",",$z),buch_abfrage($argv[1])->fetchAll()));' -- "$1"; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null
 [ -n "$3" ] && return; t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein k kai; rein m mia ohne; rein u ute ohne; rein o tom ohne
tk=$(tok k /admin/buchen.php); tm=$(tok m /admin/buchen.php); tu=$(tok u /admin/buchen.php); J=/admin/jahresabschluss.php?jahr=1
alle(){ req $1 /admin/bilanz.php; req $1 /admin/jahresabschluss.php; req $1 /admin/abschlusspdf.php?jahr=1; }
"${P[@]}" -r 'require "public/app/bootstrap.php"; abfrage("UPDATE benutzer SET rechte=? WHERE email=?",["buchhaltung,festschreiben,herunterladen","mia@example.com"]);'
ok "Seiten und Rechte" "$(alle k)$(alle m)$(alle u)$(alle o)$(req x /admin/bilanz.php)" "200 200 200 200 200 200 200 200 403 403 403 403 303 /admin/anmelden.php"
ok "Bilanz" "$(req u '/admin/bilanz.php?jahr=1')$(hat 'Vorläufig')$(hat '>700,00</td>')$(hat 'Gewinn oder Verlust des Jahres')$(hat 'buchkonten.php?id=')$(hat 'Vorjahr')" "200 jajajajanein"
ok "Checkliste" "$(req u $J)$(hat 'Ein Monat ist noch offen')$(hat 'Eine Ausgabe hat keinen Beleg')$(hat 'value="abschliessen"')$(hat 'abschlusspdf.php')$(req k $J)$(hat 'value="abschliessen" disabled')$(hat 'value="abgrenzung"')" "200 jajaneinnein200 jaja"
zu(){ req $1 $J -d "csrf=$2&firma=1&aktion=abschliessen&$3"; }
G='geprueft[]=waren&geprueft[]=rueckstellungen&geprueft[]=abgrenzung'
ok "Abschliessen geht noch nicht" "$(zu k $tk "$G")$(hat 'Es fehlt noch etwas')$(sq 'select count(*) from abschluesse')" "200 ja0"
req k /admin/buchjahre.php -d "csrf=$tk&firma=1&aktion=sperren&monat=12" >/dev/null
ok "Dezember gesperrt" "$(sq 'select gesperrt from monate where id=12')" "1"
ok "nur die Leitung, nur bestaetigt" "$(zu m $tm "$G")$(zu k falsch "$G")$(zu k $tk 'geprueft[]=waren&geprueft[][]=x')$(hat 'Bitte bestätige alle Punkte')$(hat 'value="waren" aria-describedby="waren-hilfe" checked')$(sq 'select count(*) from abschluesse')" "403 403 200 jaja0"
ok "Abschliessen" "$(zu k $tk "$G")$(sq 'select fassung,uebertrag,wer from abschluesse')$(req u $J)$(hat 'Beim Abschluss noch offen')$(hat 'value="oeffnen"')$(hat 'andere Zeilen')$(req k $J)$(hat 'value="oeffnen"')" "303 ${J}1,5,kai@example.com200 janeinnein200 ja"
ok "PDF" "$(req k '/admin/abschlusspdf.php?id=1')$(head -c5 "$T/out")$(grep -io 'filename=.*pdf' "$T/h")$(req u '/admin/abschlusspdf.php?id=1')$(req k '/admin/abschlusspdf.php?id=9')" "200 %PDF-filename=\"Jahresabschluss-2024-Fassung-1.pdf403 303 /admin/jahresabschluss.php"
ok "Jahr ist zu" "$(req k '/admin/buchjahre.php')$(hat 'Abgeschlossen')$(hat 'value="oeffnen"')$(req k '/admin/buchjahre.php' -d "csrf=$tk&firma=1&aktion=oeffnen&monat=12&grund=x")$(hat 'ist abgeschlossen. Öffne')$(req k '/admin/buchjahre.php?id=1' -d "csrf=$tk&firma=1&aktion=speichern&gewinn=x" >/dev/null)$(sq 'select gewinn from jahre where id=1')" "200 janein200 jabilanz"
ok "Uebertrag nicht einzeln stornieren" "$(req k '/admin/buchung.php?id=5' -d "csrf=$tk&firma=1&aktion=stornieren" >/dev/null)$(sq 'select count(*) from buchungen where storno_zu=5')" "0"
auf(){ req $1 $J -d "csrf=$2&firma=1&aktion=oeffnen&grund=$3"; }
ok "Oeffnen mit Grund, alte Fassung bleibt" "$(auf m $tm x)$(auf k $tk '')$(hat 'warum du das Jahr')$(auf k $tk '<b>Beleg')$(req u $J)$(hat 'Frühere Fassungen')$(hat '&lt;b&gt;Beleg')$(sq 'select count(*) from buchungen where storno_zu=5')$(req k '/admin/abschlusspdf.php?id=1')" "403 200 ja303 ${J}200 jaja1200 "
ok "Zweite Fassung" "$(zu k $tk "$G")$(sq 'select fassung from abschluesse order by id')$(req k /admin/buchverlauf.php)$(hat 'Geschäftsjahr abgeschlossen')$(hat 'Fassung: 2')" "303 ${J}1|2200 jaja"
wait $A; grep -v "^Ende" regeln.txt; grep -q "^Ende" regeln.txt || echo "FEHL regeln.txt bricht ab"
echo "--- PHP-Fehler:"; cat "$T/php.log" 2>/dev/null; echo fertig
