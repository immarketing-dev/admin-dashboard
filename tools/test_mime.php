<?php
/**
 * Test fuer die MIME-Dekodierung des Postfachs (includes/mime.php).
 * Aufruf: php tools/test_mime.php
 *
 * Die BODYSTRUCTURE-Beispiele sind so aufgebaut, wie echte Server sie
 * liefern (RFC 3501, Thunderbird, Outlook, Apple Mail) - samt der
 * Schreibweisen in Grossbuchstaben und der NIL-Felder. Sie laufen durch
 * denselben Antwortparser wie im Betrieb, damit der Test nicht auf
 * handgebauten PHP-Arrays beruht, die so nie vom Server kaemen.
 *
 * Der zweite Teil sind die Faelle, an denen Mailprogramme im Alltag
 * scheitern: Umlaute im Betreff nach RFC 2047 (auch ueber zwei
 * kodierte Woerter verteilt), Dateinamen nach RFC 2231, unbekannte
 * Zeichensaetze und kaputtes Base64. Die Zusage ist ueberall dieselbe:
 * lesbarer Text, kein Abbruch.
 */

require_once __DIR__ . '/../includes/imap.php';
require_once __DIR__ . '/../includes/mime.php';

$checks = [];

/** BODYSTRUCTURE-Text wie vom Server in den Baum uebersetzen. */
function bs(string $roh): array
{
    $werte = ImapClient::parse($roh);
    return mime_structure_parse($werte[0] ?? []);
}

// =====================================================================
// BODYSTRUCTURE -> Baum
// =====================================================================

// --- einfacher Text (Beispiel aus RFC 3501) ---------------------------
$t = bs('("TEXT" "PLAIN" ("CHARSET" "US-ASCII") NIL NIL "7BIT" 3028 92)');
$checks['Einfacher Text: Abschnitt 1']         = $t['section'] === '1';
$checks['Einfacher Text: Typ klein']           = $t['type'] === 'text' && $t['subtype'] === 'plain';
$checks['Einfacher Text: charset-Parameter']   = ($t['params']['charset'] ?? null) === 'US-ASCII';
$checks['Einfacher Text: Kodierung klein']     = $t['encoding'] === '7bit';
$checks['Einfacher Text: Groesse als Zahl']    = $t['size'] === 3028;
$checks['Einfacher Text: keine Teile']         = $t['parts'] === [];
$checks['Einfacher Text: kein Dateiname']      = $t['filename'] === null && $t['disposition'] === null && $t['id'] === null;
$b = mime_bodies($t);
$checks['Einfacher Text: als Textteil gewaehlt'] = $b['text'] !== null && $b['text']['section'] === '1' && $b['html'] === null;
$checks['Einfacher Text: keine Anhaenge']      = $b['attachments'] === [] && $b['inline'] === [];

// --- nur HTML, einteilig ----------------------------------------------
$t = bs('("text" "html" ("charset" "utf-8") NIL NIL "quoted-printable" 812 20 NIL NIL NIL NIL)');
$b = mime_bodies($t);
$checks['Nur HTML: Abschnitt 1 als html'] = $b['html'] !== null && $b['html']['section'] === '1' && $b['text'] === null;

// --- multipart/alternative ---------------------------------------------
$t = bs('(("text" "plain" ("charset" "utf-8") NIL NIL "quoted-printable" 120 5 NIL NIL NIL NIL)'
    . '("text" "html" ("charset" "utf-8") NIL NIL "quoted-printable" 450 12 NIL NIL NIL NIL)'
    . ' "alternative" ("boundary" "----=_Part_1") NIL NIL NIL)');
$checks['Alternative: Wurzel multipart']   = $t['type'] === 'multipart' && $t['subtype'] === 'alternative';
$checks['Alternative: zwei Teile']         = count($t['parts']) === 2;
$checks['Alternative: Abschnitte 1 und 2'] = $t['parts'][0]['section'] === '1' && $t['parts'][1]['section'] === '2';
$checks['Alternative: boundary gelesen']   = ($t['params']['boundary'] ?? null) === '----=_Part_1';
$b = mime_bodies($t);
$checks['Alternative: HTML gewaehlt']      = $b['html'] !== null && $b['html']['section'] === '2';
$checks['Alternative: Text daneben']       = $b['text'] !== null && $b['text']['section'] === '1';
$checks['Alternative: kein Anhang']        = $b['attachments'] === [];

