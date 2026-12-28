// Fenster zum Auswählen und Hochladen von Bildern. Felder mit data-sofort werden gleich gespeichert.

let bildfeld = null;
let fenster = null;

function bildfensterBauen() {
    fenster = document.createElement('dialog');
    fenster.className = 'bildfenster';
    fenster.setAttribute('aria-label', 'Bild auswählen');
    fenster.innerHTML = '<div class="fensterkopf"><h2>Bild auswählen</h2>'
        + '<button type="button" class="knopf zweitrangig" data-schliessen>Schließen</button></div><div data-inhalt></div>';
    document.body.append(fenster);

    fenster.addEventListener('click', (ereignis) => {
        const wahl = ereignis.target.closest('[data-bild]');
        if (wahl) {
            const bild = wahl.querySelector('img').cloneNode();
            bild.loading = 'eager';
            bildSetzen(wahl.dataset.bild, bild);
        }
        if (wahl || ereignis.target === fenster || ereignis.target.closest('[data-schliessen]')) {
            fenster.close();
        }
    });
    fenster.addEventListener('change', (ereignis) => {
        if (ereignis.target.matches('[type=file]')) {
            bilderLaden({ method: 'POST', body: new FormData(ereignis.target.form) });
        }
    });
    fenster.addEventListener('submit', (ereignis) => ereignis.preventDefault());
}

async function bilderLaden(optionen) {
    const inhalt = fenster.querySelector('[data-inhalt]');
    inhalt.textContent = optionen ? 'Bilder werden hochgeladen …' : 'Bilder werden geladen …';
    try {
        const antwort = await fetch('/admin/bildauswahl.php', optionen);
        if (antwort.status === 413) {
            inhalt.textContent = 'Die Dateien sind zusammen zu groß. Bitte lade weniger Bilder auf einmal hoch.';
            return;
        }
        if (!antwort.ok || antwort.redirected) {
            throw new Error('Status ' + antwort.status);
        }
        inhalt.innerHTML = await antwort.text();
    } catch {
        inhalt.textContent = 'Das hat nicht geklappt. Bist du noch angemeldet? Melde dich in einem neuen Tab an und versuche es noch einmal.';
    }
}

function bildSetzen(nummer, bild) {
    bildfeld.querySelector('[data-bildwert]').value = nummer;
    if ('sofort' in bildfeld.dataset) {
        bildfeld.requestSubmit();
        return;
    }
    bildfeld.querySelector('[data-bildplatz]').replaceChildren(...(bild ? [bild] : []));
    bildfeld.querySelector('[data-bild-entfernen]').hidden = nummer === '';
    bildfeld.dispatchEvent(new Event('input', { bubbles: true }));
}

document.addEventListener('click', (ereignis) => {
    const knopf = ereignis.target.closest('[data-bild-waehlen], [data-bild-entfernen]');
    if (!knopf) {
        return;
    }
    bildfeld = knopf.closest('[data-bildfeld]');
    if (knopf.matches('[data-bild-entfernen]')) {
        bildSetzen('', null);
        bildfeld.querySelector('[data-bild-waehlen]').focus();
        return;
    }
    if (!fenster) {
        bildfensterBauen();
    }
    fenster.showModal();
    bilderLaden();
});
