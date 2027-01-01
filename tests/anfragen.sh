S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test12"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); abfrage("UPDATE benutzer SET email_bestaetigt=1"); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8017 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8017
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2525 >/dev/null 2>&1 & SM=$!; trap 'kill $SV $SM' EXIT
st(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; echo formular_stempel("kontakt",time()-(int)$argv[1]);' -- "${1:-10}"; }
G='feld[name]=Max&feld[email]=max@example.com&feld[nachricht]=Hallo'; Z='303 /kontakt?gesendet=kontakt#formular-kontakt'
se(){ local s=$1; shift; req x /kontakt -d "formular=kontakt&stempel=$s" "$@"; }
n(){ sql 'select count(*) from anfragen'; }
login(){ t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null; r=$(tok r /admin/konto.php); t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php); }; login
for p in anfragen anfrage; do ok "ohne Login: $p" "$(req x /admin/$p.php)" "303 /admin/anmelden.php"; done
ok "Formular da, ohne Cookie" "$(req x /kontakt)$(hat 'class="formular"')$(hat '(freiwillig)')$(grep -ci set-cookie "$T/h")" "200 jaja0"
s=$(st); ok "absenden" "$(se $s -d "$G")$(n)" "${Z}1"; ok "doppelt absenden speichert einmal" "$(se $s -d "$G")$(n)" "${Z}1"
ok "Dank statt Formular" "$(req x '/kontakt?gesendet=kontakt')$(hat 'formular-danke')$(hat '<form')" "200 janein"
ok "Falle fuer Programme" "$(se $(st) -d "$G&website=http://spam")$(n)" "${Z}1"
ok "zu schnell" "$(se $(st 0) -d "$G")$(hat 'sehr schnell')$(n)" "422 ja1"
ok "zu alt" "$(se $(st 90000) -d "$G")$(hat 'zu lange offen')$(hat 'value="Max"')$(n)" "422 jaja1"
ok "gefaelschter Stempel" "$(se "$(st | sed 's/.$/x/')" -d "$G")$(se '' -d "$G")$(n)" "422 422 1"
s2=$(grep -o 'name="stempel" value="[^"]*' "$T/out" | cut -d'"' -f4); ok "sofort noch einmal geht" "$(se $s2 -d "$G")$(n)" "${Z}2"
ok "Fehler markiert, Eingaben bleiben, kein HTML" "$(se $(st) -d 'feld[name]=<script>x&feld[email]=quatsch&feld[nachricht]=')$(hat '&lt;script&gt;x')$(hat '<script>')$(grep -c 'class="feldfehler"' "$T/out")$(n)" "422 janein22"
ok "Unsinn" "$(se $(st) -d 'feld=x')$(se $(st) -d 'feld[name][]=x')$(req x /kontakt -d 'formular[]=x')$(req x /kontakt -d 'formular=gibtsnicht')$(req x / -d x=1)$(n)" "422 422 200 200 200 2"
sql 'delete from formular_versuche' >/dev/null; for i in 1 2 3 4 5; do se $(st) -d "$G" >/dev/null; done; ok "Bremse nach 5 pro Stunde" "$(se $(st) -d "$G")$(hat 'zu viele Nachrichten')$(n)" "422 ja7"
ok "keine IP gespeichert" "$(sql "select count(*) from formular_versuche where kennung like '%127.0%' or kennung like '%::1%'")" 0
sql 'update formular_versuche set zeit=1' >/dev/null; ok "nach einer Stunde wieder frei" "$(se $(st) -d "$G")$(sql 'select count(*) from formular_versuche')" "${Z}1"
ok "Menue zeigt Anzahl" "$(req r /admin/)$(hat 'class="anzahl">8<')$(hat 'grosse-zahl">8<')" "200 jaja"
ok "Redakteurin liest" "$(req r /admin/anfragen.php)$(grep -c 'class="neu"' "$T/out")$(req r '/admin/anfrage.php?id=1')$(hat 'max@example.com')$(hat 'Per E-Mail antworten')$(sql 'select gelesen from anfragen where id=1')" "200 8200 jaja1"
ok "ungelesen, loeschen, unbekannt" "$(req r '/admin/anfrage.php?id=1' -d "csrf=$r&aktion=ungelesen")$(sql 'select gelesen from anfragen where id=1')$(req r '/admin/anfrage.php?id=1' -d "csrf=$r&aktion=loeschen")$(n)$(req r '/admin/anfrage.php?id=1')" "303 /admin/anfragen.php0303 /admin/anfragen.php7303 /admin/anfragen.php"
ok "Loeschen ohne CSRF" "$(req r '/admin/anfrage.php?id=2' -d "aktion=loeschen")$(n)" "403 7"
H=/admin/einstellungen.php; ms(){ req $1 $H -d "csrf=$2&aktion=mail&an=chef@example.com&benutzer=web@example.com&port=2525&$3"; }
ok "Redakteurin: kein E-Mail-Versand" "$(req r $H)$(hat 'postfach_passwort')$(ms r $r 'server=127.0.0.1&postfach_passwort=postfach-geheim')$(ls "$T/daten" | grep -c mailversand)" "200 nein200 0"
ok "falsches Postfachpasswort" "$(ms a $a 'server=127.0.0.1&postfach_passwort=falsch')$(hat 'Anmeldung am Mailserver ist fehlgeschlagen')$(hat 'value="falsch"')$(ls "$T/daten" | grep -c mailversand)" "200 janein0"
ok "Server nicht erreichbar, unsinniger Server" "$(req a $H -d "csrf=$a&aktion=mail&an=c@example.com&benutzer=w@example.com&port=9&server=127.0.0.1&postfach_passwort=x")$(hat 'nicht erreichbar')$(ms a $a 'server=a/b&postfach_passwort=x')$(hat 'nur den Namen des Servers')" "200 ja200 ja"
ok "einrichten mit Testnachricht" "$(ms a $a 'server=127.0.0.1&postfach_passwort=postfach-geheim')$(grep -c 'RCPT TO:<chef@example.com>' "$T/mails.txt")$(req a $H)$(hat 'postfach-geheim')$(hat 'Ausschalten')" "303 ${H}1200 neinja"
ok "Passwort nicht in Datenbank und Protokoll" "$(grep -c 'postfach-geheim' "$T/daten/website.sqlite")$(cat "$T/php.log" 2>/dev/null | grep -c postfach-geheim)" 00
ok "leeres Passwort behaelt das alte, neuer Server verlangt es" "$(ms a $a 'server=127.0.0.1&postfach_passwort=')$(ms a $a 'server=smtp.example.com&postfach_passwort=')$(hat 'Bitte das Passwort des Postfachs eingeben')" "303 ${H}200 ja"
sql 'delete from formular_versuche' >/dev/null; rm "$T/mails.txt"
ok "Anfrage loest E-Mail aus" "$(se $(st) --data-urlencode "feld[name]=Bcc Test"$'\r\n'"Bcc: boese@example.com" -d 'feld[email]=max@example.com&feld[nachricht]=Gr%C3%BC%C3%9Fe')$(sleep 1; grep -c '^Reply-To: <max@example.com>' "$T/mails.txt")$(grep -c '^Bcc:' "$T/mails.txt")$(sed -n '/^$/,/^=====/p' "$T/mails.txt" | grep -v = | tr -d '\r\n' | "$D/php.exe" -r '$t=base64_decode(stream_get_contents(STDIN)); echo str_contains($t,"Grüße")?"ja":"nein", str_contains($t,"/admin/anfrage.php?id=")?"ja":"nein";')" "${Z}10jaja"
"${P[@]}" -r '$f=getenv("WSMB_DATEN")."/mailversand.json"; $j=json_decode(file_get_contents($f),true); $j["an"]="ablehnen@example.com"; file_put_contents($f,json_encode($j));'
ok "E-Mail scheitert: Anfrage trotzdem da, Hinweis im Backend" "$(se $(st) -d "$G")$(sleep 1; n)$(req r "/admin/anfrage.php?id=$(sql 'select max(id) from anfragen')")$(hat 'lehnt den Empfänger ab')" "${Z}9200 ja"
ok "ausschalten" "$(req a $H -d "csrf=$a&aktion=mail-aus")$(ls "$T/daten" | grep -c mailversand)" "303 ${H}0"
b(){ curl -s -o /dev/null -A 'Mozilla/5.0 Firefox/140' "$B$1"; }; b /kontakt; b '/kontakt?gesendet=kontakt'; ok "Dankeseite zaehlt nicht als Besuch" "$(sql "select aufrufe from besuche where seite='kontakt'")" 1
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | grep -v MailFehler | head; echo fertig
