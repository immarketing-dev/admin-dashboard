<?php
/**
 * MIME-Dekodierung für das Postfach.
 *
 * Das Panel lädt nie eine ganze Mail, um sie zu zerlegen: die Zerlegung
 * liefert der IMAP-Server als BODYSTRUCTURE, und geholt werden danach
 * nur die Teile, die man wirklich anzeigt (Text oder HTML) oder
 * herunterlädt. Diese Datei übersetzt die BODYSTRUCTURE in einen Baum,
 * wählt Text-, HTML- und Anhangsteile aus und dekodiert, was der Server
 * roh liefert: Transfer-Kodierung, Zeichensatz, Kopfzeilen (RFC 2047)
 * und Dateinamen (RFC 2231).
 *
 * ── Nie abbrechen ──────────────────────────────────────────────────
 * Mails kommen von beliebigen Programmen, und viele davon halten sich
 * nur ungefähr an die RFCs: falsch deklarierte Zeichensätze, Base64
 * ohne Auffüllung, Dateinamen als RFC-2047-Wort, wo RFC 2231 hingehört.
 * Jede Funktion hier liefert deshalb immer gültiges UTF-8 und wirft
 * nie. Was nicht zu deuten ist, wird als Windows-1252 gelesen - so
 * verhalten sich auch Browser, und das Ergebnis ist lesbar statt leer.
 *
 * Die Namen sind bewusst mime_* und nicht imap_*: ext-imap belegt den
 * Präfix imap_ (z. B. imap_mime_header_decode), und auf einem Server,
 * der die Erweiterung doch geladen hat, wäre eine gleichnamige Funktion
 * ein fataler Fehler. mime_content_type (fileinfo) wird nicht berührt.
 */

/** Zeichensatz, wenn keiner angegeben oder der angegebene unbrauchbar ist. */
const MIME_ERSATZ_ZEICHENSATZ = 'Windows-1252';

/**
 * Eine BODYSTRUCTURE (vom Antwortparser in Listen übersetzt: Listen als
 * Arrays, NIL als null, Zahlen als Strings) in einen Baum aus Knoten
 * übersetzen.
 *
 * $prefix ist die Abschnittsnummer DIESES Knotens ('' an der Wurzel).
 * Die Nummern folgen RFC 3501 6.4.5: eine einteilige Nachricht hat den
 * Abschnitt '1', die Kinder eines multipart sind 1, 2, ... bzw. 2.1,
 * 2.2 unterhalb von Abschnitt 2. Der multipart-Knoten selbst trägt
 * seinen eigenen Präfix (an der Wurzel '').
 *
 * @return array{section:string,type:string,subtype:string,params:array<string,string>,id:?string,encoding:string,size:int,disposition:?string,filename:?string,parts:array}
 */
