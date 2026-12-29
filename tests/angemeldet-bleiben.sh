S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test10"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"T"]);'
"${P[@]}" -d error_log="$T/php.log" -S localhost:8015 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://localhost:8015
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
login(){ local t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=${4:-langes-passwort-1}$3"; }
zu(){ sed -i '/wsmb_admin/d' "$T/$1"; } # Browser geschlossen bzw. Sitzung weg
ok "ohne Haken kein Cookie" "$(login r rita "")$(grep -c angemeldet "$T/r")" "303 /admin/0"; zu r; ok "ohne Haken danach abgemeldet" "$(req r /admin/)" "303 /admin/anmelden.php"
ok "mit Haken gemerkt" "$(login r rita "&bleiben=1")$(grep -c angemeldet "$T/r")" "303 /admin/1"; ok "Cookie nur HTTP, 30 Tage" "$(grep -i 'angemeldet=' "$T/h" | grep -i httponly | grep -icE 'max-age=(2592000|2591999)')" 1
K=$(awk '/angemeldet/{print $7}' "$T/r"); ok "Token nicht im Klartext gespeichert" "$(sql "select count(*) from gemerkte_geraete where token_hash='$K'")${#K}" 064
zu r; ok "Sitzung weg, weiter angemeldet" "$(req r /admin/)$(req r /admin/medien.php)" "200 200 "
"${P[@]}" -r 'foreach(glob(getenv("WSMB_DATEN")."/sitzungen/sess_*") as $f) file_put_contents($f, preg_replace("/\"aktiv\";i:\d+/","\"aktiv\";i:1",file_get_contents($f)));'; ok "Pause ueberschritten, weiter angemeldet" "$(req r /admin/)" "200 "
ok "Admin: Haken allein ueberspringt 2FA nicht" "$(login a chef "&bleiben=1")$(grep -c angemeldet "$T/a")$(req a /admin/)" "303 /admin/bestaetigen.php0303 /admin/anmelden.php"
t=$(tok a /admin/bestaetigen.php); C=$("${P[@]}" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); ok "nach 2FA gemerkt" "$(req a /admin/bestaetigen.php -d "csrf=$t&code=$C")$(grep -c angemeldet "$T/a")" "303 /admin/1"; zu a; ok "Admin weiter angemeldet" "$(req a /admin/firmendaten.php)" "200 "
echo "localhost	FALSE	/admin/	FALSE	0	angemeldet	$(printf 'a%.0s' {1..64})" > "$T/x"; ok "erfundenes Token" "$(req x /admin/)" "303 /admin/anmelden.php"
login r2 rita "&bleiben=1" >/dev/null; t=$(tok r2 /admin/konto.php); req r2 /admin/konto.php -d "csrf=$t&aktuell=langes-passwort-1&passwort=neues-passwort-22&wiederholung=neues-passwort-22" >/dev/null; zu r; zu r2
ok "Passwortwechsel: anderes Geraet raus, dieses bleibt" "$(req r /admin/)|$(req r2 /admin/)" "303 /admin/anmelden.php|200 "
sql "update benutzer set aktiv=0 where id=2" >/dev/null; zu r2; ok "gesperrt" "$(req r2 /admin/)" "303 /admin/anmelden.php"; sql "update benutzer set aktiv=1 where id=2" >/dev/null
cp "$T/r2" "$T/klau"; t=$(tok r2 /admin/); req r2 /admin/abmelden.php -d "csrf=$t" >/dev/null; zu klau; ok "Abmelden loescht das Token" "$(req r2 /admin/)|$(req klau /admin/)" "303 /admin/anmelden.php|303 /admin/anmelden.php"
sql "update gemerkte_geraete set gueltig_bis=1" >/dev/null; zu a; ok "abgelaufen" "$(req a /admin/)" "303 /admin/anmelden.php"
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
