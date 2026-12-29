S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test24"; mkdir -p "$T/gh"
D="${WSMB_PHP:?}"
# Eine eigene Website: Das Update tauscht ihre Dateien aus, nie die des Projekts.
W="$T/seite/public_html"; mkdir -p "$T/seite"; cp -r public "$W"; echo '<?php' > "$W/app/altlast.php"; echo '<!-- KUNDE -->' >> "$W/design/seiten/startseite.php"
export WSMB_DATEN="$T/seite/daten" WSMB_GH="$T/gh" WSMB_GITHUB=http://127.0.0.1:8028 WSMB_SELBST=http://127.0.0.1:8010
P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=gd -d extension=zip)
"${P[@]}" -r 'require $argv[1]."/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);' -- "$W"
"$D/php.exe" -S 127.0.0.1:8028 tests/github.php >"$T/github.log" 2>&1 & GH=$!
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8029 -t "$W" "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
# Der Testserver kann nur einen Aufruf gleichzeitig. Die Aufrufe des Updates beantwortet deshalb ein zweiter.
"${P[@]}" -d error_log="$T/php2.log" -d display_errors=0 -S 127.0.0.1:8010 -t "$W" "$WSMB_ROUTER" >"$T/server2.log" 2>&1 & SW=$!
trap 'kill $SV $SW $GH' EXIT; sleep 1.5; B=http://127.0.0.1:8029; H=/admin/update.php; PW=langes-passwort-1
version(){ sed -n "s/^const VERSION = '\(.*\)';.*/\1/p" "$W/app/bootstrap.php"; }; V=$(version)
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
gh(){ printf '%s' "$2" > "$T/gh/$1"; }
rufe(){ grep -c "$1" "$T/gh/aufrufe"; }
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=$PW" >/dev/null; r=$(tok r /admin/konto.php)
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=$PW" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)

# Pakete wie von GitHub, aus einem Wegwerf-Repository
O="$T/vorlage"; mkdir "$O"; cp -r public werkzeuge ANLEITUNG.md CLAUDE.md DESIGN.md NEUERUNGEN.md PROJEKT.md .gitattributes .gitignore "$O/"
g(){ git -C "$1" -c user.name=t -c user.email=t@example.com -c core.autocrlf=false "${@:2}"; }
git init -q -b main "$O"
paket(){ [ "$2" = - ] || sed -i "s/VERSION = '[^']*'/VERSION = '$1'/" "$O/public/app/bootstrap.php"; g "$O" add -A 2>/dev/null; g "$O" commit -qm "$1" --allow-empty; g "$O" tag "v$1"; g "$O" archive --prefix="WSMB-STANDART-BACKEND-$1/" --format=zip -o "$T/gh/$1.zip" "v$1"; }
neu(){ gh versionen "v0.0.1 v$1"; gh neuerungen "## $1"; req a $H -d "csrf=$a&aktion=pruefen" >/dev/null; }
los(){ local j=$1 c=$2; req $j $H -d "csrf=$c&aktion=einspielen&version=$3&aktuell=${4:-$PW}"; }
rein(){ ls "$T/seite/daten/kern" | tr '\n' ' '; }

# Nachsehen
gh versionen "v$V v0.0.1 vorab v9.9.9-rc1"; rm -f "$WSMB_DATEN/letzter-lauf.txt"; req a /admin/ >/dev/null
ok "taeglich nachgesehen, aktuell" "$(rufe '^/git/')$(req a $H)$(hat Aktuell)$(req a /admin/ >/dev/null; hat 'ist da')$(rufe '^/git/')" "1200 janein1"
gh versionen "v0.0.1 v9.10.0 v9.9.0 v10.0.0-beta v$V"; gh neuerungen "$(printf '# N\n\n## 9.10.0\n- Neu <b>fett</b>\n\n## 9.9.0\n- Mittel\n\n## %s\n- Altbekannt\n' "$V")"
ok "neue Version gefunden, hoechste zaehlt" "$(req a $H -d "csrf=$a&aktion=pruefen")$(req a $H)$(hat 'Version 9.10.0 ist da')$(hat 'Update verfügbar')" "303 ${H}200 jaja"
ok "Neuerungen ab der eigenen Version, ohne HTML" "$(hat '&lt;b&gt;fett')$(hat '<b>fett')$(hat Mittel)$(hat Altbekannt)" janeinjanein
ok "Hinweis in Uebersicht und System" "$(req a /admin/)$(hat '9.10.0 ist da')$(req a /admin/system.php)$(hat '9.10.0 ist da')" "200 ja200 ja"
gh stoerung 1; req a $H -d "csrf=$a&aktion=pruefen" >/dev/null; req a $H >/dev/null; ok "GitHub gestoert: gesagt, Version bleibt bekannt" "$(hat 'nicht geklappt')$(hat 'Version 9.10.0 ist da')" jaja; gh stoerung ''
ok "Website laeuft davon unberuehrt" "$(req x /)$(hat 9.10.0)" "200 nein"

