#!/usr/bin/env bash
# Legt ein Projekt für einen neuen Kunden an. Sein Repository enthält nur das Design und PROJEKT.md, nicht den Kern.
# Unter Windows genügt ein Doppelklick auf „Neuer Kunde.cmd“. Der fragt nach dem Namen und übergibt ihn in KUNDE.
# Sonst: bash werkzeuge/neuer-kunde.sh ORDNER [VERSION]
# Es entsteht auch ORDNER/installation.zip: Damit kommt das Backend einmal auf den Server. Veröffentlicht wird nichts.
set -euo pipefail

vorlage="${WSMB_VORLAGE:-https://github.com/burrimarveneh-crypto/WSMB-STANDART-BACKEND.git}"
version="${2:-}"
hier="$(cd "$(dirname "$0")/.." && pwd)"
if ! git -C "$hier" ls-files --error-unmatch public/app/bootstrap.php > /dev/null 2>&1; then
    echo "Neue Kunden legt man im Hauptprojekt an, nicht im Projekt eines Kunden." >&2
    exit 1
fi
name="$(printf '%s' "${KUNDE:-}" | tr -d '\000-\037' | sed 's/^ *//; s/ *$//')"
kurz="$(printf '%s' "$name" | sed 's/ä/ae/g; s/Ä/ae/g; s/ö/oe/g; s/Ö/oe/g; s/ü/ue/g; s/Ü/ue/g; s/ß/ss/g' | LC_ALL=C tr 'A-Z' 'a-z' | LC_ALL=C sed 's/[^a-z0-9][^a-z0-9]*/-/g; s/^-//; s/-$//' | cut -c1-40)"
ziel="${1:-${kurz:+$hier/../kunde-$kurz}}"
if [ -z "$ziel" ]; then
    echo "Bitte einen Namen eingeben." >&2
    exit 1
fi
if [ -e "$ziel" ]; then
    echo "$ziel gibt es schon." >&2
    exit 1
fi
mkdir -p "$ziel/public" "$ziel/werkzeuge"
cd "$ziel"
ziel="$(pwd)"
git init --quiet -b main
cp "$hier/werkzeuge/kern-aktualisieren.sh" werkzeuge/
cp "$hier/.gitattributes" "$hier/PROJEKT.md" .
cp -R "$hier/public/design" public/design
if [ -n "$name" ]; then
    # Der Name kommt als Text hinein, Sonderzeichen haben keine Bedeutung.
    NAME="$name" awk '{ if ($0 == "# Projekt: NAME DES KUNDEN") print "# Projekt: " ENVIRON["NAME"]; else if ($0 == "- **Kunde:**") print $0 " " ENVIRON["NAME"]; else print }' "$hier/PROJEKT.md" > PROJEKT.md
fi
cat "$hier/.gitignore" - > .gitignore <<'ENDE'

# Der Kern von WSMB-Digital gehört nicht in dieses Repository: bash werkzeuge/kern-aktualisieren.sh holt ihn.
/public/*
!/public/design/
/werkzeuge/*
!/werkzeuge/kern-aktualisieren.sh
/ANLEITUNG.md
/CLAUDE.md
/DESIGN.md
/NEUERUNGEN.md
/.claude/launch.json
ENDE
WSMB_VORLAGE="$vorlage" bash werkzeuge/kern-aktualisieren.sh "$version"
# Nur der Kern: Das Design kommt über Git in den Ordner design.
version="v$(sed -n "s/^const VERSION = '\(.*\)';.*/\1/p" public/app/bootstrap.php)"
git fetch --quiet --depth 1 "$vorlage" "refs/tags/$version"
mapfile -t pfade < <(sed -n 's#^public/##p' public/app/kernpfade.txt | tr -d '\r')
git archive --format=zip --output=installation.zip FETCH_HEAD:public "${pfade[@]}"
# Vorschau für Claude Code. Sie gilt nur auf diesem PC. Jeder Kunde bekommt einen eigenen Port.
if php="$(command -v php)"; then
    if command -v cygpath > /dev/null; then
        php="$(cygpath -m "$php")"
        ziel="$(cygpath -w "$ziel")"
    fi
    port=$((8100 + $(printf '%s' "$ziel" | cksum | cut -d' ' -f1) % 800))
    erweiterungen=''
    if [ -d "$(dirname "$php")/ext" ]; then
        erweiterungen="\"-d\", \"extension_dir=$(dirname "$php")/ext\", "
    fi
    for e in pdo_sqlite mbstring exif gd zip openssl; do
        if [ -f "$(dirname "$php")/ext/php_$e.dll" ]; then
            erweiterungen="$erweiterungen\"-d\", \"extension=$e\", "
        fi
    done
    mkdir -p .claude
    cat > .claude/launch.json <<ENDE
{
  "version": "0.0.1",
  "configurations": [
    {
      "name": "vorschau",
      "runtimeExecutable": "$php",
      "runtimeArgs": [$erweiterungen"-d", "display_errors=0", "-d", "upload_max_filesize=20M", "-d", "post_max_size=320M", "-S", "localhost:$port", "-t", "public"],
      "port": $port
    }
  ]
}
ENDE
fi
echo
echo "Fertig: $ziel"
echo "Jetzt in der Claude-App eine neue Sitzung in diesem Ordner öffnen und zum Beispiel „Los geht's“ schreiben."
