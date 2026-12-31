# Übergabe an das Steuerbüro: DATEV-Datei nachrechnen (uebergabe.php), dann Seiten, Paket, Liste und Rechte.
S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test45"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_GITHUB=aus; P=("$D/php.exe" -d date.timezone=Europe/Berlin -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip -d extension=exif)
mkdir regeln
WSMB_DATEN="$T/regeln" "${P[@]}" -d error_log="$T/php.log" -d display_errors=1 tests/uebergabe.php > regeln.txt 2>&1 & A=$!
export WSMB_DATEN="$T/daten"
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["kai",1,""],["mia",0,"buchhaltung,festschreiben,herunterladen"],["ute",0,"buchhaltung"],["tom",0,"kunden"]] as [$n,$l,$b]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,leitet_team,rechte) VALUES(?,?,?,?,?,?,?,?)",["$n@example.com",$n,$h,time(),"redakteur",$l?"GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ":null,$l,$b]);
abfrage("INSERT INTO einstellungen(schluessel,wert) VALUES(\x27rechte_redakteur\x27,?),(\x27firmenname\x27,\x27Test\x27)",["kunden,rechnungen,buchhaltung,festschreiben,hochladen,herunterladen"]);
file_put_contents(getenv("WSMB_DATEN")."/letzter-lauf.txt",date("Y-m-d")); function benutzer(){return ["email"=>"x"];}
$n=0; foreach(["bilanz","euer"] as $art){ $f=firma_anlegen("<i>".$art,["beginn"=>"2024-01-01","ende"=>"2024-12-31","gewinn"=>$art,"umsatzsteuer"=>"klein","versteuerung"=>"soll"],true);
$k=array_column(buchkonten($f),"id","nummer");
foreach([["einnahme","2024-02-01","4000",100000,"Auftrag"],["ausgabe","2024-02-02","6300",30000,"Papier"]] as [$a,$tag,$konto,$cent,$text]){ $n++; [$id,$x]=buchung_speichern($f,null,["art"=>$a,"datum"=>$tag,"belegdatum"=>$tag,"belegnummer"=>"","text"=>$text,"konto"=>$k[$konto],"geldkonto"=>$k["1800"],"betrag"=>$cent,"steuer"=>0],"t$n"); if($x) exit(reset($x)); buchung_festschreiben($f,$id);}
foreach(array_keys(buchmonate($f)) as $i=>$m) if($i<11||$art==="euer") monat_sperren($f,$m); }'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d opcache.enable=0 -S 127.0.0.1:8046 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1; B=http://127.0.0.1:8046
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j.txt" -c "$T/$j.txt" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1.txt" -c "$T/$1.txt" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sq(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo implode("|",array_map(fn($z)=>implode(",",$z),buch_abfrage($argv[1])->fetchAll()));' -- "$1"; }
rein(){ local t; t=$(tok "$1" /admin/anmelden.php); req "$1" /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null
 [ -n "$3" ] && return; t=$(tok "$1" /admin/bestaetigen.php); req "$1" /admin/bestaetigen.php -d "csrf=$t&code=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));')" >/dev/null; }
rein k kai; rein m mia ohne; rein u ute ohne; rein o tom ohne
tk=$(tok k /admin/buchen.php); tm=$(tok m /admin/buchen.php); tu=$(tok u /admin/buchen.php); U=/admin/uebergabe.php?jahr=1; B2=/admin/steuerbuero.php
inhalt(){ "${P[@]}" -r '$z=new ZipArchive; if($z->open($argv[1])!==true) exit("kein ZIP"); if(isset($argv[2])) echo $z->getFromName($argv[2]); else for($i=0;$i<$z->numFiles;$i++) echo $z->getNameIndex($i)," ";' -- "$T/out" $1; }
ok "Seiten und Rechte" "$(for j in k m u o; do req $j $U; req $j $B2; done)$(req x $U)" "200 200 200 403 403 403 403 403 303 /admin/anmelden.php"
ok "Menue zeigt die Uebergabe nur mit Recht" "$(req m /admin/auswertungen.php)$(hat 'uebergabe.php')$(req u /admin/auswertungen.php)$(hat 'uebergabe.php')$(req k /admin/bucheinrichtung.php)$(hat 'steuerbuero.php')" "200 ja200 nein200 ja"
ok "Uebersicht" "$(req m $U)$(hat 'Feste Buchungen')$(hat 'Nicht dabei')$(hat 'fehlen noch Angaben')$(hat 'value="pruefung"')$(hat 'name="umfang"')$(req k $U)$(hat 'value="pruefung"')" "200 jajajaneinnein200 ja"
paket(){ req $1 "$U$4" -d "csrf=$2&firma=1&aktion=$3&$5"; }
ok "Ohne Recht oder falsches Formular" "$(paket u $tu steuerbuero)$(paket m $tm pruefung)$(paket k falsch steuerbuero)$(sq 'select count(*) from uebergaben')" "403 403 403 0"
ok "Paket ohne DATEV" "$(paket m $tm steuerbuero)$(grep -io 'filename=.*zip' "$T/h")$(inhalt)$(ls "$T/daten" | grep -c uebergabe)" "200 filename=\"Steuerbuero-2024.zipListen/Buchungen.csv Listen/Buchungen.xlsx Listen/Konten.csv Listen/Konten.xlsx Listen/Offene-Rechnungen.csv Listen/Offene-Rechnungen.xlsx Lies-mich.txt 0"
ok "Leerer Monat" "$(paket m $tm steuerbuero '&zeit=2024-05')$(hat 'keine festen Buchungen')$(sq 'select count(*) from uebergaben')" "200 ja1"
sp(){ req $1 $B2 -d "csrf=$2&firma=1&aktion=speichern&berater=$3&mandant=12&laenge=4&rahmen=04&steuer=fertig"; }
ok "Angaben speichern" "$(sp m $tm 29098)$(sp k $tk 12)$(hat 'Bitte 4 bis 7 Ziffern')$(sq 'select count(*) from steuerbuero')$(sp k $tk 29098)$(sq 'select berater,mandant,laenge,rahmen,steuer from steuerbuero')" "403 200 ja0303 ${B2}29098,12,4,04,fertig"
ok "Fehlende Konten mit Link" "$(req k $U)$(hat 'Konto 1800')$(hat 'kontenplan.php?id=')$(req m $U)$(hat 'Konto 1800')$(hat 'kontenplan.php?id=')" "200 jaja200 janein"
ok "Liste herunterladen" "$(req k "$B2?liste=1")$(hat 'Konto;1800;Bank;;;')$(hat 'Steuerschlüssel;V19;')$(req m "$B2?liste=1")" "200 jaja403 "
req k "$B2?liste=1" >/dev/null; sed 's/^\(Konto;\([0-9]*\);.*\);;;/\1;;\2;/' "$T/out" > "$T/liste.csv"; printf 'Art;Nummer;Gilt ab;Nummer beim Steuerbüro;Automatik\nKonto;1800;;<b>;\n' > "$T/falsch.csv"
ein(){ req $1 $B2 -F "csrf=$2" -F firma=1 -F aktion=einlesen -F "liste=@$(cygpath -m "$T/$3")"; }
ok "Liste einlesen" "$(ein m $tm liste.csv)$(ein k $tk falsch.csv)$(hat 'Es wurde nichts eingelesen')$(sq "select count(*) from konten where fremdnummer<>''")$(ein k $tk liste.csv)$(sq "select count(*)=(select count(*) from konten where firma=1) from konten where fremdnummer=nummer")" "403 200 ja0303 ${B2}1"
ok "Einzeln aendern" "$(req k /admin/kontenplan.php?id=1)$(hat 'name="automatik"')$(req k /admin/steuerschluessel.php?id=1)$(hat 'name="datev"')$(id=$(sq "select id from konten where firma=1 and nummer='4000'"); req k "/admin/kontenplan.php?id=$id" -d "csrf=$tk&firma=1&aktion=speichern&nummer=4000&name=Erl&einordnung=ertrag%7CUmsatzerl%C3%B6se&steuer=&fremdnummer=4400&automatik=U19&aktiv=1" >/dev/null; sq "select fremdnummer,automatik from konten where id=$id")" "200 ja200 ja4400,U19"
ok "Zweites Paket mit DATEV" "$(req k $U)$(hat 'schon etwas übergeben')$(hat 'value="neu" disabled')$(hat '>Dabei<')$(paket k $tk steuerbuero '&zeit=2024-02' umfang=alles)$(grep -io 'filename=.*zip' "$T/h")$(inhalt | grep -o 'DATEV/[^ ]*' | tr '\n' ' ')$(inhalt DATEV/EXTF_Buchungsstapel_2024-02.csv | tail -2 | cut -d';' -f1,2,7-10 | tr -d '\r' | tr '\n' '|')" "200 jajaja200 filename=\"Steuerbuero-2024-02-01-bis-2024-02-29.zipDATEV/EXTF_Buchungsstapel_2024-02.csv DATEV/EXTF_Kontenbeschriftungen.csv 1000,00;\"S\";1800;4400;\"0040\";0102|300,00;\"S\";6300;1800;;0202|"
ok "Nichts Neues" "$(paket k $tk steuerbuero '' umfang=neu)$(hat 'kam nichts dazu')" "200 ja"
ok "Paket fuer die Pruefung" "$(paket k $tk pruefung '&zeit=2024-02')$(grep -io 'filename=.*zip' "$T/h")$(inhalt | grep -o 'Listen/[VP][^ ]*csv' | tr '\n' ' ')$(inhalt Lies-mich.txt | grep -c 'Alle Prüfsummen')" "200 filename=\"Pruefung-2024.zipListen/Pruefsummen.csv Listen/Verlauf.csv 1"
"${P[@]}" -r 'require "public/app/bootstrap.php"; function benutzer(){return ["email"=>"x"];} $k=array_column(buchkonten(1),"id","nummer"); buch_abfrage("update monate set gesperrt=0 where jahr=1"); [$id,$x]=buchung_speichern(1,null,["art"=>"ausgabe","datum"=>"2024-02-05","belegdatum"=>"2024-02-05","belegnummer"=>"","text"=>"Spät","konto"=>$k["6300"],"geldkonto"=>$k["1800"],"betrag"=>500,"steuer"=>0],"spaet"); buchung_festschreiben(1,$id);'
ok "Hinweis auf Spaeteres" "$(req k $U)$(hat 'Nach einer Übergabe kam etwas dazu')$(hat 'value="neu" checked')$(req m /admin/auswertungen.php)$(hat 'kam etwas dazu')$(paket k $tk steuerbuero '' umfang=neu)$(req k $U)$(hat 'Nach einer Übergabe kam etwas dazu')$(sq 'select anzahl,datev from uebergaben order by id desc limit 1')" "200 jaja200 ja200 200 nein1,1"
ok "Verlauf und Protokoll" "$(req k /admin/buchverlauf.php)$(hat "Paket für: Steuerbüro")$(req k /admin/buchverlauf.php?seite=2 >/dev/null; hat "Beraternummer: 29098")$("${P[@]}" -r 'require "public/app/bootstrap.php"; echo abfrage("select count(*) from protokoll where aktion like ?",["Paket aus der Buchhaltung%"])->fetchColumn();')" "200 jaja4"
wait $A; grep -v "^Ende" regeln.txt; grep -q "^Ende" regeln.txt || echo "FEHL regeln.txt bricht ab"
echo "--- PHP-Fehler:"; cat "$T/php.log" 2>/dev/null; echo fertig
