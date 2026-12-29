S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test31"; mkdir -p "$T"
D="${WSMB_PHP:?}"; cp -r public werkzeuge "$T/"; cd "$T" || exit 1
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring -d extension=exif -d extension=gd -d extension=zip)
"${P[@]}" -r 'require "public/app/bootstrap.php"; $h=password_hash("langes-passwort-1",PASSWORD_DEFAULT);
foreach([["rita","seiten,inhalt-neuigkeiten,inhalt-downloads,hochladen,herunterladen"],["dora","seiten,medien,inhalt-downloads,hochladen,herunterladen"],["nele",""]] as [$n,$r]) abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,rechte) VALUES(?,?,?,?,?,?)",["$n@example.com",ucfirst($n),$h,time(),"redakteur",$r]);
abfrage("INSERT INTO einstellungen VALUES(?,?),(?,?)",["rechte_redakteur","seiten,medien,inhalt-downloads,hochladen,herunterladen","firmenname","Schule"]);
file_put_contents("plan.pdf","%PDF-1.4\n".str_repeat("a",3000)); file_put_contents("neu.pdf","%PDF-1.7\nneu"); file_put_contents("boese.pdf","<?php echo 1;"); file_put_contents("x.php","<?php echo 1;"); file_put_contents("seite.html","<b>x"); file_put_contents("leer.pdf",""); file_put_contents("liste.csv","a;b");
$b=imagecreatetruecolor(1800,900); imagejpeg($b,"foto.jpg");'
"${P[@]}" -d error_log="$T/php.log" -d display_errors=0 -S 127.0.0.1:8030 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8030; UA='Mozilla/5.0 (Windows NT 10.0) Firefox/130'
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -D "$T/h" -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ LC_ALL=C grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
kopf(){ LC_ALL=C grep -qi -- "$1" "$T/h" && echo ja || echo nein; }
sql(){ "${P[@]}" -r '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); echo implode(",",$d->query($argv[1])->fetchAll(PDO::FETCH_COLUMN));' -- "$1"; }
php(){ "${P[@]}" -r '$_SERVER["HTTP_HOST"]="a.de"; require "public/app/bootstrap.php"; require "public/app/frontend.php"; '"$1"; }
ein(){ local t; t=$(tok $1 /admin/anmelden.php); req $1 /admin/anmelden.php -d "csrf=$t&email=$2@example.com&passwort=langes-passwort-1" >/dev/null; tok $1 /admin/konto.php; }
N='/admin/inhalt.php?art=neuigkeiten'; LN='/admin/inhalte.php?art=neuigkeiten'; W='/admin/inhalt.php?art=downloads'; LW='/admin/inhalte.php?art=downloads'
r=$(ein r rita); d=$(ein d dora); n=$(ein n nele)
heute=$(date +%F); gestern=$(date -d yesterday +%F); morgen=$(date -d tomorrow +%F)
# Rechte
ok "ohne Anmeldung" "$(req x "$LN")$(req x "$N")$(req x '/admin/datei.php?eintrag=1&feld=datei')$(req x '/admin/inhalt-vorschau.php?art=neuigkeiten&id=1')" "303 /admin/anmelden.php303 /admin/anmelden.php303 /admin/anmelden.php303 /admin/anmelden.php"
ok "neue Inhaltsart ist gesperrt, bis sie freigegeben ist" "$(req r /admin/)$(hat 'href="/admin/inhalte.php"')$(req r /admin/inhalte.php)$(hat art=downloads)$(hat art=neuigkeiten)$(req r "$LN")$(req r "$N" -d "csrf=$r&aktion=sichtbar&feld_titel=x&feld_text=x")$(sql 'select count(*) from eintraege')" "200 ja200 janein403 403 0"
ok "nur wer den Bereich hat" "$(req n "$LW")$(req n "$W")$(req n "/admin/inhalt-vorschau.php?art=downloads&id=1")" "403 403 403 "
ok "ohne Freigabe kein Menuepunkt" "$(req n /admin/)$(hat inhalte.php)$(req n /admin/inhalte.php)" "200 nein403 "
ok "unbekannte Art" "$(req r '/admin/inhalte.php?art=quatsch')$(req r '/admin/inhalte.php?art[]=x')$(req r /admin/inhalt.php)" "303 /admin/inhalte.php303 /admin/inhalte.php303 /admin/inhalte.php"
sql "update einstellungen set wert='seiten,medien,inhalt-downloads,inhalt-neuigkeiten,hochladen,herunterladen' where schluessel='rechte_redakteur'" >/dev/null
ok "ein Menuepunkt fuer alles, leere Liste" "$(req r "$LN")$(hat 'href="/admin/inhalte.php" aria-current="page"')$(hat 'Noch keine Einträge')$(req d /admin/inhalte.php)$(hat art=neuigkeiten)$(hat '<strong>0 sichtbar')" "200 jaja200 neinja"
ok "leere Seiten" "$(req x /neuigkeiten)$(hat 'nichts Neues')$(req x /downloads)$(hat 'keine Dateien')$(req x /)$(hat 'class="slider"')" "200 ja200 ja200 nein"
# Entwurf und Veroeffentlichen
s(){ req r "$N${1:+&id=$1}" -d "csrf=$r" "${@:2}"; }
ok "Ueberschrift ist immer Pflicht" "$(s '' -d 'aktion=entwurf&feld_titel=&feld_text=x')$(hat 'Bitte ausfüllen')$(sql 'select count(*) from eintraege')" "200 ja0"
ok "Entwurf darf Luecken haben" "$(s '' -d 'aktion=entwurf' -d 'feld_titel=Gr%C3%B6%C3%9Fes+Fest+%26+mehr!')$(sql 'select adresse||sichtbar||ifnull(veroeffentlicht_am,0) from eintraege')" "303 $N&id=1groesses-fest-mehr00"
ok "Entwurf ist nicht zu sehen" "$(req x /neuigkeiten)$(hat Fest)$(req x /neuigkeiten/groesses-fest-mehr)" "200 nein404 "
ok "Vorschau zeigt ihn" "$(req r '/admin/inhalt-vorschau.php?art=neuigkeiten&id=1')$(hat '<h1>Größes Fest &amp; mehr!</h1>')$(req d '/admin/inhalt-vorschau.php?art=neuigkeiten&id=1')" "200 ja403 "
ok "Veroeffentlichen braucht alle Pflichtfelder" "$(s 1 -d 'aktion=sichtbar&feld_titel=Sommerfest&feld_text=')$(hat 'Bitte ausfüllen')$(sql 'select sichtbar from eintraege')" "200 ja0"
TEXT=$'## Ablauf <b>\nAb **10 Uhr**\n- Musik\n- [Karten](https://example.com/a?b=1&c=2)\n\n[boese](javascript:alert(1)) <script>'
ok "veroeffentlichen, Adresse folgt bis dahin dem Titel" "$(s 1 -d "aktion=sichtbar&feld_titel=Sommerfest&feld_tag=$morgen&stellen[]=slider&stellen[]=quatsch" --data-urlencode "feld_text=$TEXT")$(sql "select adresse||sichtbar||stellen from eintraege")" "303 $N&id=1sommerfest1slider"
ok "eigene Seite" "$(req x /neuigkeiten/sommerfest)$(hat '<h1>Sommerfest</h1>')$(hat '<title>Sommerfest – Schule</title>')$(hat 'og:type" content="article"')$(hat 'name="description" content="Ablauf')" "200 jajajaja"
ok "Formatierung sicher" "$(hat '<h2>Ablauf &lt;b&gt;</h2>')$(hat '<p>Ab <strong>10 Uhr</strong></p>')$(hat '<li>Musik</li>')$(hat '<a href="https://example.com/a?b=1&amp;c=2">Karten</a>')$(hat 'href="javascript')$(hat '<script>')" jajajajaneinnein
ok "Uebersicht und Slider" "$(req x /neuigkeiten)$(hat 'href="/neuigkeiten/sommerfest"')$(req x /)$(hat 'class="slider"')$(hat Sommerfest)" "200 ja200 jaja"
s 1 -d 'aktion=sichtbar&feld_titel=Neuer+Titel&feld_text=x&stellen[]=slider' >/dev/null; ok "Adresse bleibt danach gleich" "$(req x /neuigkeiten/sommerfest)$(hat 'Neuer Titel')$(req x /Neuigkeiten/Sommerfest/)" "200 ja301 /neuigkeiten/sommerfest"
s '' -d 'aktion=sichtbar&feld_titel=Sommerfest&feld_text=zwei' >/dev/null; ok "doppelter Titel" "$(sql 'select adresse from eintraege order by id')$(req x /)$(hat zwei)" "sommerfest,sommerfest-2200 nein"
ok "neueste zuerst" "$(sql "update eintraege set veroeffentlicht_am=1000000 where id=1" >/dev/null; curl -s $B/neuigkeiten | grep -o 'href="/neuigkeiten/[^"]*' | tr '\n' ' ')" 'href="/neuigkeiten/sommerfest-2 href="/neuigkeiten/sommerfest '
s "" -d "aktion=entwurf&feld_titel=Nur+Entwurf" >/dev/null; ok "Uebersicht zaehlt" "$(req r /admin/inhalte.php)$(hat '<strong>2 sichtbar')$(hat '1 Entwurf')$(hat 'Slider auf der Startseite')" "200 jajaja"; sql "delete from eintraege where id=3" >/dev/null; sql "update sqlite_sequence set seq=2 where name='eintraege'" >/dev/null
# Zeitplan
s 2 -d "aktion=sichtbar&feld_titel=Zwei&feld_text=zwei&ab=$morgen" >/dev/null; ok "geplant" "$(req x /neuigkeiten/sommerfest-2)$(req r "$LN")$(hat 'Erscheint am')" "404 200 ja"
s 2 -d "aktion=sichtbar&feld_titel=Zwei&feld_text=zwei&bis=$gestern" >/dev/null; ok "abgelaufen" "$(req x /neuigkeiten/sommerfest-2)$(req r "$LN")$(hat 'Abgelaufen (1)')" "404 200 ja"
s 2 -d "aktion=sichtbar&feld_titel=Zwei&feld_text=zwei&ab=$heute&bis=$heute" >/dev/null; ok "erster und letzter Tag zaehlen mit" "$(req x /neuigkeiten/sommerfest-2)" "200 "
ok "Ende vor Anfang" "$(s 2 -d "aktion=sichtbar&feld_titel=Zwei&feld_text=zwei&ab=$morgen&bis=$heute")$(hat 'vor dem Anfang')" "200 ja"
# Stellen
st(){ req r "$LN" -d "csrf=$r&aktion=stelle&stelle=${2:-slider}&$1"; }
ok "Slider: die neuesten, hoechstens einer" "$(st 'an=1&anzahl=1&welche=neueste')$(req x /)$(hat Zwei)$(hat 'Neuer Titel')" "303 $LN#stelle-slider200 janein"
ok "Slider aus" "$(st 'anzahl=5')$(req x /)$(hat 'class="slider"')" "303 $LN#stelle-slider200 nein"
ok "Slider: falsche Angaben" "$(st 'an=1&anzahl=0')$(st 'an=1&anzahl=x')$(st 'an=1&anzahl=3' quatsch)$(sql 'select eingeschaltet||anzahl from inhaltsstellen')" "200 200 303 ${LN}05"
# Google und Zahlen
sql "insert or replace into einstellungen values('indexierbar','1')" >/dev/null; ok "Sitemap mit Eintraegen" "$(php 'sitemap_ausgeben();' | grep -c 'a.de/neuigkeiten/sommerfest')$(req x /neuigkeiten/sommerfest)$(hat 'rel="canonical"')" "2200 ja"
curl -s -o /dev/null -A "$UA" $B/neuigkeiten/sommerfest; ok "Besucher je Eintrag" "$(sql "select seite||aufrufe from besuche where seite like 'neuigkeiten/%'")$(req r "$LN")$(hat '1 Besucher in 30')$(php 'require "public/app/analyse.php"; echo json_encode(analyse_daten("30")["seiten"],JSON_UNESCAPED_UNICODE);' | grep -c 'Neuigkeiten: Neuer Titel')" "neuigkeiten/11200 ja1"
# Bild
curl -s -b "$T/d" -c "$T/d" -F "csrf=$d" -F aktion=hochladen -F "bilder[]=@foto.jpg" -o /dev/null $B/admin/medien.php; s 1 -d 'aktion=sichtbar&feld_titel=Neuer+Titel&feld_text=x&feld_bild=1' >/dev/null
ok "Bild, auch beim Teilen" "$(req x /neuigkeiten/sommerfest)$(hat '<img')$(hat 'og:image"')$(req d '/admin/bild.php?id=1' -d "csrf=$d&aktion=loeschen")$(hat 'Neuigkeiten: Neuer Titel')$(sql 'select count(*) from medien')" "200 jaja200 ja1"
# Dateien
dl(){ curl -s -o "$T/out" -D "$T/h" -w '%{http_code} %{redirect_url}' -b "$T/r" -F "csrf=$r" -F "aktion=${AKT:-sichtbar}" -F "feld_name=${3:-Klasse 5a}" ${2:+-F "feld_datei=@$2"} "$B$W${1:+&id=$1}" | sed "s#$B##"; }
ok "Datei ist Pflicht" "$(dl '')$(hat 'Bitte eine Datei')$(AKT=entwurf dl '' '' Leer)" "200 ja303 $W&id=3"
ok "Verbotenes" "$(dl '' x.php)$(hat 'nicht erlaubt')$(dl '' seite.html)$(hat 'nicht erlaubt')$(dl '' boese.pdf)$(hat 'passt nicht')$(dl '' leer.pdf)$(hat 'ist leer')$(sql 'select count(*) from dateien')" "200 ja200 ja200 ja200 ja0"
ok "hochladen" "$(dl '' plan.pdf)$(sql 'select bezug||name||groesse from dateien')$(req x /downloads)$(hat 'href="/dateien/4/datei"')$(hat 'Klasse 5a <span class="dateiangabe">(PDF, 3 KB)')" "303 $W&id=4eintrag/4/dateiplan.pdf3009200 jaja"
ok "Datei kommt unveraendert an" "$(curl -s $B/dateien/4/datei | cmp - plan.pdf && echo gleich)$(req x /dateien/4/datei)$(kopf 'content-type: application/pdf')$(kopf 'nosniff')$(kopf 'inline; filename="plan.pdf"')" "gleich200 jajaja"
ok "nicht direkt erreichbar" "$(ls "$T/public" | grep -c daten)$(req x "/daten/dateien/$(sql 'select ablage from dateien')")" "0404 "
E=$(grep -i ^etag "$T/h"; req x /dateien/4/datei >/dev/null; grep -i '^etag' "$T/h" | cut -d' ' -f2 | tr -d '\r'); ok "unveraendert: 304" "$(req x /dateien/4/datei -H "If-None-Match: $E")" "304 "
ok "falsche Dateiadressen" "$(req x /dateien/4/name)$(req x /dateien/99/datei)$(req x /dateien/4)$(req x /dateien/3/datei)" "404 404 404 404 "
ok "Austausch behaelt den Link" "$(dl 4 neu.pdf)$(curl -s $B/dateien/4/datei | cmp - neu.pdf && echo neu)$(sql 'select count(*) from dateien')$(ls daten/dateien | grep -vc geloescht)$(ls daten/dateien/geloescht | wc -l)" "303 $W&id=4neu111"
ok "ohne neue Datei bleibt sie" "$(dl 4 '' 'Klasse 5b')$(req x /dateien/4/datei)" "303 $W&id=4200 "
curl -s -o /dev/null -A "$UA" $B/dateien/4/datei; ok "Downloads gezaehlt, ohne Programme" "$(sql 'select bezug||anzahl from abrufe')$(req r "$LW")$(hat '1 Download in')" "eintrag/4/datei1200 ja"
ok "Datenschutz nennt Downloads" "$(php 'echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"Dateien heruntergeladen");')" 1
AKT=entwurf dl 4 >/dev/null; ok "Entwurf: Datei nur im Backend" "$(req x /dateien/4/datei)$(req r '/admin/datei.php?eintrag=4&feld=datei')$(req n '/admin/datei.php?eintrag=4&feld=datei')$(req r '/admin/datei.php?eintrag=99&feld=datei')$(req r '/admin/inhalt-vorschau.php?art=downloads&id=4')$(hat '/admin/datei.php?eintrag=4&amp;feld=datei')" "404 200 403 303 /admin/200 ja"
dl 4 >/dev/null; dl '' liste.csv Zweite >/dev/null; ok "CSV wird heruntergeladen" "$(req x /dateien/5/datei)$(kopf 'attachment; filename="liste.csv"')" "200 ja"
ok "Reihenfolge von Hand" "$(req r "$LW" -d "csrf=$r&aktion=hoch&eintrag=5")$(curl -s $B/downloads | grep -o '/dateien/[0-9]*' | tr '\n' ' ')" "303 $LW/dateien/5 /dateien/4 "
curl -s -o /dev/null -b "$T/r" -F "csrf=$r" -F aktion=sichtbar -F feld_titel=A -F feld_text=x -F "feld_anhang=@plan.pdf" "$B$N&id=1"; ok "freiwillige Datei" "$(req x /neuigkeiten/sommerfest)$(hat '/dateien/1/anhang')$(s 1 -d 'aktion=sichtbar&feld_titel=A&feld_text=x&feld_anhang_weg=1')$(req x /neuigkeiten/sommerfest)$(hat '/dateien/')" "200 ja303 $N&id=1200 nein"
ok "ohne CSRF" "$(req r "$W&id=4" -d 'aktion=loeschen')$(sql 'select count(*) from eintraege where id=4')" "403 1"
# Uploads und die Rechte zum Hochladen und Herunterladen
M=/admin/medien.php; MD="$M?ansicht=dateien"; FR="seiten,medien,inhalt-downloads,inhalt-neuigkeiten"
frei(){ sql "update einstellungen set wert='$1' where schluessel='rechte_redakteur'" >/dev/null; }
curl -s -o /dev/null -b "$T/r" -F "csrf=$r" -F aktion=entwurf -F feld_titel=Geheim -F "feld_anhang=@plan.pdf" "$B$N"; G=$(sql 'select max(id) from eintraege')
ok "Uploads zeigt Bilder und Dateien" "$(req d $M)$(hat '<h1>Uploads</h1>')$(hat 'Bilder (1)')$(hat 'Dateien (2)')$(req d "$MD")$(hat neu.pdf)$(hat liste.csv)$(hat 'Downloads: Klasse 5a')$(hat 'href="/admin/datei.php?eintrag=4&amp;feld=datei"')" "200 jajaja200 jajajaja"
ok "Dateien aus gesperrten Inhalten fehlen" "$(hat plan.pdf)$(hat Geheim)$(hat 'stehen hier nicht')$(req d "/admin/datei.php?eintrag=$G&feld=anhang")$(req n "$MD")" "neinneinja403 403 "
frei "$FR,herunterladen"; ok "ohne Hochladen: nichts zu sehen, nichts moeglich" "$(req d $M)$(hat 'type="file"')$(req d /admin/bildauswahl.php)$(hat 'type="file"')$(curl -s -b "$T/d" -F "csrf=$d" -F aktion=hochladen -F 'bilder[]=@foto.jpg' -o /dev/null -w '%{http_code}' $B$M)$(curl -s -b "$T/d" -F "csrf=$d" -F 'bilder[]=@foto.jpg' -o /dev/null -w '%{http_code}' $B/admin/bildauswahl.php)$(sql 'select count(*) from medien')" "200 nein200 nein4034031"
ok "ohne Hochladen: Dateien in Eintraegen" "$(req r "$W&id=4")$(hat 'type="file"')$(hat '>neu.pdf</a>')$(dl 4 plan.pdf)$(hat 'Du darfst keine Dateien hochladen')$(curl -s $B/dateien/4/datei | cmp - neu.pdf && echo alt)$(dl 4)" "200 neinja200 jaalt303 $W&id=4"
frei "$FR,hochladen"; ok "ohne Herunterladen: nur im Backend gesperrt" "$(req d "$MD")$(hat neu.pdf)$(hat datei.php)$(req d '/admin/datei.php?eintrag=4&feld=datei')$(req r "$W&id=4")$(hat '>neu.pdf</a>')$(hat '<strong>neu.pdf</strong>')$(req r /dateien/4/datei)$(req x /dateien/4/datei)" "200 janein403 200 neinja200 200 "
frei "$FR,hochladen,herunterladen"; req r "$N&id=$G" -d "csrf=$r&aktion=loeschen" >/dev/null
# Passwortschutz
Q='/admin/seite.php?seite=downloads'
ok "zu kurz, Startseite nie" "$(req r $Q -d "csrf=$r&aktion=schutz&seitenpasswort=kurz")$(hat 'mindestens 8')$(req r '/admin/seite.php?seite=startseite' -d "csrf=$r&aktion=schutz&seitenpasswort=lang-genug")$(sql 'select count(*) from seitenschutz')" "200 ja303 /admin/seite.php?seite=startseite0"
ok "Seite schuetzen" "$(req r $Q -d "csrf=$r&aktion=schutz&seitenpasswort=eltern-2027")$(sql 'select seite from seitenschutz')$(sql "select count(*) from protokoll where details like '%eltern%'")" "303 $Q#schutzdownloads0"
ok "Abfrage statt Inhalt" "$(req x /downloads)$(hat 'name="seitenpasswort"')$(hat 'Klasse')$(kopf 'x-robots-tag: noindex')$(req x /dateien/4/datei)" "200 janeinja302 /downloads"
ok "nicht in der Sitemap" "$(php 'sitemap_ausgeben();' | grep -c 'a.de/downloads')" 0
ok "falsches Passwort" "$(req x /downloads -d seitenpasswort=falsch)$(hat 'Passwort ist falsch')$(req x /downloads)$(hat Klasse)" "200 ja200 nein"
ok "richtiges Passwort" "$(req x /downloads -d seitenpasswort=eltern-2027)$(kopf 'httponly')$(req x /downloads)$(hat Klasse)$(req x /dateien/4/datei)$(kopf 'no-store')" "303 /downloadsja200 ja200 ja"
ok "richtige Eingabe zaehlt nicht als Versuch" "$(sql "select count(*) from anmeldeversuche where ip like 'seite:%'")" 1
req r $Q -d "csrf=$r&aktion=schutz&seitenpasswort=anderes-2028" >/dev/null; ok "neues Passwort sperrt alle aus" "$(req x /downloads)$(hat Klasse)" "200 nein"
for i in $(seq 1 20); do req y /downloads -d seitenpasswort=falsch >/dev/null; done; ok "zu viele Versuche, Backend bleibt offen" "$(req y /downloads -d seitenpasswort=anderes-2028)$(hat 'Zu viele')$(ein r2 rita | wc -c | tr -d " ")" "200 ja65"
ok "Datenschutz nennt das Cookie" "$(php 'echo substr_count(json_encode(datenschutz_deutschland(),JSON_UNESCAPED_UNICODE),"zugang_");')" 1
rm public/design/passwort.php; ok "ohne passwort.php im Design" "$(req x /downloads)$(hat 'name="seitenpasswort"')$(kopf "form-action 'self'")" "200 jaja"
ok "aufheben" "$(req r $Q -d "csrf=$r&aktion=schutz-aufheben")$(req x /downloads)$(hat Klasse)" "303 $Q#schutz200 ja"
# Sicherung und Loeschen
ok "ZIP enthaelt die Dateien" "$(php '$z=new ZipArchive; $z->open(sicherung_erstellen()); $n=0; for($i=0;$i<$z->numFiles;$i++) $n+=str_starts_with($z->getNameIndex($i),"dateien/"); $z->close(); echo $n;')" 2
SI=$(php 'echo sicherung_anlegen(db(),"taeglich");')
ok "loeschen" "$(req r "$W&id=4" -d "csrf=$r&aktion=loeschen")$(req x /dateien/4/datei)$(sql 'select count(*) from dateien')$(sql 'select count(*) from abrufe')" "303 ${LW}404 10"
php "sicherung_zurueckspielen('$SI');"; ok "Sicherung bringt Eintrag und Datei zurueck" "$(curl -s $B/dateien/4/datei | cmp - neu.pdf && echo da)" da
"$D/php.exe" -r 'foreach(glob("daten/dateien/geloescht/*") as $f) touch($f,time()-16*86400);'; php 'dateien_aufraeumen();'; ok "alte geloeschte Dateien verschwinden, andere bleiben" "$(ls daten/dateien/geloescht | wc -l | tr -d ' ')$(req x /dateien/4/datei)" "0200 "
ok "Erinnerung an die Sicherung" "$(php 'echo (int)sicherung_erinnern(); abfrage("UPDATE dateien SET erstellt_am=?",[time()-40*86400]); echo (int)sicherung_erinnern(); sicherung_geladen_merken(); echo (int)sicherung_erinnern();')" 010
# Umgang mit dem Design
code(){ "$D/php.exe" -r 'require "public/app/zwei_faktor.php"; echo totp_code("GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ", intdiv(time(),30));'; }
php 'abfrage("INSERT INTO benutzer(email,name,passwort_hash,erstellt_am,rolle,totp_geheimnis) VALUES(?,?,?,?,?,?)",["chef@example.com","Chefin",password_hash("langes-passwort-1",PASSWORD_DEFAULT),time(),"admin","GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ"]);'; ein c chef >/dev/null; t=$(tok c /admin/bestaetigen.php); req c /admin/bestaetigen.php -d "csrf=$t&code=$(code)" >/dev/null
r=$(ein r rita); d=$(ein d dora)
cp public/design/inhalte.php weg.php; sed -i "/^    'downloads'/,/^    \],/d" public/design/inhalte.php; sed -i 's/<?php \$dateien = .*/<?php $dateien = [] ?>/' public/design/seiten/downloads.php; sleep 3
ok "Art aus dem Design entfernt: Eintraege bleiben" "$(req r /admin/)$(hat 'art=downloads')$(req x /dateien/4/datei)$(sql "select count(*) from eintraege where art='downloads'")$(req c "$MD")$(hat neu.pdf)$(hat 'nicht mehr zeigt')$(req c '/admin/datei.php?eintrag=4&feld=datei')$(req r '/admin/datei.php?eintrag=4&feld=datei')$(req d "$MD")$(hat neu.pdf)" "200 nein404 3200 jaja200 403 200 nein"
echo '<?php return ["x"=>["name"=>"X"]];' > public/design/inhalte.php; sleep 3; ok "Fehler im Design: Backend laeuft weiter" "$(req r /admin/)$(req r /admin/seiten.php)$(req c /admin/inhalte.php)$(hat 'falsch eingerichtet')$(req c "$MD")" "200 200 200 ja200 "
rm public/design/inhalte.php; echo '<?php require __DIR__."/../kopf.php" ?>' > public/design/seiten/startseite.php; sleep 3; ok "Design ohne Inhaltsarten" "$(req r /admin/)$(hat inhalte.php)$(req x /)$(req c /admin/)$(hat inhalte.php)$(req c /admin/inhalte.php)$(hat 'nicht eingerichtet')$(req r /admin/inhalte.php)" "200 nein200 200 ja200 ja403 "
echo "--- PHP-Fehler:"; grep -v '^\(Stack\|#\|  thrown\)' "$T/php.log" 2>/dev/null | cut -c1-300 | grep -v 'nicht richtig angelegt' | head; echo fertig