# Rechte
ok "Redakteurin: anfangs gesperrt" "$(req r $H)$(los r $r 9.10.0)$(req r /admin/)$(hat update.php)$(hat 9.10.0)$(rufe '^/paket')" "403 403 200 neinnein0"
req a /admin/benutzer.php -d "csrf=$a&aktion=freigabe&bereiche[]=update" >/dev/null
sql "update benutzer set rechte='update' where id=2" >/dev/null
ok "freigegeben: Seite, Menue und Hinweis" "$(req r /admin/)$(hat '9.10.0 ist da')$(hat '<span>Updates')$(req r $H)$(hat 'Auf Version 9.10.0')$(hat system.php)" "200 jaja200 janein"
ok "Start braucht Passwort, richtige Version, CSRF" "$(los r $r 9.10.0 falsch)$(hat 'Passwort ist falsch')$(los r $r 9.9.0)$(hat 'andere neue Version')$(req r $H -d "aktion=einspielen&version=9.10.0&aktuell=$PW")$(rufe '^/paket')" "200 ja200 ja403 0"
ok "Paket fehlt: nichts passiert" "$(los r $r 9.10.0)$(hat 'unerwartet geantwortet')$(version)$(rein)" "200 ja${V}wechsel.sperre "

# Einspielen
echo '<?php' > "$O/public/app/neuling.php"; echo 'CREATE TABLE probe (x);' > "$O/public/app/migrationen/900_probe.sql"; echo FREMD > "$O/public/design/seiten/startseite.php"; echo FREMD > "$O/public/fremd.php"; echo '// neu' >> "$O/public/admin/update.php"; echo public/design >> "$O/public/app/kernpfade.txt"; echo '../boese' >> "$O/public/app/kernpfade.txt"; echo public/design/../design >> "$O/public/app/kernpfade.txt"; paket 9.1.0; neu 9.1.0
BZ=$(sql 'select count(*) from besuche'); ok "Redakteurin spielt Update ein" "$(los r $r 9.1.0)$(version)$(req r $H)$(hat 'Version 9.1.0 ist eingespielt')$(hat Aktuell)" "303 ${H}9.1.0200 jaja"
ok "Kern neu, Reste weg, Design bleibt, nichts Fremdes" "$(ls "$W/app" | grep -c 'neuling\|altlast')$(test -e "$W/app/altlast.php" && echo da || echo weg)$(grep -c KUNDE "$W/design/seiten/startseite.php")$(grep -c FREMD "$W/design/seiten/startseite.php")$(test -e "$W/fremd.php" && echo da || echo weg)$(grep -c '^// neu' "$W/admin/update.php")$(find "$W" -name '*.neu' | wc -l | tr -d ' ')" 1weg10weg10
ok "Datenbank angepasst, gesichert, aufgeraeumt" "$(sql 'PRAGMA user_version')$(ls "$WSMB_DATEN/sicherungen" | grep -c update | sed 's/[1-9]/ja/')$(rein)$(sql "select wer||details from protokoll where aktion='Update gestartet' and details like '%9.1.0'")" "900jawechsel.sperre rita@example.comVon $V auf 9.1.0"
ok "Website laeuft, Pruefung nicht als Besuch gezaehlt" "$(sql 'select count(*) from besuche')$(req x /)$(hat KUNDE)" "${BZ}200 ja"

