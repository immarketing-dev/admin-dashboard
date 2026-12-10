<?php
/**
 * HTML aus dem Editor auf eine sichere Teilmenge beschneiden.
 *
 * Anlass: Wiki-Artikel wurden roh gespeichert und per innerHTML
 * ausgegeben - in der Verwaltung und, bei freigegebenen Artikeln, im
 * Kundenportal. Wer Artikel schreiben darf (Rolle staff), konnte damit
 * Skript in der Sitzung der Verwaltung ausfuehren.
 *
 * Erlaubt ist, was CKEditor erzeugt: Absaetze, Ueberschriften, Listen,
 * Tabellen, Code-Bloecke, Links und Bilder. Alles andere faellt weg -
 * Ereignis-Attribute, style, script/iframe/object/svg/form, und
 * Adressen mit einem anderen Schema als http(s)/mailto/tel bzw.
 * relativ.
 *
 * Ohne die Erweiterung dom wird der Text vollstaendig maskiert: lieber
 * sichtbares HTML als ausgefuehrtes.
 */

const HTML_ERLAUBTE_TAGS = [
    'p', 'br', 'hr', 'div', 'span',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
    'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'mark', 'small',
    'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'kbd',
    'a', 'img', 'figure', 'figcaption',
    'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'colgroup', 'col',
];

/** Attribute je Tag; '*' gilt fuer alle. */
const HTML_ERLAUBTE_ATTRIBUTE = [
    '*'   => ['class', 'title'],
    'a'   => ['href', 'target', 'rel'],
    'img' => ['src', 'alt', 'width', 'height'],
    'th'  => ['colspan', 'rowspan', 'scope'],
    'td'  => ['colspan', 'rowspan'],
    'col' => ['span'],
    'ol'  => ['start', 'reversed'],
];

/** Tags, deren Inhalt mit wegfaellt (nicht nur das Tag selbst). */
const HTML_INHALT_VERWERFEN = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math',
                               'template', 'noscript', 'textarea', 'select', 'button', 'form', 'head', 'title'];

/** Ist die Adresse unbedenklich? */
function html_url_erlaubt(string $url, bool $bild = false): bool
{
    // Steuer- und Leerzeichen entfernen: "java\tscript:" waere sonst ein Schema.
    $sauber = strtolower(preg_replace('/[\x00-\x20]+/', '', $url) ?? '');
    if ($sauber === '') return false;
    if (preg_match('#^(https?:|//)#', $sauber)) return true;
    if (!$bild && preg_match('#^(mailto:|tel:)#', $sauber)) return true;
    // Eingebettete Rasterbilder aus dem Editor (kein SVG: kann Skript tragen).
    if ($bild && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#', $sauber)) return true;
    // Relativ oder Anker - aber kein anderes Schema.
    return !preg_match('#^[a-z][a-z0-9+.\-]*:#', $sauber);
}

function html_bereinigen(?string $html): string
{
    $html = (string) $html;
    if (trim($html) === '') return '';
    if (!class_exists('DOMDocument')) {
        return htmlspecialchars($html, ENT_QUOTES, 'UTF-8');
    }

    $doc = new DOMDocument();
    $alt = libxml_use_internal_errors(true);
    // Der Wrapper legt die Kodierung fest und gibt uns einen Wurzelknoten.
    $doc->loadHTML('<?xml encoding="UTF-8"><div id="__wurzel">' . $html . '</div>',
                   LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($alt);

    $wurzel = null;
    foreach ($doc->getElementsByTagName('div') as $d) {
        if ($d->getAttribute('id') === '__wurzel') { $wurzel = $d; break; }
    }
    if ($wurzel === null) {
        return htmlspecialchars($html, ENT_QUOTES, 'UTF-8');
    }

    html_knoten_bereinigen($wurzel);

    $out = '';
    foreach ($wurzel->childNodes as $kind) {
        $out .= $doc->saveHTML($kind);
    }
    return $out;
}

function html_knoten_bereinigen(DOMNode $knoten): void
{
    // Rueckwaerts, weil sich die Liste beim Entfernen verschiebt.
    for ($i = $knoten->childNodes->length - 1; $i >= 0; $i--) {
        $kind = $knoten->childNodes->item($i);
        if ($kind === null) continue;

        if ($kind instanceof DOMElement) {
            $tag = strtolower($kind->nodeName);
            if (in_array($tag, HTML_INHALT_VERWERFEN, true)) {
                $knoten->removeChild($kind);
                continue;
            }
            html_knoten_bereinigen($kind);
            if (!in_array($tag, HTML_ERLAUBTE_TAGS, true)) {
                // Unbekanntes Tag: Inhalt behalten, Tag weg.
                while ($kind->firstChild) {
                    $knoten->insertBefore($kind->firstChild, $kind);
                }
                $knoten->removeChild($kind);
                continue;
            }
            html_attribute_bereinigen($kind, $tag);
        } elseif ($kind instanceof DOMComment || $kind instanceof DOMProcessingInstruction) {
            $knoten->removeChild($kind);
        } elseif (!($kind instanceof DOMText)) {
            $knoten->removeChild($kind);
        }
    }
}

function html_attribute_bereinigen(DOMElement $el, string $tag): void
{
    $erlaubt = array_merge(HTML_ERLAUBTE_ATTRIBUTE['*'], HTML_ERLAUBTE_ATTRIBUTE[$tag] ?? []);
    $namen = [];
    foreach ($el->attributes as $a) $namen[] = $a->nodeName;

    foreach ($namen as $name) {
        $n = strtolower($name);
        $wert = $el->getAttribute($name);
        if (!in_array($n, $erlaubt, true)
            || ($n === 'href' && !html_url_erlaubt($wert))
            || ($n === 'src'  && !html_url_erlaubt($wert, true))) {
            $el->removeAttribute($name);
        }
    }
    // Neue Fenster ohne Zugriff auf window.opener.
    if ($tag === 'a' && strtolower($el->getAttribute('target')) === '_blank') {
        $el->setAttribute('rel', 'noopener noreferrer');
    }
}
