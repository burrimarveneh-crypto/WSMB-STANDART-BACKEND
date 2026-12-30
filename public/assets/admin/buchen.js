// Hilfen beim Buchen: Steuer passend zum Konto vorschlagen, Soll und Haben laufend zusammenzählen, Zeilen ergänzen.
// Ohne JavaScript geht alles genauso, gerechnet und geprüft wird immer auf dem Server.
const buchung = document.querySelector('[data-buchen]');

// „1.234,50“ in Cent, 0 bei allem, was kein Betrag ist.
function cent(text) {
    const wert = text.replace(/[€\s]/g, '');
    const teile = wert.match(/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/) ?? wert.match(/^(\d+)\.(\d{1,2})$/);
    return teile ? Number(teile[1].replaceAll('.', '')) * 100 + Number((teile[2] ?? '').padEnd(2, '0')) : 0;
}

// Bekannter Lieferant: Konto und Steuer vom letzten Mal. Was schon gewählt ist, bleibt.
function partnerVorschlagen(feld) {
    const eintrag = [...feld.list.options].find((wahl) => wahl.value === feld.value);
    const konto = buchung.elements.konto;
    if (!eintrag?.dataset.konto || !konto || konto.value) {
        return;
    }
    konto.value = eintrag.dataset.konto;
    steuerVorschlagen(konto);
    const steuer = [...(buchung.elements.steuer?.options ?? [])].find((wahl) => eintrag.dataset.steuer && wahl.dataset.kennung === eintrag.dataset.steuer && !wahl.dataset.bis);
    if (steuer) {
        steuer.selected = true;
    }
}

const euro = (wert) => (wert / 100).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';

function steuerVorschlagen(konto) {
    const steuer = (konto.closest('tr') ?? buchung).querySelector('[data-steuerwahl]');
    if (!steuer || !['konto', 'zeile'].includes(konto.name.split('[')[0])) {
        return;
    }
    const kennung = konto.selectedOptions[0]?.dataset.steuer;
    const tag = buchung.elements.datum.value;
    const passend = [...steuer.options].find((wahl) => kennung && wahl.dataset.kennung === kennung && wahl.dataset.ab <= tag && (!wahl.dataset.bis || wahl.dataset.bis >= tag));
    if (konto.closest('tr')) {
        // In der Fachansicht nur vorschlagen, nichts ersetzen, was schon gewählt ist.
        if (steuer.value === '0' && passend) {
            steuer.value = passend.value;
        }
    } else {
        // Der erste Eintrag überlässt die Wahl dem Server. Dort zählt auch, ob die Firma Umsatzsteuer berechnet.
        steuer.value = '-1';
        steuer.options[0].textContent = passend ? 'Wie beim Konto: ' + passend.textContent : 'Wie beim Konto vorgeschlagen';
    }
}

function zusammenzaehlen() {
    const summe = buchung.querySelector('[data-buchsumme]');
    if (!summe) {
        return;
    }
    const [soll, haben] = ['[data-soll]', '[data-haben]'].map((feld) => [...buchung.querySelectorAll(feld)].reduce((bisher, f) => bisher + cent(f.value), 0));
    const rest = Math.abs(soll - haben);
    summe.textContent = 'Soll ' + euro(soll) + ', Haben ' + euro(haben) + (rest ? '. Es fehlen ' + euro(rest) + ' im ' + (soll < haben ? 'Soll' : 'Haben') : soll ? '. Ausgeglichen' : '');
    summe.classList.toggle('offen', rest > 0);
}

if (buchung) {
    buchung.addEventListener('change', (ereignis) => {
        if (ereignis.target.matches('[data-konto]')) {
            steuerVorschlagen(ereignis.target);
        } else if (ereignis.target.name === 'partner') {
            partnerVorschlagen(ereignis.target);
        }
    });
    buchung.addEventListener('input', zusammenzaehlen);
    buchung.querySelector('[data-mehr]')?.addEventListener('click', (ereignis) => {
        ereignis.preventDefault();
        const zeilen = buchung.querySelector('[data-zeilen]');
        const neu = zeilen.lastElementChild.cloneNode(true);
        const nummer = zeilen.children.length;
        neu.classList.remove('falsch');
        neu.querySelector('.feldfehler')?.remove();
        neu.querySelectorAll('input, select').forEach((feld) => {
            feld.name = feld.name.replace(/\[\d+\]/, '[' + nummer + ']');
            feld.id = feld.id.replace(/\d+/, nummer);
            feld.value = feld.matches('[data-steuerwahl]') ? '0' : '';
        });
        zeilen.append(neu);
        neu.querySelector('select').focus();
    });
    zusammenzaehlen();
}
