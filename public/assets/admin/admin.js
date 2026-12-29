// Aufklappmenü schließen: Klick daneben oder Escape. Ohne JavaScript geht es über das Symbol.
const menue = document.querySelector('.kontomenue');

if (menue) {
    document.addEventListener('click', (ereignis) => {
        if (!menue.contains(ereignis.target)) {
            menue.open = false;
        }
    });
    document.addEventListener('keydown', (ereignis) => {
        if (ereignis.key === 'Escape' && menue.open) {
            menue.open = false;
            menue.querySelector('summary').focus();
        }
    });
}

// Werte im Besucherdiagramm beim Überfahren oder Antippen anzeigen.
document.querySelectorAll('[data-diagramm]').forEach((diagramm) => {
    const ablesen = diagramm.querySelector('[data-ablesen]');
    const anfang = ablesen.textContent;
    diagramm.addEventListener('pointerover', (ereignis) => {
        ablesen.textContent = ereignis.target.closest('[data-text]')?.dataset.text ?? anfang;
    });
    diagramm.addEventListener('pointerleave', () => { ablesen.textContent = anfang; });
});

// Knöpfe zum Formatieren über Textfeldern. Ohne JavaScript tippt man die Zeichen selbst, wie es darunter steht.
function formatieren(feld, art) {
    const [von, bis] = [feld.selectionStart, feld.selectionEnd];
    const auswahl = feld.value.slice(von, bis);
    let [anfang, ende, neu] = [von, bis, ''];
    if (art === 'fett') {
        neu = '**' + (auswahl.trim() || 'Text') + '**';
    } else if (art === 'link') {
        const ziel = window.prompt('Adresse des Links, zum Beispiel https://example.com oder /kontakt');
        if (!ziel) {
            return;
        }
        neu = '[' + (auswahl.trim() || 'Text') + '](' + ziel.trim().replace(/\s/g, '%20').replace(/\(/g, '%28').replace(/\)/g, '%29') + ')';
    } else {
        // Überschrift und Liste gelten immer für ganze Zeilen.
        anfang = feld.value.lastIndexOf('\n', von - 1) + 1;
        const zeilenende = feld.value.indexOf('\n', bis);
        ende = zeilenende < 0 ? feld.value.length : zeilenende;
        const zeichen = art === 'liste' ? '- ' : '## ';
        neu = feld.value.slice(anfang, ende).split('\n').map((zeile) => (zeile.trim() || art !== 'liste' ? zeichen + zeile.replace(/^(##|-)\s+/, '') : zeile)).join('\n') || zeichen;
    }
    feld.focus();
    feld.setSelectionRange(anfang, ende);
    // So bleibt „Rückgängig“ im Browser möglich.
    if (!document.execCommand('insertText', false, neu)) {
        feld.setRangeText(neu, anfang, ende, 'end');
        feld.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

document.querySelectorAll('textarea[data-formatieren]').forEach((feld) => {
    const leiste = document.createElement('div');
    leiste.className = 'formatleiste';
    leiste.setAttribute('role', 'group');
    leiste.setAttribute('aria-label', 'Text formatieren');
    [['ueberschrift', 'Zwischenüberschrift'], ['fett', 'Fett'], ['liste', 'Liste'], ['link', 'Link']].forEach(([art, name]) => {
        const knopf = document.createElement('button');
        knopf.type = 'button';
        knopf.className = 'knopf klein zweitrangig';
        knopf.textContent = name;
        knopf.addEventListener('click', () => formatieren(feld, art));
        leiste.append(knopf);
    });
    feld.before(leiste);
});
