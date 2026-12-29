S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test19"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8022 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8022
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; rt=$(tok r /admin/konto.php)
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
sql "insert into anfragen(formular,seite,inhalt,stempel,zeit) values('Kontakt','kontakt','[]','s1',1)" >/dev/null
sql "insert into medien(datei,name,alt,breite,hoehe,erstellt_am) values('000000000000000000000000','B','',10,10,1)" >/dev/null 2>&1; BI=$(sql 'select max(id) from medien')
U=(anfragen.php 'anfrage.php?id=1' seiten.php 'seite.php?seite=kontakt' analysen.php analyse-pdf.php firmendaten.php rechtliches.php 'rechtstext.php?art=impressum' dienste.php medien.php "bild.php?id=$BI" design.php suchmaschinen.php weiterleitungen.php)
G=(anfragen anfragen seiten seiten analysen analysen firmendaten rechtliches rechtliches rechtliches medien medien design suchmaschinen suchmaschinen)
rechte(){ local b d="csrf=$a&aktion=freigabe"; for b in "$@"; do d="$d&bereiche[]=$b"; done; req a /admin/benutzer.php -d "$d"; }
menue(){ req r /admin/ >/dev/null; sed -n '/aria-label="Website"/,/<\/nav>/p' "$T/out" | grep -o '<span>[^<]*' | sed 's/<span>//' | tr '\n' ' '; }
ok "Standard: Analysen und SEO nur fuer Administratoren" "$(menue)$(req r /admin/analysen.php)$(req r /admin/suchmaschinen.php)" "Übersicht Anfragen Seiten Uploads 403 403 "
ok "Admin sieht alles" "$(for u in "${U[@]}"; do req a "/admin/$u"; done | tr -d ' ' | sed 's/200//g')" ""
# Rita darf ab hier alles, was für den Kunden frei ist
sql "update benutzer set rechte='anfragen,seiten,analysen,firmendaten,rechtliches,medien,design,suchmaschinen,update,hochladen,herunterladen' where id=2" >/dev/null
for b in anfragen seiten analysen firmendaten rechtliches medien design suchmaschinen; do
 rechte $b herunterladen >/dev/null; f=""; for i in "${!U[@]}"; do s=$(req r "/admin/${U[$i]}"); [ "${G[$i]}" = $b ] && e="200 " || e="403 "; [ "$s" = "$e" ] || f="$f ${U[$i]}:$s"; done
 ok "nur $b: jede Seite" "$f" ""; ok "nur $b: Menue und Uebersicht" "$(menue | wc -w)$(grep -c 'noch kein Bereich' "$T/out")$(for x in anfragen seiten analysen firmendaten rechtliches medien design suchmaschinen; do [ $x != $b ] && grep -c "/admin/$x.php" "$T/out"; done | sort -u | tr -d '\n')" "200"
 [ $b = analysen ] || [ $b = anfragen ] || [ $b = firmendaten ] || [ $b = rechtliches ] && w=403 || w=200; ok "nur $b: Bildauswahl" "$(req r /admin/bildauswahl.php)" "$w "; done
rechte >/dev/null; ok "nichts freigegeben" "$(menue)$(hat 'noch kein Bereich')$(for u in "${U[@]}"; do req r "/admin/$u"; done | tr -d ' ' | sed 's/403//g')$(req r /admin/konto.php)$(req r /admin/einstellungen.php)" "Übersicht ja200 200 "
for p in firmendaten suchmaschinen design; do ok "Schreiben gesperrt: $p" "$(req r /admin/$p.php -d "csrf=$rt&firmenname=Hack&indexierbar=1")$(sql "select count(*) from einstellungen where wert='Hack' or schluessel='indexierbar'")" "403 0"; done
ok "Schreiben gesperrt: Anfrage, Medien, Weiterleitung" "$(req r '/admin/anfrage.php?id=1' -d "csrf=$rt&aktion=loeschen")$(req r "/admin/bild.php?id=$BI" -d "csrf=$rt&aktion=loeschen")$(req r /admin/weiterleitungen.php -d "csrf=$rt&aktion=loeschen&alt=x")$(sql 'select count(*) from anfragen')" "403 403 403 1"
rechte firmendaten >/dev/null; ok "Schreiben erlaubt" "$(req r /admin/firmendaten.php -d "csrf=$rt&firmenname=Neu")$(sql "select wert from einstellungen where schluessel='firmenname'")" "303 /admin/firmendaten.phpNeu"
rechte suchmaschinen rechtliches >/dev/null; req r /admin/suchmaschinen.php >/dev/null; A=$(hat 'seite.php?')$(hat 'firmendaten.php'); req r '/admin/rechtstext.php?art=impressum' >/dev/null; ok "keine Links in gesperrte Bereiche" "$A$(hat firmendaten.php)" neinneinnein
ok "Redakteurin kann Rechte nicht aendern" "$(req r /admin/benutzer.php -d "csrf=$rt&aktion=freigabe&bereiche[]=medien")$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")" "403 rechtliches,suchmaschinen"
ok "Unsinn, ohne CSRF" "$(rechte medien benutzer system '../x')$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")$(req a /admin/benutzer.php -d aktion=freigabe)$(req a /admin/benutzer.php -d "csrf=$a&aktion=freigabe&bereiche=x")$(sql "select wert from einstellungen where schluessel='rechte_redakteur'")" "303 /admin/benutzer.phpmedien403 303 /admin/benutzer.php"
rechte anfragen analysen >/dev/null; A=$(req r /admin/anfragen.php)$(hat anfragen-tabelle.php)$(req r /admin/analysen.php)$(hat analyse-pdf.php)$(req r /admin/analyse-pdf.php)$(req r /admin/anfragen-tabelle.php)$(req r /admin/besuche-tabelle.php); rechte anfragen analysen herunterladen >/dev/null; ok "Tabelle und PDF nur mit Recht zum Herunterladen" "$A$(req r /admin/analyse-pdf.php)$(req r /admin/anfragen-tabelle.php)$(req r /admin/besuche-tabelle.php)$(req r '/admin/besuche-tabelle.php?seite=kontakt')" "200 nein200 nein403 403 403 200 200 200 403 "
rechte hochladen herunterladen >/dev/null; ok "nur Hochladen ist noch kein Bereich" "$(menue)$(hat "noch kein Bereich")" "Übersicht ja"
ok "nie freigegeben" "$(for p in benutzer benutzer-bearbeiten protokoll system; do req r /admin/$p.php; done)" "403 403 403 403 "
ok "Anzeige der Auswahl" "$(rechte medien >/dev/null; req a /admin/benutzer.php >/dev/null; grep -c 'name="bereiche\[\]"' "$T/out")$(grep -c 'name="bereiche\[\]".* checked' "$T/out")$(sql "select count(*) from protokoll where aktion='Freigabe für den Kunden geändert' and details='Uploads'")" "1612"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
