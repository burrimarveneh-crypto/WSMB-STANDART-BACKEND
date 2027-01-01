#!/usr/bin/env bash
# Alle automatischen Tests, für jede angegebene PHP-Version. Nur im Hauptprojekt.
# Aufruf im Projektordner: bash tests/alle.sh PHP-ORDNER [PHP-ORDNER …]
# Ein PHP-Ordner enthält php.exe und ext/ (Pakete „NTS x64“ von windows.php.net/download).
# Die Tests benutzen eigene Daten in einem Zwischenordner, nie den Ordner daten/. Es werden keine echten E-Mails verschickt.
# Der Zwischenordner bleibt danach liegen, damit man Fehler nachsehen kann. Sein Name steht am Ende.
cd "$(dirname "$0")/.." || exit 1
if [ $# -eq 0 ]; then
    echo "Bitte mindestens einen PHP-Ordner angeben." >&2
    exit 2
fi
lauf=$(mktemp -d)
if command -v cygpath >/dev/null; then
    lauf=$(cygpath -m "$lauf")
fi
# Kein Test fragt das echte GitHub.
export WSMB_GITHUB=aus
# Kein Test fragt das echte DNS nach Domains für E-Mails.
export WSMB_MX=aus
export WSMB_ROUTER="$PWD/tests/router.php"
if command -v cygpath >/dev/null; then
    WSMB_ROUTER=$(cygpath -m "$WSMB_ROUTER")
fi
# Für zwei Aufrufe zur selben Zeit beim zweiten WSMB_START=5 setzen, sonst sind die Ports doppelt belegt.
nummer=${WSMB_START:-0}
schlecht=0
for php in "$@"; do
    export WSMB_PHP="$php"
    export WSMB_LAUF="$lauf/$nummer"
    mkdir "$WSMB_LAUF"
    version=$("$php/php.exe" -r 'echo PHP_VERSION;')
    # Schreibfehler und Hinweise auf Veraltetes, die schon beim Lesen der Dateien auffallen.
    find public werkzeuge tests -name '*.php' -print0 \
        | xargs -0 -n 1 -P 8 "$php/php.exe" -d display_errors=1 -d error_reporting=-1 -l 2>&1 \
        | grep -v '^No syntax errors' | grep . > "$WSMB_LAUF/syntax"
    laufend=()
    for test in tests/*.sh; do
        name=$(basename "$test" .sh)
        if [ "$name" = alle ]; then
            continue
        fi
        # Jede Version bekommt eigene Ports.
        sed -E "s/\b80([1234][0-9])\b/8$nummer\1/g; s/\b25([23][0-9])\b/3$nummer\1/g" "$test" > "$WSMB_LAUF/$name.sh"
        bash "$WSMB_LAUF/$name.sh" > "$WSMB_LAUF/$name.txt" 2>&1 &
        laufend+=($!)
    done
    wait "${laufend[@]}"
    # Meldungen von PHP stehen nach „--- PHP-Fehler:“.
    {
        cat "$WSMB_LAUF/syntax"
        for ergebnis in "$WSMB_LAUF"/*.txt; do
            grep '^FEHL' "$ergebnis"
            sed -n '/^--- PHP-Fehler/,/^fertig/p' "$ergebnis" | grep -v '^--- PHP-Fehler\|^fertig'
            grep -q '^OK' "$ergebnis" || echo "FEHL $(basename "$ergebnis" .txt) hat nichts geprüft: $(tail -n 3 "$ergebnis")"
        done
    } | cut -c1-400 > "$WSMB_LAUF/fehler"
    gut=$(cat "$WSMB_LAUF"/*.txt | grep -c '^OK')
    if [ -s "$WSMB_LAUF/fehler" ]; then
        echo "PHP $version: $gut in Ordnung, Fehler:"
        cat "$WSMB_LAUF/fehler"
        schlecht=1
    else
        echo "PHP $version: alle $gut Tests in Ordnung"
    fi
    nummer=$((nummer + 1))
done
echo "Zwischenordner: $lauf"
exit $schlecht