// --- multipart/mixed mit PDF (Outlook-Aufbau) --------------------------
$t = bs('((("text" "plain" ("charset" "iso-8859-1") NIL NIL "quoted-printable" 200 8 NIL NIL NIL NIL)'
    . '("text" "html" ("charset" "iso-8859-1") NIL NIL "quoted-printable" 900 20 NIL NIL NIL NIL)'
    . ' "alternative" ("boundary" "b2") NIL NIL NIL)'
    . '("APPLICATION" "PDF" ("NAME" "Rechnung 2026-001.pdf") NIL NIL "BASE64" 53000 NIL'
    . ' ("ATTACHMENT" ("FILENAME" "Rechnung 2026-001.pdf" "SIZE" "38000")) NIL NIL)'
    . ' "mixed" ("boundary" "b1") NIL NIL NIL)');
$b = mime_bodies($t);
$checks['Mixed: HTML aus der Alternative 1.2'] = $b['html'] !== null && $b['html']['section'] === '1.2';
$checks['Mixed: Text 1.1']                     = $b['text'] !== null && $b['text']['section'] === '1.1';
$checks['Mixed: ein Anhang']                   = count($b['attachments']) === 1;
$a = $b['attachments'][0] ?? [];
$checks['Mixed: Anhang Abschnitt 2']           = ($a['section'] ?? '') === '2';
$checks['Mixed: Anhang Dateiname']             = ($a['filename'] ?? '') === 'Rechnung 2026-001.pdf';
$checks['Mixed: Anhang Disposition klein']     = ($a['disposition'] ?? '') === 'attachment';
$checks['Mixed: Anhang Kodierung klein']       = ($a['encoding'] ?? '') === 'base64';
$checks['Mixed: Anhang Typ klein']             = ($a['type'] ?? '') === 'application' && ($a['subtype'] ?? '') === 'pdf';

// --- multipart/related mit cid-Bild ------------------------------------
$t = bs('(("text" "html" ("charset" "utf-8") NIL NIL "7bit" 500 10 NIL NIL NIL NIL)'
    . '("image" "png" ("name" "logo.png") "<logo@firma.example>" NIL "base64" 4000 NIL'
    . ' ("inline" ("filename" "logo.png")) NIL NIL)'
    . ' "related" ("boundary" "r1" "type" "text/html") NIL NIL)');
$b = mime_bodies($t);
$checks['Related: HTML Abschnitt 1']        = $b['html'] !== null && $b['html']['section'] === '1';
$checks['Related: ein Inline-Bild']         = count($b['inline']) === 1;
$checks['Related: Content-ID ohne Klammern'] = ($b['inline'][0]['id'] ?? '') === 'logo@firma.example';
$checks['Related: Inline-Bild Abschnitt 2'] = ($b['inline'][0]['section'] ?? '') === '2';
$checks['Related: Inline ist kein Anhang']  = $b['attachments'] === [];

// --- verschachtelt: mixed(alternative(text, related(html, bild)), rfc822, zip mit RFC 2231)
$t = bs('('
    . '(("text" "plain" ("charset" "utf-8") NIL NIL "8bit" 100 4 NIL NIL NIL NIL)'
    . '(("text" "html" ("charset" "utf-8") NIL NIL "8bit" 300 9 NIL NIL NIL NIL)'
    . '("image" "jpeg" NIL "<bild1>" NIL "base64" 9000 NIL NIL NIL NIL)'
    . ' "related" ("boundary" "r") NIL NIL)'
    . ' "alternative" ("boundary" "a") NIL NIL)'
    . '("message" "rfc822" NIL NIL NIL "7bit" 2000'
    . ' ("Mon, 1 Dec 2026 10:00:00 +0100" "Weitergeleitet" (("Max" NIL "max" "example.de")) (("Max" NIL "max" "example.de")) (("Max" NIL "max" "example.de")) (("Eva" NIL "eva" "example.de")) NIL NIL NIL "<id@x>")'
    . ' (("text" "plain" ("charset" "utf-8") NIL NIL "7bit" 50 2 NIL NIL NIL NIL)("text" "html" ("charset" "utf-8") NIL NIL "7bit" 80 3 NIL NIL NIL NIL) "alternative" ("boundary" "inner") NIL NIL)'
    . ' 40 NIL ("attachment" NIL) NIL NIL)'
    . '("application" "zip" NIL NIL NIL "base64" 1000 NIL'
    . ' ("attachment" ("filename*0*" "utf-8\'\'Pr%C3%BC" "filename*1*" "fung%20%C3%A4.zip")) NIL NIL)'
    . ' "mixed" ("boundary" "m") NIL NIL)');