function mime_structure_parse(array $bs, string $prefix = ''): array
{
    $bs = array_values($bs);

    // multipart: zuerst die Kindteile (Listen), dann der Untertyp.
    if (isset($bs[0]) && is_array($bs[0])) {
        $kinder = [];
        $i = 0;
        while ($i < count($bs) && is_array($bs[$i])) {
            $kinder[] = $bs[$i];
            $i++;
        }
        $subtype = is_string($bs[$i] ?? null) ? strtolower($bs[$i]) : 'mixed';
        $params = mime_param_liste($bs[$i + 1] ?? null);
        [$disposition, $dispParams] = mime_disposition($bs[$i + 2] ?? null);

        $teile = [];
        foreach ($kinder as $n => $kind) {
            $abschnitt = ($prefix === '' ? '' : $prefix . '.') . ($n + 1);
            $teile[] = mime_structure_parse($kind, $abschnitt);
        }
        return [
            'section'     => $prefix,
            'type'        => 'multipart',
            'subtype'     => $subtype,
            'params'      => $params,
            'id'          => null,
            'encoding'    => '7bit',
            'size'        => 0,
            'disposition' => $disposition,
            'filename'    => null,
            'parts'       => $teile,
        ];
    }

    // Einteilig: type subtype (params) id description encoding size ...
    $type    = is_string($bs[0] ?? null) ? strtolower($bs[0]) : 'application';
    $subtype = is_string($bs[1] ?? null) ? strtolower($bs[1]) : 'octet-stream';
    $params  = mime_param_liste($bs[2] ?? null);
    $id      = is_string($bs[3] ?? null) ? trim($bs[3], " \t<>") : null;
    $enc     = is_string($bs[5] ?? null) ? strtolower(trim($bs[5])) : '7bit';
    $size    = is_scalar($bs[6] ?? null) ? (int)$bs[6] : 0;

    // Wo die Erweiterungsfelder beginnen, hängt vom Typ ab: text/* hat
    // vorher noch die Zeilenzahl, message/rfc822 zusätzlich Umschlag,
    // Struktur und Zeilenzahl der eingebetteten Mail.
    if ($type === 'text') {
        $ext = 8;
    } elseif ($type === 'message' && $subtype === 'rfc822') {
        $ext = 10;
    } else {
        $ext = 7;
    }
    // Disposition steht hinter MD5. Manche Server lassen bei text/* die
    // Zeilenzahl weg; dann rutscht die Disposition-Liste eins nach vorn.
    $dispRoh = $bs[$ext + 1] ?? null;
    if (!is_array($dispRoh) && is_array($bs[$ext] ?? null) && is_string($bs[$ext][0] ?? null)) {
        $dispRoh = $bs[$ext];
    }
    [$disposition, $dispParams] = mime_disposition($dispRoh);

    $filename = mime_param_decode($dispParams, 'filename') ?? mime_param_decode($params, 'name');

    return [
        'section'     => $prefix === '' ? '1' : $prefix,
        'type'        => $type,
        'subtype'     => $subtype,
        'params'      => $params,
        'id'          => ($id === '' ? null : $id),
        'encoding'    => $enc === '' ? '7bit' : $enc,
        'size'        => max(0, $size),
        'disposition' => $disposition,
        'filename'    => $filename,
        // Eine eingebettete Mail (message/rfc822) wird bewusst NICHT
        // zerlegt: sie ist ein Anhang. Ihre Teile hier aufzuführen, hieße
        // riskieren, dass ihr HTML als Inhalt der äußeren Mail erscheint.
        'parts'       => [],
    ];
}

/** Parameterliste ("charset" "utf-8" ...) in ein Array mit kleinen Schlüsseln. */
function mime_param_liste($roh): array
{
    $params = [];
    if (!is_array($roh)) {
        return $params;
    }
    $roh = array_values($roh);
    for ($i = 0; $i + 1 < count($roh); $i += 2) {
        if (is_string($roh[$i]) && is_string($roh[$i + 1])) {
            $params[strtolower($roh[$i])] = $roh[$i + 1];
        }
    }
    return $params;
}

/** Disposition ("attachment" ("filename" "x")) → [typ|null, params]. */
function mime_disposition($roh): array
{
    if (!is_array($roh) || !is_string($roh[0] ?? null)) {
        return [null, []];
    }
    return [strtolower($roh[0]), mime_param_liste($roh[1] ?? null)];
}

/**
 * Aus dem Baum die anzuzeigenden Teile wählen.
 *
 * 'html' und 'text' sind jeweils der erste passende Teil; bei
 * multipart/alternative sind meist beide gesetzt, und die Anzeige
 * bevorzugt 'html'. 'inline' sind Teile mit Content-ID (Bilder für
 * cid:-Verweise im HTML), 'attachments' alles zum Herunterladen.
 *
 * @return array{html:?array,text:?array,attachments:array,inline:array}
 */
function mime_bodies(array $tree): array
{
    $erg = ['html' => null, 'text' => null, 'attachments' => [], 'inline' => []];
    mime_bodies_sammeln($tree, $erg);

    // Ohne HTML verweist niemand per cid: auf die Inline-Teile - Apple
    // Mail schickt Fotos so. Sie würden sonst einfach verschwinden.
    if ($erg['html'] === null && $erg['inline'] !== []) {
        $erg['attachments'] = array_merge($erg['attachments'], $erg['inline']);
        $erg['inline'] = [];
        usort($erg['attachments'], fn($a, $b) => strnatcmp($a['section'], $b['section']));
    }
    return $erg;
}

