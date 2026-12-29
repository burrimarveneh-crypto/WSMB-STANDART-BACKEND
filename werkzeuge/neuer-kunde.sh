#!/usr/bin/env bash
# Legt ein Projekt für einen neuen Kunden an. Sein Repository enthält nur das Design und PROJEKT.md, nicht den Kern.
# Aufruf: bash werkzeuge/neuer-kunde.sh ORDNER [VERSION]
# Es entsteht auch ORDNER/installation.zip: Damit kommt das Backend einmal auf den Server. Veröffentlicht wird nichts.
set -euo pipefail

vorlage="${WSMB_VORLAGE:-https://github.com/burrimarveneh-crypto/WSMB-STANDART-BACKEND.git}"
ziel="${1:?Bitte einen Ordner für das neue Projekt angeben}"
version="${2:-}"
hier="$(cd "$(dirname "$0")/.." && pwd)"
if [ -e "$ziel" ]; then
    echo "$ziel gibt es schon." >&2
    exit 1
fi
mkdir -p "$ziel/public" "$ziel/werkzeuge"
cd "$ziel"
git init --quiet -b main
cp "$hier/werkzeuge/kern-aktualisieren.sh" werkzeuge/
cp "$hier/.gitattributes" "$hier/PROJEKT.md" .
cp -R "$hier/public/design" public/design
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
ENDE
WSMB_VORLAGE="$vorlage" bash werkzeuge/kern-aktualisieren.sh "$version"
# Nur der Kern: Das Design kommt über Git in den Ordner design.
version="v$(sed -n "s/^const VERSION = '\(.*\)';.*/\1/p" public/app/bootstrap.php)"
git fetch --quiet --depth 1 "$vorlage" "refs/tags/$version"
mapfile -t pfade < <(sed -n 's#^public/##p' public/app/kernpfade.txt | tr -d '\r')
git archive --format=zip --output=installation.zip FETCH_HEAD:public "${pfade[@]}"
echo "Fertig: $ziel. Weiter geht es in ANLEITUNG.md."
