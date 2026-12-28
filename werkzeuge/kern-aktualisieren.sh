#!/usr/bin/env bash
# Holt den aktuellen Kern von WSMB-Digital in ein Kundenprojekt.
# Aufruf im Projektordner: bash werkzeuge/kern-aktualisieren.sh ADRESSE-DER-VORLAGE
# Design, PROJEKT.md und Inhalte bleiben unberührt. Es wird nichts committet und nichts veröffentlicht.
set -euo pipefail

main() {
    local vorlage="${1:?Bitte die Adresse der Vorlage angeben}"
    local kern=(public/admin public/app public/assets/admin public/index.php public/bild.php public/.htaccess werkzeuge ANLEITUNG.md CLAUDE.md DESIGN.md)
    cd "$(git rev-parse --show-toplevel)"
    if [ -n "$(git status --porcelain)" ]; then
        echo "Es gibt nicht gesicherte Änderungen. Bitte zuerst committen." >&2
        exit 1
    fi
    git fetch --quiet "$vorlage" main
    # Erst prüfen, ob alles da ist, dann ersetzen. So verschwinden auch gelöschte Dateien.
    for pfad in "${kern[@]}"; do
        git cat-file -e "FETCH_HEAD:$pfad"
    done
    git rm -r --quiet --ignore-unmatch -- "${kern[@]}"
    git checkout FETCH_HEAD -- "${kern[@]}"
    grep -o "VERSION = '[^']*'" public/app/bootstrap.php
    git status --short
}

# Als Funktion, weil das Skript sich beim Aktualisieren selbst ersetzt.
main "$@"
exit