function mime_bodies_sammeln(array $knoten, array &$erg): void
{
    $type = $knoten['type'] ?? '';
    if ($type === 'multipart') {
        foreach ($knoten['parts'] ?? [] as $kind) {
            if (is_array($kind)) {
                mime_bodies_sammeln($kind, $erg);
            }
        }
        return;
    }

    $subtype = $knoten['subtype'] ?? '';
    $disp = $knoten['disposition'] ?? null;
    $istText = $type === 'text' && ($subtype === 'plain' || $subtype === 'html');
    $slot = $subtype === 'html' ? 'html' : 'text';

    if ($disp === 'attachment' || $type === 'message') {
        $erg['attachments'][] = $knoten;
    } elseif ($istText && ($knoten['filename'] ?? null) === null && $erg[$slot] === null) {
        $erg[$slot] = $knoten;
    } elseif (($knoten['id'] ?? null) !== null && !$istText) {
        $erg['inline'][] = $knoten;
    } else {
        // Weitere Textteile (z. B. ein angehängter Listen-Fuß in
        // multipart/mixed) und alle anderen Typen: lieber als Anhang
        // anbieten als stillschweigend verlieren.
        $erg['attachments'][] = $knoten;
    }
}

/**
 * Transfer-Kodierung entfernen. Unbekannte Kodierungen (7bit, 8bit,
 * binary, Unsinn) liefern die Daten unverändert.
 */
function mime_decode_transfer(string $data, string $encoding): string
{
    $encoding = strtolower(trim($encoding));
    if ($encoding === 'base64') {
        return mime_base64_tolerant($data);
    }
    if ($encoding === 'quoted-printable') {
        return quoted_printable_decode($data);
    }
    return $data;
}

/**
 * Base64 so weit dekodieren wie möglich. Fremde Zeichen werden
 * übersprungen, fehlende Auffüllung ergänzt, und an einem '=' mitten im
 * Text (zusammengeklebte Blöcke) endet die Dekodierung - besser die
 * erste Hälfte lesbar als gar nichts.
 */
function mime_base64_tolerant(string $data): string
{
    $pos = strpos($data, '=');
    if ($pos !== false) {
        $data = substr($data, 0, $pos);
    }
    $sauber = preg_replace('/[^A-Za-z0-9+\/]/', '', $data) ?? '';
    $rest = strlen($sauber) % 4;
    if ($rest === 1) {
        // Ein einzelnes Zeichen trägt kein ganzes Byte.
        $sauber = substr($sauber, 0, -1);
    } elseif ($rest > 1) {
        $sauber .= str_repeat('=', 4 - $rest);
    }
    $erg = base64_decode($sauber, true);
    return $erg === false ? '' : $erg;
}

/**
 * Text in einem Zeichensatz nach UTF-8. Fehlt die Angabe, ist sie
 * unbekannt oder passt der Text nicht dazu, wird als Windows-1252
 * gelesen - nie abgebrochen, nie leer.
 */
function mime_to_utf8(string $data, ?string $charset): string
{
    if ($data === '') {
        return '';
    }
    $cs = strtolower(trim((string)$charset, " \t\"'"));
    // RFC 2231 erlaubt eine Sprachangabe hinter '*' (utf-8*de).
    if (($stern = strpos($cs, '*')) !== false) {
        $cs = substr($cs, 0, $stern);
    }

    if ($cs === '' || in_array($cs, ['utf-8', 'utf8', 'us-ascii', 'ascii', 'unicode-1-1-utf-8'], true)) {
        if (mb_check_encoding($data, 'UTF-8')) {
            return $data;
        }
        // Als UTF-8 (oder gar nicht) deklariert, aber kein UTF-8: fast
        // immer Latin-1 aus einem alten Programm.
        return mime_aus_zeichensatz($data, MIME_ERSATZ_ZEICHENSATZ);
    }

    // Wie in HTML5: ISO-8859-1 und ASCII-Varianten werden als
    // Windows-1252 gelesen. Mailprogramme deklarieren Latin-1 und
    // schreiben trotzdem Euro-Zeichen und typografische Anführungen.
    $aliase = [
        'iso-8859-1' => 'Windows-1252', 'iso8859-1' => 'Windows-1252', 'latin1' => 'Windows-1252',
        'latin-1' => 'Windows-1252', 'l1' => 'Windows-1252', 'cp1252' => 'Windows-1252',
        'x-cp1252' => 'Windows-1252', 'windows-1252' => 'Windows-1252',
        'ks_c_5601-1987' => 'CP949', 'gb2312' => 'GBK', 'x-gbk' => 'GBK',
        'x-sjis' => 'SJIS', 'shift-jis' => 'SJIS', 'x-mac-roman' => 'macintosh',
    ];
    $ziel = $aliase[$cs] ?? $cs;
    $erg = mime_aus_zeichensatz($data, $ziel);
    if ($erg === null) {
        $erg = mime_aus_zeichensatz($data, MIME_ERSATZ_ZEICHENSATZ);
    }
    return $erg ?? '';
}