# Rückweg
fehlschlag(){ paket "$2" "$5"; neu "$2"; ok "$1" "$(los a $a "$2")$(hat "$3")$(version)$(rein)$(sql 'PRAGMA user_version')$(req x /)$(req a $H)" "200 ja9.1.0wechsel.sperre 900200 200 "; g "$O" reset -q --hard "v${4:-9.1.0}"; }
sed -i 's/^function seitenbild(/function seitenbild_neu(/' "$O/public/app/frontend.php"; echo 'CREATE TABLE probe2 (x); DROP TABLE anfragen;' > "$O/public/app/migrationen/901_probe.sql"; sql "insert into anfragen(formular,seite,inhalt,stempel,zeit) values('Kontakt','kontakt','[]','s1',1)" >/dev/null
fehlschlag "Design laeuft nicht: alles zurueck" 9.2.0 'Es läuft wieder Version 9.1.0'; ok "auch die Daten" "$(sql 'select count(*) from anfragen')$(sql "select count(*) from sqlite_master where name='probe2'")" 10
echo 'gibt_es_nicht();' >> "$O/public/app/admin.php"; fehlschlag "Backend laeuft nicht: alles zurueck" 9.2.1 'Es läuft wieder Version 9.1.0'
echo '<?php kaputt(' > "$O/public/app/neuling.php"; fehlschlag "Schreibfehler: gar nicht erst angefangen" 9.2.2 'läuft nicht mit PHP'
fehlschlag "falsche Version im Paket" 9.2.3 'andere Version' 9.1.0 -
sed -i "s/PHP_MINDESTENS = '[^']*'/PHP_MINDESTENS = '99.0.0'/" "$O/public/app/voraussetzungen.php"; fehlschlag "PHP zu alt" 9.2.4 'mindestens PHP 99.0.0'
g "$O" rm -q public/bild.php; fehlschlag "Datei fehlt im Paket" 9.2.5 'fehlen Dateien'
neu 9.2.6; head -c 90000 "$T/gh/9.1.0.zip" > "$T/gh/9.2.6.zip"; ok "Paket beschaedigt" "$(los a $a 9.2.6)$(hat 'beschädigt')$(version)$(rein)" "200 ja9.1.0wechsel.sperre "
export WSMB_GITHUB=http://127.0.0.1:8028; ok "Seite war schon vorher kaputt: Update geht trotzdem" "$(echo '<?php gibt_es_nicht();' >> "$W/design/seiten/ueber-uns.php"; paket 9.3.0; neu 9.3.0; los a $a 9.3.0)$(version)" "303 ${H}9.3.0"

# Während des Austauschs und nach einem Abbruch
K="$WSMB_DATEN/kern"; vor(){ printf '{"seit":%s,"schluessel":"geheim123","ziel":"alt"}' "$1" > "$K/wechsel.json"; }
vor "$(date +%s)"; ok "waehrenddessen: Hinweis statt halber Seite" "$(req x /)$(hat 'wird gerade aktualisiert')$(grep -ci '^refresh\|^retry-after' "$T/h")$(req a /admin/)$(req x / -H 'X-Kernpruefung: falsch')$(req x / -H 'X-Kernpruefung: geheim123')$(grep -c '^X-Kernversion: 9.3.0' "$T/h")" "503 ja2503 503 200 1"
mkdir -p "$K/alt"; cp -r "$W" "$K/alt/public"; mkdir -p "$K/neu/public/app"; cp "$W/app/kernpfade.txt" "$K/neu/public/app/"; echo '<?php' > "$K/neu/public/app/halb.php"; cp "$K/neu/public/app/halb.php" "$W/app/"; echo '<?php' > "$W/app/formulare.php"; vor 1000
ok "Abbruch: bringt sich selbst in Ordnung" "$(req x /)$(req x /)$(cmp -s "$K/alt/public/app/formulare.php" "$W/app/formulare.php" && echo heil)$(test -e "$W/app/halb.php" && echo da || echo weg)$(test -e "$K/wechsel.json" && echo da || echo weg)" "503 200 heilwegweg"
mv "$W/design" "$W/design-weg"; ok "Design noch nicht da" "$(req x /)$(hat 'Hier entsteht')" "503 ja"; mv "$W/design-weg" "$W/design"
ok "im Projektordner kein Einspielen" "$("${P[@]}" -r 'require "public/app/bootstrap.php"; echo update_hindernis() === "" ? "geht" : "gesperrt";')" gesperrt
ok "nie von selbst eingespielt" "$(rufe '^/paket')" 10