$b = mime_bodies($t);
$checks['Verschachtelt: HTML 1.2.1']           = $b['html'] !== null && $b['html']['section'] === '1.2.1';
$checks['Verschachtelt: Text 1.1']             = $b['text'] !== null && $b['text']['section'] === '1.1';
$checks['Verschachtelt: Inline-Bild 1.2.2']    = count($b['inline']) === 1 && $b['inline'][0]['section'] === '1.2.2' && $b['inline'][0]['id'] === 'bild1';
$checks['Verschachtelt: zwei Anhaenge']        = count($b['attachments']) === 2;
$abschnitte = array_map(fn($n) => $n['section'], $b['attachments']);
$checks['Verschachtelt: rfc822 und zip als Anhang'] = $abschnitte === ['2', '3'];
$checks['Verschachtelt: rfc822 nicht zerlegt'] = ($b['attachments'][0]['type'] ?? '') === 'message';
$checks['Verschachtelt: RFC 2231 Dateiname']   = ($b['attachments'][1]['filename'] ?? '') === 'Prüfung ä.zip';
// Die HTML-Teile der weitergeleiteten Mail duerfen NICHT als Inhalt
// der aeusseren Mail erscheinen - sonst zeigte das Panel die falsche Mail.
$checks['Verschachtelt: innere Mail nicht als Inhalt'] = $b['html']['section'] !== '2.2';

// --- Inline-Bild ohne HTML wird zum Anhang (Apple-Mail-Aufbau) ----------
$t = bs('(("text" "plain" ("charset" "utf-8") NIL NIL "7bit" 10 1 NIL NIL NIL NIL)'
    . '("image" "jpeg" ("name" "IMG_0001.jpg") "<a1b2>" NIL "base64" 9000 NIL ("inline" ("filename" "IMG_0001.jpg")) NIL NIL)'
    . ' "mixed" ("boundary" "x") NIL NIL)');
$b = mime_bodies($t);
$checks['Ohne HTML: Bild landet bei den Anhaengen'] = count($b['attachments']) === 1 && $b['inline'] === [];

// --- Dateiname nur im name-Parameter, als RFC-2047-Wort (Outlook) ------
$t = bs('(("text" "plain" NIL NIL NIL "7bit" 10 1 NIL NIL NIL NIL)'
    . '("application" "octet-stream" ("name" "=?UTF-8?B?w5xiZXJzaWNodC54bHN4?=") NIL NIL "base64" 900 NIL NIL NIL NIL)'
    . ' "mixed" ("boundary" "x") NIL NIL)');
$b = mime_bodies($t);
$checks['Dateiname aus name= mit RFC 2047'] = ($b['attachments'][0]['filename'] ?? '') === 'Übersicht.xlsx';

// --- Kaputte Strukturen: kein Abbruch ----------------------------------
$ok = true;
try {
    foreach ([[], ['text'], [null, null], [[]], [['text', 'plain'], 'mixed'], ['text', 'plain', 'kein-array', null, null, null, 'gross']] as $kaputt) {
        $baum = mime_structure_parse($kaputt);
        mime_bodies($baum);
        if (!is_array($baum) || !array_key_exists('section', $baum)) {
            $ok = false;
        }
    }
} catch (Throwable $e) {
    $ok = false;
}
$checks['Kaputte BODYSTRUCTURE: kein Abbruch'] = $ok;