/**
 * Umwandlung über mbstring, sonst iconv. null, wenn der Zeichensatz
 * keinem von beiden bekannt ist oder das Ergebnis kein UTF-8 wäre.
 */
function mime_aus_zeichensatz(string $data, string $charset): ?string
{
    // Die "Pseudo"-Kodierungen von mbstring (BASE64, HTML-ENTITIES,
    // UUENCODE, QPrint) sind keine Zeichensätze - ein Absender, der
    // "base64" als charset schreibt, soll keine Dekodierung auslösen.
    // (Sie gar nicht erst anzufassen, vermeidet zudem die
    // Deprecation-Meldungen von PHP 8.3+.)
    $pseudo = ['base64', 'html-entities', 'html', 'uuencode', 'qprint', 'quoted-printable', '7bit', '8bit', 'pass', 'auto', 'wchar'];
    static $mb = null;
    if ($mb === null) {
        $mb = [];
        foreach (mb_list_encodings() as $e) {
            if (in_array(strtolower($e), $pseudo, true)) {
                continue;
            }
            $mb[strtolower($e)] = $e;
            foreach (mb_encoding_aliases($e) as $a) {
                $mb[strtolower($a)] = $e;
            }
        }
    }
    $schluessel = strtolower($charset);
    if (isset($mb[$schluessel]) && !in_array(strtolower($mb[$schluessel]), $pseudo, true)) {
        try {
            $alt = mb_substitute_character();
            mb_substitute_character(0xFFFD);
            $erg = mb_convert_encoding($data, 'UTF-8', $mb[$schluessel]);
            mb_substitute_character($alt);
            if (is_string($erg) && mb_check_encoding($erg, 'UTF-8')) {
                return $erg;
            }
        } catch (\ValueError $e) {
            // unbekannt für mbstring - weiter mit iconv
        }
    }
    if (in_array($schluessel, $pseudo, true) || !preg_match('/^[a-z0-9._:\-]+$/', $schluessel)) {
        return null;
    }
    $erg = @iconv($charset, 'UTF-8//IGNORE', $data);
    if (is_string($erg) && $erg !== '' && mb_check_encoding($erg, 'UTF-8')) {
        return $erg;
    }
    return null;
}

/**
 * Kopfzeile nach RFC 2047 dekodieren (=?charset?B|Q?...?=), tolerant.
 *
 * Benachbarte kodierte Wörter gleichen Zeichensatzes werden erst als
 * Bytes zusammengesetzt und dann umgewandelt: manche Programme teilen
 * ein Mehrbyte-Zeichen (ein "ä" in UTF-8) auf zwei Wörter auf, und
 * Wort für Wort umgewandelt würde daraus Zeichensalat. Zeilenumbrüche
 * und Steuerzeichen erscheinen nie im Ergebnis - der Betreff landet
 * später in neuen Kopfzeilen ("Re: ...").
 */
