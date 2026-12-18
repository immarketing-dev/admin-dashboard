<?php
/**
 * HTML aus empfangenen Mails für die Anzeige entschärfen.
 *
 * html_bereinigen() (Wiki) ist hier zu streng: es wirft style weg, und
 * eine Mail mit Tabellenlayout - jede Rechnung, jeder Newsletter - wäre
 * danach unlesbar. Die Mail läuft außerdem in einem iframe mit sandbox
 * OHNE allow-scripts und OHNE allow-same-origin: selbst ein übersehenes
 * Skript liefe nicht, und wenn doch, nicht im Ursprung des Panels.
 * Diese Funktion ist die zweite Wand, nicht die einzige.
 *
 * Was fällt:
 *  - Elemente, die Code oder fremde Dokumente laden: script, iframe,
 *    frame, object, embed, applet, form, input, button, textarea,
 *    select, link, meta, base, svg, math, template, noscript.
 *  - Jedes on*-Attribut, srcdoc, formaction, und Adressen mit anderem
 *    Schema als http(s), mailto, tel, cid, data:image.
 *  - Externe Ressourcen (img src, background, CSS url()) - sie würden
 *    beim Öffnen nach Hause telefonieren (Zählpixel). Die CSP des Panels
 *    blockiert sie ohnehin; hier werden sie gezählt, damit die Seite
 *    sagen kann, dass etwas fehlt.
 *
 * Links öffnen immer in einem neuen Tab, ohne Referrer.
 */

const MAIL_HTML_VERBOTEN = [
    'script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form',
    'input', 'button', 'textarea', 'select', 'option', 'link', 'meta', 'base',
    'svg', 'math', 'template', 'noscript', 'audio', 'video', 'source', 'track',
    'portal', 'dialog',
];

/**
 * @param array<string,string> $cid  Content-ID (ohne <>) => data:-URL
 * @return array{html:string, extern:int}
 */
function mail_html_bereinigen(string $html, array $cid = []): array
{
    if (!class_exists('DOMDocument')) {
        return ['html' => '<pre>' . htmlspecialchars($html, ENT_QUOTES, 'UTF-8') . '</pre>', 'extern' => 0];
    }
    $extern = 0;
    $doc = new DOMDocument();
    $alt = libxml_use_internal_errors(true);
    // Der XML-Prolog zwingt DOMDocument auf UTF-8; ohne ihn liest es
    // ISO-8859-1 und macht aus jedem Umlaut zwei Zeichen.
    $doc->loadHTML('<?xml encoding="UTF-8"?><!DOCTYPE html><html><body>' . $html . '</body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);

    $xp = new DOMXPath($doc);

    foreach (MAIL_HTML_VERBOTEN as $tag) {
        foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $el) {
            $el->parentNode && $el->parentNode->removeChild($el);
        }
    }
    // Kommentare können bedingte IE-Blöcke tragen.
    foreach (iterator_to_array($xp->query('//comment()')) as $k) {
        $k->parentNode->removeChild($k);
    }

    foreach (iterator_to_array($xp->query('//*')) as $el) {
        /** @var DOMElement $el */
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            $wert = $attr->value;
            if (strpos($name, 'on') === 0 || in_array($name, ['srcdoc', 'formaction', 'action', 'xmlns', 'srcset', 'ping'], true)) {
                $el->removeAttribute($attr->name);
                continue;
            }
            if (in_array($name, ['href', 'src', 'background', 'poster', 'lowsrc', 'dynsrc', 'xlink:href'], true)) {
                $neu = mail_html_adresse($wert, $name !== 'href', $cid, $extern);
                if ($neu === null) {
                    $el->removeAttribute($attr->name);
                } elseif ($neu !== $wert) {
                    $el->setAttribute($attr->name, $neu);
                }
                continue;
            }
            if ($name === 'style') {
                $el->setAttribute('style', mail_css_bereinigen($wert, $cid, $extern));
            }
        }
        if (strtolower($el->tagName) === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('target', '_blank');
            $el->setAttribute('rel', 'noopener noreferrer');
        }
        if (strtolower($el->tagName) === 'style') {
            $el->textContent = mail_css_bereinigen($el->textContent, $cid, $extern);
        }
    }

    $body = $doc->getElementsByTagName('body')->item(0);
    $aus = '';
    if ($body) {
        foreach ($body->childNodes as $kind) {
            $aus .= $doc->saveHTML($kind);
        }
    }
    return ['html' => $aus, 'extern' => $extern];
}

/**
 * Eine Adresse prüfen. Ressourcen ($ressource=true) dürfen nur cid: oder
 * data:image sein; Links http(s), mailto, tel oder Anker.
 * null = Attribut entfernen.
 */
function mail_html_adresse(string $url, bool $ressource, array $cid, int &$extern): ?string
{
    $u = trim(preg_replace('/[\x00-\x20]+/', '', $url) ?? '');
    $klein = strtolower($u);
    if ($ressource) {
        if (strpos($klein, 'cid:') === 0) {
            $id = trim(substr($u, 4), '<>');
            return $cid[$id] ?? null;
        }
        if (preg_match('#^data:image/(png|jpe?g|gif|webp|bmp);base64,#i', $u)) {
            return $u;
        }
        if (preg_match('#^(https?:)?//#i', $u)) {
            $extern++;
        }
        return null;
    }
    if ($u === '' || $u[0] === '#') {
        return $u;
    }
    if (preg_match('#^(https?:|mailto:|tel:)#i', $u)) {
        return $u;
    }
    return null;
}

/** CSS ohne url() nach außen, expression(), @import, behavior, -moz-binding. */
function mail_css_bereinigen(string $css, array $cid, int &$extern): string
{
    // CSS-Escapes (\75 rl(...), @\69mport) umgingen die Muster unten.
    // Eine Mail braucht sie nicht; der Stil fällt dann weg.
    if (strpos($css, '\\') !== false) {
        return '';
    }
    $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? '';
    $css = preg_replace('/@import[^;]*;?/i', '', $css) ?? '';
    $css = preg_replace('/(expression\s*\(|behavior\s*:|-moz-binding\s*:|javascript\s*:)/i', 'x-blocked(', $css) ?? '';
    return preg_replace_callback('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', function ($m) use ($cid, &$extern) {
        $neu = mail_html_adresse($m[2], true, $cid, $extern);
        return $neu === null ? 'none' : 'url("' . str_replace('"', '%22', $neu) . '")';
    }, $css) ?? '';
}

/** Text-Mail als HTML: maskiert, Zeilenumbrüche, Links klickbar. */
function mail_text_als_html(string $text): string
{
    $h = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $h = preg_replace('#\bhttps?://[^\s<>"\']+#i', '<a href="$0" target="_blank" rel="noopener noreferrer">$0</a>', $h) ?? $h;
    return '<div style="white-space:pre-wrap;font-family:inherit">' . $h . '</div>';
}
