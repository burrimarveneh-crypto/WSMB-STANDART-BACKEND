// Prüft beim Öffnen von „Websites“ alles, was länger nicht geprüft wurde, höchstens vier zur selben Zeit. Ohne JavaScript geht es über den Knopf.
(() => {
    const formular = document.getElementById('websites-pruefen');
    const knopf = formular.querySelector('button');

    async function pruefen(auswahl) {
        const zeilen = [...document.querySelectorAll('#websites ' + auswahl)];
        if (!zeilen.length || knopf.disabled) {
            return;
        }
        const beschriftung = knopf.textContent;
        knopf.disabled = true;
        knopf.textContent = 'Wird geprüft …';
        const offen = zeilen.map((zeile) => zeile.dataset.website);
        const reihe = async () => {
            while (offen.length) {
                const daten = new FormData(formular);
                daten.set('aktion', 'pruefen');
                daten.set('id', offen.shift());
                await fetch(formular.action, { method: 'POST', body: daten }).catch(() => {});
            }
        };
        await Promise.all([reihe(), reihe(), reihe(), reihe()]);
        try {
            const antwort = await fetch(formular.action);
            const neu = new DOMParser().parseFromString(await antwort.text(), 'text/html').getElementById('websites');
            if (neu) {
                document.getElementById('websites').replaceWith(neu);
            }
        } catch {
            // Ohne Verbindung bleibt der alte Stand stehen.
        }
        knopf.disabled = false;
        knopf.textContent = beschriftung;
    }

    formular.addEventListener('submit', (ereignis) => {
        ereignis.preventDefault();
        pruefen('[data-website]');
    });
    pruefen('[data-alt]');
})();
