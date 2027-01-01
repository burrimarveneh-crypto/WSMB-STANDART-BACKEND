S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test15"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public tests "$T/"; cd "$T" || exit 1
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); abfrage("UPDATE benutzer SET email_bestaetigt=1"); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8019 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8019
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
R=/admin/rechtliches.php; I='/admin/rechtstext.php?art=impressum'; DS='/admin/rechtstext.php?art=datenschutz'
t=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=langes-passwort-1" >/dev/null
t=$(tok a /admin/anmelden.php); req a /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=langes-passwort-1" >/dev/null; t=$(tok a /admin/bestaetigen.php); C=$("$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'); req a /admin/bestaetigen.php -d "csrf=$t&code=$C" >/dev/null; a=$(tok a /admin/konto.php)
setze(){ sql "insert into einstellungen values('$1','$2') on conflict(schluessel) do update set wert=excluded.wert" >/dev/null; }
ue(){ req a "$1" >/dev/null; K=$(grep -o 'name="kennung" value="[^"]*' "$T/out" | cut -d'"' -f4); req a "$1" -d "csrf=$a&aktion=uebernehmen&kennung=$K"; }
setze firmenname 'Pizzeria Roma'
ok "nur fuer Administratoren" "$(req x $R)$(req r $R)$(req r "$I")" "303 /admin/anmelden.php403 403 "
ok "unbekannter Text" "$(req a '/admin/rechtstext.php?art=agb')$(req a '/admin/rechtstext.php?art[]=x')" "303 ${R}303 $R"
ok "Website: Platzhalter vor Uebernahme" "$(req x /impressum)$(hat 'gerade vorbereitet')" "200 ja"
ok "ohne Land" "$(req a "$I")$(hat 'firmendaten.php#land')$(hat 'name="kennung"')" "200 janein"
setze land Schweiz; ok "anderes Land" "$(req a "$I")$(hat 'bisher nur für Deutschland')" "200 ja"
setze land Deutschland; req a "$I" >/dev/null; ok "fehlende Angaben" "$(grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')" ".php#strasse .php#plz .php#ort .php#email .php#rechtsform .php#streitbeilegung "
ok "Uebernehmen trotz Luecken geht nicht" "$(req a "$I" -d "csrf=$a&aktion=uebernehmen&kennung=x")$(sql 'select count(*) from rechtstexte')" "200 0"
F="csrf=$a&hoster=Hostinger+International+Ltd."
ok "falsche USt-ID" "$(req a $R -d "$F&ust_id=12/345/678")$(hat 'in der Form DE123456789')" "200 ja"
ok "falsche Auswahl" "$(req a $R -d "$F&rechtsform=Unsinn")$(hat 'Bitte etwas auswählen')" "200 ja"
setze strasse 'Postfach 12'; setze plz 50667; setze ort Köln; setze email info@example.com; setze telefon '0221 1234'
ok "GmbH speichern" "$(req a $R -d "$F" -d 'rechtsform=GmbH&rechtsname=Roma+%3Cb%3E%26+S%C3%B6hne+GmbH' -d 'streitbeilegung=Wir+nehmen+nicht+teil&ust_id=DE123456789')" "303 $R"
req a "$I" >/dev/null; ok "GmbH: Register, Vertreter, kein Postfach" "$(grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')" ".php#strasse .php#vertreter .php#registergericht .php#registernummer "
setze strasse 'Domstr. 1'; setze vertreter 'Geschäftsführerin: Anna Muster'; setze registergericht 'Handelsregister, Amtsgericht Köln'; setze registernummer 'HRB 1'
ok "falsche Kennung" "$(req a "$I" -d "csrf=$a&aktion=uebernehmen&kennung=x")$(hat 'inzwischen geändert')$(sql 'select count(*) from rechtstexte')" "200 ja0"
ok "ohne CSRF" "$(req a "$I" -d "aktion=uebernehmen&kennung=x")" "403 "
ok "uebernehmen" "$(ue "$I")$(req a "$I")$(hat 'gut">Aktuell')$(hat 'name="kennung"')" "303 ${I}200 janein"
ok "Impressum auf der Website" "$(req x /impressum)$(hat 'Roma &lt;b&gt;&amp; Söhne GmbH')$(hat '§ 5 DDG')$(hat 'Anna Muster')$(hat 'HRB 1')$(hat 'mailto:info@example.com')$(hat 'nicht bereit oder verpflichtet')$(hat 'DE123456789')$(hat 'Stand: ')$(grep -c '<h1' "$T/out")" "200 jajajajajajajaja1"
setze strasse 'Domstr. 2'; ok "Aenderung: veraltet, Website unveraendert" "$(req a "$I")$(hat '>Veraltet<')$(hat 'Bisherige Fassung')$(req x /impressum)$(hat 'Domstr. 1')$(req a /admin/)$(hat '>Veraltet<')" "200 jaja200 ja200 ja"
ok "neue Fassung uebernehmen" "$(ue "$I")$(req x /impressum)$(hat 'Domstr. 2')$(sql 'select count(*) from rechtstexte')" "303 ${I}200 ja1"
setze rechtsform 'Einzelunternehmen oder Freiberufler'; ok "Einzelunternehmen braucht Inhaber" "$(req a "$I" >/dev/null; grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')" ".php#inhaber "
setze inhaber 'Max Muster'; setze rechtsname ''; req a "$I" >/dev/null; ok "Inhaber vorne, kein Vertreter" "$(tr -d '\n' < "$T/out" | grep -c 'Max Muster<br />Pizzeria Roma<br />Domstr. 2<br />50667 Köln')$(sed '/Bisherige Fassung/,$d' "$T/out" | grep -c 'Vertreten durch</h2>')" 10
setze kammer 'Kammer X'; req a "$I" >/dev/null; ok "Beruf nur vollstaendig" "$(grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')" ".php#berufsbezeichnung .php#berufsregeln "; setze kammer ''
req a "$DS" >/dev/null; ok "Datenschutz erkennt Formular und Zaehlung" "$(hat 'Notwendig sind: Name, E-Mail, Nachricht')$(hat 'Freiwillig sind: Telefon')$(hat 'Besucherzählung')$(hat 'Kopie per E-Mail')$(hat 'YouTube')$(hat 'sozialen Netzwerken')$(hat 'Vertrag zur Auftragsverarbeitung')$(hat 'Art. 77')" jajajaneinneinneinneinja
ok "Datenschutz uebernehmen" "$(ue "$DS")$(req x /datenschutz)$(hat 'Widerspruchsrecht')$(hat 'Art. 21 DSGVO')" "303 ${DS}200 jaja"
setze instagram https://instagram.com/x; setze hoster_vertrag 1; echo '{"an":"a@example.com"}' > "$WSMB_DATEN/mailversand.json"
ok "neue Dienste machen den Text veraltet" "$(req a "$DS")$(hat '>Veraltet<')$(hat 'sozialen Netzwerken')$(hat 'Kopie per E-Mail')$(hat 'Vertrag zur Auftragsverarbeitung')" "200 jajajaja"
# Barrierefreiheit: nur wenn sie Pflicht ist, und nur mit Angaben aus dem Backend
BF='/admin/rechtstext.php?art=barrierefreiheit'; J='Ja, Verbraucher können hier etwas kaufen, buchen oder Termine anfragen'; N='Nein, die Website informiert nur oder richtet sich nur an Firmen'
ok "Barrierefreiheit: Hinweis, solange nichts gewaehlt ist" "$(req a $R)$(hat 'Muss diese Website barrierefrei sein?')$(hat 'art=barrierefreiheit')$(req a "$BF")$(req a /admin/)$(hat '<dt>Barrierefreiheit')" "200 janein303 ${R}200 ja"
setze barriere_pflicht "$N"; ok "nur Information, aber Termine buchbar" "$(req a $R)$(hat 'Prüfe, ob die Auswahl noch stimmt')" "200 ja"
setze barriere_pflicht 'Nein, wir sind ein Kleinstunternehmen und bieten Dienstleistungen an'; ok "Kleinstunternehmen: kein Hinweis, kein Text" "$(req a $R)$(hat 'Muss diese Website barrierefrei sein?')$(hat 'art=barrierefreiheit')$(req a /admin/)$(hat '<dt>Barrierefreiheit')" "200 neinnein200 nein"
setze barriere_pflicht "$J"; req a "$BF" >/dev/null; ok "Pflicht: Angaben fehlen" "$(grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')$(hat 'name="kennung"')" ".php#barriere_angebot .php#barriere_geprueft .php#barriere_ergebnis nein"
setze barriere_angebot 'Termin <b>anfragen'; setze barriere_geprueft 'Am 2. Januar von Hand'; setze barriere_ergebnis 'Einige Anforderungen sind noch nicht erfüllt'; req a "$BF" >/dev/null; ok "Luecken muss man nennen" "$(grep -o '\.php#[a-z_]*' "$T/out" | tr '\n' ' ')" ".php#barriere_luecken "
setze barriere_luecken 'PDF-Dateien'; ok "Seite fehlt im Design" "$(req a "$BF")$(hat 'Im Design fehlt die Seite')$(req a $R)$(hat 'Im Design fehlt noch die Seite dafür')$(req x /barrierefreiheit)" "200 ja200 ja404 "
DE=public/design; sed -i "s#    'datenschutz' => \[#    'barrierefreiheit' => ['name' => 'Barrierefreiheit', 'adresse' => 'barrierefreiheit'],\n&#" $DE/seiten.php; sed "s#<h1>.*</h1>#<h1>Barrierefreiheit</h1>#; s#rechtstext('datenschutz')#rechtstext('barrierefreiheit')#" $DE/seiten/datenschutz.php > $DE/seiten/barrierefreiheit.php
ok "uebernehmen, auf der Website" "$(ue "$BF")$(req x /barrierefreiheit)$(hat 'Termin &lt;b&gt;anfragen')$(hat 'Noch sind nicht alle')$(hat 'PDF-Dateien')$(hat 'Magdeburg')$(hat 'mailto:info@example.com')$(hat 'Die Anforderungen sind erfüllt')" "303 ${BF}200 jajajajajanein"
setze barriere_ergebnis 'Alle Anforderungen sind erfüllt'; ok "erfuellt: alte Luecken fallen weg" "$(req a "$BF")$(sed '/Bisherige Fassung/,$d' "$T/out" | grep -c 'PDF-Dateien')$(hat 'Die Anforderungen sind erfüllt')$(hat '>Veraltet<')" "200 0jaja"
ok "Protokoll" "$(sql "select count(*) from protokoll where aktion='Rechtstext übernommen'")" 4
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | head; echo fertig
