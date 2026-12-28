// Schützt Eingaben: Warnung beim Verlassen der Seite. Läuft die Anmeldung vor dem Speichern ab, lassen sich
// die Eingaben danach wieder einsetzen. Sie liegen nur in diesem Browser-Tab, Passwörter und Bilder nie.

const ENTWURF = 'wsmb-entwurf';
const benutzerNummer = document.body.dataset.benutzer;
let geaendert = false;

function entwurfLesen() {
    try {
        return JSON.parse(sessionStorage.getItem(ENTWURF));
    } catch {
        return null;
    }
}

function entwurfSchreiben(entwurf) {
    try {
        if (entwurf) {
            sessionStorage.setItem(ENTWURF, JSON.stringify(entwurf));
        } else {
            sessionStorage.removeItem(ENTWURF);
        }
    } catch {
        // Ohne Speicher im Browser fehlt nur dieser zusätzliche Schutz.
    }
}

function seiteFormulare() {
    return [...document.querySelectorAll('main form[method=post]:not([data-sofort])')];
}

function entwurfFelder(formular) {
    return [...formular.elements].filter((feld) => feld.name && !feld.hidden && !feld.readOnly
        && !['hidden', 'password', 'file', 'submit', 'button', 'fieldset'].includes(feld.type));
}

const ankreuzbar = (feld) => ['checkbox', 'radio'].includes(feld.type);

function entwurfMeldung(text, ...elemente) {
    const kasten = document.createElement('div');
    kasten.className = 'tipp';
    kasten.setAttribute('role', 'status');
    const absatz = document.createElement('p');
    absatz.textContent = text;
    kasten.append(absatz, ...elemente);
    document.querySelector('.seitenkopf').after(kasten);
    return kasten;
}

function entwurfKnopf(text, zweitrangig, arbeit) {
    const knopf = document.createElement('button');
    knopf.type = 'button';
    knopf.className = 'knopf klein' + (zweitrangig ? ' zweitrangig' : '');
    knopf.textContent = text;
    knopf.addEventListener('click', arbeit);
    return knopf;
}

function entwurfEinsetzen(entwurf) {
    const formular = seiteFormulare()[entwurf.formular];
    if (!formular) {
        return;
    }
    const felder = entwurfFelder(formular);
    entwurf.felder.forEach(([name, wert, an]) => {
        const feld = felder.find((f) => f.name === name && (!ankreuzbar(f) || f.value === wert));
        if (feld && ankreuzbar(feld)) {
            feld.checked = an;
        } else if (feld) {
            feld.value = wert;
        }
    });
    geaendert = true;
    formular.scrollIntoView({ block: 'start' });
}

document.addEventListener('input', (ereignis) => {
    const formular = ereignis.target.closest('form');
    if (seiteFormulare().includes(formular) && (ereignis.target === formular || ereignis.target.matches('[data-bildfeld]')
        || entwurfFelder(formular).includes(ereignis.target))) {
        geaendert = true;
    }
});

document.addEventListener('submit', (ereignis) => {
    if (ereignis.target.getAttribute('action') === '/admin/abmelden.php') {
        entwurfSchreiben(null);
        return;
    }
    const nummer = seiteFormulare().indexOf(ereignis.target);
    if (benutzerNummer && nummer >= 0 && geaendert) {
        entwurfSchreiben({
            benutzer: benutzerNummer,
            seite: location.pathname + location.search,
            formular: nummer,
            offen: false,
            felder: entwurfFelder(ereignis.target).map((feld) => [feld.name, feld.value, feld.checked ?? false]),
        });
    }
    geaendert = false;
});

window.addEventListener('beforeunload', (ereignis) => {
    if (geaendert && benutzerNummer) {
        ereignis.preventDefault();
    }
});

const entwurf = entwurfLesen();
if (entwurf && !benutzerNummer) {
    // Statt der gespeicherten Seite kam die Anmeldung oder „Formular abgelaufen“.
    entwurfSchreiben({ ...entwurf, offen: true });
    entwurfMeldung('Deine Eingaben wurden nicht gespeichert, sind in diesem Browser-Tab aber noch da. Nach der Anmeldung kannst du sie wieder einsetzen.');
} else if (entwurf && (!entwurf.offen || entwurf.benutzer !== benutzerNummer)) {
    entwurfSchreiben(null);
} else if (entwurf) {
    const verwerfen = entwurfKnopf('Verwerfen', true, () => {
        entwurfSchreiben(null);
        kasten.remove();
    });
    const hier = entwurf.seite === location.pathname + location.search;
    const weiter = entwurfKnopf(hier ? 'Wieder einsetzen' : 'Zur Seite', false, () => {
        if (hier) {
            entwurfSchreiben(null);
            entwurfEinsetzen(entwurf);
            kasten.querySelector('p').textContent = 'Deine Eingaben sind wieder da. Bitte prüfen und speichern.';
            weiter.remove();
            verwerfen.remove();
        } else {
            location.href = entwurf.seite;
        }
    });
    const kasten = entwurfMeldung('Deine letzten Eingaben wurden nicht gespeichert, weil die Anmeldung abgelaufen war.', weiter, verwerfen);
}
