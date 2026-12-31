# Enthält das veröffentlichte Paket alles? Git lässt still aus, was in .gitignore steht.
ok(){ if [ "$2" = "$3" ]; then echo "OK   $1"; else echo "FEHL $1: erwartet '$3', war '$2'"; fi; }
ok "keine Datei des Kerns wird von Git ausgelassen" "$(git ls-files --others --ignored --exclude-standard -- public werkzeuge tests | tr '\n' ' ')" ""
echo fertig