# Projekt für einen neuen Kunden
cp public/app/kernpfade.txt "$O/public/app/"; paket 9.4.0; export WSMB_VORLAGE="file:///${O#/}"; N="$T/kunde-neu"
bash "$O/werkzeuge/neuer-kunde.sh" "$N" v9.4.0 >"$T/neu.txt" 2>&1; ok "neuer Kunde: nur Design im Repository" "$?$(cd "$N" && git add -A 2>/dev/null; git ls-files | sed 's#^public/design/.*#design#' | sort -u | tr '\n' ' ')" "0.gitattributes .gitignore PROJEKT.md design werkzeuge/kern-aktualisieren.sh "
cp "$O/werkzeuge/neuer-kunde.sh" "$N/werkzeuge/"; ok "nur im Hauptprojekt" "$(KUNDE=X bash "$N/werkzeuge/neuer-kunde.sh" >/dev/null 2>&1; echo $?)$(KUNDE=' ' bash "$O/werkzeuge/neuer-kunde.sh" >/dev/null 2>&1; echo $?)" 11
M="$T/kunde-mueller-soehne-a-b"; KUNDE=' Müller & Söhne "a\b" ' bash "$O/werkzeuge/neuer-kunde.sh" '' v9.4.0 >"$T/neu2.txt" 2>&1; ok "mit Name: Ordner, Angaben und Vorschau" "$?$(sed -n '1p;/Kunde:/p' "$M/PROJEKT.md" | tr '\n' '|')$(cd "$M" && git add -A 2>/dev/null; git ls-files | grep -c launch)$([ ! -f "$M/.claude/launch.json" ] || "$D/php.exe" -r 'echo json_decode(file_get_contents($argv[1]),true)["configurations"][0]["name"] ?? "kaputt";' -- "$M/.claude/launch.json" | sed 's/^vorschau$//')" '0# Projekt: Müller & Söhne "a\b"|- **Kunde:** Müller & Söhne "a\b"|0'
ok "Installationspaket: nur der Kern" "$("${P[@]}" -r '$z=new ZipArchive; $z->open($argv[1]); $o=[]; for($i=0;$i<$z->numFiles;$i++) $o[strtok($z->getNameIndex($i),"/")]=1; ksort($o); echo implode(" ",array_keys($o)), " ", (int) ($z->locateName("app/bootstrap.php")!==false);' -- "$N/installation.zip")" ".htaccess admin app assets bild.php index.php 1"
paket 9.5.0; g "$O" tag -d v9.2.0 v9.2.1 v9.2.2 v9.2.3 v9.2.4 v9.2.5 >/dev/null; echo KUNDE > "$N/public/design/seiten/startseite.php"; echo '<?php' > "$N/public/app/altlast.php"
(cd "$N" && bash werkzeuge/kern-aktualisieren.sh >"$T/akt.txt" 2>&1); ok "Kern im Projekt aktualisiert" "$?$(grep -c "'9.5.0'" "$N/public/app/bootstrap.php")$(cat "$N/public/design/seiten/startseite.php")$(test -e "$N/public/app/altlast.php" && echo da || echo weg)" 01KUNDEweg
ok "Unsinn, vorhandener Ordner, Hauptprojekt: verweigert" "$(cd "$N" && bash werkzeuge/kern-aktualisieren.sh 'v1;x' >/dev/null 2>&1; echo $?)$(bash "$O/werkzeuge/neuer-kunde.sh" "$N" >/dev/null 2>&1; echo $?)$(cd "$O" && bash werkzeuge/kern-aktualisieren.sh >/dev/null 2>&1; echo $?)" 111
ok "Kernpfade vollstaendig" "$(while read -r p; do [ -e "$p" ] || echo "$p"; done < public/app/kernpfade.txt)" ""
echo "--- PHP-Fehler:"; grep -hv 'gibt_es_nicht\|seitenbild\|^#\|^Stack\|^  thrown\|^$' "$T/php.log" "$T/php2.log" 2>/dev/null | head -20; echo fertig
