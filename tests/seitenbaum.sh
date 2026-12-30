S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test14"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public werkzeuge "$T/"; cd "$T"
"$D/php.exe" -r '$z=["leistungen"=>"","webdesign"=>"leistungen","shops"=>"webdesign","shop-klein"=>"shops","shop-mini"=>"shop-klein","shop-gross"=>"shops","pflege"=>"leistungen","hosting"=>"pflege","kontakt2"=>"startseite"]; $s=file_get_contents("public/design/seiten.php"); $n=""; foreach($z as $k=>$u){ copy("public/design/seiten/impressum.php","public/design/seiten/$k.php"); $n.="    \"$k\" => [\"name\" => \"".ucfirst($k)."\", \"adresse\" => \"$k\"".($u?", \"unter\" => \"$u\"":"")."],\n"; } file_put_contents("public/design/seiten.php",str_replace("\n];","\n$n];",$s));'
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,rechte) VALUES(?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",["rita@example.com","Rita",$h,time(),"redakteur"]);'
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8018 -t public "$WSMB_ROUTER" >/dev/null 2>&1 & SV=$!; trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8018
t=$(curl -s -c "$T/r" $B/admin/anmelden.php | grep -o 'name="csrf" value="[^"]*"' | cut -d'"' -f4); curl -s -o /dev/null -b "$T/r" -c "$T/r" -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" $B/admin/anmelden.php
curl -s -b "$T/r" $B/admin/seiten.php > "$T/out"
ok "Baum: Ebene und Klappmenue je Seite" "$("$D/php.exe" -r '$d=new DOMDocument; @$d->loadHTML(file_get_contents($argv[1])); $x=new DOMXPath($d); foreach($x->query("//a[@class=\"zeile\"]") as $a) echo substr(strrchr($a->getAttribute("href"),"="),1),$x->evaluate("count(ancestor::ul)",$a)-1,$x->evaluate("count(ancestor::details[@class=\"tiefer\"])",$a)?"v":""," ";' "$T/out")" "startseite0 ueber-uns1 neuigkeiten1 downloads1 termine1 kundenbereich1 kontakt1 impressum1 datenschutz1 leistungen1 webdesign2 shops3v shop-klein4v shop-mini5v shop-gross4v pflege2 hosting3v kontakt21 "
ok "Anzahl im Klappmenue" "$(grep -oE '[0-9]+ weitere Unterseiten?' "$T/out" | tr '\n' ',')" "4 weitere Unterseiten,1 weitere Unterseite,"
ok "nur Startseite mit Haus" "$(grep -c 'M4 11l8-7 8 7' "$T/out")" 1
pr(){ "${P[@]}" werkzeuge/design-pruefen.php 2>&1; }
ok "Pruefbefehl zufrieden" "$(pr | tail -1)" "Keine Fehler, 18 Seiten geprüft."
cp public/design/seiten.php "$T/gut"; sed -i 's/"unter" => "pflege"/"unter" => "gibtsnicht"/' public/design/seiten.php; ok "unbekannte Oberseite" "$(pr | grep -c 'hosting.*unter')" 1
cp "$T/gut" public/design/seiten.php; sed -i 's/"adresse" => "leistungen"/&, "unter" => "shop-mini"/' public/design/seiten.php; ok "Kreis erkannt" "$(pr | grep -c 'stimmt die Angabe')" 1
cp "$T/gut" public/design/seiten.php; cat "$T/php.log" 2>/dev/null; [ -n "$HALTEN" ] && { trap - EXIT; echo $SV > "$T/pid"; }; echo fertig
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
