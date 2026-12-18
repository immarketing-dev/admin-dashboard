<?php
/**
 * Test fuer den IMAP-Client (includes/imap.php).
 * Aufruf: php tools/test_imap.php
 *
 * Einen Testzugang bei IONOS gibt es nicht. Deshalb laeuft der Client
 * hier gegen tools/fake_imap_server.php: ein kleiner Klartext-Server,
 * der je Lauf genau einen Client nach festem Drehbuch bedient und jeden
 * empfangenen Befehl in eine Protokolldatei schreibt. So laesst sich
 * nicht nur das Ergebnis pruefen, sondern auch, WAS der Client gesendet
 * hat (z. B. dass ohne MOVE wirklich COPY + \Deleted + EXPUNGE kommt).
 *
 * Die heikelsten Faelle:
 * - Ein Server ohne SPECIAL-USE und ohne MOVE, mit den deutschen
 *   Ordnernamen ("Gesendete Objekte", "Papierkorb", "Spam",
 *   "Entwuerfe") - so sieht ein IONOS-Postfach im ungünstigsten Fall
 *   aus. Sonderordner muessen trotzdem erkannt werden, und Verschieben
 *   muss funktionieren.
 * - Ein Passwort mit " und \ - falsch quotiert landet es als anderes
 *   Passwort beim Server oder bricht den Befehl auf.
 * - Ein stummer Server: die Verbindung darf den Seitenaufruf nicht
 *   endlos blockieren, sondern muss mit einer ImapException enden.
 */

require_once __DIR__ . '/../includes/imap.php';

date_default_timezone_set('Europe/Berlin');

$checks = [];
$tmp = sys_get_temp_dir() . '/imaptest_' . getmypid() . '_' . bin2hex(random_bytes(3));
@mkdir($tmp);

/**
 * Testserver mit Szenario starten. Liefert [Prozess, Port, Protokolldatei].
 * Port 0: das Betriebssystem waehlt einen freien Port, der Server meldet
 * ihn auf stdout ("BEREIT <port>") - so kollidieren parallele Laeufe nicht.
 */
