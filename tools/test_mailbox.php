<?php
/**
 * Test fuer includes/mailbox.php, mail_html.php und mail_konto.php.
 * Aufruf: php tools/test_mailbox.php
 *
 * Gegen den nachgebauten IMAP-Server (tools/fake_imap_server.php) und
 * den SQLite-Spiegel. Der Server nimmt genau EINE Verbindung an; jeder
 * Aufruf, der verbindet, bekommt deshalb einen eigenen Server mit dem
 * Stand, den der echte Server in dem Moment haette.
 *
 * Geprueft wird vor allem, was im Betrieb still schiefginge:
 *   - der Spiegel zeigt etwas als geloescht, das auf dem Server noch da ist,
 *   - ein unveraenderter Ordner wird bei jedem Poll geoeffnet,
 *   - Skript aus einer Mail erreicht die Seite,
 *   - die Drossel laesst zwei Abgleiche gleichzeitig zu,
 *   - die Demo versucht, einen Mailserver zu erreichen.
 */
require_once __DIR__ . '/lib_sqlite_mirror.php';

date_default_timezone_set('Europe/Berlin');

// ── Umgebung, die sonst config.php stellt ───────────────────────────
$S = [];      // settings
$DEMO = false;
function setting(string $k, string $d = ''): string { return $GLOBALS['S'][$k] ?? $d; }
function t(string $s, ...$a): string { return $a ? vsprintf($s, $a) : $s; }
function te(string $s, ...$a): string { return htmlspecialchars(t($s, ...$a), ENT_QUOTES, 'UTF-8'); }
function demo_mode(): bool { return $GLOBALS['DEMO']; }

require_once __DIR__ . '/../includes/mailbox.php';
require_once __DIR__ . '/../includes/imap.php';
require_once __DIR__ . '/../includes/mime.php';

$wurzel = dirname(__DIR__);
$pdo = new SqliteSpiegelPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach (nach_sqlite(file_get_contents($wurzel . '/install/schema.sql')) as $a) $pdo->exec($a);
$pdo->exec("DELETE FROM settings WHERE k LIKE 'mailbox%'");

$fehler = 0;
function pruefe(bool $ok, string $text): void {
    global $fehler;
    echo ($ok ? 'OK    ' : 'FEHLER') . "  $text\n";
    if (!$ok) $fehler++;
}

// ── Testserver ──────────────────────────────────────────────────────
$tmp = sys_get_temp_dir() . '/mailboxtest_' . getmypid() . '_' . bin2hex(random_bytes(3));
@mkdir($tmp);
$server = null;

