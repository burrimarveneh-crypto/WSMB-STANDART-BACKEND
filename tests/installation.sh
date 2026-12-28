S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test7"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip)
"${P[@]}" -d error_log="$T/php.log" -S localhost:8014 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://localhost:8014
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | tee "$T/out" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
PW=langes-passwort-1
ok "frische Installation, neutrale Startseite" "$(req x /)$(hat 'Neue Website')$(LC_ALL=C grep -ci wsmb "$T/out")$(hat 'noindex')$(hat '/design/style.css?v=')" "200 ja0jaja"
t=$(tok a /admin/einrichten.php); ok "Logo und Schritt 1" "$(hat logo.webp)$(hat 'Schritt 1 von 3')$(hat 'WSMB-Digital</title>')" jajaja
req a /admin/einrichten.php -d "csrf=$t&name=Chef&email=chef@example.com&passwort=$PW&wiederholung=$PW&code=$(cat "$T/daten/einrichtungscode.txt")" >/dev/null
ok "Assistent erst nach 2FA" "$(req a /admin/willkommen.php)" "303 /admin/zwei-faktor.php"
t=$(tok a /admin/zwei-faktor.php); ok "Schritt 2" "$(hat 'Schritt 2 von 3')" ja
G=$(grep -o 'class="schluessel">[^<]*' "$T/out" | cut -d'>' -f2 | tr -d ' '); C=$("${P[@]}" -r 'require "public/app/zwei_faktor.php"; echo totp_code($argv[1], intdiv(time(),30));' -- "$G")
req a /admin/zwei-faktor.php -d "csrf=$t&aktion=einrichten&code=$C" >/dev/null
ok "Schritt 3 folgt" "$(req a /admin/)$(tok a /admin/willkommen.php >/dev/null; hat 'Schritt 3 von 3')" "303 /admin/willkommen.phpja"
t=$(tok a /admin/willkommen.php); ok "Firmenname ist Pflicht" "$(req a /admin/willkommen.php -d "csrf=$t&firmenname=")$(hat 'Bitte ausfüllen')" "200 ja"
ok "abschliessen" "$(req a /admin/willkommen.php -d "csrf=$t&firmenname=Pizzeria+Roma")$(req a /admin/)$(hat "Pizzeria Roma")" "303 /admin/200 ja"
ok "Assistent danach zu, alte Seiten weg" "$(req a /admin/willkommen.php)$(test -e public/admin/leistungen.php && echo da || echo weg)" "303 /admin/weg"
ok "Menue" "$(req a /admin/ >/dev/null; grep -oE "<a href=\"/admin/[a-z-]*(.php)?\"[^>]*>.*<span>[^<]+|<a href=\"/admin/[a-z-]*(.php)?\"[^>]*><span>[^<]+" "$T/out" | sed "s/.*>//" | tr "\n" ",")" "Mein Konto,Benutzer,Protokoll,System,Übersicht,Anfragen,Seiten,Analysen,Firmendaten,Rechtliches,Medien,Design,SEO,Einstellungen,"
ok "Google freigeben" "$(req a /admin/suchmaschinen.php -d "csrf=$t&indexierbar=1")$(req x /)" "303 /admin/suchmaschinen.php200 "
ok "dunkel einschalten" "$(req a /admin/einstellungen.php -d "csrf=$t&aktion=aussehen&darstellung=dunkel")$(req a /admin/ >/dev/null; hat "data-darstellung=\"dunkel\"")$(hat logo-dunkel)" "303 /admin/einstellungen.phpjaja"
ok "unsinnige Darstellung" "$(req a /admin/einstellungen.php -d "csrf=$t&aktion=aussehen&darstellung=x\"y")$(sql "select darstellung from benutzer")" "303 /admin/einstellungen.phpdunkel"
ok "Anmeldeseite: Geraet dunkel, fremde hell, Cookie-Unsinn hell" "$(curl -s -b darstellung=dunkel $B/admin/anmelden.php | grep -c "=.dunkel.")$(curl -s $B/admin/anmelden.php | grep -c "=.dunkel.")$(curl -s -b "darstellung=%22%3E" $B/admin/anmelden.php | grep -c "=.hell.")" 101
ok "Google frei" "$(hat noindex)$(curl -sI $B/ | grep -ci x-robots)" nein0
curl -s -D "$T/h" -o "$T/out" -H 'Host: test.hostingersite.com' $B/; ok "Testadresse bleibt gesperrt" "$(hat noindex)$(grep -ci x-robots "$T/h")" ja1
ok "Sicherung braucht Passwort" "$(req a /admin/system.php -d "csrf=$t&aktion=sichern&aktuell=falsch")$(hat 'Passwort ist falsch')" "200 ja"
mkdir -p "$T/daten/medien"; echo bild > "$T/daten/medien/a-gross.webp"
req a /admin/system.php -d "csrf=$t&aktion=sichern&aktuell=$PW" >/dev/null; cp "$T/out" "$T/s.zip"
ok "Sicherung vollstaendig" "$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); for($i=0;$i<$z->numFiles;$i++) echo $z->getNameIndex($i),";"; $z->extractTo($argv[2]);' -- "$T/s.zip" "$T/neu")" "website.sqlite;medien/a-gross.webp;"
ok "Sicherung lesbar" "$(WSMB_DATEN="$T/neu" sql "select wert from einstellungen where schluessel='firmenname'")$(WSMB_DATEN="$T/neu" sql 'PRAGMA integrity_check')" "Pizzeria Romaok"
ok "keine Reste im Datenordner" "$(ls "$T/daten" | grep -c '^sicherung-')" 0
sql "insert into benutzer(email,name,passwort_hash,erstellt_am,rolle) select 'r@example.com','R',passwort_hash,1,'redakteur' from benutzer" >/dev/null
x=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$x&email=r@example.com&passwort=$PW" >/dev/null
ok "Redakteur: System gesperrt" "$(req r /admin/system.php)$(req r /admin/willkommen.php)$(req r /admin/)$(hat system.php)" "403 403 200 nein"
t=$(tok a /admin/benutzer.php); req a /admin/benutzer.php -d "csrf=$t&name=Z&email=z@example.com&rolle=redakteur" >/dev/null; req a /admin/benutzer.php >/dev/null; ok "Einladungslink mit eigener Adresse" "$(hat "value=\"$B/admin/einladung.php?token=")" ja
# Update-Werkzeug mit Wegwerf-Repos
V="$T/vorlage"; K="$T/kunde"; mkdir "$V"; cp -r public werkzeuge ANLEITUNG.md CLAUDE.md DESIGN.md PROJEKT.md "$V/"
g(){ git -C "$1" -c user.name=t -c user.email=t@example.com -c core.autocrlf=false "${@:2}"; }
git init -q -b main "$V"; g "$V" add -A 2>/dev/null; g "$V" commit -qm a; git clone -q "$V" "$K" 2>/dev/null
echo MUELLER > "$K/PROJEKT.md"; echo ALT > "$K/DESIGN.md"; echo KUNDE > "$K/public/design/startseite.php"; echo alt > "$K/public/app/altlast.php"; g "$K" add -A; g "$K" commit -qm k
sed -i "s/VERSION = '[^']*'/VERSION = '9.9.9'/" "$V/public/app/bootstrap.php"; echo NEU > "$V/public/design/startseite.php"; g "$V" commit -qam b
(cd "$K" && bash werkzeuge/kern-aktualisieren.sh "$V" >"$T/upd.txt" 2>&1); ok "Update: Kern neu, Design bleibt" "$(grep -c '9.9.9' "$K/public/app/bootstrap.php")$(cat "$K/public/design/startseite.php")$(test -e "$K/public/app/altlast.php" && echo da || echo weg)$(cat "$K/PROJEKT.md")$(grep -c Grundsatz "$K/DESIGN.md")" "1KUNDEwegMUELLER1"
(cd "$K" && bash werkzeuge/kern-aktualisieren.sh "$V" >/dev/null 2>&1); ok "Update verweigert bei offenen Aenderungen" "$?" 1
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
