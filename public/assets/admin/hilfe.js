// Hilfezentrum: Fragezeichen unten rechts, Fenster und Suche. Die Anleitungen kommen erst beim Öffnen vom Server.
const HILFE_FUELLWOERTER = new Set(('aber alle als am an auch auf aus bei beim bitte bin da das dass dem den der des die dies diese dieser doch du ein eine einem einen einer '
    + 'es etwas fuer geht gehen gibt hab habe haben hat hier ich ihn im in ist jetzt kann kannst koennen man mache machen mein meine meinem meinen meiner mich mir mit moechte '
    + 'muss nicht noch nur ob oder schon sein seine sich sie sind so soll um und uns von vom wann war warum was wenn wer werden wie wieso will wird wo zu zum zur').split(' '));

function hilfeWoerter(text) {
    const glatt = text.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
    // Endungen weg, damit „storniere“ auch „stornieren“ findet.
    return [...new Set((glatt.match(/[a-z0-9]+/g) ?? []).filter((wort) => wort.length > 1 && !HILFE_FUELLWOERTER.has(wort))
        .map((wort) => wort.replace(/^(.{4,}?)(ungen|ung|en|er|es|em|st|e|n|t|s)$/, '$1')))];
}

// Anzahl der Tippfehler zwischen zwei Wörtern.
function hilfeAbstand(a, b) {
    let zeile = [...Array(b.length + 1).keys()];
    for (let i = 1; i <= a.length; i++) {
        const neu = [i];
        for (let j = 1; j <= b.length; j++) {
            neu[j] = Math.min(zeile[j] + 1, neu[j - 1] + 1, zeile[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
        }
        zeile = neu;
    }
    return zeile[b.length];
}

// Wie gut ein gesuchtes Wort zu einem Wort der Anleitung passt, von 0 bis 1.
function hilfeAehnlich(gesucht, wort) {
    if (gesucht === wort) {
        return 1;
    }
    if (gesucht.length >= 3 && wort.startsWith(gesucht)) {
        return .8;
    }
    if ((gesucht.length >= 4 && wort.includes(gesucht)) || (wort.length >= 5 && gesucht.includes(wort))) {
        return .6;
    }
    const erlaubt = gesucht.length >= 8 ? 2 : gesucht.length >= 5 ? 1 : 0;
    return erlaubt && Math.abs(gesucht.length - wort.length) <= erlaubt && hilfeAbstand(gesucht, wort) <= erlaubt ? .5 : 0;
}

function hilfeSuchen(themen, frage) {
    const punkte = themen.map(() => 0);
    hilfeWoerter(frage).forEach((gesucht) => {
        const treffer = themen.map((thema) => Math.max(0, ...thema.felder.flatMap(([gewicht, woerter]) => woerter.map((wort) => gewicht * hilfeAehnlich(gesucht, wort)))));
        // Seltene Wörter sagen mehr aus als häufige.
        const wert = Math.log(1 + themen.length / (1 + treffer.filter((zahl) => zahl > 0).length));
        treffer.forEach((zahl, i) => { punkte[i] += zahl * wert; });
    });
    const bester = Math.max(0, ...punkte);
    return themen.map((thema, i) => [punkte[i], thema.element]).filter(([zahl]) => zahl > 0 && zahl >= bester * .45)
        .sort((a, b) => b[0] - a[0]).slice(0, 7).map(([, element]) => element);
}

function hilfeEinrichten(bereich) {
    const suche = bereich.querySelector('[data-hilfesuche]');
    const feld = suche.querySelector('input');
    const ergebnis = bereich.querySelector('[data-hilfetreffer]');
    const uebersicht = bereich.querySelector('[data-hilfethemen]');
    const themen = [...uebersicht.querySelectorAll('[data-thema]')].map((element) => ({
        element,
        felder: [[3, element.querySelector('summary').textContent], [2.5, element.dataset.worte], [1, [...element.querySelectorAll('li, p')].map((teil) => teil.textContent).join(' ')]]
            .map(([gewicht, text]) => [gewicht, hilfeWoerter(text)]),
    }));
    suche.hidden = false;
    feld.addEventListener('input', () => {
        const sucht = hilfeWoerter(feld.value).length > 0;
        ergebnis.hidden = !sucht;
        uebersicht.hidden = sucht;
        ergebnis.replaceChildren();
        if (!sucht) {
            return;
        }
        const treffer = hilfeSuchen(themen, feld.value).map((element) => element.cloneNode(true));
        if (treffer.length) {
            treffer.forEach((element, i) => { element.open = i === 0; });
            ergebnis.append(...treffer);
        } else {
            const text = document.createElement('p');
            text.textContent = 'Dazu gibt es keine Anleitung. Versuche es mit einem anderen Wort oder leere das Feld, um alle Themen zu sehen.';
            ergebnis.append(text);
        }
    });
}

const hilfeknopf = document.querySelector('.hilfeknopf');
const hilfeseite = document.querySelector('[data-hilfe]');

if (hilfeseite) {
    hilfeEinrichten(hilfeseite);
}

if (hilfeknopf) {
    const breit = window.matchMedia('(min-width: 60rem)');
    let fenster = null;

    // Beim Wechsel der Seite bleibt die Hilfe am Computer offen, damit man die Schritte weiter mitlesen kann.
    const merken = (thema) => {
        try {
            thema !== null && breit.matches ? sessionStorage.setItem('hilfe', thema) : sessionStorage.removeItem('hilfe');
        } catch {
            // Speicher gesperrt: Dann geht die Hilfe beim Seitenwechsel zu.
        }
    };
    const gemerkt = () => {
        try {
            return sessionStorage.getItem('hilfe');
        } catch {
            return null;
        }
    };

    const schliessen = () => {
        fenster.hidden = true;
        hilfeknopf.setAttribute('aria-expanded', 'false');
        merken(null);
        hilfeknopf.focus();
    };

    const laden = async () => {
        const antwort = await fetch(hilfeknopf.href + '&fenster=1', { credentials: 'same-origin' });
        // Umgeleitet heißt: Die Anmeldung ist abgelaufen.
        if (!antwort.ok || antwort.redirected) {
            throw new Error('Hilfe nicht geladen');
        }
        const neu = document.createElement('section');
        neu.className = 'hilfefenster';
        neu.id = 'hilfefenster';
        neu.setAttribute('role', 'dialog');
        neu.setAttribute('aria-labelledby', 'hilfetitel');
        neu.innerHTML = '<div class="hilfekopf"><h2 id="hilfetitel" tabindex="-1">Hilfe</h2><button class="rundknopf" type="button" aria-label="Hilfe schließen" title="Hilfe schließen">'
            + '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>'
            + '</button></div><div class="hilfeinhalt">' + await antwort.text() + '</div>';
        neu.querySelector('.hilfekopf button').addEventListener('click', schliessen);
        neu.addEventListener('keydown', (ereignis) => {
            if (ereignis.key === 'Escape') {
                schliessen();
            }
        });
        // „toggle“ steigt nicht auf, deshalb schon beim Weg nach unten abfangen.
        neu.addEventListener('toggle', (ereignis) => {
            if (ereignis.target.matches('[data-thema]') && ereignis.target.open && !neu.hidden) {
                merken(ereignis.target.dataset.thema);
            }
        }, true);
        hilfeEinrichten(neu);
        hilfeknopf.after(neu);
        return neu;
    };

    const oeffnen = async (thema, fokus) => {
        fenster ??= await laden();
        fenster.hidden = false;
        hilfeknopf.setAttribute('aria-expanded', 'true');
        merken(thema);
        const element = thema ? fenster.querySelector('[data-hilfethemen] [data-thema="' + CSS.escape(thema) + '"]') : null;
        if (element) {
            element.open = true;
            element.closest('.hilfegruppe')?.setAttribute('open', '');
            fenster.querySelector('.hilfeinhalt').scrollTop = element.offsetTop - 8;
        }
        if (fokus) {
            // Am Handy nicht ins Suchfeld, sonst verdeckt die Tastatur sofort alles.
            fenster.querySelector(breit.matches ? '#hilfe-frage' : '#hilfetitel').focus();
        }
    };

    hilfeknopf.setAttribute('role', 'button');
    hilfeknopf.setAttribute('aria-expanded', 'false');
    let laedt = false;
    hilfeknopf.addEventListener('click', async (ereignis) => {
        if (ereignis.ctrlKey || ereignis.metaKey || ereignis.shiftKey) {
            return;
        }
        ereignis.preventDefault();
        if (fenster && !fenster.hidden) {
            schliessen();
        } else if (!laedt) {
            laedt = true;
            await oeffnen('', true).catch(() => { window.location.href = hilfeknopf.href; });
            laedt = false;
        }
    });
    hilfeknopf.addEventListener('keydown', (ereignis) => {
        if (ereignis.key === ' ') {
            ereignis.preventDefault();
            hilfeknopf.click();
        }
    });

    if (gemerkt() !== null) {
        if (breit.matches) {
            oeffnen(gemerkt(), false).catch(() => merken(null));
        } else {
            merken(null);
        }
    }
}