// =====================================================================
// Transfer-Kodierung
// =====================================================================
$checks['Base64 mit Zeilenumbruechen'] = mime_decode_transfer("R3L8\r\nw59l", 'base64') === base64_decode('R3L8w59l');
$checks['Base64 Grossschreibung']      = mime_decode_transfer('SGFsbG8=', 'BASE64') === 'Hallo';
$checks['Base64 ohne Auffuellung']     = mime_decode_transfer('SGFsbG8', 'base64') === 'Hallo';
$checks['Base64 mit Muell dazwischen'] = mime_decode_transfer("SGFs*bG8=\x00", 'base64') === 'Hallo';
$ok = true;
try {
    $r = mime_decode_transfer('!!!###', 'base64');
    $ok = is_string($r);
    $r = mime_decode_transfer('SGFsbG8gV2VsdA=====xyz', 'base64');
    $ok = $ok && is_string($r) && str_starts_with($r, 'Hallo Welt');
} catch (Throwable $e) {
    $ok = false;
}
$checks['Kaputtes Base64: kein Abbruch, Anfang lesbar'] = $ok;
$checks['Quoted-Printable mit weichem Umbruch'] = mime_decode_transfer("Gr=C3=BC=C3=9Fe=\r\nn", 'quoted-printable') === 'Grüßen';
$checks['7bit unveraendert']           = mime_decode_transfer("a=C3\r\n", '7bit') === "a=C3\r\n";
$checks['unbekannte Kodierung roh']    = mime_decode_transfer('abc', 'x-foo') === 'abc';

// =====================================================================
// Zeichensaetze
// =====================================================================
$checks['ISO-8859-1 nach UTF-8']    = mime_to_utf8("Gr\xFC\xDFe", 'iso-8859-1') === 'Grüße';
$checks['Zeichensatz in Anfuehrung'] = mime_to_utf8("Gr\xFC\xDFe", '"ISO-8859-1"') === 'Grüße';
$checks['UTF-8 bleibt']             = mime_to_utf8('Grüße', 'UTF-8') === 'Grüße';
$checks['ohne Angabe, gueltiges UTF-8 bleibt'] = mime_to_utf8('Grüße', null) === 'Grüße';
$checks['ohne Angabe, Latin-1 lesbar'] = mime_to_utf8("Gr\xFC\xDFe", null) === 'Grüße';
$checks['Windows-1252 Euro']        = mime_to_utf8("\x80 5", 'windows-1252') === '€ 5';
$checks['ISO-8859-1 als Windows-1252 (Euro)'] = mime_to_utf8("\x80", 'iso-8859-1') === '€';
$checks['unbekannter Zeichensatz -> Windows-1252'] = mime_to_utf8("Caf\xE9", 'x-unbekannt') === 'Café';
$checks['als UTF-8 deklariert, aber Latin-1'] = mime_to_utf8("Gr\xFC\xDFe", 'utf-8') === 'Grüße';
$checks['KOI8-R']                   = mime_to_utf8("\xF0\xD2\xC9\xD7\xC5\xD4", 'koi8-r') === 'Привет';
$checks['Ergebnis immer gueltiges UTF-8'] = mb_check_encoding(mime_to_utf8("\x81\x8D\x8F\x90\x9D", 'windows-1252'), 'UTF-8');

