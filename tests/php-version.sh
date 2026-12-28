T="${WSMB_LAUF:?Bitte mit tests/alle.sh starten}/php-version"; mkdir -p "$T"; D="${WSMB_PHP:?}"
export WSMB_DATEN="$T/daten"; P=("$D/php.exe" -d extension_dir="$D/ext" -d extension=pdo_sqlite -d extension=mbstring)
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
z(){ "${P[@]}" -r 'require "public/app/bootstrap.php"; require "public/app/php_version.php"; echo php_zustand($argv[1], strtotime($argv[2]))["schild"];' -- "$1" "$2"; }
ok "aktuell" "$(z 8.5.14 2026-12-28)" "Aktuell"
ok "warnt vorher" "$(z 8.3.38 2027-06-01)|$(z 8.3.38 2027-07-10)|$(z 8.3.38 2027-12-31)" "Aktuell|Läuft bald aus|Läuft bald aus"
ok "veraltet" "$(z 8.3.38 2028-01-01)" "Veraltet"
ok "unbekannte Version" "$(z 9.0.0 2026-12-28)" "Nicht getestet"
ok "laufende Version ist getestet" "$("${P[@]}" -r 'require "public/app/bootstrap.php"; require "public/app/php_version.php"; echo isset(PHP_UPDATES_BIS[PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION]) ? "ja" : "nein";')" ja
ok "zu altes PHP erklaert" "$("${P[@]}" -r 'require "public/app/voraussetzungen.php"; echo voraussetzung_fehlt("8.2.30", get_loaded_extensions());' | grep -c 'nötig ist PHP 8.3')" 1
ok "Kommandozeile ohne Erweiterung" "$("$D/php.exe" -r 'require "public/app/bootstrap.php"; echo "weiter";')" "Diese PHP-Erweiterungen fehlen: pdo_sqlite, mbstring. Sie lassen sich in der Verwaltung des Hostings einschalten."
"$D/php.exe" -d error_log="$T/php.log" -S 127.0.0.1:8026 -t public "$WSMB_ROUTER" >"$T/server.log" 2>&1 & SV=$!
trap 'kill $SV' EXIT; sleep 1.5; B=http://127.0.0.1:8026
for p in / /admin/ /admin/anmelden.php; do ok "Website ohne Erweiterung: $p" "$(curl -s -o "$T/out" -w '%{http_code}' $B$p)$(grep -c 'pdo_sqlite, mbstring' "$T/out")" 5031; done
echo "--- PHP-Fehler:"; head -20 "$T/php.log" 2>/dev/null; echo fertig
