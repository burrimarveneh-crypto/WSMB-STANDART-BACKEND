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
