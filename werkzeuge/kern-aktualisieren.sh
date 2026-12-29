#!/usr/bin/env bash
# Holt den Kern von WSMB-Digital in ein Kundenprojekt auf dem PC, zum Beispiel für die Vorschau beim Bauen des Designs.
# Aufruf im Projektordner: bash werkzeuge/kern-aktualisieren.sh [VERSION]
# Ohne VERSION (z. B. v0.2.0) die neueste. Design, PROJEKT.md und Daten bleiben unberührt. Die Website wird davon nicht verändert:
# Dort spielt man Updates im Backend unter „Updates“ ein.
set -euo pipefail

main() {
    local vorlage="${WSMB_VORLAGE:-https://github.com/burrimarveneh-crypto/WSMB-STANDART-BACKEND.git}"
    local version="${1:-}" pfad liste
    cd "$(git rev-parse --show-toplevel)"
    if git ls-files --error-unmatch public/app/bootstrap.php > /dev/null 2>&1; then
        echo "In diesem Repository gehört der Kern selbst dazu. Hier wird nichts ersetzt." >&2
        exit 1
    fi
    if [ -z "$version" ]; then
        version=$(git ls-remote --tags --refs "$vorlage" 'v*' | sed 's#.*refs/tags/##' | { grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true; } | sort -V | tail -n 1)
    fi
    if ! [[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
        echo "Das ist keine Version: „$version“. Richtig ist zum Beispiel v0.2.0." >&2
        exit 1
    fi
    zwischen=$(mktemp -d)
    trap 'rm -rf -- "$zwischen"' EXIT
    git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$version" "$vorlage" "$zwischen/kern"
    liste="$zwischen/kern/public/app/kernpfade.txt"
    if ! grep -qF "const VERSION = '${version#v}';" "$zwischen/kern/public/app/bootstrap.php" || [ ! -s "$liste" ]; then
        echo "$version ist unvollständig. Es wurde nichts geändert." >&2
        exit 1
    fi
    # Erst prüfen, ob alles da ist, dann ersetzen. So verschwinden auch Dateien, die es nicht mehr gibt.
    while IFS= read -r pfad; do
        if [ ! -e "$zwischen/kern/$pfad" ] || [[ "$pfad" == *..* || "$pfad" == /* || "$pfad" == public/design* ]]; then
            echo "$version ist unvollständig: $pfad. Es wurde nichts geändert." >&2
            exit 1
        fi
    done < <(tr -d '\r' < "$liste" | grep .)
    while IFS= read -r pfad; do
        mkdir -p "$(dirname "$pfad")"
        rm -rf -- "./$pfad"
        cp -R "$zwischen/kern/$pfad" "$pfad"
    done < <(tr -d '\r' < "$liste" | grep .)
    echo "Kern $version liegt bereit."
}

# Als Funktion, weil das Skript sich beim Aktualisieren selbst ersetzt.
main "$@"
exit