function mime_header_decode(string $raw): string
{
    if ($raw === '') {
        return '';
    }
    // Entfalten: CRLF + Leerraum ist nur ein Umbruch in der Kopfzeile.
    $raw = preg_replace('/\r?\n(?=[ \t])/', '', $raw) ?? $raw;

    $muster = '/=\?([^?\s]*)\?([BbQq])\?([^?]*)\?=/';
    if (!preg_match_all($muster, $raw, $treffer, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
        return mime_kopf_saeubern(mime_to_utf8($raw, null));
    }

    $erg = '';
    $pos = 0;
    $puffer = '';          // gesammelte Bytes benachbarter Wörter
    $pufferCs = null;
    $leeren = function () use (&$erg, &$puffer, &$pufferCs): void {
        if ($puffer !== '') {
            $erg .= mime_to_utf8($puffer, $pufferCs);
        }
        $puffer = '';
        $pufferCs = null;
    };

    foreach ($treffer as $t) {
        $start = $t[0][1];
        $zwischen = substr($raw, $pos, $start - $pos);
        // Leerraum zwischen zwei kodierten Wörtern zählt nicht (RFC 2047 6.2).
        if ($zwischen !== '' && !($pufferCs !== null && trim($zwischen, " \t") === '')) {
            $leeren();
            $erg .= mime_to_utf8($zwischen, null);
        }
        $cs = strtolower($t[1][0]);
        if (($stern = strpos($cs, '*')) !== false) {
            $cs = substr($cs, 0, $stern);
        }
        $text = $t[3][0];
        if (strtoupper($t[2][0]) === 'B') {
            $bytes = mime_base64_tolerant($text);
        } else {
            $bytes = quoted_printable_decode(str_replace('_', ' ', $text));
        }
        if ($pufferCs !== null && $pufferCs !== $cs) {
            $leeren();
        }
        $puffer .= $bytes;
        $pufferCs = $cs;
        $pos = $start + strlen($t[0][0]);
    }
    $leeren();
    if ($pos < strlen($raw)) {
        $erg .= mime_to_utf8(substr($raw, $pos), null);
    }
    return mime_kopf_saeubern($erg);
}

/** Steuerzeichen (auch CR/LF aus kodierten Wörtern) durch Leerzeichen ersetzen. */
function mime_kopf_saeubern(string $s): string
{
    $s = preg_replace('/[\x00-\x08\x0A-\x1F\x7F]+/', ' ', $s) ?? $s;
    if (!mb_check_encoding($s, 'UTF-8')) {
        $s = mb_scrub($s, 'UTF-8');
    }
    return trim($s);
}

/**
 * Parameterwert (z. B. filename) nach RFC 2231 lesen:
 * name*=charset'sprache'%XX..., Fortsetzungen name*0*, name*1, ...;
 * sonst der schlichte Wert, auch wenn er (regelwidrig, aber von Outlook
 * und Thunderbird gern so geschrieben) ein RFC-2047-Wort ist.
 */
function mime_param_decode(array $params, string $name): ?string
{
    $name = strtolower($name);
    $p = [];
    foreach ($params as $k => $v) {
        if (is_string($v)) {
            $p[strtolower((string)$k)] = $v;
        }
    }

    // 1) name*=charset'lang'wert
    if (isset($p[$name . '*'])) {
        return mime_2231_wert($p[$name . '*'], true);
    }

    // 2) Fortsetzungen name*0, name*0*, name*1, ...
    $stuecke = [];
    foreach ($p as $k => $v) {
        if (preg_match('/^' . preg_quote($name, '/') . '\*(\d+)(\*?)$/', $k, $m)) {
            $stuecke[(int)$m[1]] = [$v, $m[2] === '*'];
        }
    }
    if ($stuecke !== []) {
        ksort($stuecke);
        $charset = null;
        $bytes = '';
        foreach ($stuecke as $nr => [$wert, $kodiert]) {
            if ($kodiert) {
                // Nur das erste kodierte Stück trägt charset'sprache'.
                if ($nr === array_key_first($stuecke) && substr_count($wert, "'") >= 2) {
                    [$charset, , $wert] = explode("'", $wert, 3);
                }
                $bytes .= rawurldecode($wert);
            } else {
                $bytes .= $wert;
            }
        }
        return mime_kopf_saeubern(mime_to_utf8($bytes, $charset));
    }

    // 3) schlichter Wert
    if (isset($p[$name])) {
        return mime_header_decode($p[$name]);
    }
    return null;
}

/** Einzelwert charset'sprache'%XX... dekodieren. */
function mime_2231_wert(string $wert, bool $mitCharset): string
{
    $charset = null;
    if ($mitCharset && substr_count($wert, "'") >= 2) {
        [$charset, , $wert] = explode("'", $wert, 3);
    }
    return mime_kopf_saeubern(mime_to_utf8(rawurldecode($wert), $charset));
}