function server(array $folders): void {
    global $tmp, $server, $S;
    static $n = 0;
    $n++;
    server_aus();
    $sz = ['user' => 'david@example.de', 'pass' => 'pw', 'move' => false, 'special_use' => false, 'uidplus' => false,
           'folders' => $folders, 'log' => "$tmp/log$n.txt"];
    file_put_contents("$tmp/sz$n.json", json_encode($sz, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $proc = proc_open([PHP_BINARY, __DIR__ . '/fake_imap_server.php', '0', "$tmp/sz$n.json"],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', "$tmp/err$n.txt", 'w']], $pipes);
    stream_set_timeout($pipes[1], 10);
    if (!preg_match('/^BEREIT (\d+)/', (string) fgets($pipes[1]), $m)) {
        fwrite(STDERR, "Testserver startet nicht\n");
        exit(1);
    }
    $S['mailbox_imap_port'] = $m[1];
    $server = [$proc, $pipes, "$tmp/log$n.txt"];
}
function server_aus(): void {
    global $server;
    if (!$server) return;
    [$proc, $pipes] = $server;
    $ende = microtime(true) + 3;
    while (microtime(true) < $ende && proc_get_status($proc)['running']) usleep(20000);
    if (proc_get_status($proc)['running']) proc_terminate($proc);
    foreach ($pipes as $p) if (is_resource($p)) @fclose($p);
    $server[1] = [];
}
function protokoll(): string {
    global $server;
    server_aus();
    return (string) @file_get_contents($server[2]);
}

// ── Drehbuch ────────────────────────────────────────────────────────
$umschlag1 = '("Wed, 17 Dec 2026 09:30:00 +0000" "=?UTF-8?Q?Gr=C3=BC=C3=9Fe_aus_K=C3=B6ln?="'
    . ' (("=?ISO-8859-1?Q?J=FCrgen_M=FCller?=" NIL "juergen" "example.de"))'
    . ' (("=?ISO-8859-1?Q?J=FCrgen_M=FCller?=" NIL "juergen" "example.de"))'
    . ' NIL (("David" NIL "david" "example.de")) NIL NIL NIL "<m1@example.de>")';
$struktur1 = '((("text" "plain" ("charset" "utf-8") NIL NIL "8bit" 30 2 NIL NIL NIL NIL)'
    . '("text" "html" ("charset" "utf-8") NIL NIL "8bit" 60 2 NIL NIL NIL NIL) "alternative" ("boundary" "a") NIL NIL)'
    . '("application" "pdf" ("name" "Angebot.pdf") NIL NIL "base64" 400 NIL ("attachment" ("filename" "Angebot.pdf")) NIL NIL)'
    . ' "mixed" ("boundary" "m") NIL NIL)';
$umschlag2 = '("Thu, 18 Dec 2026 08:00:00 +0100" "Termin" (("Eva" NIL "eva" "example.de")) NIL NIL'
    . ' (("David" NIL "david" "example.de")) NIL NIL NIL "<m2@example.de>")';
$struktur2 = '("text" "plain" ("charset" "iso-8859-1") NIL NIL "quoted-printable" 20 1 NIL NIL NIL)';

$m3 = ['uid' => 3, 'flags' => [], 'internaldate' => '17-Dec-2026 09:30:00 +0000', 'size' => 2345,
       'envelope' => $umschlag1, 'bodystructure' => $struktur1,
       'parts' => ['1.1' => "Viele Grüße aus Köln\r\n", '1.2' => '<p>Viele Grüße</p><script>alert(1)</script><img src="https://t.example/p.gif">', '2' => base64_encode('%PDF-1.4')],
       'text' => 'Viele Grüße aus Köln'];
$m7 = ['uid' => 7, 'flags' => ['\\Seen'], 'internaldate' => '18-Dec-2026 08:00:00 +0100', 'size' => 512,
       'envelope' => $umschlag2, 'bodystructure' => $struktur2, 'parts' => ['1' => 'Treffen um 10 Uhr'], 'text' => 'Treffen um 10 Uhr'];
$m8 = array_merge($m7, ['uid' => 8, 'flags' => []]);

function ordner(array $inbox, array $trash = [], int $uv = 1700000001): array {
    return [
        ['name' => 'INBOX', 'delimiter' => '/', 'flags' => ['\\HasNoChildren'], 'uidvalidity' => $uv, 'messages' => $inbox],
        ['name' => 'Gesendete Objekte', 'delimiter' => '/', 'flags' => [], 'uidvalidity' => 2, 'messages' => []],
        ['name' => 'Entw&APw-rfe', 'delimiter' => '/', 'flags' => [], 'uidvalidity' => 3, 'messages' => []],
        ['name' => 'Papierkorb', 'delimiter' => '/', 'flags' => [], 'uidvalidity' => 4, 'messages' => $trash],
        ['name' => 'Spam', 'delimiter' => '/', 'flags' => [], 'uidvalidity' => 5, 'messages' => []],
    ];
}

// ── Konto ───────────────────────────────────────────────────────────
putenv('APP_KEY=' . secret_key_erzeugen());
pruefe(!mailbox_eingerichtet(), 'ohne Einstellungen: kein Postfach');
pruefe(mail_absender('alt@example.de') === 'alt@example.de', 'ohne Postfach bleibt der bisherige Absender');
$S = [
    'mailbox_email' => 'david@example.de', 'mailbox_name' => 'David', 'mailbox_user' => 'david@example.de',
    'mailbox_pass_enc' => secret_encrypt('pw'), 'mailbox_imap_host' => '127.0.0.1', 'mailbox_imap_port' => '1',
    'mailbox_imap_security' => 'none', 'mailbox_smtp_host' => 'smtp.example.de', 'mailbox_smtp_port' => '465',
];
pruefe(mailbox_eingerichtet(), 'mit Einstellungen: Postfach eingerichtet');
pruefe(mail_absender('alt@example.de') === 'david@example.de', 'mit Postfach: Absender ist die Postfachadresse');
pruefe(mail_smtp_werte()['quelle'] === 'mailbox' && mail_smtp_werte()['port'] === 465, 'Versand nimmt die Postfachwerte');
putenv('APP_KEY=' . secret_key_erzeugen());
pruefe(!mailbox_eingerichtet(), 'APP_KEY geaendert: Konto gilt als nicht eingerichtet (kein Muell-Passwort)');
putenv('APP_KEY');
$S['mailbox_pass_enc'] = '';
putenv('APP_KEY=' . ($k = secret_key_erzeugen()));
$S['mailbox_pass_enc'] = secret_encrypt('pw');

// ── Erster Abgleich ─────────────────────────────────────────────────
server(ordner([$m3, $m7]));
$r = mailbox_sync($pdo);
$log = protokoll();
pruefe($r['ok'] && $r['neu'] === 2, 'Erstabgleich holt zwei Kopfzeilen (' . $r['meldung'] . ')');
$rollen = $pdo->query('SELECT special_use, name FROM mail_folders')->fetchAll(PDO::FETCH_KEY_PAIR);
pruefe(($rollen['sent'] ?? '') === 'Gesendete Objekte' && ($rollen['trash'] ?? '') === 'Papierkorb'
    && ($rollen['junk'] ?? '') === 'Spam' && ($rollen['drafts'] ?? '') === 'Entw&APw-rfe', 'IONOS-Ordner ohne SPECIAL-USE erkannt');
$inbox = mailbox_ordner_rolle($pdo, 'inbox');
$m = mailbox_kopf($pdo, (int) $inbox['id'], 3);
pruefe($m && $m['subject'] === 'Grüße aus Köln' && $m['from_name'] === 'Jürgen Müller', 'Betreff und Name dekodiert');
pruefe($m && (int) $m['has_attachments'] === 1 && (int) $m['is_seen'] === 0, 'Anhang erkannt, ungelesen');
pruefe((int) mailbox_kopf($pdo, (int) $inbox['id'], 7)['is_seen'] === 1, 'gelesene Mail als gelesen gespiegelt');
pruefe(strpos($log, 'LOGIN') !== false && strpos($log, '"pw"') !== false, 'Anmeldung mit den Kontodaten');

$o = mailbox_ordner($pdo);
pruefe(array_column($o, 'special_use')[0] === 'inbox' && $o[0]['anzeige'] === 'Posteingang', 'Posteingang steht oben, deutsch benannt');

$u = mailbox_ungelesen($pdo);
pruefe($u['anzahl'] === 1 && (int) $u['mails'][0]['uid'] === 3, 'Widget: eine ungelesene');
$w = mail_widget_html($pdo);
pruefe(strpos($w, 'Grüße aus Köln') !== false && strpos($w, 'uid=3') !== false, 'Widget zeigt Betreff und verlinkt die Mail');

$l = mailbox_liste($pdo, (int) $inbox['id'], 1, 'köln');
pruefe($l['gesamt'] === 1, 'Suche im Spiegel findet den Betreff');
pruefe(mailbox_liste($pdo, (int) $inbox['id'], 1, '%')['gesamt'] === 0, 'Prozentzeichen in der Suche ist kein Platzhalter');

// ── Unveraenderter Abgleich oeffnet keinen Ordner ───────────────────
server(ordner([$m3, $m7]));
mailbox_sync($pdo);
$log = protokoll();
pruefe(strpos($log, 'SELECT') === false && strpos($log, 'EXAMINE') === false, 'nichts geaendert: kein SELECT, nur STATUS');

// ── Lesen ───────────────────────────────────────────────────────────
server(ordner([$m3, $m7]));
$n = mailbox_nachricht($pdo, (int) $inbox['id'], 3);
$log = protokoll();
pruefe($n !== null && strpos($n['html'], 'Viele Grüße') !== false, 'HTML-Inhalt geladen');
pruefe($n !== null && stripos($n['html'], '<script') === false, 'Skript aus der Mail entfernt');
pruefe($n !== null && $n['extern'] === 1 && strpos($n['html'], 't.example') === false, 'externes Bild blockiert und gezaehlt');
pruefe($n !== null && count($n['anhaenge']) === 1 && $n['anhaenge'][0]['name'] === 'Angebot.pdf', 'Anhang aufgelistet');
pruefe((bool) preg_match('/UID STORE 3 \+FLAGS(\.SILENT)? \(\\\\Seen\)/', $log), 'Oeffnen setzt \\Seen auf dem Server');
pruefe((int) mailbox_kopf($pdo, (int) $inbox['id'], 3)['is_seen'] === 1, '... und im Spiegel');

server(ordner([$m3, $m7]));
$a = mailbox_anhang($pdo, (int) $inbox['id'], 3, '2');
protokoll();
pruefe($a !== null && $a['daten'] === '%PDF-1.4' && $a['name'] === 'Angebot.pdf', 'Anhang dekodiert');
server(ordner([$m3, $m7]));
pruefe(mailbox_anhang($pdo, (int) $inbox['id'], 3, '1.1') === null, 'Textteil ist kein herunterladbarer Anhang');
protokoll();
pruefe(mailbox_anhang($pdo, (int) $inbox['id'], 3, '../2') === null, 'ungueltige Abschnittsnummer abgewiesen (ohne Verbindung)');

// ── Aktionen ────────────────────────────────────────────────────────
pruefe(!mailbox_aktion($pdo, 'rm -rf', (int) $inbox['id'], [3])['ok'], 'unbekannte Aktion abgewiesen');
pruefe(!mailbox_aktion($pdo, 'move', (int) $inbox['id'], [3], (int) $inbox['id'])['ok'], 'Verschieben in denselben Ordner abgewiesen');

server(ordner([$m3, $m7]));
$r = mailbox_aktion($pdo, 'delete', (int) $inbox['id'], [7]);
$log = protokoll();
pruefe($r['ok'], 'Loeschen ausserhalb des Papierkorbs gelingt (' . $r['meldung'] . ')');
pruefe(strpos($log, 'UID COPY 7 Papierkorb') !== false || strpos($log, 'UID COPY 7 "Papierkorb"') !== false, 'ohne MOVE: Kopie in den Papierkorb');
pruefe(strpos($log, 'EXPUNGE') !== false, '... und Expunge im Quellordner');
pruefe(mailbox_kopf($pdo, (int) $inbox['id'], 7) === null, 'Spiegel: Mail aus dem Posteingang entfernt');

// Fehlschlag auf dem Server darf den Spiegel nicht anfassen.
$vorher = (int) $pdo->query('SELECT COUNT(*) FROM mail_messages')->fetchColumn();
$S['mailbox_imap_port'] = '1';
$r = mailbox_aktion($pdo, 'delete', (int) $inbox['id'], [3]);
pruefe(!$r['ok'] && (int) $pdo->query('SELECT COUNT(*) FROM mail_messages')->fetchColumn() === $vorher,
       'Server nicht erreichbar: Spiegel bleibt unveraendert');

// Endgueltig loeschen im Papierkorb.
$trash = mailbox_ordner_rolle($pdo, 'trash');
$pdo->exec('INSERT INTO mail_messages (folder_id, uid, uidvalidity, subject) VALUES (' . (int) $trash['id'] . ', 9, 4, "x")');
server(ordner([$m3], [array_merge($m7, ['uid' => 9])]));
$r = mailbox_aktion($pdo, 'empty_trash', (int) $trash['id'], []);
$log = protokoll();
pruefe($r['ok'] && strpos($log, 'UID COPY') === false && strpos($log, 'Deleted') !== false, 'Papierkorb leeren loescht endgueltig, ohne Kopie');
pruefe(!mailbox_aktion($pdo, 'empty_trash', (int) $inbox['id'], [])['ok'], 'nur der Papierkorb laesst sich leeren');

// ── Abgleich nach Aenderungen anderswo ──────────────────────────────
server(ordner([$m3, $m8]));
mailbox_sync($pdo);
protokoll();
pruefe(mailbox_kopf($pdo, (int) $inbox['id'], 8) !== null, 'neue Mail (UID 8) nachgeholt');

server(ordner([$m8]));
mailbox_sync($pdo);
protokoll();
pruefe(mailbox_kopf($pdo, (int) $inbox['id'], 3) === null, 'auf dem Server geloeschte Mail verschwindet aus dem Spiegel');

server(ordner([array_merge($m8, ['flags' => ['\\Seen', '\\Flagged']])]));
mailbox_sync($pdo, false, 500, (int) $inbox['id']);
protokoll();
$k8 = mailbox_kopf($pdo, (int) $inbox['id'], 8);
pruefe((int) $k8['is_seen'] === 1 && (int) $k8['is_flagged'] === 1, 'Flags eines anderen Geraets uebernommen');

server(ordner([$m8], [], 999));
mailbox_sync($pdo);
protokoll();
pruefe((int) $pdo->query('SELECT uidvalidity FROM mail_messages WHERE folder_id = ' . (int) $inbox['id'])->fetchColumn() === 999,
       'neue uidvalidity: Spiegel des Ordners neu aufgebaut');

// Stueckweiser Erstabgleich: neueste zuerst.
$viele = [];
for ($i = 1; $i <= 5; $i++) $viele[] = array_merge($m7, ['uid' => 100 + $i]);
$pdo->exec('DELETE FROM mail_messages');
$pdo->exec('UPDATE mail_folders SET uidvalidity = 0');
server(ordner($viele));
mailbox_sync($pdo, true, 2);
protokoll();
$uids = array_map('intval', $pdo->query('SELECT uid FROM mail_messages ORDER BY uid')->fetchAll(PDO::FETCH_COLUMN));
pruefe($uids === [104, 105], 'Erstabgleich in Stuecken holt die neuesten zuerst');
server(ordner($viele));
mailbox_sync($pdo, true, 2);
protokoll();
pruefe((int) $pdo->query('SELECT COUNT(*) FROM mail_messages')->fetchColumn() === 4, 'naechster Lauf holt das naechste Stueck');

// ── Drossel und Ausfall ─────────────────────────────────────────────
server(ordner($viele));
mailbox_sync_gedrosselt($pdo);
protokoll();
$S['mailbox_imap_port'] = '1'; // ein zweiter Abgleich wuerde jetzt scheitern
mailbox_sync_gedrosselt($pdo);
pruefe(mailbox_letzter_fehler($pdo) === '', 'Drossel: zweiter Aufruf gleicht nicht ab');
pruefe((int) $pdo->query('SELECT COUNT(*) FROM mail_messages')->fetchColumn() === 5, 'gedrosselter Abgleich hat den Rest geholt');

$r = mailbox_sync($pdo);
pruefe(!$r['ok'] && mailbox_letzter_fehler($pdo) !== '', 'Server weg: Abgleich meldet Fehler und merkt ihn sich');
pruefe(strpos(mail_widget_html($pdo), 'nicht erreichbar') !== false, 'Widget zeigt den Ausfall, aber weiter die Liste');

// ── HTML-Bereinigung ────────────────────────────────────────────────
$b = mail_html_bereinigen('<p onclick="x()">Hallo Jürgen</p><a href="javascript:alert(1)">a</a><a href="https://ok.example">b</a>'
    . '<iframe src="https://x.example"></iframe><form action="https://x"><input></form><img src="cid:bild1" onerror="x()">'
    . '<div style="background:url(https://track.example/a.png);color:red">c</div><svg><script>1</script></svg>'
    . '<a href=" jav&#x09;ascript:alert(1)">d</a><style>@import url(https://x.example/a.css); p{color:blue}</style>',
    ['bild1' => 'data:image/png;base64,AAAA']);
$h = $b['html'];
pruefe(strpos($h, 'Hallo Jürgen') !== false, 'Umlaute bleiben erhalten');
pruefe(stripos($h, 'onclick') === false && stripos($h, 'onerror') === false, 'Ereignis-Attribute entfernt');
pruefe(stripos($h, 'javascript') === false, 'javascript:-Links entfernt (auch mit Tab dazwischen)');
pruefe(stripos($h, '<iframe') === false && stripos($h, '<form') === false && stripos($h, '<input') === false && stripos($h, '<svg') === false, 'iframe/form/input/svg entfernt');
pruefe(strpos($h, 'target="_blank"') !== false && strpos($h, 'noopener') !== false, 'Links oeffnen in neuem Tab ohne Opener');
pruefe(strpos($h, 'data:image/png;base64,AAAA') !== false, 'cid:-Bild eingebettet');
pruefe(strpos($h, 'track.example') === false && strpos($h, 'color:red') !== false, 'CSS-url nach aussen entfernt, Rest bleibt');
pruefe(stripos($h, '@import') === false, '@import entfernt');
pruefe($b['extern'] === 1, 'ein externer Verweis gezaehlt');
pruefe(strpos(mail_text_als_html("<b>x</b>\nhttps://a.example"), '&lt;b&gt;') !== false, 'Textmail wird maskiert');

// ── Adressfeld und Mailer ───────────────────────────────────────────
[$gut, $schlecht] = mailbox_adressfeld('"Müller, Hans" <h@x.example>, b@y.example; kaputt');
pruefe(count($gut) === 2 && $gut[0] === ['Müller, Hans', 'h@x.example'] && $schlecht === ['kaputt'], 'Adressfeld: Komma im Namen, Semikolon, ungueltige Adresse');
[$mm, $err] = mailbox_mailer_bauen(['to' => 'kaputt', 'subject' => 'x', 'html' => 'y']);
pruefe($mm === null && strpos($err, 'kaputt') !== false, 'ungueltiger Empfaenger verhindert den Versand');
[$mm, $err] = mailbox_mailer_bauen(['to' => '', 'subject' => 'x', 'html' => 'y']);
pruefe($mm === null, 'ohne Empfaenger kein Versand');
[$mm, $err] = mailbox_mailer_bauen(['to' => 'a@b.example', 'subject' => 'Re: x', 'html' => '<p>Hi</p><script>1</script>', 'in_reply_to' => '<m1@example.de>', 'references' => '<m0@example.de>']);
$hdr = $mm ? array_column($mm->getCustomHeaders(), 1, 0) : [];
pruefe($mm !== null && ($hdr['In-Reply-To'] ?? '') === '<m1@example.de>' && ($hdr['References'] ?? '') === '<m0@example.de> <m1@example.de>', 'Antwort setzt In-Reply-To und References');
pruefe($mm !== null && stripos($mm->Body, '<script') === false && $mm->From === 'david@example.de', 'Text bereinigt, Absender ist das Postfach');

// ── Ablage im Gesendet-Ordner ───────────────────────────────────────
server(ordner([]));
mailbox_gesendet_ablegen("From: david@example.de\r\nTo: a@b.example\r\nSubject: Test\r\n\r\nHallo\r\n");
// Die Verbindung bleibt fuer weitere Mails offen; logout kommt am Ende.
usleep(300000);
$log = (string) @file_get_contents($server[2]);
pruefe((bool) preg_match('/APPEND "?Gesendete Objekte"? \(\\\\Seen\)/', $log), 'Systemmail wird im Gesendet-Ordner abgelegt');
$S['mailbox_imap_port'] = '1';
$GLOBALS['ablage_ok'] = true;
try { mailbox_gesendet_ablegen('x'); } catch (Throwable $e) { $GLOBALS['ablage_ok'] = false; }
pruefe($GLOBALS['ablage_ok'], 'Ablage-Fehler wirft nie (der Versand gilt trotzdem)');

// ── Befunde aus dem Review ──────────────────────────────────────────
$kaputt = "Re: Pr\xFCfung \xC3";
pruefe(mb_check_encoding(mailbox_db_text($kaputt, 255), 'UTF-8'), 'ungueltiges UTF-8 wird vor dem Speichern gesaeubert');
pruefe(strlen(mailbox_db_text(str_repeat('ä', 200), 255)) <= 255 && mb_check_encoding(mailbox_db_text(str_repeat('ä', 200), 255), 'UTF-8'), 'Kuerzen auf Bytes zerschneidet kein Zeichen');
$viele = [];
for ($i = 0; $i < 3000; $i++) $viele[] = ['Empfaenger ' . $i, "e$i@example.com"];
pruefe(strlen(mailbox_adressen_json($viele)) <= 60100, 'Rundmail an 3000 Empfaenger passt in TEXT');
try {
    $pdo->exec("INSERT INTO mail_folders (name) VALUES ('INBOX')");
    $doppelt_erkannt = false;
} catch (PDOException $e) {
    $doppelt_erkannt = mailbox_ist_doppelt($e);
}
pruefe($doppelt_erkannt, 'UNIQUE-Verletzung wird als Doppel-Eintrag erkannt (gleichzeitiger Lauf)');
$ex = 0;
$css = mail_css_bereinigen('background:\75 rl(https://t.example/x.gif)', [], $ex);
pruefe($css === '', 'CSS mit Escape-Sequenz faellt weg (Zaehlpixel-Umgehung)');
$S['mailbox_imap_port'] = '1';
$r = mailbox_aktion($pdo, 'empty_trash', (int) $trash['id'], []);
pruefe(!$r['ok'], 'Papierkorb leeren fragt den Server (ohne Server: Fehler statt "geleert")');
server(ordner([], [array_merge($m7, ['uid' => 21]), array_merge($m7, ['uid' => 22])]));
$r = mailbox_aktion($pdo, 'empty_trash', (int) $trash['id'], []);
$log = protokoll();
pruefe($r['ok'] && (bool) preg_match('/UID STORE 21[,:]22/', $log), 'Papierkorb leeren loescht auch, was nicht im Spiegel steht');
[$mm, $err] = mailbox_mailer_bauen(['to' => 'a@b.example', 'subject' => 'x', 'html' => 'y', 'in_reply_to' => "a\r\nBcc: boese@x.example"]);
pruefe($mm === null && $err !== '', 'Zeilenumbruch in In-Reply-To: Meldung statt Absturz, keine Kopfzeile eingeschleust');

// ── Demo ────────────────────────────────────────────────────────────
$DEMO = true;
$S['mailbox_imap_port'] = '1';
$pdo->exec('DELETE FROM mail_messages');
$pdo->prepare('INSERT INTO mail_messages (folder_id, uid, uidvalidity, subject, is_seen, demo_body_html, demo_attachments) VALUES (?,?,?,?,?,?,?)')
    ->execute([(int) $inbox['id'], 1, 1, 'Demo', 0, '<p>Hallo</p><script>alert(1)</script>', json_encode([['name' => 'a.txt', 'content' => 'Inhalt']])]);
$r = mailbox_sync($pdo);
pruefe($r['ok'] && $r['meldung'] === 'Demo', 'Demo: Abgleich ohne Netz');
$n = mailbox_nachricht($pdo, (int) $inbox['id'], 1);
pruefe($n !== null && strpos($n['html'], 'Hallo') !== false && stripos($n['html'], '<script') === false, 'Demo: Inhalt aus der Datenbank, bereinigt');
pruefe((int) mailbox_kopf($pdo, (int) $inbox['id'], 1)['is_seen'] === 0, 'Demo: Lesen schreibt nichts');
$a = mailbox_anhang($pdo, (int) $inbox['id'], 1, 'demo0');
pruefe($a !== null && $a['daten'] === 'Inhalt', 'Demo: Anhang aus der Datenbank');
pruefe(strpos(mail_widget_html($pdo), 'Demo') !== false, 'Demo: Widget zeigt das Beispielpostfach');

server_aus();
foreach (glob("$tmp/*") ?: [] as $f) @unlink($f);
@rmdir($tmp);

echo $fehler === 0 ? "\nOK: Alle Pruefungen bestanden.\n" : "\n$fehler Pruefung(en) fehlgeschlagen.\n";
exit($fehler === 0 ? 0 : 1);
