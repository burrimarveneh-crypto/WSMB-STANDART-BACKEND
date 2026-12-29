<?php
/*
 * Schlichte Seite für Störungen und den Wartungsmodus. Sie braucht weder Datenbank noch Design.
 * Auch altes PHP muss diese Datei lesen können, deshalb ohne Typen.
 */

/** $titel und $text sind reiner Text, $mehr und $kopf fertiges HTML. */
function meldungsseite_html($titel, $text, $mehr = '', $kopf = '')
{
    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . htmlspecialchars($titel, ENT_QUOTES, 'UTF-8') . '</title><style>'
        . ':root{color-scheme:light dark;--grund:#f4f6fa;--flaeche:#fff;--text:#151c2c;--linie:#d2d9e6;--aktion:#0b57d0}'
        . '@media (prefers-color-scheme:dark){:root{--grund:#0f1522;--flaeche:#182030;--text:#e8ecf5;--linie:#303b52;--aktion:#8ab4ff}}'
        . '*{box-sizing:border-box}body{display:grid;place-items:center;min-height:100vh;margin:0;padding:1.25rem;background:var(--grund);color:var(--text);font:1.0625rem/1.6 system-ui,sans-serif}'
        . 'main{width:100%;max-width:40rem;padding:2.5rem 2rem;border:1px solid var(--linie);border-radius:14px;background:var(--flaeche);overflow-wrap:anywhere}'
        . 'h1{margin:0 0 .75rem;font-size:1.75rem;line-height:1.25}h2{margin:1.5rem 0 .35rem;font-size:1.125rem}p{margin:0 0 1rem}main>:last-child{margin-bottom:0}'
        . 'a{color:var(--aktion)}.marke{font-weight:700}.marke img{display:block;width:auto;max-width:100%;height:auto;max-height:4.5rem}'
        . '.links{display:flex;flex-wrap:wrap;gap:.25rem 1.5rem;padding-top:1rem;border-top:1px solid var(--linie);font-size:.9375rem}'
        . '</style></head><body><main>' . $kopf . '<h1>' . htmlspecialchars($titel, ENT_QUOTES, 'UTF-8') . '</h1>'
        . ($text === '' ? '' : '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</p>') . $mehr . '</main></body></html>';
}

/** Kopfzeilen für so eine Seite. Ersetzt, was vorher schon gesetzt war. */
function meldungsseite_kopf($status)
{
    foreach (array('Content-Length', 'Content-Disposition', 'Location') as $name) {
        header_remove($name);
    }
    // Bei einem Abbruch hat PHP den Status schon selbst gesetzt.
    if (http_response_code() !== $status) {
        http_response_code($status);
    }
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
}
