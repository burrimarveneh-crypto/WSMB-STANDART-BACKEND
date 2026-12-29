S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test11"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8016 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8016
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
U='Mozilla/5.0 (Windows NT 10.0) Firefox/140'; H='/admin/seite.php?seite=startseite'
for p in seiten seite bildauswahl; do ok "ohne Login: $p" "$(req x /admin/$p.php)" "303 /admin/anmelden.php"; done
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; r=$(tok r /admin/konto.php)
ok "Seiten kommen aus dem Design" "$(req r /admin/seiten.php)$(hat 'Startseite')$(hat '/ueber-uns')$(hat 'Neue Seite')" "200 jajanein"
ok "nichts zu Layout oder Menü" "$(req r "$H")$(grep -cE 'name="(vorlage|menue|adresse|sichtbar|inhalt)' "$T/out")" "200 0"
ok "alte Adressen weg" "$(ls public/admin | grep -cE "seite-neu|^vorschau")" 0
ok "unbekannte Seite" "$(req r '/admin/seite.php?seite=xx')$(req r '/admin/seite.php?seite[]=x')" "303 /admin/seiten.php303 /admin/seiten.php"
req x / >/dev/null; ok "Startseite: Titel, Bild, aktives Menü" "$(hat '<title>Pizzeria Roma</title>')$(hat '/design/bilder/beispiel.webp')$(hat '<a href="/" aria-current')" jajaja
req x /ueber-uns >/dev/null; ok "Unterseite: Titel aus dem Namen" "$(hat 'Über uns – Pizzeria Roma</title>')$(req x /Ueber-Uns/)" "ja301 /ueber-uns"
ok "404 und Pfadtricks" "$(req x /gibt-es-nicht)$(hat 'Seite nicht gefunden')$(req x /a/b)$(req x '/%2e%2e%2fapp')$(req x /%00)" "404 ja404 404 404 "
ok "Titel und SEO speichern" "$(req r "$H" -d "csrf=$r&aktion=speichern&titel=Beste+%3Cb%3EPizza&beschreibung=Lecker&google=1")$(req x /)$(hat '<title>Beste &lt;b&gt;Pizza – Pizzeria Roma</title>')$(hat 'content="Lecker"')" "303 ${H}200 jaja"
ok "Firmenname nicht doppelt" "$(req r "$H" -d "csrf=$r&aktion=speichern&titel=Pizzeria+Roma+Berlin&google=1")$(req x /)$(hat '<title>Pizzeria Roma Berlin</title>')" "303 ${H}200 ja"
ok "zu lang, ohne CSRF" "$(req r "$H" -d "csrf=$r&aktion=speichern&titel=$(printf 'a%.0s' {1..101})")$(hat 'aria-invalid')$(req r "$H" -d "aktion=speichern&titel=x")" "200 ja403 "
sql "insert into einstellungen values('indexierbar','1')" >/dev/null
req r '/admin/seite.php?seite=ueber-uns' -d "csrf=$r&aktion=speichern&titel=" >/dev/null
ok "eine Seite von Google ausnehmen" "$(req x /ueber-uns)$(hat 'noindex')$(grep -ci 'x-robots-tag: noindex' "$T/h")$(req x /)$(hat 'noindex')$(hat 'rel="canonical"')" "200 ja1200 neinja"
"${P[@]}" -r '$_SERVER["HTTP_HOST"]="a.de"; require "public/app/bootstrap.php"; require "public/app/frontend.php"; sitemap_ausgeben();' > "$T/out"; ok "Sitemap ohne ausgenommene Seite" "$(grep -c '<loc>' "$T/out")$(hat ueber-uns)" 7nein
req r /admin/bildauswahl.php -F csrf=$r -F "bilder[]=@$T/foto.jpg" >/dev/null
ok "Bild ändern" "$(req r "$H" -d "csrf=$r&aktion=bild&platz=titelbild&bild=1")$(req x /)$(hat '/bild.php?d=')$(hat 'beispiel.webp')" "303 ${H}#medien200 janein"
ok "benutztes Bild geschützt" "$(req r '/admin/bild.php?id=1' -d "csrf=$r&aktion=loeschen")$(hat 'Seite „Startseite“: Titelbild')" "200 ja"
ok "falsches Bild, falscher Platz" "$(req r "$H" -d "csrf=$r&aktion=bild&platz=titelbild&bild=99")$(hat 'gibt es nicht mehr')$(req r "$H" -d "csrf=$r&aktion=bild&platz=logo&bild=1")$(sql 'select count(*) from seitenmedien')" "200 ja200 1"
ok "Bild löschen" "$(req r "$H" -d "csrf=$r&aktion=bild-loeschen&platz=titelbild")$(req x /)$(hat '<img')$(sql 'select count(*) from medien')" "303 ${H}#medien200 nein1"
ok "Original wiederherstellen" "$(req r "$H" -d "csrf=$r&aktion=bild-original&platz=titelbild")$(req x /)$(hat 'beispiel.webp')" "303 ${H}#medien200 ja"
ok "bisher nichts gezählt (curl ist kein Mensch)" "$(sql 'select count(*) from besuche')" 0
b(){ curl -s -o /dev/null -A "$1" "${@:3}" "$B$2"; }
b "$U" /; b "$U" /; b "$U zwei" /; b "$U" /ueber-uns; b 'Mozilla/5.0 (compatible; Googlebot/2.1)' /; b "$U" / -H 'Sec-Purpose: prefetch'; b "$U" / -I; b "$U" /gibt-es-nicht; b "$U" / -b "$T/r"
ok "Besucher und Aufrufe je Seite" "$(sql "select seite||besucher||aufrufe from besuche order by seite")" "startseite23,ueber-uns11"
ok "eigene Geräte markiert" "$(grep -c 'nicht_zaehlen' "$T/r")" 1
ok "keine IP und kein Browser gespeichert" "$(sql "select count(*) from besucher_heute where kennung like '%127%0%1%' and length(kennung)<>64 or kennung like '%Mozilla%'")$(sql 'select length(kennung) from besucher_heute limit 1')" 064
ok "Besucher bekommen kein Cookie" "$(curl -s -D - -o /dev/null -A "$U drei" "$B/" | grep -ci set-cookie)" 0
A=$(sql 'select salz from besucher_salz'); sql "update besucher_salz set tag='2020-01-01'; " >/dev/null; b "$U" /; ok "neuer Tag: Kennungen weg, neuer Zufallswert" "$(sql 'select count(*) from besucher_heute')$([ "$A" != "$(sql 'select salz from besucher_salz')" ] && echo neu)$(sql 'select count(*) from besucher_salz')" 2neu1
sql "insert into besuche values('startseite',date('now','localtime','-10 days'),100,1500),('startseite',date('now','localtime','-100 days'),1000,2000)" >/dev/null
z(){ req r "$H&zeitraum=$1" >/dev/null; grep -o '<dd>[^<]*' "$T/out" | tr -d '\n' | sed 's/<dd>/ /g'; }
TAG=$("$D/php.exe" -d date.timezone=Europe/Berlin -r 'echo ["So","Mo","Di","Mi","Do","Fr","Sa"][date("w",strtotime("-10 days"))],date(", d.m.",strtotime("-10 days"));'); MONAT=$("$D/php.exe" -d date.timezone=Europe/Berlin -r 'echo ["Januar","Februar","März","April","Mai","Juni","Juli","August","September","Oktober","November","Dezember"][date("n",strtotime("-100 days"))-1],date(" Y",strtotime("-100 days"));')
ok "Auswertung 7 Tage, 30 Tage, 12 Monate" "$(z 7)|$(z 30)|$(z jahr)" " 4 5 $("$D/php.exe" -d date.timezone=Europe/Berlin -r 'echo ["So","Mo","Di","Mi","Do","Fr","Sa"][date("w")],date(", d.m.");')| 104 1.505 $TAG| 1.104 3.505 $MONAT"
ok "Balken und Tabelle" "$(z 30 >/dev/null; grep -c '<g data-text' "$T/out")$(hat ': 100 Besucher, 1.500 Aufrufe')$(z jahr >/dev/null; grep -c '<g data-text' "$T/out")" 30ja12
ok "leere Auswertung, falscher Zeitraum" "$(req r "/admin/seite.php?seite=ueber-uns&zeitraum[]=x")$(z quatsch)" "200  104 1.505 $TAG"
sql "update medien set id=id" >/dev/null; seq 1 20 | xargs -P 8 -I{} curl -s -o /dev/null -A "$U p{}" "$B/ueber-uns"; ok "20 Besucher gleichzeitig" "$(sql "select besucher from besuche where seite='ueber-uns'")" 21
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
