<?php
declare(strict_types=1);

/** Linien der Symbole im Backend, gezeichnet auf 24 × 24. */
const SYMBOLE = [
    'uebersicht' => '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>',
    'startseite' => '<path d="M4 11l8-7 8 7M6 9.5V20h12V9.5M10 20v-6h4v6"/>',
    'anfragen' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>',
    'kunden' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.6 2.8-6 6.5-6s6.5 2.4 6.5 6M15.5 4.8a3.5 3.5 0 0 1 0 6.4M17.5 14.4c2.4.7 4 2.8 4 5.6"/>',
    'vertraege' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M8.5 12h7M8 17c1.5-2.5 2.5-2.5 3 0 .6-1.6 1.4-1.6 2 0h3"/>',
    'zahlung' => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M6.5 15h4"/>',
    'buchhaltung' => '<path d="M12 6.5C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 2 1.5-1.5 4-2 8-2v-13c-4 0-6.5.5-8 2zM12 6.5v13"/>',
    'termine' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M8.5 3v4M15.5 3v4M9 15l2 2 4-4"/>',
    'seiten' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/>',
    'inhalte' => '<path d="M4 5h16M4 5v14h16V5M8 9h5v4H8zM16 9h1M16 13h1M8 16h9"/>',
    'ansehen' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.5"/>',
    'firmendaten' => '<path d="M5 21V5a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v16M16 10h2a2 2 0 0 1 2 2v9M3 21h18M9 7.5h3M9 11.5h3M9 15.5h3"/>',
    'rechtliches' => '<path d="M12 4v16M8 20h8M5 7h14M5 7l-2.5 6h5zM19 7l-2.5 6h5z"/>',
    'dienste' => '<circle cx="12" cy="12" r="8.5"/><path d="M9 9.5h.01M14.5 8.5h.01M15.5 14h.01M10.5 15h.01"/>',
    'medien' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="M4 18l5.5-5 3.5 3 3-2.5 4.5 4"/>',
    'design' => '<path d="M14.5 5.5l4 4L9 19l-5 1 1-5zM12.5 7.5l4 4"/>',
    'analysen' => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
    'weiterleitung' => '<path d="M5 19v-6a4 4 0 0 1 4-4h10M15 5l4 4-4 4"/>',
    'download' => '<path d="M12 4v11M7.5 11l4.5 4.5 4.5-4.5M5 20h14"/>',
    'hilfe' => '<path d="M8.5 9a3.5 3.5 0 1 1 5.2 3.1c-1.1.6-1.7 1.3-1.7 2.6M12 18.5h.01"/>',
    'suche' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/>',
    'einstellungen' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
    'konto' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.5-6.5 8-6.5s8 2.5 8 6.5"/>',
    'extern' => '<path d="M14 4h6v6M20 4l-9 9M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/>',
    'zurueck' => '<path d="M20 12H5M11 6l-6 6 6 6"/>',
    'weiter' => '<path d="M9 6l6 6-6 6"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'hoch' => '<path d="M6 15l6-6 6 6"/>',
    'runter' => '<path d="M6 9l6 6 6-6"/>',
    'loeschen' => '<path d="M4 7h16M9 7V4h6v3M6.5 7l1 13h9l1-13M10 11v5M14 11v5"/>',
    'original' => '<path d="M4 5v5h5M4.5 10a8 8 0 1 1-.5 4"/>',
];

function symbol(string $name): string
{
    return '<svg class="symbol" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . SYMBOLE[$name] . '</svg>';
}
