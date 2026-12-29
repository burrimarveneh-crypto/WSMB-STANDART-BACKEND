S="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}"; T="$S/test4"
D="${WSMB_PHP:?}"
mkdir -p "$T"
export WSMB_DATEN="$T/daten"; PHP=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring)
"${PHP[@]}" -d error_log="$T/php.log" -S localhost:8013 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://localhost:8013; F=0
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
req(){ local j=$1 p=$2; shift 2; curl -s -o "$T/out" -w '%{http_code} %{redirect_url}' -b "$T/$j" -c "$T/$j" "$@" "$B$p" | sed "s#$B##"; }
tok(){ curl -s -b "$T/$1" -c "$T/$1" "$B$2" | tee "$T/out" | grep -o 'name="csrf" value="[^"]*"' | head -1 | cut -d'"' -f4; }
hat(){ grep -qF -- "$1" "$T/out" && echo ja || echo nein; }
php(){ "${PHP[@]}" -r "$1" -- "${@:2}"; }
sql(){ php '$d=new PDO("sqlite:".getenv("WSMB_DATEN")."/website.sqlite"); $r=$d->query($argv[1]); echo $r->columnCount()?$r->fetchColumn():"";' "$1"; }
code(){ php 'require "public/app/zwei_faktor.php"; echo totp_code($argv[1], intdiv(time(),30)+(int)$argv[2]);' "$1" "$2"; }
schluessel(){ grep -o 'class="schluessel">[^<]*' "$T/out" | cut -d'>' -f2 | tr -d ' '; }
PW=langes-passwort-1; PWS="passwort=$PW&wiederholung=$PW"
t=$(tok a /admin/einrichten.php)
ok "Erstes Konto" "$(req a /admin/einrichten.php -d "csrf=$t&name=Chef&email=chef@example.com&$PWS&code=$(cat "$T/daten/einrichtungscode.txt")")" "303 /admin/"
ok "Admin ohne 2FA muss einrichten" "$(req a /admin/)$(req a /admin/benutzer.php)" "303 /admin/zwei-faktor.php303 /admin/zwei-faktor.php"
sql "insert into einstellungen values('firmenname','Test')" >/dev/null; t=$(tok a /admin/zwei-faktor.php); G=$(schluessel); ok "QR und Schluessel da" "${#G}$(hat '<svg class="qr"')" 32ja
ok "falscher Code" "$(req a /admin/zwei-faktor.php -d "csrf=$t&aktion=einrichten&code=000000")$(hat 'Code stimmt nicht')" "200 ja"
C=$(code $G 0); ok "2FA einschalten" "$(req a /admin/zwei-faktor.php -d "csrf=$t&aktion=einrichten&code=$C")" "303 /admin/zwei-faktor.php"
t=$(tok a /admin/zwei-faktor.php); N=$(grep -oE '[A-Z2-7]{4}(-[A-Z2-7]{4}){3}' "$T/out"); ok "10 Notfallcodes" "$(echo "$N" | wc -l | tr -d ' ')" 10
req a /admin/zwei-faktor.php -d "csrf=$t&aktion=codes_gesichert" >/dev/null; req a /admin/zwei-faktor.php >/dev/null; ok "Codes danach weg, Passwort verlangt" "$(grep -cE '[A-Z2-7]{4}-[A-Z2-7]{4}' "$T/out")$(hat 'bestätige zuerst')" 0ja
t=$(tok a /admin/zwei-faktor.php); req a /admin/zwei-faktor.php -d "csrf=$t&aktion=neues_geraet" >/dev/null; req a /admin/zwei-faktor.php >/dev/null; ok "neues Geraet ohne Passwort verweigert" "$(hat 'class="qr"')" nein
req a /admin/zwei-faktor.php -d "csrf=$t&aktion=neue_codes" >/dev/null; ok "neue Codes ohne Passwort verweigert" "$(sql "select count(*) from protokoll where aktion like 'Neue Notfall%'")" 0
# Login mit zweitem Faktor
t=$(tok b /admin/anmelden.php); ok "Login -> Bestaetigung" "$(req b /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=$PW")" "303 /admin/bestaetigen.php"
ok "nur Passwort reicht nicht" "$(req b /admin/)$(req b /admin/benutzer.php)$(req b /admin/zwei-faktor.php)" "303 /admin/anmelden.php303 /admin/anmelden.php303 /admin/anmelden.php"
t=$(tok b /admin/bestaetigen.php); ok "schon benutzter Code" "$(req b /admin/bestaetigen.php -d "csrf=$t&code=$C")" "200 "
ok "naechster Code" "$(req b /admin/bestaetigen.php -d "csrf=$t&code=$(code $G 1)")$(req b /admin/)" "303 /admin/200 "
N1=$(echo "$N" | head -1); for i in 1 2; do t=$(tok c /admin/anmelden.php); req c /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=$PW" >/dev/null; t=$(tok c /admin/bestaetigen.php); R[$i]=$(req c /admin/bestaetigen.php -d "csrf=$t&code=$(echo $N1 | tr A-Z a-z)"); rm "$T/c"; done
ok "Notfallcode genau einmal" "${R[1]}|${R[2]}" "303 /admin/|200 "
# Einladung
t=$(tok a /admin/benutzer.php); ok "einladen" "$(req a /admin/benutzer.php -d "csrf=$t&name=Rita&email=Rita@example.com&aktion=einladen&art=mitarbeiter")" "303 /admin/benutzer.php"
req a /admin/benutzer.php >/dev/null; L=$(grep -o 'token=[0-9a-f]*' "$T/out"); req a /admin/benutzer.php >/dev/null; ok "Link nur einmal gezeigt" "${#L}$(hat token=)" 70nein
ok "doppelte E-Mail" "$(req a /admin/benutzer.php -d "csrf=$t&name=X&email=rita@example.com&aktion=einladen&art=mitarbeiter")$(hat 'schon ein Konto')" "200 ja"
ok "erfundene Kontoart" "$(req a /admin/benutzer.php -d "csrf=$t&name=X&email=x@example.com&aktion=einladen&art=chef")$(hat 'Art des Kontos auswählen')" "200 ja"
t=$(tok r /admin/anmelden.php); ok "Eingeladene ohne Passwort kommt nicht rein" "$(req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=")" "200 "
ok "falscher Link" "$(req r /admin/einladung.php?token=abc)" "404 "
t=$(tok r "/admin/einladung.php?$L"); ok "Passwort festlegen" "$(req r /admin/einladung.php -d "csrf=$t&$L&$PWS")" "303 /admin/anmelden.php"
ok "Link verbraucht" "$(req r "/admin/einladung.php?$L")" "404 "
t=$(tok r /admin/anmelden.php); ok "Redakteurin angemeldet" "$(req r /admin/anmelden.php -d "csrf=$t&email=rita@example.com&passwort=$PW")$(req r /admin/)" "303 /admin/200 "
for p in firmendaten suchmaschinen design system benutzer "benutzer-bearbeiten" protokoll; do ok "Redakteurin gesperrt: $p" "$(req r /admin/$p.php)" "403 "; done
t=$(tok r /admin/konto.php); ok "Redakteurin POST Benutzer/Einstellungen" "$(req r /admin/benutzer.php -d "csrf=$t&name=H&email=h@example.com&aktion=einladen&art=admin")$(req r /admin/firmendaten.php -d "csrf=$t&firmenname=Hack")$(sql 'select count(*) from benutzer')" "403 403 2"
# Verwaltung
RID=$(sql "select id from benutzer where email='rita@example.com'"); CID=$(sql "select id from benutzer where email='chef@example.com'"); H="/admin/benutzer-bearbeiten.php?id="
t=$(tok a $H$RID); ok "sperren wirkt sofort" "$(req a $H$RID -d "csrf=$t&aktion=sperren")$(req r /admin/)" "303 $H${RID}303 /admin/anmelden.php"
x=$(tok r /admin/anmelden.php); req r /admin/anmelden.php -d "csrf=$x&email=rita@example.com&passwort=$PW" >/dev/null; ok "gesperrt: kein Login" "$(hat 'ist falsch')" ja
req a $H$RID -d "csrf=$t&aktion=entsperren" >/dev/null; ok "eigenes Konto nicht loeschbar/sperrbar" "$(req a $H$CID -d "csrf=$t&aktion=loeschen")$(sql "select count(*) from benutzer where id=$CID and aktiv=1")" "303 /admin/benutzer.php1"
ok "Kontoart aendern" "$(req a $H$RID -d "csrf=$t&aktion=daten&name=Rita&email=rita@example.com&art=admin")$(sql "select rolle from benutzer where id=$RID")" "303 $H${RID}admin"
ok "loeschen" "$(req a $H$RID -d "csrf=$t&aktion=loeschen")$(sql 'select count(*) from benutzer')" "303 /admin/benutzer.php1"
# 2FA-Sperre
t=$(tok d /admin/anmelden.php); req d /admin/anmelden.php -d "csrf=$t&email=chef@example.com&passwort=$PW" >/dev/null; t=$(tok d /admin/bestaetigen.php); for i in 1 2 3 4 5 6; do req d /admin/bestaetigen.php -d "csrf=$t&code=00000$i" >/dev/null; done; ok "Codes raten wird gesperrt" "$(hat 'Zu viele Fehlversuche')" ja
# Protokoll
t=$(tok e /admin/anmelden.php); req e /admin/anmelden.php -d "csrf=$t&email=MeinGeheimesPasswort&passwort=x" >/dev/null
ok "Protokoll sichtbar" "$(req a /admin/protokoll.php)$(hat 'Anmeldung gesperrt')$(hat 'Benutzer gelöscht')" "200 jaja"
ok "keine Geheimnisse im Protokoll" "$(sql "select count(*) from protokoll where wer||details like '%geheimespasswort%' or details like '%token%' or details like '%$G%'")" 0
echo "--- PHP-Fehler:"; cat "$T/php.log" 2>/dev/null | head -20; echo fertig