function server_starten(array $szenario): array
{
    global $tmp;
    static $n = 0;
    $n++;
    $log = "$tmp/log$n.txt";
    $szenario['log'] = $log;
    $datei = "$tmp/szenario$n.json";
    file_put_contents($datei, json_encode($szenario, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $proc = proc_open(
        [PHP_BINARY, __DIR__ . '/fake_imap_server.php', '0', $datei],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', "$tmp/stderr$n.txt", 'w']],
        $pipes
    );
    if (!is_resource($proc)) {
        throw new RuntimeException('Testserver liess sich nicht starten');
    }
    stream_set_timeout($pipes[1], 10);
    $zeile = (string)fgets($pipes[1]);
    if (!preg_match('/^BEREIT (\d+)/', $zeile, $m)) {
        proc_terminate($proc);
        throw new RuntimeException('Testserver meldet sich nicht: ' . $zeile . @file_get_contents("$tmp/stderr$n.txt"));
    }
    return [$proc, (int)$m[1], $log, $pipes];
}

function server_stoppen(array $server): void
{
    [$proc, , , $pipes] = $server;
    $ende = microtime(true) + 3;
    while (microtime(true) < $ende) {
        $st = proc_get_status($proc);
        if (!$st['running']) {
            break;
        }
        usleep(20000);
    }
    if (proc_get_status($proc)['running']) {
        proc_terminate($proc);
    }
    foreach ($pipes as $p) {
        @fclose($p);
    }
    proc_close($proc);
}

function protokoll(array $server): string
{
    return (string)@file_get_contents($server[2]);
}

/** Wirft der Aufruf eine ImapException? */
function wirft(callable $f): bool
{
    try {
        $f();
    } catch (ImapException $e) {
        return true;
    } catch (Throwable $e) {
        echo 'unerwartete Ausnahme ' . get_class($e) . ': ' . $e->getMessage() . "\n";
        return false;
    }
    return false;
}

// =====================================================================
// Modifiziertes UTF-7 (RFC 3501 5.1.3)
// =====================================================================
$checks['UTF-7: Entwürfe kodiert']      = mail_utf7_encode('Entwürfe') === 'Entw&APw-rfe';
$checks['UTF-7: Entw&APw-rfe dekodiert'] = mail_utf7_decode('Entw&APw-rfe') === 'Entwürfe';
$checks['UTF-7: & wird &-']             = mail_utf7_encode('A&B') === 'A&-B';
$checks['UTF-7: &- wird &']             = mail_utf7_decode('A&-B') === 'A&B';
$checks['UTF-7: ASCII unveraendert']    = mail_utf7_encode('Gesendete Objekte') === 'Gesendete Objekte';
$checks['UTF-7: Gelöschte Objekte hin und zurueck'] = mail_utf7_decode(mail_utf7_encode('Gelöschte Objekte')) === 'Gelöschte Objekte';
$checks['UTF-7: Komma statt Schraegstrich'] = mail_utf7_encode('台北') === '&U,BTFw-';
$checks['UTF-7: 台北 dekodiert']         = mail_utf7_decode('&U,BTFw-') === '台北';
$checks['UTF-7: Emoji (Ersatzpaar) hin und zurueck'] = mail_utf7_decode(mail_utf7_encode('Ablage 📁 Ä')) === 'Ablage 📁 Ä';
$checks['UTF-7: kaputte Eingabe ohne Abbruch'] = is_string(mail_utf7_decode('&!!!-x&AAA')) && mb_check_encoding(mail_utf7_decode("&!!!-x&AAA"), 'UTF-8');

// =====================================================================
// Antwortparser
// =====================================================================
$p = ImapClient::parse('(\HasNoChildren \Sent) "/" "Gesendete Objekte"');
$checks['Parser: Flag-Liste']        = $p[0] === ['\HasNoChildren', '\Sent'];
$checks['Parser: quoted strings']    = $p[1] === '/' && $p[2] === 'Gesendete Objekte';
$p = ImapClient::parse('NIL nil "NIL" ()');
$checks['Parser: NIL wird null, "NIL" bleibt Text'] = $p === [null, null, 'NIL', []];
$p = ImapClient::parse('"a \"b\" c\\\\d"');
$checks['Parser: Escapes in quoted strings'] = $p === ['a "b" c\\d'];
$p = ImapClient::parse("(UID 7 BODY[HEADER.FIELDS (REFERENCES)] {12}\r\nRef: <x>\r\n\r\n FLAGS (\\Seen))");
$checks['Parser: Literal mitten in der Liste'] = ($p[0][3] ?? null) === "Ref: <x>\r\n\r\n";
$checks['Parser: Atom mit eckigen Klammern'] = ($p[0][2] ?? null) === 'BODY[HEADER.FIELDS (REFERENCES)]';
$checks['Parser: nach dem Literal geht es weiter'] = ($p[0][4] ?? null) === 'FLAGS' && ($p[0][5] ?? null) === ['\Seen'];
$p = ImapClient::parse("{5}\r\n(a\")b");
$checks['Parser: Literal mit Sonderzeichen unveraendert'] = $p === ['(a")b'];
$p = ImapClient::parse('((("a" "b") NIL) ("c")) x');
$checks['Parser: tief verschachtelt'] = $p === [[[['a', 'b'], null], ['c']], 'x'];
$p = ImapClient::parse('BODY[1.2]<0> "x"');
$checks['Parser: Abschnitt mit Ursprung'] = $p === ['BODY[1.2]<0>', 'x'];
$p = ImapClient::parse('("unterminiert');
$checks['Parser: unterminiert ohne Abbruch'] = is_array($p);

// =====================================================================
// Sonderordner
// =====================================================================
$checks['Rolle: INBOX']                 = imap_sonderrolle('INBOX', []) === 'inbox';
$checks['Rolle: inbox klein']           = imap_sonderrolle('inbox', []) === 'inbox';
$checks['Rolle: Flag hat Vorrang']      = imap_sonderrolle('Irgendwas', ['\HasNoChildren', '\Sent']) === 'sent';
$checks['Rolle: Flag Gross/Klein egal'] = imap_sonderrolle('X', ['\TRASH']) === 'trash';
$checks['Rolle: Gesendete Objekte']     = imap_sonderrolle('Gesendete Objekte', []) === 'sent';
$checks['Rolle: Gesendet']              = imap_sonderrolle('Gesendet', []) === 'sent';
$checks['Rolle: Sent Items']            = imap_sonderrolle('Sent Items', []) === 'sent';
$checks['Rolle: INBOX.Sent']            = imap_sonderrolle('INBOX.Sent', []) === 'sent';
$checks['Rolle: Entwürfe (UTF-8)']      = imap_sonderrolle('Entwürfe', []) === 'drafts';
$checks['Rolle: Entw&APw-rfe (roh)']    = imap_sonderrolle('Entw&APw-rfe', []) === 'drafts';
$checks['Rolle: Drafts']                = imap_sonderrolle('Drafts', []) === 'drafts';
$checks['Rolle: Papierkorb']            = imap_sonderrolle('Papierkorb', []) === 'trash';
$checks['Rolle: Gelöschte Objekte']     = imap_sonderrolle('Gelöschte Objekte', []) === 'trash';
$checks['Rolle: Deleted Items']         = imap_sonderrolle('Deleted Items', []) === 'trash';
$checks['Rolle: Spam']                  = imap_sonderrolle('Spam', []) === 'junk';
$checks['Rolle: Junk-E-Mail']           = imap_sonderrolle('Junk-E-Mail', []) === 'junk';
$checks['Rolle: Archiv']                = imap_sonderrolle('Archiv', []) === 'archive';
$checks['Rolle: eigener Ordner']        = imap_sonderrolle('Kunden', ['\HasNoChildren']) === null;
$checks['Rolle: Unterordner kein Treffer'] = imap_sonderrolle('Kunden/Spam-Beschwerden', []) === null;

// =====================================================================
// Eingaben, die gar nicht erst ins Netz duerfen
// =====================================================================
$checks['unbekannte Verschluesselung abgelehnt'] = wirft(fn() => new ImapClient('127.0.0.1', 143, 'rot13'));
// Klartext ist nur fuer den Testserver gedacht: ein Passwort im Klartext
// ueber das Internet waere genau der Fehler, den man nicht bemerkt.
$checks['Klartext nur zu localhost'] = wirft(function () {
    $c = new ImapClient('imap.ionos.de', 143, 'none', 2);
    $c->connect();
});

// =====================================================================
// Drehbuch fuer den Testserver
// =====================================================================
$passwort = 'ge"heim\\pa ss';
$umschlag1 = '("Wed, 17 Dec 2026 09:30:00 +0000" "=?UTF-8?Q?Gr=C3=BC=C3=9Fe_aus_K=C3=B6ln?="'
    . ' (("=?ISO-8859-1?Q?J=FCrgen_M=FCller?=" NIL "juergen" "example.de"))'
    . ' (("=?ISO-8859-1?Q?J=FCrgen_M=FCller?=" NIL "juergen" "example.de"))'
    . ' ((NIL NIL "antwort" "example.de"))'
    . ' (("David" NIL "david" "example.de")("Eva \\"E\\" Test" NIL "eva" "example.de"))'
    . ' (("Buero" NIL "buero" "example.de"))'
    . ' NIL "<vorher@example.de>" "<msg1@example.de>")';
$struktur1 = '((("text" "plain" ("charset" "utf-8") NIL NIL "8bit" 30 2 NIL NIL NIL NIL)'
    . '("text" "html" ("charset" "utf-8") NIL NIL "8bit" 60 2 NIL NIL NIL NIL) "alternative" ("boundary" "a") NIL NIL)'
    . '("application" "pdf" ("name" "Angebot.pdf") NIL NIL "base64" 400 NIL ("attachment" ("filename" "Angebot.pdf")) NIL NIL)'
    . ' "mixed" ("boundary" "m") NIL NIL)';
$umschlag2 = '("Thu, 18 Dec 2026 08:00:00 +0100" "Termin" (("Eva" NIL "eva" "example.de")) NIL NIL'
    . ' (("David" NIL "david" "example.de")) NIL NIL NIL "<msg2@example.de>")';
$struktur2 = '("text" "plain" ("charset" "iso-8859-1") NIL NIL "quoted-printable" 20 1 NIL NIL NIL)';

function nachrichten(): array
{
    global $umschlag1, $struktur1, $umschlag2, $struktur2;
    return [
        [
            'uid' => 3, 'flags' => [], 'internaldate' => '17-Dec-2026 09:30:00 +0000', 'size' => 2345,
            'envelope' => $umschlag1, 'bodystructure' => $struktur1,
            'header_references' => "References: <start@example.de>\r\n <vorher@example.de>\r\n\r\n",
            'parts' => ['1.1' => "Viele Grüße aus Köln\r\n", '1.2' => '<p>Viele Grüße</p>', '2' => base64_encode('%PDF-1.4')],
            'text' => 'Viele Grüße aus Köln',
        ],
        [
            'uid' => 7, 'flags' => ['\\Seen'], 'internaldate' => ' 8-Dec-2026 08:00:00 +0100', 'size' => 512,
            'envelope' => $umschlag2, 'bodystructure' => $struktur2,
            'parts' => ['1' => 'Treffen um 10 Uhr'],
            'text' => 'Treffen um 10 Uhr',
        ],
    ];
}

// =====================================================================
// Szenario A: Server mit MOVE, SPECIAL-USE, UIDPLUS
// =====================================================================
$szA = [
    'user' => 'david@example.de', 'pass' => $passwort,
    'move' => true, 'special_use' => true, 'uidplus' => true,
    'folders' => [
        ['name' => 'INBOX', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'uidvalidity' => 1700000001, 'messages' => nachrichten()],
        // Absichtlich ein Name, den keine Namensliste kennt: hier muss
        // das SPECIAL-USE-Flag entscheiden.
        ['name' => 'Ablage Ausgang', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'special' => '\\Sent', 'uidvalidity' => 2, 'messages' => []],
        ['name' => 'Entw&APw-rfe', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'special' => '\\Drafts', 'uidvalidity' => 3, 'messages' => []],
        ['name' => 'Papierkorb', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'special' => '\\Trash', 'uidvalidity' => 4, 'messages' => []],
        ['name' => 'Sent', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'uidvalidity' => 5, 'messages' => []],
        ['name' => 'Kunden', 'delimiter' => '/', 'flags' => ['\\Noselect', '\\HasChildren'], 'uidvalidity' => 6, 'messages' => []],
    ],
];

$server = server_starten($szA);
try {
    $c = new ImapClient('127.0.0.1', $server[1], 'none', 5);
    $c->connect();
    // Vor der Anmeldung nennen Server nur einen Teil ihrer Faehigkeiten.
    $checks['A: Faehigkeiten vor dem Login'] = in_array('IMAP4REV1', $c->capabilities(), true);

    $checks['A: falsches Passwort wirft'] = wirft(fn() => $c->login('david@example.de', 'falsch'));
    $c->login('david@example.de', $passwort);
    $checks['A: Login mit " und \\ im Passwort'] = true;
    // ... danach die vollen - aus dem [CAPABILITY]-Code der LOGIN-Antwort.
    $caps = $c->capabilities();
    $checks['A: Faehigkeiten in Grossbuchstaben'] = in_array('IMAP4REV1', $caps, true) && in_array('MOVE', $caps, true)
        && in_array('UIDPLUS', $caps, true) && in_array('SPECIAL-USE', $caps, true);
    $checks['A: kein zusaetzliches CAPABILITY nach LOGIN'] = substr_count(protokoll($server), 'CAPABILITY') === 1;
    $checks['A: Passwort quotiert gesendet'] = str_contains(protokoll($server), 'LOGIN "david@example.de" "ge\\"heim\\\\pa ss"');

    $ordner = $c->listFolders();
    $nachName = [];
    foreach ($ordner as $o) {
        $nachName[$o['name']] = $o;
    }
    $checks['A: alle Ordner gelistet'] = count($ordner) === 6;
    $checks['A: INBOX ist inbox'] = ($nachName['INBOX']['special'] ?? '') === 'inbox';
    $checks['A: Sonderordner per Flag erkannt'] = ($nachName['Ablage Ausgang']['special'] ?? '') === 'sent';
    $checks['A: Flag schlaegt Namensliste ("Sent" ohne Flag)'] = array_key_exists('Sent', $nachName) && $nachName['Sent']['special'] === null;
    $checks['A: Entwürfe roh und Anzeige'] = isset($nachName['Entw&APw-rfe']) && $nachName['Entw&APw-rfe']['display'] === 'Entwürfe'
        && $nachName['Entw&APw-rfe']['special'] === 'drafts';
    $checks['A: Trennzeichen'] = ($nachName['INBOX']['delimiter'] ?? '') === '/';
    $checks['A: Noselect nicht waehlbar'] = ($nachName['Kunden']['selectable'] ?? true) === false && $nachName['INBOX']['selectable'] === true;
    $checks['A: Flags erhalten'] = in_array('\\HasNoChildren', $nachName['INBOX']['flags'], true);

    $st = $c->status('INBOX');
    $checks['A: STATUS'] = $st === ['messages' => 2, 'unseen' => 1, 'uidnext' => 8, 'uidvalidity' => 1700000001];

    $sel = $c->select('INBOX');
    $checks['A: SELECT'] = $sel === ['exists' => 2, 'uidvalidity' => 1700000001, 'uidnext' => 8];

    $checks['A: UID SEARCH ALL'] = $c->uidSearch('ALL') === [3, 7];
    $checks['A: UID SEARCH UNSEEN'] = $c->uidSearch('UNSEEN') === [3];
    $checks['A: Volltextsuche mit Umlaut'] = $c->uidSearchText('grüße') === [3];
    $checks['A: Suchtext als Literal gesendet'] = (bool)preg_match('/UID SEARCH CHARSET UTF-8 TEXT \{7\}\r?\ngrüße/u', protokoll($server));
    $checks['A: Volltextsuche ohne Treffer'] = $c->uidSearchText('gibtsnicht') === [];

    $kopf = $c->fetchHeaders('1:*');
    $checks['A: zwei Kopfzeilen-Saetze'] = count($kopf) === 2;
    $k = $kopf[0] ?? [];
    $checks['A: aufsteigend nach UID'] = ($k['uid'] ?? 0) === 3 && ($kopf[1]['uid'] ?? 0) === 7;
    $checks['A: Betreff dekodiert'] = ($k['subject'] ?? '') === 'Grüße aus Köln';
    $checks['A: Absendername dekodiert'] = ($k['from_name'] ?? '') === 'Jürgen Müller';
    $checks['A: Absenderadresse'] = ($k['from_email'] ?? '') === 'juergen@example.de';
    $checks['A: Empfaenger'] = ($k['to'] ?? null) === [['David', 'david@example.de'], ['Eva "E" Test', 'eva@example.de']];
    $checks['A: Cc'] = ($k['cc'] ?? null) === [['Buero', 'buero@example.de']];
    $checks['A: Reply-To ohne Namen'] = ($k['reply_to'] ?? null) === [['', 'antwort@example.de']];
    $checks['A: Message-ID'] = ($k['message_id'] ?? '') === '<msg1@example.de>';
    $checks['A: In-Reply-To'] = ($k['in_reply_to'] ?? '') === '<vorher@example.de>';
    $checks['A: References entfaltet'] = ($k['references'] ?? '') === '<start@example.de> <vorher@example.de>';
    $checks['A: Groesse'] = ($k['size'] ?? 0) === 2345;
    $checks['A: Datum in PHP-Zeitzone'] = ($k['date'] ?? '') === '2026-12-17 10:30:00';
    $checks['A: Datum mit einstelligem Tag'] = ($kopf[1]['date'] ?? '') === '2026-12-08 08:00:00';
    $checks['A: Anhang erkannt'] = ($k['has_attachments'] ?? null) === true;
    $checks['A: kein Anhang bei Textmail'] = ($kopf[1]['has_attachments'] ?? null) === false;
    $checks['A: Flags'] = ($k['flags'] ?? null) === [] && ($kopf[1]['flags'] ?? null) === ['\\Seen'];
    $checks['A: leere Felder als Leerstring/Liste'] = ($kopf[1]['in_reply_to'] ?? null) === '' && ($kopf[1]['references'] ?? null) === ''
        && ($kopf[1]['cc'] ?? null) === [];
    $checks['A: fetchHeaders mit PEEK'] = str_contains(protokoll($server), 'BODY.PEEK[HEADER.FIELDS (REFERENCES)]');
    $checks['A: unzulaessige UID-Menge abgelehnt'] = wirft(fn() => $c->fetchHeaders('1:* (BODY[])'));

    $baum = $c->fetchStructure(3);
    $checks['A: Struktur als Baum'] = ($baum['subtype'] ?? '') === 'mixed' && count($baum['parts'] ?? []) === 2;
    $checks['A: Teil roh geholt'] = $c->fetchPart(3, '1.1') === "Viele Grüße aus Köln\r\n";
    $checks['A: Anhang roh (nicht dekodiert)'] = $c->fetchPart(3, '2') === base64_encode('%PDF-1.4');
    $checks['A: fetchPart setzt kein \\Seen'] = $c->fetchFlags('3') === [3 => []];
    $checks['A: unzulaessiger Abschnitt abgelehnt'] = wirft(fn() => $c->fetchPart(3, '1] BODY[2'));

    $c->store([3], '+', ['\\Seen', '\\Flagged']);
    $fl = $c->fetchFlags('1:*');
    $checks['A: store +'] = isset($fl[3]) && in_array('\\Seen', $fl[3], true) && in_array('\\Flagged', $fl[3], true);
    $c->store([3], '-', ['\\Flagged']);
    $fl = $c->fetchFlags('3');
    $checks['A: store -'] = ($fl[3] ?? null) === ['\\Seen'];
    $checks['A: store falscher Modus'] = wirft(fn() => $c->store([3], '*', ['\\Seen']));

    $c->move([7], 'Papierkorb');
    $checks['A: move mit MOVE'] = str_contains(protokoll($server), 'UID MOVE 7 "Papierkorb"');
    $checks['A: verschobene Mail weg'] = $c->uidSearch('ALL') === [3];
    $checks['A: Ziel hat die Mail'] = $c->status('Papierkorb')['messages'] === 1;

    $c->delete([3]);
    $checks['A: delete mit UID EXPUNGE'] = str_contains(protokoll($server), 'UID EXPUNGE 3');
    $checks['A: geloeschte Mail weg'] = $c->uidSearch('ALL') === [];

    $mail = "From: david@example.de\nTo: eva@example.de\nSubject: Testversand\n\nHallo Eva,\nGrüße\n";
    $c->append('Ablage Ausgang', $mail, ['\\Seen']);
    $st = $c->status('Ablage Ausgang');
    $checks['A: append legt ab'] = $st['messages'] === 1 && $st['unseen'] === 0;
    $checks['A: append mit CRLF'] = str_contains(protokoll($server), "Subject: Testversand\r\n\r\nHallo Eva,\r\n");
    $checks['A: append Flags'] = str_contains(protokoll($server), 'APPEND "Ablage Ausgang" (\\Seen) {');

    // Ordnernamen mit Umlaut darf man auch als UTF-8 uebergeben.
    $checks['A: STATUS mit UTF-8-Ordnername'] = $c->status('Entwürfe')['messages'] === 0
        && str_contains(protokoll($server), 'STATUS "Entw&APw-rfe"');

    $c->logout();
    $checks['A: logout'] = str_contains(protokoll($server), 'LOGOUT');
    $checks['A: nach logout kein Befehl mehr'] = wirft(fn() => $c->status('INBOX'));
} catch (Throwable $e) {
    $checks['A: unerwartete Ausnahme: ' . get_class($e) . ': ' . $e->getMessage()] = false;
}
server_stoppen($server);

// =====================================================================
// Szenario B: IONOS ohne SPECIAL-USE, ohne MOVE, ohne UIDPLUS,
// deutsche Ordnernamen, Namen als Literale
// =====================================================================
$szB = [
    'user' => 'info@example.de', 'pass' => 'Grüße!',
    'move' => false, 'special_use' => false, 'uidplus' => false, 'literal_names' => true,
    'folders' => [
        ['name' => 'INBOX', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 11, 'messages' => nachrichten()],
        ['name' => 'Entw&APw-rfe', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 12, 'messages' => []],
        ['name' => 'Gesendete Objekte', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 13, 'messages' => []],
        ['name' => 'Spam', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 14, 'messages' => []],
        ['name' => 'Papierkorb', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 15, 'messages' => []],
        ['name' => 'Gesendet', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 16, 'messages' => []],
        ['name' => 'INBOX.Rechnungen', 'delimiter' => '.', 'flags' => [], 'uidvalidity' => 17, 'messages' => []],
    ],
];
$server = server_starten($szB);
try {
    $c = new ImapClient('127.0.0.1', $server[1], 'none', 5);
    $c->connect();
    // Nicht-ASCII im Passwort: geht nur als Literal.
    $c->login('info@example.de', 'Grüße!');
    $caps = $c->capabilities();
    $checks['B: keine MOVE/SPECIAL-USE-Faehigkeit'] = !in_array('MOVE', $caps, true) && !in_array('SPECIAL-USE', $caps, true)
        && in_array('IMAP4REV1', $caps, true);
    $checks['B: Login mit Umlaut-Passwort (Literal)'] = (bool)preg_match('/LOGIN "info@example\.de" \{8\}\r?\nGrüße!/u', protokoll($server));

    $rollen = [];
    $anzeige = [];
    foreach ($c->listFolders() as $o) {
        $rollen[$o['name']] = $o['special'];
        $anzeige[$o['name']] = $o['display'];
    }
    $checks['B: Namen aus Literalen gelesen'] = count($rollen) === 7;
    $checks['B: Entwürfe erkannt'] = ($rollen['Entw&APw-rfe'] ?? null) === 'drafts' && $anzeige['Entw&APw-rfe'] === 'Entwürfe';
    $checks['B: Gesendete Objekte erkannt'] = ($rollen['Gesendete Objekte'] ?? null) === 'sent';
    // Zwei Kandidaten fuer "Gesendet": nur einer darf die Rolle tragen,
    // sonst wuesste der Abgleich nicht, wohin APPEND gehen soll.
    $checks['B: nur ein Gesendet-Ordner'] = array_key_exists('Gesendet', $rollen) && $rollen['Gesendet'] === null;
    $checks['B: Spam erkannt'] = ($rollen['Spam'] ?? null) === 'junk';
    $checks['B: Papierkorb erkannt'] = ($rollen['Papierkorb'] ?? null) === 'trash';
    $checks['B: INBOX erkannt'] = ($rollen['INBOX'] ?? null) === 'inbox';
    $checks['B: eigener Unterordner ohne Rolle'] = array_key_exists('INBOX.Rechnungen', $rollen) && $rollen['INBOX.Rechnungen'] === null;

    $c->select('INBOX');
    $c->move([3], 'Papierkorb');
    $log = protokoll($server);
    $checks['B: kein UID MOVE ohne MOVE'] = !str_contains($log, 'UID MOVE');
    $checks['B: Rueckfall COPY'] = str_contains($log, 'UID COPY 3 "Papierkorb"');
    $checks['B: Rueckfall \\Deleted'] = (bool)preg_match('/UID STORE 3 \+FLAGS\.SILENT \(\\\\Deleted\)/', $log);
    $checks['B: Rueckfall EXPUNGE ohne UIDPLUS'] = (bool)preg_match('/^A\d+ EXPUNGE$/m', $log) && !str_contains($log, 'UID EXPUNGE');
    $checks['B: Quelle ohne die Mail'] = $c->uidSearch('ALL') === [7];
    $checks['B: Ziel mit der Mail'] = $c->status('Papierkorb')['messages'] === 1;
    $c->select('Papierkorb');
    $kopf = $c->fetchHeaders('1:*');
    $checks['B: verschobene Mail lesbar'] = count($kopf) === 1 && $kopf[0]['subject'] === 'Grüße aus Köln';
    $c->delete([$kopf[0]['uid']]);
    $checks['B: endgueltig geloescht'] = $c->status('Papierkorb')['messages'] === 0;
    $c->logout();
} catch (Throwable $e) {
    $checks['B: unerwartete Ausnahme: ' . get_class($e) . ': ' . $e->getMessage()] = false;
}
server_stoppen($server);

// =====================================================================
// Szenario C: stummer Server -> Zeitlimit
// =====================================================================
$server = server_starten(['user' => 'x', 'pass' => 'y', 'stumm' => true, 'folders' => []]);
$start = microtime(true);
$checks['C: stummer Server wirft ImapException'] = wirft(function () use ($server) {
    $c = new ImapClient('127.0.0.1', $server[1], 'none', 1);
    $c->connect();
});
$dauer = microtime(true) - $start;
$checks['C: Zeitlimit greift (unter 5 s)'] = $dauer < 5;
server_stoppen($server);

// =====================================================================
// Szenario D: niemand hoert zu
// =====================================================================
$sock = stream_socket_server('tcp://127.0.0.1:0');
$frei = (int)substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);
$checks['D: Verbindung abgelehnt wirft'] = wirft(function () use ($frei) {
    $c = new ImapClient('127.0.0.1', $frei, 'none', 2);
    $c->connect();
});
$checks['D: Befehl ohne Verbindung wirft'] = wirft(fn() => (new ImapClient('127.0.0.1', 1, 'none'))->status('INBOX'));

// =====================================================================
// Aufraeumen und Ergebnis
// =====================================================================
foreach (glob("$tmp/*") ?: [] as $f) {
    @unlink($f);
}
@rmdir($tmp);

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
