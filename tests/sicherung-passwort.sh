S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test20"; mkdir -p "$T"
D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT); foreach([["chef@example.com","admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"],["rita@example.com","redakteur",null]] as [$m,$r,$t]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis,rechte) VALUES(?,?,?,?,?,?,\x27anfragen,seiten,analysen,medien,hochladen,herunterladen\x27)",[$m,$m,$h,time(),$r,$t]); abfrage("UPDATE benutzer SET email_bestaetigt=1"); einstellungen_speichern(["firmenname"=>"Pizzeria Roma"]);
$f=$argv[1]; $b=imagecreatetruecolor(1200,800); imagefill($b,0,0,imagecolorallocate($b,200,90,40)); imagejpeg($b,"$f/foto.jpg");' -- "$T"
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8024 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8024
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $d->exec("PRAGMA foreign_keys=ON"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
"$D/php.exe" tests/mailserver.php "$T/mails.txt" 2526 >/dev/null 2>&1 & SM=$!; trap 'kill $SV $SM' EXIT
code(){ "$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'; }
PW=langes-passwort-1; ein(){ t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=${3:-$PW}"; }
admin(){ sql 'update benutzer set totp_letzter_schritt=0' >/dev/null; ein a chef "$1" >/dev/null; t=$(tok a /admin/bestaetigen.php); req a /admin/bestaetigen.php -d "csrf=$t&code=$(code)" >/dev/null; a=$(tok a /admin/konto.php); }
V=/admin/vergessen.php
ok "vergessen ohne E-Mail-Versand" "$(req x $V)$(hat 'Administrator um einen neuen')$(hat 'name="email"')" "200 janein"
admin; ok "Backend-Adresse gemerkt" "$(sql "select wert from einstellungen where schluessel='backend_adresse'")" "$B"
echo '{"an":"info@example.com","server":"127.0.0.1","port":"2526","benutzer":"web@example.com","passwort":"postfach-geheim"}' > "$T/daten/mailversand.json"
v(){ local j=$1 m=$2; shift 2; u=$(tok $j $V); req $j $V -d "csrf=$u&email=$m" "$@"; }
ok "unbekannt und bekannt: gleiche Antwort" "$(v x niemand@example.com)$(v x Rita@example.com -H 'Host: 127.0.0.1:8024')" "303 /admin/anmelden.php303 /admin/anmelden.php"
sleep .5; ok "nur eine Mail, an Rita" "$(grep -c '^RCPT TO' "$T/mails.txt")$(grep '^RCPT TO' "$T/mails.txt")" "1RCPT TO:<rita@example.com>"
mailtext(){ "${P[@]}" -r '$m=explode("=====\n",str_replace("\r","",file_get_contents($argv[1]))); $m=array_values(array_filter($m,"trim")); preg_match("/base64\n\n(.*?)\n\n?(QUIT|$)/s",end($m),$t); echo base64_decode($t[1]??"");' -- "$T/mails.txt"; }
L=$(mailtext | grep -o 'http[^ ]*token=[0-9a-f]*'); ok "Link in der Mail" "${L%%token=*}" "$B/admin/einladung.php?"; Q=${L#*\?}
ok "Link gilt 1 Stunde" "$(sql "select (einladung_bis-strftime('%s','now')) between 3500 and 3600 from benutzer where email='rita@example.com'")" 1
ok "alte Anmeldung gilt bis dahin" "$(ein r rita)" "303 /admin/"
t=$(tok n "/admin/einladung.php?$Q"); ok "neues Passwort" "$(req n /admin/einladung.php -d "csrf=$t&$Q&passwort=neues-passwort-22&wiederholung=neues-passwort-22")$(req r /admin/)$(ein r2 rita)$(ein r2 rita neues-passwort-22)" "303 /admin/anmelden.php303 /admin/anmelden.php200 303 /admin/"
rm "$T/mails.txt"; curl -s -o /dev/null -c "$T/g" -b "$T/g" $B$V; u=$(tok g $V); curl -s -o /dev/null -H "Cookie: wsmb_admin=$(awk '/wsmb_admin/{print $7}' "$T/g")" -H 'Host: boese.example' -d "csrf=$u&email=rita@example.com" $B$V; sleep .5
ok "gefaelschter Host kommt nicht in den Link" "$(mailtext | grep -c boese)$(mailtext | grep -c "$B/admin/einladung")" "01"
rm "$T/mails.txt"; for i in 1 2 3 4; do v "m$i" rita@example.com >/dev/null; done; sleep .5; ok "hoechstens 3 Mails" "$(grep -c '^RCPT TO' "$T/mails.txt")" 1
ok "zu oft" "$(v x rita@example.com)$(hat 'Zu viele')" "200 ja"
sql "update benutzer set aktiv=0 where email='rita@example.com'; delete from anmeldeversuche" >/dev/null; sql "delete from anmeldeversuche" >/dev/null; rm -f "$T/mails.txt"; v x rita@example.com >/dev/null; sleep .3; ok "gesperrtes Konto bekommt nichts" "$(ls "$T" | grep -c mails)" 0; sql "update benutzer set aktiv=1" >/dev/null
v x chef@example.com >/dev/null; sleep .4; Q=$(mailtext | grep -o 'token=[0-9a-f]*'); t=$(tok n "/admin/einladung.php?$Q"); req n /admin/einladung.php -d "csrf=$t&$Q&passwort=chef-passwort-22&wiederholung=chef-passwort-22" >/dev/null; ok "Admin braucht weiter den zweiten Faktor" "$(ein n chef chef-passwort-22)" "303 /admin/bestaetigen.php"
admin chef-passwort-22; rm "$T/mails.txt"; ok "Einladung per Mail" "$(req a /admin/benutzer.php -d "csrf=$a&name=Ole&email=ole@example.com&aktion=einladen&art=mitarbeiter")$(req a /admin/benutzer.php)$(hat 'wurde an ole@example.com verschickt')$(grep -c 'TO:<ole@' "$T/mails.txt")" "303 /admin/benutzer.php200 ja1"
ok "Einladung: Mail abgelehnt" "$(req a /admin/benutzer.php -d "csrf=$a&name=Ab&email=ablehnen@example.com&aktion=einladen&art=mitarbeiter" >/dev/null; req a /admin/benutzer.php)$(hat 'konnte nicht verschickt werden')$(hat 'token=')" "200 jaja"
ok "keine Links im Protokoll" "$(sql "select count(*) from protokoll where details like '%token%' or details like '%http%'")" 0
# Aussperren
sql "delete from anmeldeversuche" >/dev/null; for i in $(seq 1 50); do echo "insert into anmeldeversuche(ip,email,zeit) values('9.9.9.$i','rita@example.com',strftime('%s','now'));"; done | tr -d '\n' > "$T/q"; "${P[@]}" -r '(new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"))->exec(file_get_contents($argv[1]));' -- "$T/q"
ok "Angriff: fremdes Geraet gesperrt" "$(ein f rita neues-passwort-22)$(hat 'Zu viele')" "200 ja"
t=$(tok r2 /admin/konto.php); req r2 /admin/abmelden.php -d "csrf=$t" >/dev/null; ok "Angriff: eigenes Geraet kommt rein" "$(ein r2 rita neues-passwort-22)" "303 /admin/"
t=$(tok r2 /admin/konto.php); req r2 /admin/abmelden.php -d "csrf=$t" >/dev/null; for i in 1 2 3 4 5; do ein r2 rita falsch >/dev/null; done; ok "bekanntes Geraet: nach 5 Versuchen gesperrt" "$(ein r2 rita neues-passwort-22)$(hat 'Zu viele')" "200 ja"
sed -i 's/\(bekannt\t[0-9a-f]\)./\1x/' "$T/r2"; ok "gefaelschtes Geraete-Cookie hilft nicht" "$(ein r2 rita neues-passwort-22)" "200 "
# Bilder, Sicherung
sql 'delete from anmeldeversuche' >/dev/null
curl -s -b "$T/a" -c "$T/a" -F "csrf=$a" -F aktion=hochladen -F "bilder[]=@$T/foto.jpg" -F "bilder[]=@$T/foto.jpg" -o /dev/null $B/admin/medien.php; I=$(sql 'select max(id) from medien'); F=$(sql "select datei from medien where id=$I")
req a /admin/suchmaschinen.php -d "csrf=$a&teilen_bild=$I" >/dev/null; req a "/admin/bild.php?id=$I" -d "csrf=$a&aktion=loeschen" >/dev/null; ok "Bild beim Teilen nicht loeschbar" "$(sql "select count(*) from medien where id=$I")$(hat 'Bild beim Teilen')" 1ja
req a /admin/suchmaschinen.php -d "csrf=$a&teilen_bild=" >/dev/null
rm -f "$T"/daten/sicherungen/*; echo alt > "$T/daten/letzter-lauf.txt"; req x / >/dev/null; req x / >/dev/null; ok "Besuch legt genau eine Sicherung an" "$(ls "$T/daten/sicherungen" | grep -c 'taeglich.sqlite$')$(ls "$T/daten/sicherungen" | wc -l)" 11
N=$(ls "$T/daten/sicherungen"); req a "/admin/bild.php?id=$I" -d "csrf=$a&aktion=loeschen" >/dev/null; ok "geloeschtes Bild sofort weg" "$(sql "select count(*) from medien where id=$I")$(req x "/bild.php?d=$F")$(ls "$T/daten/medien/geloescht" | wc -l)" "0404 3"
req a /admin/firmendaten.php -d "csrf=$a&firmenname=Verpfuscht" >/dev/null; sql "insert into anfragen(formular,seite,inhalt,stempel,zeit) values('K','kontakt','[]','neu',1)" >/dev/null
Y=/admin/system.php; ok "Zurueckspielen: Passwort, Auswahl" "$(req a $Y -d "csrf=$a&aktion=zurueckspielen&aktuell=falsch&sicherung=$N")$(req a $Y -d "csrf=$a&aktion=zurueckspielen&aktuell=chef-passwort-22&sicherung=../website.sqlite")$(hat 'wähle eine Sicherung')$(sql "select wert from einstellungen where schluessel='firmenname'")" "200 200 jaVerpfuscht"
ok "Redakteur darf nicht" "$(ein r3 rita neues-passwort-22 >/dev/null; t=$(tok r3 /admin/konto.php); req r3 $Y -d "csrf=$t&aktion=zurueckspielen&aktuell=neues-passwort-22&sicherung=$N")" "403 "
sleep 1; ok "Zurueckspielen" "$(req a $Y -d "csrf=$a&aktion=zurueckspielen&aktuell=chef-passwort-22&sicherung=$N")$(sql "select wert from einstellungen where schluessel='firmenname'")$(sql 'select count(*) from anfragen')$(sql "select count(*) from medien where id=$I")$(req x "/bild.php?d=$F")" "303 /admin/anmelden.phpPizzeria Roma01200 "
ok "danach alle abgemeldet, Datenbank heil" "$(req a /admin/)$(req r3 /admin/)$(sql 'PRAGMA integrity_check')$(sql 'PRAGMA user_version')$(sql "select count(*) from sqlite_master where type='index' and sql is not null")$(ls "$T/daten/sicherungen" | grep -c zurueck)" "303 /admin/anmelden.php303 /admin/anmelden.phpok$((10#$(ls public/app/migrationen | tail -1 | cut -c1-3)))$("${P[@]}" -r '$d=new PDO("sqlite::memory:"); foreach(glob("public/app/migrationen/*.sql") as $f) $d->exec(file_get_contents($f)); echo $d->query("select count(*) from sqlite_master where type=\"index\" and sql is not null")->fetchColumn();')1"
admin chef-passwort-22; ok "neu anmelden geht" "$(req a /admin/)" "200 "
# Aufraeumen und Fristen
touch -d '20 days ago' "$T"/daten/medien/geloescht/* 2>/dev/null; for d in 2020-01-01 2020-01-02; do cp "$T/daten/sicherungen/$N" "$T/daten/sicherungen/$d-120000-taeglich.sqlite"; done
"${P[@]}" -r 'require "public/app/bootstrap.php"; foreach([1,5,7,13] as $m) abfrage("INSERT INTO anfragen(formular,seite,inhalt,stempel,zeit) VALUES(\"K\",\"kontakt\",\"[]\",?,?)",["m$m",strtotime("-$m months -1 day")]);'
echo alt > "$T/daten/letzter-lauf.txt"; req x / >/dev/null; ok "ohne Frist bleibt alles, alte Sicherungen weg" "$(sql 'select count(*) from anfragen')$(ls "$T/daten/sicherungen" | grep -c ^2020)" 40
req a /admin/anfragen.php >/dev/null; ok "Auswahl zeigt Anzahl" "$(hat 'Älter als 3 Monate (3)')$(hat 'Älter als 12 Monate (1)')$(hat 'Älter als 24')" jajanein
ok "von Hand: 12 Monate, Unsinn" "$(req a /admin/anfragen.php -d "csrf=$a&aktion=alte-loeschen&monate=1")$(sql 'select count(*) from anfragen')$(req a /admin/anfragen.php -d "csrf=$a&aktion=alte-loeschen&monate=12")$(sql 'select count(*) from anfragen')" "303 /admin/anfragen.php4303 /admin/anfragen.php3"
sql "insert or replace into einstellungen values('anfragen_frist','Nach 6 Monaten')" >/dev/null; echo alt > "$T/daten/letzter-lauf.txt"; req x / >/dev/null; ok "automatisch nach 6 Monaten, ohne IP" "$(sql 'select count(*) from anfragen')$(sql "select wer||ip from protokoll where aktion='Alte Anfragen gelöscht' and wer='Automatisch'")" "2Automatisch"
ok "Datenschutztext nennt die Frist" "$("${P[@]}" -r 'require "public/app/bootstrap.php"; echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"spätestens nach 6 Monaten");')" 1
# Update von alter Version
kill $SV; sleep .5; mkdir "$T/alt"; "${P[@]}" -r '$d=new PDO("sqlite:".$argv[1]); foreach(glob("public/app/migrationen/*.sql") as $f) if((int)basename($f)<10) $d->exec(file_get_contents($f)); $d->exec("PRAGMA user_version=9");' -- "$T/alt/website.sqlite"; ok "Update sichert vorher" "$(WSMB_DATEN="$T/alt" "${P[@]}" -r 'require "public/app/bootstrap.php"; echo abfrage("PRAGMA user_version")->fetchColumn(); $s=array_key_first(sicherungen()); echo (new PDO("sqlite:".sicherungen_ordner()."/$s"))->query("PRAGMA user_version")->fetchColumn(), str_contains($s,"update"); sicherung_zurueckspielen($s); echo abfrage("PRAGMA user_version")->fetchColumn();')" "239123"
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | cut -c1-300 | grep -v 'MailFehler' | head; echo fertig