// =====================================================================
// Kopfzeilen (RFC 2047)
// =====================================================================
$checks['B-Wort UTF-8']           = mime_header_decode('=?UTF-8?B?R3LDvMOfZQ==?=') === 'Grüße';
$checks['Q-Wort ISO-8859-1']      = mime_header_decode('=?ISO-8859-1?Q?Gr=FC=DFe_aus_K=F6ln?=') === 'Grüße aus Köln';
$checks['Text und Wort gemischt'] = mime_header_decode('Re: =?utf-8?q?Angebot_f=C3=BCr?= Sie') === 'Re: Angebot für Sie';
$checks['Leerraum zwischen Woertern entfaellt'] = mime_header_decode('=?UTF-8?Q?a?= =?UTF-8?Q?b?=') === 'ab';
$checks['gefaltete Kopfzeile']    = mime_header_decode("=?UTF-8?Q?Rech?=\r\n =?UTF-8?Q?nung?=") === 'Rechnung';
$checks['Umlaut ueber zwei Woerter geteilt'] = mime_header_decode('=?utf-8?B?ww==?= =?utf-8?B?pA==?=') === 'ä';
$checks['unbekannter Zeichensatz im Wort'] = mime_header_decode('=?x-unbekannt?Q?Caf=E9?=') === 'Café';
$checks['Base64 ohne Auffuellung im Wort'] = mime_header_decode('=?UTF-8?B?R3LDvMOfZQ?=') === 'Grüße';
$checks['Sprachangabe RFC 2231 im Wort'] = mime_header_decode('=?UTF-8*de?Q?Gr=C3=BC=C3=9Fe?=') === 'Grüße';
$checks['rohes Latin-1 in der Kopfzeile'] = mime_header_decode("Gr\xFC\xDFe") === 'Grüße';
$checks['rohes UTF-8 in der Kopfzeile'] = mime_header_decode('Grüße') === 'Grüße';
$checks['Klartext unveraendert']  = mime_header_decode('Ihre Rechnung Nr. 42') === 'Ihre Rechnung Nr. 42';
$checks['leere Kopfzeile']        = mime_header_decode('') === '';
$ok = true;
try {
    foreach (['=?UTF-8?B?!!!?=', '=?UTF-8?Q?=ZZ?=', '=??Q?x?=', '=?UTF-8?X?abc?=', "=?UTF-8?B?\xFF\xFE?="] as $kaputt) {
        $r = mime_header_decode($kaputt);
        if (!is_string($r) || !mb_check_encoding($r, 'UTF-8')) {
            $ok = false;
        }
    }
} catch (Throwable $e) {
    $ok = false;
}
$checks['kaputte Woerter: kein Abbruch, gueltiges UTF-8'] = $ok;
// Zeilenumbrueche duerfen nicht durchrutschen - der Betreff landet
// spaeter etwa in "Re: ..." einer neuen Kopfzeile.
$checks['kein Zeilenumbruch im Ergebnis'] = !preg_match('/[\r\n]/', mime_header_decode('=?UTF-8?Q?a=0D=0AX-Evil:_1?='));

// =====================================================================
// Parameter (RFC 2231)
// =====================================================================
$checks['Parameter schlicht']         = mime_param_decode(['filename' => 'bericht.pdf'], 'filename') === 'bericht.pdf';
$checks['Parameter Gross/Klein egal'] = mime_param_decode(['FILENAME' => 'bericht.pdf'], 'filename') === 'bericht.pdf';
$checks['Parameter fehlt -> null']    = mime_param_decode(['name' => 'x'], 'filename') === null;
$checks['name*=utf-8\'\'...']         = mime_param_decode(['filename*' => "utf-8''Gr%C3%BC%C3%9Fe.txt"], 'filename') === 'Grüße.txt';
$checks['name*= mit Sprache']         = mime_param_decode(['filename*' => "iso-8859-1'de'K%F6ln.pdf"], 'filename') === 'Köln.pdf';
$checks['Fortsetzungen *0* *1*']      = mime_param_decode(['filename*0*' => "utf-8''Pr%C3%BC", 'filename*1*' => 'fung.pdf'], 'filename') === 'Prüfung.pdf';
$checks['Fortsetzungen gemischt']     = mime_param_decode(['filename*1' => ' Teil 2.txt', 'filename*0*' => "utf-8''%C3%84"], 'filename') === 'Ä Teil 2.txt';
$checks['Fortsetzungen ohne Kodierung'] = mime_param_decode(['name*0' => 'sehr-langer-', 'name*1' => 'name.doc'], 'name') === 'sehr-langer-name.doc';
$checks['RFC 2047 im schlichten Wert'] = mime_param_decode(['name' => '=?ISO-8859-1?Q?=DCbersicht.pdf?='], 'name') === 'Übersicht.pdf';
$checks['rohes Latin-1 im Wert']      = mime_param_decode(['name' => "\xDCbersicht.pdf"], 'name') === 'Übersicht.pdf';
$checks['RFC 2231 hat Vorrang']       = mime_param_decode(['filename' => 'alt.txt', 'filename*' => "utf-8''neu.txt"], 'filename') === 'neu.txt';
$checks['unbekannter Zeichensatz in 2231'] = mime_param_decode(['filename*' => "x-foo''Caf%E9"], 'filename') === 'Café';

// =====================================================================
// Ergebnis
// =====================================================================
$fehler = 0;
foreach ($checks as $name => $ok) {
    if (!$ok) {
        echo "FEHLER: $name\n";
        $fehler++;
    }
}

if ($fehler === 0) {
    echo 'OK: ' . count($checks) . " Pruefungen bestanden.\n";
    exit(0);
}
echo "\nFEHLGESCHLAGEN: $fehler von " . count($checks) . " Pruefungen.\n";
exit(1);
