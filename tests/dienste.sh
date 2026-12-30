S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test16"; mkdir -p "$T"
D="${WSMB_PHP:?}"
cp -r public werkzeuge "$T/p/" 2>/dev/null || { mkdir "$T/p"; cp -r public werkzeuge "$T/p/"; }
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8020 -t "$T/p/public" "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8020
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
DE="$T/p/public/design"
cat > "$DE/dienste.php" <<'P'
<?php return ['youtube' => [], 'google_maps' => [], 'google_analytics' => ['kennung' => 'G-TEST123'],
 'chat' => ['name' => 'Chat <X>', 'gruppe' => 'marketing', 'anbieter' => 'Chat GmbH, Berlin', 'zweck' => 'Fragen beantworten', 'daten' => 'IP-Adresse', 'hosts' => ['*.chat.example'], 'cookies' => [['chat_*', '30 Tage', 'Erkennt das Gespräch']], 'drittland' => 'klauseln', 'datenschutz' => 'https://chat.example/ds']];
P
sed -i "s#    'datenschutz' => \[#    'cookies' => ['name' => 'Cookies', 'adresse' => 'cookies'],\n&#" "$DE/seiten.php"
sed "s#<h1>.*</h1>#<h1>Cookies</h1>#; s#rechtstext('datenschutz')#rechtstext('cookies')#" "$DE/seiten/datenschutz.php" > "$DE/seiten/cookies.php"
sed -i 's#^        <a href="/datenschutz"#        <a href="/cookies">Cookies</a>\n&#' "$DE/fuss.php"
sed -i "s#</main>#<?= dienst_inhalt('youtube','https://www.youtube-nocookie.com/embed/abc','Unser Video') ?><?= dienst_inhalt('google_maps','https://www.google.com/maps/embed?pb=1','Karte') ?><?php if (dienst_erlaubt('chat')): ?><script src=\"https://a.chat.example/c.js\"></script><?php endif; ?></main>#" "$DE/seiten/kontakt.php"
csp(){ grep -i '^content-security-policy' "$T/h" | tr -d '\r'; }; wahl(){ req "$1" /cookie-wahl "${@:2}"; }
ck(){ grep cookie_wahl "$T/$1" | awk '{print $7}' | sed 's/^[0-9a-f]*//'; }
ok "Pruefbefehl mit Diensten" "$("${P[@]}" "$T/p/werkzeuge/design-pruefen.php" | tail -1)" "Keine Fehler, 10 Seiten geprüft."
"${P[@]}" "$T/p/werkzeuge/dienste.php" > "$T/out"; ok "Anleitung" "$(hat 'Google Analytics fügt `kopfdaten()`')$(hat 'Chat <X>')$(hat '*.chat.example')$(hat '## Cookie-Seite')$(hat 'Es wurde nichts Unbekanntes')" jajajajaja
req v /kontakt >/dev/null; ok "erster Besuch: Banner, nichts Fremdes" "$(hat 'id="cookie-banner"')$(hat '<iframe')$(hat 'gtag')$(hat 'c.js')$(hat 'Chat &lt;X&gt;')$(hat 'checked>')$(grep -c dienst-platzhalter "$T/out")$(csp | grep -c 'youtube\|google\|chat')$(grep -ic '^set-cookie' "$T/h")" janeinneinneinjanein100
ok "auch auf 404" "$(req v /gibtsnicht)$(hat 'id="cookie-banner"')$(csp | grep -c "default-src 'self';")" "404 ja1"
ok "Ablehnen" "$(wahl v -d 'wahl=keine&zurueck=%2Fkontakt')$(ck v)$(req v /kontakt)$(hat 'id="cookie-banner"')$(hat '<iframe')$(hat 'cookies=wahl#cookie-banner')" "303 /kontakt?cookies=gespeichert200 neinneinja"
ok "Banner wieder oeffnen" "$(req v '/kontakt?cookies=wahl')$(hat 'id="cookie-banner"')$(hat 'details open')" "200 jaja"
ok "nur Video laden" "$(wahl v -d 'dienst=youtube&zurueck=%2Fkontakt')$(ck v)$(req v /kontakt)$(hat 'youtube-nocookie.com/embed/abc"')$(hat 'maps/embed')$(csp | grep -c 'youtube-nocookie')$(csp | grep -c 'www.google.com')" "303 /kontakt?cookies=gespeichert#dienst-youtube.youtube200 janein10"
ok "Auswahl" "$(wahl v -d 'wahl=auswahl&dienste[]=chat&dienste[]=unsinn&zurueck=%2Fkontakt')$(ck v)$(req v /kontakt)$(hat 'c.js')$(hat '<iframe')" "303 /kontakt?cookies=gespeichert.chat200 janein"
ok "alle" "$(wahl v -d 'wahl=alle')$(ck v)$(req v /kontakt)$(hat 'gtag/js?id=G-TEST123')$(hat 'maps/embed')$(csp | grep -c '\*.google-analytics.com')" "303 /?cookies=gespeichert.youtube.google_maps.google_analytics.chat200 jaja1"
curl -s -D "$T/h" -o /dev/null "$B/cookie-wahl" -H "Cookie: _ga=1; _ga_AB=2; chat_x=3; fremd=4" -d 'wahl=keine'; ok "Widerruf loescht Cookies" "$(grep -ic '^set-cookie: _ga=deleted' "$T/h")$(grep -ic '^set-cookie: _ga_AB=deleted' "$T/h" )$(grep -ic '^set-cookie: chat_x=deleted' "$T/h")$(grep -c fremd "$T/h")" "$(grep -ic '^set-cookie: _ga=' "$T/h")$(grep -ic '^set-cookie: _ga_AB=' "$T/h")$(grep -ic '^set-cookie: chat_x=' "$T/h")0"
echo "     (Loeschzeilen fuer _ga: $(grep -ic '^set-cookie: _ga=' "$T/h"))"
ok "Loeschzeilen vorhanden" "$(grep -ic '^set-cookie: _ga=' "$T/h")$(grep -ic '^set-cookie: chat_x=' "$T/h")" 44
ok "Cookie-Eigenschaften" "$(grep -i '^set-cookie: cookie_wahl' "$T/h" | grep -ic 'HttpOnly.*SameSite=Lax')" 1
ok "fremde Website, GET, Umleitung" "$(req z /cookie-wahl -H 'Sec-Fetch-Site: cross-site' -d 'wahl=alle')$(grep -c cookie_wahl "$T/z")$(req z '/cookie-wahl?wahl=alle')$(grep -c cookie_wahl "$T/z")$(req z /cookie-wahl -d 'zurueck=//boese.example')$(req z /cookie-wahl -d 'zurueck[]=x&dienst[]=x&wahl[]=x')" "303 /?cookies=gespeichert0303 /?cookies=gespeichert0303 /?cookies=gespeichert303 /?cookies=gespeichert"
wahl v -d wahl=alle >/dev/null; sed -i "s/'IP-Adresse', 'hosts'/'IP-Adresse, Name', 'hosts'/" "$DE/dienste.php"; sleep 3; ok "Dienst geaendert: neu fragen" "$(req v /kontakt)$(hat 'id="cookie-banner"')$(hat '<iframe')" "200 janein"
M='{"csp-report":{"document-uri":"http://x/kontakt?a=1","blocked-uri":"https://neu.example/a.js?geheim"}}'
bl(){ curl -s -o /dev/null -w '%{http_code}' "${@:2}" -d "$1" "$B/blockiert"; }
ok "Meldung ohne Anmeldung ignoriert" "$(bl "$M")$(sql 'select count(*) from blockierte_server')" 2040
ok "Meldung" "$(bl "$M" -H 'Cookie: nicht_zaehlen=1')$(bl '{"csp-report":{"document-uri":"http://x/","blocked-uri":"https://www.youtube.com"}}' -H 'Cookie: nicht_zaehlen=1')$(bl '{"csp-report":{"document-uri":"http://x/","blocked-uri":"inline"}}' -H 'Cookie: nicht_zaehlen=1')$(bl '[[' -H 'Cookie: nicht_zaehlen=1')$(bl '{"csp-report":"x"}' -H 'Cookie: nicht_zaehlen=1')$(sql 'select host||seite from blockierte_server')" 204204204204204neu.example/kontakt
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
ok "nur Administratoren" "$(req x /admin/dienste.php)$(req r /admin/dienste.php)" "303 /admin/anmelden.php403 "
ok "Backendseite" "$(req a /admin/dienste.php)$(hat '<strong>neu.example</strong> wurde auf /kontakt blockiert')$(hat 'Im Browser blockiert auf /kontakt: Verweist')$(hat 'Chat &lt;X&gt;')$(req a /admin/)$(hat 'Cookies und Dienste')" "200 jajaja200 ja"
ok "report-uri nur angemeldet" "$(req a /)$(csp | grep -c report-uri)$(req x /)$(csp | grep -c report-uri)" "200 1200 0"
ok "Zuruecksetzen" "$(req a /admin/dienste.php -d aktion=leeren)$(req a /admin/dienste.php -d "csrf=$a&aktion=leeren")$(sql 'select count(*) from blockierte_server')" "403 303 /admin/dienste.php0"
sql "insert into einstellungen values('land','Deutschland')" >/dev/null
req a '/admin/rechtstext.php?art=cookies' >/dev/null; ok "Cookie-Text" "$(hat '_ga_*: Speichert den Stand des Besuchs. Dauer: 2 Jahre.')$(hat 'cookie_wahl: Merkt sich')$(hat 'Chat &lt;X&gt;')$(hat 'Anbieter: Chat GmbH, Berlin')" jajajaja
K=$(grep -o 'name="kennung" value="[^"]*' "$T/out" | cut -d'"' -f4); ok "Cookie-Text uebernehmen" "$(req a '/admin/rechtstext.php?art=cookies' -d "csrf=$a&aktion=uebernehmen&kennung=$K")$(req x /cookies)$(hat 'Welche Rechte Sie haben')" "303 /admin/rechtstext.php?art=cookies200 ja"
req a '/admin/rechtstext.php?art=datenschutz' >/dev/null; ok "Datenschutz" "$(hat 'Google Maps')$(hat 'keine Cookies')$(hat 'auf unserer Cookie-Seite')$(hat 'Standardvertragsklauseln der Europäischen Kommission (Art. 46')$(hat 'EU-US Data Privacy Framework')" janeinjajaja
echo "<?php return [];" > "$DE/dienste.php"; sed -i 's#<?= dienst_inhalt.*endif; ?>##' "$DE/seiten/kontakt.php"; sleep 3
ok "ohne Dienste: kein Banner, kein Cookie-Text" "$(req x /kontakt)$(hat 'cookie-banner')$(hat 'cookies=wahl')$(req a '/admin/rechtstext.php?art=cookies')$(req x /cookies)" "200 neinnein303 /admin/rechtliches.php200 "
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
