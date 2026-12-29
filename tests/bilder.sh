S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test6"; mkdir -p "$T/f"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","Chef Beispiel","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","Rita Beispiel","redakteur",null]] as [$m,$n,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$n,$h,time(),$r,$t]);
$f=$argv[1]; $b=imagecreatetruecolor(3000,1500); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");
$p=imagecreatetruecolor(300,120); imagesavealpha($p,true); imagefill($p,0,0,imagecolorallocatealpha($p,0,0,0,127)); imagefilledellipse($p,60,60,100,100,imagecolorallocate($p,20,90,160)); imagepng($p,"$f/logo.png");
file_put_contents("$f/boese.jpg","<?php echo 1;"); file_put_contents("$f/svg.png","<svg onload=alert(1)>"); copy("$f/logo.png","$f/misch.png"); file_put_contents("$f/misch.png","GEHEIM-ANHANG",FILE_APPEND);
$exif="Exif\0\0"."MM\0*\0\0\0\x08"."\0\x01"."\x01\x12\0\x03\0\0\0\x01\0\x06\0\0"."\0\0\0\0"; $j=file_get_contents("$f/foto.jpg"); file_put_contents("$f/hochkant.jpg",substr($j,0,2)."\xff\xe1".pack("n",strlen($exif)+2).$exif.substr($j,2));
$h="\x89PNG\r\n\x1a\n"; $d="IHDR".pack("NN",30000,30000)."\x08\x02\0\0\0"; file_put_contents("$f/bombe.png",$h.pack("N",13).$d.pack("N",crc32($d)));' -- "$T/f"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -d upload_max_filesize=20M -d post_max_size=30M -S localhost:8011 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://localhost:8011
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
for p in medien firmendaten suchmaschinen design bild einstellungen; do ok "ohne Login: $p" "$(req x /admin/$p.php)" "303 /admin/anmelden.php"; done
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php)
C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null
ok "Redakteurin: Medien und Einstellungen ja, Design nein" "$(req r /admin/medien.php)$(req r /admin/einstellungen.php)$(req r /admin/design.php)" "200 200 403 "
t=$(tok r /admin/medien.php); up(){ local a=(); for f in "$@"; do a+=(-F "bilder[]=@$T/f/$f"); done; req r /admin/medien.php -F csrf=$t -F aktion=hochladen "${a[@]}"; }
ok "zwei Bilder hochladen" "$(up foto.jpg logo.png)$(sql 'select count(*) from medien')" "303 /admin/medien.php2"
ok "Hochkant-Foto gedreht" "$(up hochkant.jpg)$(sql 'select breite from medien where id=3')" "303 /admin/medien.php1500"
ok "falsche Dateien abgelehnt" "$(up boese.jpg svg.png bombe.png)$(grep -o 'class="meldung fehler"' "$T/out" | wc -l | tr -d ' ')$(sql 'select count(*) from medien')" "200 33"
echo "misch: $(up misch.png) $(grep -o "meldung fehler[^<]*" "$T/out")"; M=$(sql "select datei from medien where id=4"); ok "angehaengter Code entfernt" "$(grep -c GEHEIM "$T/daten/medien/$M-gross.webp")$(ls "$T/daten/medien" | grep -vc '\.webp$')" 00
F=$(sql "select datei from medien where id=1"); ok "Bild oeffentlich als WebP" "$(curl -s -o "$T/o.webp" -w '%{http_code} %{content_type}' "$B/bild.php?d=$F&g=gross")$("$D/php.exe" -r 'echo " ".getimagesize($argv[1])[0];' "$T/o.webp")" "200 image/webp 2000"
ok "Pfadtricks abgelehnt" "$(req x '/bild.php?d=../website.sqlite')$(req x "/bild.php?d=$F&g=../x")$(req x '/bild.php?d[]=1')" "404 404 404 "
ok "zu grosse Uebertragung" "$(head -c 32000000 /dev/zero > "$T/f/riesig.jpg"; up riesig.jpg)$([ "$(hat 'zusammen zu groß')$(hat '413 Request Entity Too Large')" = neinnein ] && echo nein || echo ja)" "413 ja" # ab PHP 8.6 lehnt schon der Testserver ab
req r "/admin/bild.php?id=1" -d "csrf=$t&aktion=speichern&name=Foto&alt=Ein+%3Cb%3EHaus" >/dev/null
ok "freies Bild loeschen" "$(req r '/admin/bild.php?id=4' -d "csrf=$t&aktion=loeschen")$(ls "$T/daten/medien" | grep -c $M)" "303 /admin/medien.php0"
ta=$(tok a /admin/design.php); ok "Logo und Symbol" "$(req a /admin/design.php -d "csrf=$ta&logo=2&symbol=1")$(sql "select wert from einstellungen where schluessel='logo'")" "303 /admin/design.php2"
ok "Logo nicht loeschbar" "$(req r /admin/bild.php?id=2 -d "csrf=$t&aktion=loeschen")$(hat "Wird verwendet")$(sql "select count(*) from medien where id=2")" "200 ja1"
ok "erfundenes Logo" "$(req a /admin/design.php -d "csrf=$ta&logo=99&symbol=1")$(hat "gibt es nicht mehr")" "200 ja"
ok "Firmendaten lassen Design in Ruhe" "$(req a /admin/firmendaten.php -d "csrf=$ta&firmenname=Neu")$(sql "select wert from einstellungen where schluessel in ('logo','symbol','firmenname') order by wert")" "303 /admin/firmendaten.php1,2,Neu"
req x / >/dev/null; ok "Logo und Symbol auf der Startseite" "$(hat 'class="logo"')$(hat '<link rel="icon" type="image/png"')$(hat 'apple-touch-icon')" jajaja
ok "Symbol ist ein quadratisches PNG" "$(curl -s -o "$T/s.png" -w '%{http_code} %{content_type}' "$B/bild.php?d=$F&g=symbol")$("$D/php.exe" -d extension_dir="$D/ext" -d extension=gd -r '$i=getimagesize($argv[1]); $b=imagecreatefrompng($argv[1]); echo " $i[0]x$i[1] ",imagecolorat($b,96,2)>>24,"/",imagecolorat($b,96,96)>>24;' "$T/s.png")" "200 image/png 192x192 127/0"
ok "Symbol nicht loeschbar" "$(req r /admin/bild.php?id=1 -d "csrf=$t&aktion=loeschen")$(hat "Symbol im Browser-Tab")" "200 ja"
ok "Symbol entfernen, Seite ohne Symbol" "$(req a /admin/design.php -d "csrf=$ta&logo=2&symbol=")$(req x /)$(hat 'rel="icon"')" "303 /admin/design.php200 nein"
ok "keine Farben mehr im Backend" "$(req a /admin/design.php)$(grep -ci farbe "$T/out")" "200 0"
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
